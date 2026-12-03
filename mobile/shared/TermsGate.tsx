import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { api } from './api';
import { theme } from './theme';

type Props = {
  /** Há usuário logado? Sem login, passa direto (a tela de entrada aparece). */
  logado: boolean;
  userId?: string;
  onLogout: () => void;
  children: React.ReactNode;
};

/**
 * Termos de uso com aceite obrigatório em duas etapas, para provar que a própria pessoa leu e concordou:
 *  1) leu até o fim e marcou "Li e concordo";
 *  2) confirmou digitando o próprio nome completo (o servidor confere com o cadastro).
 * Enquanto não aceitar a versão atual, o app não passa daqui. O servidor também barra pedir corrida, ficar online
 * e aceitar corrida sem o aceite.
 */
export default function TermsGate({ logado, userId, onLogout, children }: Props) {
  const [estado, setEstado] = useState<'carregando' | 'aceito' | 'pendente' | 'erro'>('carregando');
  const [versao, setVersao] = useState('');
  const [texto, setTexto] = useState('');
  const [etapa, setEtapa] = useState<1 | 2>(1);
  const [leuTudo, setLeuTudo] = useState(false);
  const [concordo, setConcordo] = useState(false);
  const [nome, setNome] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const passo1Em = useRef<string>('');

  const carregar = useCallback(async () => {
    if (!logado) return;
    setEstado('carregando');
    try {
      const st = await api.termsStatus();
      setVersao(st.version);
      setTexto(st.text);
      setEstado(st.accepted ? 'aceito' : 'pendente');
    } catch {
      setEstado('erro');
    }
  }, [logado, userId]);

  useEffect(() => {
    setEtapa(1);
    setLeuTudo(false);
    setConcordo(false);
    setNome('');
    setErro(null);
    void carregar();
  }, [carregar]);

  if (!logado || estado === 'aceito') return <>{children}</>;

  if (estado === 'carregando') {
    return (
      <View style={styles.centro}>
        <ActivityIndicator size="large" color={theme.amber} />
      </View>
    );
  }

  if (estado === 'erro') {
    return (
      <View style={styles.centro}>
        <Text style={styles.titulo}>Não foi possível carregar os termos</Text>
        <Text style={styles.sub}>Verifique a internet e tente de novo.</Text>
        <Pressable style={styles.botao} onPress={() => void carregar()}>
          <Text style={styles.botaoTxt}>Tentar de novo</Text>
        </Pressable>
        <Pressable onPress={onLogout} style={styles.sair}>
          <Text style={styles.sairTxt}>Sair</Text>
        </Pressable>
      </View>
    );
  }

  const enviar = async () => {
    setErro(null);
    setEnviando(true);
    try {
      await api.acceptTerms({ version: versao, step1_at: passo1Em.current, signed_name: nome.trim() });
      setEstado('aceito');
    } catch (e: unknown) {
      setErro(e instanceof Error ? e.message : 'Não foi possível registrar o aceite.');
    } finally {
      setEnviando(false);
    }
  };

  return (
    <KeyboardAvoidingView style={styles.wrap} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={styles.topo}>
        <Text style={styles.topoTitulo}>Termos de uso</Text>
        <Text style={styles.topoSub}>Etapa {etapa} de 2 · leitura e aceite obrigatórios</Text>
      </View>

      {etapa === 1 ? (
        <>
          <ScrollView
            style={styles.leitura}
            contentContainerStyle={styles.leituraConteudo}
            scrollEventThrottle={64}
            onScroll={(e) => {
              const { layoutMeasurement, contentOffset, contentSize } = e.nativeEvent;
              if (layoutMeasurement.height + contentOffset.y >= contentSize.height - 40) setLeuTudo(true);
            }}
            onContentSizeChange={(_w, h) => {
              // texto curto que cabe na tela: já foi lido por inteiro
              if (h < 380) setLeuTudo(true);
            }}
          >
            <Text style={styles.texto}>{texto}</Text>
          </ScrollView>
          <View style={styles.rodape}>
            {!leuTudo ? <Text style={styles.dica}>Role até o fim do texto para continuar.</Text> : null}
            <Pressable
              style={styles.checkLinha}
              disabled={!leuTudo}
              onPress={() => setConcordo((v) => !v)}
              accessibilityRole="checkbox"
              accessibilityState={{ checked: concordo, disabled: !leuTudo }}
            >
              <View style={[styles.caixa, concordo && styles.caixaOn, !leuTudo && styles.caixaOff]}>
                {concordo ? <Text style={styles.caixaTick}>✓</Text> : null}
              </View>
              <Text style={[styles.checkTxt, !leuTudo && { opacity: 0.5 }]}>Li os termos e concordo com todas as regras.</Text>
            </Pressable>
            <Pressable
              style={[styles.botao, !(leuTudo && concordo) && styles.botaoOff]}
              disabled={!(leuTudo && concordo)}
              onPress={() => {
                passo1Em.current = new Date().toISOString();
                setEtapa(2);
              }}
            >
              <Text style={styles.botaoTxt}>Continuar</Text>
            </Pressable>
            <Pressable onPress={onLogout} style={styles.sair}>
              <Text style={styles.sairTxt}>Sair do app</Text>
            </Pressable>
          </View>
        </>
      ) : (
        <ScrollView contentContainerStyle={styles.etapa2} keyboardShouldPersistTaps="handled">
          <Text style={styles.titulo}>Confirme que é você</Text>
          <Text style={styles.sub}>
            Para registrar o seu aceite, digite o seu nome completo, igual ao do cadastro. Ficam gravados a data, a hora, o
            nome digitado, o aparelho e a versão dos termos.
          </Text>
          <TextInput
            style={styles.campo}
            value={nome}
            onChangeText={setNome}
            placeholder="Seu nome completo"
            placeholderTextColor={theme.textMuted}
            autoCapitalize="words"
            autoCorrect={false}
          />
          {erro ? <Text style={styles.erro}>{erro}</Text> : null}
          <Pressable style={[styles.botao, (nome.trim().length < 3 || enviando) && styles.botaoOff]} disabled={nome.trim().length < 3 || enviando} onPress={() => void enviar()}>
            {enviando ? <ActivityIndicator color={theme.ink} /> : <Text style={styles.botaoTxt}>Confirmar e aceitar</Text>}
          </Pressable>
          <Pressable onPress={() => setEtapa(1)} style={styles.sair}>
            <Text style={styles.sairTxt}>Voltar e reler os termos</Text>
          </Pressable>
        </ScrollView>
      )}
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  wrap: { flex: 1, backgroundColor: theme.bg },
  centro: { flex: 1, backgroundColor: theme.bg, alignItems: 'center', justifyContent: 'center', padding: 24 },
  topo: { backgroundColor: theme.ink, paddingTop: 48, paddingBottom: 14, paddingHorizontal: 18 },
  topoTitulo: { color: '#fff', fontSize: 20, fontWeight: '800' },
  topoSub: { color: '#D6DAE0', fontSize: 12, marginTop: 2 },
  leitura: { flex: 1 },
  leituraConteudo: { padding: 18 },
  texto: { color: theme.text, fontSize: 14, lineHeight: 21 },
  rodape: { backgroundColor: theme.paper, padding: 16, borderTopWidth: 1, borderTopColor: theme.line },
  dica: { color: theme.textSecondary, fontSize: 12, textAlign: 'center', marginBottom: 8 },
  checkLinha: { flexDirection: 'row', alignItems: 'center', marginBottom: 12 },
  caixa: { width: 26, height: 26, borderRadius: 6, borderWidth: 2, borderColor: theme.ink, alignItems: 'center', justifyContent: 'center', marginRight: 10 },
  caixaOn: { backgroundColor: theme.amber, borderColor: theme.amber },
  caixaOff: { borderColor: theme.line },
  caixaTick: { color: theme.ink, fontWeight: '900', fontSize: 16 },
  checkTxt: { flex: 1, color: theme.text, fontSize: 14, fontWeight: '600' },
  botao: { backgroundColor: theme.amber, borderRadius: 14, paddingVertical: 16, alignItems: 'center', alignSelf: 'stretch' },
  botaoOff: { opacity: 0.4 },
  botaoTxt: { color: theme.ink, fontWeight: '800', fontSize: 16 },
  sair: { alignItems: 'center', paddingVertical: 12 },
  sairTxt: { color: theme.textSecondary, fontSize: 13, textDecorationLine: 'underline' },
  titulo: { fontSize: 20, fontWeight: '800', color: theme.ink, textAlign: 'center' },
  sub: { color: theme.textSecondary, fontSize: 14, textAlign: 'center', marginVertical: 12, lineHeight: 20 },
  etapa2: { padding: 22, paddingTop: 30 },
  campo: { backgroundColor: '#fff', borderRadius: 12, borderWidth: 1, borderColor: theme.line, paddingHorizontal: 14, paddingVertical: 14, fontSize: 16, color: theme.text, marginBottom: 12 },
  erro: { color: theme.danger, fontSize: 13, marginBottom: 10, textAlign: 'center' },
});
