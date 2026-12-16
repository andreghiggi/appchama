"""Gera as páginas legais do site (privacidade, termos e exclusão de conta) a partir de responsavel.json.
Uso: python gerar_paginas.py            -> grava em ./publicar (falha se faltar dado)
     python gerar_paginas.py --rascunho -> grava em ./rascunho com os campos em falta destacados
"""
import html
import json
import os
import sys

AQUI = os.path.dirname(os.path.abspath(__file__))
CAMPOS = {
    'razao_social': 'razão social ou nome do responsável',
    'documento': 'CNPJ ou CPF',
    'cidade_uf': 'cidade e UF',
    'email': 'e-mail de suporte',
    'whatsapp': 'WhatsApp de suporte',
    'vigencia': 'data de vigência',
}
rascunho = '--rascunho' in sys.argv
dados = json.load(open(os.path.join(AQUI, 'responsavel.json'), encoding='utf-8'))
falta = [c for c in CAMPOS if not str(dados.get(c) or '').strip()]
if falta and not rascunho:
    sys.exit('Preencha em responsavel.json: ' + ', '.join(CAMPOS[c] for c in falta))
D = {c: (f'<mark>[{CAMPOS[c]}]</mark>' if c in falta else html.escape(str(dados[c]))) for c in CAMPOS}

MOLDE = """<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{titulo} · Vai de 55</title>
<style>
body{{margin:0;font-family:system-ui,Segoe UI,Roboto,sans-serif;background:#fff;color:#1b1b1b;line-height:1.6}}
header{{background:#111;color:#fcd200;padding:18px 16px;font-weight:800;font-size:20px}}
main{{max-width:760px;margin:0 auto;padding:24px 16px 56px}}
h1{{font-size:26px;line-height:1.25}} h2{{font-size:18px;margin-top:28px}}
a{{color:#7a5c00}} nav a{{margin-right:14px;font-size:14px}}
input,select,button{{font:inherit;padding:12px;border-radius:8px;border:1px solid #888;width:100%;box-sizing:border-box;margin-top:6px}}
button{{background:#fcd200;border-color:#fcd200;font-weight:700;cursor:pointer}} button.perigo{{background:#b91c1c;border-color:#b91c1c;color:#fff}}
#msg{{margin-top:14px;font-weight:600}} mark{{background:#ffe27a}}
</style>
</head>
<body>
<header>Vai de 55</header>
<main>
<nav><a href="/privacidade/">Privacidade</a><a href="/termos/">Termos de uso</a><a href="/excluir-conta/">Excluir conta</a></nav>
<h1>{titulo}</h1>
{corpo}
</main>
</body>
</html>
"""

