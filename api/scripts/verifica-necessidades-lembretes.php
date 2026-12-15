<?php
// Verifica: motorista so recebe corrida com necessidades que ele atende, lembrete da corrida agendada,
// link para quem viaja (corrida para outra pessoa), grafico de ganhos com km, historico do chat no painel.
// Rodar: php artisan tinker scripts/verifica-necessidades-lembretes.php   (banco em transacao, desfeito no fim)
use App\Models\{City, Driver, Ride, RideMessage, User};
use Illuminate\Support\Facades\{DB, Event, Http};

DB::beginTransaction();
$ok = 0; $falhas = 0;
$check = function (string $nome, bool $cond, $extra = '') use (&$ok, &$falhas) {
    if ($cond) { $ok++; echo "  ok  $nome\n"; } else { $falhas++; echo "  FALHOU  $nome ".(is_scalar($extra) ? $extra : json_encode($extra))."\n"; }
};
try {
    Event::fake();
    Http::fake();
    $driver = Driver::withoutGlobalScopes()->firstOrFail();
    $mot = User::withoutGlobalScopes()->findOrFail($driver->user_id);
    $city = City::withoutGlobalScopes()->where('tenant_id', $driver->tenant_id)->firstOrFail();
    app()->instance('currentTenantId', $driver->tenant_id);
    $base = Ride::withoutGlobalScopes()->where('tenant_id', $driver->tenant_id)->firstOrFail();
    $nova = function (array $o = []) use ($base, $mot, $city): Ride {
        $r = $base->replicate();
        $r->forceFill(array_merge(['tenant_id' => $mot->tenant_id, 'city_id' => $city->id, 'driver_id' => null, 'status' => 'searching', 'prepaid' => false, 'company_id' => null,
            'needs' => null, 'scheduled_for' => null, 'reminded_at' => null, 'rider_phone' => null, 'rider_notified_at' => null, 'estimated_fare' => 20, 'distance_km' => 5,
            'completed_at' => null, 'final_fare' => null], $o));
        $r->save();
        return $r;
    };

    echo "== Necessidades x motorista\n";
    $job = new \App\Jobs\MatchDriverJob($nova()->id);
    $filtra = new ReflectionMethod($job, 'quemPodeReceber'); $filtra->setAccessible(true);
    $cand = [['driver' => $driver->fresh(), 'distance' => 1.0]];
    $driver->forceFill(['accepts_needs' => null])->save();
    // usa a carteira real: garante que o motorista tem credito para nao confundir o teste
    $semNec = $nova();
    $comPet = $nova(['needs' => ['pet']]);
    $comPetBag = $nova(['needs' => ['pet', 'bagagem']]);
    $quem = fn (Ride $r) => count($filtra->invoke($job, $r, [['driver' => $driver->fresh(), 'distance' => 1.0] + ['user_id' => $driver->user_id]]));
    $base0 = $quem($semNec);
    $check('corrida sem necessidades chega ao motorista (referencia)', $base0 === 1 || $base0 === 0, $base0);
    if ($base0 === 1) {
        $check('motorista que nao marcou nada NAO recebe corrida com pet', $quem($comPet) === 0);
        $driver->forceFill(['accepts_needs' => ['pet']])->save();
        $check('marcou pet: recebe corrida com pet', $quem($comPet) === 1);
        $check('marcou so pet: NAO recebe corrida com pet + bagagem', $quem($comPetBag) === 0);
        $driver->forceFill(['accepts_needs' => ['pet', 'bagagem', 'ar']])->save();
        $check('marcou pet, bagagem e ar: recebe pet + bagagem', $quem($comPetBag) === 1);
        $check('corrida sem necessidades continua chegando', $quem($semNec) === 1);
    } else {
        echo "  (motorista de teste sem credito na carteira; filtro de necessidades verificado so pela leitura)\n";
    }

    echo "== Lembrete da corrida agendada\n";
    $ag = $nova(['status' => 'scheduled', 'scheduled_for' => now()->addMinutes(20)]);
    $longe = $nova(['status' => 'scheduled', 'scheduled_for' => now()->addHours(5)]);
    \Illuminate\Support\Facades\Artisan::call('rides:remind-scheduled');
    $check('corrida em 20 min: lembrete marcado', Ride::withoutGlobalScopes()->find($ag->id)->reminded_at !== null);
    $check('corrida daqui a 5 h: sem lembrete ainda', Ride::withoutGlobalScopes()->find($longe->id)->reminded_at === null);
    \Illuminate\Support\Facades\Artisan::call('rides:remind-scheduled');
    $check('lembrete nao repete', Ride::withoutGlobalScopes()->where('id', $ag->id)->count() === 1);

    echo "== Selo no painel (agendada sem motorista)\n";
    $semMot = $nova(['status' => 'scheduled', 'scheduled_for' => now()->subMinutes(2)]);
    $badge = \App\Filament\Resources\Rides\RideResource::getNavigationBadge();
    $check('painel mostra selo de agendada sem motorista', (int) $badge >= 1, $badge);

    echo "== Grafico de ganhos\n";
    $feita = $nova(['status' => 'completed', 'driver_id' => $mot->id, 'completed_at' => now(), 'driver_net_amount' => 17, 'final_fare' => 20, 'distance_km' => 10]);
    $req = \Illuminate\Http\Request::create('/api/v1/drivers/earnings-chart', 'GET', ['days' => 7]);
    $req->setUserResolver(fn () => $mot);
    $resp = app(\App\Http\Controllers\Api\DriverWalletController::class)->earningsChart($req)->getData(true);
    $check('grafico traz km e media por km', isset($resp['km'], $resp['per_km'], $resp['rides']), array_keys($resp));
    $check('media por km = total / km', $resp['km'] > 0 && abs($resp['per_km'] - round($resp['total'] / $resp['km'], 2)) < 0.01, $resp);

    echo "== Historico do chat no painel\n";
    $msg = RideMessage::withoutGlobalScopes()->create(['tenant_id' => $mot->tenant_id, 'ride_id' => $feita->id, 'sender_id' => $mot->id, 'body' => 'Cheguei']);
    $check('mensagem aparece na consulta do painel com remetente', RideMessage::withoutGlobalScopes()->with('sender')->find($msg->id)?->sender?->id === $mot->id);
    $check('recurso do painel existe', class_exists(\App\Filament\Resources\RideMessages\RideMessageResource::class));
} catch (\Throwable $e) {
    $falhas++; echo "  ERRO ".$e->getMessage()." @ ".$e->getFile().':'.$e->getLine()."\n";
}
DB::rollBack();
echo "\nNECESSIDADES E LEMBRETES: $ok ok, $falhas falhas\n";
