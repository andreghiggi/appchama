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
<li><b>Cadastro:</b> nome, telefone, e-mail, CPF e endereço.</li>
<li><b>Motorista:</b> número, validade e foto da CNH, dados do veículo (placa, modelo, cor, ano), cidade de atuação e chave Pix para saque.</li>
<li><b>Localização do passageiro:</b> usada com o aplicativo aberto, para definir o embarque e acompanhar a corrida.</li>
<li><b>Localização do motorista:</b> enquanto ele estiver <b>online</b>, o app coleta a localização <b>mesmo fechado, minimizado ou com a tela bloqueada</b>, para enviar corridas próximas e mostrar ao passageiro onde o motorista está. Ao ficar offline, a coleta para.</li>
<li><b>Corridas e pagamentos:</b> origem, destino, valores, forma de pagamento, avaliações e lançamentos da carteira. Os dados do cartão são digitados na página do meio de pagamento e não ficam conosco.</li>
<li><b>Suporte:</b> mensagens enviadas nos chamados.</li>
<li><b>Aparelho:</b> identificador usado para enviar notificações.</li>
</ul>
<h2>Para que usamos</h2>
<p>Para criar e proteger a conta, ligar passageiro e motorista, calcular o valor, processar pagamentos, prestar suporte, prevenir fraudes e cumprir obrigações legais. Não vendemos dados e não usamos publicidade de terceiros nos aplicativos.</p>
<h2>Com quem compartilhamos</h2>
<ul>
<li><b>Entre passageiro e motorista:</b> o necessário para a corrida (nome, nota, veículo, placa, posição e locais de embarque e destino).</li>
<li><b>Fornecedores do serviço:</b> Asaas (pagamentos), Google (mapas, busca de endereços e notificações), Mapbox (rotas), Expo (notificações), fornecedor de SMS (código de acesso) e a empresa de hospedagem dos servidores.</li>
<li><b>Autoridades:</b> quando a lei ou uma ordem judicial exigir.</li>
</ul>
<h2>Por quanto tempo guardamos</h2>
<p>Enquanto a conta existir. Depois da exclusão, os dados pessoais são apagados. Registros de corridas e financeiros são mantidos sem identificação direta pelo prazo exigido em lei (em regra, até 5 anos). Registros de acesso são guardados pelo prazo do Marco Civil da Internet.</p>
<h2>Seus direitos (LGPD)</h2>
<p>Você pode pedir acesso, correção, portabilidade, informação sobre compartilhamento e exclusão dos seus dados pelo e-mail {D['email']}. A conta também pode ser excluída <a href="/excluir-conta/">nesta página</a> ou dentro do aplicativo.</p>
<h2>Segurança e idade</h2>
<p>O tráfego entre o app e o servidor é criptografado. O serviço é destinado a maiores de 18 anos.</p>
<h2>Mudanças</h2>
<p>Alterações são publicadas nesta página com nova data de vigência.</p>
"""

termos = f"""
<p>Vigente desde {D['vigencia']}. Ao usar os aplicativos Vai de 55, você concorda com estes termos.</p>
<h2>O serviço</h2>
<p>A Vai de 55, operada por {D['razao_social']} ({D['documento']}), conecta passageiros a motoristas cadastrados em Encantado e região. A disponibilidade depende de haver motorista online e do local estar na área de atendimento.</p>
<h2>Conta</h2>
<p>É preciso ter 18 anos ou mais, informar dados verdadeiros e manter o acesso em segredo. O cadastro de motorista passa por análise e pode ser recusado ou suspenso.</p>
<h2>Preço e pagamento</h2>
<p>O valor da corrida é mostrado antes do pedido. O pagamento pode ser por Pix, cartão ou direto ao motorista, conforme as opções do aplicativo. Adicionais por parada ou espera só valem com a concordância do passageiro e são pagos direto ao motorista.</p>
<h2>Motoristas</h2>
<p>O motorista é responsável por manter CNH e veículo regulares, cumprir as leis de trânsito e as regras do município. A comissão e as regras de crédito, recarga e saque são as informadas no aplicativo.</p>
<h2>Conduta</h2>
<p>Não é permitido agredir, discriminar, fraudar corridas ou pagamentos, ou usar o serviço para fim ilícito. O descumprimento pode bloquear a conta.</p>
<h2>Cancelamento</h2>
<p>A corrida pode ser cancelada pelo aplicativo enquanto não terminar. Mudanças nessa regra serão informadas antes de valer.</p>
<h2>Responsabilidade</h2>
<p>Falhas de internet, GPS ou de serviços de terceiros podem afetar o funcionamento. Nada nestes termos retira direitos garantidos pelo Código de Defesa do Consumidor.</p>
<h2>Contato e foro</h2>
<p>{D['email']} · WhatsApp {D['whatsapp']}. Fica eleito o foro da comarca do domicílio do consumidor; nos demais casos, o de {D['cidade_uf']}.</p>
"""

exclusao = f"""
<p>Você pode excluir a sua conta dentro do aplicativo (<b>Ajuda e suporte &gt; Excluir minha conta</b>) ou por aqui.</p>
<p><b>O que é apagado:</b> nome, telefone, e-mail, CPF, endereços, documentos do motorista (inclusive a foto da CNH), chave Pix e o acesso. <b>O que fica:</b> registros de corridas e financeiros, sem identificação direta, pelo prazo exigido em lei. Motoristas com saldo na carteira precisam sacar antes, e não é possível excluir com corrida em andamento.</p>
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

saida = os.path.join(AQUI, 'rascunho' if rascunho else 'publicar')
for pasta, titulo, corpo in [('privacidade', 'Política de privacidade', privacidade), ('termos', 'Termos de uso', termos), ('excluir-conta', 'Excluir conta', exclusao)]:
    os.makedirs(os.path.join(saida, pasta), exist_ok=True)
    open(os.path.join(saida, pasta, 'index.html'), 'w', encoding='utf-8', newline='\n').write(MOLDE.format(titulo=titulo, corpo=corpo))
print('geradas em', saida, '| faltando:', ', '.join(falta) or 'nada')
