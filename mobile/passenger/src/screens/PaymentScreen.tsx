import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  Image,
  Linking,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { api } from '../../../shared/api';
import { formatBrl } from '../../../shared/fare';
import { theme } from '../../../shared/theme';
import type { DirectMethod, Ride, RidePaymentInfo } from '../../../shared/types';
import PaymentProfileForm from '../components/PaymentProfileForm';
import { useAuth } from '../context/AuthContext';
import { AdicionaisPassageiro } from '../../../shared/AdicionaisCorrida';

type Props = {
  ride: Ride;
  onPaid: (ride: Ride) => void;
  onCanceled?: () => void;
};

const DIRETO_ROTULO: Record<DirectMethod, string> = {
  pix: 'Pix direto ao motorista (QR no celular dele)',
  cash: 'Dinheiro',
  card_machine: 'Cartão na maquininha do motorista',
};

export default function PaymentScreen({ ride: initial, onPaid, onCanceled }: Props) {
  const { user, updateUser } = useAuth();
  const [ride, setRide] = useState(initial);
  const [info, setInfo] = useState<RidePaymentInfo | null>(null);
  const [loading, setLoading] = useState(false);
  const [paying, setPaying] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [pedirDadosCartao, setPedirDadosCartao] = useState(false);
  const [escolhendoDireto, setEscolhendoDireto] = useState(false);

  const amount = Number(ride.final_fare ?? ride.estimated_fare ?? 0);

  const loadPayment = async () => {
    try {
      const data = await api.getRidePayment(ride.id);
      setInfo(data);
      if (data.status?.startsWith('canceled')) {
        onCanceled?.();
        return;
      }
      if (data.payment_status === 'paid' || data.status === 'completed') {
        const updated = await api.getRide(ride.id);
        setRide(updated);
        onPaid(updated);
      }
    } catch (e: unknown) {
      setError(e instanceof Error ? e.message : 'Erro ao carregar pagamento');
    }
  };

  // Quem escolheu pagar direto ao pedir a corrida já cai na forma escolhida; ainda dá para trocar na tela.
  const preEscolhido = useRef(false);
  useEffect(() => {
    if (preEscolhido.current || !info || info.payment_method || info.payment_status !== 'pending') return;
    const pref = ride.pay_preference;
    if (pref === 'direct_pix' || pref === 'direct_cash' || pref === 'direct_card_machine') {
      preEscolhido.current = true;
      void pagarAoMotorista(pref === 'direct_pix' ? 'pix' : pref === 'direct_cash' ? 'cash' : 'card_machine', Number(ride.cash_change_for ?? 0) || undefined);
    }
  }, [info?.payment_method, info?.payment_status]);

  useEffect(() => {
    loadPayment();
    const timer = setInterval(loadPayment, 3000);
    return () => clearInterval(timer);
  }, [ride.id]);

  const pay = async (method: 'pix' | 'credit_card') => {
    setPaying(true);
    setError(null);
    try {
      const baseUrl =
        Platform.OS === 'web' && typeof window !== 'undefined'
          ? window.location.origin + window.location.pathname
          : undefined;

      const result = await api.payRide(ride.id, method, {
        success_url: baseUrl,
        cancel_url: baseUrl,
      });
      setInfo(result);

      if (method === 'credit_card' && result.checkout_url) {
        if (Platform.OS === 'web') {
          window.open(result.checkout_url, '_blank');
        } else {
          await Linking.openURL(result.checkout_url);
        }
      }
    } catch (e: unknown) {
      setError(e instanceof Error ? e.message : 'Falha ao iniciar pagamento');
    } finally {
      setPaying(false);
    }
  };

  const pagarAoMotorista = async (forma: DirectMethod, trocoPara?: number) => {
    setEscolhendoDireto(true);
    setError(null);
    try {
      const r = await api.choosePaymentMethod(ride.id, 'direct_driver', forma, trocoPara);
      setInfo(r);
    } catch (e: unknown) {
      setError(e instanceof Error ? e.message : 'Não foi possível escolher esta forma de pagamento');
    } finally {
      setEscolhendoDireto(false);
    }
  };

  // Escolheu a forma errada sem querer: desfaz e volta a mostrar todas as opções.
  const [trocando, setTrocando] = useState(false);
  const trocarForma = async () => {
    setTrocando(true);
    setError(null);
    try {
      setInfo(await api.cancelRidePayment(ride.id));
    } catch (e: unknown) {
      setError(e instanceof Error ? e.message : 'Não foi possível trocar a forma de pagamento');
    } finally {
      setTrocando(false);
    }
  };

  const reabrirCartao = async () => {
    if (!info?.checkout_url) return;
    if (Platform.OS === 'web') window.open(info.checkout_url, '_blank');
    else await Linking.openURL(info.checkout_url).catch(() => undefined);
  };

  // corrida longa: paga antes de o motorista sair; o passageiro precisa poder desistir daqui
  const antecipado = Boolean(ride.prepaid) && info?.status !== 'awaiting_payment' && info?.payment_status !== 'paid';
  const desistir = () => {
    Alert.alert('Cancelar a corrida?', 'Esta corrida ainda não foi paga e será cancelada.', [
      { text: 'Voltar', style: 'cancel' },
      {
        text: 'Cancelar corrida',
        style: 'destructive',
        onPress: () => {
          api
            .cancelRide(ride.id, 'Cancelado pelo passageiro')
            .then(() => onCanceled?.())
            .catch((e: unknown) => setError(e instanceof Error ? e.message : 'Não foi possível cancelar'));
        },
      },
    ]);
  };

  const copyPix = async () => {
    const code = info?.pix_copy_paste;
    if (!code) return;

    if (Platform.OS === 'web' && typeof navigator !== 'undefined' && navigator.clipboard) {
      await navigator.clipboard.writeText(code);
      Alert.alert('Copiado', 'Código Pix copiado.');
    } else {
      Alert.alert('Pix', code);
    }
  };

  const methods = info?.methods_enabled ?? {};
  const aguardandoMotorista = info?.payment_method === 'direct_driver';
  const profileComplete = info?.payment_profile_complete ?? user?.cpf != null;
  const cartaoCompleto = info?.card_profile_complete ?? profileComplete;
  const mostrarForm = user && (!profileComplete || (pedirDadosCartao && !cartaoCompleto));
  const faltando = !profileComplete ? info?.missing_fields?.pix : info?.missing_fields?.credit_card;

  return (
    <ScrollView contentContainerStyle={styles.container}>
      <Text style={styles.title}>{antecipado ? 'Pagamento antecipado' : 'Pagamento da corrida'}</Text>
      <Text style={styles.subtitle}>
        {antecipado ? 'Esta é uma corrida longa. Pague agora para o motorista poder sair para buscar você.' : 'Finalize o pagamento para concluir a viagem'}
      </Text>

      {mostrarForm && user ? (
        <PaymentProfileForm
          user={user}
          missing={faltando}
          onSaved={(updated) => {
            updateUser(updated);
            void loadPayment();
            if (pedirDadosCartao) {
              // já completou o que faltava: segue direto para o cartão, sem pedir para tocar de novo
              setPedirDadosCartao(false);
              void pay('credit_card');
            }
          }}
        />
      ) : null}

      <View style={styles.amountBox}>
        <Text style={styles.amountLabel}>Valor</Text>
        <Text style={styles.amount}>{formatBrl(amount)}</Text>
      </View>

      <AdicionaisPassageiro rideId={ride.id} ativo={false} resumo />

      {info?.test_mode ? (
        <Text style={styles.testeAviso}>
          {antecipado
            ? 'O pagamento pelo app ainda não está disponível, e corrida longa precisa ser paga antes. Cancele esta corrida ou fale com o suporte.'
            : 'Pagamentos em modo de teste: o Pix e o cartão reais ainda não concluem. Para testar a corrida, use "Pagar ao motorista".'}
        </Text>
      ) : null}

      {aguardandoMotorista ? (
        <View style={styles.pixBox}>
          <Text style={styles.pixTitle}>Pagamento direto ao motorista</Text>
          <Text style={styles.waitHint}>
            Pague o motorista em dinheiro ou Pix pessoal. A corrida termina quando ele confirmar que recebeu. Esta tela atualiza sozinha.
          </Text>
          <Pressable style={styles.copyBtn} onPress={trocarForma} disabled={trocando}>
            <Text style={styles.copyBtnText}>{trocando ? 'Trocando...' : 'Escolher outra forma de pagamento'}</Text>
          </Pressable>
        </View>
      ) : null}

      <View style={styles.methods}>
        {methods.direct_driver && !aguardandoMotorista ? (
          <>
            <Text style={styles.methodGroup}>Pagar ao motorista</Text>
            {(['pix', 'cash', 'card_machine'] as DirectMethod[]).map((forma) => (
              <Pressable key={forma} style={styles.methodBtn} onPress={() => pagarAoMotorista(forma)} disabled={escolhendoDireto || paying}>
                <Text style={styles.methodBtnText}>{DIRETO_ROTULO[forma]}</Text>
              </Pressable>
            ))}
            <Text style={styles.methodGroup}>Pagar pelo app</Text>
          </>
        ) : null}
        {!aguardandoMotorista && methods.pix ? (
          <Pressable
            style={[styles.methodBtn, !profileComplete && styles.methodBtnDisabled]}
            onPress={() => pay('pix')}
            disabled={paying || !profileComplete}
          >
            <Text style={styles.methodBtnText}>Pagar com Pix</Text>
          </Pressable>
        ) : null}

        {!aguardandoMotorista && methods.credit_card ? (
          <Pressable
            style={[styles.methodBtn, !profileComplete && styles.methodBtnDisabled]}
            onPress={() => (cartaoCompleto ? pay('credit_card') : setPedirDadosCartao(true))}
            disabled={paying || !profileComplete}
          >
            <Text style={styles.methodBtnText}>Pagar com cartão</Text>
          </Pressable>
        ) : null}
      </View>

      {paying || loading ? <ActivityIndicator color={theme.amber} style={{ marginTop: 16 }} /> : null}

      {info?.pix_qr_code ? (
        <View style={styles.pixBox}>
          <Text style={styles.pixTitle}>Escaneie o QR Code Pix</Text>
          <Image
            source={{ uri: `data:image/png;base64,${info.pix_qr_code}` }}
            style={styles.qr}
            resizeMode="contain"
          />
          {info.pix_copy_paste ? (
            <Pressable style={styles.copyBtn} onPress={copyPix}>
              <Text style={styles.copyBtnText}>Copiar código Pix</Text>
            </Pressable>
          ) : null}
          <Text style={styles.waitHint}>Aguardando confirmação do pagamento...</Text>
          <Pressable style={styles.copyBtn} onPress={trocarForma} disabled={trocando}>
            <Text style={styles.copyBtnText}>{trocando ? 'Trocando...' : 'Escolher outra forma de pagamento'}</Text>
          </Pressable>
        </View>
      ) : null}

      {info?.checkout_url && !info.pix_qr_code && !aguardandoMotorista ? (
        <View style={{ alignItems: 'center' }}>
          <Text style={styles.waitHint}>
            Complete o pagamento na janela do cartão. Esta tela atualiza automaticamente.
          </Text>
          <Pressable style={styles.copyBtn} onPress={reabrirCartao}>
            <Text style={styles.copyBtnText}>Abrir a janela do cartão de novo</Text>
          </Pressable>
          <Pressable style={styles.copyBtn} onPress={trocarForma} disabled={trocando}>
            <Text style={styles.copyBtnText}>{trocando ? 'Trocando...' : 'Escolher outra forma de pagamento'}</Text>
          </Pressable>
        </View>
      ) : null}

      {error ? <Text style={styles.error}>{error}</Text> : null}

      {antecipado ? (
        <Pressable style={{ marginTop: 20, padding: 12, alignItems: 'center' }} onPress={desistir}>
          <Text style={{ color: theme.danger, fontWeight: '600' }}>Cancelar corrida</Text>
        </Pressable>
      ) : null}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { flexGrow: 1, backgroundColor: theme.bg, padding: 24, justifyContent: 'center' },
  title: { fontSize: 24, fontWeight: '700', color: theme.ink, marginBottom: 4 },
  subtitle: { fontSize: 14, color: theme.textSecondary, marginBottom: 20 },
  amountBox: {
    backgroundColor: theme.paper,
    borderRadius: 16,
    padding: 20,
    alignItems: 'center',
    marginBottom: 20,
  },
  amountLabel: { fontSize: 13, color: theme.textSecondary },
  amount: { fontSize: 32, fontWeight: '800', color: theme.mint, marginTop: 6 },
  testeAviso: {
    fontSize: 13,
    color: '#92400E',
    backgroundColor: '#FEF3C7',
    padding: 12,
    borderRadius: 10,
    marginBottom: 14,
    lineHeight: 18,
  },
  directHint: {
    fontSize: 13,
    color: theme.textSecondary,
    marginBottom: 16,
    lineHeight: 18,
    textAlign: 'center',
  },
  methods: { gap: 10 },
  methodBtn: {
    backgroundColor: theme.amber,
    borderRadius: 13,
    padding: 16,
    alignItems: 'center',
  },
  methodGroup: { fontWeight: '700', color: theme.ink, marginTop: 6, fontSize: 13 },
  methodBtnText: { fontWeight: '700', color: theme.ink, fontSize: 16, textAlign: 'center' },
  methodBtnDisabled: { opacity: 0.5 },
  pixBox: { marginTop: 24, alignItems: 'center' },
  pixTitle: { fontWeight: '600', color: theme.ink, marginBottom: 12 },
  qr: { width: 220, height: 220, backgroundColor: '#fff', borderRadius: 12 },
  copyBtn: { marginTop: 12, padding: 10 },
  copyBtnText: { color: theme.ink, fontWeight: '600' },
  waitHint: { marginTop: 16, fontSize: 13, color: theme.textSecondary, textAlign: 'center' },
  error: { color: theme.danger, marginTop: 16, textAlign: 'center' },
});
