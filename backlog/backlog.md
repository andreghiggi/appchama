# Vai de 55 — Recursos dos apps Passageiro e Motorista

*Versão do levantamento: 15/12/2026 · Passageiro v33 · Motorista v27 (Google Play, teste interno e alpha; iOS no TestFlight) · Cidade-base: Encantado/RS (atende o estado do RS)*

Este documento lista o que **já existe e funciona hoje** em cada app, como o sistema se comporta por trás, e o que ainda falta decidir ou implementar antes do lançamento. Foi montado a partir do código-fonte e de verificações automáticas do servidor; os testes com usuários reais ainda estão em andamento.

Legenda: ✅ pronto · ⚠️ parcial / depende de configuração · ❌ não existe

## 1. Visão geral

| Peça | O que é |
|---|---|
| App Passageiro | Android e iOS. Pede e acompanha a corrida, paga, agenda, conversa e pede ajuda. |
| App Motorista | Android e iOS. Recebe ofertas, executa a corrida, controla carteira, ganhos e saques. |
| Servidor (API) | Único para os dois apps e para várias marcas (white-label). |
| Painel administrativo | Quem opera o negócio: motoristas, corridas, pagamentos, saques, cidades, tarifas, cupons, chamados e sugestões. |
| Pagamentos | Asaas (Pix e cartão) e pagamento direto ao motorista (dinheiro, Pix pessoal, maquininha). |
| Mapas e endereços | Mapbox (rota/preço) e Google Places (busca de endereço). |
| Avisos | Notificação push, SMS e WhatsApp (código de login); no motorista, toque alto e vibração repetidos até responder. |

iOS: os dois apps compilam e sobem ao TestFlight; a publicação na App Store depende da revisão da Apple.

## 2. App do Passageiro

### 2.1 Funcionalidades

| Recurso | Status | Como funciona |
|---|---|---|
| Entrar com celular + código | ✅ | Código de 6 dígitos por WhatsApp, com SMS de reserva. Também entra com telefone e senha, e redefine a senha por SMS. Contas de teste têm código fixo. |
| Termos de uso | ✅ | Aceite em duas etapas, com rolagem obrigatória. Versão atual 2026-12-14.1 (pagamento, corrida longa, espera, cupom e SOS). |
| GPS obrigatório | ✅ | O app bloqueia o uso até a localização estar ligada e permitida. |
| Mapa maior e posição atual | ✅ | Origem preenchida pelo GPS; botão "Recentralizar". |
| Escolher destino | ✅ | Busca de endereço com sugestões. Atende o estado do RS inteiro em embarque e destino (liga/desliga por cidade no painel). |
| Ponto de referência no embarque | ✅ | O passageiro escreve; o motorista vê na oferta e na corrida. |
| Paradas no caminho | ✅ | O passageiro monta as paradas (+R$ 3,00 cada, configurável); o motorista marca "cheguei" e "seguir". |
| Valor estimado antes de pedir | ✅ | Mostra o valor com base em distância e tempo da rota (preço fechado). |
| Necessidades da viagem | ✅ | Pet, bagagem e outras necessidades. O sistema só chama motoristas que atendem o que foi pedido; se ninguém atende, o app avisa quais necessidades faltam. |
| Corrida para outra pessoa | ✅ | Informa quem vai viajar; essa pessoa recebe SMS com os dados da corrida. |
| Pedir corrida | ✅ | O sistema procura motorista a partir da posição do passageiro, em raio progressivo. |
| Agendar corrida | ✅ | Até 7 dias à frente; ativa 10 minutos antes. Cancela pela aba Corridas. Lembrete automático antes do horário. |
| Acompanhar a corrida | ✅ | Situação, cartão do motorista (nome, nota, veículo, placa) e posição dele no mapa em tempo real. Botão "Estou a caminho". |
| Chat da corrida | ✅ | Conversa com o motorista, com frases prontas. O histórico fica no painel. |
| Ligar para o motorista | ✅ | Botão Ligar durante a corrida. |
| Compartilhar viagem | ✅ | Link para a família acompanhar. |
| Botão SOS | ✅ | Avisa o contato de emergência cadastrado e a equipe. |
| Cancelar corrida | ✅ | Disponível até o motorista iniciar. Taxa de cancelamento existe e vem desligada por padrão (ligada por cidade/marca). |
| Corrida longa (acima de 100 km) | ✅ | Cobrança antecipada, com devolução total ou menos a taxa em caso de cancelamento. Limite e taxa configuráveis no painel. |
| Espera | ✅ | Contador de espera na corrida (tempo grátis e valor por minuto por cidade; vem desligado por padrão). |
| Cupom de desconto | ✅ | O passageiro informa o cupom antes de pedir. |
| Indicação de amigos | ✅ | Código de indicação para passageiros. |
| Pagar pela empresa | ✅ | Conta empresa com fatura mensal. |
| Motorista favorito / bloqueado | ✅ | O passageiro marca quem prefere e quem não quer mais. |
| Sem motorista disponível | ✅ | Avisa e oferece pedir outra corrida. |
| Pagamento | ✅ | Pix (QR + copia-e-cola), cartão (janela segura do Asaas) ou pagar direto ao motorista (dinheiro, Pix pessoal, maquininha). Pode trocar a forma escolhida. |
| Avaliar motorista | ✅ | Nota de 1 a 5 e comentário. |
| Recibo | ✅ | Comprovante da corrida no app. |
| Histórico de corridas | ✅ | Lista das corridas anteriores e das agendadas. |
| Atalhos Casa e Trabalho | ✅ | Endereços salvos para pedir mais rápido. |
| Ajuda e suporte dentro do app | ✅ | Abre chamado por assunto, liga a uma corrida e conversa com a equipe; recebe aviso quando respondem. Mostra os contatos da marca. |
| Adicional "por fora" | ✅ | O motorista pede durante a viagem; o passageiro concorda ou não. Se não concordar, a equipe recebe um chamado automático. Pago direto ao motorista. |
| Excluir a própria conta | ✅ | Pelo app (exigência do Google Play). |
| Aviso de nova versão e push | ✅ | O app avisa quando há atualização; push a cada mudança de situação. |

