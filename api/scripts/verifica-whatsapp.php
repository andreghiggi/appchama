<?php
// Verifica o codigo de acesso por WhatsApp com SMS de reserva (as chamadas aos fornecedores sao simuladas, nada e enviado de verdade).
// Rodar: php artisan tinker scripts/verifica-whatsapp.php   (dentro de transacao, desfeito no fim)
use App\Domains\Auth\Services\OtpService;
use App\Models\{OtpCode, Tenant};
use Illuminate\Support\Facades\{DB, Http};

DB::beginTransaction();
$ok = 0; $falhas = [];
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas[] = $nome; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$fake = function (array $respostas) { Http::swap(new \Illuminate\Http\Client\Factory); Http::fake($respostas); };
$chamadas = function () { $l = []; Http::assertSent(function ($r) use (&$l) { $l[] = $r; return true; }); return $l; };
try {
    $tenant = Tenant::query()->where('slug', 'vaide55')->firstOrFail();
    $svc = app(OtpService::class);
    config(['services.otp.test_accounts' => '51900000001:500001']);
    config(['services.sms.provider' => 'smsmais', 'services.sms.smsmais' => ['token' => 'tok-sms', 'url' => 'https://smsmais.com']]);
    config(['services.whatsapp.meta' => ['token' => 'tok-meta', 'phone_id' => '1234567890', 'template' => 'codigo_login', 'lang' => 'pt_BR', 'api_version' => 'v21.0']]);
    $codigoDe = fn (string $fone) => OtpCode::query()->where('tenant_id', $tenant->id)->where('phone', $fone)->latest()->value('code');

    echo "== WhatsApp desligado (padrao): so SMS\n";
    config(['services.whatsapp.provider' => 'log']);
    $fake(['smsmais.com/*' => Http::response(['sucesso' => true], 200), 'graph.facebook.com/*' => Http::response([], 200)]);
    $svc->send('51988887777', 'vaide55');
    $l = $chamadas();
    $check('desligado: so o SMS sai (1 chamada, smsmais)', count($l) === 1 && str_contains($l[0]->url(), 'smsmais.com'));

    echo "== WhatsApp ligado (Meta): sai pelo WhatsApp e nao gasta SMS\n";
    config(['services.whatsapp.provider' => 'meta']);
    $fake(['smsmais.com/*' => Http::response(['sucesso' => true], 200), 'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);
    $svc->send('51988887777', 'vaide55');
    $l = $chamadas(); $cod = $codigoDe('51988887777');
    $r = $l[0] ?? null;
    $check('1 chamada so, para a API da Meta (sem SMS)', count($l) === 1 && $r && str_contains($r->url(), 'graph.facebook.com/v21.0/1234567890/messages'), array_map(fn ($x) => $x->url(), $l));
    $check('usa o token da Meta (Bearer)', ($r->header('Authorization')[0] ?? '') === 'Bearer tok-meta');
    $check('destino com 55 e so digitos', ($r['to'] ?? '') === '5551988887777');
    $check('modelo codigo_login em pt_BR com o codigo no corpo e no botao', ($r['template']['name'] ?? '') === 'codigo_login' && ($r['template']['language']['code'] ?? '') === 'pt_BR'
        && ($r['template']['components'][0]['parameters'][0]['text'] ?? '') === $cod && ($r['template']['components'][1]['parameters'][0]['text'] ?? '') === $cod, $r?->data());

    echo "== WhatsApp falha: cai para o SMS\n";
    $fake(['smsmais.com/*' => Http::response(['sucesso' => true], 200), 'graph.facebook.com/*' => Http::response(['error' => ['message' => 'recipient not allowed']], 400)]);
    $svc->send('51977776666', 'vaide55');
    $l = $chamadas(); $cod2 = $codigoDe('51977776666');
    $check('2 chamadas: WhatsApp recusou, SMS enviou', count($l) === 2 && str_contains($l[0]->url(), 'graph.facebook.com') && str_contains($l[1]->url(), 'smsmais.com'));
    $check('o SMS leva o mesmo codigo', str_contains((string) ($l[1]['message'] ?? ''), (string) $cod2) && $cod2 !== null);

    echo "== Os dois falham: erro claro e nenhum codigo fica valendo\n";
    $fake(['smsmais.com/*' => Http::response(['sucesso' => false], 500), 'graph.facebook.com/*' => Http::response([], 500)]);
    $erro = null;
    try { $svc->send('51966665555', 'vaide55'); } catch (\Throwable $e) { $erro = $e; }
    $check('503 com aviso simples', $erro instanceof \Symfony\Component\HttpKernel\Exception\HttpException && $erro->getStatusCode() === 503, $erro?->getMessage());
    $check('nenhum codigo valido sobra', OtpCode::query()->where('phone', '51966665555')->count() === 0);

    echo "== Sem SMS ligado, so WhatsApp: se ele falha, avisa\n";
    config(['services.sms.provider' => 'log']);
    $fake(['graph.facebook.com/*' => Http::response([], 500)]);
    $erro = null;
    try { $svc->send('51955554444', 'vaide55'); } catch (\Throwable $e) { $erro = $e; }
    $check('so WhatsApp e falhou: 503 e sem codigo sobrando', $erro instanceof \Symfony\Component\HttpKernel\Exception\HttpException && $erro->getStatusCode() === 503 && OtpCode::query()->where('phone', '51955554444')->count() === 0);
    config(['services.sms.provider' => 'smsmais']);

    echo "== Conta de teste nunca envia\n";
    $fake(['*' => Http::response([], 200)]);
    $svc->send('51900000001', 'vaide55');
    Http::assertNothingSent();
    $check('conta de teste: codigo fixo e nada enviado', $codigoDe('51900000001') === '500001');

    echo "== Twilio WhatsApp\n";
    config(['services.whatsapp.provider' => 'twilio',
        'services.sms.twilio' => ['account_sid' => 'ACteste', 'auth_token' => 'tok', 'from' => null, 'messaging_service_sid' => null],
        'services.whatsapp.twilio' => ['from' => '+14155238886', 'content_sid' => 'HX123']]);
    $fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201), 'smsmais.com/*' => Http::response(['sucesso' => true], 200)]);
    $svc->send('51944443333', 'vaide55');
    $l = $chamadas(); $cod3 = $codigoDe('51944443333'); $r = $l[0] ?? null;
    $check('Twilio: whatsapp:+55 no destino, remetente whatsapp:, modelo e codigo na variavel 1', count($l) === 1 && $r
        && ($r['To'] ?? '') === 'whatsapp:+5551944443333' && ($r['From'] ?? '') === 'whatsapp:+14155238886' && ($r['ContentSid'] ?? '') === 'HX123'
        && json_decode((string) ($r['ContentVariables'] ?? ''), true) === ['1' => $cod3], $r?->data());
} catch (Throwable $e) {
    $falhas[] = 'excecao: '.$e->getMessage().' @'.basename($e->getFile()).':'.$e->getLine();
    echo "  EXCECAO ".$e->getMessage()." @".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nWHATSAPP: $ok ok, ".count($falhas)." falhas\n";
