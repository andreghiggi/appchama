import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, KeyboardAvoidingView, Linking, Modal, Platform, Pressable, Share, StyleSheet, Text, TextInput, View } from 'react-native';
import { api } from './api';
import { requestCurrentLocation } from './location';
import { theme } from './theme';
import type { RideMessage } from './types';

type Props = { rideId: string; papel: 'passenger' | 'driver'; telefone?: string | null };

/** Botões da corrida em andamento: conversar com a outra pessoa, compartilhar a viagem (passageiro) e pedir socorro (SOS). */
export default function AcoesCorrida({ rideId, papel, telefone }: Props) {
  const [chatAberto, setChatAberto] = useState(false);
  const [naoLidas, setNaoLidas] = useState(0);
  const ultimaVista = useRef<string | null>(null);

  // avisa no botão quando chegou mensagem nova (sem abrir o chat)
  useEffect(() => {
    let vivo = true;
    const checar = async () => {
      if (chatAberto) return;
      try {
        const r = await api.getRideMessages(rideId);
        if (!vivo) return;
        const ultima = r[r.length - 1];
        setNaoLidas(ultima && !ultima.mine && ultima.id !== ultimaVista.current ? 1 : 0);
      } catch {
        // sem rede: tenta de novo no próximo ciclo
      }
    };
    void checar();
    const t = setInterval(checar, 15000);
    return () => { vivo = false; clearInterval(t); };
  }, [rideId, chatAberto]);

  const compartilhar = async () => {
    try {
      const { url } = await api.shareRide(rideId);
      await Share.share({ message: `Acompanhe minha viagem em tempo real: ${url}` });
    } catch (e) {
      Alert.alert('Não foi possível compartilhar', e instanceof Error ? e.message : 'Tente de novo.');
    }
  };

  const ligar = () => {
    const numero = (telefone ?? '').replace(/\D/g, '');
    if (!numero) return;
    Alert.alert('Ligar agora?', `Vai abrir o telefone do aparelho para ligar para ${papel === 'passenger' ? 'o motorista' : 'o passageiro'}.`, [
      { text: 'Cancelar', style: 'cancel' },
      { text: 'Ligar', onPress: () => { void Linking.openURL(`tel:+${numero.startsWith('55') ? numero : `55${numero}`}`); } },
    ]);
  };

  const sos = () => {
    Alert.alert('Pedir socorro?', 'Vamos avisar a equipe do aplicativo e preparar uma mensagem com a sua localização para o seu contato de emergência.', [
      { text: 'Cancelar', style: 'cancel' },
      {
        text: 'Pedir SOS',
        style: 'destructive',
        onPress: async () => {
          try {
            let lat: number | undefined;
            let lng: number | undefined;
            try {
              const loc = await requestCurrentLocation();
              lat = loc?.latitude;
              lng = loc?.longitude;
            } catch { /* segue sem localização */ }
            const r = await api.sendSos(rideId, lat, lng);
            const texto = `SOS! Preciso de ajuda. Acompanhe minha viagem: ${r.url}`;
            if (r.emergency_phone) {
              await Linking.openURL(`https://wa.me/${r.emergency_phone.replace(/\D/g, '')}?text=${encodeURIComponent(texto)}`);
            } else {
              Alert.alert('Equipe avisada', 'Cadastre um contato de emergência na aba Ajuda para avisar alguém da sua família também. Se estiver em perigo, ligue 190.');
              await Share.share({ message: texto });
            }
          } catch (e) {
            Alert.alert('Não foi possível enviar o SOS', `${e instanceof Error ? e.message : 'Tente de novo.'} Em perigo, ligue 190.`);
          }
        },
      },
    ]);
  };

  return (
    <View style={styles.linha}>
      <Pressable style={styles.botao} onPress={() => setChatAberto(true)} accessibilityRole="button">
        <Text style={styles.botaoTexto}>💬 Chat{naoLidas > 0 ? ' •' : ''}</Text>
      </Pressable>
      {telefone ? (
        <Pressable style={styles.botao} onPress={ligar} accessibilityRole="button">
          <Text style={styles.botaoTexto}>📞 Ligar</Text>
        </Pressable>
      ) : null}
      {papel === 'passenger' ? (
        <Pressable style={styles.botao} onPress={compartilhar} accessibilityRole="button">
          <Text style={styles.botaoTexto}>📍 Compartilhar</Text>
        </Pressable>
      ) : null}
      <Pressable style={[styles.botao, styles.sos]} onPress={sos} accessibilityRole="button">
        <Text style={[styles.botaoTexto, { color: '#fff' }]}>🆘 SOS</Text>
      </Pressable>
      <ChatModal papel={papel} rideId={rideId} visivel={chatAberto} onFechar={(vista) => { ultimaVista.current = vista; setNaoLidas(0); setChatAberto(false); }} />
    </View>
  );
}

