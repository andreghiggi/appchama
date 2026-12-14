<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Recibo da corrida</title>
<style>body{font-family:system-ui,sans-serif;margin:0;background:#f3f3f3;color:#111}.c{max-width:560px;margin:20px auto;background:#fff;padding:24px;border-radius:12px}h1{margin:0 0 4px;font-size:22px}.l{display:flex;justify-content:space-between;border-bottom:1px solid #eee;padding:8px 0}.t{font-size:20px;font-weight:700}.b{margin-top:16px;padding:12px 18px;background:#FCD200;border:0;border-radius:10px;font-weight:700;cursor:pointer}@media print{body{background:#fff}.c{margin:0}.b{display:none}}</style>
</head>
<body><div class="c">
<h1>{{ $tenant->name ?? 'Recibo' }} — Recibo da corrida</h1>
<small>Código {{ strtoupper(substr($ride->id, 0, 8)) }} · {{ optional($ride->completed_at)->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</small>
@php($valor = (float) ($ride->final_fare ?? $ride->estimated_fare))
@php($forma = match($ride->payment_method){ 'pix'=>'Pix pelo app','credit_card'=>'Cartão pelo app','direct_driver'=>match($ride->direct_method){ 'pix'=>'Pix direto ao motorista','cash'=>'Dinheiro','card_machine'=>'Maquininha',default=>'Direto ao motorista'}, default=>'—'})
<div style="margin-top:14px">
<div class="l"><span>Passageiro</span><span>{{ $ride->passenger?->name }}</span></div>
<div class="l"><span>Motorista</span><span>{{ $ride->driver?->user?->name ?? '—' }}</span></div>
<div class="l"><span>Veículo</span><span>{{ $ride->driver?->vehicles?->first() ? trim($ride->driver->vehicles->first()->model.' '.$ride->driver->vehicles->first()->plate) : '—' }}</span></div>
<div class="l"><span>Embarque</span><span style="text-align:right;max-width:60%">{{ $ride->origin_address }}</span></div>
<div class="l"><span>Destino</span><span style="text-align:right;max-width:60%">{{ $ride->destination_address }}</span></div>
@if($ride->distance_km)<div class="l"><span>Distância</span><span>{{ number_format((float)$ride->distance_km,1,',','.') }} km</span></div>@endif
@if((float)$ride->stops_fee > 0)<div class="l"><span>Paradas</span><span>R$ {{ number_format((float)$ride->stops_fee,2,',','.') }}</span></div>@endif
<div class="l"><span>Forma de pagamento</span><span>{{ $forma }}</span></div>
<div class="l t"><span>Total</span><span>R$ {{ number_format($valor,2,',','.') }}</span></div>
</div>
<button class="b" onclick="window.print()">Imprimir / salvar em PDF</button>
</div></body></html>
