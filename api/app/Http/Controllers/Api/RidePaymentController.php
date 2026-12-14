<?php

namespace App\Http\Controllers\Api;

use App\Domains\Payments\Services\RidePaymentService;
use App\Domains\Rides\Services\RideTrackingService;
use App\Http\Controllers\Controller;
use App\Models\Ride;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RidePaymentController extends Controller
{
    public function __construct(
        private RidePaymentService $payments,
        private RideTrackingService $trackingService,
    ) {}

    public function show(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->id === $ride->passenger_id, 403);

        return response()->json($this->payments->paymentStatus($ride));
    }

    public function pay(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->id === $ride->passenger_id, 403);

        $data = $request->validate([
            'method' => 'required|in:pix,credit_card',
            'success_url' => 'nullable|url',
            'cancel_url' => 'nullable|url',
        ]);

        $result = $this->payments->initiatePayment(
            $ride,
            $data['method'],
            $data['success_url'] ?? null,
            $data['cancel_url'] ?? null,
        );

        $response = $this->payments->paymentStatus($ride->fresh());

        if (isset($result['pix_qr_code'])) {
            $response['pix_qr_code'] = $result['pix_qr_code'];
            $response['pix_copy_paste'] = $result['pix_copy_paste'];
        }

        if (isset($result['checkout_url'])) {
            $response['checkout_url'] = $result['checkout_url'];
        }

        return response()->json($response);
    }

    public function chooseMethod(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->id === $ride->passenger_id, 403);

        $data = $request->validate([
            'method' => 'required|in:direct_driver',
            'direct_method' => 'nullable|in:pix,cash,card_machine',
            'change_for' => 'nullable|numeric|min:0|max:10000',
        ]);

        return response()->json(
            $this->payments->choosePaymentMethod($ride, $data['method'], $data['direct_method'] ?? null, isset($data['change_for']) ? (float) $data['change_for'] : null),
        );
    }

    public function confirmDirect(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->id === $ride->driver_id, 403);

        $data = $request->validate(['direct_method' => 'nullable|in:pix,cash,card_machine']);
        $updated = $this->payments->confirmDirectPayment($ride, $data['direct_method'] ?? null);

        return response()->json($this->trackingService->mergeIntoRide($updated));
    }

    /** Pix direto: o motorista mostra o QR com o valor exato da corrida; o dinheiro cai na conta dele, sem passar pelo Asaas. */
    public function directPix(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->id === $ride->driver_id, 403);
        abort_unless(in_array($ride->status, ['in_progress', 'awaiting_payment'], true), 422, 'A corrida ainda não terminou.');
        $driver = $request->user()->driver;
        abort_unless($driver?->payout_pix_key, 422, 'Cadastre sua chave Pix na carteira para receber por Pix direto.');

        $valor = (float) ($ride->final_fare ?? $ride->estimated_fare ?? 0);
        abort_unless($valor > 0, 422, 'Corrida sem valor.');
        $payload = \App\Domains\Payments\Services\PixCopiaECola::payload(
            (string) $driver->payout_pix_key, $valor, (string) $request->user()->name, (string) ($ride->city?->name ?? 'BRASIL'), 'VAIDE'.substr(str_replace('-', '', $ride->id), 0, 20),
        );

        return response()->json([
            'amount' => round($valor, 2),
            'copy_paste' => $payload,
            'qr_matrix' => \App\Domains\Payments\Services\PixCopiaECola::matriz($payload),
        ]);
    }

    public function cancel(Ride $ride, Request $request): JsonResponse
    {
        abort_unless($request->user()->id === $ride->passenger_id, 403);

        return response()->json($this->payments->cancelPendingPayment($ride));
    }
}
