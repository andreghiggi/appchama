import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { api } from '../../../shared/api';
import { toLatLng, toNumber } from '../../../shared/coords';
import { formatBrl } from '../../../shared/fare';
import NavBanner from '../../../shared/NavBanner';
import { mensagemPassageiro } from '../../../shared/navegacao';
import { AppMap, AppMarker, AppRoute } from '../../../shared/SimpleMap';
import { theme } from '../../../shared/theme';
import { AdicionaisPassageiro } from '../../../shared/AdicionaisCorrida';
import { rotuloNecessidade } from '../../../shared/necessidades';
import EsperaContador from '../../../shared/EsperaContador';
import AcoesCorrida from '../../../shared/AcoesCorrida';
import type { Ride } from '../../../shared/types';

type Props = {
  ride: Ride;
  onFinish: () => void;
  onCompleted: (ride: Ride) => void;
  onAwaitingPayment: (ride: Ride) => void;
  onPay: (ride: Ride) => void;
};

export default function RideScreen({ ride: initial, onFinish, onCompleted, onAwaitingPayment, onPay }: Props) {
  const [ride, setRide] = useState(initial);
  const [loading, setLoading] = useState(false);
  const [seguindo, setSeguindo] = useState(true);

  const onCompletedRef = useRef(onCompleted);
  onCompletedRef.current = onCompleted;
  const onAwaitingPaymentRef = useRef(onAwaitingPayment);
  onAwaitingPaymentRef.current = onAwaitingPayment;

  useEffect(() => {
    let alive = true;
    let timer: ReturnType<typeof setInterval> | null = null;

    const poll = async () => {
      try {
        const updated = await api.getRide(initial.id);
        if (!alive) return;
        setRide(updated);

        if (updated.status === 'awaiting_payment') {
          if (timer) clearInterval(timer);
          onAwaitingPaymentRef.current(updated);
          return;
        }

        if (updated.status === 'completed' && updated.payment_status === 'paid') {
          if (timer) clearInterval(timer);
          onCompletedRef.current(updated);
          return;
        }

        if (updated.status.startsWith('canceled') && timer) {
          clearInterval(timer);
        }
      } catch {
        /* ignore polling errors */
      }
    };

    poll();
    timer = setInterval(poll, 2000);

    return () => {
      alive = false;
      if (timer) clearInterval(timer);
    };
  }, [initial.id]);

  // corrida longa: o pagamento e antecipado, entao abre a tela de pagamento assim que o motorista aceita
  const pagamentoAberto = useRef(false);
  const precisaPagar = Boolean(ride.prepaid) && ride.payment_status !== 'paid' && ['accepted', 'driver_arrived'].includes(ride.status);
  useEffect(() => {
    if (precisaPagar && !pagamentoAberto.current) {
      pagamentoAberto.current = true;
      onPay(ride);
    }
  }, [precisaPagar]);

  const cancel = async () => {
    const pago = Boolean(ride.prepaid) && ride.payment_status === 'paid';
    if (pago) {
      const aCaminho = Boolean(ride.en_route_at);
      const ok = await new Promise<boolean>((resolve) =>
        Alert.alert(
          'Cancelar a corrida?',
          aCaminho
            ? 'O motorista já saiu para buscar você. Devolvemos o valor pago menos a taxa de cancelamento.'
            : 'O motorista ainda não saiu. Devolvemos o valor inteiro que você pagou.',
          [
            { text: 'Manter', style: 'cancel', onPress: () => resolve(false) },
            { text: 'Cancelar corrida', style: 'destructive', onPress: () => resolve(true) },
          ],
        ),
      );
      if (!ok) return;
    } else if (Number(ride.cancel_fee_now ?? 0) > 0) {
      const ok = await new Promise<boolean>((resolve) =>
        Alert.alert(
          'Cancelar a corrida?',
          `O motorista já aceitou. Se cancelar agora, será cobrada uma taxa de ${formatBrl(Number(ride.cancel_fee_now))}, somada à sua próxima corrida.`,
          [
            { text: 'Manter', style: 'cancel', onPress: () => resolve(false) },
            { text: 'Cancelar corrida', style: 'destructive', onPress: () => resolve(true) },
          ],
        ),
      );
      if (!ok) return;
    }
    setLoading(true);
    try {
      await api.cancelRide(ride.id, 'Cancelado pelo passageiro');
      onFinish();
    } finally {
      setLoading(false);
    }
  };

  const lat = toNumber(ride.origin_lat, -23.5505);
  const lng = toNumber(ride.origin_lng, -46.6333);
  const destLat = toNumber(ride.destination_lat, lat + 0.02);
  const destLng = toNumber(ride.destination_lng, lng + 0.02);
  const driverLoc =
    toLatLng(ride.driver_location) ??
    (ride.driver?.current_lat != null && ride.driver?.current_lng != null
      ? toLatLng({ latitude: ride.driver.current_lat, longitude: ride.driver.current_lng })
      : null);

  // Mapa aproximado: mostra o carro e o proximo ponto (embarque; depois destino), nao a cidade inteira.
  const fitCoords = useMemo(() => {
    const origem = { latitude: lat, longitude: lng };
    const destino = { latitude: destLat, longitude: destLng };
    if (ride.status === 'in_progress') return driverLoc ? [driverLoc, destino] : [origem, destino];
    if (ride.status === 'accepted' || ride.status === 'driver_arrived') return driverLoc ? [driverLoc, origem] : [];
    return [];
  }, [lat, lng, destLat, destLng, driverLoc, ride.status]);

  const routeCoords =
    ride.route_coordinates && ride.route_coordinates.length >= 2
      ? ride.route_coordinates
      : fitCoords;

  const isSearching = ride.status === 'searching';
  const noDrivers = ride.status === 'no_drivers_available';
  const canceled = ride.status.startsWith('canceled');
  const finished = noDrivers || canceled;
  // Depois que o motorista inicia a viagem o passageiro não cancela mais (o servidor também recusa).
  const viagemIniciada = ['in_progress', 'awaiting_payment', 'completed'].includes(ride.status);
  const hasDriver = Boolean(ride.driver?.user?.name);
  const showDriverOnMap = hasDriver && driverLoc && ride.status !== 'searching';

  const vehicle = ride.driver?.vehicles?.[0];
  const primeiroNome = (ride.driver?.user?.name ?? 'Motorista').split(' ')[0];
  const etaNum = Number(ride.driver_eta_min);
  const etaOk = Number.isFinite(etaNum) && ride.driver_eta_min != null;
  const headline =
    ride.status === 'driver_arrived'
      ? `${primeiroNome} chegou`
      : ride.status === 'in_progress'
        ? 'A caminho do destino'
        : `${primeiroNome} está a caminho`;
  const headSub =
    ride.status === 'driver_arrived'
      ? 'Motorista no local de embarque'
      : ride.status === 'in_progress'
        ? 'Chegada prevista'
        : ride.follows_ride_id
          ? 'Ele está terminando outra corrida e vem até você em seguida'
          : 'Indo até o seu embarque';
  const etaBox = ride.status === 'driver_arrived' ? null : etaOk ? Math.max(1, Math.round(etaNum)) : null;
  const ratingNum = Number(ride.driver?.rating_avg);
  const ratingTxt = Number.isFinite(ratingNum) && ratingNum > 0 ? ratingNum.toFixed(1).replace('.', ',') : null;

  return (
    <View style={styles.container}>
      <View style={styles.mapWrap}>
        <AppMap
          style={styles.map}
          region={{
            latitude: lat,
            longitude: lng,
            latitudeDelta: 0.012,
            longitudeDelta: 0.012,
          }}
          fitToCoordinates={fitCoords}
          followActive={seguindo}
          onUserMoved={() => setSeguindo(false)}
          pinMode="marker"
        >
          {ride.status === 'accepted' ? (
            <AppMarker
              coordinate={{ latitude: lat, longitude: lng }}
              title="Embarque"
              variant="destination"
              etaMin={etaOk ? Math.max(1, Math.round(etaNum)) : null}
              label="Chegada"
            />
          ) : ride.status === 'searching' || ride.status === 'driver_arrived' ? (
            <AppMarker coordinate={{ latitude: lat, longitude: lng }} title="Embarque" variant="origin" />
          ) : null}
          {ride.status === 'driver_arrived' || ride.status === 'in_progress' ? (
            <AppMarker
              coordinate={{ latitude: destLat, longitude: destLng }}
              title="Destino"
              variant="destination"
              etaMin={ride.status === 'in_progress' && etaOk ? Math.max(1, Math.round(etaNum)) : null}
              label={ride.status === 'in_progress' ? 'Chegada' : undefined}
            />
          ) : null}
          {showDriverOnMap ? (
            <AppMarker coordinate={driverLoc!} title="Motorista" variant="driver" />
          ) : null}
          <AppRoute coordinates={routeCoords} />
        </AppMap>

        <NavBanner mensagem={canceled || noDrivers ? null : mensagemPassageiro(ride)} />

        {!seguindo ? (
          <Pressable style={styles.recentralizar} onPress={() => setSeguindo(true)}>
            <Text style={styles.recentralizarTexto}>Recentralizar</Text>
          </Pressable>
        ) : null}
      </View>

      <View style={styles.sheet}>
        <View style={styles.handle} />
        {/* rola quando não couber (tela pequena ou letra grande), sem engolir o mapa */}
        <ScrollView style={styles.sheetRolagem} contentContainerStyle={styles.sheetConteudo}>

        <EsperaContador ride={ride} />

        {ride.prepaid && ['accepted', 'driver_arrived'].includes(ride.status) ? (
          <View style={{ backgroundColor: '#FFF8DB', borderRadius: 10, padding: 10, marginBottom: 8 }}>
            {ride.payment_status === 'paid' ? (
              <Text style={{ color: theme.ink, fontWeight: '700' }}>✓ Pago. {ride.en_route_at ? 'O motorista está a caminho.' : 'Aguardando o motorista sair.'}</Text>
            ) : (
              <>
                <Text style={{ color: theme.ink, fontWeight: '700', marginBottom: 8 }}>Corrida longa: o pagamento é antecipado. O motorista só sai depois que você pagar.</Text>
                <Pressable style={{ backgroundColor: theme.amber, borderRadius: 12, paddingVertical: 14, alignItems: 'center' }} onPress={() => onPay(ride)}>
                  <Text style={{ color: theme.ink, fontWeight: '800', fontSize: 16 }}>Pagar corrida agora</Text>
                </Pressable>
              </>
            )}
          </View>
        ) : null}

        {['accepted', 'driver_arrived', 'in_progress', 'awaiting_payment'].includes(ride.status) ? <AcoesCorrida rideId={ride.id} papel="passenger" telefone={ride.driver?.user?.phone} /> : null}

        {ride.status === 'in_progress' ? <AdicionaisPassageiro rideId={ride.id} ativo /> : null}

        {canceled ? (
          <Text style={styles.headline}>
            {ride.status === 'canceled_by_driver' ? 'O motorista cancelou a corrida' : 'Corrida cancelada'}
          </Text>
        ) : hasDriver ? (
          <View style={styles.headRow}>
            <View style={{ flex: 1 }}>
              <Text style={styles.headline} numberOfLines={2}>{headline}</Text>
              <Text style={styles.headSub}>{headSub}</Text>
            </View>
            {etaBox != null ? (
              <View style={styles.etaBox}>
                <Text style={styles.etaNum}>{etaBox}</Text>
                <Text style={styles.etaUnit}>min</Text>
              </View>
            ) : null}
          </View>
        ) : (
          <View style={styles.headRow}>
            {isSearching ? <ActivityIndicator color={theme.ink} style={styles.statusSpinner} /> : null}
            <Text style={[styles.headline, { flex: 1 }]}>
              {isSearching
                ? ride.canceled_reason?.startsWith('Motorista anterior')
                  ? 'O motorista cancelou. Procurando outro para você...'
                  : 'Procurando motorista próximo...'
                : 'Nenhum motorista disponível'}
            </Text>
          </View>
        )}

        {noDrivers && (ride.needs?.length ?? 0) > 0 ? (
          <Text style={styles.headSub}>
            Nenhum motorista online atende: {ride.needs!.map(rotuloNecessidade).join(', ')}. Tente de novo sem essa opção ou mais tarde.
          </Text>
        ) : null}

        {hasDriver && !canceled ? (
          <View style={styles.driverRow}>
            <View style={styles.avatar}>
              <Text style={styles.avatarText}>{(ride.driver?.user?.name ?? 'M').charAt(0).toUpperCase()}</Text>
              {ratingTxt ? (
                <View style={styles.ratingPill}>
                  <Text style={styles.ratingTxt}>{ratingTxt} ★</Text>
                </View>
              ) : null}
            </View>
            <View style={styles.vehicleCol}>
              <Text style={styles.plate}>{vehicle?.plate ?? '—'}</Text>
              <Text style={styles.vehicleTxt} numberOfLines={1}>
                {[vehicle?.model, vehicle?.color].filter(Boolean).join(' · ') || ride.driver?.user?.name}
              </Text>
            </View>
          </View>
        ) : null}

        <View style={styles.divider} />

        {ride.origin_address ? (
          <View style={styles.addressRow}>
            <View style={styles.pinDotBlack} />
            <Text style={styles.addressText} numberOfLines={2}>
              {ride.origin_address}
            </Text>
          </View>
        ) : null}

        {ride.destination_address ? (
          <View style={styles.addressRow}>
            <View style={styles.pinDotRed} />
            <Text style={styles.addressText} numberOfLines={2}>
              {ride.destination_address}
            </Text>
          </View>
        ) : null}

        <View style={styles.fareRow}>
          <Text style={styles.fareLabel}>Valor da corrida</Text>
          <Text style={styles.fareValor}>{formatBrl(Number(ride.final_fare ?? ride.estimated_fare ?? 0))}</Text>
        </View>

        {finished ? (
          <Pressable style={styles.retryBtn} onPress={onFinish}>
            <Text style={styles.retryBtnText}>Voltar e pedir outra corrida</Text>
          </Pressable>
        ) : viagemIniciada ? null : (
          <Pressable style={styles.cancel} onPress={cancel} disabled={loading}>
            {loading ? (
              <ActivityIndicator color={theme.danger} />
            ) : (
              <Text style={styles.cancelText}>Cancelar corrida</Text>
            )}
          </Pressable>
        )}
        </ScrollView>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: theme.bg },
  mapWrap: { flex: 1, position: 'relative' },
  map: { flex: 1 },
  recentralizar: {
    position: 'absolute',
    right: 12,
    bottom: 16,
    backgroundColor: '#fff',
    borderRadius: 22,
    paddingHorizontal: 16,
    paddingVertical: 11,
    elevation: 6,
  },
  recentralizarTexto: { fontWeight: '700', color: theme.ink, fontSize: 13 },
  fareRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 10 },
  fareLabel: { fontSize: 14, color: theme.textSecondary, fontWeight: '600' },
  fareValor: { fontSize: 20, fontWeight: '800', color: theme.ink },
  sheet: {
    backgroundColor: theme.paper,
    borderTopLeftRadius: 22,
    borderTopRightRadius: 22,
    paddingHorizontal: 20,
    paddingTop: 12,
    maxHeight: '80%',
    shadowColor: '#000',
    shadowOpacity: 0.08,
    shadowRadius: 12,
    elevation: 8,
  },
  sheetRolagem: { flexGrow: 0, flexShrink: 1 },
  sheetConteudo: { paddingBottom: 20 },
  handle: { alignSelf: 'center', width: 40, height: 4, borderRadius: 2, backgroundColor: '#D4D4D4', marginBottom: 12 },
  statusSpinner: { marginRight: 8 },
  headRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  headline: { fontSize: 20, fontWeight: '800', color: theme.ink },
  headSub: { fontSize: 13, color: theme.textSecondary, marginTop: 2 },
  etaBox: {
    backgroundColor: theme.amber,
    borderRadius: 10,
    minWidth: 64,
    paddingVertical: 8,
    paddingHorizontal: 12,
    alignItems: 'center',
  },
  etaNum: { fontSize: 26, fontWeight: '800', color: theme.ink, lineHeight: 28 },
  etaUnit: { fontSize: 12, fontWeight: '700', color: theme.ink },
  driverRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 14,
    paddingTop: 14,
    borderTopWidth: 1,
    borderTopColor: theme.line,
  },
  avatar: {
    width: 64,
    height: 64,
    borderRadius: 32,
    backgroundColor: theme.ink,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarText: { color: theme.amber, fontWeight: '800', fontSize: 26 },
  ratingPill: {
    position: 'absolute',
    bottom: -8,
    backgroundColor: theme.paper,
    borderRadius: 10,
    paddingHorizontal: 6,
    paddingVertical: 1,
    borderWidth: 1,
    borderColor: theme.line,
  },
  ratingTxt: { fontSize: 11, fontWeight: '700', color: theme.ink },
  vehicleCol: { alignItems: 'flex-end', flex: 1, marginLeft: 12 },
  plate: { fontSize: 24, fontWeight: '800', color: theme.ink, letterSpacing: 1 },
  vehicleTxt: { fontSize: 14, color: theme.textSecondary, marginTop: 2 },
  divider: { height: 1, backgroundColor: theme.line, marginTop: 14 },
  addressRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
    marginTop: 8,
  },
  pinDotBlack: {
    width: 10,
    height: 10,
    borderRadius: 5,
    backgroundColor: '#111',
    borderWidth: 2,
    borderColor: '#fff',
    marginTop: 3,
    shadowColor: '#000',
    shadowOpacity: 0.2,
    shadowRadius: 2,
  },
  pinDotRed: {
    width: 10,
    height: 10,
    borderRadius: 2,
    backgroundColor: theme.danger,
    borderWidth: 2,
    borderColor: '#fff',
    marginTop: 3,
    shadowColor: '#000',
    shadowOpacity: 0.2,
    shadowRadius: 2,
  },
  addressText: { flex: 1, fontSize: 13, color: theme.textSecondary, lineHeight: 18 },
  meta: { fontSize: 13, color: theme.textSecondary, marginBottom: 6, lineHeight: 18 },
  fare: { fontSize: 15, color: theme.textSecondary, marginTop: 4 },
  cancel: { marginTop: 8, alignItems: 'center', paddingVertical: 8 },
  cancelText: { color: theme.danger, fontWeight: '600', fontSize: 15 },
  retryBtn: {
    marginTop: 16,
    backgroundColor: theme.amber,
    borderRadius: 13,
    padding: 14,
    alignItems: 'center',
  },
  retryBtnText: { color: theme.ink, fontWeight: '700' },
});