privacidade = f"""
<p>Vigente desde {D['vigencia']}. Esta política vale para os aplicativos <b>Vai de 55</b> (passageiro) e <b>Vai de 55 Motorista</b> e para o site vaide55.com.br.</p>
<h2>Quem é o responsável</h2>
<p>{D['razao_social']}, {D['documento']}, {D['cidade_uf']}. Contato sobre dados pessoais: {D['email']} · WhatsApp {D['whatsapp']}.</p>
<h2>Quais dados coletamos</h2>
<ul>
<li><b>Cadastro:</b> nome, telefone, e-mail, CPF e endereço, além dos endereços que você salvar (como casa e trabalho).</li>
<li><b>Motorista:</b> número, validade e foto da CNH, dados do veículo (placa, modelo, cor, ano), cidade de atuação, necessidades que atende e chave Pix.</li>
<li><b>Localização do passageiro:</b> usada com o aplicativo aberto, para definir o embarque, acompanhar a corrida e, se você acionar o SOS, informar onde você está.</li>
<li><b>Localização do motorista:</b> enquanto ele estiver <b>online</b>, o app coleta a localização <b>mesmo fechado, minimizado ou com a tela bloqueada</b>, para enviar corridas próximas e mostrar ao passageiro onde o motorista está. Ao ficar offline, a coleta para.</li>
<li><b>Corridas e pagamentos:</b> origem, paradas, destino, valores, forma de pagamento, cupons, indicações, taxas, avaliações e lançamentos da carteira. Os dados do cartão são digitados na página do meio de pagamento e não ficam conosco.</li>
<li><b>Opções da corrida:</b> necessidades que você marcar (bagagem, pet, cadeirinha, acessibilidade, ar-condicionado) e, se pedir a corrida para outra pessoa, o nome e o telefone que você informar dela. Informe esses dados somente se a pessoa souber.</li>
<li><b>Conversas e segurança:</b> mensagens do chat da corrida, o nome e o telefone do contato de emergência que você cadastrar e os pedidos de SOS.</li>
<li><b>Suporte:</b> mensagens enviadas nos chamados.</li>
<li><b>Aparelho:</b> identificador usado para enviar notificações.</li>
</ul>
<h2>Para que usamos</h2>
<p>Para criar e proteger a conta, ligar passageiro e motorista, calcular o valor, processar pagamentos, dar recursos de segurança, prestar suporte, prevenir fraudes e cumprir obrigações legais. Não vendemos dados e não usamos publicidade de terceiros nos aplicativos.</p>
<h2>Com quem compartilhamos</h2>
<ul>
<li><b>Entre passageiro e motorista:</b> o necessário para a corrida: nome, nota, veículo, placa, posição, locais de embarque e destino, necessidades marcadas, mensagens do chat e o telefone, usado pelo botão Ligar. No Pix direto ao motorista, o passageiro vê os dados de recebimento do motorista.</li>
<li><b>Com quem você escolher:</b> ao usar "Compartilhar" ou o SOS, é criado um link para acompanhar a viagem. <b>Quem tiver o link consegue ver a viagem</b>, então envie só a pessoas de confiança. Na corrida pedida para outra pessoa, o link pode ser enviado por SMS ao telefone informado.</li>
<li><b>Equipe do aplicativo:</b> atende o suporte e recebe os pedidos de SOS com a localização.</li>
<li><b>Empresa conveniada:</b> se a corrida for paga por uma conta empresa, a empresa vê os dados da corrida necessários para a cobrança.</li>
<li><b>Fornecedores do serviço:</b> Asaas (pagamentos), Google e Apple (mapas e notificações), Mapbox (rotas), Expo (notificações), fornecedor de SMS (códigos e avisos) e a empresa de hospedagem dos servidores.</li>
<li><b>Autoridades:</b> quando a lei ou uma ordem judicial exigir.</li>
</ul>
<h2>Por quanto tempo guardamos</h2>
<p>Enquanto a conta existir. Ao excluir a conta, apagamos os dados de cadastro, o acesso e os documentos do motorista, conforme a <a href="/excluir-conta/">página de exclusão</a>. Registros de corridas e financeiros são mantidos pelo prazo exigido em lei (em regra, até 5 anos). Mensagens do chat e dados informados em uma corrida ficam com o registro dela, para segurança e solução de disputas. Para pedir a eliminação desses dados ou do contato de emergência, fale conosco. Registros de acesso são guardados pelo prazo do Marco Civil da Internet.</p>
<h2>Seus direitos (LGPD)</h2>
<p>Você pode pedir acesso, correção, portabilidade, informação sobre compartilhamento e exclusão dos seus dados pelo e-mail {D['email']}. A conta também pode ser excluída <a href="/excluir-conta/">nesta página</a> ou dentro do aplicativo.</p>
<h2>Segurança e idade</h2>
<p>O tráfego entre o app e o servidor é criptografado. O serviço é destinado a maiores de 18 anos.</p>
<h2>Mudanças</h2>
<p>Alterações são publicadas nesta página com nova data de vigência.</p>
"""

