<?php

namespace App\Domains\Payments\Services;

use App\Models\Ride;
use App\Models\RidePayment;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

/** Corrida longa (acima do limite do painel): paga antes de o motorista sair. Aqui: regra e devolucao. */
class PrepaidRideService
{
    public function __construct(private AsaasClient $asaas) {}

    public function limiteKm(Tenant $tenant): int
    {
        return max(0, (int) ($tenant->prepay_km ?? 100));
    }

    public function taxaCancelamento(Tenant $tenant): float
    {
        return round(max(0, (float) ($tenant->prepay_cancel_fee ?? 10)), 2);
    }

    public function exige(Tenant $tenant, float $distanciaKm): bool
    {
        $limite = $this->limiteKm($tenant);

        return $limite > 0 && $distanciaKm > $limite;
    }

    /** Valor que fica com a plataforma quando o passageiro cancela: so se o motorista ja tinha saido ("Estou a caminho"). */
    public function taxaDevida(Ride $ride, Tenant $tenant): float
    {
        if ($ride->en_route_at === null) {
            return 0.0;
        }
        $pago = (float) ($ride->final_fare ?? $ride->estimated_fare ?? 0);

        return round(min($this->taxaCancelamento($tenant), $pago), 2);
    }

    /**
     * Devolve o que o passageiro pagou antes (tudo, ou tudo menos a taxa). Idempotente: so devolve uma vez.
     *
     * @return float quanto foi devolvido (0 se nao havia pagamento)
     */
    public function devolver(Ride $ride, float $taxa = 0.0): float
    {
        $ride->refresh();
        if (! $ride->prepaid || $ride->payment_status !== 'paid' || $ride->refunded_amount !== null) {
            return 0.0;
        }

        $pagamento = RidePayment::query()->where('ride_id', $ride->id)->where('status', 'paid')->whereIn('method', ['pix', 'credit_card'])->latest()->first();
        if (! $pagamento) {
            return 0.0;
        }

        $valor = round(max(0, (float) $pagamento->amount - $taxa), 2);
        $tenant = $ride->tenant ?? Tenant::query()->findOrFail($ride->tenant_id);

        if ($valor > 0 && $pagamento->asaas_payment_id) {
            try {
                $this->asaas->post("/payments/{$pagamento->asaas_payment_id}/refund", [
                    'value' => $valor,
                    'description' => 'Corrida cancelada #'.substr($ride->id, 0, 8),
                ], $tenant);
            } catch (\Throwable $e) {
                // nao marca como devolvido: a equipe ve no log e pode devolver pelo painel do Asaas
                Log::error('prepaid.devolucao_falhou', ['ride_id' => $ride->id, 'valor' => $valor, 'erro' => $e->getMessage()]);
                throw $e;
            }
        }

        $pagamento->update(['status' => $taxa > 0 ? 'partially_refunded' : 'refunded']);
        $ride->update(['refunded_amount' => $valor, 'payment_status' => 'refunded']);

        return $valor;
    }
}
