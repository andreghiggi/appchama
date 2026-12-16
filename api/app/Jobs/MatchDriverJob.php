<?php

namespace App\Jobs;

use App\Domains\Drivers\Services\DriverLocationService;
use App\Domains\Rides\Services\RideOfferService;
use App\Events\RideOfferReceived;
use App\Events\RideStatusChanged;
use App\Models\City;
use App\Models\Ride;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Oferta a corrida aos N motoristas mais perto (config rides.simultaneous_offers, 3 por padrão) AO MESMO TEMPO, sem
 * bloquear o worker: cada execução entrega a rodada de ofertas e reagenda a si mesma para o fim da janela. Quem
 * aceitar primeiro leva (o aceite é travado no banco); as ofertas dos outros somem. O $offerSeq descarta execuções
 * agendadas que foram superadas.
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

        $this->releaseCurrentOffers($offerService);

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

        $candidates = $this->nextCandidates($ride, $locationService, $offerService, max(1, (int) config('rides.simultaneous_offers', 3)));

        if ($candidates === []) {
            self::dispatch($this->rideId, $this->offerSeq)->delay(now()->addSeconds(self::RETRY_SECONDS));

            return;
        }

        $seq = (int) Cache::get($this->seqKey(), 0) + 1;
        $driverIds = array_map(fn (array $c) => $c['driver']->user_id, $candidates);

        Cache::put($this->seqKey(), $seq, self::STATE_TTL);
        Cache::put($this->currentKey(), $driverIds, self::OFFER_WINDOW_SECONDS + 30);

        foreach ($driverIds as $driverId) {
            $offerService->setPending($driverId, $ride, self::OFFER_WINDOW_SECONDS);
            event(new RideOfferReceived($ride, $driverId, self::OFFER_WINDOW_SECONDS));
        }

        self::dispatch($this->rideId, $seq)->delay(now()->addSeconds(self::OFFER_WINDOW_SECONDS));
    }

    /**
     * Motoristas que ainda têm esta corrida na tela (oferta viva). Usado para decidir se uma recusa encerra a rodada:
     * enquanto sobrar alguém com a oferta aberta, a recusa de um não troca os outros.
     */
    public static function motoristasComOfertaViva(string $rideId, string $exceto = ''): array
    {
        $vivos = [];
        foreach ((array) Cache::get("ride:{$rideId}:current_offer", []) as $driverId) {
            if ($driverId === $exceto) {
                continue;
            }
            $pend = Cache::get("driver:{$driverId}:pending_offer");
            if (is_array($pend) && ($pend['ride_id'] ?? null) === $rideId && ($pend['expires_at'] ?? 0) > now()->timestamp) {
                $vivos[] = $driverId;
            }
        }

        return $vivos;
    }

    /** Tira a oferta da tela de todos os motoristas da rodada (alguém aceitou ou a corrida acabou). */
    public static function liberarOfertas(string $rideId, ?RideOfferService $offerService = null): void
    {
        $offerService ??= app(RideOfferService::class);
        foreach ((array) Cache::get("ride:{$rideId}:current_offer", []) as $driverId) {
            $pend = Cache::get("driver:{$driverId}:pending_offer");
            if (is_array($pend) && ($pend['ride_id'] ?? null) === $rideId) {
                $offerService->clearPending($driverId);
            }
        }
        Cache::forget("ride:{$rideId}:current_offer");
    }

    /**
     * Escolhe o próximo motorista ainda não abordado, do mais perto para o mais
     * longe, ampliando o raio de 2 km em 2 km... até o limite. Ao esgotar o limite,
     * reinicia a rodada (volta ao raio inicial) para dar nova chance a quem perdeu
     * a janela por estar com o app em segundo plano.
     */
    private function nextCandidates(
        Ride $ride,
        DriverLocationService $locationService,
        RideOfferService $offerService,
        int $limit,
    ): array {
        $offered = (array) Cache::get($this->offeredKey(), []);
        $declined = $offerService->declinedBy($this->rideId);

        $nearby = $locationService->findNearby($ride->city_id, (float) $ride->origin_lat, (float) $ride->origin_lng, self::MAX_RADIUS_KM, 20, $ride->tenant_id ? (string) $ride->tenant_id : null);
        $nearby = $this->dentroDoLimite($ride, $nearby);
        $nearby = $this->quemPodeReceber($ride, $nearby);
        usort($nearby, fn (array $a, array $b) => $a['distance_km'] <=> $b['distance_km']);

        // Pega do mais perto para o mais longe, ampliando o raio de 1 em 1 km, até completar $limit motoristas.
        $pick = function (array $jaEscolhidos) use ($nearby, $declined, &$offered): ?array {
            for ($radius = self::START_RADIUS_KM; $radius <= self::MAX_RADIUS_KM; $radius += self::RADIUS_STEP_KM) {
                foreach ($nearby as $candidate) {
                    $driverId = $candidate['driver']->user_id;

                    if ($candidate['distance_km'] > $radius || in_array($driverId, $declined, true) || in_array($driverId, $offered, true) || in_array($driverId, $jaEscolhidos, true)) {
                        continue;
                    }

                    return $candidate + ['radius_km' => $radius];
                }
            }

            return null;
        };

        $escolhidos = [];
        $ids = [];
        while (count($escolhidos) < $limit && ($c = $pick($ids))) {
            $escolhidos[] = $c;
            $ids[] = $c['driver']->user_id;
        }

        // Ninguém novo: recomeça a rodada (dá nova chance a quem perdeu a janela com o app em segundo plano).
        if ($escolhidos === [] && $offered !== []) {
            $offered = [];
            while (count($escolhidos) < $limit && ($c = $pick($ids))) {
                $escolhidos[] = $c;
                $ids[] = $c['driver']->user_id;
            }
        }

        Cache::put($this->offeredKey(), array_values(array_unique(array_merge($offered, $ids))), self::STATE_TTL);

        return $escolhidos;
    }

    /**
     * Tira quem está longe demais do embarque ou fora da área da cidade. Quem está com passageiro no carro já tem
     * regra própria (embarque perto do destino atual).
     */
    private function dentroDoLimite(Ride $ride, array $nearby): array
    {
        $city = City::query()->withoutGlobalScopes()->find($ride->city_id);

        if (! $city) {
            return $nearby;
        }

        return array_values(array_filter($nearby, function (array $c) use ($city): bool {
            $lat = $c['driver']->current_lat ?? null;
            $lng = $c['driver']->current_lng ?? null;

            return isset($c['chained_after']) || $city->podeChamarMotorista(
                (float) $c['distance_km'],
                $lat === null ? null : (float) $lat,
                $lng === null ? null : (float) $lng,
            );
        }));
    }

    /**
     * Corrida paga na maquininha só chama quem marcou que tem maquininha. Quem não tem crédito para cobrir a comissão
     * (carteira abaixo do limite) não recebe a chamada: ele vê o aviso para recarregar ao abrir o app.
     */
    private function quemPodeReceber(Ride $ride, array $nearby): array
    {
        $exigeMaquininha = $ride->pay_preference === 'direct_card_machine';
        $carteira = app(\App\Domains\Payments\Services\DriverWalletService::class);

        $prefs = \App\Models\PassengerDriverPref::withoutGlobalScopes()->where('passenger_id', $ride->passenger_id)->pluck('kind', 'driver_id')->all();

        $bloquearam = \Illuminate\Support\Facades\DB::table('driver_passenger_blocks')->where('passenger_id', $ride->passenger_id)->pluck('driver_id')->all();

        $lista = array_values(array_filter($nearby, function (array $c) use ($ride, $exigeMaquininha, $carteira, $prefs, $bloquearam): bool {
            $driver = $c['driver'];
            if (! ($driver instanceof \App\Models\Driver)) {
                return true; // dublê de teste
            }
            if (($prefs[$driver->user_id] ?? null) === 'blocked') {
                return false; // o passageiro bloqueou este motorista
            }
            if (in_array($driver->user_id, $bloquearam, true)) {
                return false; // o motorista bloqueou este passageiro
            }
            if ($exigeMaquininha && ! $driver->has_card_machine) {
                return false;
            }
            if (! empty($ride->needs) && array_diff((array) $ride->needs, (array) ($driver->accepts_needs ?? [])) !== []) {
                return false; // a corrida pede bagagem/pet/cadeirinha/etc. e este motorista nao atende
            }
            if ($ride->pay_preference === 'direct_pix' && blank($driver->payout_pix_key)) {
                return false; // Pix direto precisa da chave do motorista para gerar o QR
            }

            if ($ride->prepaid || $ride->company_id) {
                return true; // corrida longa (paga antes) ou de empresa (fatura): nao exige credito na carteira
            }

            return $carteira->canOperate($carteira->ensureWallet($driver));
        }));

        // favoritos do passageiro vem primeiro (a ordem por distancia continua dentro de cada grupo)
        if (in_array('favorite', $prefs, true)) {
            $favoritos = array_values(array_filter($lista, fn (array $c) => ($c['driver'] instanceof \App\Models\Driver) && ($prefs[$c['driver']->user_id] ?? null) === 'favorite'));
            $outros = array_values(array_filter($lista, fn (array $c) => ! (($c['driver'] instanceof \App\Models\Driver) && ($prefs[$c['driver']->user_id] ?? null) === 'favorite')));
            $lista = [...$favoritos, ...$outros];
        }

        return $lista;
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

    private function releaseCurrentOffers(RideOfferService $offerService): void
    {
        self::liberarOfertas($this->rideId, $offerService);
    }

    private function giveUp(Ride $ride, RideOfferService $offerService): void
    {
        $ride->refresh();

        if ($ride->status === 'searching') {
            $ride->update(['status' => 'no_drivers_available']);
            event(new RideStatusChanged($ride->fresh()));
            app(\App\Domains\Payments\Services\CouponService::class)->liberar($ride);
            if ($ride->prepaid) {
                try {
                    app(\App\Domains\Payments\Services\PrepaidRideService::class)->devolver($ride);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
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
