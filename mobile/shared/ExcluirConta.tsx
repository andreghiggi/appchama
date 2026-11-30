import React, { useState } from 'react';
import { Alert, Platform, Pressable, StyleSheet, Text } from 'react-native';
import { api } from './api';

/** "Excluir minha conta": exigido pelas lojas. Pede confirmação, apaga no servidor e sai do app. */
export function ExcluirConta({ onExcluida, claro = false }: { onExcluida: () => void | Promise<void>; claro?: boolean }) {
  const [enviando, setEnviando] = useState(false);

  const excluir = async () => {
    setEnviando(true);
    try {
      await api.deleteAccount();
      Alert.alert('Conta excluída', 'Seus dados pessoais foram apagados.');
      await onExcluida();
    } catch (e) {
      Alert.alert('Não foi possível excluir', e instanceof Error ? e.message : 'Tente de novo em instantes.');
    } finally {
      setEnviando(false);
    }
  };

  const perguntar = () => {
    const titulo = 'Excluir sua conta?';
    const texto = 'Seu nome, telefone, e-mail, CPF, endereços e documentos serão apagados e você sai do app. O histórico de corridas fica guardado sem identificação, como a lei exige. Não dá para desfazer.';
    if (Platform.OS === 'web') {
      if ((globalThis as { confirm?: (m: string) => boolean }).confirm?.(`${titulo}\n\n${texto}`)) void excluir();
      return;
    }
    Alert.alert(titulo, texto, [
      { text: 'Voltar', style: 'cancel' },
      { text: 'Excluir minha conta', style: 'destructive', onPress: () => void excluir() },
    ]);
  };

  return (
    <Pressable onPress={perguntar} disabled={enviando} accessibilityRole="button" style={styles.botao} hitSlop={8}>
      <Text style={[styles.texto, claro && styles.textoClaro]}>{enviando ? 'Excluindo…' : 'Excluir minha conta'}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  botao: { alignSelf: 'center', paddingVertical: 14, paddingHorizontal: 12, marginTop: 8 },
  texto: { color: '#B91C1C', fontSize: 14, textDecorationLine: 'underline' },
  textoClaro: { color: '#FCA5A5' },
});