termos = f"""
<p>Vigente desde {D['vigencia']}. Ao usar os aplicativos Vai de 55, você concorda com estes termos e com a <a href="/privacidade/">política de privacidade</a>.</p>
<h2>1. O serviço</h2>
<p>A Vai de 55, operada por {D['razao_social']} ({D['documento']}), é um aplicativo que conecta passageiros a motoristas cadastrados em Encantado e região. A disponibilidade depende de haver motorista online e do local estar na área de atendimento.</p>
<h2>2. Conta</h2>
<p>É preciso ter 18 anos ou mais, informar dados verdadeiros e manter o acesso em segredo. O cadastro de motorista passa por análise e pode ser recusado ou suspenso.</p>
<h2>3. Preço e pagamento</h2>
<p>O valor da corrida é mostrado antes do pedido. O pagamento pode ser por Pix, cartão ou direto ao motorista, conforme as opções disponíveis no aplicativo. Cupons e descontos valem nas condições informadas no app. Adicionais por parada, espera ou distância combinados com o motorista durante a viagem só valem com a concordância do passageiro e são pagos direto ao motorista.</p>
<h2>4. Corrida longa</h2>
<p>Corridas acima da distância indicada no aplicativo são pagas antecipadamente, pelo app. O motorista só sai para o embarque depois da confirmação do pagamento. Se o passageiro cancelar antes de o motorista sair, o valor pago é devolvido integralmente; se cancelar depois, é devolvido com o desconto da taxa de cancelamento informada no app.</p>
<h2>5. Cancelamento e espera</h2>
<p>O passageiro pode cancelar pelo aplicativo antes do início da viagem. Quando houver taxa de cancelamento, ela é informada antes da confirmação e pode ser somada à próxima corrida. Nas cidades em que houver cobrança por tempo de espera no embarque, o tempo tolerado e o valor são os informados no app.</p>
<h2>6. Corrida agendada, para outra pessoa ou por empresa</h2>
<p>O agendamento não garante que haverá motorista disponível no horário. Quem pede uma corrida para outra pessoa responde pelo pedido e pelo pagamento e declara poder informar o nome e o telefone dela. Corridas em conta empresa seguem também o combinado com a empresa conveniada.</p>
<h2>7. Segurança</h2>
<p>O chat, o compartilhamento da viagem e o botão SOS são recursos de apoio e dependem de internet e de GPS. <b>O SOS não substitui os serviços públicos de emergência. Em perigo, ligue 190 (polícia) ou 192 (SAMU).</b></p>
<h2>8. Motoristas</h2>
<p>O motorista é responsável por manter CNH e veículo regulares, cumprir as leis de trânsito e as regras do município. A comissão e as regras de crédito, recarga e saque são as informadas no aplicativo.</p>
<h2>9. Conduta</h2>
<p>Não é permitido agredir, ameaçar, assediar ou discriminar (inclusive no chat), fraudar corridas, cupons, indicações ou pagamentos, usar o telefone ou os dados da outra pessoa para fim alheio à corrida, acionar o SOS de má-fé ou usar o serviço para fim ilícito. O descumprimento pode bloquear a conta.</p>
<h2>10. Responsabilidade</h2>
<p>Falhas de internet, GPS ou de serviços de terceiros podem afetar o funcionamento. Nada nestes termos retira direitos garantidos pelo Código de Defesa do Consumidor.</p>
<h2>11. Mudanças</h2>
<p>Alterações destes termos são publicadas nesta página com nova data de vigência.</p>
<h2>12. Contato e foro</h2>
<p>{D['email']} · WhatsApp {D['whatsapp']}. Fica eleito o foro da comarca do domicílio do consumidor; nos demais casos, o de {D['cidade_uf']}.</p>
"""

