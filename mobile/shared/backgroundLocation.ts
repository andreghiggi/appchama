import { Alert, Platform } from 'react-native';
import * as Location from 'expo-location';
import * as TaskManager from 'expo-task-manager';
import { api, setToken } from './api';
import { storage } from './storage';
import { trazerCorridaParaFrente } from './telaCorrida';

/**
 * Localização do motorista com o app em segundo plano ou com a tela bloqueada.
 * No Android roda como "serviço em primeiro plano" (aparece uma notificação fixa
 * "Você está online"), que é o que o sistema exige para não matar o processo.
 */
export const TAREFA_LOCALIZACAO = 'vaide-motorista-localizacao';

if (Platform.OS !== 'web') {
  // Precisa ser definida na carga do app (o Android pode acordar só esta tarefa, sem a tela).
  TaskManager.defineTask(TAREFA_LOCALIZACAO, async ({ data, error }: { data?: unknown; error?: unknown }) => {
    if (error) return;
    const locais = (data as { locations?: Location.LocationObject[] } | undefined)?.locations;
    const ultimo = locais?.[locais.length - 1];
    if (!ultimo) return;
    try {
      const token = await storage.getItem('token');
      if (!token) return;
      setToken(token);
      await api.updateLocation(ultimo.coords.latitude, ultimo.coords.longitude);
      // Reforço: com o app atrás do Waze/Maps, se houver corrida esperando, traz a tela para a frente.
      const { ride } = await api.getPendingOffer();
      if (ride) trazerCorridaParaFrente();
    } catch {
      /* sem rede: a próxima leitura tenta de novo */
    }
  });
}

let jaPerguntou = false;

/** Liga o envio contínuo. Se o motorista negar a permissão "o tempo todo", o app segue funcionando só com a tela aberta. */
export async function iniciarLocalizacaoSegundoPlano(): Promise<boolean> {
  if (Platform.OS === 'web') return false;
  try {
    const primeiro = await Location.requestForegroundPermissionsAsync();
    if (primeiro.status !== 'granted') return false;
    let segundo = await Location.getBackgroundPermissionsAsync();
    if (segundo.status !== 'granted') {
      if (jaPerguntou) return false;
      jaPerguntou = true;
      // A tela de permissão é do Android (não dá para pôr botão nela): explica antes o que escolher e como voltar.
      const seguir = await new Promise<boolean>((resolve) => {
        Alert.alert(
          'Localização em segundo plano',
          'O Vai de 55 Motorista coleta a sua localização para enviar corridas próximas e mostrar ao passageiro onde você está, mesmo com o app fechado ou a tela bloqueada, enquanto você estiver online. Ao ficar offline, a coleta para.\n\n' +
            (Platform.OS === 'ios'
              ? 'Em seguida escolha "Mudar para Permitir Sempre" (ou, em Ajustes > Localização, a opção "Sempre").'
              : 'Na próxima tela escolha "Permitir o tempo todo" e depois volte ao app.'),
          [
            { text: 'Agora não', style: 'cancel', onPress: () => resolve(false) },
            { text: 'Continuar', onPress: () => resolve(true) },
          ],
          { cancelable: false },
        );
      });
      if (!seguir) return false;
      segundo = await Location.requestBackgroundPermissionsAsync();
    }
    if (segundo.status !== 'granted') return false;

    if (await Location.hasStartedLocationUpdatesAsync(TAREFA_LOCALIZACAO)) return true;

    await Location.startLocationUpdatesAsync(TAREFA_LOCALIZACAO, {
      accuracy: Location.Accuracy.Balanced,
      // Sem distanceInterval: carro parado também manda a posição (a cada 10 s). Com 20 m, o carro parado
      // ficava mudo e sumia do mapa do passageiro.
      timeInterval: 10000,
      distanceInterval: 0,
      showsBackgroundLocationIndicator: true,
      foregroundService: {
        notificationTitle: 'Você está online',
        notificationBody: 'Recebendo corridas. Toque para abrir o app.',
        notificationColor: '#FCD200',
      },
    });
    return true;
  } catch {
    return false;
  }
}

export async function pararLocalizacaoSegundoPlano(): Promise<void> {
  if (Platform.OS === 'web') return;
  try {
    if (await Location.hasStartedLocationUpdatesAsync(TAREFA_LOCALIZACAO)) {
      await Location.stopLocationUpdatesAsync(TAREFA_LOCALIZACAO);
    }
  } catch {
    /* já parada */
  }
}
