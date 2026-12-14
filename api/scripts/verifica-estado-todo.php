<?php
// Verifica o atendimento do estado todo (RS): embarque e destino em qualquer cidade, fora do estado nao.
// Rodar: php artisan tinker scripts/verifica-estado-todo.php   (so leitura)
use App\Domains\Maps\Services\ServiceAreaService;
use App\Models\City;
use Illuminate\Http\Exceptions\HttpResponseException;

$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
$barra = function (callable $f): bool { try { $f(); return false; } catch (HttpResponseException) { return true; } };
$area = app(ServiceAreaService::class);
try {
    config(['rides.estado_todo' => true]);
    echo "== Pontos dentro e fora do RS\n";
    $dentro = ['Torres' => [-29.3354, -49.7268], 'Tramandai' => [-30.0, -50.13], 'Imbe' => [-29.975, -50.13], 'Porto Alegre' => [-30.03, -51.23],
        'Uruguaiana' => [-29.76, -57.08], 'Santana do Livramento' => [-30.89, -55.53], 'Erechim' => [-27.63, -52.27], 'Chui' => [-33.69, -53.46], 'Encantado' => [-29.2356, -51.8711]];
    foreach ($dentro as $n => [$la, $lo]) { $check("$n esta no RS", $area->dentroDoRS($la, $lo)); }
    $fora = ['Florianopolis' => [-27.59, -48.55], 'Sao Paulo' => [-23.55, -46.63], 'Montevideu' => [-34.90, -56.19], 'Buenos Aires' => [-34.60, -58.38], 'Praia Mampituba SC' => [-29.20, -49.75]];
    foreach ($fora as $n => [$la, $lo]) { $check("$n esta fora do RS", ! $area->dentroDoRS($la, $lo)); }

    echo "== Corrida longa: embarque e destino\n";
    $city = City::withoutGlobalScopes()->where('active', true)->where('rides_enabled', true)->firstOrFail();
    $check('destino em Torres vale', ! $barra(fn () => $area->assertWithinServiceArea(-29.3354, -49.7268, $city, null, 'destino', allowDestinationOnly: true)));
    $check('embarque em Porto Alegre vale', ! $barra(fn () => $area->assertWithinServiceArea(-30.03, -51.23, $city, null, 'origem da corrida')));
    $check('destino em Florianopolis nao vale', $barra(fn () => $area->assertWithinServiceArea(-27.59, -48.55, $city, null, 'destino', allowDestinationOnly: true)));
    $check('embarque em Montevideu nao vale', $barra(fn () => $area->assertWithinServiceArea(-34.90, -56.19, $city, null, 'origem da corrida')));

    echo "== Cidade que da o preco (a cadastrada mais perto)\n";
    $tenant = (string) City::withoutGlobalScopes()->where('active', true)->where('rides_enabled', true)->where('name', 'Muçum')->value('tenant_id');
    if ($tenant !== '') {
        $r = $area->resolveCityForCoordinates(-30.03, -51.23, $tenant); // Porto Alegre
        $check('embarque em Porto Alegre usa uma cidade da mesma marca', $r !== null && (string) $r['city']->tenant_id === $tenant, $r['city']->name ?? null);
        $r2 = $area->resolveCityForCoordinates(-29.1642, -51.8694, $tenant); // Mucum
        $check('em Mucum continua usando Mucum', ($r2['city']->name ?? '') === 'Muçum', $r2['city']->name ?? null);
        $check('fora do RS nao resolve cidade', $area->resolveCityForCoordinates(-27.59, -48.55, $tenant) === null);
    } else {
        echo "  (sem cidade Muçum neste banco: 3 conferencias puladas)\n";
    }

    echo "== Referencia do embarque\n";
    $check('corrida guarda a referencia do embarque', \Illuminate\Support\Facades\Schema::hasColumn('rides', 'origin_reference') && (new \App\Models\Ride)->isFillable('origin_reference'));

    echo "== Interruptor: desligado volta ao limite de 50 km\n";
    config(['rides.estado_todo' => false]);
    $check('com o interruptor desligado, Torres fica fora', $barra(fn () => $area->assertWithinServiceArea(-29.3354, -49.7268, $city, null, 'destino')));
    config(['rides.estado_todo' => true]);
} catch (Throwable $e) {
    $falhas++;
    echo "  EXCECAO ".$e->getMessage()." @".$e->getFile().':'.$e->getLine()."\n";
}
echo "\nESTADO TODO: $ok ok, $falhas falhas\n";