### 2.2 Fluxo resumido

Entra → define o destino (e paradas, necessidades, referência) → vê o valor → pede (ou agenda) → motorista aceita, chega e inicia → corrida termina → paga → avalia → recibo.

## 3. App do Motorista

### 3.1 Funcionalidades

| Recurso | Status | Como funciona |
|---|---|---|
| Cadastro de motorista | ✅ | Nome, telefone, senha, CNH (número, validade, EAR e foto), veículo (placa, modelo, cor, ano) e cidade. O mesmo telefone pode ser passageiro e motorista (contas separadas). |
| Aprovação | ✅ | Fica pendente; a equipe valida o código e aprova no painel. Quem foi excluído pode se cadastrar de novo. |
| Login e senha | ✅ | Telefone + senha; redefinição por SMS. |
| Termos de uso | ✅ | Mesmo aceite em duas etapas. |
| Painel do motorista | ✅ | Mapa no centro, barra de atalhos, ficar online/offline, ganhos de hoje, saldo da carteira. Entra disponível. |
| Localização em segundo plano | ✅ | Continua enviando a posição com o app minimizado. Sem sinal, não recebe oferta. |
| Receber oferta de corrida | ✅ | Origem, destino e valor líquido em destaque, ponto de referência, necessidades. 45 segundos para aceitar. Toque alto próprio e a oferta abre por cima de outros apps (Android). A mesma corrida toca para até 3 motoristas ao mesmo tempo. |
| O que eu atendo | ✅ | O motorista liga as necessidades que atende (pet, bagagem etc.). Só recebe ofertas compatíveis. |
| Aceitar só com crédito | ✅ | Regra de saldo mínimo e limite negativo da carteira (ver seção 5). |
| Corrida ativa | ✅ | Cheguei, Iniciar, Finalizar; mapa com rota; paradas no caminho; cancelar. |
| Chat e ligação com o passageiro | ✅ | Chat com frases prontas e botão Ligar. |
| Cancelar antes de iniciar | ✅ | A corrida do passageiro volta a procurar outro motorista, sem repetir quem cancelou. |
| Receber o pagamento | ✅ | "Aguardando pagamento" e "Pagamento recebido". No pagamento direto, "Confirmar recebimento". |
| Carteira | ✅ | Saldo, regras, total ganho, histórico e gráfico de ganhos (com km rodados e média por km). |
| Recarregar por Pix | ✅ | Gera Pix e o crédito entra quando o pagamento confirma. |
| Saque por Pix | ✅ | Mínimo R$ 20,00; 1 saque grátis por semana, taxa extra nos demais. Se falhar, o valor volta. |
| Histórico e relatório de ganhos | ✅ | "Minhas corridas" e gráfico. |
| Cobrar adicional (parada / espera) | ✅ | Pede valor e motivo na viagem; o passageiro precisa concordar. |
| Próxima corrida com passageiro no carro | ✅ | Após 20% do trajeto, pode aceitar a próxima, que começa só quando finalizar a atual. |
| Ajuda e suporte dentro do app | ✅ | Abre chamado e conversa com a equipe. |
| Excluir a própria conta | ✅ | Pelo app. |
| Mensalidade e antecedentes | ⚠️ | Campos no painel; cobrança e checagem são manuais. |
| Documentos extras (CRLV, foto do veículo) | ❌ | Só a CNH é enviada hoje. |

