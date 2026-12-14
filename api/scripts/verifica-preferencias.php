<?php
// Verifica necessidades da viagem, corrida para outra pessoa, motorista favorito/bloqueado e grafico de ganhos.
// Rodar: php artisan tinker scripts/verifica-preferencias.php   (banco em transacao, desfeito no fim)
use App\Domains\Rides\Services\RideService;
use App\Http\Controllers\Api\{DriverWalletController, RideSocialController};
use App\Jobs\MatchDriverJob;
use App\Models\{City, Driver, PassengerDriverPref, Ride, User};
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Bus, DB, Event, Http};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$http = function (callable $c) { try { return [200, $c()]; } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { return [$e->getStatusCode(), $e->getMessage()]; } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) { return [404, '']; } catch (\Illuminate\Validation\ValidationException $e) { return [422, $e->errors()]; } };
try {
    Http::swap(new Factory()); Http::fake(['*' => Http::response([], 200)]);
    Event::fake(); Bus::fake();
    $city = City::withoutGlobalScopes()->where('active', true)->where('rides_enabled', true)->firstOrFail();
    $pass = User::withoutGlobalScopes()->where('role', 'passenger')->where('tenant_id', $city->tenant_id)->firstOrFail();
    $drivers = Driver::withoutGlobalScopes()->where('tenant_id', $city->tenant_id)->limit(3)->get();
    app()->instance('currentTenantId', $city->tenant_id);
    $svc = app(RideService::class);
    $req = fn (User $u, array $d = [], string $m = 'POST') => tap(Request::create('/x', $m, $d), fn ($r) => $r->setUserResolver(fn () => $u));

    echo "== Necessidades e outra pessoa\n";
    $r = $svc->request($pass, ['city_id' => $city->id, 'origin_lat' => -29.2356, 'origin_lng' => -51.8711, 'destination_lat' => -29.2456, 'destination_lng' => -51.8611,
        'needs' => ['pet', 'bagagem', 'pet'], 'rider_name' => ' Maria ', 'rider_phone' => '(51) 99999-0000']);
    $check('necessidades guardadas sem repetir', $r->needs === ['pet', 'bagagem'], $r->needs);
    $check('nome e telefone de quem vai viajar', $r->rider_name === 'Maria' && $r->rider_phone === '51999990000', [$r->rider_name, $r->rider_phone]);
    $r0 = $svc->request($pass, ['city_id' => $city->id, 'origin_lat' => -29.2356, 'origin_lng' => -51.8711, 'destination_lat' => -29.2456, 'destination_lng' => -51.8611]);
    $check('sem nada marcado fica vazio', $r0->needs === null && $r0->rider_name === null);

    echo "== Favorito e bloqueado\n";
    if ($drivers->count() >= 2) {
        [$d1, $d2] = [$drivers[0], $drivers[1]];
        $ctl = app(RideSocialController::class);
        $rd = $r->replicate(); $rd->forceFill(['driver_id' => $d1->user_id, 'status' => 'completed', 'completed_at' => now()])->save();
        $ctl->setPref($req($pass, ['kind' => 'blocked']), $rd);
        $check('bloqueio gravado', PassengerDriverPref::withoutGlobalScopes()->where('passenger_id', $pass->id)->where('driver_id', $d1->user_id)->value('kind') === 'blocked');
        $ride = $r0;
        $m = new ReflectionMethod(MatchDriverJob::class, 'quemPodeReceber'); $m->setAccessible(true);
        $job = (new ReflectionClass(MatchDriverJob::class))->newInstanceWithoutConstructor();
        $cands = [['driver' => $d1, 'distance_km' => 1.0], ['driver' => $d2, 'distance_km' => 2.0]];
        $livres = array_map(fn ($c) => $c['driver']->user_id, $m->invoke($job, $ride, $cands));
        $check('motorista bloqueado nao recebe a corrida desse passageiro', ! in_array($d1->user_id, $livres, true), $livres);
        $ctl->setPref($req($pass, ['kind' => 'favorite']), $rd);
        $m2 = $m->invoke($job, $ride, [['driver' => $d2, 'distance_km' => 1.0], ['driver' => $d1, 'distance_km' => 5.0]]);
        $primeiro = $m2[0]['driver']->user_id ?? null;
        $check('favorito passa na frente mesmo mais longe', $primeiro === $d1->user_id, $primeiro);
        $ctl->setPref($req($pass, ['kind' => 'none']), $rd);
        $check('limpar remove a preferencia', PassengerDriverPref::withoutGlobalScopes()->where('passenger_id', $pass->id)->count() === 0);
        [$s] = $http(fn () => $ctl->setPref($req($pass, ['kind' => 'xx']), $rd));
        $check('tipo invalido recusado', $s === 422);
        $outro = User::withoutGlobalScopes()->where('role', 'passenger')->where('id', '!=', $pass->id)->first();
        if ($outro) { [$s] = $http(fn () => $ctl->setPref($req($outro, ['kind' => 'blocked']), $rd)); $check('so o passageiro da corrida mexe (404)', $s === 404); }
    } else { echo "  (menos de 2 motoristas neste banco: favoritos pulados)\n"; }

    echo "== Grafico de ganhos\n";
    $d = $drivers->first();
    if ($d) {
        $u = User::withoutGlobalScopes()->find($d->user_id);
        $rg = $r0->replicate(); $rg->forceFill(['driver_id' => $d->user_id, 'status' => 'completed', 'completed_at' => now(), 'driver_net_amount' => 12.5, 'final_fare' => 15])->save();
        $out = app(DriverWalletController::class)->earningsChart($req($u, ['days' => 7], 'GET'))->getData(true);
        $check('7 dias no grafico', count($out['days']) === 7, count($out['days']));
        $check('ganho de hoje aparece', end($out['days'])['net'] >= 12.5 && end($out['days'])['rides'] >= 1, end($out['days']));
    }
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nPREFERENCIAS: $ok ok, $falhas falhas\n";
