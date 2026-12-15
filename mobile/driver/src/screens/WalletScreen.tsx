import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  BackHandler,
  Image,
  Share,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { api } from '../../../shared/api';
import { formatBrl } from '../../../shared/fare';
import { NECESSIDADES } from '../../../shared/necessidades';
import { theme } from '../../../shared/theme';
import type { DriverWithdrawal } from '../../../shared/types';

type Props = {
  onBack: () => void;
};

const PIX_TYPES = ['CPF', 'CNPJ', 'EMAIL', 'PHONE', 'EVP'] as const;
const NOME_TIPO_PIX: Record<string, string> = { CPF: 'CPF', CNPJ: 'CNPJ', EMAIL: 'E-mail', PHONE: 'Celular', EVP: 'Aleatória' };
const SITUACAO_SAQUE: Record<string, string> = {
  pending: 'Pendente',
  processing: 'Em processamento',
  completed: 'Concluído',
  paid: 'Pago',
  failed: 'Não realizado',
  canceled: 'Cancelado',
  cancelled: 'Cancelado',
};

export default function WalletScreen({ onBack }: Props) {
  const [wallet, setWallet] = useState<{
    balance_available: number;
    prepaid_balance?: number;
    prepaid_recharge_minimum?: number;
    min_to_operate?: number;
    max_negative?: number;
    withdraw_minimum?: number;
    activated?: boolean;
    can_operate?: boolean;
    withdraw_hint?: string | null;
    prepaid_debt_hint?: string | null;
    needs_cpf?: boolean;
    total_earnings: number;
    payout_pix_key?: string | null;
    payout_pix_key_type?: string | null;
    has_card_machine?: boolean;
    accepts_needs?: string[];
    withdraw_quote?: { minimum: number; free_per_week: number; used_this_week: number; free_left: number; fee: number };
  } | null>(null);
  const [grafico, setGrafico] = useState<{ days: { date: string; rides: number; net: number }[]; total: number; km?: number; rides?: number; per_km?: number } | null>(null);
  useEffect(() => {
    api.earningsChart(14).then(setGrafico).catch(() => undefined);
  }, []);
  const [pixKey, setPixKey] = useState('');
  const [pixType, setPixType] = useState<(typeof PIX_TYPES)[number]>('EVP');
  const [amount, setAmount] = useState('');
  const [withdrawals, setWithdrawals] = useState<DriverWithdrawal[]>([]);
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [rechargeAmount, setRechargeAmount] = useState('20');
  const [cpf, setCpf] = useState('');
  const [pix, setPix] = useState<{ qr: string | null; code: string | null; valor: number } | null>(null);
  const saldoAntesRef = useRef(0);

  const load = async () => {
    setLoading(true);
    try {
      const [w, list] = await Promise.all([api.getDriverWallet(), api.listWithdrawals()]);
      setWallet(w);
      setPixKey(w.payout_pix_key ?? '');
      setPixType((w.payout_pix_key_type as (typeof PIX_TYPES)[number]) ?? 'EVP');
      setWithdrawals(list.data ?? []);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    load();
  }, []);

  // Botão voltar do Android também sai da carteira.
  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      onBack();
      return true;
    });
    return () => sub.remove();
  }, [onBack]);

  const gerarRecarga = async () => {
    const valor = parseFloat(rechargeAmount.replace(',', '.'));
    const minimo = wallet?.min_to_operate ?? wallet?.prepaid_recharge_minimum ?? 20;
    if (!valor || valor < minimo) {
      Alert.alert('Valor inválido', `A recarga mínima é ${formatBrl(minimo)}.`);
      return;
    }
    if (wallet?.needs_cpf && cpf.replace(/\D/g, '').length !== 11) {
      Alert.alert('CPF necessário', 'Informe seu CPF (11 números) para gerar o Pix de recarga.');
      return;
    }
    setSubmitting(true);
    try {
      saldoAntesRef.current = wallet?.balance_available ?? 0;
      const r = await api.rechargeWallet(valor, wallet?.needs_cpf ? cpf.replace(/\D/g, '') : undefined);
      setPix({ qr: r.pix_qr_code, code: r.pix_copy_paste, valor });
      if (wallet?.needs_cpf) setWallet({ ...wallet, needs_cpf: false });
    } catch (e: unknown) {
      Alert.alert('Não foi possível gerar o Pix', e instanceof Error ? e.message : 'Tente novamente.');
    } finally {
      setSubmitting(false);
    }
  };

  // Com o Pix na tela, confere a cada 5 s se o crédito já entrou (o Asaas avisa o servidor quando paga).
  useEffect(() => {
    if (!pix) return;
    const timer = setInterval(async () => {
      try {
        const w = await api.getDriverWallet();
        if ((w.balance_available ?? 0) > saldoAntesRef.current) {
          setWallet(w);
          setPix(null);
          Alert.alert('Pagamento recebido', `Saldo atualizado: ${formatBrl(w.balance_available ?? 0)}.`);
        }
      } catch {
        /* tenta de novo no próximo ciclo */
      }
    }, 5000);
    return () => clearInterval(timer);
  }, [pix]);

  const savePix = async () => {
    setSubmitting(true);
    try {
      await api.updatePayoutAccount(pixKey.trim(), pixType);
      Alert.alert('Salvo', 'Chave Pix atualizada.');
      await load();
    } catch (e: unknown) {
      Alert.alert('Erro', e instanceof Error ? e.message : 'Falha ao salvar');
    } finally {
      setSubmitting(false);
    }
  };

  const withdraw = async () => {
    const value = parseFloat(amount.replace(',', '.'));
    const minSaque = wallet?.withdraw_quote?.minimum ?? wallet?.withdraw_minimum ?? 20;
    if (!value || value <= 0) {
      Alert.alert('Valor inválido', 'Informe um valor para saque.');
      return;
    }
    if (value < minSaque) {
      Alert.alert('Saque mínimo', `O valor mínimo para saque é ${formatBrl(minSaque)}.`);
      return;
    }
    if (value > (wallet?.balance_available ?? 0)) {
      Alert.alert('Saldo insuficiente', 'O valor é maior que o saldo da carteira.');
      return;
    }
    if (!wallet?.payout_pix_key) {
      Alert.alert('Chave Pix', 'Cadastre sua chave Pix antes de pedir o saque.');
      return;
    }

    const taxa = wallet?.withdraw_quote?.fee ?? 0;
    if (taxa > 0) {
      const ok = await new Promise<boolean>((resolve) =>
        Alert.alert('Saque com taxa', `Você já usou o saque grátis desta semana. Este saque tem taxa de ${formatBrl(taxa)}. Continuar?`, [
          { text: 'Cancelar', style: 'cancel', onPress: () => resolve(false) },
          { text: 'Sacar', onPress: () => resolve(true) },
        ]),
      );
      if (!ok) return;
    }

    setSubmitting(true);
    try {
      await api.requestWithdrawal(value);
      Alert.alert('Saque solicitado', 'A transferência foi enviada.');
      setAmount('');
      await load();
    } catch (e: unknown) {
      Alert.alert('Erro', e instanceof Error ? e.message : 'Falha no saque');
    } finally {
      setSubmitting(false);
    }
  };

  if (loading && !wallet) {
    return (
      <View style={styles.center}>
        <ActivityIndicator color={theme.amber} />
      </View>
    );
  }

  return (
    <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
      <Pressable onPress={onBack} style={styles.back} hitSlop={16}>
        <Text style={styles.backText}>← Voltar</Text>
      </Pressable>

      <Text style={styles.title}>Carteira</Text>

      <View style={styles.card}>
        <Text style={styles.label}>Saldo da carteira</Text>
        <Text style={[styles.balance, (wallet?.balance_available ?? 0) < 0 && { color: theme.ink }]}>
          {formatBrl(wallet?.balance_available ?? 0)}
        </Text>
        <Text style={styles.hint}>
          A plataforma fica com 15% de cada corrida; o restante cai aqui. Para começar a aceitar corridas é preciso ter{' '}
          {formatBrl(wallet?.min_to_operate ?? 20)} na carteira. Depois da primeira recarga o saldo pode ficar até{' '}
          {formatBrl(wallet?.max_negative ?? 20)} negativo.
        </Text>
        {wallet?.prepaid_debt_hint ? <Text style={[styles.hint, { color: theme.ink, fontWeight: '700' }]}>{wallet.prepaid_debt_hint}</Text> : null}
        <Text style={styles.hint}>Total ganho: {formatBrl(wallet?.total_earnings ?? 0)}</Text>
      </View>

      <Text style={styles.sectionTitle}>Recarregar a carteira por Pix</Text>
      {pix ? (
        <View style={styles.card}>
          <Text style={styles.label}>Pague {formatBrl(pix.valor)} no Pix e aguarde a confirmação</Text>
          {pix.qr ? (
            <Image
              source={{ uri: `data:image/png;base64,${pix.qr}` }}
              style={{ width: 220, height: 220, alignSelf: 'center', marginVertical: 12 }}
            />
          ) : null}
          {pix.code ? (
            <>
              <Text style={styles.hint} selectable numberOfLines={3}>
                {pix.code}
              </Text>
              <Pressable style={styles.btnSecondary} onPress={() => void Share.share({ message: pix.code ?? '' })}>
                <Text style={styles.btnSecondaryText}>Copiar / compartilhar código Pix</Text>
              </Pressable>
            </>
          ) : null}
          <Pressable style={styles.btnSecondary} onPress={() => setPix(null)}>
            <Text style={styles.btnSecondaryText}>Fechar</Text>
          </Pressable>
        </View>
      ) : (
        <>
          {wallet?.needs_cpf ? (
            <TextInput
              style={styles.input}
              placeholder="CPF (só números)"
              value={cpf}
              onChangeText={(v) => setCpf(v.replace(/\D/g, '').slice(0, 11))}
              keyboardType="number-pad"
              maxLength={11}
            />
          ) : null}
          <TextInput
            style={styles.input}
            placeholder="Valor da recarga (R$)"
            value={rechargeAmount}
            onChangeText={setRechargeAmount}
            keyboardType="decimal-pad"
          />
          <Pressable style={styles.btn} onPress={gerarRecarga} disabled={submitting}>
            {submitting ? <ActivityIndicator color={theme.ink} /> : <Text style={styles.btnText}>Gerar Pix de recarga</Text>}
          </Pressable>
        </>
      )}

      <Text style={styles.sectionTitle}>Chave Pix para saque</Text>
      <TextInput
        style={styles.input}
        placeholder="Chave Pix"
        value={pixKey}
        onChangeText={setPixKey}
      />
      <View style={styles.typeRow}>
        {PIX_TYPES.map((t) => (
          <Pressable
            key={t}
            style={[styles.typeChip, pixType === t && styles.typeChipActive]}
            onPress={() => setPixType(t)}
          >
            <Text style={[styles.typeChipText, pixType === t && styles.typeChipTextActive]}>{NOME_TIPO_PIX[t]}</Text>
          </Pressable>
        ))}
      </View>
      <Pressable style={styles.btnSecondary} onPress={savePix} disabled={submitting}>
        <Text style={styles.btnSecondaryText}>Salvar chave Pix</Text>
      </Pressable>

      <Pressable
        style={styles.btnSecondary}
        onPress={async () => {
          try {
            await api.setCardMachine(pixKey.trim() || (wallet?.payout_pix_key ?? ''), pixType, !wallet?.has_card_machine);
            await load();
          } catch (e: unknown) {
            Alert.alert('Erro', e instanceof Error ? e.message : 'Cadastre sua chave Pix primeiro.');
          }
        }}
      >
        <Text style={styles.btnSecondaryText}>{wallet?.has_card_machine ? '✓ Tenho maquininha (toque para desligar)' : 'Tenho maquininha de cartão (receber corridas na maquininha)'}</Text>
      </Pressable>

      <View style={{ marginVertical: 8 }}>
        <Text style={styles.sectionTitle}>O que eu atendo</Text>
        <Text style={styles.hint}>Corridas que pedem bagagem, pet, cadeirinha, acessibilidade ou ar só chegam para quem marcar aqui.</Text>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 6 }}>
          {NECESSIDADES.map((n) => {
            const on = (wallet?.accepts_needs ?? []).includes(n.id);
            return (
              <Pressable
                key={n.id}
                style={[styles.btnSecondary, { paddingHorizontal: 10 }, on && { backgroundColor: theme.amber }]}
                onPress={async () => {
                  const atual = wallet?.accepts_needs ?? [];
                  const novo = on ? atual.filter((x) => x !== n.id) : [...atual, n.id];
                  try {
                    await api.setAcceptedNeeds(novo);
                    await load();
                  } catch (e: unknown) {
                    Alert.alert('Erro', e instanceof Error ? e.message : 'Tente de novo.');
                  }
                }}
              >
                <Text style={styles.btnSecondaryText}>{on ? '✓ ' : ''}{n.rotulo}</Text>
              </Pressable>
            );
          })}
        </View>
      </View>

      {grafico ? (
        <View style={{ marginVertical: 8 }}>
          <Text style={styles.sectionTitle}>Seus ganhos (14 dias)</Text>
          <Text style={styles.hint}>Total: {formatBrl(grafico.total)} em {grafico.rides ?? 0} corridas{grafico.km ? ` · ${grafico.km.toFixed(0)} km · ${formatBrl(grafico.per_km ?? 0)} por km` : ''}</Text>
          <View style={{ flexDirection: 'row', alignItems: 'flex-end', height: 90, gap: 3, marginTop: 6 }}>
            {grafico.days.map((d) => {
              const max = Math.max(1, ...grafico.days.map((x) => x.net));
              return <View key={d.date} style={{ flex: 1, height: Math.max(3, (d.net / max) * 90), backgroundColor: d.net > 0 ? theme.amber : theme.line, borderRadius: 3 }} />;
            })}
          </View>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
            <Text style={styles.hint}>{grafico.days[0]?.date.slice(8)}/{grafico.days[0]?.date.slice(5, 7)}</Text>
            <Text style={styles.hint}>hoje</Text>
          </View>
        </View>
      ) : null}

      <Text style={styles.sectionTitle}>Solicitar saque</Text>
      <Text style={styles.hint}>
        Saque mínimo: {formatBrl(wallet?.withdraw_quote?.minimum ?? wallet?.withdraw_minimum ?? 20)}. O valor vai para a chave Pix cadastrada acima.
        {wallet?.withdraw_quote
          ? wallet.withdraw_quote.free_left > 0
            ? ` Você tem ${wallet.withdraw_quote.free_left} saque grátis esta semana.`
            : ` Saque grátis da semana já usado: o próximo custa ${formatBrl(wallet.withdraw_quote.fee)}.`
          : ''}
      </Text>
      <TextInput
        style={styles.input}
        placeholder="Valor (R$)"
        value={amount}
        onChangeText={setAmount}
        keyboardType="decimal-pad"
      />
      <Pressable style={styles.btn} onPress={withdraw} disabled={submitting}>
        {submitting ? (
          <ActivityIndicator color={theme.ink} />
        ) : (
          <Text style={styles.btnText}>Sacar valor</Text>
        )}
      </Pressable>

      <Text style={styles.sectionTitle}>Histórico</Text>
      {withdrawals.length === 0 ? (
        <Text style={styles.empty}>Nenhum saque ainda.</Text>
      ) : (
        withdrawals.map((w) => (
          <View key={w.id} style={styles.row}>
            <Text style={styles.rowAmount}>{formatBrl(Number(w.amount))}</Text>
            <Text style={styles.rowStatus}>{SITUACAO_SAQUE[w.status] ?? w.status}</Text>
          </View>
        ))
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  center: { flex: 1, justifyContent: 'center', alignItems: 'center' },
  container: { flexGrow: 1, backgroundColor: theme.bg, padding: 20, paddingBottom: 40 },
  back: { marginBottom: 8, paddingVertical: 8, alignSelf: 'flex-start' },
  backText: { color: theme.ink, fontWeight: '600' },
  title: { fontSize: 24, fontWeight: '700', color: theme.ink, marginBottom: 16 },
  card: {
    backgroundColor: theme.paper,
    borderRadius: 16,
    padding: 20,
    marginBottom: 20,
  },
  label: { fontSize: 13, color: theme.textSecondary },
  balance: { fontSize: 28, fontWeight: '800', color: theme.mint, marginTop: 6 },
  hint: { fontSize: 12, color: theme.textSecondary, marginTop: 8 },
  sectionTitle: { fontSize: 16, fontWeight: '700', color: theme.ink, marginBottom: 10, marginTop: 8 },
  input: {
    backgroundColor: theme.paper,
    borderRadius: 12,
    padding: 14,
    marginBottom: 10,
    borderWidth: 1,
    borderColor: theme.line,
  },
  typeRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 12 },
  typeChip: {
    paddingHorizontal: 10,
    paddingVertical: 6,
    borderRadius: 8,
    borderWidth: 1,
    borderColor: theme.line,
    backgroundColor: theme.paper,
  },
  typeChipActive: { backgroundColor: theme.ink, borderColor: theme.ink },
  typeChipText: { fontSize: 11, fontWeight: '600', color: theme.ink },
  typeChipTextActive: { color: '#fff' },
  btn: {
    backgroundColor: theme.amber,
    borderRadius: 13,
    padding: 16,
    alignItems: 'center',
    marginBottom: 20,
  },
  btnText: { fontWeight: '700', color: theme.ink },
  btnSecondary: {
    borderRadius: 13,
    padding: 14,
    alignItems: 'center',
    marginBottom: 20,
    borderWidth: 1,
    borderColor: theme.line,
    backgroundColor: theme.paper,
  },
  btnSecondaryText: { fontWeight: '600', color: theme.ink },
  empty: { color: theme.textSecondary, fontSize: 14 },
  row: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    paddingVertical: 10,
    borderBottomWidth: 1,
    borderBottomColor: theme.line,
  },
  rowAmount: { fontWeight: '600', color: theme.ink },
  rowStatus: { color: theme.textSecondary, fontSize: 13 },
});
