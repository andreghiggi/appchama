import React, { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { formatBrl } from './fare';
import { theme } from './theme';
import type { Ride } from './types';

/** Depois do "Cheguei": contador de espera, com a tolerância e o valor por minuto da cidade (só aparece se a regra estiver ligada). */
export default function EsperaContador({ ride }: { ride: Ride }) {
  const cidade = ride.city as unknown as { wait_rule_enabled?: boolean; wait_free_min?: number; wait_fee_per_min?: number | string; wait_max_min?: number } | undefined;
  const [agora, setAgora] = useState(Date.now());
  useEffect(() => {
    const t = setInterval(() => setAgora(Date.now()), 1000);
    return () => clearInterval(t);
  }, []);

  if (ride.status !== 'driver_arrived' || !ride.arrived_at || !cidade?.wait_rule_enabled || ride.prepaid) return null;
  const seg = Math.max(0, Math.floor((agora - new Date(ride.arrived_at).getTime()) / 1000));
  const livre = (cidade.wait_free_min ?? 3) * 60;
  const porMin = Number(cidade.wait_fee_per_min ?? 0);
  const cobrados = Math.max(0, Math.min(cidade.wait_max_min ?? 20, Math.ceil(seg / 60) - (cidade.wait_free_min ?? 3)));
  const mm = String(Math.floor(seg / 60)).padStart(2, '0');
  const ss = String(seg % 60).padStart(2, '0');

  return (
    <View style={[styles.caixa, seg > livre && styles.alerta]}>
      <Text style={styles.tempo}>Espera {mm}:{ss}</Text>
      <Text style={styles.texto}>
        {seg <= livre
          ? `Grátis até ${cidade.wait_free_min ?? 3} min. Depois ${formatBrl(porMin)} por minuto.`
          : `Passou da tolerância: ${formatBrl(cobrados * porMin)} de espera serão somados à corrida.`}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  caixa: { backgroundColor: '#FFF8DB', borderRadius: 10, padding: 10, marginBottom: 8 },
  alerta: { backgroundColor: '#FDE2E0' },
  tempo: { fontWeight: '800', fontSize: 18, color: theme.ink },
  texto: { color: theme.ink, fontSize: 12, marginTop: 2 },
});
