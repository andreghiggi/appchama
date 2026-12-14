import React, { useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { api } from '../../../shared/api';
import { formatBrl } from '../../../shared/fare';
import { theme } from '../../../shared/theme';
import type { Ride } from '../../../shared/types';

type Props = {
  ride: Ride;
  onDone: () => void;
};

export default function RatingScreen({ ride, onDone }: Props) {
  const [pref, setPref] = useState<'favorite' | 'blocked' | 'none'>('none');
  const marcar = async (kind: 'favorite' | 'blocked') => {
    const novo = pref === kind ? 'none' : kind;
    try {
      await api.setDriverPref(ride.id, novo);
      setPref(novo);
    } catch (e: unknown) {
      Alert.alert('Erro', e instanceof Error ? e.message : 'Não foi possível salvar.');
    }
  };
  const [score, setScore] = useState(5);
  const [comment, setComment] = useState('');

  const submit = async () => {
    try {
      await api.rateRide(ride.id, score, comment);
      Alert.alert('Obrigado!', 'Avaliação enviada.');
      onDone();
    } catch (e: unknown) {
      Alert.alert('Erro', e instanceof Error ? e.message : 'Falha ao avaliar');
    }
  };

  return (
    <ScrollView style={styles.fundo} contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      <Text style={styles.title}>Como foi a corrida?</Text>
      <Text style={styles.fareLine}>
        Valor pago: {formatBrl(Number(ride.final_fare ?? ride.estimated_fare ?? 0))}
      </Text>
      <View style={styles.stars}>
        {[1, 2, 3, 4, 5].map((n) => (
          <Pressable key={n} onPress={() => setScore(n)}>
            <Text style={[styles.star, n <= score && styles.starOn]}>★</Text>
          </Pressable>
        ))}
      </View>
      <TextInput
        style={styles.input}
        placeholder="Comentário (opcional)"
        value={comment}
        onChangeText={setComment}
      />
      {ride.driver ? (
        <View style={{ flexDirection: 'row', gap: 10, justifyContent: 'center', marginBottom: 12 }}>
          <Pressable onPress={() => marcar('favorite')} style={{ padding: 10, borderRadius: 12, borderWidth: 1, borderColor: theme.line, backgroundColor: pref === 'favorite' ? theme.amber : theme.paper }}>
            <Text style={{ fontWeight: '700', color: theme.ink }}>{pref === 'favorite' ? '★ Favorito' : '☆ Favoritar motorista'}</Text>
          </Pressable>
          <Pressable onPress={() => marcar('blocked')} style={{ padding: 10, borderRadius: 12, borderWidth: 1, borderColor: theme.line, backgroundColor: pref === 'blocked' ? '#D32F2F' : theme.paper }}>
            <Text style={{ fontWeight: '700', color: pref === 'blocked' ? '#fff' : theme.ink }}>{pref === 'blocked' ? 'Bloqueado' : 'Não quero este motorista'}</Text>
          </Pressable>
        </View>
      ) : null}
      <Pressable style={styles.button} onPress={submit}>
        <Text style={styles.buttonText}>Enviar avaliação</Text>
      </Pressable>
      <Pressable style={styles.skip} onPress={onDone} hitSlop={8}>
        <Text style={styles.skipText}>Agora não</Text>
      </Pressable>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  fundo: { flex: 1, backgroundColor: theme.bg },
  // com rolagem: em celular pequeno, letra grande ou teclado aberto nada fica cortado
  container: { flexGrow: 1, padding: 24, justifyContent: 'center' },
  title: { fontSize: 22, fontWeight: '700', color: theme.ink, marginBottom: 8 },
  fareLine: { fontSize: 15, color: theme.textSecondary, marginBottom: 16 },
  stars: { flexDirection: 'row', gap: 8, marginBottom: 16 },
  star: { fontSize: 36, color: theme.line },
  starOn: { color: theme.amberDark },
  input: {
    backgroundColor: theme.paper,
    borderRadius: 12,
    padding: 12,
    marginBottom: 16,
    borderWidth: 1,
    borderColor: theme.line,
  },
  button: {
    backgroundColor: theme.amber,
    borderRadius: 13,
    padding: 14,
    alignItems: 'center',
  },
  buttonText: { color: theme.ink, fontWeight: '700' },
  skip: { alignItems: 'center', paddingVertical: 14 },
  skipText: { color: theme.textSecondary, fontSize: 14, textDecorationLine: 'underline' },
});
