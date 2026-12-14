<?php
// Verifica o limite de chamada: distancia maxima ate o embarque e area da cidade.
// Rodar: php artisan tinker scripts/verifica-zona.php   (dentro de transacao, desfeito no fim)
use App\Domains\Drivers\Services\DriverLocationService;
use App\Domains\Rides\Services\RideOfferService;
use App\Jobs\MatchDriverJob;
use App\Models\City;
use App\Models\Ride;
use Illuminate\Support\Facades\{Cache, DB, Event, Queue};

config(['rides.simultaneous_offers' => 3]);
DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond) use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome\n"; }
};
try {
    Queue::fake();
    Event::fake();
    $base = Ride::withoutGlobalScopes()->firstOrFail();
    $cidade = City::withoutGlobalScopes()->findOrFail($base->city_id);
    $ajustar = fn (array $v) => City::withoutGlobalScopes()->whereKey($cidade->id)->update($v);
    $ajustar(['departure_lat' => -29.2356, 'departure_lng' => -51.8711, 'offer_max_km' => 5, 'zone_radius_km' => null]);
    $loc = new class extends DriverLocationService {
        public array $lista = [];
        public function findNearby(string $cityId, float $lat, float $lng, float $radiusKm = 50, int $limit = 20, ?string $tenantId = null): array
        {
            return array_map(fn ($d) => ['driver' => (object) ['user_id' => $d[0], 'current_lat' => $d[2] ?? -29.2356, 'current_lng' => $d[3] ?? -51.8711], 'distance_km' => $d[1]], $this->lista);
        }
    };
    $chamados = function (array $lista) use ($base, $loc) {
        $r = $base->replicate();
        $r->forceFill(['status' => 'searching', 'driver_id' => null, 'requested_at' => now()]);
        $r->save();
        MatchDriverJob::resetState($r->id);
        $loc->lista = $lista;
        (new MatchDriverJob($r->id, 0))->handle($loc, app(RideOfferService::class));
        $c = (array) Cache::get("ride:{$r->id}:current_offer", []);
        sort($c);
        return $c;
    };

    $check('so o motorista perto e chamado (o de 10 km fica de fora)', $chamados([['ENCANTADO', 1.2], ['ARROIO', 10.4]]) === ['ENCANTADO']);
    $check('so o motorista longe online: ninguem recebe', $chamados([['ARROIO', 10.4]]) === []);
    $check('acima da distancia maxima nao recebe', $chamados([['X', 5.1]]) === []);
    $check('no limite recebe', $chamados([['X', 5.0]]) === ['X']);

    $ajustar(['offer_max_km' => null]);
    $check('sem limite configurado volta a chamar o de longe', $chamados([['ARROIO', 10.4]]) === ['ARROIO']);

    $ajustar(['zone_radius_km' => 6]);
    $check('fora da area da cidade nao recebe, mesmo perto do embarque', $chamados([['FORA', 1.0, -29.3300, -51.9440]]) === []);
    $check('dentro da area recebe', $chamados([['DENTRO', 1.0, -29.2400, -51.8700]]) === ['DENTRO']);
} catch (Throwable $e) {
    $falhas++;
    echo "  EXCECAO ".$e->getMessage()." @".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nZONA: $ok ok, $falhas falhas\n";
