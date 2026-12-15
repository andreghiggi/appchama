<?php

namespace App\Http\Controllers\Api;

use App\Domains\Maps\Services\ServiceAreaService;
use App\Domains\Rides\Services\RideService;
use App\Domains\Rides\Services\RideTrackingService;
use App\Http\Controllers\Controller;
use App\Models\Ride;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RideController extends Controller
{
    /** Máximo de paradas no caminho (além do destino final). */
    public const MAX_STOPS = 5;

    public function __construct(
        private RideService $rideService,
        private RideTrackingService $trackingService,
        private ServiceAreaService $serviceArea,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Ride::query()->with([
            'passenger:id,name',
            'driver:user_id,city_id,current_lat,current_lng,is_female_driver,online,rating_avg',
            'driver.user:id,name',
            'city',
        ]);

        if ($request->user()->isPassenger()) {
            $query->where('passenger_id', $request->user()->id);
        } elseif ($request->user()->isDriver()) {
            $query->where('driver_id', $request->user()->id);
        }

        $rides = $query->latest('requested_at')->paginate(20);

        return response()->json($rides);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPassenger(), 403, 'Este telefone está cadastrado como motorista. Para pedir corridas, entre com uma conta de passageiro (outro telefone).');

        $data = $request->validate([
            'city_id' => 'required|uuid',
            'origin_lat' => 'required|numeric',
            'origin_lng' => 'required|numeric',
            'origin_address' => 'nullable|string|max:255',
            'origin_reference' => 'nullable|string|max:120',
            'scheduled_for' => 'nullable|date',
            'coupon_code' => 'nullable|string|max:30',
            'needs' => 'nullable|array|max:5',
            'needs.*' => 'string|in:bagagem,pet,cadeirinha,acessivel,ar',
            'rider_name' => 'nullable|string|max:80',
            'rider_phone' => ['nullable', 'string', 'regex:/^\d{10,13}$/'],
            'pay_preference' => 'nullable|in:app,direct_pix,direct_cash,direct_card_machine,company',
            'cash_change_for' => 'nullable|numeric|min:0|max:10000',
            'destination_lat' => 'required|numeric',
            'destination_lng' => 'required|numeric',
            'destination_address' => 'nullable|string|max:255',
            'stops' => 'nullable|array|max:'.self::MAX_STOPS,
            'stops.*.lat' => 'required_with:stops|numeric',
            'stops.*.lng' => 'required_with:stops|numeric',
            'stops.*.address' => 'nullable|string|max:255',
        ]);

        app(\App\Domains\Auth\Services\TermsService::class)->assertAccepted($request->user());

        $city = \App\Models\City::query()->findOrFail($data['city_id']);

        $this->serviceArea->assertWithinServiceArea(
            (float) $data['origin_lat'],
            (float) $data['origin_lng'],
            $city,
            null,
            'origem da corrida',
        );
        $this->serviceArea->assertWithinServiceArea(
            (float) $data['destination_lat'],
            (float) $data['destination_lng'],
            $city,
            null,
            'destino',
            allowDestinationOnly: true,
        );
        foreach (array_values($data['stops'] ?? []) as $i => $stop) {
            $this->serviceArea->assertWithinServiceArea((float) $stop['lat'], (float) $stop['lng'], $city, null, 'parada '.($i + 1), allowDestinationOnly: true);
        }

        $ride = $this->rideService->request($request->user(), $data);

        return response()->json($this->trackingService->mergeIntoRide($ride), 202);
    }

    public function estimate(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPassenger(), 403, 'Este telefone está cadastrado como motorista. Para pedir corridas, entre com uma conta de passageiro (outro telefone).');

        // GET: as paradas vão em "stops" como JSON ([{"lat":..,"lng":..,"address":".."}, ...])
        if (is_string($request->query('stops'))) {
            $decodificadas = json_decode((string) $request->query('stops'), true);
            $request->merge(['stops' => is_array($decodificadas) ? $decodificadas : []]);
        }

        $data = $request->validate([
            'city_id' => 'required|uuid',
            'origin_lat' => 'required|numeric',
            'origin_lng' => 'required|numeric',
            'destination_lat' => 'required|numeric',
            'destination_lng' => 'required|numeric',
            'stops' => 'nullable|array|max:'.self::MAX_STOPS,
            'stops.*.lat' => 'required_with:stops|numeric',
            'stops.*.lng' => 'required_with:stops|numeric',
            'stops.*.address' => 'nullable|string|max:255',
        ]);

        $city = \App\Models\City::query()->findOrFail($data['city_id']);

        $this->serviceArea->assertWithinServiceArea(
            (float) $data['origin_lat'],
            (float) $data['origin_lng'],
            $city,
            null,
            'origem da corrida',
        );
        $this->serviceArea->assertWithinServiceArea(
            (float) $data['destination_lat'],
            (float) $data['destination_lng'],
            $city,
            null,
            'destino',
            allowDestinationOnly: true,
        );
        foreach (array_values($data['stops'] ?? []) as $i => $stop) {
            $this->serviceArea->assertWithinServiceArea((float) $stop['lat'], (float) $stop['lng'], $city, null, 'parada '.($i + 1), allowDestinationOnly: true);
        }

        $estimate = app(\App\Domains\Rides\Services\FareCalculatorService::class)->estimate(
            (float) $data['origin_lat'],
            (float) $data['origin_lng'],
            (float) $data['destination_lat'],
            (float) $data['destination_lng'],
            $city,
            array_values($data['stops'] ?? []),
        );

        $tenant = $request->user()->tenant;
        $prepago = app(\App\Domains\Payments\Services\PrepaidRideService::class);
        $estimate['prepaid'] = $tenant ? $prepago->exige($tenant, (float) ($estimate['distance_km'] ?? 0)) : false;
        $estimate['prepay_km'] = $tenant ? $prepago->limiteKm($tenant) : 0;
        $estimate['prepay_cancel_fee'] = $tenant ? $prepago->taxaCancelamento($tenant) : 0;
        $cancelFee = app(\App\Domains\Payments\Services\CancelFeeService::class);
        $estimate['cancel_debt'] = $cancelFee->divida($request->user()); // taxa de cancelamento anterior, somada ao pedir
        $estimate['cancel_fee_amount'] = $cancelFee->ativa($tenant) ? round((float) $tenant->cancel_fee_amount, 2) : 0;
        $estimate['cancel_fee_grace_min'] = (int) ($tenant->cancel_fee_grace_min ?? 2);

        return response()->json($estimate);
    }

    /**
     * Corrida em andamento do usuário autenticado, usada pelos apps para
     * retomar o acompanhamento depois de um recarregamento de página.
     */
    public function active(Request $request): JsonResponse
    {
        $user = $request->user();

        // Corrida real nunca dura horas; o teto evita que uma corrida
        // abandonada em testes sequestre a tela ao abrir o app.
        $query = Ride::query()
            ->with([
                'passenger:id,name,phone',
                'driver:user_id,city_id,current_lat,current_lng,is_female_driver,online,rating_avg',
                'driver.user:id,name,phone',
                'driver.vehicles',
                'driver.city:id,departure_lat,departure_lng',
                'city',
                'ratings',
            ])
            ->where('requested_at', '>=', now()->subHours(6));

        if ($user->isDriver()) {
            // Pagamento pelo app termina sozinho, então não volta à tela. Pagamento direto só termina com a
            // confirmação do motorista: se ele saiu da tela (ou fechou o app), a corrida precisa voltar.
            $query->where('driver_id', $user->id)
                ->where(function ($q): void {
                    $q->whereIn('status', ['accepted', 'driver_arrived', 'in_progress'])
                        ->orWhere(function ($direto): void {
                            $direto->where('status', 'awaiting_payment')->where('payment_method', 'direct_driver');
                        });
                })
                // com corrida encadeada, a que está em andamento vem primeiro e a que falta confirmar por último
                ->orderByRaw("case status when 'in_progress' then 0 when 'driver_arrived' then 1 when 'accepted' then 2 else 3 end");
        } else {
            $query->where('passenger_id', $user->id)
                ->where(function ($q): void {
                    $q->whereIn('status', ['accepted', 'driver_arrived', 'in_progress', 'awaiting_payment'])
                        ->orWhere(function ($searching): void {
                            $searching->where('status', 'searching')
                                ->where('requested_at', '>=', now()->subMinutes(10));
                        });
                });
        }

        $ride = $query->latest('requested_at')->first();

        if (! $ride) {
            return response()->json(['ride' => null]);
        }

        $proxima = null;
        if ($user->isDriver() && $ride->status === 'in_progress') {
            $n = Ride::query()->with('passenger:id,name')->where('driver_id', $user->id)->where('follows_ride_id', $ride->id)
                ->whereIn('status', ['accepted', 'driver_arrived'])->first();
            $proxima = $n ? [
                'id' => $n->id,
                'origin_address' => $n->origin_address,
                'destination_address' => $n->destination_address,
                'estimated_fare' => $n->estimated_fare,
                'passenger_name' => $n->passenger?->name,
            ] : null;
        }

        return response()->json([
            'ride' => $this->trackingService->mergeIntoRide($ride),
            'next_ride' => $proxima,
        ]);
    }

    public function show(Ride $ride): JsonResponse
    {
        $this->authorizeRide(request()->user(), $ride);

        $ride->load(['ratings']);

        return response()->json($this->trackingService->mergeIntoRide($ride));
    }

    public function accept(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->isDriver(), 403);

        $ride = $this->rideService->accept($ride, $request->user());

        return response()->json($this->trackingService->mergeIntoRide($ride));
    }

    public function decline(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->isDriver(), 403);
        $this->rideService->decline($ride, $request->user());

        return response()->json(['message' => 'Corrida recusada.']);
    }

    public function arrive(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->isDriver(), 403);

        $ride = $this->rideService->arrive($ride, $request->user());

        return response()->json($this->trackingService->mergeIntoRide($ride));
    }

    public function enRoute(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->isDriver(), 403);

        return response()->json($this->trackingService->mergeIntoRide($this->rideService->enRoute($ride, $request->user())));
    }

    public function arriveStop(Ride $ride, int $index, Request $request): JsonResponse
    {
        abort_unless($request->user()->isDriver(), 403);

        return response()->json($this->trackingService->mergeIntoRide($this->rideService->progressStop($ride, $request->user(), $index, 'arrive')));
    }

    public function departStop(Ride $ride, int $index, Request $request): JsonResponse
    {
        abort_unless($request->user()->isDriver(), 403);

        return response()->json($this->trackingService->mergeIntoRide($this->rideService->progressStop($ride, $request->user(), $index, 'depart')));
    }

    public function start(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->isDriver(), 403);

        $ride = $this->rideService->start($ride, $request->user());

        return response()->json($this->trackingService->mergeIntoRide($ride));
    }

    public function complete(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->isDriver(), 403);

        $ride = $this->rideService->complete($ride, $request->user());

        return response()->json($this->trackingService->mergeIntoRide($ride));
    }

    public function cancel(Ride $ride, Request $request): JsonResponse
    {
        $this->authorizeRide($request->user(), $ride);

        $data = $request->validate(['reason' => 'nullable|string|max:255']);

        $ride = $this->rideService->cancel($ride, $request->user(), $data['reason'] ?? null);

        return response()->json($this->trackingService->mergeIntoRide($ride));
    }

    public function rate(Ride $ride, Request $request): JsonResponse
    {
        $this->authorizeRide($request->user(), $ride);

        $data = $request->validate([
            'score' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:255',
        ]);

        $this->rideService->rate($ride, $request->user(), $data['score'], $data['comment'] ?? null);

        return response()->json(['message' => 'Avaliação registrada.']);
    }

    private function authorizeRide($user, Ride $ride): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($user->id !== $ride->passenger_id && $user->id !== $ride->driver_id) {
            abort(403);
        }
    }
}
