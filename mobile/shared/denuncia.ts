import { Alert } from 'react-native';
import { api } from './api';

/** Denunciar (e, se quiser, bloquear) a outra pessoa de uma corrida. Usado na corrida, no chat e no histórico. */
export function abrirDenuncia(rideId: string, papel: 'passenger' | 'driver') {
  const outro = papel === 'passenger' ? 'motorista' : 'passageiro';

  const enviar = async (motivo: string, bloquear: boolean) => {
    try {
      await api.openSupportTicket('report', `Denúncia do ${outro}. Motivo: ${motivo}${bloquear ? ' (usuário bloqueado)' : ''}.`, rideId);
      if (bloquear) await api.blockFromRide(rideId);
      Alert.alert('Recebido', bloquear ? `A equipe foi avisada e você não será mais pareado com este ${outro}.` : 'A equipe foi avisada e vai analisar em até 24 horas.');
    } catch (e) {
      Alert.alert('Não foi possível enviar', e instanceof Error ? e.message : 'Tente de novo.');
    }
  };

  const bloquear = async () => {
    try {
      await api.blockFromRide(rideId);
      Alert.alert('Bloqueado', `Você não será mais pareado com este ${outro}.`);
    } catch (e) {
      Alert.alert('Não foi possível bloquear', e instanceof Error ? e.message : 'Tente de novo.');
    }
  };

  // o Android mostra no máximo 3 botões por aviso, por isso são dois passos
  const motivos = (comBloqueio: boolean) =>
    Alert.alert('Qual foi o problema?', 'A equipe analisa em até 24 horas.', [
      { text: 'Ofensa ou assédio', onPress: () => void enviar('ofensa ou assédio', comBloqueio) },
      { text: 'Direção perigosa ou risco', onPress: () => void enviar('direção perigosa ou risco à segurança', comBloqueio) },
      { text: 'Golpe ou outro motivo', onPress: () => void enviar('golpe ou outro motivo', comBloqueio) },
    ], { cancelable: true });

  Alert.alert(`Denunciar ou bloquear o ${outro}`, `Ao bloquear, você não recebe mais corridas com este ${outro}.`, [
    { text: 'Denunciar', onPress: () => motivos(false) },
    { text: 'Só bloquear', onPress: () => void bloquear() },
    { text: 'Denunciar e bloquear', style: 'destructive', onPress: () => motivos(true) },
  ], { cancelable: true });
}
