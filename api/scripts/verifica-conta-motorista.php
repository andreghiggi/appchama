<?php
// Verifica que uma conta de motorista que ficou sem os dados (excluido no painel) consegue se cadastrar de novo.
// Rodar: php artisan tinker scripts/verifica-conta-motorista.php   (dentro de transacao, desfeito no fim)
use App\Domains\Drivers\Services\{DriverAdminService, DriverSelfRegistrationService};
use App\Models\{City, Driver, Tenant, User};
use App\Models\Scopes\TenantScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Hash, Storage};

DB::beginTransaction();
$ok = 0; $falhas = [];
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas[] = $nome; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$erro = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
try {
    Storage::fake('local');
    $tenant = Tenant::query()->where('slug', 'vaide55')->firstOrFail();
    app()->instance('tenant', $tenant);
    $city = City::query()->withoutGlobalScopes()->create(['id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant->id, 'name' => 'Cidade Teste Conta', 'state' => 'RS', 'active' => true, 'driver_signup_enabled' => true, 'departure_lat' => -29.23, 'departure_lng' => -51.87, 'base_fare' => 12, 'price_per_km' => 0.9, 'price_per_min' => 0.5, 'min_fare' => 8]);
    $fone = '51966665555';
    $dados = ['name' => 'Motorista Teste', 'phone' => $fone, 'password' => 'senha-um-123', 'city_id' => $city->id, 'cnh_number' => '123', 'cnh_expiry' => now()->addYear()->toDateString(), 'vehicle_plate' => 'ABC1D23'];
    $cnh = fn () => UploadedFile::fake()->create('cnh.pdf', 10, 'application/pdf');
    $self = app(DriverSelfRegistrationService::class);

    $user = $self->register($dados, $cnh(), 'vaide55');
    $check('cadastro novo cria usuario e motorista', $user->driver !== null && ! $user->semCadastroDeMotorista());
    $check('telefone ja cadastrado continua recusado', str_contains($erro(fn () => $self->register($dados, $cnh(), 'vaide55')), 'Já existe um cadastro'));

    Driver::withoutGlobalScopes()->whereKey($user->id)->first()->delete();
    $check('excluir o motorista deixa a conta sem cadastro', $user->fresh()->semCadastroDeMotorista());

    $de_novo = $self->register(['password' => 'senha-dois-456', 'name' => 'Motorista De Novo'] + $dados, $cnh(), 'vaide55');
    $check('cadastra de novo reaproveitando a mesma conta', $de_novo->id === $user->id && $de_novo->driver?->registration_source === 'app');
    $check('senha nova vale e fica aguardando aprovacao', Hash::check('senha-dois-456', $de_novo->password) && $de_novo->status === 'pending' && $de_novo->name === 'Motorista De Novo');
    $check('veiculo recriado', $de_novo->driver->vehicles->count() === 1);

    $admin = ['city_id' => $city->id, 'user_name' => 'Pelo Painel', 'user_phone' => $fone];
    $check('painel recusa com aviso (sem erro 500) se o motorista existe', str_contains($erro(fn () => app(DriverAdminService::class)->createFromAdmin($admin)), 'Já existe um motorista'));
    Driver::withoutGlobalScopes()->whereKey($user->id)->first()->delete();
    $d = app(DriverAdminService::class)->createFromAdmin($admin);
    $check('painel recria motorista excluido', $d->user_id === $user->id && $d->registration_source === 'admin');

    Driver::withoutGlobalScopes()->whereKey($user->id)->first()->delete();
    $user->fresh()->update(['status' => 'blocked']);
    $check('conta bloqueada nao volta pelo cadastro', str_contains($erro(fn () => $self->register($dados, $cnh(), 'vaide55')), 'bloqueada'));
} catch (Throwable $e) {
    $falhas[] = 'excecao: '.$e->getMessage();
    echo "  EXCECAO ".$e->getMessage()." @".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nCONTA MOTORISTA: $ok ok, ".count($falhas)." falhas\n";
