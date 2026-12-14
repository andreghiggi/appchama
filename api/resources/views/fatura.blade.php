<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Fatura {{ $company->name }} {{ $mes }}</title>
<style>body{font-family:system-ui,sans-serif;margin:0;background:#f3f3f3;color:#111}.c{max-width:900px;margin:20px auto;background:#fff;padding:24px;border-radius:12px}table{width:100%;border-collapse:collapse;font-size:13px}th,td{text-align:left;border-bottom:1px solid #eee;padding:7px 4px}td.v,th.v{text-align:right}.t{font-size:20px;font-weight:700;margin-top:14px;text-align:right}.b{margin-top:16px;padding:10px 16px;background:#FCD200;border:0;border-radius:10px;font-weight:700;cursor:pointer}@media print{body{background:#fff}.c{margin:0}.b{display:none}}</style>
</head>
<body><div class="c">
<h1 style="margin:0">Fatura — {{ $company->name }}</h1>
<div>{{ $company->document ? 'CNPJ '.$company->document.' · ' : '' }}Mês {{ $mes }} · {{ $tenant->name ?? '' }}</div>
<table style="margin-top:14px"><thead><tr><th>Data</th><th>Passageiro</th><th>Trajeto</th><th class="v">Valor</th></tr></thead><tbody>
@forelse($rides as $r)
<tr><td>{{ optional($r->completed_at ?? $r->requested_at)->timezone('America/Sao_Paulo')->format('d/m H:i') }}</td><td>{{ $r->passenger?->name }}</td><td>{{ \Illuminate\Support\Str::limit((string) $r->origin_address, 40) }} → {{ \Illuminate\Support\Str::limit((string) $r->destination_address, 40) }}</td><td class="v">R$ {{ number_format((float) ($r->final_fare ?? $r->estimated_fare), 2, ',', '.') }}</td></tr>
@empty
<tr><td colspan="4">Nenhuma corrida concluída neste mês.</td></tr>
@endforelse
</tbody></table>
<div class="t">Total: R$ {{ number_format($total, 2, ',', '.') }} ({{ $rides->count() }} corridas)</div>
<button class="b" onclick="window.print()">Imprimir / salvar em PDF</button>
</div></body></html>
