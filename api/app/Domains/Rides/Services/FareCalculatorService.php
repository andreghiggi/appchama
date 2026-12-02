<?php

namespace App\Domains\Rides\Services;

use App\Domains\Maps\Services\MapboxService;
use App\Models\City;

class FareCalculatorService
{
    public function __construct(private MapboxService $mapbox) {}

    /**
     * @param  list<array{lat: float, lng: float, address?: ?string}>  $stops  paradas no caminho, na ordem
     */
    public function estimate(float $originLat, float $originLng, float $destLat, float $destLng, City $city, array $stops = []): array
    {
        $stops = array_values($stops);
        if ($stops === []) {
            $route = $this->mapbox->directions($originLat, $originLng, $destLat, $destLng);
        } else {
            $pontos = [[$originLat, $originLng]];
            foreach ($stops as $stop) {
                $pontos[] = [(float) $stop['lat'], (float) $stop['lng']];
            }
            $pontos[] = [$destLat, $destLng];
            $route = $this->mapbox->directionsVia($pontos);
        }

        // so conta o trajeto do passageiro (origem -> paradas -> destino); o deslocamento do motorista ate ele nao entra
        $distanceKm = $route['distance_km'];
        $durationMin = $route['duration_min'];
        $routeFare = $this->calculate($city, $distanceKm, $durationMin);
        $stopsFee = $this->stopsFee($city, count($stops));

        return [
            'distance_km' => $distanceKm,
            'duration_min' => $durationMin,
            'route_fare' => $routeFare,
            'stops_count' => count($stops),
            'stop_fee' => round((float) ($city->stop_fee ?? 3), 2),
            'stops_fee' => $stopsFee,
            'estimated_fare' => round($routeFare + $stopsFee, 2),
            'polyline' => $route['polyline'],
            'coordinates' => $route['coordinates'],
        ];
    }

    /** Adicional das paradas: quantidade x valor da parada da cidade (configuravel no painel). */
    public function stopsFee(City $city, int $count): float
    {
        return round(max(0, $count) * (float) ($city->stop_fee ?? 3), 2);
    }

    public function calculateFinal(City $city, float $distanceKm, float $durationMin): float
    {
        return $this->calculate($city, $distanceKm, $durationMin);
    }

    public function calculateFromLocations(City $city, $locations, ?\DateTimeInterface $startedAt): array
    {
        $distanceKm = $this->sumSegmentDistance($locations);
        $durationMin = $startedAt ? now()->diffInMinutes($startedAt) : 0;

        return [
            'distance_km' => round($distanceKm, 2),
            'duration_min' => $durationMin,
            'final_fare' => $this->calculate($city, $distanceKm, $durationMin),
        ];
    }

    private function calculate(City $city, float $distanceKm, float $durationMin): float
    {
        $fare = (float) $city->base_fare
            + $this->distanceCharge($city, $distanceKm)
            + ($durationMin * (float) $city->price_per_min);

        return round(max($fare, (float) $city->min_fare), 2);
    }

    /**
     * Valor da distância, conforme o modo da cidade.
     *
     * progressive ("degrau", como taxímetro): cada km é cobrado pelo valor da faixa em que ele cai. Ex.: R$ 4,00/km, a
     * partir do km 5 R$ 3,50, a partir do km 10 R$ 3,00: 12 km = 5x4,00 + 5x3,50 + 2x3,00 = R$ 43,50.
     *
     * flat ("parelho"): a faixa da distância TOTAL vale para todos os km. O km exato do limite fica na faixa de baixo
     * (6 km ainda paga a faixa de até 6 km; 6,1 km já paga a seguinte).
     */
    public function distanceCharge(City $city, float $km): float
    {
        $km = max(0.0, $km);
        $preco = (float) $city->price_per_km;
        $faixas = $this->tiers($city);

        if ($faixas === []) {
            return $km * $preco;
        }

        if (($city->fare_mode ?? 'progressive') === 'flat') {
            foreach ($faixas as $faixa) {
                if ($km > $faixa['from_km']) {
                    $preco = $faixa['price'];
                }
            }

            return $km * $preco;
        }

        $total = 0.0;
        $inicio = 0.0;
        foreach ($faixas as $faixa) {
            if ($km <= $inicio) {
                break;
            }
            $total += (min($km, $faixa['from_km']) - $inicio) * $preco;
            $inicio = $faixa['from_km'];
            $preco = $faixa['price'];
        }
        if ($km > $inicio) {
            $total += ($km - $inicio) * $preco;
        }

        return $total;
    }

    /** Faixas válidas, em ordem crescente de km (entradas inválidas ou repetidas são ignoradas). @return list<array{from_km: float, price: float}> */
    public function tiers(City $city): array
    {
        $out = [];
        foreach ((array) ($city->km_tiers ?? []) as $t) {
            $de = is_array($t) && isset($t['from_km']) && is_numeric($t['from_km']) ? (float) $t['from_km'] : null;
            $preco = is_array($t) && isset($t['price']) && is_numeric($t['price']) ? (float) $t['price'] : null;
            if ($de === null || $preco === null || $de <= 0 || $preco < 0) {
                continue;
            }
            $out[(string) $de] ??= ['from_km' => $de, 'price' => $preco]; // repetida: vale a primeira
        }
        ksort($out, SORT_NUMERIC);

        return array_values($out);
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function sumSegmentDistance($locations): float
    {
        $total = 0.0;
        $prev = null;

        foreach ($locations as $loc) {
            if ($prev) {
                $total += $this->haversine(
                    (float) $prev->lat,
                    (float) $prev->lng,
                    (float) $loc->lat,
                    (float) $loc->lng
                );
            }
            $prev = $loc;
        }

        return $total;
    }
}