### 3.2 Fluxo resumido

Cadastro → aprovação da equipe → recarrega crédito → fica online → recebe oferta (45 s) → aceita → cheguei → inicia → finaliza → recebe (Pix/cartão pelo sistema ou direto) → saca.

## 4. Como o sistema trabalha por trás

### 4.1 Como a corrida é cobrada

Tudo configurado por cidade, no painel:

- Bandeirada: valor fixo no início de toda corrida.
- Distância: quilômetros da rota × valor do km, com faixas opcionais para viagens longas (cálculo progressivo, sem degrau).
- Tempo: minutos de viagem × valor por minuto.
- Paradas no caminho: valor por parada (padrão R$ 3,00).
- Tarifa mínima: se a soma ficar abaixo, cobra-se o mínimo.

Preço fechado: o passageiro vê o valor antes de pedir e paga exatamente esse valor.

Exemplo de faixas (km R$ 4,00; a partir do km 5, R$ 3,50; a partir do km 10, R$ 3,00):

| Viagem | Conta | Valor | Km médio |
|---|---|---|---|
| 3 km | 3 × 4,00 | R$ 12,00 | R$ 4,00 |
| 8 km | 5 × 4,00 + 3 × 3,50 | R$ 30,50 | R$ 3,81 |
| 12 km | 5 × 4,00 + 5 × 3,50 + 2 × 3,00 | R$ 43,50 | R$ 3,63 |

Fora do cálculo: o adicional "por fora" (pago direto ao motorista) e a comissão (percentual sobre a corrida).

### 4.2 Busca de motorista

- Procura pela posição do passageiro, em raio progressivo (2 km, depois 3, 4...). A corrida toca para até 3 motoristas ao mesmo tempo, cada um com 45 segundos.
- Respeita as necessidades pedidas e os motoristas bloqueados.
- A corrida fica pendente até alguém aceitar ou o passageiro cancelar. Corridas abandonadas há mais de 6 horas são encerradas sozinhas.
- Limite de distância e área de atendimento por cidade; opção "só destino" (ex.: aeroporto).

### 4.3 Situações de uma corrida

Solicitada (ou Agendada) → Procurando → Aceita → Motorista chegou → Em viagem → Aguardando pagamento → Concluída. Alternativas: cancelada pelo passageiro, cancelada pelo motorista, sem motorista disponível.

### 4.4 Corrida encadeada

Motorista com passageiro no carro entra na fila a partir de 20% do trajeto, com embarque a até 5 km do destino atual. Percentual e distância ajustáveis por cidade.

### 4.5 Adicional "por fora"

Só durante a viagem. Ao discordar, abre-se um chamado automático. Não soma no valor da corrida, no Pix/cartão nem na comissão.

### 4.6 Pagamento do passageiro

