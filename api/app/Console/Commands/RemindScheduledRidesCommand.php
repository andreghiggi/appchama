<?php

namespace App\Console\Commands;

use App\Domains\Notifications\Services\PushService;
use App\Models\Ride;
use Illuminate\Console\Command;

/** Corrida agendada: avisa o passageiro (e o motorista, se ja aceitou) 30 minutos antes do horario. */
class RemindScheduledRidesCommand extends Command
{
    protected $signature = 'rides:remind-scheduled {--minutes=30 : Quantos minutos antes do horario avisar}';

    protected $description = 'Lembrete da corrida agendada para quem pediu e para o motorista';

    public function handle(PushService $push): int
    {
        $limite = now()->addMinutes(max(1, (int) $this->option('minutes')));
        $enviados = 0;

        Ride::withoutGlobalScopes()
            ->whereNotNull('scheduled_for')
            ->whereNull('reminded_at')
            ->whereIn('status', ['scheduled', 'searching', 'accepted'])
            ->where('scheduled_for', '<=', $limite)
            ->where('scheduled_for', '>', now()->subMinutes(5))
            ->orderBy('scheduled_for')
            ->limit(200)
            ->each(function (Ride $ride) use ($push, &$enviados): void {
                $hora = $ride->scheduled_for->timezone('America/Sao_Paulo')->format('H:i');
                $push->toUser($ride->passenger_id, 'Sua corrida agendada está chegando', "Corrida marcada para as {$hora}. Fique de olho no app.", ['ride_id' => $ride->id]);
                if ($ride->driver_id) {
                    $push->toUser($ride->driver_id, 'Corrida agendada daqui a pouco', "Você tem uma corrida marcada para as {$hora}.", ['ride_id' => $ride->id]);
                }
                $ride->forceFill(['reminded_at' => now()])->save();
                $enviados++;
            });

        $this->info("Lembretes enviados: {$enviados}");

        return self::SUCCESS;
    }
}
