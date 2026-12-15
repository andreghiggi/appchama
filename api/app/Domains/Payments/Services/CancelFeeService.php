<?php

namespace App\Domains\Payments\Services;

use App\Models\Ride;
use App\Models\Tenant;
use App\Models\User;

/**
 * Taxa de cancelamento da corrida comum (a de corrida longa e outra, ver PrepaidRideService).
 * Cobrada do passageiro que cancela depois de o motorista aceitar (passada a tolerancia) ou ja ter chegado.
 * Nao cobra na hora: vira "divida" do passageiro e e somada na proxima corrida dele, paga junto. Se essa
 * corrida for cancelada ou ficar sem motorista, a divida volta. Desligada por padrao (tenants.cancel_fee_enabled).
 */
class CancelFeeService
{
    public function ativa(?Tenant $tenant): bool
    {
        return (bool) ($tenant?->cancel_fee_enabled) && (float) ($tenant->cancel_fee_amount ?? 0) > 0;
    }

    /** Quanto o passageiro deve de cancelamentos anteriores (0 se a regra estiver desligada). */
    public function divida(User $passenger): float
    {
        return $this->ativa($passenger->tenant) ? round(max(0, (float) $passenger->cancel_debt), 2) : 0.0;
    }

    /** Valor da taxa para este cancelamento, ou 0 se nao cobra. $statusAntes = status da corrida antes de cancelar. */
    public function taxaDevida(Ride $ride, Tenant $tenant, string $statusAntes): float
    {
        if (! $this->ativa($tenant) || $ride->prepaid || $ride->company_id) {
            return 0.0;
        }
        if ($statusAntes === 'driver_arrived') {
            return $this->limitar($ride, $tenant);
        }
        if ($statusAntes === 'accepted' && $ride->accepted_at
            && $ride->accepted_at->lte(now()->subMinutes((int) ($tenant->cancel_fee_grace_min ?? 2)))) {
            return $this->limitar($ride, $tenant);
        }

        return 0.0;
    }

    private function limitar(Ride $ride, Tenant $tenant): float
    {
        $fee = round((float) $tenant->cancel_fee_amount, 2);
        $tarifa = (float) $ride->estimated_fare;

        return round($tarifa > 0 ? min($fee, $tarifa) : $fee, 2);
    }

    /** Passageiro cancelou: registra a taxa na corrida e na divida dele. */
    public function cobrar(Ride $ride, string $statusAntes): float
    {
        $tenant = $ride->tenant ?? Tenant::query()->find($ride->tenant_id);
        $taxa = $tenant ? $this->taxaDevida($ride, $tenant, $statusAntes) : 0.0;
        if ($taxa > 0) {
            Ride::query()->whereKey($ride->id)->update(['cancel_fee_charged' => $taxa]);
            User::query()->whereKey($ride->passenger_id)->increment('cancel_debt', $taxa);
        }

        return $taxa;
    }

    /** Pedido novo: a divida entra na tarifa e e zerada; devolve o valor somado. */
    public function somarNaCorrida(User $passenger, bool $permitido): float
    {
        $divida = $permitido ? $this->divida($passenger) : 0.0;
        if ($divida > 0) {
            User::query()->whereKey($passenger->id)->update(['cancel_debt' => 0]);
        }

        return $divida;
    }

    /** Corrida morreu sem ser feita (cancelada/sem motorista): a divida carregada volta para o passageiro. */
    public function devolverDivida(Ride $ride): void
    {
        $carregada = (float) $ride->cancel_debt_amount;
        if ($carregada > 0) {
            User::query()->whereKey($ride->passenger_id)->increment('cancel_debt', $carregada);
            Ride::query()->whereKey($ride->id)->update(['cancel_debt_amount' => 0]);
        }
    }
}
