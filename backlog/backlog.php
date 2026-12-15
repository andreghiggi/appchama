<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Vai de 55 — Backlog</title>
<style>
:root{--ink:#111;--bg:#fff;--mut:#555;--line:#e3e3e3;--amber:#FCD200;--soft:#fafafa}
@media(prefers-color-scheme:dark){:root{--ink:#eee;--bg:#161616;--mut:#aaa;--line:#333;--soft:#1e1e1e}}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
header{background:#111;border-bottom:4px solid var(--amber);padding:14px 16px}
header b{color:var(--amber);font-size:18px}
main{max-width:960px;margin:0 auto;padding:8px 16px 48px}
h1{font-size:1.7rem;margin:1.2rem 0 .4rem}h2{margin-top:2.2rem;border-bottom:2px solid var(--amber);padding-bottom:4px}h3{margin-top:1.6rem}
.wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;font-size:.92rem;margin:.8rem 0}
th,td{border:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top}th{background:var(--soft)}
em{color:var(--mut)}
</style></head><body>
<header><b>Vai de 55</b></header><main>
<h1>Vai de 55 — Recursos dos apps Passageiro e Motorista</h1>
<p><em>Versão do levantamento: 15/12/2026 · Passageiro v33 · Motorista v27 (Google Play, teste interno e alpha; iOS no TestFlight) · Cidade-base: Encantado/RS (atende o estado do RS)</em></p>
<p>Este documento lista o que <strong>já existe e funciona hoje</strong> em cada app, como o sistema se comporta por trás, e o que ainda falta decidir ou implementar antes do lançamento. Foi montado a partir do código-fonte e de verificações automáticas do servidor; os testes com usuários reais ainda estão em andamento.</p>
<p>Legenda: ✅ pronto · ⚠️ parcial / depende de configuração · ❌ não existe</p>
<h2>1. Visão geral</h2>
<div class="wrap"><table>
<thead>
<tr>
<th>Peça</th>
<th>O que é</th>
</tr>
</thead>
<tbody>
<tr>
<td>App Passageiro</td>
<td>Android e iOS. Pede e acompanha a corrida, paga, agenda, conversa e pede ajuda.</td>
</tr>
<tr>
<td>App Motorista</td>
<td>Android e iOS. Recebe ofertas, executa a corrida, controla carteira, ganhos e saques.</td>
</tr>
<tr>
<td>Servidor (API)</td>
<td>Único para os dois apps e para várias marcas (white-label).</td>
</tr>
<tr>
<td>Painel administrativo</td>
<td>Quem opera o negócio: motoristas, corridas, pagamentos, saques, cidades, tarifas, cupons, chamados e sugestões.</td>
</tr>
<tr>
<td>Pagamentos</td>
<td>Asaas (Pix e cartão) e pagamento direto ao motorista (dinheiro, Pix pessoal, maquininha).</td>
</tr>
<tr>
<td>Mapas e endereços</td>
<td>Mapbox (rota/preço) e Google Places (busca de endereço).</td>
</tr>
<tr>
<td>Avisos</td>
<td>Notificação push, SMS e WhatsApp (código de login); no motorista, toque alto e vibração repetidos até responder.</td>
</tr>
</tbody>
</table></div>
<p>iOS: os dois apps compilam e sobem ao TestFlight; a publicação na App Store depende da revisão da Apple.</p>
<h2>2. App do Passageiro</h2>
<h3>2.1 Funcionalidades</h3>
<div class="wrap"><table>
<thead>
<tr>
<th>Recurso</th>
<th>Status</th>
<th>Como funciona</th>
</tr>
</thead>
<tbody>
<tr>
<td>Entrar com celular + código</td>
<td>✅</td>
<td>Código de 6 dígitos por WhatsApp, com SMS de reserva. Também entra com telefone e senha, e redefine a senha por SMS. Contas de teste têm código fixo.</td>
</tr>
<tr>
<td>Termos de uso</td>
<td>✅</td>
<td>Aceite em duas etapas, com rolagem obrigatória. Versão atual 2026-12-14.1 (pagamento, corrida longa, espera, cupom e SOS).</td>
</tr>
<tr>
<td>GPS obrigatório</td>
<td>✅</td>
<td>O app bloqueia o uso até a localização estar ligada e permitida.</td>
</tr>
<tr>
<td>Mapa maior e posição atual</td>
<td>✅</td>
<td>Origem preenchida pelo GPS; botão "Recentralizar".</td>
</tr>
<tr>
<td>Escolher destino</td>
<td>✅</td>
<td>Busca de endereço com sugestões. Atende o estado do RS inteiro em embarque e destino (liga/desliga por cidade no painel).</td>
</tr>
<tr>
<td>Ponto de referência no embarque</td>
<td>✅</td>
<td>O passageiro escreve; o motorista vê na oferta e na corrida.</td>
</tr>
<tr>
<td>Paradas no caminho</td>
<td>✅</td>
<td>O passageiro monta as paradas (+R$ 3,00 cada, configurável); o motorista marca "cheguei" e "seguir".</td>
</tr>
<tr>
<td>Valor estimado antes de pedir</td>
<td>✅</td>
<td>Mostra o valor com base em distância e tempo da rota (preço fechado).</td>
</tr>
<tr>
<td>Necessidades da viagem</td>
<td>✅</td>
<td>Pet, bagagem e outras necessidades. O sistema só chama motoristas que atendem o que foi pedido; se ninguém atende, o app avisa quais necessidades faltam.</td>
</tr>
<tr>
<td>Corrida para outra pessoa</td>
<td>✅</td>
<td>Informa quem vai viajar; essa pessoa recebe SMS com os dados da corrida.</td>
</tr>
<tr>
<td>Pedir corrida</td>
<td>✅</td>
<td>O sistema procura motorista a partir da posição do passageiro, em raio progressivo.</td>
</tr>
<tr>
<td>Agendar corrida</td>
<td>✅</td>
<td>Até 7 dias à frente; ativa 10 minutos antes. Cancela pela aba Corridas. Lembrete automático antes do horário.</td>
</tr>
<tr>
<td>Acompanhar a corrida</td>
<td>✅</td>
<td>Situação, cartão do motorista (nome, nota, veículo, placa) e posição dele no mapa em tempo real. Botão "Estou a caminho".</td>
</tr>
<tr>
<td>Chat da corrida</td>
<td>✅</td>
<td>Conversa com o motorista, com frases prontas. O histórico fica no painel.</td>
</tr>
<tr>
<td>Ligar para o motorista</td>
<td>✅</td>
<td>Botão Ligar durante a corrida.</td>
</tr>
<tr>
<td>Compartilhar viagem</td>
<td>✅</td>
<td>Link para a família acompanhar.</td>
</tr>
<tr>
<td>Botão SOS</td>
<td>✅</td>
<td>Avisa o contato de emergência cadastrado e a equipe.</td>
</tr>
<tr>
<td>Cancelar corrida</td>
<td>✅</td>
<td>Disponível até o motorista iniciar. Taxa de cancelamento existe e vem desligada por padrão (ligada por cidade/marca).</td>
</tr>
<tr>
<td>Corrida longa (acima de 100 km)</td>
<td>✅</td>
<td>Cobrança antecipada, com devolução total ou menos a taxa em caso de cancelamento. Limite e taxa configuráveis no painel.</td>
</tr>
<tr>
<td>Espera</td>
<td>✅</td>
<td>Contador de espera na corrida (tempo grátis e valor por minuto por cidade; vem desligado por padrão).</td>
</tr>
<tr>
<td>Cupom de desconto</td>
<td>✅</td>
<td>O passageiro informa o cupom antes de pedir.</td>
</tr>
<tr>
<td>Indicação de amigos</td>
<td>✅</td>
<td>Código de indicação para passageiros.</td>
</tr>
<tr>
<td>Pagar pela empresa</td>
<td>✅</td>
<td>Conta empresa com fatura mensal.</td>
</tr>
<tr>
<td>Motorista favorito / bloqueado</td>
<td>✅</td>
<td>O passageiro marca quem prefere e quem não quer mais.</td>
</tr>
<tr>
<td>Sem motorista disponível</td>
<td>✅</td>
<td>Avisa e oferece pedir outra corrida.</td>
</tr>
<tr>
<td>Pagamento</td>
<td>✅</td>
<td>Pix (QR + copia-e-cola), cartão (janela segura do Asaas) ou pagar direto ao motorista (dinheiro, Pix pessoal, maquininha). Pode trocar a forma escolhida.</td>
</tr>
<tr>
<td>Avaliar motorista</td>
<td>✅</td>
<td>Nota de 1 a 5 e comentário.</td>
</tr>
<tr>
<td>Recibo</td>
<td>✅</td>
<td>Comprovante da corrida no app.</td>
</tr>
<tr>
<td>Histórico de corridas</td>
<td>✅</td>
<td>Lista das corridas anteriores e das agendadas.</td>
</tr>
<tr>
<td>Atalhos Casa e Trabalho</td>
<td>✅</td>
<td>Endereços salvos para pedir mais rápido.</td>
</tr>
<tr>
<td>Ajuda e suporte dentro do app</td>
<td>✅</td>
<td>Abre chamado por assunto, liga a uma corrida e conversa com a equipe; recebe aviso quando respondem. Mostra os contatos da marca.</td>
</tr>
<tr>
<td>Adicional "por fora"</td>
<td>✅</td>
<td>O motorista pede durante a viagem; o passageiro concorda ou não. Se não concordar, a equipe recebe um chamado automático. Pago direto ao motorista.</td>
</tr>
<tr>
<td>Excluir a própria conta</td>
<td>✅</td>
<td>Pelo app (exigência do Google Play).</td>
</tr>
<tr>
<td>Aviso de nova versão e push</td>
<td>✅</td>
<td>O app avisa quando há atualização; push a cada mudança de situação.</td>
</tr>
</tbody>
</table></div>
<h3>2.2 Fluxo resumido</h3>
<p>Entra → define o destino (e paradas, necessidades, referência) → vê o valor → pede (ou agenda) → motorista aceita, chega e inicia → corrida termina → paga → avalia → recibo.</p>
<h2>3. App do Motorista</h2>
<h3>3.1 Funcionalidades</h3>
<div class="wrap"><table>
<thead>
<tr>
<th>Recurso</th>
<th>Status</th>
<th>Como funciona</th>
</tr>
</thead>
<tbody>
<tr>
<td>Cadastro de motorista</td>
<td>✅</td>
<td>Nome, telefone, senha, CNH (número, validade, EAR e foto), veículo (placa, modelo, cor, ano) e cidade. O mesmo telefone pode ser passageiro e motorista (contas separadas).</td>
</tr>
<tr>
<td>Aprovação</td>
<td>✅</td>
<td>Fica pendente; a equipe valida o código e aprova no painel. Quem foi excluído pode se cadastrar de novo.</td>
</tr>
<tr>
<td>Login e senha</td>
<td>✅</td>
<td>Telefone + senha; redefinição por SMS.</td>
</tr>
<tr>
<td>Termos de uso</td>
<td>✅</td>
<td>Mesmo aceite em duas etapas.</td>
</tr>
<tr>
<td>Painel do motorista</td>
<td>✅</td>
<td>Mapa no centro, barra de atalhos, ficar online/offline, ganhos de hoje, saldo da carteira. Entra disponível.</td>
</tr>
<tr>
<td>Localização em segundo plano</td>
<td>✅</td>
<td>Continua enviando a posição com o app minimizado. Sem sinal, não recebe oferta.</td>
</tr>
<tr>
<td>Receber oferta de corrida</td>
<td>✅</td>
<td>Origem, destino e valor líquido em destaque, ponto de referência, necessidades. 45 segundos para aceitar. Toque alto próprio e a oferta abre por cima de outros apps (Android). A mesma corrida toca para até 3 motoristas ao mesmo tempo.</td>
</tr>
<tr>
<td>O que eu atendo</td>
<td>✅</td>
<td>O motorista liga as necessidades que atende (pet, bagagem etc.). Só recebe ofertas compatíveis.</td>
</tr>
<tr>
<td>Aceitar só com crédito</td>
<td>✅</td>
<td>Regra de saldo mínimo e limite negativo da carteira (ver seção 5).</td>
</tr>
<tr>
<td>Corrida ativa</td>
<td>✅</td>
<td>Cheguei, Iniciar, Finalizar; mapa com rota; paradas no caminho; cancelar.</td>
</tr>
<tr>
<td>Chat e ligação com o passageiro</td>
<td>✅</td>
<td>Chat com frases prontas e botão Ligar.</td>
</tr>
<tr>
<td>Cancelar antes de iniciar</td>
<td>✅</td>
<td>A corrida do passageiro volta a procurar outro motorista, sem repetir quem cancelou.</td>
</tr>
<tr>
<td>Receber o pagamento</td>
<td>✅</td>
<td>"Aguardando pagamento" e "Pagamento recebido". No pagamento direto, "Confirmar recebimento".</td>
</tr>
<tr>
<td>Carteira</td>
<td>✅</td>
<td>Saldo, regras, total ganho, histórico e gráfico de ganhos (com km rodados e média por km).</td>
</tr>
<tr>
<td>Recarregar por Pix</td>
<td>✅</td>
<td>Gera Pix e o crédito entra quando o pagamento confirma.</td>
</tr>
<tr>
<td>Saque por Pix</td>
<td>✅</td>
<td>Mínimo R$ 20,00; 1 saque grátis por semana, taxa extra nos demais. Se falhar, o valor volta.</td>
</tr>
<tr>
<td>Histórico e relatório de ganhos</td>
<td>✅</td>
<td>"Minhas corridas" e gráfico.</td>
</tr>
<tr>
<td>Cobrar adicional (parada / espera)</td>
<td>✅</td>
<td>Pede valor e motivo na viagem; o passageiro precisa concordar.</td>
</tr>
<tr>
<td>Próxima corrida com passageiro no carro</td>
<td>✅</td>
<td>Após 20% do trajeto, pode aceitar a próxima, que começa só quando finalizar a atual.</td>
</tr>
<tr>
<td>Ajuda e suporte dentro do app</td>
<td>✅</td>
<td>Abre chamado e conversa com a equipe.</td>
</tr>
<tr>
<td>Excluir a própria conta</td>
<td>✅</td>
<td>Pelo app.</td>
</tr>
<tr>
<td>Mensalidade e antecedentes</td>
<td>⚠️</td>
<td>Campos no painel; cobrança e checagem são manuais.</td>
</tr>
<tr>
<td>Documentos extras (CRLV, foto do veículo)</td>
<td>❌</td>
<td>Só a CNH é enviada hoje.</td>
</tr>
</tbody>
</table></div>
<h3>3.2 Fluxo resumido</h3>
<p>Cadastro → aprovação da equipe → recarrega crédito → fica online → recebe oferta (45 s) → aceita → cheguei → inicia → finaliza → recebe (Pix/cartão pelo sistema ou direto) → saca.</p>
<h2>4. Como o sistema trabalha por trás</h2>
<h3>4.1 Como a corrida é cobrada</h3>
<p>Tudo configurado por cidade, no painel:</p>
<ul>
<li>Bandeirada: valor fixo no início de toda corrida.</li>
<li>Distância: quilômetros da rota × valor do km, com faixas opcionais para viagens longas (cálculo progressivo, sem degrau).</li>
<li>Tempo: minutos de viagem × valor por minuto.</li>
<li>Paradas no caminho: valor por parada (padrão R$ 3,00).</li>
<li>Tarifa mínima: se a soma ficar abaixo, cobra-se o mínimo.</li>
</ul>
<p>Preço fechado: o passageiro vê o valor antes de pedir e paga exatamente esse valor.</p>
<p>Exemplo de faixas (km R$ 4,00; a partir do km 5, R$ 3,50; a partir do km 10, R$ 3,00):</p>
<div class="wrap"><table>
<thead>
<tr>
<th>Viagem</th>
<th>Conta</th>
<th>Valor</th>
<th>Km médio</th>
</tr>
</thead>
<tbody>
<tr>
<td>3 km</td>
<td>3 × 4,00</td>
<td>R$ 12,00</td>
<td>R$ 4,00</td>
</tr>
<tr>
<td>8 km</td>
<td>5 × 4,00 + 3 × 3,50</td>
<td>R$ 30,50</td>
<td>R$ 3,81</td>
</tr>
<tr>
<td>12 km</td>
<td>5 × 4,00 + 5 × 3,50 + 2 × 3,00</td>
<td>R$ 43,50</td>
<td>R$ 3,63</td>
</tr>
</tbody>
</table></div>
<p>Fora do cálculo: o adicional "por fora" (pago direto ao motorista) e a comissão (percentual sobre a corrida).</p>
<h3>4.2 Busca de motorista</h3>
<ul>
<li>Procura pela posição do passageiro, em raio progressivo (2 km, depois 3, 4...). A corrida toca para até 3 motoristas ao mesmo tempo, cada um com 45 segundos.</li>
<li>Respeita as necessidades pedidas e os motoristas bloqueados.</li>
<li>A corrida fica pendente até alguém aceitar ou o passageiro cancelar. Corridas abandonadas há mais de 6 horas são encerradas sozinhas.</li>
<li>Limite de distância e área de atendimento por cidade; opção "só destino" (ex.: aeroporto).</li>
</ul>
<h3>4.3 Situações de uma corrida</h3>
<p>Solicitada (ou Agendada) → Procurando → Aceita → Motorista chegou → Em viagem → Aguardando pagamento → Concluída. Alternativas: cancelada pelo passageiro, cancelada pelo motorista, sem motorista disponível.</p>
<h3>4.4 Corrida encadeada</h3>
<p>Motorista com passageiro no carro entra na fila a partir de 20% do trajeto, com embarque a até 5 km do destino atual. Percentual e distância ajustáveis por cidade.</p>
<h3>4.5 Adicional "por fora"</h3>
<p>Só durante a viagem. Ao discordar, abre-se um chamado automático. Não soma no valor da corrida, no Pix/cartão nem na comissão.</p>
<h3>4.6 Pagamento do passageiro</h3>
<div class="wrap"><table>
<thead>
<tr>
<th>Forma</th>
<th>O que acontece</th>
</tr>
</thead>
<tbody>
<tr>
<td>Pix</td>
<td>QR/copia-e-cola no Asaas; confirmação automática (webhook).</td>
</tr>
<tr>
<td>Cartão</td>
<td>Janela segura do Asaas; confirmação por webhook e conferência a cada 10 min.</td>
</tr>
<tr>
<td>Direto ao motorista</td>
<td>Dinheiro, Pix pessoal ou maquininha; o motorista confirma o recebimento.</td>
</tr>
<tr>
<td>Empresa</td>
<td>Conta empresa com fatura mensal.</td>
</tr>
</tbody>
</table></div>
<p>Pagamentos pendentes há mais de 3 dias são cancelados automaticamente.</p>
<h3>4.7 Cupom, indicação, espera e cancelamento</h3>
<ul>
<li><strong>Cupom:</strong> criado e acompanhado no painel.</li>
<li><strong>Indicação:</strong> passageiro indica amigos com um código.</li>
<li><strong>Espera:</strong> tempo grátis e valor por minuto por cidade (desligado por padrão).</li>
<li><strong>Cancelamento:</strong> a taxa vem desligada por padrão; quando ligada, a dívida é somada na próxima corrida.</li>
<li><strong>Corrida longa (acima de 100 km):</strong> cobrança antecipada, com devolução total ou menos a taxa.</li>
</ul>
<h2>5. Dinheiro: comissão, crédito e saque</h2>
<ul>
<li>A plataforma fica com uma comissão por corrida (hoje 7%, percentual por marca no painel), com divisão entre os sócios.</li>
<li>O motorista tem uma carteira única, com saldo mínimo para começar e limite negativo depois da primeira recarga.</li>
<li>Pix ou cartão pelo app: a comissão fica retida e o restante cai na carteira. Pagamento direto: o motorista fica com o valor e a comissão é descontada da carteira.</li>
<li>Recarga por Pix ou crédito manual da equipe no painel.</li>
<li>Saque por Pix para a chave cadastrada: mínimo R$ 20,00, 1 saque grátis por semana e taxa extra nos demais; conferido a cada 10 min.</li>
</ul>
<h2>6. Painel administrativo (equipe)</h2>
<div class="wrap"><table>
<thead>
<tr>
<th>Área</th>
<th>O que faz</th>
</tr>
</thead>
<tbody>
<tr>
<td>Cidades</td>
<td>Cadastro, área de atendimento, tarifas, espera, corrida longa, "só destino", estado todo, aceita cadastro de motoristas.</td>
</tr>
<tr>
<td>Motoristas</td>
<td>Aprovar/rejeitar, validar código, ver CNH, necessidades atendidas, antecedentes, mensalidade, saldo, adicionar crédito.</td>
</tr>
<tr>
<td>Veículos</td>
<td>Veículos dos motoristas.</td>
</tr>
<tr>
<td>Corridas</td>
<td>Lista e detalhes, selo das necessidades, histórico do chat; criar corrida pelo painel.</td>
</tr>
<tr>
<td>Pagamentos e Saques</td>
<td>Situação no Asaas e pedidos de saque.</td>
</tr>
<tr>
<td>Cupons e indicações</td>
<td>Cadastro e acompanhamento.</td>
</tr>
<tr>
<td>Chamados de suporte</td>
<td>Conversa completa com passageiros e motoristas.</td>
</tr>
<tr>
<td>Sugestões de melhoria</td>
<td>Anota pedidos dos clientes, com situação, prioridade e quem pediu.</td>
</tr>
<tr>
<td>Configuração de pagamentos</td>
<td>Chaves Asaas, formas liberadas, comissão.</td>
</tr>
<tr>
<td>Marcas / usuários</td>
<td>Gestão multi-marca e usuários do painel; totais de passageiros e motoristas no início.</td>
</tr>
</tbody>
</table></div>
<h2>7. Situação de publicação</h2>
<ul>
<li><strong>Google Play (teste interno e alpha):</strong> Passageiro v33 e Motorista v27.</li>
<li><strong>iOS (TestFlight):</strong> Passageiro v33 (build 15); Motorista v27 (build 13, envio em andamento).</li>
<li>A produção do Google Play exige conta pessoal com 12 testadores por 14 dias de teste fechado.</li>
</ul>
<h2>8. O que falta antes de lançar</h2>
<h3>Obrigatório</h3>
<ul>
<li>Conta de produção do Asaas e teste de Pix, cartão e saque com dinheiro real; repasse automático ao sócio (precisa do walletId).</li>
<li>Textos legais finais e dados do responsável para as fichas das lojas.</li>
<li>Contatos de suporte da marca (WhatsApp, e-mail, telefone) cadastrados no painel.</li>
<li>Testes de campo com motoristas e passageiros reais, inclusive notificação e toque com a tela desligada.</li>
<li>Teste fechado de 12 testadores × 14 dias para liberar a produção no Google Play; revisão da Apple.</li>
</ul>
<h3>Recomendado</h3>
<div class="wrap"><table>
<thead>
<tr>
<th>Item</th>
<th>Por quê</th>
</tr>
</thead>
<tbody>
<tr>
<td>WhatsApp para avisos da corrida</td>
<td>Falta conta Meta/Twilio.</td>
</tr>
<tr>
<td>Ligação sem mostrar o número</td>
<td>Privacidade; hoje o botão Ligar mostra o número.</td>
</tr>
<tr>
<td>Horas online do motorista</td>
<td>Não existe esse registro hoje.</td>
</tr>
<tr>
<td>Regra de indicação para motorista</td>
<td>Falta definir o bônus.</td>
</tr>
<tr>
<td>Cobrança automática da mensalidade e antecedentes</td>
<td>Hoje é manual.</td>
</tr>
<tr>
<td>Documentos extras do motorista</td>
<td>Só a CNH é enviada.</td>
</tr>
</tbody>
</table></div>
<h3>Para decidir com a equipe</h3>
<ul>
<li>Valores de espera, de cancelamento e da corrida longa.</li>
<li>Percentual de comissão, saque e limites da carteira.</li>
<li>Manter a opção "pagar direto ao motorista" no lançamento.</li>
</ul>
<h2>Anexo — Histórico de solicitações e atualizações (até 08/12/2026)</h2>
<h4>Atualização de 08/12/2026</h3>
<ul>
<li><strong>Corrida nova abre por cima de outros apps (Android):</strong> ✅ com o Waze, o Maps ou outro app aberto, ou com a tela bloqueada, a tela de aceitar/recusar abre sozinha e toca. Ao ficar online, o app pede ao motorista para liberar "Sobrepor a outros apps" e tirar o app da economia de bateria. No iPhone a Apple não deixa um app abrir por cima de outro: fica a notificação com som.</li>
<li><strong>Corrida mais rápida para o motorista perto:</strong> ✅ motorista "fantasma" (marcado online, mas com o app fechado ou sem sinal há mais de 2 minutos) não recebe mais oferta. Antes ele ocupava uma das 3 vagas e a corrida esperava 45 segundos por ninguém.</li>
<li><strong>EAR na CNH:</strong> ✅ no cadastro do motorista há a pergunta "Minha CNH tem EAR?" (Sim/Não). Com "Não" o cadastro não é concluído. No painel, a ficha do motorista mostra o EAR para conferir com a foto da CNH; motoristas antigos ficam "Não conferido" até o admin marcar.</li>
<li><strong>Passageiro não cancela depois de iniciada:</strong> ✅ o botão "Cancelar corrida" some quando o motorista inicia a viagem (o servidor também recusa).</li>
<li><strong>Convites de teste no iPhone:</strong> ✅ reenviados para a lista de 14 e-mails (TestFlight, os dois apps).</li>
</ul>
<h4>Atualização de 03/12/2026</h3>
<ul>
<li><strong>Corrida para vários motoristas ao mesmo tempo:</strong> ✅ no ar (3 motoristas mais perto; quem aceitar primeiro leva).</li>
<li><strong>Código de login por WhatsApp com SMS de reserva:</strong> ⚠️ pronto no sistema, <strong>desligado</strong> até escolher o fornecedor e configurar a conta de WhatsApp Business (WhatsApp oficial da Meta ou Twilio, com modelo de mensagem de autenticação aprovado). O SMS segue funcionando.</li>
<li><strong>Cadastro de motorista:</strong> ✅ corrigido o caso em que o motorista excluído no painel ficava preso (não entrava, não trocava a senha e não conseguia se cadastrar de novo). Agora basta enviar o cadastro novamente.</li>
<li><strong>Painel admin:</strong> nova área <strong>Sugestões de melhoria</strong> para anotar os pedidos (quem pediu, onde, prioridade e situação).</li>
</ul>
<h4>0. Solicitações de 02/12/2026 — para confirmar com quem pediu</h3>
<p>Tudo abaixo foi feito e publicado em 02/12/2026 (servidor, Google Play teste interno e TestFlight). Cada item diz <strong>o que foi entregue</strong>, <strong>como funciona</strong> e <strong>o que precisa de confirmação</strong>.</p>
<h4>0.1 Paradas no caminho (passageiro) — ✅ entregue</h3>
<div class="wrap"><table>
<thead>
<tr>
<th>Pedido</th>
<th>Como ficou</th>
</tr>
</thead>
<tbody>
<tr>
<td>Adicionar parada(s) entre origem e destino</td>
<td>Na tela do pedido, depois de escolher o destino, aparece <strong>"+ Adicionar parada"</strong>. Até <strong>5 paradas</strong>, na ordem em que o passageiro quer passar (Origem → parada 1 → parada 2 → Destino).</td>
</tr>
<tr>
<td>Remover e mudar a ordem antes de confirmar</td>
<td>Cada parada tem botões <strong>▲ ▼ ✕</strong> (sobe, desce, remove).</td>
</tr>
<tr>
<td>Rota e preço consideram o trajeto completo</td>
<td>A rota é traçada passando por todas as paradas, na ordem, e o preço é calculado sobre a distância do trajeto inteiro.</td>
</tr>
<tr>
<td>R$ 3,00 por parada</td>
<td>O valor final é: <strong>valor do trajeto completo + (nº de paradas × valor da parada)</strong>. O adicional aparece <strong>separado</strong> antes de confirmar: "Trajeto completo R$ X" e "2 paradas (2 × R$ 3,00): R$ 6,00".</td>
</tr>
<tr>
<td>Valor configurável no painel</td>
<td>Painel → Cidades → campo <strong>"Valor de cada parada no caminho"</strong> (padrão R$ 3,00, por cidade).</td>
</tr>
<tr>
<td>Motorista recebe a lista de paradas</td>
<td>A oferta mostra as paradas em ordem (e no mapa).</td>
</tr>
<tr>
<td>Navegação parada por parada</td>
<td>Durante a viagem o motorista vê <strong>"Cheguei na parada 1"</strong> → <strong>"Seguir para a próxima parada"</strong> → … → <strong>"Seguir para o destino"</strong> → <strong>"Finalizar corrida"</strong>. O mapa e o GPS externo apontam para a próxima parada. As paradas só podem ser marcadas <strong>na ordem</strong>, e o passageiro vê quando o motorista chegou em cada uma.</td>
</tr>
</tbody>
</table></div>
<p><em>A confirmar:</em> se o limite de <strong>5 paradas</strong> está bom.</p>
<h4>0.2 Cálculo do preço da corrida — ✅ entregue, <strong>com uma dúvida a confirmar</strong></h3>
<p>Foram enviadas duas regras diferentes. As duas foram implementadas e o painel escolhe qual vale (por cidade). <strong>Está valendo o "degrau" (taxímetro)</strong>, por ser a última recebida. <strong>Confirmar com quem pediu qual é a correta.</strong></p>
<div class="wrap"><table>
<thead>
<tr>
<th></th>
<th>Degrau (taxímetro) — <strong>em uso</strong></th>
<th>Parelho</th>
</tr>
</thead>
<tbody>
<tr>
<td>Regra</td>
<td>R$ 15,00 de arrancada já inclui os 3 primeiros km; do 3º ao 6º km R$ 1,20; do 6º ao 10º km R$ 2,20; depois do 10º km R$ 3,00 por km</td>
<td>A faixa é escolhida pela distância <strong>total</strong> e o valor do km vale para todos os km, mais R$ 15,00</td>
</tr>
<tr>
<td>5 km</td>
<td>R$ 17,40</td>
<td>R$ 21,00</td>
</tr>
<tr>
<td>8 km</td>
<td>R$ 23,00</td>
<td>R$ 32,60</td>
</tr>
<tr>
<td>15 km</td>
<td>R$ 42,40</td>
<td>R$ 60,00</td>
</tr>
<tr>
<td>140 km</td>
<td>R$ 417,40</td>
<td>R$ 435,00</td>
</tr>
</tbody>
</table></div>
<ul>
<li>Os valores de teste das duas regras foram conferidos automaticamente (2, 3, 5, 6, 8, 10, 15 e 140 km); 6 km exatos ficam na faixa de baixo no "parelho".</li>
<li><strong>Distância cobrada:</strong> só o trajeto do passageiro (origem → paradas → destino). O deslocamento do motorista até o passageiro <strong>não entra</strong> no preço. <strong>Sem cobrança por minuto.</strong> O preço é fechado: o passageiro paga o que viu antes de pedir.</li>
<li><strong>Painel configurável</strong> (Painel → Cidades → Tabela de preços): arrancada, valor por km, tarifa mínima, <strong>faixas de km</strong> (limites e valor de cada faixa), valor da parada e <strong>modo de cobrança</strong> (Degrau ou Parelho).</li>
<li><strong>Chamada:</strong> a corrida é oferecida primeiro ao motorista <strong>mais próximo da origem</strong>, depois ao seguinte (raio crescente 2 km, 3 km…; já existia).</li>
<li>A tabela do Vai de 55 foi aplicada em todas as cidades da marca (arrancada R$ 15,00, faixas 1,20 / 2,20 / 3,00).</li>
</ul>
<h4>0.3 Motorista já entra disponível — ✅ entregue</h3>
<p>Ao abrir o app, o motorista <strong>fica online sozinho</strong>, sem precisar ligar a chave (uma tentativa por abertura). Se não puder (sem crédito, GPS desligado, termos não aceitos), o app não mostra erro: continua offline e ele liga manualmente. Se desligar a chave depois, ela não religa sozinha naquela abertura.</p>
<h4>0.4 Outros carros não apareciam no mapa do passageiro — ✅ corrigido</h3>
<p><strong>Causa:</strong> o app do motorista só mandava a posição quando o carro andava 20 m; com o carro <strong>parado esperando corrida</strong>, a posição ficava velha e o servidor escondia o carro após 3 minutos (aparecia só o carro em movimento). <strong>Correção:</strong> o motorista online manda a posição <strong>a cada 10 segundos</strong>, parado ou não, e o servidor passou a considerar a posição válida por <strong>10 minutos</strong>.
<em>Observação:</em> aparelhos com economia de bateria agressiva podem pausar o app; vale pedir aos motoristas para deixar a bateria do app como "sem restrição".</p>
<h4>0.5 Termos de uso com aceite em duas etapas — ✅ entregue (texto precisa de revisão jurídica)</h3>
<div class="wrap"><table>
<thead>
<tr>
<th>Pedido</th>
<th>Como ficou</th>
</tr>
</thead>
<tbody>
<tr>
<td>Termos no cadastro do motorista, aceite obrigatório</td>
<td>Logo depois do cadastro/entrada, antes de qualquer outra tela, o app mostra os <strong>Termos de uso e contrato de adesão do motorista</strong>. Sem aceitar, o motorista <strong>não passa</strong> (e o servidor também barra ficar online e aceitar corrida).</td>
</tr>
<tr>
<td>Termos também para o passageiro</td>
<td>Mesma tela, com o texto do passageiro; sem aceitar, <strong>não pede corrida</strong>.</td>
</tr>
<tr>
<td>Não se responsabiliza por danos materiais, físicos nem acidentes entre passageiro e motorista</td>
<td>Cláusula 3 dos termos do motorista e cláusula 2 dos termos do passageiro (Vai de 55 como intermediária tecnológica).</td>
</tr>
<tr>
<td>Aceite em duas etapas</td>
<td><strong>Etapa 1:</strong> rolar até o fim do texto e marcar "Li os termos e concordo". <strong>Etapa 2:</strong> digitar o <strong>próprio nome completo</strong> (o servidor confere com o cadastro).</td>
</tr>
<tr>
<td>Prova de que a pessoa leu e concordou</td>
<td>Ficam gravados: data e hora de cada etapa, nome digitado, endereço de rede (IP), aparelho, versão e <strong>impressão digital (hash) do texto</strong> aceito. Mudou o texto, sobe a versão e <strong>todos aceitam de novo</strong>.</td>
</tr>
<tr>
<td>Cláusula de desvio de rota</td>
<td>Nos dois termos: se o passageiro pedir para mudar o trajeto fora do que foi montado no app, o <strong>motorista pode cobrar um adicional</strong>, combinado antes e recusável por qualquer das partes.</td>
</tr>
<tr>
<td>"Tem algum modelo de contrato?"</td>
<td>Foram redigidos os dois textos (motorista: contrato de adesão com requisitos, preço, conduta, localização, desvio de rota; passageiro: termos de uso). <strong>São um modelo inicial e devem ser revisados por advogado antes do lançamento</strong> (cláusulas que excluem responsabilidade têm limites no Código de Defesa do Consumidor). Os textos ficam em arquivos do servidor e podem ser editados.</td>
</tr>
</tbody>
</table></div>
<p><em>A confirmar:</em> (1) revisão jurídica do texto; (2) se o aceite da 2ª etapa por <strong>nome digitado</strong> basta ou se prefere <strong>código por SMS</strong> (depende do SMS real estar ligado em produção).</p>
<h4>0.6 Taxa do app na tela do motorista — ✅ removida</h3>
<p>Na oferta de corrida o motorista deixou de ver <strong>"Corrida R$ X · taxa do app R$ Y"</strong>. Ele continua vendo só <strong>"Você recebe R$ …"</strong>. A comissão continua sendo descontada normalmente na carteira; só deixou de aparecer nessa tela.
<em>A confirmar:</em> se havia outro lugar com a taxa que também deve sair (hoje a tela da corrida em andamento mostra "Sua parte" e o histórico mostra o valor da corrida).</p>
<h4>0.7 Forma de pagamento escolhida sem querer — ✅ corrigido</h3>
<p><strong>Problema relatado:</strong> o passageiro tocou numa forma de pagamento por engano e não conseguia escolher outra (principalmente "Pagar ao motorista", que escondia as outras opções).
<strong>Correção:</strong> agora, em "Pagar ao motorista", no Pix e no cartão aparece o botão <strong>"Escolher outra forma de pagamento"</strong>, que desfaz a escolha e mostra todas as opções de novo. A tela "Pagamento não concluído" do cartão continua pedindo para voltar ao app, e no app o passageiro pode tentar o cartão de novo ou trocar.</p>
<h4>0.8 Dúvida: a taxa do app sai do crédito de R$ 100? — resposta</h3>
<ul>
<li>A <strong>taxa (comissão, hoje 15%)</strong> é descontada <strong>corrida a corrida</strong>; ela <strong>não acumula</strong> como dívida. O motorista tem uma carteira só (saldo).</li>
<li><strong>Corrida paga pelo app (Pix ou cartão):</strong> o sistema já <strong>entra na carteira só a parte do motorista</strong> (valor da corrida menos a taxa). Ex.: corrida de R$ 14,18 → entram <strong>R$ 12,05</strong>. O saldo de recarga (os R$ 100) <strong>não é mexido</strong>. Por isso a carteira mostrou 100,00 + 12,05 = <strong>R$ 112,05</strong>.</li>
<li><strong>Corrida paga direto ao motorista (dinheiro/Pix pessoal):</strong> o motorista fica com o dinheiro e a taxa da corrida (15%) <strong>sai da carteira</strong> (do saldo/recarga). Ex.: corrida de R$ 100,00 paga em dinheiro → sai R$ 15,00 do saldo.</li>
<li>O saldo pode ficar <strong>negativo até R$ 20,00</strong>; passando disso, o motorista precisa <strong>recarregar</strong> para voltar a aceitar corridas.
<em>A confirmar:</em> se esse é o comportamento desejado em produção (percentual da taxa e o limite negativo de R$ 20,00 são configuráveis).</li>
</ul>

</main></body></html>
