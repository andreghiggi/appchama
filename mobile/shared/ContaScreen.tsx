import React from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { ExcluirConta } from './ExcluirConta';
import { theme } from './theme';

type Props = {
  nome?: string | null;
  detalhe?: string | null;
  onSair: () => void;
  onContaExcluida: () => void | Promise<void>;
};

/** Perfil: quem está logado, sair e excluir a conta (as lojas exigem a exclusão à vista). */
export default function ContaScreen({ nome, detalhe, onSair, onContaExcluida }: Props) {
  return (
    <ScrollView style={styles.tela} contentContainerStyle={{ padding: 20 }}>
      <View style={styles.cartao}>
        <Text style={styles.nome}>{nome ?? 'Minha conta'}</Text>
        {detalhe ? <Text style={styles.detalhe}>{detalhe}</Text> : null}
      </View>
      <Pressable style={styles.sair} onPress={onSair} accessibilityRole="button">
        <Text style={styles.sairTexto}>Sair do app</Text>
      </Pressable>
      <View style={styles.zona}>
        <Text style={styles.zonaTitulo}>Excluir conta</Text>
        <Text style={styles.zonaTexto}>Apaga seus dados pessoais do Vai de 55. Pedimos uma confirmação antes.</Text>
        <ExcluirConta onExcluida={onContaExcluida} />
      </View>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  tela: { flex: 1, backgroundColor: theme.bg },
  cartao: { backgroundColor: theme.paper, borderRadius: 16, padding: 18, borderWidth: 1, borderColor: theme.line },
  nome: { fontSize: 18, fontWeight: '700', color: theme.ink },
  detalhe: { marginTop: 4, color: theme.textSecondary },
  sair: { marginTop: 14, backgroundColor: theme.paper, borderRadius: 13, borderWidth: 1, borderColor: theme.line, padding: 14, alignItems: 'center' },
  sairTexto: { fontWeight: '700', color: theme.ink },
  zona: { marginTop: 28, backgroundColor: theme.paper, borderRadius: 16, padding: 18, borderWidth: 1, borderColor: '#FECACA' },
  zonaTitulo: { fontWeight: '700', color: '#B91C1C', fontSize: 15 },
  zonaTexto: { marginTop: 4, color: theme.textSecondary, fontSize: 13 },
});
