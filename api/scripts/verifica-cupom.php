<?php
// Verifica cupom de desconto (validade, limites, teto), indicacao e o valor cobrado. Banco em transacao, desfeito no fim.
// Rodar: php artisan tinker scripts/verifica-cupom.php
use App\Domains\Payments\Services\{CouponService, FeeSplitService, RidePaymentService};
use App\Domains\Rides\Services\RideService;
use App\Models\{City, Coupon, CouponRedemption, Ride, Tenant, User};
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
    $tenant = Tenant::query()->findOrFail($city->tenant_id);
    $tenant->forceFill(['platform_commission_pct' => 15, 'fee_primary_pct' => 7, 'referral_discount' => 5])->save();
    $pass = User::withoutGlobalScopes()->where('role', 'passenger')->where('tenant_id', $tenant->id)->firstOrFail();
    $amigo = User::withoutGlobalScopes()->where('role', 'passenger')->where('tenant_id', $tenant->id)->where('id', '!=', $pass->id)->first();
    app()->instance('currentTenantId', $tenant->id);
    $cup = app(CouponService::class);
    $svc = app(RideService::class);
    $novo = fn (array $o = []) => Coupon::query()->create(array_merge(['tenant_id' => $tenant->id, 'code' => 'T'.strtoupper(\Illuminate\Support\Str::random(6)), 'kind' => 'fixed', 'value' => 3, 'per_user_limit' => 1, 'active' => true], $o));

    echo "== Calculo do desconto\n";
    $check('teto da corrida: 6% da tarifa (15% - 7%, com folga de 25%)', $cup->tetoDaCorrida($tenant, 100) === 6.0, $cup->tetoDaCorrida($tenant, 100));
    $c1 = $novo(['value' => 3]);
    $r = $cup->validar($pass, strtolower($c1->code), 40);
    $check('cupom fixo R$ 3 em corrida de R$ 40 (aceita minuscula)', $r['discount'] === 2.4 || $r['discount'] === 3.0, $r['discount']);
    $check('desconto nunca passa do teto (40 x 6% = 2,40)', $r['discount'] === 2.4, $r['discount']);
    $c2 = $novo(['kind' => 'percent', 'value' => 50, 'max_discount' => 5]);
    $check('porcentagem respeita o maximo do cupom e o teto', $cup->validar($pass, $c2->code, 200)['discount'] === 5.0, $cup->validar($pass, $c2->code, 200)['discount']);

    echo "== Regras de uso\n";
    $check('cupom que nao existe', $erro(fn () => $cup->validar($pass, 'NAOEXISTE', 40)) === 422);
    $check('cupom inativo', $erro(fn () => $cup->validar($pass, $novo(['active' => false])->code, 40)) === 422);
    $check('cupom vencido', $erro(fn () => $cup->validar($pass, $novo(['expires_at' => now()->subDay()])->code, 40)) === 422);
    $check('cupom que ainda nao comecou', $erro(fn () => $cup->validar($pass, $novo(['starts_at' => now()->addDay()])->code, 40)) === 422);
    $outraCidade = City::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('id', '!=', $city->id)->first();
    if ($outraCidade) { $check('cupom de outra cidade', $erro(fn () => $cup->validar($pass, $novo(['city_id' => $outraCidade->id])->code, 40, $city->id)) === 422); }
    $esg = $novo(['max_uses' => 1]);
    $base = Ride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    $rr = $base->replicate(); $rr->forceFill(['passenger_id' => $amigo?->id ?? $pass->id, 'status' => 'completed', 'estimated_fare' => 40, 'final_fare' => 40])->save();
    CouponRedemption::query()->create(['tenant_id' => $tenant->id, 'coupon_id' => $esg->id, 'user_id' => $amigo?->id ?? $pass->id, 'ride_id' => $rr->id, 'amount' => 2, 'status' => 'used']);
    $check('cupom esgotado', $erro(fn () => $cup->validar($pass, $esg->code, 40)) === 422);
    $check('cupom de outra pessoa (indicacao) nao vale', $amigo === null || $erro(fn () => $cup->validar($pass, $novo(['user_id' => $amigo->id])->code, 40)) === 422);

    echo "== Na corrida\n";
    $c3 = $novo(['value' => 2, 'per_user_limit' => 1]);
    $dados = ['city_id' => $city->id, 'origin_lat' => (float) $city->departure_lat ?: -29.2356, 'origin_lng' => (float) $city->departure_lng ?: -51.8711, 'destination_lat' => -29.2456, 'destination_lng' => -51.8611];
    $ride = $svc->request($pass, $dados + ['coupon_code' => $c3->code]);
    $check('corrida guarda o desconto e reserva o uso', (float) $ride->discount_amount > 0 && $ride->coupon_id === $c3->id && CouponRedemption::query()->where('ride_id', $ride->id)->where('status', 'reserved')->exists(), [$ride->discount_amount]);
    $check('passageiro paga a tarifa menos o desconto', $cup->valorCobrado($ride->fresh()) === round((float) $ride->estimated_fare - (float) $ride->discount_amount, 2), $cup->valorCobrado($ride->fresh()));
    $check('cupom com pagamento direto e recusado', $erro(fn () => $svc->request($pass, $dados + ['coupon_code' => $c3->code, 'pay_preference' => 'direct_cash'])) === 422);
    $svc->cancel($ride->fresh(), $pass, 'teste');
    $check('cancelar libera o uso do cupom', CouponRedemption::query()->where('ride_id', $ride->id)->value('status') === 'released');
    $ride2 = $svc->request($pass, $dados + ['coupon_code' => $c3->code]);
    $check('depois de cancelar, o mesmo cupom vale de novo', $ride2->coupon_id === $c3->id);

    echo "== Divisao da comissao com cupom\n";
    $f = app(FeeSplitService::class);
    $ride2->forceFill(['status' => 'completed', 'final_fare' => 40, 'platform_fee_amount' => 6, 'discount_amount' => 2.4, 'driver_net_amount' => 34, 'payment_method' => 'pix'])->save();
    $s = $f->record($ride2->fresh(), 'pix');
    $check('a plataforma banca o desconto: comissao efetiva 3,60 (6,00 - 2,40)', (float) $s->fee_total === 3.6, $s->fee_total);
    $check('Wanderley nao perde (7% de 40 = 2,80)', (float) $s->primary_amount >= 2.7 && (float) $s->primary_amount <= 2.8, $s->primary_amount);
    $check('soma fecha com a comissao efetiva', abs((float) $s->primary_amount + (float) $s->partners_amount + (float) $s->asaas_fee - 3.6) < 0.01);
    $cup->consumir($ride2->fresh());
    $check('corrida concluida: uso do cupom vale de vez', CouponRedemption::query()->where('ride_id', $ride2->id)->value('status') === 'used');

    echo "== Indicacao\n";
    if ($amigo) {
        $codigo = $cup->codigoDeIndicacao($pass);
        $check('codigo de indicacao de 6 letras, sempre o mesmo', strlen($codigo) === 6 && $cup->codigoDeIndicacao($pass->fresh()) === $codigo, $codigo);
        $amigo->forceFill(['referred_by' => null])->save();
        Ride::withoutGlobalScopes()->where('passenger_id', $amigo->id)->update(['status' => 'canceled_by_passenger']);
        $cp = $cup->usarIndicacao($amigo->fresh(), $codigo);
        $check('amigo ganha cupom pessoal de R$ 5 para a 1a corrida', $cp->user_id === $amigo->id && (float) $cp->value === 5.0 && $cp->first_ride_only === true);
        $check('so pode usar um codigo de indicacao', $erro(fn () => $cup->usarIndicacao($amigo->fresh(), $codigo)) === 422);
        $check('nao indica a si mesmo', $erro(fn () => $cup->usarIndicacao($pass->fresh(), $codigo)) === 422);
        $r1 = $base->replicate(); $r1->forceFill(['passenger_id' => $amigo->id, 'status' => 'completed', 'estimated_fare' => 30, 'final_fare' => 30])->save();
        $antes = Coupon::query()->where('user_id', $pass->id)->count();
        $cup->consumir($r1->fresh());
        $check('1a corrida do amigo concluida: quem indicou ganha cupom', Coupon::query()->where('user_id', $pass->id)->count() === $antes + 1);
        $r2 = $base->replicate(); $r2->forceFill(['passenger_id' => $amigo->id, 'status' => 'completed', 'estimated_fare' => 30, 'final_fare' => 30])->save();
        $cup->consumir($r2->fresh());
        $check('so a 1a corrida premia (nao repete)', Coupon::query()->where('user_id', $pass->id)->count() === $antes + 1);
    } else { echo "  (so ha 1 passageiro neste banco: indicacao pulada)\n"; }
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nCUPOM: $ok ok, $falhas falhas\n";