| Forma | O que acontece |
|---|---|
| Pix | QR/copia-e-cola no Asaas; confirmação automática (webhook). |
| Cartão | Janela segura do Asaas; confirmação por webhook e conferência a cada 10 min. |
| Direto ao motorista | Dinheiro, Pix pessoal ou maquininha; o motorista confirma o recebimento. |
| Empresa | Conta empresa com fatura mensal. |

Pagamentos pendentes há mais de 3 dias são cancelados automaticamente.

### 4.7 Cupom, indicação, espera e cancelamento

- **Cupom:** criado e acompanhado no painel.
- **Indicação:** passageiro indica amigos com um código.
- **Espera:** tempo grátis e valor por minuto por cidade (desligado por padrão).
- **Cancelamento:** a taxa vem desligada por padrão; quando ligada, a dívida é somada na próxima corrida.
- **Corrida longa (acima de 100 km):** cobrança antecipada, com devolução total ou menos a taxa.

## 5. Dinheiro: comissão, crédito e saque

- A plataforma fica com uma comissão por corrida (hoje 7%, percentual por marca no painel), com divisão entre os sócios.
- O motorista tem uma carteira única, com saldo mínimo para começar e limite negativo depois da primeira recarga.
- Pix ou cartão pelo app: a comissão fica retida e o restante cai na carteira. Pagamento direto: o motorista fica com o valor e a comissão é descontada da carteira.
- Recarga por Pix ou crédito manual da equipe no painel.
- Saque por Pix para a chave cadastrada: mínimo R$ 20,00, 1 saque grátis por semana e taxa extra nos demais; conferido a cada 10 min.

## 6. Painel administrativo (equipe)

| Área | O que faz |
|---|---|
| Cidades | Cadastro, área de atendimento, tarifas, espera, corrida longa, "só destino", estado todo, aceita cadastro de motoristas. |
| Motoristas | Aprovar/rejeitar, validar código, ver CNH, necessidades atendidas, antecedentes, mensalidade, saldo, adicionar crédito. |
| Veículos | Veículos dos motoristas. |
| Corridas | Lista e detalhes, selo das necessidades, histórico do chat; criar corrida pelo painel. |
| Pagamentos e Saques | Situação no Asaas e pedidos de saque. |
| Cupons e indicações | Cadastro e acompanhamento. |
| Chamados de suporte | Conversa completa com passageiros e motoristas. |
| Sugestões de melhoria | Anota pedidos dos clientes, com situação, prioridade e quem pediu. |
| Configuração de pagamentos | Chaves Asaas, formas liberadas, comissão. |
| Marcas / usuários | Gestão multi-marca e usuários do painel; totais de passageiros e motoristas no início. |

## 7. Situação de publicação

- **Google Play (teste interno e alpha):** Passageiro v33 e Motorista v27.
- **iOS (TestFlight):** Passageiro v33 (build 15); Motorista v27 (build 13, envio em andamento).
- A produção do Google Play exige conta pessoal com 12 testadores por 14 dias de teste fechado.

## 8. O que falta antes de lançar

### Obrigatório

- Conta de produção do Asaas e teste de Pix, cartão e saque com dinheiro real; repasse automático ao sócio (precisa do walletId).
- Textos legais finais e dados do responsável para as fichas das lojas.
- Contatos de suporte da marca (WhatsApp, e-mail, telefone) cadastrados no painel.
- Testes de campo com motoristas e passageiros reais, inclusive notificação e toque com a tela desligada.
- Teste fechado de 12 testadores × 14 dias para liberar a produção no Google Play; revisão da Apple.

### Recomendado

| Item | Por quê |
|---|---|
| WhatsApp para avisos da corrida | Falta conta Meta/Twilio. |
| Ligação sem mostrar o número | Privacidade; hoje o botão Ligar mostra o número. |
| Horas online do motorista | Não existe esse registro hoje. |
| Regra de indicação para motorista | Falta definir o bônus. |
| Cobrança automática da mensalidade e antecedentes | Hoje é manual. |
| Documentos extras do motorista | Só a CNH é enviada. |

### Para decidir com a equipe

- Valores de espera, de cancelamento e da corrida longa.
- Percentual de comissão, saque e limites da carteira.
- Manter a opção "pagar direto ao motorista" no lançamento.
