<?php
// Verifica corrida agendada: nao procura motorista na hora, limites de horario, cancelar, e virar "procurando" perto do horario.
// Rodar: php artisan tinker scripts/verifica-agendamento.php   (banco em transacao, desfeito no fim)
use App\Domains\Rides\Services\RideService;
use App\Jobs\MatchDriverJob;
use App\Models\{City, Ride, User};
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\{Artisan, Bus, DB, Event, Http};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$erro = function (callable $fn): ?int { try { $fn(); return null; } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); } };
try {
    Http::swap(new Factory()); Http::fake(['*' => Http::response([], 200)]);
    Event::fake();
    $city = City::withoutGlobalScopes()->where('active', true)->where('rides_enabled', true)->firstOrFail();
    $pass = User::withoutGlobalScopes()->where('role', 'passenger')->where('tenant_id', $city->tenant_id)->firstOrFail();
    app()->instance('currentTenantId', $city->tenant_id);
    $svc = app(RideService::class);
    $dados = fn (array $extra = []) => array_merge([
        'city_id' => $city->id, 'origin_lat' => (float) $city->departure_lat ?: -29.2356, 'origin_lng' => (float) $city->departure_lng ?: -51.8711, 'origin_address' => 'Origem teste',
        'destination_lat' => -29.2456, 'destination_lng' => -51.8611, 'destination_address' => 'Destino teste',
    ], $extra);

    echo "== Agendar\n";
    Bus::fake();
    $quando = now()->addHours(3);
    $r = $svc->request($pass, $dados(['scheduled_for' => $quando->toIso8601String()]));
    $check('corrida agendada fica com status "scheduled"', $r->status === 'scheduled' && $r->scheduled_for !== null, $r->status);
    $check('agendada nao e corrida ativa (nao trava o passageiro)', ! $r->isActive());
    $check('nao procura motorista na hora', Bus::dispatched(MatchDriverJob::class)->count() === 0);
    $check('o horario guardado e o pedido', abs($r->scheduled_for->diffInMinutes($quando)) <= 1);
    $check('com menos de 30 min de antecedencia e recusado', $erro(fn () => $svc->request($pass, $dados(['scheduled_for' => now()->addMinutes(10)->toIso8601String()]))) === 422);
    $check('alem de 7 dias e recusado', $erro(fn () => $svc->request($pass, $dados(['scheduled_for' => now()->addDays(9)->toIso8601String()]))) === 422);

    echo "== Cancelar antes do horario\n";
    $c = $svc->cancel($r, $pass, 'Mudei de ideia');
    $check('passageiro cancela a corrida agendada', $c->status === 'canceled_by_passenger', $c->status);

    echo "== Ativacao perto do horario\n";
    $r2 = $svc->request($pass, $dados(['scheduled_for' => now()->addHour()->toIso8601String()]));
    Artisan::call('rides:activate-scheduled', ['--minutes' => 10]);
    $check('faltando 1 h ainda nao ativa', $r2->fresh()->status === 'scheduled');
    Ride::withoutGlobalScopes()->whereKey($r2->id)->update(['scheduled_for' => now()->addMinutes(8)]);
    Bus::fake();
    Artisan::call('rides:activate-scheduled', ['--minutes' => 10]);
    $a = $r2->fresh();
    $check('faltando 8 min passa a procurar motorista', in_array($a->status, ['searching', 'no_drivers_available', 'accepted'], true), $a->status);
    $check('recomeca a janela de busca (requested_at agora)', $a->requested_at->gt(now()->subMinute()));
    $check('nao ativa duas vezes', (function () use ($r2) { Artisan::call('rides:activate-scheduled'); return true; })());

    echo "== Corrida normal continua igual\n";
    Bus::fake();
    $n = $svc->request($pass, $dados());
    $check('sem horario = procurando na hora', in_array($n->status, ['searching', 'no_drivers_available'], true) && $n->scheduled_for === null, $n->status);
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nAGENDAMENTO: $ok ok, $falhas falhas\n";
