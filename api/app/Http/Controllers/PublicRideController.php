<?php

namespace App\Http\Controllers;

use App\Models\Ride;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Paginas abertas (sem login): acompanhar a viagem pelo link e recibo assinado. */
class PublicRideController extends Controller
{
    private function achar(string $token): Ride
    {
        return Ride::withoutGlobalScopes()->where('share_token', $token)->with(['passenger', 'driver.user', 'driver.vehicles'])->firstOrFail();
    }

    public function track(string $token): Response
    {
        $ride = $this->achar($token);

        return response()->view('acompanhar', ['token' => $token, 'dados' => $this->dados($ride)]);
    }

    public function trackJson(string $token): JsonResponse
    {
        return response()->json($this->dados($this->achar($token)));
    }

    public function receipt(string $ride): Response
    {
        $r = Ride::withoutGlobalScopes()->with(['passenger', 'driver.user', 'driver.vehicles'])->findOrFail($ride);
        abort_unless($r->status === 'completed', 404);

        return response()->view('recibo', ['ride' => $r, 'tenant' => $r->tenant]);
    }

    /** @return array<string, mixed> */
    private function dados(Ride $ride): array
    {
        $motorista = $ride->driver;
        $veiculo = $motorista?->vehicles?->first();
        $rotulos = [
            'searching' => 'Procurando motorista', 'requested' => 'Procurando motorista', 'accepted' => 'Motorista a caminho',
            'driver_arrived' => 'Motorista chegou ao embarque', 'in_progress' => 'Viagem em andamento',
            'awaiting_payment' => 'Chegou ao destino', 'completed' => 'Viagem concluída', 'canceled_by_driver' => 'Viagem cancelada', 'canceled_by_passenger' => 'Viagem cancelada',
        ];

        return [
            'status' => $ride->status,
            'status_label' => $rotulos[$ride->status] ?? $ride->status,
            'terminou' => in_array($ride->status, ['completed', 'canceled_by_driver', 'canceled_by_passenger'], true),
            'passageiro' => explode(' ', trim((string) $ride->passenger?->name))[0] ?: 'Passageiro',
            'motorista' => $motorista?->user?->name,
            'veiculo' => $veiculo ? trim("{$veiculo->model} {$veiculo->color}") : null,
            'placa' => $veiculo?->plate,
            'origem' => $ride->origin_address,
            'destino' => $ride->destination_address,
            'lat' => $motorista?->current_lat !== null ? (float) $motorista->current_lat : null,
            'lng' => $motorista?->current_lng !== null ? (float) $motorista->current_lng : null,
            'atualizado' => now()->format('H:i:s'),
        ];
    }
}
