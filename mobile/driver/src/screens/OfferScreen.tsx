import React, { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from '../../../shared/api';
import { toNumber } from '../../../shared/coords';
import { rotuloNecessidade } from '../../../shared/necessidades';
import { formatBrl } from '../../../shared/fare';
import { AppMap, AppMarker, AppRoute } from '../../../shared/SimpleMap';
import { stopOfferAlert } from '../../../shared/notify';
import { soltarTelaBloqueada } from '../../../shared/telaCorrida';
import { theme } from '../../../shared/theme';
import type { Ride } from '../../../shared/types';

/** Distância curta em metros, o resto em km, no formato brasileiro. */
function distancia(km: number | null): string {
  if (km == null) return '';
  if (km < 1) return `${Math.round(km * 1000)} m`;
  return `${km.toFixed(km < 10 ? 2 : 1).replace('.', ',')} km`;
}

function numero(v: unknown): number | null {
  if (v === null || v === undefined || v === '') return null;
  const n = Number(v);
  return Number.isFinite(n) ? n : null;
}

type Props = {
  ride: Ride;
  expiresIn: number;
  onAccepted: () => void;
  onDismiss: () => void;
};

export default function OfferScreen({ ride, expiresIn, onAccepted, onDismiss }: Props) {
  const total = Math.max(1, expiresIn);
  const [seconds, setSeconds] = useState(total);
  const [loading, setLoading] = useState(false);
  const dismissedRef = useRef(false);
  const deadlineRef = useRef(Date.now() + total * 1000);

  useEffect(
    () => () => {
      stopOfferAlert();
      soltarTelaBloqueada();
    },
    [],
  );

  // Conta pelo relógio, e não por ticks acumulados, para que uma aba congelada
  // em segundo plano não mostre um tempo restante maior do que o real.
  useEffect(() => {
    const tick = () => {
      const remaining = Math.ceil((deadlineRef.current - Date.now()) / 1000);

      if (remaining <= 0) {
        if (!dismissedRef.current) {
          dismissedRef.current = true;
          onDismiss();
        }
        setSeconds(0);
        return;
      }

      setSeconds(remaining);
    };

    tick();
    const timer = setInterval(tick, 500);

    return () => clearInterval(timer);
  }, [ride.id, onDismiss]);

  const accept = async () => {
    setLoading(true);
    dismissedRef.current = true;
    stopOfferAlert();
    try {
      await api.acceptRide(ride.id);
      onAccepted();
    } catch (e: unknown) {
      dismissedRef.current = false;
      Alert.alert('Erro', e instanceof Error ? e.message : 'Não foi possível aceitar');
      onDismiss();
    } finally {
      setLoading(false);
    }
  };

  const decline = async () => {
    dismissedRef.current = true;
    stopOfferAlert();
    await api.declineRide(ride.id).catch(() => undefined);
    onDismiss();
  };

  // O que importa para o motorista é a parte dele, já sem a taxa do aplicativo.
  const bruto = Number(ride.estimated_fare ?? 0);
  const liquido = numero(ride.driver_net_amount) ?? bruto;
  const ateEmbarque = numero(ride.driver_distance_km);
  const viagem = numero(ride.distance_km);
  const minEmbarque = numero(ride.driver_eta_min);
  const minViagem = numero(ride.trip_duration_min);
  const kmTotal = (ateEmbarque ?? 0) + (viagem ?? 0);
  const porKm = viagem != null && kmTotal > 0.1 ? liquido / kmTotal : null;

  const pref = ride.pay_preference;
  const comissao = numero(ride.commission_amount);
  const formaPagamento =
    pref === 'direct_pix' ? `Pagamento: Pix direto ao motorista · valor ${formatBrl(bruto)}${comissao != null ? ` · taxa do app ${formatBrl(comissao)} (descontada do saldo)` : ''}`
    : pref === 'direct_cash' ? `Pagamento: dinheiro ${formatBrl(bruto)}${ride.cash_change_for ? ` · troco para ${formatBrl(Number(ride.cash_change_for))}` : ''}${comissao != null ? ` · taxa do app ${formatBrl(comissao)} (descontada do saldo)` : ''}`
    : pref === 'direct_card_machine' ? `Pagamento: maquininha ${formatBrl(bruto)}${comissao != null ? ` · taxa do app ${formatBrl(comissao)} (descontada do saldo)` : ''}`
    : null;

  const embarque = { latitude: toNumber(ride.origin_lat, -29.2356), longitude: toNumber(ride.origin_lng, -51.8711) };
  const destino = {
    latitude: toNumber(ride.destination_lat, embarque.latitude),
    longitude: toNumber(ride.destination_lng, embarque.longitude),
  };
  const paradas = (ride.stops ?? []) as Array<{ lat: number | string; lng: number | string; address?: string | null }>;
  const trecho = (min: number | null, km: number | null) =>
    [km != null ? distancia(km) : null, min != null ? `${Math.round(min)} min` : null].filter(Boolean).join(' · ');

  return (
    <View style={styles.wrap}>
      <View style={styles.mapa}>
        <AppMap
          style={styles.mapaInterno}
          region={{ ...embarque, latitudeDelta: 0.03, longitudeDelta: 0.03 }}
          fitToCoordinates={[embarque, ...paradas.map((p) => ({ latitude: toNumber(p.lat, embarque.latitude), longitude: toNumber(p.lng, embarque.longitude) })), destino]}
          fitPadding={{ top: 30, right: 30, bottom: 20, left: 30 }}
          pinMode="marker"
        >
          <AppMarker coordinate={embarque} title="Embarque" variant="origin" />
          {paradas.map((p, i) => (
            <AppMarker key={`${p.lat},${p.lng},${i}`} coordinate={{ latitude: toNumber(p.lat, embarque.latitude), longitude: toNumber(p.lng, embarque.longitude) }} title={`Parada ${i + 1}`} variant="origin" />
          ))}
          <AppMarker coordinate={destino} title="Destino" variant="destination" />
          <AppRoute coordinates={ride.trip_route_coordinates && ride.trip_route_coordinates.length >= 2 ? ride.trip_route_coordinates : [embarque, destino]} />
        </AppMap>
        <Pressable style={styles.recusar} onPress={decline} hitSlop={12}>
          <Text style={styles.recusarTexto}>Recusar</Text>
        </Pressable>
      </View>

      <View style={styles.card}>
        <ScrollView style={styles.rolagem} contentContainerStyle={styles.conteudo}>
          <Text style={styles.rotulo}>Você recebe</Text>
          <Text style={styles.valor} numberOfLines={1} adjustsFontSizeToFit maxFontSizeMultiplier={1.1}>{formatBrl(liquido)}</Text>
          {porKm != null ? <Text style={styles.porKm}>{formatBrl(porKm)} por km</Text> : null}
          {formaPagamento ? <Text style={styles.porKm}>{formaPagamento}</Text> : null}

          <View style={styles.divisor} />

          <Text style={styles.ponto}>Embarque{trecho(minEmbarque, ateEmbarque) ? ` · ${trecho(minEmbarque, ateEmbarque)}` : ''}</Text>
          <Text style={styles.endereco}>{ride.origin_address ?? 'Próximo a você'}</Text>
          {ride.origin_reference ? <Text style={styles.endereco}>Referência: {ride.origin_reference}</Text> : null}
          {ride.needs?.length ? <Text style={styles.endereco}>Precisa de: {ride.needs.map(rotuloNecessidade).join(' · ')}</Text> : null}
          {ride.rider_name ? <Text style={styles.endereco}>Quem viaja: {ride.rider_name}</Text> : null}
          {paradas.map((p, i) => (
            <View key={`${p.lat},${p.lng},${i}`}>
              <Text style={[styles.ponto, styles.pontoSeguinte]}>Parada {i + 1}</Text>
              <Text style={styles.endereco}>{p.address ?? 'Parada no caminho'}</Text>
            </View>
          ))}
          <Text style={[styles.ponto, styles.pontoSeguinte]}>
            Destino{trecho(minViagem, viagem) ? ` · ${trecho(minViagem, viagem)}` : ''}
          </Text>
          <Text style={styles.endereco}>{ride.destination_address}</Text>
          <Text style={styles.passageiro} numberOfLines={1}>Passageiro: {ride.passenger?.name ?? 'não informado'}</Text>
        </ScrollView>

        {/* o botão fica fora da rolagem: aparece sempre inteiro, em qualquer tamanho de tela */}
        <View style={styles.timerTrack}>
          <View style={[styles.timerFill, { width: `${(seconds / total) * 100}%` }]} />
        </View>
        <Pressable style={styles.accept} onPress={accept} disabled={loading}>
          {loading ? (
            <ActivityIndicator color={theme.ink} />
          ) : (
            <Text style={styles.acceptText} numberOfLines={1} adjustsFontSizeToFit>
              Aceitar corrida ({seconds})
            </Text>
          )}
        </Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { flex: 1, backgroundColor: theme.ink },
  mapa: { flex: 1, minHeight: 80 },
  mapaInterno: { flex: 1 },
  recusar: {
    position: 'absolute',
    top: 12,
    right: 12,
    backgroundColor: '#fff',
    borderRadius: 999,
    paddingHorizontal: 22,
    paddingVertical: 12,
    elevation: 6,
    zIndex: 700,
  },
  recusarTexto: { color: theme.danger, fontWeight: '800', fontSize: 15 },
  card: {
    maxHeight: '86%',
    backgroundColor: theme.paper,
    borderTopLeftRadius: 22,
    borderTopRightRadius: 22,
    paddingHorizontal: 18,
    paddingTop: 12,
    paddingBottom: 14,
  },
  rolagem: { flexGrow: 0, flexShrink: 1 },
  conteudo: { paddingBottom: 8 },
  rotulo: { color: theme.textSecondary, fontSize: 12, textAlign: 'center' },
  valor: { color: theme.ink, fontSize: 36, fontWeight: '800', textAlign: 'center' },
  porKm: {
    alignSelf: 'center',
    backgroundColor: '#FFF3BF',
    color: theme.ink,
    fontWeight: '800',
    fontSize: 17,
    borderRadius: 8,
    overflow: 'hidden',
    paddingHorizontal: 14,
    paddingVertical: 3,
  },
  bruto: { color: theme.textSecondary, fontSize: 12, textAlign: 'center', marginTop: 4 },
  divisor: { height: 1, backgroundColor: theme.line, marginVertical: 8 },
  ponto: { color: theme.ink, fontWeight: '800', fontSize: 15 },
  pontoSeguinte: { marginTop: 8 },
  endereco: { color: theme.textSecondary, fontSize: 14, marginTop: 2 },
  passageiro: { color: theme.textSecondary, fontSize: 12, marginTop: 8 },
  timerTrack: { height: 6, backgroundColor: theme.bg, borderRadius: 6, overflow: 'hidden', marginBottom: 10 },
  timerFill: { height: '100%', backgroundColor: theme.amber },
  accept: { backgroundColor: theme.amber, borderRadius: 14, paddingVertical: 18, paddingHorizontal: 12, alignItems: 'center' },
  acceptText: { fontWeight: '800', color: theme.ink, fontSize: 19 },
});
