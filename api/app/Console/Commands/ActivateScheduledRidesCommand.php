<?php

namespace App\Console\Commands;

use App\Domains\Rides\Services\RideService;
use App\Models\Ride;
use Illuminate\Console\Command;

class ActivateScheduledRidesCommand extends Command
{
    protected $signature = 'rides:activate-scheduled {--minutes=10 : Quantos minutos antes do horario comecar a procurar motorista}';

    protected $description = 'Corridas agendadas: quando falta pouco para o horario, comeca a procurar motorista';

    public function handle(RideService $rides): int
    {
        $n = 0;
        Ride::withoutGlobalScopes()
            ->where('status', 'scheduled')
            ->where('scheduled_for', '<=', now()->addMinutes(max(1, (int) $this->option('minutes'))))
            ->orderBy('scheduled_for')
            ->limit(100)
            ->each(function (Ride $ride) use ($rides, &$n): void {
                try {
                    $rides->activateScheduled($ride);
                    $n++;
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        $this->info("Corridas agendadas ativadas: {$n}.");

        return self::SUCCESS;
    }
}
