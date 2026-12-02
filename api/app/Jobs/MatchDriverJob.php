<?php

namespace App\Jobs;

use App\Domains\Drivers\Services\DriverLocationService;
use App\Domains\Rides\Services\RideOfferService;
use App\Events\RideOfferReceived;
use App\Events\RideStatusChanged;
use App\Models\Ride;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Oferta a corrida a um motorista por vez sem bloquear o worker: cada execução
 * entrega uma oferta e reagenda a si mesma para o fim da janela. O $offerSeq
 * descarta execuções agendadas que foram superadas por uma recusa imediata.
 *
 * Raio progressivo: começa só com motoristas a até 2 km da origem e, quando todos
 * os desse raio já foram abordados sem aceite, passa para 3 km, 4 km e assim por
 * diante. Sem ninguém no limite, a corrida continua pendente (recomeçando do raio
 * inicial) até o passageiro cancelar; não existe mais "sem motoristas" por tempo.
 */
class MatchDriverJob implements ShouldQueue
{
    use Queueable;

    public const OFFER_WINDOW_SECONDS = 45;

    public const START_RADIUS_KM = 2;

    public const RADIUS_STEP_KM = 1;

    public const MAX_RADIUS_KM = 50;

    /** Rede de segurança: corrida abandonada (passageiro sumiu sem cancelar) deixa de ser procurada depois disso. */
    private const ABANDON_AFTER_HOURS = 6;

    private const RETRY_SECONDS = 8;

    private const STATE_TTL = 8 * 3600;

    public function __construct(public string $rideId, public int $offerSeq = 0)
    {
        $this->onQueue('appchama');
    }

    public function handle(DriverLocationService $locationService, RideOfferService $offerService): void
    {
        $ride = Ride::query()->find($this->rideId);

        if (! $ride) {
            return;
        }

        if ($this->offerSeq > 0 && (int) Cache::get($this->seqKey(), 0) !== $this->offerSeq) {
            return;
        }

        $this->releaseCurrentOffer($offerService);

        if ($ride->status !== 'searching') {
            $this->forgetState();
            $offerService->clearDeclined($this->rideId);

            return;
        }

        if ($ride->requested_at && $ride->requested_at->lt(now()->subHours(self::ABANDON_AFTER_HOURS))) {
            $this->giveUp($ride, $offerService);

            return;
        }

        $this->renewState();

        $candidate = $this->nextCandidate($ride, $locationService, $offerService);

        if (! $candidate) {
            self::dispatch($this->rideId, $this->offerSeq)->delay(now()->addSeconds(self::RETRY_SECONDS));

            return;
        }

        $driver = $candidate['driver'];
        $seq = (int) Cache::get($this->seqKey(), 0) + 1;

        Cache::put($this->seqKey(), $seq, self::STATE_TTL);
        Cache::put($this->currentKey(), $driver->user_id, self::OFFER_WINDOW_SECONDS + 30);

        $offerService->setPending($driver->user_id, $ride, self::OFFER_WINDOW_SECONDS);
        event(new RideOfferReceived($ride, $driver->user_id, self::OFFER_WINDOW_SECONDS));

        self::dispatch($this->rideId, $seq)->delay(now()->addSeconds(self::OFFER_WINDOW_SECONDS));
    }

    /**
     * Escolhe o próximo motorista ainda não abordado, do mais perto para o mais
     * longe, ampliando o raio de 2 km em 2 km... até o limite. Ao esgotar o limite,
     * reinicia a rodada (volta ao raio inicial) para dar nova chance a quem perdeu
     * a janela por estar com o app em segundo plano.
     */
    private function nextCandidate(
        Ride $ride,
        DriverLocationService $locationService,
        RideOfferService $offerService,
    ): ?array {
        $offered = (array) Cache::get($this->offeredKey(), []);
        $declined = $offerService->declinedBy($this->rideId);

        $nearby = $locationService->findNearby($ride->city_id, (float) $ride->origin_lat, (float) $ride->origin_lng, self::MAX_RADIUS_KM);
        usort($nearby, fn (array $a, array $b) => $a['distance_km'] <=> $b['distance_km']);

        $pick = function () use ($nearby, $declined, &$offered): ?array {
            for ($radius = self::START_RADIUS_KM; $radius <= self::MAX_RADIUS_KM; $radius += self::RADIUS_STEP_KM) {
                foreach ($nearby as $candidate) {
                    $driverId = $candidate['driver']->user_id;

                    if ($candidate['distance_km'] > $radius || in_array($driverId, $declined, true) || in_array($driverId, $offered, true)) {
                        continue;
                    }

                    return $candidate + ['radius_km' => $radius];
                }
            }

            return null;
        };

        $candidate = $pick();

        if (! $candidate && $offered !== []) {
            $offered = [];
            $candidate = $pick();
        }

        if (! $candidate) {
            Cache::put($this->offeredKey(), $offered, self::STATE_TTL);

            return null;
        }

        $offered[] = $candidate['driver']->user_id;
        Cache::put($this->offeredKey(), $offered, self::STATE_TTL);

        return $candidate;
    }

    /** Mantém vivo o estado da busca enquanto a corrida estiver pendente (espera sem limite de minutos). */
    private function renewState(): void
    {
        foreach ([$this->offeredKey(), $this->seqKey()] as $key) {
            if (Cache::has($key)) {
                Cache::put($key, Cache::get($key), self::STATE_TTL);
            }
        }
    }

    /** Zera a memória da busca (janela de 3 min, quem já foi abordado) para uma nova rodada da mesma corrida. */
    public static function resetState(string $rideId): void
    {
        foreach (['offered', 'search_started', 'offer_seq', 'current_offer'] as $parte) {
            Cache::forget("ride:{$rideId}:{$parte}");
        }
    }

    private function releaseCurrentOffer(RideOfferService $offerService): void
    {
        $current = Cache::get($this->currentKey());

        if ($current) {
            $offerService->clearPending($current);
            Cache::forget($this->currentKey());
        }
    }

    private function giveUp(Ride $ride, RideOfferService $offerService): void
    {
        $ride->refresh();

        if ($ride->status === 'searching') {
            $ride->update(['status' => 'no_drivers_available']);
            event(new RideStatusChanged($ride->fresh()));
        }

        $this->forgetState();
        $offerService->clearDeclined($this->rideId);
    }

    private function forgetState(): void
    {
        Cache::forget($this->offeredKey());
        Cache::forget($this->startedKey());
        Cache::forget($this->seqKey());
        Cache::forget($this->currentKey());
    }

    private function offeredKey(): string
    {
        return "ride:{$this->rideId}:offered";
    }

    private function startedKey(): string
    {
        return "ride:{$this->rideId}:search_started";
    }

    private function seqKey(): string
    {
        return "ride:{$this->rideId}:offer_seq";
    }

    private function currentKey(): string
    {
        return "ride:{$this->rideId}:current_offer";
    }
}
