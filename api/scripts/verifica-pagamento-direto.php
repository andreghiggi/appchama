<?php
// Verifica pagamento direto (Pix/dinheiro/maquininha), divisao da comissao 7%/8%, regras de saque e Pix copia e cola.
// Rodar: php artisan tinker scripts/verifica-pagamento-direto.php   (banco em transacao, desfeito no fim)
use App\Domains\Payments\Services\{DriverWithdrawalService, FeeSplitService, PixCopiaECola, RidePaymentService};
use App\Jobs\MatchDriverJob;
use App\Models\{Driver, DriverWallet, DriverWithdrawal, Ride, RideFeeSplit, Tenant};
use Illuminate\Support\Facades\DB;

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
try {
    $split = app(FeeSplitService::class);
    echo "== Divisao da comissao\n";
    $a = $split->calculate(100, 15, 7, 1.59);
    $check('R$100 no Pix com tarifa 1,59: Wanderley 6,26 e socios 7,15', $a['primary'] === 6.26 && $a['partners'] === 7.15, $a);
    $b = $split->calculate(100, 15, 7, 0);
    $check('R$100 direto: 7,00 e 8,00', $b['primary'] === 7.0 && $b['partners'] === 8.0, $b);
    $c = $split->calculate(40, 6, 7, 0);
    $check('R$40 direto: 2,80 e 3,20', $c['primary'] === 2.8 && $c['partners'] === 3.2, $c);
    $check('a soma sempre fecha com a comissao menos a tarifa', abs(($a['primary'] + $a['partners'] + $a['asaas_fee']) - 15) < 0.005);

    echo "== Pix copia e cola\n";
    $p = PixCopiaECola::payload('11122233344', 40.0, 'Joao da Silva', 'Encantado', 'VAIDEABC123');
    $check('CRC do Pix confere', PixCopiaECola::crc16(substr($p, 0, -4)) === substr($p, -4), $p);
    $check('valor exato no codigo', str_contains($p, '540540.00') || str_contains($p, '5405' . '40.00'), $p);
    $check('chave dentro do codigo', str_contains($p, '11122233344') && str_contains($p, 'br.gov.bcb.pix'));
    $m = PixCopiaECola::matriz($p);
    $check('QR gerado e quadrado', count($m) > 20 && count($m) === count($m[0]), count($m));

    echo "== Corrida paga direto: forma, troco, taxa unica e divisao\n";
    $driver = Driver::withoutGlobalScopes()->where('background_check_status', 'approved')->firstOrFail();
    $base = Ride::withoutGlobalScopes()->where('tenant_id', $driver->tenant_id)->first() ?? Ride::withoutGlobalScopes()->firstOrFail();
    $ride = $base->replicate();
    $ride->forceFill(['tenant_id' => $driver->tenant_id, 'driver_id' => $driver->user_id, 'status' => 'awaiting_payment', 'payment_status' => 'pending', 'payment_method' => null,
        'estimated_fare' => 40, 'final_fare' => 40, 'platform_fee_amount' => 6, 'driver_net_amount' => 34, 'pay_preference' => 'direct_cash', 'direct_method' => 'cash', 'cash_change_for' => null, 'paid_at' => null]);
    $ride->save();
    DB::table('tenants')->where('id', $driver->tenant_id)->update(['payment_methods_enabled' => json_encode(['pix' => true, 'credit_card' => true, 'direct_driver' => true])]);
    $pay = app(RidePaymentService::class);
    $st = $pay->choosePaymentMethod($ride->fresh(), 'direct_driver', 'cash', 50.0);
    $r2 = Ride::withoutGlobalScopes()->find($ride->id);
    $check('passageiro escolhe dinheiro e troco para 50', $r2->direct_method === 'cash' && (float) $r2->cash_change_for === 50.0 && $r2->payment_method === 'direct_driver');
    $check('troco menor que a corrida e ignorado', (function () use ($pay, $ride) { $pay->choosePaymentMethod($ride->fresh(), 'direct_driver', 'cash', 10.0); return Ride::withoutGlobalScopes()->find($ride->id)->cash_change_for === null; })());
    $pay->choosePaymentMethod($ride->fresh(), 'direct_driver', 'cash', 50.0);
    $walletAntes = (float) (DriverWallet::query()->where('driver_id', $driver->user_id)->value('balance_available') ?? 0);
    $pay->confirmDirectPayment(Ride::withoutGlobalScopes()->find($ride->id), 'pix'); // passageiro mudou na hora: motorista corrige
    $r3 = Ride::withoutGlobalScopes()->find($ride->id);
    $check('motorista confirma e corrige a forma para Pix', $r3->payment_status === 'paid' && $r3->direct_method === 'pix');
    $linha = RideFeeSplit::withoutGlobalScopes()->where('ride_id', $ride->id)->get();
    $check('uma linha de divisao: 2,80 Wanderley e 3,20 socios', $linha->count() === 1 && (float) $linha[0]->primary_amount === 2.8 && (float) $linha[0]->partners_amount === 3.2, $linha->toArray());
    $walletDepois = (float) DriverWallet::query()->where('driver_id', $driver->user_id)->value('balance_available');
    $check('15% saiu da carteira uma vez (R$ 6,00)', abs(($walletAntes - $walletDepois) - 6.0) < 0.005, [$walletAntes, $walletDepois]);
    $erro = false; try { $pay->confirmDirectPayment(Ride::withoutGlobalScopes()->find($ride->id)); } catch (Throwable) { $erro = true; }
    $check('segundo toque em Recebi nao cobra de novo', $erro && RideFeeSplit::withoutGlobalScopes()->where('ride_id', $ride->id)->count() === 1
        && abs((float) DriverWallet::query()->where('driver_id', $driver->user_id)->value('balance_available') - $walletDepois) < 0.005);
    $check('forma invalida e recusada', (function () use ($pay, $ride) { try { $pay->confirmDirectPayment(Ride::withoutGlobalScopes()->find($ride->id), 'cheque'); return false; } catch (Throwable) { return true; } })());

    echo "== Quem recebe a chamada\n";
    DB::table('driver_wallets')->updateOrInsert(['driver_id' => $driver->user_id], ['balance_available' => 100, 'total_earnings' => 0, 'activated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $mt = new ReflectionMethod(MatchDriverJob::class, 'quemPodeReceber'); $mt->setAccessible(true);
    $job = new MatchDriverJob($ride->id);
    $mk = function (string $pref, bool $maq, string $pixkey = '111') use ($driver, $ride, $mt, $job) {
        DB::table('drivers')->where('user_id', $driver->user_id)->update(['has_card_machine' => $maq, 'payout_pix_key' => $pixkey]);
        $r = Ride::withoutGlobalScopes()->find($ride->id); $r->pay_preference = $pref;
        $d = Driver::withoutGlobalScopes()->find($driver->user_id);
        return count($mt->invoke($job, $r, [['driver' => $d, 'distance_km' => 1.0]])) === 1;
    };
    $check('maquininha: sem maquininha nao recebe', ! $mk('direct_card_machine', false));
    $check('maquininha: com maquininha recebe', $mk('direct_card_machine', true));
    $check('Pix direto: sem chave Pix nao recebe', ! $mk('direct_pix', true, ''));
    $check('dinheiro: qualquer motorista com credito recebe', $mk('direct_cash', false));
    DB::table('driver_wallets')->where('driver_id', $driver->user_id)->update(['balance_available' => -500]);
    $check('sem credito para a comissao nao recebe a chamada', ! $mk('direct_cash', true));

    echo "== Regras de saque\n";
    $tenant = Tenant::query()->findOrFail($driver->tenant_id);
    DB::table('tenants')->where('id', $tenant->id)->update(['withdraw_min_amount' => 20, 'withdraw_free_per_week' => 1, 'withdraw_extra_fee' => 2]);
    $tenant = $tenant->fresh();
    $svc = app(DriverWithdrawalService::class);
    DriverWithdrawal::withoutGlobalScopes()->where('driver_id', $driver->user_id)->delete();
    $q = $svc->quote(Driver::withoutGlobalScopes()->find($driver->user_id), $tenant);
    $check('minimo R$ 20 e primeiro saque da semana gratis', $q['minimum'] === 20.0 && $q['fee'] === 0.0 && $q['free_left'] === 1, $q);
    DriverWithdrawal::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'driver_id' => $driver->user_id, 'amount' => 30, 'fee' => 0, 'status' => 'failed', 'pix_key' => 'x', 'pix_key_type' => 'CPF']);
    $q = $svc->quote(Driver::withoutGlobalScopes()->find($driver->user_id), $tenant);
    $check('saque que falhou nao gasta o gratis', $q['fee'] === 0.0 && $q['free_left'] === 1, $q);
    DriverWithdrawal::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'driver_id' => $driver->user_id, 'amount' => 30, 'fee' => 0, 'status' => 'done', 'pix_key' => 'x', 'pix_key_type' => 'CPF']);
    $q = $svc->quote(Driver::withoutGlobalScopes()->find($driver->user_id), $tenant);
    $check('segundo saque da semana cobra R$ 2,00 e avisa antes', $q['fee'] === 2.0 && $q['free_left'] === 0, $q);
    DB::table('tenants')->where('id', $tenant->id)->update(['withdraw_free_per_week' => 3, 'withdraw_extra_fee' => 5]);
    $q = $svc->quote(Driver::withoutGlobalScopes()->find($driver->user_id), $tenant->fresh());
    $check('quantidade gratis e taxa mudam no painel', $q['fee'] === 0.0 && $q['free_left'] === 2, $q);
} catch (Throwable $e) {
    $falhas++;
    echo "  EXCECAO ".$e->getMessage()." @".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nPAGAMENTO DIRETO: $ok ok, $falhas falhas\n";
