<?php
// Verifica corrida longa paga antes (acima do limite do painel): regra, trava do motorista, devolucao e credito no fim.
// Rodar: php artisan tinker scripts/verifica-prepago.php   (banco em transacao, desfeito no fim)
use App\Domains\Payments\Services\{PrepaidRideService, RidePaymentService};
use App\Domains\Rides\Services\RideService;
use App\Jobs\MatchDriverJob;
use App\Models\{Driver, DriverWalletTransaction, Ride, RideFeeSplit, RidePayment, Tenant, User};
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\{DB, Event, Http};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$erro = function (callable $fn): ?int { try { $fn(); return null; } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); } };
try {
    Event::fake();
    $driver = Driver::withoutGlobalScopes()->where('background_check_status', 'approved')->firstOrFail();
    $motorista = User::withoutGlobalScopes()->findOrFail($driver->user_id);
    $tenant = Tenant::query()->findOrFail($driver->tenant_id);
    app()->instance('currentTenantId', $tenant->id);
    $tenant->forceFill(['prepay_km' => 100, 'prepay_cancel_fee' => 10])->save();
    $pre = app(PrepaidRideService::class);
    $svc = app(RideService::class);
    $pay = app(RidePaymentService::class);

    echo "== Regra do limite\n";
    $check('100 km segue o fluxo atual', ! $pre->exige($tenant, 100.0));
    $check('101 km paga antes', $pre->exige($tenant, 101.0));
    $tenant->forceFill(['prepay_km' => 0])->save();
    $check('limite 0 desliga a regra', ! $pre->exige($tenant->fresh(), 500.0));
    $tenant->forceFill(['prepay_km' => 150])->save();
    $check('limite ajustavel no painel (150)', ! $pre->exige($tenant->fresh(), 120.0) && $pre->exige($tenant->fresh(), 151.0));
    $tenant->forceFill(['prepay_km' => 100])->save();

    $base = Ride::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first() ?? Ride::withoutGlobalScopes()->firstOrFail();
    $nova = function (array $o = []) use ($base, $motorista, $tenant): Ride {
        $r = $base->replicate();
        $r->forceFill(array_merge(['tenant_id' => $tenant->id, 'driver_id' => $motorista->id, 'status' => 'accepted', 'prepaid' => true, 'payment_status' => 'pending', 'payment_method' => null,
            'estimated_fare' => 300, 'final_fare' => null, 'platform_fee_amount' => null, 'driver_net_amount' => null, 'en_route_at' => null, 'refunded_amount' => null, 'distance_km' => 120,
            'pay_preference' => 'app', 'direct_method' => null, 'share_token' => null, 'scheduled_for' => null, 'completed_at' => null, 'paid_at' => null], $o));
        $r->save();
        return $r;
    };
    $pago = function (Ride $r, string $asaasId = 'pay_teste') use ($tenant): RidePayment {
        return RidePayment::query()->create(['tenant_id' => $tenant->id, 'ride_id' => $r->id, 'method' => 'pix', 'amount' => 300, 'status' => 'pending', 'asaas_payment_id' => $asaasId]);
    };

    echo "== Motorista sem credito recebe a corrida longa\n";
    $m = new ReflectionMethod(MatchDriverJob::class, 'quemPodeReceber'); $m->setAccessible(true);
    $job = (new ReflectionClass(MatchDriverJob::class))->newInstanceWithoutConstructor();
    $r0 = $nova(['status' => 'searching', 'driver_id' => null]);
    DB::table('driver_wallets')->where('driver_id', $driver->user_id)->update(['balance_available' => -500, 'activated_at' => null]);
    $livres = $m->invoke($job, $r0, [['driver' => $driver->fresh(), 'distance_km' => 1.0]]);
    $check('sem credito na carteira ainda recebe a oferta (prepaga)', count($livres) === 1);
    $comum = $nova(['status' => 'searching', 'driver_id' => null, 'prepaid' => false]);
    $livres2 = $m->invoke($job, $comum, [['driver' => $driver->fresh(), 'distance_km' => 1.0]]);
    $check('corrida comum continua exigindo credito', count($livres2) === 0);

    echo "== Trava: motorista nao sai sem pagamento\n";
    $r = $nova();
    $check('"estou a caminho" sem pagamento = 422', $erro(fn () => $svc->enRoute($r, $motorista)) === 422);
    $check('"cheguei" sem pagamento = 422', $erro(fn () => $svc->arrive($r, $motorista)) === 422);
    $check('iniciar sem pagamento = 422', $erro(fn () => $svc->start($r, $motorista)) === 422);
    $check('pagamento direto nao e aceito', $erro(fn () => $pay->choosePaymentMethod($r->fresh(), 'direct_driver')) === 422);
    $check('corrida aceita aceita cobranca agora', $r->fresh()->aceitaPagamento());
    $p = $pago($r);
    $pay->handleAsaasPaymentConfirmed($r->fresh(), 'pay_teste', 'pix');
    $f = $r->fresh();
    $check('pago antes: corrida segue aceita (nao termina)', $f->status === 'accepted' && $f->payment_status === 'paid' && $f->payment_method === 'pix', [$f->status, $f->payment_status]);
    $check('pagamento antecipado nao credita o motorista ainda', DriverWalletTransaction::withoutGlobalScopes()->where('ride_id', $r->id)->where('type', 'ride_credit')->count() === 0);
    $st = $pay->paymentStatus($f);
    $check('app recebe: corrida longa, sem opcao de pagar ao motorista, taxa avisada', $st['prepaid'] === true && $st['methods_enabled']['direct_driver'] === false && $st['cancel_fee'] === 10.0 && ! in_array('direct_driver', array_column($st['payment_methods'], 'id'), true), $st);
    $e = $svc->enRoute($f, $motorista);
    $check('"estou a caminho" registra a saida', $e->en_route_at !== null);
    $check('segunda vez nao muda o horario', $svc->enRoute($e, $motorista)->en_route_at->equalTo($e->en_route_at));

    echo "== Fim da corrida: libera o saldo\n";
    $a = $svc->arrive($e->fresh(), $motorista);
    $s = $svc->start($a->fresh(), $motorista);
    $c = $svc->complete($s->fresh(), $motorista);
    $check('corrida longa paga termina direto como concluida', $c->status === 'completed', $c->status);
    $check('credito do motorista so agora, uma vez', DriverWalletTransaction::withoutGlobalScopes()->where('ride_id', $r->id)->where('type', 'ride_credit')->count() === 1);
    $check('divisao da comissao registrada', RideFeeSplit::withoutGlobalScopes()->where('ride_id', $r->id)->exists());

    echo "== Devolucao ao cancelar\n";
    $chamadas = [];
    Http::swap(new Factory()); Http::fake(function ($req) use (&$chamadas) { $chamadas[] = [$req->url(), $req->data()]; return Http::response(['id' => 'ref_1', 'status' => 'REFUNDED'], 200); });
    $r1 = $nova(); $pago($r1, 'pay_a'); $pay->handleAsaasPaymentConfirmed($r1->fresh(), 'pay_a', 'pix');
    $x = $svc->cancel($r1->fresh(), User::withoutGlobalScopes()->findOrFail($r1->passenger_id), 'desisti');
    $f1 = $r1->fresh();
    $check('cancelou antes de o motorista sair: devolve o valor inteiro', (float) $f1->refunded_amount === 300.0 && $f1->payment_status === 'refunded', [$f1->refunded_amount, $f1->payment_status]);
    $check('pedido de estorno foi ao Asaas com o valor certo', count($chamadas) === 1 && str_contains($chamadas[0][0], '/payments/pay_a/refund') && (float) $chamadas[0][1]['value'] === 300.0, $chamadas);

    $chamadas = [];
    $r2 = $nova(['en_route_at' => now()]); $pago($r2, 'pay_b'); $pay->handleAsaasPaymentConfirmed($r2->fresh(), 'pay_b', 'pix');
    $svc->cancel($r2->fresh(), User::withoutGlobalScopes()->findOrFail($r2->passenger_id), 'desisti');
    $f2 = $r2->fresh();
    $check('cancelou com o motorista a caminho: devolve menos a taxa de R$ 10', (float) $f2->refunded_amount === 290.0, $f2->refunded_amount);
    $check('Asaas recebeu 290', count($chamadas) === 1 && (float) $chamadas[0][1]['value'] === 290.0, $chamadas);
    $check('nao devolve duas vezes', $pre->devolver($f2) === 0.0 && count($chamadas) === 1);

    $chamadas = [];
    $r3 = $nova(['status' => 'searching', 'driver_id' => null]); $pago($r3, 'pay_c'); $pay->handleAsaasPaymentConfirmed($r3->fresh(), 'pay_c', 'pix');
    $r3->refresh(); $r3->update(['status' => 'no_drivers_available']);
    $dev = $pre->devolver($r3->fresh());
    $check('sem motorista disponivel: devolve tudo', $dev === 300.0 && count($chamadas) === 1, [$dev, $chamadas]);

    echo "== Corrida comum nao muda\n";
    $rc = $nova(['prepaid' => false, 'status' => 'awaiting_payment', 'final_fare' => 40, 'estimated_fare' => 40]);
    $check('corrida comum so aceita pagamento no fim', $rc->fresh()->aceitaPagamento());
    $rc2 = $nova(['prepaid' => false, 'status' => 'accepted']);
    $check('corrida comum aceita nao pede pagamento antes', ! $rc2->fresh()->aceitaPagamento() && ! $rc2->fresh()->aguardaPagamentoAntecipado());
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nPREPAGO: $ok ok, $falhas falhas\n";
