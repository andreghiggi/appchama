import { Alert, Platform } from 'react-native';
import { requireOptionalNativeModule } from 'expo';
import { storage } from './storage';

/**
 * Corrida nova abrindo por cima de outros apps (só Android, app do motorista).
 * O módulo nativo fica em mobile/driver/modules/vaide-tela; no passageiro e no iPhone ele não existe e tudo vira "não faz nada".
 */
type VaideTela = {
  podeSobrepor(): boolean;
  abrirPermissaoSobrepor(): boolean;
  semEconomiaBateria(): boolean;
  abrirAjusteBateria(): boolean;
  trazerParaFrente(): boolean;
  soltarTelaBloqueada(): boolean;
};

const nativo: VaideTela | null = Platform.OS === 'android' ? requireOptionalNativeModule<VaideTela>('VaideTela') : null;

export function trazerCorridaParaFrente(): void {
  try {
    nativo?.trazerParaFrente();
  } catch {
    /* sem permissão: fica só o som e a notificação */
  }
}

export function soltarTelaBloqueada(): void {
  try {
    nativo?.soltarTelaBloqueada();
  } catch {
    /* ignora */
  }
}

let perguntouNestaAbertura = false;

/** Ao ficar online: pede "Sobrepor a outros apps" e tirar da economia de bateria, explicando antes. */
export async function pedirPermissoesDeCorrida(): Promise<void> {
  if (!nativo || perguntouNestaAbertura) return;
  perguntouNestaAbertura = true;
  try {
    if (!nativo.podeSobrepor()) {
      const seguir = await new Promise<boolean>((resolve) => {
        Alert.alert(
          'Corrida por cima de outros apps',
          'Para a corrida nova abrir na hora, mesmo com o Waze, o Maps ou outro app aberto, ou com a tela bloqueada, libere "Sobrepor a outros apps" (ou "Exibir sobre outros apps") para o Vai de 55 Motorista na próxima tela e depois volte ao app.',
          [
            { text: 'Agora não', style: 'cancel', onPress: () => resolve(false) },
            { text: 'Liberar', onPress: () => resolve(true) },
          ],
          { cancelable: false },
        );
      });
      if (seguir) {
        nativo.abrirPermissaoSobrepor();
        return; // a bateria é pedida na próxima vez que ficar online
      }
    }
    if (!nativo.semEconomiaBateria() && !(await storage.getItem('bateria_perguntada'))) {
      await storage.setItem('bateria_perguntada', '1');
      Alert.alert(
        'Economia de bateria',
        'Para não perder corridas com a tela apagada, deixe o Vai de 55 Motorista "Sem restrições" (ou "Não otimizar") na economia de bateria. Na próxima tela, procure o app na lista.',
        [
          { text: 'Agora não', style: 'cancel' },
          { text: 'Abrir ajuste', onPress: () => nativo.abrirAjusteBateria() },
        ],
      );
    }
  } catch {
    /* ignora */
  }
}
