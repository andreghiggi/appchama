<?php

namespace App\Domains\Drivers\Services;

use App\Domains\Rides\Services\RideChainService;
use App\Events\DriverLocationUpdated;
use App\Models\Driver;
use App\Models\Ride;
use App\Models\RideLocation;
use Illuminate\Support\Facades\Redis;

class DriverLocationService
{
    private const LAST_SEEN_TTL = 300;

    public const GEO_ALL = 'geo:all';

    public function update(Driver $driver, float $lat, float $lng): void
    {
        $cityId = $driver->city_id;
        $driverId = $driver->user_id;

        Redis::geoadd("geo:city:{$cityId}", $lng, $lat, $driverId);
        // Índice único do estado todo: a busca não depende da cidade de cadastro do motorista
        // (corrida em Muçum chama quem está em Muçum, mesmo cadastrado em Encantado).
        Redis::geoadd(self::GEO_ALL, $lng, $lat, $driverId);
        Redis::setex("driver:{$driverId}:last_seen", self::LAST_SEEN_TTL, now()->timestamp);

        $driver->update([
            'current_lat' => $lat,
            'current_lng' => $lng,
            'last_location_at' => now(),
        ]);

        // com corrida encadeada há duas ativas: ambos os passageiros acompanham o motorista, mas só a que está em andamento grava o trajeto
        $activeRides = Ride::query()
            ->where('driver_id', $driverId)
            ->whereIn('status', ['accepted', 'driver_arrived', 'in_progress'])
            ->get();

        foreach ($activeRides as $activeRide) {
            if ($activeRide->status === 'in_progress' || $activeRides->count() === 1) {
                $this->maybeSnapshot($driverId, $activeRide, $lat, $lng);
            }
            event(new DriverLocationUpdated($activeRide, $lat, $lng));
        }
    }

    public function findNearby(string $cityId, float $lat, float $lng, float $radiusKm = 50, int $limit = 20, ?string $tenantId = null): array
    {
        $results = Redis::georadius(
            self::GEO_ALL,
            $lng,
            $lat,
            $radiusKm,
            'km',
            ['WITHDIST', 'ASC', 'COUNT' => max($limit, 50)]
        );

        $drivers = [];
        $seen = [];

        foreach ($results as $result) {
            $driverId = is_array($result) ? $result[0] : $result;
            $distance = is_array($result) ? (float) $result[1] : 0;

            if (! $this->isDriverAvailable($driverId)) {
                continue;
            }

            $driver = Driver::query()->with('user')->find($driverId);

            if (! $driver || ! $driver->canReceiveRides() || ! $this->temSinalRecente($driver)) {
                continue;
            }

            // o índice é do estado todo e de todas as marcas: só entra motorista da mesma marca da corrida
            if ($tenantId !== null && (string) $driver->tenant_id !== $tenantId) {
                continue;
            }

            $seen[$driverId] = true;
            $drivers[] = [
                'driver' => $driver,
                'distance_km' => $distance,
            ];
        }

        if (count($drivers) < $limit) {
            $fallback = Driver::query()
                ->with('user')
                ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
                ->whereNotNull('current_lat')
                ->whereNotNull('current_lng')
                ->where('online', true)
                ->where('background_check_status', 'approved')
                ->whereNotIn('subscription_status', ['suspended', 'overdue'])
                ->whereNotIn('user_id', array_keys($seen))
                ->limit(100)
                ->get();

            foreach ($fallback as $driver) {
                if (! $driver->canReceiveRides() || ! $this->temSinalRecente($driver)) {
                    continue;
                }

                // motorista ocupado não recebe oferta por aqui (só pela regra da corrida encadeada)
                if (Redis::get("driver:{$driver->user_id}:status") === 'busy') {
                    continue;
                }

                $dist = $this->distanceKm($lat, $lng, (float) $driver->current_lat, (float) $driver->current_lng);
                if ($dist > $radiusKm) {
                    continue;
                }

                $drivers[] = [
                    'driver' => $driver,
                    'distance_km' => $dist,
                ];
            }
        }

        // Motoristas com passageiro no carro que já fizeram 20% do trajeto entram no fim da fila (livres vêm primeiro).
        $conhecidos = array_map(fn (array $d) => $d['driver']->user_id, $drivers);
        foreach (app(RideChainService::class)->candidatesFor($cityId, $lat, $lng) as $c) {
            if (! in_array($c['driver']->user_id, $conhecidos, true)) {
                $drivers[] = $c;
            }
        }

        return $drivers;
    }

