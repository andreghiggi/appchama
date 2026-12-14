<?php

namespace App\Http\Controllers\Api;

use App\Domains\Maps\Services\GooglePlacesService;
use App\Domains\Maps\Services\MapboxService;
use App\Domains\Maps\Services\ServiceAreaService;
use App\Http\Controllers\Controller;
use App\Models\City;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GeocodeController extends Controller
{
    public function __construct(
        private MapboxService $mapbox,
        private GooglePlacesService $places,
        private ServiceAreaService $serviceArea,
    ) {}

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => 'required|string|min:3|max:120',
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
            'city_id' => 'nullable|uuid',
        ]);

        if (! $this->mapbox->isConfigured()) {
            return response()->json([
                'message' => 'Geocoding indisponível. Configure MAPBOX_ACCESS_TOKEN.',
                'results' => [],
            ], 503);
        }

        $tenantId = $request->user()?->tenant_id ?? app('currentTenantId');
        $originLat = (float) $data['lat'];
        $originLng = (float) $data['lng'];
        $maxRadiusKm = $this->serviceArea->maxRadiusKm();

        if (! empty($data['city_id'])) {
            $city = City::query()->findOrFail($data['city_id']);
            $center = $this->serviceArea->resolveDepartureCenter($city, null, $originLat, $originLng);

            if (! $center) {
                return response()->json([
                    'message' => "Configure o endereço de partida de {$city->name} no admin.",
                    'results' => [],
                ], 422);
            }
        } else {
            $resolved = $this->serviceArea->resolveCityOrFail($originLat, $originLng, $tenantId);
            $city = $resolved['city'];
            $center = $resolved['center'];
        }

        $query = $this->contextualQuery($data['q'], $city);

        $search = $this->mapbox->searchWithMeta(
            $query,
            $center['latitude'],
            $center['longitude'],
            $maxRadiusKm,
            useBbox: ! empty($data['city_id']),
        );

        if ($search['results'] === [] && $city->name) {
            $retry = $this->mapbox->searchWithMeta(
                $query,
                $center['latitude'],
                $center['longitude'],
                $maxRadiusKm,
                useBbox: false,
            );

            if ($retry['results'] !== []) {
                $search = $retry;
            } elseif ($search['mapbox_count'] > 0 || $retry['mapbox_count'] > 0) {
                $fallback = $this->mapbox->searchWithMeta(
                    $query,
                    $center['latitude'],
                    $center['longitude'],
                    null,
                    useBbox: false,
                );

                $search = $this->filterResultsForCity($fallback, $city, $center, $maxRadiusKm * 1.6);
            }
        }

        $results = $this->withPlaces($data['q'], $search['results'], $center, $maxRadiusKm);
        $results = $this->withDestinationOnlyResults($data['q'], $results, $city, $maxRadiusKm);
        $results = $this->withEstadoResults($data['q'], $results, $center);

        return response()->json([
            'results' => $results,
            'filtered_count' => $search['filtered_count'],
            'mapbox_count' => $search['mapbox_count'],
            'max_radius_km' => $maxRadiusKm,
            'city_id' => $city->id,
            'city_name' => $city->name,
            'departure_center' => [
                'latitude' => $center['latitude'],
                'longitude' => $center['longitude'],
                'label' => $center['label'],
            ],
        ]);
    }

    /**
     * Estado todo: junta ao resultado local o que existe em qualquer cidade do RS (ex.: "Torres", "Tramandaí").
     * Endereço com rua/número continua com o local na frente; nome de lugar ou cidade vem com o estado na frente.
     *
     * @param  list<array{latitude: float, longitude: float, label: string}>  $results
     * @param  array{latitude: float, longitude: float, label: ?string}  $center
     * @return list<array{latitude: float, longitude: float, label: string}>
     */
    private function withEstadoResults(string $query, array $results, array $center): array
    {
        if (! $this->serviceArea->estadoTodo()) {
            return $results;
        }

        $consulta = trim($query);
        if (! str_contains(Str::ascii(mb_strtolower($consulta)), 'rio grande do sul') && ! preg_match('/,\s*rs\s*$/i', $consulta)) {
            $consulta .= ', Rio Grande do Sul';
        }

        $busca = $this->mapbox->searchWithMeta($consulta, $center['latitude'], $center['longitude'], $this->serviceArea->maxRadiusKm(), useBbox: false);
        $doEstado = array_values(array_filter(
            $busca['results'],
            fn (array $r) => $this->serviceArea->dentroDoRS((float) $r['latitude'], (float) $r['longitude']),
        ));

        if ($doEstado === []) {
            return $results;
        }

        $pareceEndereco = preg_match('/\d|^\s*(rua|r\.|avenida|av\.?|travessa|estrada|rodovia|alameda|praca|praça|beco)/iu', $query) === 1;
        $mescla = $pareceEndereco ? array_merge($results, $doEstado) : array_merge($doEstado, $results);

        $vistos = [];
        $saida = [];
        foreach ($mescla as $item) {
            $k = round($item['latitude'], 3).','.round($item['longitude'], 3);
            if (isset($vistos[$k])) {
                continue;
            }
            $vistos[$k] = true;
            $saida[] = $item;
        }

        return array_slice($saida, 0, 8);
    }

    /**
     * Cidades "so destino" (ex.: aeroporto de Porto Alegre) entram na busca como opcao de destino,
     * mesmo estando a mais de 50 km da cidade de saida.
     *
     * @param  list<array{latitude: float, longitude: float, label: string}>  $results
     * @return list<array{latitude: float, longitude: float, label: string}>
     */
    private function withDestinationOnlyResults(string $query, array $results, City $originCity, float $maxRadiusKm): array
    {
        $vistos = array_map(fn (array $r) => mb_strtolower($r['label']), $results);

        foreach ($this->serviceArea->destinationOnlyCities() as $dest) {
            if ($dest->id === $originCity->id) {
                continue;
            }
            $c = $this->serviceArea->resolveDepartureCenter($dest);
            if (! $c) {
                continue;
            }

            $busca = $this->mapbox->searchWithMeta($this->contextualQuery($query, $dest), $c['latitude'], $c['longitude'], $maxRadiusKm, useBbox: true);
            $extras = $this->withPlaces($query, $busca['results'], $c, $maxRadiusKm);

            foreach (array_slice($extras, 0, 4) as $extra) {
                $chave = mb_strtolower($extra['label']);
                if (! in_array($chave, $vistos, true)) {
                    $vistos[] = $chave;
                    $results[] = $extra;
                }
            }
        }

        return $results;
    }

    /**
     * Junta os LOCAIS do Google (hospital, supermercado, loja...) aos enderecos do Mapbox.
     * Busca que parece endereco (rua, numero) mostra enderecos primeiro; as demais, locais primeiro.
     *
     * @param  list<array{latitude: float, longitude: float, label: string}>  $addresses
     * @param  array{latitude: float, longitude: float, label: ?string}  $center
     * @return list<array{latitude: float, longitude: float, label: string}>
     */
    private function withPlaces(string $query, array $addresses, array $center, float $maxRadiusKm): array
    {
        if (! $this->places->isConfigured()) {
            return $addresses;
        }

        $places = collect($this->places->search($query, $center['latitude'], $center['longitude'], $maxRadiusKm))
            ->filter(fn (array $p) => $this->serviceArea->distanceKm(
                $center['latitude'],
                $center['longitude'],
                $p['latitude'],
                $p['longitude'],
            ) <= $maxRadiusKm)
            ->values()
            ->all();

        if ($places === []) {
            return $addresses;
        }

        $looksLikeAddress = preg_match('/\d|^\s*(rua|r\.|avenida|av\.?|travessa|estrada|rodovia|alameda|praca|praça|beco)/iu', $query) === 1;
        $merged = $looksLikeAddress ? array_merge($addresses, $places) : array_merge($places, $addresses);

        $seen = [];
        $unique = [];
        foreach ($merged as $item) {
            $k = round($item['latitude'], 4).','.round($item['longitude'], 4);
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $unique[] = $item;
        }

        return array_slice($unique, 0, 8);
    }

    private function contextualQuery(string $query, City $city): string
    {
        $contextQuery = trim($query);
        // Compara sem acento: "guapore" e "Guaporé" sao a mesma cidade.
        $cityNeedle = Str::ascii(mb_strtolower($city->name));

        if ($cityNeedle !== '' && ! str_contains(Str::ascii(mb_strtolower($contextQuery)), $cityNeedle)) {
            $contextQuery .= ', '.$city->name;
            if ($city->state) {
                $contextQuery .= ', '.$city->state;
            }
        }

        return $contextQuery;
    }

    /**
     * @param  array{results: list<array{latitude: float, longitude: float, label: string}>, filtered_count: int, mapbox_count: int}  $search
     * @param  array{latitude: float, longitude: float, label: ?string}  $center
     * @return array{results: list<array{latitude: float, longitude: float, label: string}>, filtered_count: int, mapbox_count: int}
     */
    private function filterResultsForCity(array $search, City $city, array $center, float $maxRadiusKm): array
    {
        $cityNeedle = mb_strtolower($city->name);
        $stateNeedle = $city->state ? mb_strtolower($city->state) : null;

        $results = collect($search['results'])
            ->filter(function (array $result) use ($cityNeedle, $stateNeedle, $center, $maxRadiusKm) {
                $label = mb_strtolower($result['label']);

                if (! str_contains($label, $cityNeedle)) {
                    return false;
                }

                if ($stateNeedle && ! str_contains($label, $stateNeedle)) {
                    return false;
                }

                return $this->serviceArea->distanceKm(
                    $center['latitude'],
                    $center['longitude'],
                    $result['latitude'],
                    $result['longitude'],
                ) <= $maxRadiusKm;
            })
            ->take(8)
            ->values()
            ->all();

        return [
            'results' => $results,
            'filtered_count' => max(0, $search['mapbox_count'] - count($results)),
            'mapbox_count' => $search['mapbox_count'],
        ];
    }

    public function reverse(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);

        return response()->json($this->mapbox->reverseDetails((float) $data['lat'], (float) $data['lng']));
    }
}
