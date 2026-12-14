<?php
// Verifica o tempo de espera cobrado (ligado por cidade): tolerancia, valor por minuto, teto, desligado e corrida longa.
// Rodar: php artisan tinker scripts/verifica-espera.php   (banco em transacao, desfeito no fim)
use App\Domains\Rides\Services\RideService;
use App\Models\{City, Driver, Ride, User};
use Illuminate\Support\Facades\{DB, Event};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
try {
    Event::fake();
    $driver = Driver::withoutGlobalScopes()->firstOrFail();
    $mot = User::withoutGlobalScopes()->findOrFail($driver->user_id);
    $city = City::withoutGlobalScopes()->where('tenant_id', $driver->tenant_id)->firstOrFail();
    app()->instance('currentTenantId', $driver->tenant_id);
    $svc = app(RideService::class);
    $base = Ride::withoutGlobalScopes()->where('tenant_id', $driver->tenant_id)->firstOrFail();
    $nova = function (array $o = []) use ($base, $mot, $city): Ride {
        $r = $base->replicate();
        $r->forceFill(array_merge(['tenant_id' => $mot->tenant_id, 'city_id' => $city->id, 'driver_id' => $mot->id, 'status' => 'driver_arrived', 'prepaid' => false, 'arrived_at' => now()->subSeconds(455),
            'wait_fee' => 0, 'estimated_fare' => 20, 'final_fare' => null, 'distance_km' => 5, 'started_at' => null, 'completed_at' => null, 'payment_status' => 'pending', 'payment_method' => null], $o));
        $r->save();
        return $r;
    };
    $city->forceFill(['wait_rule_enabled' => true, 'wait_free_min' => 3, 'wait_fee_per_min' => 0.5, 'wait_max_min' => 20])->save();

    echo "== Calculo\n";
    $check('8 min esperando, 3 de tolerancia = 5 min x R$ 0,50 = R$ 2,50', $svc->taxaDeEspera($nova()) === 2.5, $svc->taxaDeEspera($nova()));
    $check('dentro da tolerancia nao cobra', $svc->taxaDeEspera($nova(['arrived_at' => now()->subMinutes(2)])) === 0.0);
    $check('teto de 20 min cobrados (R$ 10,00)', $svc->taxaDeEspera($nova(['arrived_at' => now()->subHours(3)])) === 10.0);
    $check('corrida longa (paga antes) nao cobra espera', $svc->taxaDeEspera($nova(['prepaid' => true])) === 0.0);
    $check('sem "cheguei" nao cobra', $svc->taxaDeEspera($nova(['arrived_at' => null])) === 0.0);
    $city->forceFill(['wait_rule_enabled' => false])->save();
    $check('regra desligada na cidade: nao cobra', $svc->taxaDeEspera($nova()->fresh()) === 0.0);
    $city->forceFill(['wait_rule_enabled' => true])->save();

    echo "== Na corrida\n";
    $r = $nova();
    $s = $svc->start($r->fresh(), $mot);
    $check('ao iniciar, grava a taxa de espera', (float) $s->wait_fee === 2.5, $s->wait_fee);
    $c = $svc->complete($s->fresh(), $mot);
    $check('no fim, o valor soma a espera (20 + 2,50)', (float) $c->final_fare === 22.5, $c->final_fare);
    $check('o motorista recebe sobre o valor com espera', (float) $c->driver_net_amount > (float) 17, $c->driver_net_amount);
    $arr = $svc->arrive($nova(['status' => 'accepted', 'arrived_at' => null])->fresh(), $mot);
    $check('"cheguei" grava o horario', $arr->arrived_at !== null);
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nESPERA: $ok ok, $falhas falhas\n";
