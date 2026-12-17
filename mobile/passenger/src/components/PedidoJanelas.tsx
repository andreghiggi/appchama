import React, { useEffect, useMemo, useState } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { theme } from '../../../shared/theme';

/** Janela que sobe de baixo, com título e um botão para fechar. Usada em Opcionais, Pagamento e Agendar. */
export function Janela({
  visivel,
  titulo,
  botao = 'Pronto',
  onFechar,
  onBotao,
  children,
}: {
  visivel: boolean;
  titulo: string;
  botao?: string;
  onFechar: () => void;
  onBotao?: () => void;
  children: React.ReactNode;
}) {
  return (
    <Modal visible={visivel} transparent animationType="slide" onRequestClose={onFechar}>
      <KeyboardAvoidingView style={estilos.fundo} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <Pressable style={StyleSheet.absoluteFill} onPress={onFechar} accessibilityLabel="Fechar" />
        <View style={estilos.folha}>
          <View style={estilos.topo}>
            <Text style={estilos.titulo}>{titulo}</Text>
            <Pressable onPress={onFechar} hitSlop={12} accessibilityRole="button" accessibilityLabel="Fechar">
              <Text style={estilos.x}>✕</Text>
            </Pressable>
          </View>
          <ScrollView style={{ flexGrow: 0, flexShrink: 1 }} keyboardShouldPersistTaps="handled">
            {children}
          </ScrollView>
          <Pressable style={estilos.botao} onPress={onBotao ?? onFechar} accessibilityRole="button">
            <Text style={estilos.botaoTexto}>{botao}</Text>
          </Pressable>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const ANTECEDENCIA_MIN = 60;
const DIAS = 7;
const SEMANA = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
const dois = (n: number) => String(n).padStart(2, '0');

function horariosDoDia(deslocamento: number): Date[] {
  const minimo = Date.now() + ANTECEDENCIA_MIN * 60000;
  const lista: Date[] = [];
  const d = new Date();
  d.setDate(d.getDate() + deslocamento);
  for (let m = 0; m < 24 * 60; m += 15) {
    const h = new Date(d.getFullYear(), d.getMonth(), d.getDate(), Math.floor(m / 60), m % 60);
    if (h.getTime() >= minimo) lista.push(h);
  }
  return lista;
}

function nomeDoDia(deslocamento: number): string {
  if (deslocamento === 0) return 'Hoje';
  if (deslocamento === 1) return 'Amanhã';
  const d = new Date();
  d.setDate(d.getDate() + deslocamento);
  return `${SEMANA[d.getDay()]} ${dois(d.getDate())}/${dois(d.getMonth() + 1)}`;
}

export function textoAgendamento(d: Date): string {
  return `${dois(d.getDate())}/${dois(d.getMonth() + 1)} às ${dois(d.getHours())}:${dois(d.getMinutes())}`;
}

/** Escolha de dia e horário, numa janela própria. */
export function JanelaAgendar({
  visivel,
  atual,
  onFechar,
  onEscolher,
}: {
  visivel: boolean;
  atual: Date | null;
  onFechar: () => void;
  onEscolher: (d: Date) => void;
}) {
  const [dia, setDia] = useState(0);
  const [hora, setHora] = useState<Date | null>(null);
  const horarios = useMemo(() => (visivel ? horariosDoDia(dia) : []), [visivel, dia]);

  useEffect(() => {
    if (!visivel) return;
    setHora(atual);
    // tarde da noite não sobra horário hoje: já abre em amanhã
    setDia(atual ? Math.max(0, [...Array(DIAS).keys()].find((i) => horariosDoDia(i).some((h) => h.getTime() === atual.getTime())) ?? 0) : horariosDoDia(0).length ? 0 : 1);
  }, [visivel]);

  const escolhida = hora && horarios.some((h) => h.getTime() === hora.getTime()) ? hora : horarios[0] ?? null;

  return (
    <Janela
      visivel={visivel}
      titulo="Agendar corrida"
      botao={escolhida ? `Agendar para ${textoAgendamento(escolhida)}` : 'Escolha um horário'}
      onFechar={onFechar}
      onBotao={() => (escolhida ? onEscolher(escolhida) : undefined)}
    >
      <Text style={estilos.rotulo}>Dia</Text>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={estilos.linha}>
        {[...Array(DIAS).keys()].map((i) => (
          <Pressable key={i} style={[estilos.chip, i === dia && estilos.chipOn]} onPress={() => { setDia(i); setHora(null); }}>
            <Text style={[estilos.chipTexto, i === dia && estilos.chipTextoOn]}>{nomeDoDia(i)}</Text>
          </Pressable>
        ))}
      </ScrollView>
      <Text style={estilos.rotulo}>Horário</Text>
      {horarios.length ? (
        <View style={estilos.grade}>
          {horarios.map((h) => {
            const on = escolhida?.getTime() === h.getTime();
            return (
              <Pressable key={h.getTime()} style={[estilos.hora, on && estilos.chipOn]} onPress={() => setHora(h)}>
                <Text style={[estilos.chipTexto, on && estilos.chipTextoOn]}>{dois(h.getHours())}:{dois(h.getMinutes())}</Text>
              </Pressable>
            );
          })}
        </View>
      ) : (
        <Text style={estilos.dica}>Não há mais horários neste dia. Escolha outro dia.</Text>
      )}
      <Text style={estilos.dica}>O agendamento é feito com pelo menos 1 hora de antecedência.</Text>
    </Janela>
  );
}

const estilos = StyleSheet.create({
  fundo: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.35)' },
  folha: { backgroundColor: theme.paper, borderTopLeftRadius: 22, borderTopRightRadius: 22, paddingHorizontal: 18, paddingTop: 16, paddingBottom: 28, maxHeight: '85%' },
  topo: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 },
  titulo: { fontSize: 18, fontWeight: '700', color: theme.ink },
  x: { fontSize: 18, color: theme.textSecondary, fontWeight: '700' },
  botao: { backgroundColor: theme.amber, borderRadius: 13, padding: 14, alignItems: 'center', marginTop: 14 },
  botaoTexto: { color: theme.ink, fontWeight: '700', fontSize: 15 },
  rotulo: { fontSize: 13, fontWeight: '700', color: theme.ink, marginTop: 10, marginBottom: 8 },
  linha: { gap: 8 },
  chip: { borderWidth: 1, borderColor: theme.line, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 9 },
  chipOn: { backgroundColor: theme.amber, borderColor: theme.amber },
  chipTexto: { fontSize: 13, color: theme.ink },
  chipTextoOn: { fontWeight: '700' },
  grade: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  hora: { borderWidth: 1, borderColor: theme.line, borderRadius: 10, paddingVertical: 10, width: '22.5%', alignItems: 'center' },
  dica: { fontSize: 12, color: theme.textSecondary, marginTop: 12 },
});
