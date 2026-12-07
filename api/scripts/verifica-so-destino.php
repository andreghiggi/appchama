<?php

// Verifica a regra "cidade so destino" (sem banco): ponto perto do aeroporto de Porto Alegre vale, ponto aleatorio longe nao.
use App\Domains\Maps\Services\ServiceAreaService;
use App\Models\City;

$svc = app(ServiceAreaService::class);
$poa = new City(['name' => 'Porto Alegre', 'state' => 'RS', 'departure_lat' => -30.0346, 'departure_lng' => -51.2177, 'destination_only' => true, 'active' => true]);
$falhas = 0;
$ok = function (string $nome, bool $cond) use (&$falhas) { echo ($cond ? 'OK   ' : 'FALHOU ').$nome."\n"; if (! $cond) { $falhas++; } };

// Aeroporto Salgado Filho (-29.9944, -51.1711): ~6 km do centro de POA; Encantado (-28.6, -52.0) esta a ~170 km
$ok('aeroporto aceito como destino', $svc->isInsideDestinationOnlyArea(-29.9944, -51.1711, [$poa]));
$ok('Santa Maria (longe) nao aceito', ! $svc->isInsideDestinationOnlyArea(-29.6842, -53.8069, [$poa]));
$ok('sem cidades so destino, nada aceito', ! $svc->isInsideDestinationOnlyArea(-29.9944, -51.1711, []));
echo $falhas === 0 ? "TUDO OK\n" : "FALHAS: $falhas\n";
