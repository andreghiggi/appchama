<?php
// Verifica chat da corrida, compartilhar viagem, SOS, recibo e contato de emergencia. Tudo em transacao, desfeito no fim.
// Rodar: php artisan tinker scripts/verifica-social-corrida.php
use App\Http\Controllers\Api\{ProfileController, RideSocialController};
use App\Http\Controllers\PublicRideController;
use App\Models\{Driver, Ride, RideMessage, SosAlert, User};
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Http};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$http = function (callable $c) { try { return [200, $c()]; } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { return [$e->getStatusCode(), $e->getMessage()]; } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) { return [404, 'nao encontrado']; } catch (\Illuminate\Validation\ValidationException $e) { return [422, $e->errors()]; } };
try {
    Http::swap(new Factory()); Http::fake(['*' => Http::response(['data' => []], 200)]);
    $driver = Driver::withoutGlobalScopes()->firstOrFail();
    $motorista = User::withoutGlobalScopes()->findOrFail($driver->user_id);
    $pass = User::withoutGlobalScopes()->where('role', 'passenger')->where('tenant_id', $motorista->tenant_id)->firstOrFail();
    $outro = User::withoutGlobalScopes()->where('role', 'passenger')->where('id', '!=', $pass->id)->first();
    app()->instance('currentTenantId', $motorista->tenant_id);
    $base = Ride::withoutGlobalScopes()->where('tenant_id', $motorista->tenant_id)->firstOrFail();
    $ride = $base->replicate();
    $ride->forceFill(['tenant_id' => $motorista->tenant_id, 'passenger_id' => $pass->id, 'driver_id' => $motorista->id, 'status' => 'in_progress', 'share_token' => null, 'completed_at' => null, 'final_fare' => 25, 'estimated_fare' => 25]);
    $ride->save();

    $ctl = app(RideSocialController::class);
    $req = fn (User $u, array $d = [], string $m = 'POST') => tap(Request::create('/x', $m, $d), fn ($r) => $r->setUserResolver(fn () => $u));

    echo "== Chat\n";
    $r = $ctl->sendMessage($req($pass, ['body' => 'Estou na porta azul']), $ride);
    $check('passageiro envia mensagem (201)', $r->getStatusCode() === 201 && $r->getData(true)['mine'] === true, $r->getData(true));
    $ctl->sendMessage($req($motorista, ['body' => 'Já estou chegando']), $ride);
    $lista = $ctl->messages($req($motorista, [], 'GET'), $ride)->getData(true)['data'];
    $check('motorista lê as duas mensagens, a primeira não é dele', count($lista) === 2 && $lista[0]['mine'] === false && $lista[1]['mine'] === true, $lista);
    $check('mensagem do passageiro fica como lida', RideMessage::withoutGlobalScopes()->where('ride_id', $ride->id)->where('sender_id', $pass->id)->whereNull('read_at')->count() === 0);
    if ($outro) {
        [$s] = $http(fn () => $ctl->sendMessage($req($outro, ['body' => 'oi']), $ride));
        $check('quem não é da corrida não escreve (404)', $s === 404);
        [$s] = $http(fn () => $ctl->messages($req($outro, [], 'GET'), $ride));
        $check('quem não é da corrida não lê (404)', $s === 404);
    }
    [$s] = $http(fn () => $ctl->sendMessage($req($pass, ['body' => '   ']), $ride));
    $check('mensagem vazia recusada', $s === 422);
    [$s] = $http(fn () => $ctl->sendMessage($req($pass, ['body' => str_repeat('a', 501)]), $ride));
    $check('mensagem gigante recusada', $s === 422);
    $antiga = $ride->replicate(); $antiga->forceFill(['status' => 'completed', 'completed_at' => now()->subHours(3)])->save();
    [$s] = $http(fn () => $ctl->sendMessage($req($pass, ['body' => 'oi']), $antiga));
    $check('chat fecha 1 hora depois do fim da corrida', $s === 422);

    echo "== Compartilhar viagem\n";
    $u1 = $ctl->share($req($pass), $ride)->getData(true)['url'];
    $u2 = $ctl->share($req($pass), $ride)->getData(true)['url'];
    $check('gera link e repete o mesmo link', str_contains($u1, '/t/') && $u1 === $u2, [$u1, $u2]);
    $token = $ride->fresh()->share_token;
    $pub = app(PublicRideController::class);
    $d = $pub->trackJson($token)->getData(true);
    $check('página aberta mostra status e primeiro nome (sem sobrenome nem telefone)', $d['status'] === 'in_progress' && ! str_contains(json_encode($d), (string) $pass->phone) && ! str_contains($d['passageiro'], ' '), $d);
    $html = $pub->track($token)->getContent();
    $check('página HTML abre com o status', str_contains($html, 'Viagem em andamento'));
    [$s] = $http(fn () => $pub->trackJson('token-que-nao-existe'));
    $check('token inválido dá 404', $s === 404);

    echo "== SOS\n";
    $pass->forceFill(['emergency_name' => 'Maria', 'emergency_phone' => '5551999990000'])->save();
    $r = $ctl->sos($req($pass, ['lat' => -29.23, 'lng' => -51.87]), $ride)->getData(true);
    $check('SOS registra o pedido e devolve link e contato', SosAlert::withoutGlobalScopes()->where('ride_id', $ride->id)->count() === 1 && $r['emergency_phone'] === '5551999990000' && str_contains($r['url'], '/t/'), $r);
    if ($outro) {
        [$s] = $http(fn () => $ctl->sos($req($outro, []), $ride));
        $check('SOS de quem não é da corrida dá 404', $s === 404);
    }

    echo "== Recibo\n";
    [$s] = $http(fn () => $ctl->receiptLink($req($pass), $ride));
    $check('recibo só depois de terminar (422)', $s === 422);
    $ride->forceFill(['status' => 'completed', 'completed_at' => now(), 'payment_method' => 'direct_driver', 'direct_method' => 'cash'])->save();
    $url = $ctl->receiptLink($req($pass), $ride)->getData(true)['url'];
    $check('link do recibo é assinado e expira', str_contains($url, 'signature=') && str_contains($url, 'expires='), $url);
    $html = $pub->receipt($ride->id)->getContent();
    $check('recibo mostra valor e forma de pagamento', str_contains($html, '25,00') && str_contains($html, 'Dinheiro'));

    echo "== Contato de emergência no perfil\n";
    $pc = app(ProfileController::class);
    $pc->update($req($pass, ['emergency_name' => 'Joana', 'emergency_phone' => '5551988887777'], 'PUT'), app(\App\Domains\Payments\Services\AsaasCustomerService::class));
    $check('perfil grava o contato', $pass->fresh()->emergency_phone === '5551988887777' && $pass->fresh()->emergency_name === 'Joana');
    [$s] = $http(fn () => $pc->update($req($pass, ['emergency_phone' => 'abc'], 'PUT'), app(\App\Domains\Payments\Services\AsaasCustomerService::class)));
    $check('telefone inválido recusado', $s === 422);
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nSOCIAL DA CORRIDA: $ok ok, $falhas falhas\n";
