<?php
// Verifica o raio progressivo da busca de motorista: comeca em 2 km, amplia 1 km por vez e a corrida fica pendente ate o passageiro cancelar.
// Rodar: php artisan tinker scripts/verifica-raio-progressivo.php   (dentro de transacao, desfeito no fim)
use App\Domains\Drivers\Services\DriverLocationService;
use App\Domains\Rides\Services\RideOfferService;
use App\Jobs\MatchDriverJob;
use App\Models\Ride;
use Illuminate\Support\Facades\{Cache, DB, Event, Queue};

config(['rides.simultaneous_offers' => 1]); // este script verifica o raio, um motorista por vez
DB::beginTransaction();
$ok = 0; $falhas = [];
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas[] = $nome; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
try {
    Queue::fake();
    Event::fake();
    $base = Ride::withoutGlobalScopes()->firstOrFail();
    $nova = function () use ($base) {
        $r = $base->replicate();
        $r->forceFill(['status' => 'searching', 'driver_id' => null, 'requested_at' => now()]);
        $r->save();
        MatchDriverJob::resetState($r->id);
        app(RideOfferService::class)->clearDeclined($r->id);
        return $r;
    };
    // motoristas simulados a distancias conhecidas da origem
    $loc = new class extends DriverLocationService {
        public array $lista = [];
        public ?float $raioPedido = null;
        public function findNearby(string $cityId, float $lat, float $lng, float $radiusKm = 50, int $limit = 20, ?string $tenantId = null): array
        {
            $this->raioPedido = $radiusKm;
            return array_map(fn ($d) => ['driver' => (object) ['user_id' => $d[0]], 'distance_km' => $d[1]], $this->lista);
        }
    };
    $ofertas = app(RideOfferService::class);
    $rodar = function (Ride $r) use ($loc, $ofertas) {
        $seq = (int) Cache::get("ride:{$r->id}:offer_seq", 0);
        (new MatchDriverJob($r->id, $seq))->handle($loc, $ofertas);
        $c = Cache::get("ride:{$r->id}:current_offer");
        return is_array($c) ? ($c[0] ?? null) : $c;
    };

    echo "== Raio cresce de 1 em 1 km a partir de 2 km\n";
    $r = $nova();
    $loc->lista = [['C', 3.4], ['A', 1.5], ['B', 2.6]]; // fora de ordem de proposito
    $check('1a oferta vai ao mais perto (A, 1,5 km)', $rodar($r) === 'A');
    $check('busca olha ate o limite de '.MatchDriverJob::MAX_RADIUS_KM.' km', $loc->raioPedido === (float) MatchDriverJob::MAX_RADIUS_KM || $loc->raioPedido == MatchDriverJob::MAX_RADIUS_KM);
    $check('sem aceite, 2a oferta amplia para 3 km e chama B (2,6 km)', $rodar($r) === 'B');
    $check('sem aceite, 3a oferta amplia para 4 km e chama C (3,4 km)', $rodar($r) === 'C');
    $check('corrida segue procurando (nao desiste)', Ride::withoutGlobalScopes()->find($r->id)->status === 'searching');
    $check('esgotou todos: recomeca pelo mais perto (A)', $rodar($r) === 'A');
    $check('continua pendente depois de varias rodadas', Ride::withoutGlobalScopes()->find($r->id)->status === 'searching');

    echo "== Ninguem no raio: segue pendente, sem 'sem motoristas'\n";
    $r2 = $nova();
    $loc->lista = [['LONGE', 80.0]];
    $check('motorista a 80 km nao recebe oferta', $rodar($r2) === null);
    $loc->lista = [];
    $check('sem motoristas nenhum: nao oferece a ninguem', $rodar($r2) === null);
    $check('e a corrida continua pendente (nao vira no_drivers_available)', Ride::withoutGlobalScopes()->find($r2->id)->status === 'searching');
    $loc->lista = [['PERTO', 4.2]];
    $check('quando aparece um motorista a 4,2 km ele e chamado', $rodar($r2) === 'PERTO');

    echo "== Quem recusou nao volta; passageiro cancelou encerra a busca\n";
    $r3 = $nova();
    $loc->lista = [['X', 1.0], ['Y', 1.8]];
    $ofertas->markDeclined($r3->id, 'X');
    $check('motorista que recusou e pulado', $rodar($r3) === 'Y');
    Ride::withoutGlobalScopes()->whereKey($r3->id)->update(['status' => 'canceled_by_passenger']);
    $check('corrida cancelada pelo passageiro nao oferece mais', $rodar($r3) === null);

    echo "== Rede de seguranca: corrida abandonada ha mais de 6 horas encerra\n";
    $r4 = $nova();
    Ride::withoutGlobalScopes()->whereKey($r4->id)->update(['requested_at' => now()->subHours(7)]);
    $loc->lista = [['A', 1.0]];
    $rodar($r4);
    $check('abandonada vira sem motoristas', Ride::withoutGlobalScopes()->find($r4->id)->status === 'no_drivers_available');
} catch (Throwable $e) {
    $falhas[] = 'excecao: '.$e->getMessage().' @'.basename($e->getFile()).':'.$e->getLine();
    echo "  EXCECAO ".$e->getMessage()." @".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nRAIO PROGRESSIVO: $ok ok, ".count($falhas)." falhas\n";
