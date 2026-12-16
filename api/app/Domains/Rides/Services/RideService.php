<?php

namespace App\Domains\Rides\Services;

use App\Events\RideStatusChanged;
use App\Jobs\MatchDriverJob;
use App\Models\City;
use App\Models\Driver;
use App\Models\Rating;
use App\Models\Ride;
use App\Models\User;
use App\Domains\Drivers\Services\DriverLocationService;
use App\Domains\Payments\Services\CommissionCalculator;
use App\Domains\Payments\Services\DriverWalletService;
use App\Domains\Rides\Services\RideOfferService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RideService
{
    private const RIDE_RELATIONS = ['driver.user', 'driver.vehicles', 'passenger', 'city'];

    public function __construct(
        private FareCalculatorService $fareCalculator,
        private DriverLocationService $driverLocation,
        private RideOfferService $offerService,
        private CommissionCalculator $commissionCalculator,
        private DriverWalletService $walletService,
    ) {}

    public function request(User $passenger, array $data): Ride
    {
        if (! empty($data['scheduled_for'])) {
            return $this->criarPedido($passenger, $data);
        }

        // uma corrida por vez: a trava segura o toque duplo (dois pedidos chegando juntos)
        $trava = \Illuminate\Support\Facades\Cache::lock('pedido-corrida:'.$passenger->id, 30);
        abort_unless($trava->get(), 409, 'Seu pedido de corrida já está sendo enviado. Aguarde um instante.');
        try {
            // linha parada ha muitas horas e residuo e nao pode impedir a pessoa de pedir
            $aberta = Ride::query()->where('passenger_id', $passenger->id)
                ->whereIn('status', ['requested', 'searching', 'accepted', 'driver_arrived', 'in_progress'])
                ->where('updated_at', '>', now()->subHours(6))
                ->exists();
            abort_if($aberta, 409, 'Você já tem uma corrida em andamento. Termine ou cancele antes de pedir outra.');

            return $this->criarPedido($passenger, $data);
        } finally {
            $trava->release();
        }
    }

    private function criarPedido(User $passenger, array $data): Ride
    {
        $city = City::query()
            ->where('id', $data['city_id'])
            ->where('tenant_id', $passenger->tenant_id)
            ->firstOrFail();

        $estimate = $this->fareCalculator->estimate(
            $data['origin_lat'],
            $data['origin_lng'],
            $data['destination_lat'],
            $data['destination_lng'],
            $city,
            $data['stops'] ?? [],
        );

        $stops = array_map(fn (array $stop, int $i) => [
            'order' => $i + 1,
            'lat' => (float) $stop['lat'],
            'lng' => (float) $stop['lng'],
            'address' => $stop['address'] ?? null,
            'arrived_at' => null,
            'left_at' => null,
        ], $data['stops'] ?? [], array_keys($data['stops'] ?? []));

        $tenant = $passenger->tenant;
        $empresa = ($data['pay_preference'] ?? null) === 'company'
            ? app(\App\Domains\Payments\Services\CompanyAccountService::class)->liberar($passenger, (float) $estimate['estimated_fare'])
            : null;
        abort_if($empresa && ! empty($data['coupon_code']), 422, 'Cupom não vale em corrida da conta empresa.');
        $prepago = ! $empresa && $tenant && app(\App\Domains\Payments\Services\PrepaidRideService::class)->exige($tenant, (float) ($estimate['distance_km'] ?? 0));
        if ($prepago) {
            $data['pay_preference'] = 'app'; // corrida longa: sempre paga antes, pelo aplicativo
        }

        // cupom: so para pagamento pelo app (corrida longa sempre e); o desconto aparece antes do pedido
        $cupom = null;
        if (! empty($data['coupon_code'])) {
            abort_if(in_array($data['pay_preference'] ?? null, ['direct_pix', 'direct_cash', 'direct_card_machine'], true), 422, 'O cupom vale só para pagamento pelo aplicativo (Pix ou cartão).');
            $cupom = app(\App\Domains\Payments\Services\CouponService::class)->validar($passenger, (string) $data['coupon_code'], (float) $estimate['estimated_fare'], $city->id);
        }

        $agendada = null;
        if (! empty($data['scheduled_for'])) {
            $agendada = \Illuminate\Support\Carbon::parse($data['scheduled_for']);
            abort_if($agendada->lt(now()->addMinutes(30)), 422, 'Agende com pelo menos 30 minutos de antecedência.');
            abort_if($agendada->gt(now()->addDays(7)), 422, 'Dá para agendar no máximo 7 dias à frente.');
        }

        // taxa de cancelamento de corrida anterior entra na tarifa (so quando a corrida e paga pelo app/direto, nunca pela empresa)
        $dividaCancel = app(\App\Domains\Payments\Services\CancelFeeService::class)->somarNaCorrida($passenger, ! $empresa);

        $ride = Ride::query()->create([
            'tenant_id' => $passenger->tenant_id,
            'city_id' => $city->id,
            'passenger_id' => $passenger->id,
            'status' => $agendada ? 'scheduled' : 'searching',
            'scheduled_for' => $agendada,
            'prepaid' => $prepago,
            'origin_lat' => $data['origin_lat'],
            'origin_lng' => $data['origin_lng'],
            'origin_address' => $data['origin_address'] ?? null,
            'company_id' => $empresa?->id,
            'pay_preference' => $empresa ? 'company' : (in_array($data['pay_preference'] ?? null, ['direct_pix', 'direct_cash', 'direct_card_machine'], true) ? $data['pay_preference'] : null),
            'direct_method' => ['direct_pix' => 'pix', 'direct_cash' => 'cash', 'direct_card_machine' => 'card_machine'][$data['pay_preference'] ?? ''] ?? null,
            'cash_change_for' => ($data['pay_preference'] ?? null) === 'direct_cash' && ! empty($data['cash_change_for']) ? round((float) $data['cash_change_for'], 2) : null,
            'needs' => ! empty($data['needs']) ? array_values(array_unique($data['needs'])) : null,
            'rider_name' => isset($data['rider_name']) ? (trim((string) $data['rider_name']) ?: null) : null,
            'rider_phone' => isset($data['rider_phone']) ? (preg_replace('/\D/', '', (string) $data['rider_phone']) ?: null) : null,
            'origin_reference' => isset($data['origin_reference']) ? (trim((string) $data['origin_reference']) ?: null) : null,
            'destination_lat' => $data['destination_lat'],
            'destination_lng' => $data['destination_lng'],
            'destination_address' => $data['destination_address'] ?? null,
            'stops' => $stops === [] ? null : $stops,
            'stops_count' => $estimate['stops_count'],
            'stops_fee' => $estimate['stops_fee'],
            'estimated_fare' => round((float) $estimate['estimated_fare'] + $dividaCancel, 2),
            'cancel_debt_amount' => $dividaCancel,
            'distance_km' => $estimate['distance_km'],
            'requested_at' => now(),
        ]);

        if ($cupom) {
            app(\App\Domains\Payments\Services\CouponService::class)->reservar($ride, $cupom['coupon'], $cupom['discount']);
        }

        if (! $agendada) {
            $this->startMatching($ride);
        }

        event(new RideStatusChanged($ride));

        return $ride->fresh(['passenger', 'city']);
    }

    /** Chegou a hora: a corrida agendada passa a procurar motorista. */
    public function activateScheduled(Ride $ride): void
    {
        $this->transition($ride, 'searching', ['requested_at' => now()]);
        $ride->refresh();
        app(\App\Domains\Notifications\Services\PushService::class)->toUser($ride->passenger_id, 'Sua corrida agendada', 'Estamos procurando um motorista para o horário combinado.', ['tipo' => 'corrida', 'ride_id' => $ride->id, 'status' => 'searching']);
        $this->startMatching($ride);
    }

    /** Primeira tentativa síncrona; retentativas agendadas vão para a fila appchama. */
    private function startMatching(Ride $ride): void
    {
        try {
            MatchDriverJob::dispatchSync($ride->id);
        } catch (\Throwable $e) {
            report($e);
            MatchDriverJob::dispatch($ride->id);
        }
    }

    /** Por que o aceite nao vale mais: o motorista entende o que houve (outro aceitou, passageiro cancelou, tempo acabou). */
    private function motivoOfertaIndisponivel(Ride $ride, User $driver): string
    {
        $ride->refresh();
        if ($ride->driver_id && $ride->driver_id !== $driver->id) {
            return 'Outro motorista aceitou esta corrida antes de você.';
        }
        if (str_starts_with((string) $ride->status, 'cancel')) {
            return 'O passageiro cancelou esta corrida.';
        }
        if ($ride->status !== 'searching') {
            return 'Esta corrida não está mais disponível.';
        }

        return 'O tempo para aceitar esta corrida acabou. Ela foi oferecida a outro motorista.';
    }

    public function accept(Ride $ride, User $driver): Ride
    {
        abort_unless($driver->isDriver(), 403);
        app(\App\Domains\Auth\Services\TermsService::class)->assertAccepted($driver);

        $offeredRide = $this->offerService->getPending($driver->id);
        $tenant = $ride->tenant ?? $ride->load('tenant')->tenant;
        if (! $ride->prepaid && ! $ride->company_id) { // corrida longa (paga antes) e de empresa (fatura): nao exige credito
            $this->walletService->assertCanAcceptRide($driver->driver, (float) $ride->estimated_fare, (float) ($tenant->platform_commission_pct ?? 15));
        }
        abort_unless($offeredRide && $offeredRide->id === $ride->id, 422, $this->motivoOfertaIndisponivel($ride, $driver));

        // Motorista que já está numa corrida só aceita a próxima se tiver feito 20% do trajeto e não tiver outra na fila.
        $ocupado = Ride::query()->where('driver_id', $driver->id)->whereIn('status', ['accepted', 'driver_arrived', 'in_progress'])->exists();
        $segue = null;
        if ($ocupado) {
            $atual = app(RideChainService::class)->eligibleRide($driver->driver);
            abort_unless($atual, 422, 'Você já está em uma corrida. Só dá para aceitar outra depois de concluir 20% do trajeto e com no máximo uma na fila.');
            $segue = $atual->id;
        }

        DB::transaction(function () use ($ride, $driver, $segue): void {
            $locked = Ride::query()->whereKey($ride->id)->lockForUpdate()->firstOrFail();

            abort_unless($locked->status === 'searching', 422, 'Corrida não está disponível para aceite.');

            $this->transition($locked, 'accepted', [
                'driver_id' => $driver->id,
                'accepted_at' => now(),
                'follows_ride_id' => $segue,
            ]);
        });

        $this->driverLocation->setStatus($driver->id, 'busy');
        $this->offerService->clearPending($driver->id);
        // quem recebeu a mesma corrida ao mesmo tempo deixa de ver a oferta
        MatchDriverJob::liberarOfertas($ride->id, $this->offerService);

        $driverProfile = $driver->driver;
        if ($driverProfile?->current_lat !== null && $driverProfile?->current_lng !== null) {
            $this->driverLocation->update(
                $driverProfile,
                (float) $driverProfile->current_lat,
                (float) $driverProfile->current_lng,
            );
        }

        $this->avisarQuemViaja($ride->fresh());

        return $ride->fresh(self::RIDE_RELATIONS);
    }

    /** Corrida pedida para outra pessoa: manda a ela o link de acompanhamento (SMS) assim que um motorista aceita. */
    private function avisarQuemViaja(Ride $ride): void
    {
        if (! $ride->rider_phone || $ride->rider_notified_at) {
            return;
        }
        try {
            if (! $ride->share_token) {
                $ride->forceFill(['share_token' => \Illuminate\Support\Str::random(32)])->save();
            }
            $quem = trim((string) ($ride->passenger?->name ?? 'Alguém'));
            app(\App\Domains\Auth\Services\SmsGateway::class)->send(
                (string) $ride->rider_phone,
                "Vai de 55: {$quem} pediu uma corrida para você. Acompanhe o motorista em ".url('/t/'.$ride->share_token),
            );
            $ride->forceFill(['rider_notified_at' => now()])->save();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Link de quem viaja nao enviado: '.$e->getMessage());
        }
    }

    public function decline(Ride $ride, User $driver): void
    {
        abort_unless($driver->isDriver(), 403);
        $this->offerService->clearPending($driver->id);
        $this->offerService->markDeclined($ride->id, $driver->id);

        // Com várias ofertas ao mesmo tempo, a recusa de um não troca os outros: só procura mais gente quando ninguém
        // mais está com a oferta aberta.
        if ($ride->status === 'searching' && MatchDriverJob::motoristasComOfertaViva($ride->id, $driver->id) === []) {
            $this->startMatching($ride);
        }
    }

    /** Quanto cobrar de espera: so se a cidade ligou a regra e o passageiro passou da tolerancia. */
    public function taxaDeEspera(Ride $ride): float
    {
        $ride->loadMissing('city');
        $city = $ride->city;
        if (! $city || ! $city->wait_rule_enabled || ! $ride->arrived_at || $ride->prepaid) {
            return 0.0;
        }
        $minutos = (int) ceil(max(0, $ride->arrived_at->diffInSeconds(now(), true)) / 60) - (int) $city->wait_free_min;
        $minutos = max(0, min((int) $city->wait_max_min, $minutos));

        return round($minutos * (float) $city->wait_fee_per_min, 2);
    }

    /** Corrida longa: o motorista so sai depois que o passageiro pagou; "Estou a caminho" marca a saida. */
    public function enRoute(Ride $ride, User $driver): Ride
    {
        $this->assertDriver($ride, $driver);
        abort_unless($ride->status === 'accepted', 422, 'Esta corrida não está aguardando você sair.');
        $this->exigirPagamentoAntecipado($ride);
        if ($ride->en_route_at === null) {
            $ride->update(['en_route_at' => now()]);
            app(\App\Domains\Notifications\Services\PushService::class)->toUser($ride->passenger_id, 'Motorista a caminho', 'O motorista saiu para buscar você.', ['tipo' => 'corrida', 'ride_id' => $ride->id, 'status' => 'accepted']);
        }

        return $ride->fresh(self::RIDE_RELATIONS);
    }

    private function exigirPagamentoAntecipado(Ride $ride): void
    {
        $ride->refresh();
        abort_if($ride->aguardaPagamentoAntecipado(), 422, 'Aguarde o passageiro pagar a corrida (pagamento antecipado). Você será avisado.');
    }

    public function arrive(Ride $ride, User $driver): Ride
    {
        $this->assertDriver($ride, $driver);
        $this->exigirPagamentoAntecipado($ride);
        $this->exigirCorridaAnteriorTerminada($ride);
        $this->transition($ride, 'driver_arrived', ['arrived_at' => now()]);

        return $ride->fresh(self::RIDE_RELATIONS);
    }

    public function start(Ride $ride, User $driver): Ride
    {
        $this->assertDriver($ride, $driver);
        $this->exigirPagamentoAntecipado($ride);
        $this->exigirCorridaAnteriorTerminada($ride);
        $this->transition($ride, 'in_progress', ['started_at' => now(), 'wait_fee' => $this->taxaDeEspera($ride)]);

        return $ride->fresh(self::RIDE_RELATIONS);
    }

    public function complete(Ride $ride, User $driver): Ride
    {
        $this->assertDriver($ride, $driver);

        $ride->load('city', 'tenant');
        $locations = $ride->locations()->orderBy('recorded_at')->get();
        $final = $this->fareCalculator->calculateFromLocations(
            $ride->city,
            $locations,
            $ride->started_at,
        );

        if ($locations->count() < 2 || $final['distance_km'] < 0.1) {
            $final = [
                'distance_km' => (float) ($ride->distance_km ?? 0),
                'duration_min' => $ride->started_at ? now()->diffInMinutes($ride->started_at) : 0,
                'final_fare' => (float) ($ride->estimated_fare ?? 0),
            ];
        }

        // Preco fechado (como no Uber): o passageiro paga o valor que viu antes de pedir a corrida.
        // So recalcula pelo trajeto real quando a corrida nao tem estimativa.
        $estimado = (float) ($ride->estimated_fare ?? 0);
        if ($estimado > 0) {
            $final['final_fare'] = $estimado;
        }

        // tempo de espera (so corrida paga no fim: a corrida longa ja foi paga antes pelo valor combinado)
        if (! $ride->prepaid && (float) $ride->wait_fee > 0) {
            $final['final_fare'] = round((float) $final['final_fare'] + (float) $ride->wait_fee, 2);
        }

        $split = $this->commissionCalculator->split($final['final_fare'], $ride->tenant);

        $this->transition($ride, 'awaiting_payment', [
            'final_fare' => $split['gross'],
            'platform_fee_amount' => $split['platform_fee'],
            'driver_net_amount' => $split['net'],
            'distance_km' => $final['distance_km'],
            'payment_status' => ($ride->prepaid && $ride->payment_status === 'paid') || $ride->company_id ? 'paid' : 'pending',
            ...($ride->company_id ? ['payment_method' => 'company', 'paid_at' => now()] : []),
        ]);

        if (($ride->prepaid || $ride->company_id) && $ride->fresh()->payment_status === 'paid') {
            app(\App\Domains\Payments\Services\RidePaymentService::class)->settlePrepaid($ride);
        }

        // continua "ocupado" se já houver outra corrida na fila (encadeada)
        app(RideChainService::class)->releaseIfFree($driver->id, $this->driverLocation);

        return $ride->fresh(self::RIDE_RELATIONS);
    }

    public function cancel(Ride $ride, User $user, ?string $reason = null): Ride
    {
        $status = $user->isDriver() ? 'canceled_by_driver' : 'canceled_by_passenger';
        $statusAntes = (string) $ride->status;

        // Motorista cancelou antes de iniciar a viagem: a corrida do passageiro NÃO morre,
        // volta a procurar outro motorista (sem repetir quem cancelou), como no Uber.
        if ($user->isDriver() && $ride->driver_id === $user->id && in_array($ride->status, ['accepted', 'driver_arrived'], true)) {
            return $this->reabrirBusca($ride, $user, $reason);
        }

        // Valida ANTES de mexer em qualquer estado: antes, um cancelamento recusado
        // liberava o motorista no Redis e devolvia erro 500, deixando a corrida "presa" na tela.
        try {
            $this->transition($ride, $status, ['canceled_reason' => $reason]);
        } catch (InvalidArgumentException) {
            $fresh = $ride->fresh();
            if ($fresh && str_starts_with((string) $fresh->status, 'canceled')) {
                return $fresh->load(self::RIDE_RELATIONS); // já estava cancelada: resposta idempotente
            }
            abort(422, $fresh?->status === 'awaiting_payment'
                ? 'A corrida já foi finalizada e está aguardando pagamento; não dá mais para cancelar.'
                : 'Esta corrida não pode mais ser cancelada.');
        }

        if ($ride->driver_id) {
            app(RideChainService::class)->releaseIfFree($ride->driver_id, $this->driverLocation);
        }

        app(\App\Domains\Payments\Services\CouponService::class)->liberar($ride);

        // taxa de cancelamento da corrida comum (so passageiro cancelando com motorista ja designado)
        if (! $user->isDriver()) {
            app(\App\Domains\Payments\Services\CancelFeeService::class)->cobrar($ride, $statusAntes);
        }

        // Corrida longa ja paga: devolve tudo, ou tudo menos a taxa se o motorista ja tinha saido
        if ($ride->prepaid && ! $user->isDriver()) {
            $prepago = app(\App\Domains\Payments\Services\PrepaidRideService::class);
            $prepago->devolver($ride, $prepago->taxaDevida($ride, $ride->tenant ?? \App\Models\Tenant::query()->findOrFail($ride->tenant_id)));
        }

        return $ride->fresh(self::RIDE_RELATIONS);
    }

    private function reabrirBusca(Ride $ride, User $driver, ?string $reason): Ride
    {
        DB::transaction(function () use ($ride, $driver, $reason): void {
            $locked = Ride::query()->whereKey($ride->id)->lockForUpdate()->firstOrFail();
            if ($locked->driver_id !== $driver->id || ! in_array($locked->status, ['accepted', 'driver_arrived'], true)) {
                abort(422, 'Esta corrida não pode mais ser cancelada.');
            }
            $locked->update([
                'status' => 'searching',
                'driver_id' => null,
                'accepted_at' => null,
                'en_route_at' => null, // o proximo motorista precisa sair de novo
                'canceled_reason' => $reason ? 'Motorista anterior cancelou: '.$reason : 'Motorista anterior cancelou',
                'requested_at' => now(), // reinicia a janela de busca e a recuperação do app do passageiro
            ]);
        });

        app(RideChainService::class)->releaseIfFree($driver->id, $this->driverLocation);
        $this->offerService->markDeclined($ride->id, $driver->id);
        MatchDriverJob::resetState($ride->id);

        $fresh = $ride->fresh(self::RIDE_RELATIONS);
        event(new RideStatusChanged($fresh));
        $this->startMatching($fresh);

        // Aviso ao passageiro (a busca já recomeçou sozinha).
        app(\App\Domains\Notifications\Services\PushService::class)->toUser(
            $fresh->passenger_id,
            'O motorista cancelou',
            'Já estamos procurando outro motorista para você.',
            ['tipo' => 'corrida', 'ride_id' => $fresh->id, 'status' => 'searching'],
        );

        // Para o app de quem cancelou, a corrida acabou.
        $fresh->setAttribute('status', 'canceled_by_driver');

        return $fresh;
    }

    public function rate(Ride $ride, User $user, int $score, ?string $comment = null): void
    {
        if ($ride->status !== 'completed' || $ride->payment_status !== 'paid') {
            abort(422, 'Só é possível avaliar corridas pagas e concluídas.');
        }

        $ratedBy = $user->isDriver() ? 'driver' : 'passenger';

        $ride->ratings()->updateOrCreate(
            ['rated_by' => $ratedBy],
            ['score' => $score, 'comment' => $comment]
        );

        if ($ratedBy === 'passenger' && $ride->driver_id) {
            $this->recalculateDriverRating($ride->driver_id);
        }
    }

    private function recalculateDriverRating(string $driverId): void
    {
        $avg = Rating::query()
            ->where('rated_by', 'passenger')
            ->whereHas('ride', fn ($q) => $q->where('driver_id', $driverId))
            ->avg('score');

        Driver::query()
            ->where('user_id', $driverId)
            ->update(['rating_avg' => $avg !== null ? round($avg, 2) : 5.0]);
    }

    private function transition(Ride $ride, string $status, array $extra = []): void
    {
        $allowed = [
            'scheduled' => ['searching', 'canceled_by_passenger'],
            'requested' => ['searching', 'canceled_by_passenger'],
            'searching' => ['accepted', 'no_drivers_available', 'canceled_by_passenger'],
            'accepted' => ['driver_arrived', 'canceled_by_passenger', 'canceled_by_driver'],
            'driver_arrived' => ['in_progress', 'canceled_by_passenger', 'canceled_by_driver'],
            'in_progress' => ['awaiting_payment', 'canceled_by_driver'],
            'awaiting_payment' => ['completed'],
        ];

        DB::transaction(function () use ($ride, $status, $extra, $allowed): void {
            // Relê sob lock para revalidar a transição com o status mais recente:
            // evita duas requisições concorrentes (ex: passageiro cancela no instante
            // em que o motorista inicia a corrida) aplicando transições conflitantes.
            $locked = Ride::query()->whereKey($ride->id)->lockForUpdate()->firstOrFail();

            if (! in_array($status, $allowed[$locked->status] ?? [], true)) {
                throw new InvalidArgumentException("Transição inválida: {$locked->status} -> {$status}");
            }

            $locked->update(array_merge(['status' => $status], $extra));
            if (in_array($status, ['canceled_by_passenger', 'canceled_by_driver', 'no_drivers_available'], true)) {
                app(\App\Domains\Payments\Services\CancelFeeService::class)->devolverDivida($locked);
            }
            event(new RideStatusChanged($locked->fresh()));
        });
    }

    /** Corrida encadeada: só começa depois que a anterior (em andamento) for finalizada ou cancelada. */
    private function exigirCorridaAnteriorTerminada(Ride $ride): void
    {
        if (! $ride->follows_ride_id) {
            return;
        }
        $anterior = Ride::query()->whereKey($ride->follows_ride_id)->first();
        abort_if($anterior && in_array($anterior->status, ['accepted', 'driver_arrived', 'in_progress'], true), 422, 'Finalize a corrida em andamento antes de ir para a próxima.');
    }

    /**
     * Progresso das paradas no caminho, marcado pelo motorista durante a viagem.
     * "arrive" = cheguei na parada; "depart" = seguir para a próxima (só depois de ter chegado).
     * As paradas são percorridas na ordem: não dá para marcar a parada 2 sem ter saído da 1.
     */
    public function progressStop(Ride $ride, User $driver, int $index, string $action): Ride
    {
        $this->assertDriver($ride, $driver);
        abort_unless($ride->status === 'in_progress', 422, 'As paradas só podem ser marcadas com a viagem em andamento.');

        DB::transaction(function () use ($ride, $index, $action): void {
            $locked = Ride::query()->whereKey($ride->id)->lockForUpdate()->firstOrFail();
            $stops = array_values((array) ($locked->stops ?? []));
            abort_unless(isset($stops[$index]), 422, 'Parada não encontrada.');

            if ($index > 0) {
                abort_unless(! empty($stops[$index - 1]['left_at']), 422, 'Siga para as paradas na ordem: conclua a anterior primeiro.');
            }

            if ($action === 'arrive') {
                abort_unless(empty($stops[$index]['arrived_at']), 422, 'Você já marcou que chegou nesta parada.');
                $stops[$index]['arrived_at'] = now()->toIso8601String();
            } else {
                abort_unless(! empty($stops[$index]['arrived_at']), 422, 'Marque "cheguei na parada" antes de seguir.');
                abort_unless(empty($stops[$index]['left_at']), 422, 'Você já saiu desta parada.');
                $stops[$index]['left_at'] = now()->toIso8601String();
            }

            $locked->update(['stops' => $stops]);
            event(new RideStatusChanged($locked->fresh()));
        });

        return $ride->fresh(self::RIDE_RELATIONS);
    }

    private function assertDriver(Ride $ride, User $driver): void
    {
        if ($ride->driver_id !== $driver->id) {
            abort(403, 'Corrida não pertence a este motorista.');
        }
    }
}
