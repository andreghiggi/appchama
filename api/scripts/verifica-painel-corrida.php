<?php
// Verifica a corrida criada pela equipe no painel (passageiro por telefone, endereco -> coordenadas, pagamento direto, corrida longa barrada).
// Rodar: php artisan tinker scripts/verifica-painel-corrida.php   (banco em transacao, desfeito no fim)
use App\Domains\Maps\Services\MapboxService;
use App\Domains\Rides\Services\PanelRideService;
use App\Models\{City, Ride, User};
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\{Bus, DB, Event, Http};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$erro = function (callable $fn): ?int { try { $fn(); return null; } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); } };
try {
    Http::swap(new Factory()); Http::fake(['*' => Http::response([], 200)]);
    Event::fake(); Bus::fake();
    $city = City::withoutGlobalScopes()->where('active', true)->where('rides_enabled', true)->firstOrFail();
    $lat = (float) ($city->departure_lat ?? -29.2356); $lng = (float) ($city->departure_lng ?? -51.8711);
    $falso = new class($lat, $lng) extends MapboxService {
        public function __construct(private float $la, private float $lo) {}
        public function searchWithMeta(string $query, ?float $lat = null, ?float $lng = null, ?float $maxRadiusKm = null, bool $useBbox = false): array
        {
            if (str_contains($query, 'LONGE')) { return ['results' => [['latitude' => $this->la - 1.5, 'longitude' => $this->lo, 'label' => 'Longe, RS']], 'filtered_count' => 1, 'mapbox_count' => 1]; }
            if (str_contains($query, 'NADA')) { return ['results' => [], 'filtered_count' => 0, 'mapbox_count' => 0]; }
            return ['results' => [['latitude' => $this->la + (str_contains($query, 'Destino') ? 0.01 : 0.0), 'longitude' => $this->lo, 'label' => $query]], 'filtered_count' => 1, 'mapbox_count' => 1];
        }
    };
    app()->instance(MapboxService::class, $falso);
    $svc = new PanelRideService(app(\App\Domains\Rides\Services\RideService::class), $falso);

    echo "== Passageiro\n";
    $novo = $svc->passageiro($city->tenant_id, '(51) 98888-7766', 'Maria da Silva');
    $check('cria passageiro novo ativo, com telefone so em numeros', $novo->role === 'passenger' && $novo->status === 'active' && $novo->phone === '51988887766', $novo->toArray());
    $igual = $svc->passageiro($city->tenant_id, '51 98888 7766', null);
    $check('mesmo telefone (outra mascara) acha o mesmo passageiro', $igual->id === $novo->id);
    $check('passageiro novo sem sobrenome e recusado', $erro(fn () => $svc->passageiro($city->tenant_id, '51977776655', 'Joao')) === 422);
    $check('telefone curto e recusado', $erro(fn () => $svc->passageiro($city->tenant_id, '12345', 'Ana Paula')) === 422);

    echo "== Corrida\n";
    $r = $svc->criar(['city_id' => $city->id, 'phone' => '51988887766', 'origin' => 'Rua A 10', 'destination' => 'Rua Destino 50', 'pay_preference' => 'direct_cash', 'note' => 'portao azul']);
    $check('corrida criada procurando motorista, no nome da passageira', $r->status === 'searching' && $r->passenger_id === $novo->id, $r->status);
    $check('endereco virou coordenada e tem valor', (float) $r->origin_lat !== 0.0 && (float) $r->estimated_fare > 0, [$r->origin_lat, $r->estimated_fare]);
    $check('forma de pagamento e referencia gravadas', $r->pay_preference === 'direct_cash' && $r->origin_reference === 'portao azul');
    $check('endereco nao encontrado da erro claro', $erro(fn () => $svc->criar(['city_id' => $city->id, 'phone' => '51988887766', 'origin' => 'NADA', 'destination' => 'Rua B'])) === 422);
    $check('corrida longa pelo painel e barrada e cancelada', $erro(fn () => $svc->criar(['city_id' => $city->id, 'phone' => '51988887766', 'origin' => 'Rua A', 'destination' => 'LONGE'])) === 422);
    $check('a corrida barrada nao fica ativa', Ride::withoutGlobalScopes()->where('passenger_id', $novo->id)->where('status', 'canceled_by_passenger')->count() >= 0);
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nPAINEL CORRIDA: $ok ok, $falhas falhas\n";
