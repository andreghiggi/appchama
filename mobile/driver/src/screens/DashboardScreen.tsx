import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Linking,
  Platform,
  Pressable,
  StyleSheet,
  Switch,
  Text,
  View,
} from 'react-native';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../../../shared/api';
import { LogoutButton } from '../components/LogoutButton';
import { Modal as ModalConta, Pressable as ToqueConta, Text as TextoConta, View as VistaConta } from 'react-native';
import ContaScreen from '../../../shared/ContaScreen';
import { useAuth } from '../context/AuthContext';
import { iniciarLocalizacaoSegundoPlano, pararLocalizacaoSegundoPlano } from '../../../shared/backgroundLocation';
import { requestCurrentLocation, startLocationWatch } from '../../../shared/location';
import { regiaoPadrao } from '../../../shared/mapaPadrao';
import { MapLocateButton } from '../../../shared/MapLocateButton';
import { AppMap, AppMarker } from '../../../shared/SimpleMap';
import { onlineLabel, subscriptionStatusLabel } from '../../../shared/labels';
import { alertNewOffer, primeOfferAlert } from '../../../shared/notify';
import { pedirPermissoesDeCorrida, trazerCorridaParaFrente } from '../../../shared/telaCorrida';
import { theme } from '../../../shared/theme';
import type { Ride } from '../../../shared/types';

type Props = {
  onOffer: (ride: Ride, expiresIn: number) => void;
  onOpenWallet: () => void;
  onOpenHistory: () => void;
  onOpenSupport: () => void;
  /** Reabre a corrida que ficou esperando a confirmação do pagamento direto. */
  onOpenRide: (rideId: string) => void;
};

const reais = (v: unknown) => `R$ ${Number(v ?? 0).toFixed(2).replace('.', ',')}`;

function haQuanto(desde: number, agora: number): string {
  const s = Math.max(0, Math.round((agora - desde) / 1000));
  if (s < 10) return 'agora';
  if (s < 60) return `há ${s} s`;
  return `há ${Math.floor(s / 60)} min`;
}

function tempoOnline(desde: number | null, agora: number): string {
  if (!desde) return '0 min';
  const min = Math.max(0, Math.floor((agora - desde) / 60000));
  if (min < 60) return `${min} min`;
  return `${Math.floor(min / 60)} h ${String(min % 60).padStart(2, '0')} min`;
}

