<?php
// Verifica a oferta simultanea: a corrida toca para os N motoristas mais perto ao mesmo tempo; quem aceitar primeiro leva e some para os outros.
// Rodar: php artisan tinker scripts/verifica-ofertas-simultaneas.php   (dentro de transacao, desfeito no fim)
use App\Domains\Drivers\Services\DriverLocationService;
use App\Domains\Rides\Services\RideOfferService;
use App\Events\RideOfferReceived;
use App\Jobs\MatchDriverJob;
use App\Models\Ride;
use Illuminate\Support\Facades\{Cache, DB, Event, Queue};

DB::beginTransaction();
$ok = 0; $falhas = [];
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas[] = $nome; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
try {
    Queue::fake();
    Event::fake([RideOfferReceived::class]);
    $base = Ride::withoutGlobalScopes()->firstOrFail();
    $nova = function () use ($base) {
        $r = $base->replicate();
        $r->forceFill(['status' => 'searching', 'driver_id' => null, 'requested_at' => now()]);
        $r->save();
        MatchDriverJob::resetState($r->id);
        app(RideOfferService::class)->clearDeclined($r->id);
        return $r;
    };
    $loc = new class extends DriverLocationService {
        public array $lista = [];
        public function findNearby(string $cityId, float $lat, float $lng, float $radiusKm = 50, int $limit = 20, ?string $tenantId = null): array
        {
            return array_map(fn ($d) => ['driver' => (object) ['user_id' => $d[0]], 'distance_km' => $d[1]], $this->lista);
        }
    };
    $ofertas = app(RideOfferService::class);
    $rodar = function (Ride $r) use ($loc, $ofertas) {
        $seq = (int) Cache::get("ride:{$r->id}:offer_seq", 0);
        (new MatchDriverJob($r->id, $seq))->handle($loc, $ofertas);
        return (array) Cache::get("ride:{$r->id}:current_offer", []);
    };
    $pend = fn (string $d) => Cache::has("driver:{$d}:pending_offer");
    $lista = [['E', 4.1], ['A', 0.8], ['C', 1.9], ['B', 1.2], ['D', 3.3], ['LONGE', 80.0]]; // fora de ordem de proposito

    echo "== Padrao: 3 motoristas ao mesmo tempo\n";
    $check('configuracao padrao = 3 ofertas simultaneas', (int) config('rides.simultaneous_offers') === 3);
    $r = $nova();
    $loc->lista = $lista;
    $atual = $rodar($r);
    $check('a corrida toca para os 3 mais perto (A, B, C)', $atual === ['A', 'B', 'C'], $atual);
    $check('cada um tem a oferta na tela', $pend('A') && $pend('B') && $pend('C'));
    $check('quem ficou de fora nao recebe (D, E, longe)', ! $pend('D') && ! $pend('E') && ! $pend('LONGE'));
    $check('3 avisos enviados (um por motorista)', Event::dispatched(RideOfferReceived::class)->count() === 3);

    echo "== Recusa de um nao derruba os outros\n";
    $ofertas->clearPending('A'); $ofertas->markDeclined($r->id, 'A');
    $check('A recusou: B e C continuam com a oferta viva', MatchDriverJob::motoristasComOfertaViva($r->id, 'A') === ['B', 'C']);
    $ofertas->clearPending('B'); $ofertas->markDeclined($r->id, 'B');
    $check('B recusou: so C continua', MatchDriverJob::motoristasComOfertaViva($r->id, 'B') === ['C']);
    $ofertas->clearPending('C'); $ofertas->markDeclined($r->id, 'C');
    $check('C recusou: ninguem com oferta viva (hora de procurar mais gente)', MatchDriverJob::motoristasComOfertaViva($r->id, 'C') === []);
    $atual = $rodar($r);
    $check('proxima rodada chama D e E (quem recusou nao volta)', $atual === ['D', 'E'], $atual);

    echo "== Quem aceitar primeiro leva e a oferta some para os outros\n";
    $r2 = $nova();
    $loc->lista = $lista;
    $rodar($r2);
    $check('A, B e C estao com a oferta', $pend('A') && $pend('B') && $pend('C'));
    Ride::withoutGlobalScopes()->whereKey($r2->id)->update(['status' => 'accepted', 'driver_id' => null]);
    $ofertas->clearPending('B'); // B foi quem aceitou
    MatchDriverJob::liberarOfertas($r2->id, $ofertas);
    $check('depois do aceite, A e C deixam de ver a oferta', ! $pend('A') && ! $pend('C'));
    $check('a lista da rodada e zerada', Cache::get("ride:{$r2->id}:current_offer") === null);

    echo "== Oferta de corrida que ja foi aceita some sozinha da tela\n";
    $r3 = $nova();
    $loc->lista = $lista;
    $rodar($r3);
    Ride::withoutGlobalScopes()->whereKey($r3->id)->update(['status' => 'accepted']);
    $check('A (que nao aceitou) nao ve mais a corrida', $ofertas->getPendingOffer('A') === null);

    echo "== Poucos motoristas e configuracao\n";
    $r4 = $nova();
    $loc->lista = [['A', 1.0], ['LONGE', 90.0]];
    $check('so 1 motorista no raio: so ele recebe', $rodar($r4) === ['A']);
    config(['rides.simultaneous_offers' => 1]);
    $r5 = $nova();
    $loc->lista = $lista;
    $check('configurado para 1: volta a um de cada vez', $rodar($r5) === ['A']);
    config(['rides.simultaneous_offers' => 2]);
    $r6 = $nova();
    $check('configurado para 2: dois ao mesmo tempo', $rodar($r6) === ['A', 'B']);
    config(['rides.simultaneous_offers' => 3]);

    echo "== Ninguem no raio: continua pendente\n";
    $r7 = $nova();
    $loc->lista = [['LONGE', 80.0]];
    $check('motorista a 80 km nao recebe', $rodar($r7) === []);
    $check('a corrida segue pendente', Ride::withoutGlobalScopes()->find($r7->id)->status === 'searching');
} catch (Throwable $e) {
    $falhas[] = 'excecao: '.$e->getMessage().' @'.basename($e->getFile()).':'.$e->getLine();
    echo "  EXCECAO ".$e->getMessage()." @".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nOFERTAS SIMULTANEAS: $ok ok, ".count($falhas)." falhas\n";