const FRASES: Record<'passenger' | 'driver', string[]> = {
  passenger: ['Estou no portão', 'Estou saindo agora', 'Pode esperar um minuto?', 'Estou de camisa azul'],
  driver: ['Cheguei', 'Estou na frente', 'Chego em 2 minutos', 'Não encontro você, onde está?'],
};

function ChatModal({ rideId, visivel, onFechar, papel }: { rideId: string; visivel: boolean; onFechar: (ultimoId: string | null) => void; papel: 'passenger' | 'driver' }) {
  const [msgs, setMsgs] = useState<RideMessage[]>([]);
  const [texto, setTexto] = useState('');
  const [enviando, setEnviando] = useState(false);
  const lista = useRef<FlatList<RideMessage>>(null);

  const carregar = useCallback(async () => {
    try {
      setMsgs(await api.getRideMessages(rideId));
    } catch {
      // mantém o que já tem
    }
  }, [rideId]);

  useEffect(() => {
    if (!visivel) return;
    void carregar();
    const t = setInterval(carregar, 4000);
    return () => clearInterval(t);
  }, [visivel, carregar]);

  const enviar = async (rapida?: string) => {
    const corpo = (rapida ?? texto).trim();
    if (!corpo) return;
    setEnviando(true);
    try {
      await api.sendRideMessage(rideId, corpo);
      setTexto('');
      await carregar();
      setTimeout(() => lista.current?.scrollToEnd({ animated: true }), 100);
    } catch (e) {
      Alert.alert('Mensagem não enviada', e instanceof Error ? e.message : 'Tente de novo.');
    } finally {
      setEnviando(false);
    }
  };

  const outro = papel === 'passenger' ? 'motorista' : 'passageiro';
  const denunciar = async (bloquear: boolean) => {
    try {
      await api.openSupportTicket('report', `Denúncia do ${outro} enviada pelo chat da corrida${bloquear ? ' (usuário bloqueado)' : ''}. Revisar as mensagens desta corrida.`, rideId);
      if (bloquear) await api.blockFromRide(rideId);
      Alert.alert('Recebido', bloquear ? `A equipe foi avisada e você não será mais pareado com este ${outro}.` : 'A equipe foi avisada e vai analisar em até 24 horas.');
    } catch (e) {
      Alert.alert('Não foi possível enviar', e instanceof Error ? e.message : 'Tente de novo.');
    }
  };
  const abrirDenuncia = () => {
    Alert.alert('Denunciar ou bloquear', `Mensagem ofensiva, assédio ou golpe? A equipe analisa. Ao bloquear, você não recebe mais corridas com este ${outro}.`, [
      { text: 'Cancelar', style: 'cancel' },
      { text: 'Denunciar', onPress: () => { void denunciar(false); } },
      { text: 'Denunciar e bloquear', style: 'destructive', onPress: () => { void denunciar(true); } },
    ]);
  };

  return (
    <Modal visible={visivel} animationType="slide" onRequestClose={() => onFechar(msgs[msgs.length - 1]?.id ?? null)}>
      <KeyboardAvoidingView style={styles.chat} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <View style={styles.chatTopo}>
          <Text style={styles.chatTitulo}>Conversa da corrida</Text>
          <Pressable onPress={abrirDenuncia} hitSlop={10}><Text style={[styles.fechar, { color: '#D32F2F' }]}>Denunciar</Text></Pressable>
          <Pressable onPress={() => onFechar(msgs[msgs.length - 1]?.id ?? null)} hitSlop={10}><Text style={styles.fechar}>Fechar</Text></Pressable>
        </View>
        <FlatList
          ref={lista}
          data={msgs}
          keyExtractor={(m) => m.id}
          contentContainerStyle={{ padding: 12, gap: 8 }}
          onContentSizeChange={() => lista.current?.scrollToEnd({ animated: false })}
          ListEmptyComponent={<Text style={styles.vazio}>Nenhuma mensagem ainda. Escreva para combinar o embarque.</Text>}
          renderItem={({ item }) => (
            <View style={[styles.bolha, item.mine ? styles.minha : styles.dela]}>
              <Text style={styles.bolhaTexto}>{item.body}</Text>
            </View>
          )}
        />
        <View style={styles.frasesLinha}>
          {FRASES[papel].map((f) => (
            <Pressable key={f} style={styles.fraseChip} onPress={() => enviar(f)} disabled={enviando}>
              <Text style={styles.fraseTexto}>{f}</Text>
            </Pressable>
          ))}
        </View>
        <View style={styles.entrada}>
          <TextInput style={styles.campo} value={texto} onChangeText={setTexto} placeholder="Escreva uma mensagem" placeholderTextColor="#8A93A0" maxLength={500} multiline />
          <Pressable style={styles.enviar} onPress={() => enviar()} disabled={enviando}>
            {enviando ? <ActivityIndicator color={theme.ink} /> : <Text style={styles.enviarTexto}>Enviar</Text>}
          </Pressable>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const styles = StyleSheet.create({
  linha: { flexDirection: 'row', gap: 8, marginVertical: 8, flexWrap: 'wrap' },
  botao: { backgroundColor: theme.paper, borderWidth: 1, borderColor: theme.line, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 9 },
  botaoTexto: { fontWeight: '700', color: theme.ink, fontSize: 13 },
  sos: { backgroundColor: '#D32F2F', borderColor: '#D32F2F' },
  chat: { flex: 1, backgroundColor: theme.bg, paddingTop: 36 },
  chatTopo: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: 16, paddingBottom: 10, borderBottomWidth: 1, borderBottomColor: theme.line },
  chatTitulo: { fontSize: 18, fontWeight: '700', color: theme.ink },
  fechar: { color: theme.ink, fontWeight: '700' },
  frasesLinha: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, paddingHorizontal: 12, paddingBottom: 6 },
  fraseChip: { backgroundColor: theme.paper, borderWidth: 1, borderColor: theme.line, borderRadius: 16, paddingHorizontal: 10, paddingVertical: 6 },
  fraseTexto: { fontSize: 12, color: theme.ink, fontWeight: '600' },
  vazio: { textAlign: 'center', color: theme.textSecondary, marginTop: 40 },
  bolha: { maxWidth: '80%', borderRadius: 14, paddingHorizontal: 12, paddingVertical: 8 },
  minha: { alignSelf: 'flex-end', backgroundColor: theme.amber },
  dela: { alignSelf: 'flex-start', backgroundColor: theme.paper, borderWidth: 1, borderColor: theme.line },
  bolhaTexto: { color: theme.ink, fontSize: 15 },
  entrada: { flexDirection: 'row', gap: 8, padding: 10, borderTopWidth: 1, borderTopColor: theme.line, alignItems: 'flex-end' },
  campo: { flex: 1, borderWidth: 1, borderColor: theme.line, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 8, maxHeight: 100, color: theme.ink, backgroundColor: theme.paper },
  enviar: { backgroundColor: theme.amber, borderRadius: 12, paddingHorizontal: 16, paddingVertical: 12 },
  enviarTexto: { fontWeight: '700', color: theme.ink },
});
