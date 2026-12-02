import React, { useEffect, useState } from 'react';
import { ActivityIndicator, BackHandler, Pressable, ScrollView, StyleSheet, Text, TextInput } from 'react-native';
import { api } from '../../../shared/api';
import { theme } from '../../../shared/theme';
import type { User } from '../../../shared/types';

type Props = {
  telefoneInicial: string;
  onBack: () => void;
  onDone: (token: string, user: User, telefone: string, senha: string) => Promise<void>;
};

/** Esqueci minha senha: telefone, código por SMS e senha nova. */
export default function ResetPasswordScreen({ telefoneInicial, onBack, onDone }: Props) {
  const [telefone, setTelefone] = useState(telefoneInicial);
  const [codigo, setCodigo] = useState('');
  const [senha, setSenha] = useState('');
  const [repetida, setRepetida] = useState('');
  const [enviado, setEnviado] = useState(false);
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);

  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      onBack();
      return true;
    });
    return () => sub.remove();
  }, [onBack]);

  const pedirCodigo = async () => {
    if (telefone.trim().length < 10) {
      setErro('Informe o telefone com DDD.');
      return;
    }
    setOcupado(true);
    setErro(null);
    try {
      const r = await api.sendOtp(telefone.trim(), 'login', 'driver');
      if (r.user_exists === false) {
        setErro('Não encontramos cadastro de motorista com este telefone.');
        return;
      }
      setEnviado(true);
      if (r.debug_code) setCodigo(r.debug_code);
    } catch (e: unknown) {
      setErro(e instanceof Error ? e.message : 'Não foi possível enviar o código.');
    } finally {
      setOcupado(false);
    }
  };

  const salvar = async () => {
    if (codigo.trim().length !== 6) return setErro('Digite os 6 números do código.');
    if (senha.length < 6) return setErro('A senha precisa ter pelo menos 6 caracteres.');
    if (senha !== repetida) return setErro('As senhas não conferem.');
    setOcupado(true);
    setErro(null);
    try {
      const r = await api.resetPassword(telefone.trim(), codigo.trim(), 'driver', senha, repetida);
      await onDone(r.token, r.user, telefone.trim(), senha);
    } catch (e: unknown) {
      setErro(e instanceof Error ? e.message : 'Não foi possível salvar a senha.');
      setOcupado(false);
    }
  };

  return (
    <ScrollView style={styles.fundo} contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      <Pressable onPress={onBack} style={styles.voltar} hitSlop={16}>
        <Text style={styles.link}>← Voltar</Text>
      </Pressable>
      <Text style={styles.titulo}>Redefinir senha</Text>
      <Text style={styles.texto}>
        {enviado
          ? 'Enviamos um código por SMS. Digite o código e crie a senha nova.'
          : 'Informe o telefone do seu cadastro. Vamos enviar um código por SMS.'}
      </Text>

      <TextInput
        style={styles.input}
        placeholder="Telefone com DDD"
        value={telefone}
        onChangeText={setTelefone}
        keyboardType="phone-pad"
        editable={!enviado}
      />

      {enviado ? (
        <>
          <TextInput
            style={styles.input}
            placeholder="Código do SMS"
            value={codigo}
            onChangeText={(v) => setCodigo(v.replace(/\D/g, '').slice(0, 6))}
            keyboardType="number-pad"
            maxLength={6}
          />
          <TextInput style={styles.input} placeholder="Nova senha (mínimo 6)" value={senha} onChangeText={setSenha} secureTextEntry autoCapitalize="none" />
          <TextInput style={styles.input} placeholder="Repita a nova senha" value={repetida} onChangeText={setRepetida} secureTextEntry autoCapitalize="none" />
        </>
      ) : null}

      {erro ? <Text style={styles.erro}>{erro}</Text> : null}

      <Pressable style={styles.botao} onPress={enviado ? salvar : pedirCodigo} disabled={ocupado}>
        {ocupado ? (
          <ActivityIndicator color={theme.ink} />
        ) : (
          <Text style={styles.botaoTexto}>{enviado ? 'Salvar senha e entrar' : 'Enviar código'}</Text>
        )}
      </Pressable>

      {enviado ? (
        <Pressable
          style={styles.outro}
          hitSlop={8}
          onPress={() => {
            setEnviado(false);
            setCodigo('');
            setErro(null);
          }}
        >
          <Text style={styles.link}>Não recebi o código / trocar o telefone</Text>
        </Pressable>
      ) : null}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  fundo: { flex: 1, backgroundColor: theme.ink },
  container: { flexGrow: 1, justifyContent: 'center', padding: 24 },
  voltar: { alignSelf: 'flex-start', paddingVertical: 8, marginBottom: 8 },
  link: { color: '#fff', fontWeight: '700', textAlign: 'center' },
  titulo: { color: '#fff', fontSize: 24, fontWeight: '800', marginBottom: 8 },
  texto: { color: '#E6E8EB', lineHeight: 20, marginBottom: 16 },
  input: { backgroundColor: '#fff', borderRadius: 12, padding: 14, marginBottom: 12, color: theme.text },
  erro: { color: '#FCA5A5', fontWeight: '600', marginBottom: 12 },
  botao: { backgroundColor: theme.amber, borderRadius: 13, padding: 16, alignItems: 'center' },
  botaoTexto: { color: theme.ink, fontWeight: '800' },
  outro: { alignItems: 'center', paddingVertical: 14 },
});
