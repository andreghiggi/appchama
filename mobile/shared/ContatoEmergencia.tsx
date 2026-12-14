import React, { useEffect, useState } from 'react';
import { Alert, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { api } from './api';
import { theme } from './theme';

/** Contato de emergência do passageiro: recebe o link da viagem quando ele aperta o SOS. */
export default function ContatoEmergencia() {
  const [nome, setNome] = useState('');
  const [fone, setFone] = useState('');
  const [salvando, setSalvando] = useState(false);

  useEffect(() => {
    api.me().then((u) => {
      setNome(u.emergency_name ?? '');
      setFone(u.emergency_phone ? u.emergency_phone.replace(/^55/, '') : '');
    }).catch(() => undefined);
  }, []);

  const salvar = async () => {
    const digitos = fone.replace(/\D/g, '');
    if (digitos && (digitos.length < 10 || digitos.length > 11)) {
      Alert.alert('Telefone inválido', 'Informe DDD + número, por exemplo 51 99999-0000.');
      return;
    }
    setSalvando(true);
    try {
      await api.updateProfile({ emergency_name: nome.trim() || null, emergency_phone: digitos ? `55${digitos}` : null });
      Alert.alert('Salvo', digitos ? 'Seu contato de emergência foi salvo.' : 'Contato de emergência removido.');
    } catch (e) {
      Alert.alert('Não foi possível salvar', e instanceof Error ? e.message : 'Tente de novo.');
    } finally {
      setSalvando(false);
    }
  };

  return (
    <View style={styles.caixa}>
      <Text style={styles.titulo}>Contato de emergência</Text>
      <Text style={styles.dica}>Quem recebe o link da sua viagem quando você aperta o SOS.</Text>
      <TextInput style={styles.campo} value={nome} onChangeText={setNome} placeholder="Nome (ex.: Mãe)" placeholderTextColor="#8A93A0" maxLength={80} />
      <TextInput style={styles.campo} value={fone} onChangeText={setFone} placeholder="Telefone com DDD" placeholderTextColor="#8A93A0" keyboardType="phone-pad" maxLength={16} />
      <Pressable style={styles.botao} onPress={salvar} disabled={salvando}>
        <Text style={styles.botaoTexto}>{salvando ? 'Salvando…' : 'Salvar contato'}</Text>
      </Pressable>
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
