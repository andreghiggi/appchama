import React, { useEffect, useState } from 'react';
import { Alert, Pressable, Share, StyleSheet, Text, TextInput, View } from 'react-native';
import { api } from './api';
import { theme } from './theme';

/** Código de indicação: compartilhar o seu e usar o de um amigo (antes da 1ª corrida). */
export default function IndicarAmigos() {
  const [info, setInfo] = useState<{ code: string; discount: number; already_referred: boolean } | null>(null);
  const [codigo, setCodigo] = useState('');
  const [meus, setMeus] = useState<{ code: string; description?: string | null; discount: number }[]>([]);

  const carregar = () => {
    api.getReferral().then(setInfo).catch(() => undefined);
    api.myCoupons().then(setMeus).catch(() => undefined);
  };
  useEffect(carregar, []);

  if (!info) return null;
  const usar = async () => {
    try {
      const r = await api.redeemReferral(codigo.trim());
      Alert.alert('Pronto!', `Você ganhou R$ ${r.discount.toFixed(2).replace('.', ',')} de desconto na sua primeira corrida paga pelo app.`);
      setCodigo('');
      carregar();
    } catch (e) {
      Alert.alert('Código', e instanceof Error ? e.message : 'Não foi possível usar o código.');
    }
  };

  return (
    <View style={styles.caixa}>
      <Text style={styles.titulo}>Indique amigos e ganhe desconto</Text>
      <Text style={styles.dica}>Seu código: <Text style={{ fontWeight: '800' }}>{info.code}</Text>. Quando seu amigo terminar a primeira corrida, vocês dois ganham R$ {info.discount.toFixed(2).replace('.', ',')} (vale em corrida paga pelo app).</Text>
      <Pressable style={styles.botao} onPress={() => Share.share({ message: `Use meu código ${info.code} no Vai de 55 e ganhe desconto na primeira corrida!` })}>
        <Text style={styles.botaoTexto}>Compartilhar meu código</Text>
      </Pressable>
      {!info.already_referred ? (
        <View style={{ flexDirection: 'row', gap: 8 }}>
          <TextInput style={[styles.campo, { flex: 1 }]} value={codigo} onChangeText={setCodigo} placeholder="Código de um amigo" placeholderTextColor="#8A93A0" autoCapitalize="characters" maxLength={12} />
          <Pressable style={styles.botao} onPress={usar}><Text style={styles.botaoTexto}>Usar</Text></Pressable>
        </View>
      ) : null}
      {meus.map((m) => (
        <Text key={m.code} style={styles.dica}>🎟 Cupom {m.code}: R$ {m.discount.toFixed(2).replace('.', ',')} (use ao pedir a corrida)</Text>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  caixa: { marginHorizontal: 16, marginTop: 16, padding: 14, backgroundColor: theme.paper, borderRadius: 14, borderWidth: 1, borderColor: theme.line, gap: 8 },
  titulo: { fontWeight: '700', color: theme.ink, fontSize: 16 },
  dica: { color: theme.textSecondary, fontSize: 12 },
  campo: { borderWidth: 1, borderColor: theme.line, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 9, color: theme.ink, backgroundColor: theme.bg },
  botao: { backgroundColor: theme.amber, borderRadius: 12, padding: 12, alignItems: 'center' },
  botaoTexto: { fontWeight: '700', color: theme.ink },
});
