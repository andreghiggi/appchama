<?php
// Verifica a taxa de cancelamento da corrida comum: desligada por padrao, tolerancia, motorista no local,
// divida somada na proxima corrida, devolucao da divida, corrida longa/empresa isentas.
// Rodar: php artisan tinker scripts/verifica-taxa-cancelamento.php   (banco em transacao, desfeito no fim)
use App\Domains\Payments\Services\CancelFeeService;
use App\Domains\Rides\Services\RideService;
use App\Models\{City, Driver, Ride, Tenant, User};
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
    $tenant = Tenant::query()->findOrFail($driver->tenant_id);
    $city = City::withoutGlobalScopes()->where('tenant_id', $driver->tenant_id)->firstOrFail();
    app()->instance('currentTenantId', $driver->tenant_id);
    $svc = app(RideService::class);
    $taxa = app(CancelFeeService::class);
    $base = Ride::withoutGlobalScopes()->where('tenant_id', $driver->tenant_id)->firstOrFail();
    $pass = User::withoutGlobalScopes()->findOrFail($base->passenger_id);
    $pass->forceFill(['cancel_debt' => 0])->save();
    $nova = function (array $o = []) use ($base, $mot, $city, $pass): Ride {
        $r = $base->replicate();
        $r->forceFill(array_merge(['tenant_id' => $mot->tenant_id, 'city_id' => $city->id, 'passenger_id' => $pass->id, 'driver_id' => $mot->id, 'status' => 'accepted', 'prepaid' => false, 'company_id' => null,
            'accepted_at' => now()->subMinutes(5), 'estimated_fare' => 20, 'final_fare' => null, 'distance_km' => 5, 'cancel_debt_amount' => 0, 'cancel_fee_charged' => 0,
            'started_at' => null, 'completed_at' => null, 'payment_status' => 'pending', 'payment_method' => null], $o));
        $r->save();
        return $r;
    };
    $divida = fn () => (float) User::withoutGlobalScopes()->find($pass->id)->cancel_debt;

    echo "== Desligada (padrao)\n";
    $check('regra nasce desligada', ! (bool) $tenant->fresh()->cancel_fee_enabled);
    $svc->cancel($nova(), $pass);
    $check('desligada: cancelar nao gera divida', $divida() === 0.0, $divida());

    $tenant->forceFill(['cancel_fee_enabled' => true, 'cancel_fee_amount' => 5, 'cancel_fee_grace_min' => 2])->save();
    $pass = $pass->fresh(); $pass->setRelation('tenant', $tenant->fresh());

    echo "== Ligada\n";
    $svc->cancel($nova(['accepted_at' => now()->subSeconds(30)]), $pass);
    $check('dentro da tolerancia (30 s): nao cobra', $divida() === 0.0, $divida());
    $svc->cancel($nova(['status' => 'searching', 'driver_id' => null, 'accepted_at' => null]), $pass);
    $check('ainda procurando motorista: nao cobra', $divida() === 0.0, $divida());
    $svc->cancel($nova(['prepaid' => true]), $pass);
    $check('corrida longa (paga antes) nao entra aqui', $divida() === 0.0, $divida());
    $r = $svc->cancel($nova(), $pass);
    $check('motorista aceitou ha 5 min: cobra R$ 5,00', $divida() === 5.0, $divida());
    $check('a corrida guarda a taxa cobrada', (float) Ride::withoutGlobalScopes()->find($r->id)->cancel_fee_charged === 5.0);
    $svc->cancel($nova(['status' => 'driver_arrived', 'accepted_at' => now()->subSeconds(10)]), $pass);
    $check('motorista ja no local: cobra mesmo sem tolerancia (10,00 de divida)', $divida() === 10.0, $divida());
    $svc->cancel($nova(['estimated_fare' => 3]), $pass);
    $check('taxa nunca passa da tarifa da corrida (3,00): 13,00', $divida() === 13.0, $divida());
    $mot2 = $nova(['status' => 'in_progress']); $svc->cancel($mot2, $mot);
    $check('cancelamento pelo motorista nao cobra o passageiro', $divida() === 13.0, $divida());

    echo "== Proxima corrida\n";
    $check('divida visivel para a estimativa', $taxa->divida(User::withoutGlobalScopes()->find($pass->id)->setRelation('tenant', $tenant->fresh())) === 13.0);
    $divida13 = $taxa->somarNaCorrida(User::withoutGlobalScopes()->find($pass->id)->setRelation('tenant', $tenant->fresh()), true);
    $check('somarNaCorrida devolve 13 e zera a divida', $divida13 === 13.0 && $divida() === 0.0, [$divida13, $divida()]);
    $comDivida = $nova(['status' => 'searching', 'driver_id' => null, 'accepted_at' => null, 'cancel_debt_amount' => 13, 'estimated_fare' => 33]);
    $svc->cancel($comDivida->fresh(), $pass);
    $check('corrida com divida cancelada cedo: divida volta inteira', $divida() === 13.0, $divida());
    $check('e nao fica duplicada na corrida', (float) Ride::withoutGlobalScopes()->find($comDivida->id)->cancel_debt_amount === 0.0);
    $check('corrida da empresa nao leva a divida', $taxa->somarNaCorrida(User::withoutGlobalScopes()->find($pass->id)->setRelation('tenant', $tenant->fresh()), false) === 0.0 && $divida() === 13.0);
    $semMotorista = $nova(['status' => 'searching', 'driver_id' => null, 'accepted_at' => null, 'cancel_debt_amount' => 4]);
    $m = new ReflectionMethod($svc, 'transition'); $m->setAccessible(true);
    $m->invoke($svc, $semMotorista->fresh(), 'no_drivers_available');
    $check('sem motorista disponivel: divida carregada volta (17,00)', $divida() === 17.0, $divida());
    $tenant->forceFill(['cancel_fee_enabled' => false])->save();
    $check('regra desligada depois: divida nao e cobrada', $taxa->divida(User::withoutGlobalScopes()->find($pass->id)->setRelation('tenant', $tenant->fresh())) === 0.0);
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nTAXA CANCELAMENTO: $ok ok, $falhas falhas\n";
