<?php
// Verifica: tabela de preco do Vai de 55 (modo degrau e modo parelho), adicional por parada, rota com paradas,
// marcacao das paradas pelo motorista e aceite dos termos em duas etapas.
// Rodar: php artisan tinker scripts/verifica-preco-paradas.php   (dentro de transacao, desfeito no fim)
use App\Domains\Auth\Services\TermsService;
use App\Domains\Maps\Services\MapboxService;
use App\Domains\Rides\Services\{FareCalculatorService, RideService};
use App\Models\{City, Ride, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Event};

DB::beginTransaction();
$ok = 0; $falhas = [];
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas[] = $nome; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$perto = fn (float $a, float $b) => abs($a - $b) < 0.005;
try {
    Event::fake();
    $tiers = [['from_km' => 3, 'price' => 1.20], ['from_km' => 6, 'price' => 2.20], ['from_km' => 10, 'price' => 3.00]];
    $cidade = fn (string $modo) => new City(['base_fare' => 15, 'price_per_km' => 0, 'price_per_min' => 0, 'min_fare' => 15, 'fare_mode' => $modo, 'stop_fee' => 3, 'km_tiers' => $tiers]);
    $f = app(FareCalculatorService::class);

    // --- modo degrau (taximetro)
    $c = $cidade('progressive');
    foreach ([2 => 15.00, 3 => 15.00, 5 => 17.40, 6 => 18.60, 8 => 23.00, 10 => 27.40, 15 => 42.40, 140 => 417.40] as $km => $esp) {
        $check("degrau: $km km = R$ ".number_format($esp, 2, ',', '.'), $perto($f->calculateFinal($c, (float) $km, 0), $esp), $f->calculateFinal($c, (float) $km, 0));
    }
    // --- modo parelho
    $c = $cidade('flat');
    foreach ([2 => 15.00, 3 => 15.00, 5 => 21.00, 6 => 22.20, 8 => 32.60, 10 => 37.00, 15 => 60.00, 140 => 435.00] as $km => $esp) {
        $check("parelho: $km km = R$ ".number_format($esp, 2, ',', '.'), $perto($f->calculateFinal($c, (float) $km, 0), $esp), $f->calculateFinal($c, (float) $km, 0));
    }
    $check('parelho: 6 km ainda paga a faixa de baixo e 6,1 km ja paga a seguinte', $perto($f->calculateFinal($c, 6.0, 0), 22.20) && $perto($f->calculateFinal($c, 6.1, 0), round(6.1 * 2.2 + 15, 2)));
    $check('modo padrao (sem fare_mode) e o degrau', $perto($f->calculateFinal(new City(['base_fare' => 15, 'price_per_km' => 0, 'price_per_min' => 0, 'min_fare' => 15, 'km_tiers' => $tiers]), 8.0, 0), 23.00));

    // --- paradas: adicional por parada + rota completa
    $mapa = new class extends MapboxService {
        public array $ultimo = [];
        public function directions(float $a, float $b, float $c, float $d): array { return $this->directionsVia([[$a, $b], [$c, $d]]); }
        public function directionsVia(array $pontos): array { $this->ultimo = $pontos; $km = 8.0; return ['distance_km' => $km, 'duration_min' => 20, 'polyline' => null, 'coordinates' => array_map(fn ($p) => ['latitude' => $p[0], 'longitude' => $p[1]], $pontos)]; }
    };
    $fp = new FareCalculatorService($mapa);
    $cp = $cidade('progressive');
    $sem = $fp->estimate(-29.2, -51.8, -29.3, -51.9, $cp, []);
    $com = $fp->estimate(-29.2, -51.8, -29.3, -51.9, $cp, [['lat' => -29.22, 'lng' => -51.82, 'address' => 'Sicredi'], ['lat' => -29.25, 'lng' => -51.85, 'address' => 'Mercado']]);
    $check('sem parada: sem adicional (8 km = R$ 23,00)', $perto($sem['estimated_fare'], 23.00) && $sem['stops_count'] === 0 && $perto($sem['stops_fee'], 0));
    $check('2 paradas: valor da rota + 2 x R$ 3,00 = R$ 29,00', $perto($com['estimated_fare'], 29.00) && $com['stops_count'] === 2 && $perto($com['stops_fee'], 6.00) && $perto($com['route_fare'], 23.00), $com);
    $check('o adicional vem separado (valor de cada parada = R$ 3,00)', $perto($com['stop_fee'], 3.00));
    $check('a rota passa pelas paradas na ordem (origem, parada 1, parada 2, destino)', count($mapa->ultimo) === 4 && $mapa->ultimo[1][0] === -29.22 && $mapa->ultimo[2][0] === -29.25 && $mapa->ultimo[3][0] === -29.3, $mapa->ultimo);
    $cp2 = $cidade('progressive'); $cp2->stop_fee = 5.5;
    $check('valor da parada e configuravel por cidade (R$ 5,50 x 2 = R$ 11,00)', $perto($fp->estimate(-29.2, -51.8, -29.3, -51.9, $cp2, [['lat' => 1, 'lng' => 1], ['lat' => 2, 'lng' => 2]])['stops_fee'], 11.00));

    // --- marcacao das paradas pelo motorista
    $base = Ride::withoutGlobalScopes()->whereNotNull('driver_id')->firstOrFail();
    $motorista = User::withoutGlobalScopes()->findOrFail($base->driver_id);
    $r = $base->replicate();
    $r->forceFill(['status' => 'in_progress', 'stops_count' => 2, 'stops_fee' => 6, 'stops' => [
        ['order' => 1, 'lat' => -29.22, 'lng' => -51.82, 'address' => 'Sicredi', 'arrived_at' => null, 'left_at' => null],
        ['order' => 2, 'lat' => -29.25, 'lng' => -51.85, 'address' => 'Mercado', 'arrived_at' => null, 'left_at' => null],
    ]]);
    $r->save();
    $svc = app(RideService::class);
    $erro = function (callable $fn): ?int { try { $fn(); return null; } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); } };
    $check('nao da para sair da parada sem ter chegado', $erro(fn () => $svc->progressStop($r, $motorista, 0, 'depart')) === 422);
    $check('nao da para chegar na parada 2 antes de concluir a 1', $erro(fn () => $svc->progressStop($r, $motorista, 1, 'arrive')) === 422);
    $r2 = $svc->progressStop($r, $motorista, 0, 'arrive');
    $check('"cheguei na parada 1" grava o horario', ! empty($r2->stops[0]['arrived_at']) && empty($r2->stops[0]['left_at']));
    $check('nao marca chegada duas vezes', $erro(fn () => $svc->progressStop($r2, $motorista, 0, 'arrive')) === 422);
    $r3 = $svc->progressStop($r2, $motorista, 0, 'depart');
    $check('"seguir para a proxima" grava a saida da parada 1', ! empty($r3->stops[0]['left_at']));
    $r4 = $svc->progressStop($r3, $motorista, 1, 'arrive');
    $r5 = $svc->progressStop($r4, $motorista, 1, 'depart');
    $check('parada 2 depois da 1: chegou e seguiu', ! empty($r5->stops[1]['arrived_at']) && ! empty($r5->stops[1]['left_at']));
    $check('parada inexistente da erro', $erro(fn () => $svc->progressStop($r5, $motorista, 7, 'arrive')) === 422);
    $outro = User::withoutGlobalScopes()->where('id', '!=', $motorista->id)->firstOrFail();
    $check('outro motorista nao mexe nas paradas', $erro(fn () => $svc->progressStop($r5, $outro, 0, 'arrive')) === 403);
    $r->forceFill(['status' => 'accepted'])->save();
    $check('so durante a viagem em andamento', $erro(fn () => $svc->progressStop($r->fresh(), $motorista, 0, 'arrive')) === 422);

    // --- termos: aceite em duas etapas
    $t = app(TermsService::class);
    $pass = User::withoutGlobalScopes()->where('role', 'passenger')->firstOrFail();
    $check('texto dos termos existe para motorista e passageiro', strlen($t->current('driver')['text']) > 500 && strlen($t->current('passenger')['text']) > 500);
    $check('termos do motorista falam de danos, acidentes e desvio de rota', str_contains($t->current('driver')['text'], 'acidentes') && str_contains($t->current('driver')['text'], 'DESVIO DE ROTA'));
    $check('termos do passageiro falam de danos, acidentes e desvio de rota', str_contains($t->current('passenger')['text'], 'acidentes') && str_contains($t->current('passenger')['text'], 'DESVIO DE ROTA'));
    config(['app.terms_enforce' => true]);
    $check('sem aceite: acao e barrada', ! $t->hasAccepted($pass));
    $barrou = false; try { $t->assertAccepted($pass); } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) { $barrou = $e->getResponse()->getStatusCode() === 403; }
    $check('sem aceite: devolve 403 com terms_required', $barrou);
    $req = Request::create('/x', 'POST', [], [], [], ['REMOTE_ADDR' => '10.1.2.3', 'HTTP_USER_AGENT' => 'teste']);
    $nomeErrado = false; try { $t->accept($pass, $req, 'Fulano de Tal Qualquer', now()->subMinute()->toIso8601String()); } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) { $nomeErrado = $e->getResponse()->getStatusCode() === 422; }
    $check('nome digitado diferente do cadastro: recusa (etapa 2 nao confere)', $nomeErrado);
    $acc = $t->accept($pass, $req, '  '.mb_strtoupper($pass->name).' ', now()->subMinute()->toIso8601String());
    $check('nome certo (sem diferenciar maiusculas/espacos): registra o aceite', $t->hasAccepted($pass) && $acc->step2_at >= $acc->step1_at && $acc->ip === '10.1.2.3' && $acc->terms_version === TermsService::VERSION);
    $check('aceite guarda a versao e o hash do texto', strlen($acc->terms_hash) === 64);
} catch (\Throwable $e) {
    $falhas[] = 'excecao: '.$e->getMessage(); echo '  EXCECAO '.$e->getMessage()."\n".$e->getTraceAsString()."\n";
} finally {
    DB::rollBack();
}
echo "\nPRECO E PARADAS: $ok ok, ".count($falhas)." falhas\n";