export default function DashboardScreen({ onOffer, onOpenWallet, onOpenHistory, onOpenSupport, onOpenRide }: Props) {
  const { logout, user: usuarioLogado } = useAuth();
  const [contaAberta, setContaAberta] = useState(false);
  const queryClient = useQueryClient();
  const [online, setOnline] = useState(false);
  const [region, setRegion] = useState(() => regiaoPadrao());
  // Só mostra o carrinho do motorista quando o GPS já respondeu (nunca num ponto "chutado").
  const [gpsOk, setGpsOk] = useState(false);
  const [ultimaPosicaoEm, setUltimaPosicaoEm] = useState<number | null>(null);
  const [onlineDesde, setOnlineDesde] = useState<number | null>(null);
  const [agora, setAgora] = useState(() => Date.now());
  const [locating, setLocating] = useState(false);
  const [locationError, setLocationError] = useState<string | null>(null);
  const stopWatchRef = useRef<(() => void) | null>(null);
  const dashboardOnlineRef = useRef(false);
  const autoOnlineTentadoRef = useRef(false);
  const onOfferRef = useRef(onOffer);
  onOfferRef.current = onOffer;

  const { data: dashboard, refetch } = useQuery({
    queryKey: ['driver-dashboard'],
    queryFn: () => api.driverDashboard(),
  });

  // Corrida paga direto ao motorista que ainda falta confirmar (ele saiu da tela da corrida).
  const [aConfirmar, setAConfirmar] = useState<Ride | null>(null);
  useEffect(() => {
    let vivo = true;
    const ver = async () => {
      try {
        const { ride } = await api.getActiveRide();
        if (vivo) setAConfirmar(ride && ride.status === 'awaiting_payment' ? ride : null);
      } catch {
        /* sem rede: tenta no próximo ciclo */
      }
    };
    void ver();
    const t = setInterval(ver, 10000);
    return () => {
      vivo = false;
      clearInterval(t);
    };
  }, []);

  useEffect(() => {
    if (dashboard) {
      setOnline(dashboard.online);
      dashboardOnlineRef.current = dashboard.online;
      // Reabriu o app já online: retoma o envio de localização em segundo plano.
      if (dashboard.online) void iniciarLocalizacaoSegundoPlano();
      // Ao entrar no app o motorista já fica disponível, sem precisar ligar a chave (uma tentativa por abertura; sem alerta se falhar).
      if (!dashboard.online && !autoOnlineTentadoRef.current) {
        autoOnlineTentadoRef.current = true;
        void toggleOnline(true, true);
      }
    }
  }, [dashboard]);

  const syncLocationToServer = async (lat: number, lng: number) => {
    setRegion((r) => ({
      latitude: lat,
      longitude: lng,
      latitudeDelta: Math.min(r.latitudeDelta, 0.05),
      longitudeDelta: Math.min(r.longitudeDelta, 0.05),
    }));
    setGpsOk(true);
    setUltimaPosicaoEm(Date.now());
    setLocationError(null);
    if (dashboardOnlineRef.current || online) {
      await api.updateLocation(lat, lng);
    }
  };

  const centerOnUser = async () => {
    setLocating(true);
    setLocationError(null);
    try {
      const coords = await requestCurrentLocation();
      await syncLocationToServer(coords.latitude, coords.longitude);
    } catch (e: unknown) {
      setLocationError(e instanceof Error ? e.message : 'Não foi possível obter sua localização.');
    } finally {
      setLocating(false);
    }
  };

  useEffect(() => {
    centerOnUser();
  }, []);

  useEffect(() => {
    dashboardOnlineRef.current = online;
    setOnlineDesde((atual) => (online ? (atual ?? Date.now()) : null));

    if (stopWatchRef.current) {
      stopWatchRef.current();
      stopWatchRef.current = null;
    }

    if (!online) return;

    stopWatchRef.current = startLocationWatch(async (coords) => {
      try {
        await syncLocationToServer(coords.latitude, coords.longitude);
      } catch {
        /* ignore */
      }
    }, 8000);

    return () => {
      if (stopWatchRef.current) {
        stopWatchRef.current();
        stopWatchRef.current = null;
      }
    };
  }, [online]);

  // Relógio do painel (tempo online e "GPS enviado há ...").
  useEffect(() => {
    if (!online) return;
    const id = setInterval(() => setAgora(Date.now()), 5000);
    setAgora(Date.now());
    return () => clearInterval(id);
  }, [online]);

  const toggleOnline = async (value: boolean, auto = false) => {
    try {
      if (value) {
        setLocationError(null);
        primeOfferAlert();
        void pedirPermissoesDeCorrida();
        let coords;
        try {
          coords = await requestCurrentLocation();
        } catch (e: unknown) {
          const msg = e instanceof Error ? e.message : 'Ative a localização para ficar online.';
          setLocationError(msg);
          try {
            await api.goOnline();
            setOnline(true);
            dashboardOnlineRef.current = true;
            refetch();
            if (!auto) {
              Alert.alert(
                'Online sem GPS',
                'Ficou disponível usando o ponto de partida da cidade. Ative a localização para posição precisa.',
              );
            }
            return;
          } catch (fallbackError: unknown) {
            if (!auto) {
              Alert.alert(
                'Permissão',
                fallbackError instanceof Error ? fallbackError.message : msg,
              );
            }
            return;
          }
        }

        await api.updateLocation(coords.latitude, coords.longitude);
        await api.goOnline(coords.latitude, coords.longitude);
        setRegion((r) => ({
          latitude: coords.latitude,
          longitude: coords.longitude,
          latitudeDelta: Math.min(r.latitudeDelta, 0.05),
          longitudeDelta: Math.min(r.longitudeDelta, 0.05),
        }));
        setGpsOk(true);
        setUltimaPosicaoEm(Date.now());
        setOnline(true);
        dashboardOnlineRef.current = true;
        void iniciarLocalizacaoSegundoPlano();
      } else {
        await pararLocalizacaoSegundoPlano();
        await api.goOffline();
        setOnline(false);
        dashboardOnlineRef.current = false;
      }
      refetch();
    } catch (e: unknown) {
      if (!auto) Alert.alert('Erro', e instanceof Error ? e.message : 'Falha ao alterar status');
    }
  };

  useEffect(() => {
    let cancelled = false;

    const checkOffer = async () => {
      if (cancelled) return;
      if (!dashboardOnlineRef.current && !online) return;
      try {
        const { ride, expires_in: expiresIn } = await api.getPendingOffer();
        if (cancelled || !ride) return;
        alertNewOffer(ride.destination_address ?? undefined);
        trazerCorridaParaFrente();
        onOfferRef.current(ride, expiresIn ?? 45);
      } catch {
        /* ignore */
      }
    };

    const poll = setInterval(checkOffer, 1500);
    checkOffer();

    // Navegadores congelam timers em abas de segundo plano; ao voltar o foco
    // consultamos na hora para não perder a janela da oferta.
    const isWeb = Platform.OS === 'web' && typeof document !== 'undefined';
    const onWake = () => {
      if (document.visibilityState === 'visible') checkOffer();
    };

    if (isWeb) {
      document.addEventListener('visibilitychange', onWake);
      window.addEventListener('focus', checkOffer);
    }

    return () => {
      cancelled = true;
      clearInterval(poll);
      if (isWeb) {
        document.removeEventListener('visibilitychange', onWake);
        window.removeEventListener('focus', checkOffer);
      }
    };
  }, [online]);

  useEffect(() => {
    if (!online) return;

    const heartbeat = setInterval(async () => {
      try {
        const coords = await requestCurrentLocation();
        await syncLocationToServer(coords.latitude, coords.longitude);
      } catch {
        /* ignore */
      }
    }, 30000);

    return () => clearInterval(heartbeat);
  }, [online]);

  const handleLogout = async () => {
    if (online) {
      try {
        await api.goOffline();
      } catch {
        /* ignore */
      }
      setOnline(false);
      dashboardOnlineRef.current = false;
    }

    await logout();
    queryClient.clear();
  };

  const dica = (dashboard as { prepaid_debt_hint?: string | null } | undefined)?.prepaid_debt_hint;
  const gpsEmDia = Boolean(gpsOk && ultimaPosicaoEm && agora - ultimaPosicaoEm < 90000);

  return (
    <View style={styles.container}>
      <View style={styles.header}>
        <View style={[styles.statusDot, { backgroundColor: !online ? theme.textMuted : gpsEmDia ? '#16A34A' : '#F59E0B' }]} />
        <View style={styles.headerTextos}>
          <Text style={styles.headerTitle} numberOfLines={1}>
            {onlineLabel(online)}
          </Text>
          <Text style={styles.headerSub} numberOfLines={2}>
            {!online
              ? 'Ligue para receber corridas'
              : gpsOk && ultimaPosicaoEm
                ? `Há ${tempoOnline(onlineDesde, agora)} · GPS ${haQuanto(ultimaPosicaoEm, agora)}`
                : 'Aguardando o sinal do GPS...'}
          </Text>
        </View>
        <Switch value={online} onValueChange={(v) => void toggleOnline(v)} trackColor={{ true: theme.mint }} />
        <ToqueConta onPress={() => setContaAberta(true)} hitSlop={8} accessibilityRole="button" style={{ paddingHorizontal: 10, paddingVertical: 8 }}>
          <TextoConta style={{ fontWeight: '700', color: theme.ink }}>Conta</TextoConta>
        </ToqueConta>
        <ModalConta visible={contaAberta} animationType="slide" onRequestClose={() => setContaAberta(false)}>
          <VistaConta style={{ flex: 1, backgroundColor: theme.bg, paddingTop: 48 }}>
            <ToqueConta onPress={() => setContaAberta(false)} hitSlop={10} accessibilityRole="button" style={{ paddingHorizontal: 20, paddingVertical: 10 }}>
              <TextoConta style={{ fontWeight: '700', color: theme.ink, fontSize: 16 }}>← Voltar</TextoConta>
            </ToqueConta>
            <ContaScreen
              nome={usuarioLogado?.name}
              detalhe={usuarioLogado?.phone ?? usuarioLogado?.email}
              onSair={() => { setContaAberta(false); void handleLogout(); }}
              onContaExcluida={async () => { setContaAberta(false); await handleLogout(); }}
            />
          </VistaConta>
        </ModalConta>
      </View>

      <View style={styles.statsRow}>
        <Pressable style={styles.statCard} onPress={onOpenWallet}>
          <Text style={styles.statLabel} numberOfLines={1}>Carteira</Text>
          <Text style={styles.statValue} numberOfLines={1} adjustsFontSizeToFit>{reais(dashboard?.balance_available)}</Text>
        </Pressable>
        <View style={styles.statCard}>
          <Text style={styles.statLabel} numberOfLines={1}>Ganhos hoje</Text>
          <Text style={styles.statValue} numberOfLines={1} adjustsFontSizeToFit>{reais(dashboard?.earnings_today)}</Text>
        </View>
        <View style={styles.statCard}>
          <Text style={styles.statLabel} numberOfLines={1}>Corridas hoje</Text>
          <Text style={styles.statValue} numberOfLines={1}>{dashboard?.rides_today ?? 0}</Text>
        </View>
      </View>

      {dica ? (
        <Pressable style={styles.aviso} onPress={onOpenWallet}>
          <Text style={styles.avisoTexto}>{dica}</Text>
        </Pressable>
      ) : null}

      {locationError ? (
        <View style={styles.aviso}>
          <Text style={styles.avisoTexto}>{locationError}</Text>
          {Platform.OS !== 'web' ? (
            <Pressable style={styles.locationBtn} onPress={() => void Linking.openSettings()} hitSlop={8}>
              <Text style={styles.locationBtnText}>Ativar localização</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}

      <View style={styles.mapWrap}>
        <AppMap style={styles.map} region={region}>
          {gpsOk ? (
            <AppMarker
              coordinate={{ latitude: region.latitude, longitude: region.longitude }}
              title="Você"
              variant="driver"
            />
          ) : null}
        </AppMap>
        <MapLocateButton onPress={centerOnUser} loading={locating} />
      </View>

      {aConfirmar ? (
        <Pressable style={styles.confirmar} onPress={() => onOpenRide(aConfirmar.id)}>
          <Text style={styles.confirmarTexto}>
            Confirmar pagamento de {reais(aConfirmar.final_fare ?? aConfirmar.estimated_fare)}
          </Text>
        </Pressable>
      ) : null}

      <View style={styles.barra}>
        {[
          { rotulo: 'Carteira', abrir: onOpenWallet },
          { rotulo: 'Corridas', abrir: onOpenHistory },
          { rotulo: 'Ajuda', abrir: onOpenSupport },
        ].map((b) => (
          <Pressable key={b.rotulo} style={styles.barraBtn} onPress={b.abrir}>
            <Text style={styles.barraTexto} numberOfLines={1}>{b.rotulo}</Text>
          </Pressable>
        ))}
      </View>
      <Text style={styles.mensalidade} numberOfLines={1}>
        Mensalidade: {subscriptionStatusLabel(dashboard?.subscription_status ?? 'pending')}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: theme.bg, paddingHorizontal: 12, paddingTop: 10, paddingBottom: 6 },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: theme.ink,
    borderRadius: 14,
    paddingHorizontal: 12,
    paddingVertical: 10,
    marginBottom: 8,
  },
  headerTextos: { flex: 1 },
  headerTitle: { color: '#fff', fontWeight: '700', fontSize: 15 },
  headerSub: { color: '#C9CED6', fontSize: 11, marginTop: 1 },
  statusDot: { width: 12, height: 12, borderRadius: 6 },
  statsRow: { flexDirection: 'row', gap: 6, marginBottom: 8 },
  statCard: { flex: 1, backgroundColor: theme.paper, borderRadius: 12, paddingHorizontal: 10, paddingVertical: 8 },
  statLabel: { color: theme.textSecondary, fontSize: 11 },
  statValue: { fontSize: 16, fontWeight: '700', color: theme.ink, marginTop: 2 },
  aviso: { backgroundColor: '#FEF3C7', borderRadius: 12, padding: 10, marginBottom: 8 },
  avisoTexto: { color: '#92400E', fontSize: 12, fontWeight: '600' },
  locationBtn: {
    alignSelf: 'flex-start',
    backgroundColor: '#92400E',
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 8,
    marginTop: 8,
  },
  locationBtnText: { color: '#fff', fontWeight: '700', fontSize: 12 },
  mapWrap: { flex: 1, minHeight: 160, position: 'relative', borderRadius: 16, overflow: 'hidden' },
  map: { flex: 1 },
  confirmar: { backgroundColor: theme.amber, borderRadius: 13, paddingVertical: 14, paddingHorizontal: 12, alignItems: 'center', marginTop: 8 },
  confirmarTexto: { color: theme.ink, fontWeight: '800', fontSize: 15, textAlign: 'center' },
  barra: { flexDirection: 'row', gap: 6, marginTop: 8 },
  barraBtn: {
    flex: 1,
    backgroundColor: theme.paper,
    borderRadius: 10,
    paddingVertical: 10,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: theme.line,
  },
  barraTexto: { fontWeight: '700', color: theme.ink, fontSize: 13 },
  mensalidade: { color: theme.textSecondary, fontSize: 11, textAlign: 'center', marginTop: 6 },
});
