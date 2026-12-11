<?php

namespace App\Console\Commands;

use App\Domains\Drivers\Services\DriverLocationService;
use App\Domains\Rides\Services\RideChainService;
use App\Events\RideStatusChanged;
use App\Models\Ride;
use Illuminate\Console\Command;

class CloseAbandonedRidesCommand extends Command
{
    protected $signature = 'rides:close-abandoned {--hours=6 : Idade mínima em horas}';

    protected $description = 'Encerra corridas aceitas/em andamento esquecidas há horas (o app só reabre corridas das últimas 6 h) e libera o motorista';

    public function handle(DriverLocationService $location, RideChainService $chain): int
    {
        $horas = max(2, (int) $this->option('hours'));
        $n = 0;

        Ride::withoutGlobalScopes()
            ->whereIn('status', ['accepted', 'driver_arrived', 'in_progress'])
            ->where('requested_at', '<', now()->subHours($horas))
            ->each(function (Ride $ride) use ($location, $chain, &$n): void {
                $ride->update([
                    'status' => 'canceled_by_driver',
                    'canceled_reason' => 'Corrida abandonada: não foi finalizada em até '.$this->option('hours').' horas.',
                ]);
                event(new RideStatusChanged($ride->fresh()));
                if ($ride->driver_id) {
                    $chain->releaseIfFree($ride->driver_id, $location);
                }
                $n++;
            });

        $this->info("Corridas abandonadas encerradas: {$n}.");

        return self::SUCCESS;
    }
}