    /** O app do motorista avisa que está aberto (consulta de ofertas a cada 1,5 s com a tela aberta). */
    public static function marcarVivo(string $driverId): void
    {
        Redis::setex("driver:{$driverId}:vivo", max(30, (int) config('rides.sinal_max_segundos', 120)), now()->timestamp);
    }

    /**
     * "Online" no banco não basta: motorista que fechou o app sem ficar offline (ou ficou sem rede) virava fantasma,
     * ocupava uma das vagas da oferta simultânea e a corrida esperava 45 s por ninguém. Só entra quem mandou
     * localização ou consultou ofertas nos últimos rides.sinal_max_segundos.
     */
    private function temSinalRecente(Driver $driver): bool
    {
        $max = (int) config('rides.sinal_max_segundos', 120);
        if ($max <= 0) {
            return true;
        }
        if ($driver->last_location_at && $driver->last_location_at->gt(now()->subSeconds($max))) {
            return true;
        }

        return (bool) Redis::exists("driver:{$driver->user_id}:vivo");
    }

    private function isDriverAvailable(string $driverId): bool
    {
        if (Redis::get("driver:{$driverId}:status") === 'busy') {
            return false;
        }

        if (Redis::exists("driver:{$driverId}:last_seen")) {
            return true;
        }

        $driver = Driver::query()->find($driverId);

        if ($driver?->online) {
            Redis::setex("driver:{$driverId}:last_seen", self::LAST_SEEN_TTL, now()->timestamp);

            return true;
        }

        return false;
    }

    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return round($earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2);
    }

    public function setStatus(string $driverId, string $status): void
    {
        Redis::set("driver:{$driverId}:status", $status);
    }

    public function goOnline(Driver $driver, ?float $lat = null, ?float $lng = null): void
    {
        if ($driver->background_check_status !== 'approved') {
            abort(422, 'Motorista aguardando aprovação.');
        }

        if (in_array($driver->subscription_status, ['suspended', 'overdue'], true)) {
            abort(422, 'Mensalidade em atraso. Regularize para ficar online.');
        }

        $driver->update(['online' => true]);

        $hasActiveRide = Ride::query()
            ->where('driver_id', $driver->user_id)
            ->whereIn('status', ['accepted', 'driver_arrived', 'in_progress'])
            ->exists();

        // Evita dessincronizar o status "ocupado" no Redis com uma corrida
        // ainda aberta no banco quando o motorista reabre o app (ex: após queda de conexão).
        $this->setStatus($driver->user_id, $hasActiveRide ? 'busy' : 'available');

        [$lat, $lng] = $this->resolveCoordinates($driver, $lat, $lng);
        $this->update($driver, $lat, $lng);
    }

    /**
     * Garante coordenadas ao ficar online mesmo sem GPS no app (usa última posição ou partida da cidade).
     *
     * @return array{0: float, 1: float}
     */
    private function resolveCoordinates(Driver $driver, ?float $lat, ?float $lng): array
    {
        if ($lat !== null && $lng !== null) {
            return [$lat, $lng];
        }

        if ($driver->current_lat !== null && $driver->current_lng !== null) {
            return [(float) $driver->current_lat, (float) $driver->current_lng];
        }

        if ($driver->departure_lat !== null && $driver->departure_lng !== null) {
            return [(float) $driver->departure_lat, (float) $driver->departure_lng];
        }

        $driver->loadMissing('city');

        if ($driver->city?->departure_lat !== null && $driver->city?->departure_lng !== null) {
            return [(float) $driver->city->departure_lat, (float) $driver->city->departure_lng];
        }

        abort(422, 'Informe sua localização para ficar online.');
    }

    public function goOffline(Driver $driver): void
    {
        $driver->update(['online' => false]);
        Redis::del("driver:{$driver->user_id}:status");
        Redis::zrem("geo:city:{$driver->city_id}", $driver->user_id);
        Redis::zrem(self::GEO_ALL, $driver->user_id);
    }

    private function maybeSnapshot(string $driverId, Ride $ride, float $lat, float $lng): void
    {
        $key = "driver:{$driverId}:last_snapshot";
        $last = Redis::get($key);

        if ($last && (now()->timestamp - (int) $last) < 30) {
            return;
        }

        RideLocation::query()->create([
            'ride_id' => $ride->id,
            'lat' => $lat,
            'lng' => $lng,
            'recorded_at' => now(),
        ]);

        Redis::setex($key, 30, now()->timestamp);
    }
}
