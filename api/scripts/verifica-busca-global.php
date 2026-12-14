<?php
// Verifica a busca de motorista pela POSICAO real: corrida em Mucum chama quem esta em Mucum mesmo cadastrado em Encantado,
// sem misturar marcas e sem chamar quem esta longe. Tambem confere o toque alto novo (so para app que avisou canais >= 2).
// Rodar: php artisan tinker scripts/verifica-busca-global.php   (banco em transacao; o Redis de teste e limpo no fim)
use App\Domains\Drivers\Services\DriverLocationService;
use App\Domains\Notifications\Services\PushService;
use App\Models\Driver;
use App\Models\DeviceToken;
use Illuminate\Support\Facades\{DB, Http, Redis};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$driver = null;
try {
    $driver = Driver::withoutGlobalScopes()->where('background_check_status', 'approved')
        ->whereHas('user', fn ($q) => $q->withoutGlobalScopes()->where('status', 'active'))->firstOrFail();
    $svc = app(DriverLocationService::class);
    $outraCidade = (string) \Illuminate\Support\Str::uuid(); // cidade do pedido diferente da cadastrada no motorista
    $meuTenant = (string) $driver->tenant_id;
    DB::table('drivers')->where('user_id', $driver->user_id)->update([
        'online' => true, 'subscription_status' => 'active', 'last_location_at' => now(),
        'current_lat' => -29.1667, 'current_lng' => -51.8700,
    ]);
    $driver = Driver::withoutGlobalScopes()->with('user')->find($driver->user_id);
    $svc->setStatus($driver->user_id, 'available');
    $svc->update($driver, -29.1667, -51.8700); // ponto em Mucum

    echo "== Busca pela posicao (qualquer cidade de cadastro)\n";
    $ids = fn (array $r) => array_map(fn ($c) => $c['driver']->user_id, $r);
    $perto = $svc->findNearby($outraCidade, -29.1670, -51.8705, 5, 20, $meuTenant);
    $check('pedido em Mucum acha o motorista cadastrado em outra cidade', in_array($driver->user_id, $ids($perto), true), $ids($perto));
    $check('distancia calculada pela posicao (menos de 1 km)', ($perto[0]['distance_km'] ?? 9) < 1);
    $longe = $svc->findNearby($outraCidade, -29.3500, -51.8700, 5, 20, $meuTenant);
    $check('pedido a mais de 5 km nao chama', ! in_array($driver->user_id, $ids($longe), true), $ids($longe));
    $outraMarca = $svc->findNearby($outraCidade, -29.1670, -51.8705, 5, 20, (string) \Illuminate\Support\Str::uuid());
    $check('motorista de outra marca nao e chamado', ! in_array($driver->user_id, $ids($outraMarca), true));

    echo "== Sem o indice do Redis (reinicio) ainda acha pelo banco\n";
    Redis::zrem(DriverLocationService::GEO_ALL, $driver->user_id);
    Redis::zrem("geo:city:{$driver->city_id}", $driver->user_id);
    $semRedis = $svc->findNearby($outraCidade, -29.1670, -51.8705, 5, 20, $meuTenant);
    $check('acha pelo banco quando o Redis esta vazio', in_array($driver->user_id, $ids($semRedis), true), $ids($semRedis));
    $semRedisLonge = $svc->findNearby($outraCidade, -29.3500, -51.8700, 5, 20, $meuTenant);
    $check('pelo banco tambem respeita a distancia', ! in_array($driver->user_id, $ids($semRedisLonge), true));

    echo "== Ficar offline tira da busca\n";
    $svc->update($driver, -29.1667, -51.8700);
    $svc->goOffline($driver);
    $off = $svc->findNearby($outraCidade, -29.1670, -51.8705, 5, 20, $meuTenant);
    $check('offline nao e chamado', ! in_array($driver->user_id, $ids($off), true));

    echo "== Toque alto: so para app novo\n";
    Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok'], ['status' => 'ok']]])]);
    DeviceToken::withoutGlobalScopes()->where('user_id', $driver->user_id)->delete();
    foreach ([['ExponentPushToken[velho-teste]', 1], ['ExponentPushToken[novo-teste]', 2]] as [$tk, $v]) {
        DeviceToken::withoutGlobalScopes()->create(['tenant_id' => $driver->tenant_id, 'user_id' => $driver->user_id, 'token' => $tk, 'platform' => 'android', 'canais' => $v]);
    }
    app(PushService::class)->toUser($driver->user_id, 'Nova corrida', 'teste', [], 'ofertas', 45);
    $enviado = [];
    Http::assertSent(function ($req) use (&$enviado) { foreach ($req->data() as $m) { $enviado[$m['to']] = $m; } return true; });
    $velho = $enviado['ExponentPushToken[velho-teste]'] ?? [];
    $novo = $enviado['ExponentPushToken[novo-teste]'] ?? [];
    $check('app antigo continua no canal e som de antes', ($velho['channelId'] ?? '') === 'ofertas' && ($velho['sound'] ?? '') === 'default', $velho);
    $check('app novo vai no canal novo com o toque proprio', ($novo['channelId'] ?? '') === 'ofertas_v2' && ($novo['sound'] ?? '') === 'vaide_corrida.wav', $novo);
    $check('prioridade alta nos dois', ($velho['priority'] ?? '') === 'high' && ($novo['priority'] ?? '') === 'high');
    app(PushService::class)->toUser($driver->user_id, 'Aviso', 'teste', [], 'default');
    Http::assertSent(fn ($req) => collect($req->data())->contains(fn ($m) => $m['to'] === 'ExponentPushToken[novo-teste]' && $m['channelId'] === 'default_v2'));
    $ok++; echo "  ok  avisos comuns usam o canal default_v2 no app novo\n";
} catch (Throwable $e) {
    $falhas++;
    echo "  EXCECAO ".$e->getMessage()." @".$e->getFile().':'.$e->getLine()."\n";
}
if ($driver) { // o Redis nao volta com o rollback do banco
    Redis::zrem(DriverLocationService::GEO_ALL, $driver->user_id);
    Redis::zrem("geo:city:{$driver->city_id}", $driver->user_id);
    Redis::del("driver:{$driver->user_id}:status", "driver:{$driver->user_id}:last_seen");
}
DB::rollBack();
echo "\nBUSCA GLOBAL: $ok ok, $falhas falhas\n";
