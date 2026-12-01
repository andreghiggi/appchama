<?php
// Verifica a exclusao de conta pelo proprio usuario.
// Rodar: php artisan tinker scripts/verifica-exclusao-conta.php   (tudo dentro de transacao, desfeito no fim)
use App\Models\{Driver, DriverWallet, Ride, SavedAddress, Tenant, User, City};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, RateLimiter};

DB::beginTransaction();
$ok = 0; $falhas = [];
$check = function (string $nome, bool $cond) use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas[] = $nome; echo "  FALHOU  $nome\n"; }
};
try {
    $vai = Tenant::query()->where('slug', 'vaide55')->firstOrFail();
    $cidade = City::withoutGlobalScopes()->where('tenant_id', $vai->id)->first()
        ?? tap(City::withoutGlobalScopes()->firstOrFail()->replicate()->forceFill(['tenant_id' => $vai->id, 'name' => 'Cidade Exclusao Teste']))->save();
    $novo = fn (string $tel, string $papel) => User::query()->create(['tenant_id' => $vai->id, 'name' => 'Pessoa Teste', 'phone' => $tel, 'email' => 'p@teste.local', 'cpf' => '95098305004', 'role' => $papel, 'status' => 'active']);
    $p = $novo('51911119901', 'passenger');
    $m = $novo('51911119901', 'driver');
    Driver::query()->create(['user_id' => $m->id, 'city_id' => $cidade->id, 'cnh_number' => '123456', 'cnh_expiry' => '2030-01-01', 'payout_pix_key' => 'chave']);
    SavedAddress::query()->forceCreate(array_filter(['tenant_id' => \Illuminate\Support\Facades\Schema::hasColumn('saved_addresses', 'tenant_id') ? $vai->id : null, 'user_id' => $p->id, 'label' => 'Casa', 'address' => 'Rua A', 'lat' => -29.2, 'lng' => -51.8]));

    $chama = function (array $dados, ?string $token) {
        foreach (['currentTenantId', 'tenantFromHost'] as $k) { app()->forgetInstance($k); }
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.5', 'HTTP_X_TENANT_SLUG' => 'vaide55'];
        if ($token) { $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token; }
        $res = app(\Illuminate\Contracts\Http\Kernel::class)->handle(Request::create('https://api.vaide55.com.br/api/v1/account', 'DELETE', $dados, [], [], $server));
        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    };

    [$s] = $chama(['confirm' => 'EXCLUIR'], null);
    $check('sem login nao exclui', $s === 401);
    $tp = $p->createToken('t')->plainTextToken;
    [$s] = $chama([], $tp);
    $check('sem confirmacao nao exclui', $s === 422 && $p->fresh()->phone !== null);

    $corrida = Ride::query()->create(['tenant_id' => $vai->id, 'city_id' => $cidade->id, 'passenger_id' => $p->id, 'status' => 'searching', 'origin_lat' => -29.2, 'origin_lng' => -51.8]);
    [$s, $j] = $chama(['confirm' => 'EXCLUIR'], $tp);
    $check('com corrida em andamento nao exclui', $s === 422 && str_contains($j['message'] ?? '', 'corrida'));
    $corrida->update(['status' => 'completed']);

    [$s] = $chama(['confirm' => 'EXCLUIR'], $tp);
    $f = $p->fresh();
    $check('passageiro exclui a conta', $s === 200);
    $check('dados pessoais apagados', $f->phone === null && $f->email === null && $f->cpf === null && $f->name === 'Conta excluída' && $f->status === 'blocked');
    $check('acesso e enderecos removidos', $f->tokens()->count() === 0 && SavedAddress::query()->where('user_id', $p->id)->count() === 0);
    $check('corrida continua guardada', Ride::query()->whereKey($corrida->id)->exists());
    $check('conta de motorista do mesmo telefone nao e afetada', $m->fresh()->phone === '51911119901');
    $check('o telefone pode se cadastrar de novo', (bool) $novo('51911119901', 'passenger'));

    $carteira = DriverWallet::query()->forceCreate(['driver_id' => $m->id, 'balance_available' => 10, 'prepaid_balance' => 0, 'total_earnings' => 10]);
    $tm = $m->createToken('t')->plainTextToken;
    [$s, $j] = $chama(['confirm' => 'EXCLUIR'], $tm);
    $check('motorista com saldo nao exclui', $s === 422 && str_contains($j['message'] ?? '', 'carteira'));
    $carteira->update(['balance_available' => 0]);
    [$s] = $chama(['confirm' => 'EXCLUIR'], $tm);
    $d = Driver::query()->where('user_id', $m->id)->first();
    $check('motorista sem saldo exclui', $s === 200 && $m->fresh()->phone === null);
    $check('documentos do motorista apagados', $d->cnh_number === '' && $d->payout_pix_key === null && ! $d->online);

    $adm = $novo('51911119902', 'admin');
    [$s] = $chama(['confirm' => 'EXCLUIR'], $adm->createToken('t')->plainTextToken);
    $check('conta administrativa nao se exclui pelo app', $s === 403 && $adm->fresh()->phone !== null);
} catch (\Throwable $e) {
    $falhas[] = 'erro: '.$e->getMessage();
    echo '  ERRO '.$e->getMessage().' @'.$e->getFile().':'.$e->getLine()."\n";
} finally {
    DB::rollBack();
    RateLimiter::clear('10.9.8.5');
}
echo "EXCLUSAO DE CONTA: {$ok} ok, ".count($falhas)." falhas\n";