exclusao = f"""
<p>Você pode excluir a sua conta dentro do aplicativo (<b>Ajuda e suporte &gt; Excluir minha conta</b>) ou por aqui.</p>
<p><b>O que é apagado na hora:</b> nome, telefone, e-mail, CPF, endereços do cadastro e endereços salvos, documentos do motorista (inclusive a foto da CNH), chave Pix, placa do veículo e o acesso.</p>
<p><b>O que fica:</b> registros de corridas e financeiros, pelo prazo exigido em lei, e o que foi informado dentro de uma corrida (mensagens do chat e, na corrida pedida para outra pessoa, o nome e o telefone dela). Para pedir também a eliminação desses dados ou do contato de emergência cadastrado, escreva para {D['email']}; atendemos em até 15 dias.</p>
<p>Motoristas com saldo na carteira precisam sacar antes, e não é possível excluir com corrida em andamento.</p>
<h2>Excluir pelo site</h2>
<label>Tipo de conta<select id="papel"><option value="passenger">Passageiro</option><option value="driver">Motorista</option></select></label>
<label>Telefone com DDD (só números)<input id="tel" inputmode="numeric" autocomplete="tel" placeholder="51999999999"></label>
<button id="pedir" type="button">Receber código por SMS</button>
<div id="passo2" hidden>
<label>Código recebido<input id="cod" inputmode="numeric" maxlength="6"></label>
<button id="excluir" type="button" class="perigo">Excluir minha conta</button>
</div>
<p id="msg" role="status"></p>
<p>Não recebeu o código? Peça a exclusão por {D['email']} ou WhatsApp {D['whatsapp']}; atendemos em até 15 dias.</p>
<script>
(function () {{
  var API = 'https://api.vaide55.com.br/api/v1', $ = function (i) {{ return document.getElementById(i); }};
  function fala(t) {{ $('msg').textContent = t; }}
  function chama(caminho, metodo, corpo, token) {{
    var h = {{ 'Accept': 'application/json', 'Content-Type': 'application/json' }};
    if (token) h.Authorization = 'Bearer ' + token;
    return fetch(API + caminho, {{ method: metodo, headers: h, body: JSON.stringify(corpo) }}).then(function (r) {{
      return r.json().catch(function () {{ return {{}}; }}).then(function (j) {{ if (!r.ok) throw new Error(j.message || 'Não foi possível concluir agora.'); return j; }});
    }});
  }}
  function tel() {{ return $('tel').value.replace(/\\D/g, ''); }}
  $('pedir').onclick = function () {{
    if (tel().length < 10) return fala('Informe o telefone com DDD.');
    fala('Enviando…');
    chama('/auth/otp/send', 'POST', {{ phone: tel(), tenant_slug: 'vaide55', intent: 'login' }}).then(function (j) {{
      if (j.user_exists === false) return fala('Não encontramos conta com este telefone.');
      $('passo2').hidden = false; fala('Código enviado por SMS.');
    }}).catch(function (e) {{ fala(e.message); }});
  }};
  $('excluir').onclick = function () {{
    if (!confirm('Excluir a conta em definitivo? Não dá para desfazer.')) return;
    fala('Excluindo…');
    chama('/auth/otp/verify', 'POST', {{ phone: tel(), code: $('cod').value.trim(), tenant_slug: 'vaide55', role: $('papel').value }})
      .then(function (j) {{ return chama('/account', 'DELETE', {{ confirm: 'EXCLUIR' }}, j.token); }})
      .then(function () {{ $('passo2').hidden = true; fala('Conta excluída. Seus dados pessoais foram apagados.'); }})
      .catch(function (e) {{ fala(e.message); }});
  }};
}})();
</script>
"""

inicio = f"""
<p><b>Viu passar? Só chamar!</b> O Vai de 55 é o app de corridas de Encantado e região: você vê o valor antes de pedir, acompanha o motorista no mapa e paga por Pix, cartão ou direto ao motorista.</p>
<h2>Para passageiros</h2>
<p>Corrida na hora ou agendada, para você ou para outra pessoa, com chat, compartilhamento da viagem e botão SOS.</p>
<h2>Para motoristas</h2>
<p>Cadastre-se pelo app <b>Vai de 55 Motorista</b> com seus dados, CNH e veículo. Depois da aprovação, é só ficar online e receber as corridas.</p>
<h2>Ajuda e suporte</h2>
<p>WhatsApp: <a href="https://wa.me/55{''.join(c for c in dados.get('whatsapp', '') if c.isdigit())}">{D['whatsapp']}</a><br>E-mail: <a href="mailto:{D['email']}">{D['email']}</a><br>Dentro dos aplicativos, use a opção Ajuda e suporte.</p>
<h2>Perguntas frequentes</h2>
<p><b>Como peço uma corrida?</b> Entre com o seu celular, informe o destino, confira o valor e toque para pedir.</p>
<p><b>Como cancelo uma corrida?</b> Pelo app, antes de a viagem começar. Veja as condições nos <a href="/termos/">termos de uso</a>.</p>
<p><b>Como excluo a minha conta?</b> Dentro do app ou na <a href="/excluir-conta/">página de exclusão de conta</a>.</p>
<p>{D['razao_social']} · {D['documento']} · {D['cidade_uf']}</p>
"""

saida = os.path.join(AQUI, 'rascunho' if rascunho else 'publicar')
for pasta, titulo, corpo in [('', 'Corridas em Encantado e região', inicio), ('privacidade', 'Política de privacidade', privacidade), ('termos', 'Termos de uso', termos), ('excluir-conta', 'Excluir conta', exclusao)]:
    os.makedirs(os.path.join(saida, pasta), exist_ok=True)
    open(os.path.join(saida, pasta, 'index.html'), 'w', encoding='utf-8', newline='\n').write(MOLDE.format(titulo=titulo, corpo=corpo))
print('geradas em', saida, '| faltando:', ', '.join(falta) or 'nada')
