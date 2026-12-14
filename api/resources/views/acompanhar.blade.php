<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Acompanhar viagem</title>
<style>body{font-family:system-ui,sans-serif;margin:0;background:#111;color:#fff}.c{max-width:520px;margin:0 auto;padding:18px}h1{color:#FCD200;font-size:22px;margin:6px 0}.card{background:#1e1e1e;border-radius:14px;padding:14px;margin-top:12px}small{color:#9aa}iframe{width:100%;height:320px;border:0;border-radius:14px;margin-top:12px}a{color:#FCD200}</style>
</head>
<body><div class="c">
<h1 id="st">{{ $dados['status_label'] }}</h1>
<small><span id="pax">{{ $dados['passageiro'] }}</span> está em viagem · atualizado às <span id="at">{{ $dados['atualizado'] }}</span></small>
<div class="card"><div><b>Motorista:</b> <span id="mot">{{ $dados['motorista'] ?? '—' }}</span></div>
<div><b>Veículo:</b> <span id="vei">{{ $dados['veiculo'] ?? '—' }}</span> · <b>Placa:</b> <span id="pla">{{ $dados['placa'] ?? '—' }}</span></div>
<div style="margin-top:8px"><b>De:</b> {{ $dados['origem'] }}<br><b>Para:</b> {{ $dados['destino'] }}</div></div>
<iframe id="mapa" title="Mapa" @if($dados['lat']) src="https://www.openstreetmap.org/export/embed.html?bbox={{ $dados['lng']-0.01 }},{{ $dados['lat']-0.006 }},{{ $dados['lng']+0.01 }},{{ $dados['lat']+0.006 }}&marker={{ $dados['lat'] }},{{ $dados['lng'] }}&layer=mapnik" @endif></iframe>
<p><a id="gm" target="_blank" rel="noopener" @if($dados['lat']) href="https://www.google.com/maps?q={{ $dados['lat'] }},{{ $dados['lng'] }}" @endif>Abrir no Google Maps</a></p>
</div>
<script>
var fim={{ $dados['terminou'] ? 'true' : 'false' }};
function atualizar(){ if(fim) return; fetch('/t/{{ $token }}/dados').then(r=>r.json()).then(function(d){
 document.getElementById('st').textContent=d.status_label; document.getElementById('at').textContent=d.atualizado;
 document.getElementById('mot').textContent=d.motorista||'—'; document.getElementById('vei').textContent=d.veiculo||'—'; document.getElementById('pla').textContent=d.placa||'—';
 if(d.lat){document.getElementById('mapa').src='https://www.openstreetmap.org/export/embed.html?bbox='+(d.lng-0.01)+','+(d.lat-0.006)+','+(d.lng+0.01)+','+(d.lat+0.006)+'&marker='+d.lat+','+d.lng+'&layer=mapnik';document.getElementById('gm').href='https://www.google.com/maps?q='+d.lat+','+d.lng;}
 fim=d.terminou; }).catch(function(){}); }
setInterval(atualizar,12000);
</script>
</body></html>
