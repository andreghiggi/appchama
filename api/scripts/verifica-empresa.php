<?php
// Verifica conta empresa: autorizacao por telefone, limite do mes, corrida paga na fatura (motorista recebe) e fatura do mes.
// Rodar: php artisan tinker scripts/verifica-empresa.php   (banco em transacao, desfeito no fim)
use App\Domains\Payments\Services\CompanyAccountService;
use App\Domains\Rides\Services\RideService;
use App\Http\Controllers\PublicRideController;
use App\Models\{City, Company, Driver, DriverWalletTransaction, Ride, RideFeeSplit, User};
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\{Bus, DB, Event, Http};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$erro = function (callable $fn): ?int { try { $fn(); return null; } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); } };
try {
    Http::swap(new Factory()); Http::fake(['*' => Http::response([], 200)]);
    Event::fake(); Bus::fake();
    $city = City::withoutGlobalScopes()->where('active', true)->where('rides_enabled', true)->firstOrFail();
    $pass = User::withoutGlobalScopes()->where('role', 'passenger')->where('tenant_id', $city->tenant_id)->firstOrFail();
    $driver = Driver::withoutGlobalScopes()->where('tenant_id', $city->tenant_id)->firstOrFail();
    $mot = User::withoutGlobalScopes()->findOrFail($driver->user_id);
    app()->instance('currentTenantId', $city->tenant_id);
    $svc = app(RideService::class);
    $emp = app(CompanyAccountService::class);

    echo "== Autorizacao\n";
    $c = Company::query()->create(['tenant_id' => $city->tenant_id, 'name' => 'Empresa Teste', 'document' => '11222333000144', 'monthly_limit' => 500, 'members_phones' => ['(55) 99999-0001'], 'active' => true]);
    $check('telefone fora da lista nao ve a conta empresa', $emp->daPessoa($pass) === null || $emp->daPessoa($pass)->id !== $c->id);
    $check('compara pelos 10 ultimos digitos, ignora mascara', $c->autoriza('+55 55 99999-0001') && $c->autoriza('(55) 99999-0001') && $c->autoriza('55999990001') && ! $c->autoriza('(55) 99999-0002') && ! $c->autoriza('12345'));
    $pass->forceFill(['phone' => '55999990001'])->save();
    $check('telefone autorizado acha a empresa', $emp->daPessoa($pass->fresh())?->id === $c->id);
    $c->update(['active' => false]);
    $check('empresa inativa nao vale', $emp->daPessoa($pass->fresh()) === null || $emp->daPessoa($pass->fresh())->id !== $c->id);
    $c->update(['active' => true]);

    echo "== Corrida pela empresa\n";
    $dados = ['city_id' => $city->id, 'origin_lat' => (float) $city->departure_lat ?: -29.2356, 'origin_lng' => (float) $city->departure_lng ?: -51.8711, 'destination_lat' => -29.2456, 'destination_lng' => -51.8611, 'pay_preference' => 'company'];
    $r = $svc->request($pass->fresh(), $dados);
    $check('corrida marcada como da empresa', $r->company_id === $c->id && $r->pay_preference === 'company' && ! $r->prepaid, [$r->company_id, $r->pay_preference]);
    $check('cupom nao vale na conta empresa', $erro(fn () => $svc->request($pass->fresh(), $dados + ['coupon_code' => 'XX'])) === 422);
    $outro = User::withoutGlobalScopes()->where('role', 'passenger')->where('tenant_id', $city->tenant_id)->where('id', '!=', $pass->id)->first();
    if ($outro) { $outro->forceFill(['phone' => '51911112222'])->save(); $check('quem nao esta autorizado e recusado', $erro(fn () => $svc->request($outro->fresh(), $dados)) === 422); }
    $c->update(['monthly_limit' => (float) $r->estimated_fare + 1]);
    $check('consumo do mes soma a corrida', abs($c->consumoDoMes() - (float) $r->estimated_fare) < 0.01, $c->consumoDoMes());
    $check('passou do limite do mes: recusado', $erro(fn () => $svc->request($pass->fresh(), $dados)) === 422);
    $c->update(['monthly_limit' => null]);
    $check('sem limite: aceita', $svc->request($pass->fresh(), $dados)->company_id === $c->id);

    echo "== Fim da corrida: motorista recebe, empresa fica na fatura\n";
    $r->forceFill(['driver_id' => $mot->id, 'status' => 'driver_arrived', 'arrived_at' => now(), 'distance_km' => 3])->save();
    $s = $svc->start($r->fresh(), $mot);
    $f = $svc->complete($s->fresh(), $mot);
    $check('termina concluida e paga como "company"', $f->status === 'completed' && $f->payment_status === 'paid' && $f->payment_method === 'company', [$f->status, $f->payment_status, $f->payment_method]);
    $check('motorista e creditado (uma vez)', DriverWalletTransaction::withoutGlobalScopes()->where('ride_id', $r->id)->where('type', 'ride_credit')->count() === 1);
    $check('divisao da comissao registrada como company', RideFeeSplit::withoutGlobalScopes()->where('ride_id', $r->id)->value('method') === 'company');

    echo "== Fatura\n";
    $html = app(PublicRideController::class)->fatura($c->id)->getContent();
    $check('fatura do mes lista a corrida e o total', str_contains($html, 'Empresa Teste') && str_contains($html, number_format((float) $f->final_fare, 2, ',', '.')), substr(strip_tags($html), 0, 200));
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nEMPRESA: $ok ok, $falhas falhas\n";
