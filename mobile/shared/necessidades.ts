/** Necessidades que o passageiro marca ao pedir a corrida (o motorista vê antes de aceitar). */
export const NECESSIDADES: { id: string; rotulo: string }[] = [
  { id: 'bagagem', rotulo: '🧳 Bagagem' },
  { id: 'pet', rotulo: '🐶 Pet' },
  { id: 'cadeirinha', rotulo: '👶 Cadeirinha' },
  { id: 'acessivel', rotulo: '♿ Acessibilidade' },
  { id: 'ar', rotulo: '❄️ Ar-condicionado' },
];

export function rotuloNecessidade(id: string): string {
  return NECESSIDADES.find((n) => n.id === id)?.rotulo ?? id;
}
