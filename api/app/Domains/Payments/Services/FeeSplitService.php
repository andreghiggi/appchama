<?php

namespace App\Domains\Payments\Services;

use App\Models\Ride;
use App\Models\RideFeeSplit;
use App\Models\RidePayment;

/**
 * Divide a comissao de cada corrida paga: o Wanderley fica com fee_primary_pct (7%) do valor da corrida e os socios com o resto
 * da comissao (8%). A tarifa do Asaas (so no pagamento pelo app) e dividida na proporcao 7/15 e 8/15; a sobra de centavos fica
 * com os socios. O motorista sempre recebe os 85% inteiros. Roda uma vez por corrida (ride_id unico).
 */
class FeeSplitService
{
    /** @return array{primary: float, partners: float, asaas_fee: float} */
    public function calculate(float $gross, float $feeTotal, float $primaryPct, float $asaasFee): array
    {
        $gross = round($gross, 2);
        $feeTotal = round($feeTotal, 2);
        $asaasFee = max(0.0, round($asaasFee, 2));
        $primaryBase = round($gross * ($primaryPct / 100), 2);
        // parte da tarifa que cabe ao Wanderley: proporcional a sua fatia da comissao
        $primaryShareOfFee = $feeTotal > 0 ? $primaryBase / $feeTotal : 0.0;
        $primary = max(0.0, round($primaryBase - $asaasFee * $primaryShareOfFee, 2));
        $partners = round($feeTotal - $asaasFee - $primary, 2); // sobra de centavos fica com os socios

        return ['primary' => $primary, 'partners' => $partners, 'asaas_fee' => $asaasFee];
    }

    public function record(Ride $ride, string $method): ?RideFeeSplit
    {
        if (RideFeeSplit::query()->where('ride_id', $ride->id)->exists()) {
            return null; // ja registrado (webhook repetido, motorista tocou duas vezes)
        }

        $ride->loadMissing('tenant');
        $gross = (float) $ride->final_fare;
        // cupom: quem banca o desconto e a plataforma, tirado da parte dos socios
        $fee = (float) $ride->platform_fee_amount - (float) $ride->discount_amount;
        if ($gross <= 0 || $fee <= 0) {
            return null;
        }

        $asaasFee = in_array($method, ['pix', 'credit_card'], true) ? $this->asaasFee($ride, $gross) : 0.0;
        $parts = $this->calculate($gross, $fee, (float) ($ride->tenant?->fee_primary_pct ?? 7), $asaasFee);

        return RideFeeSplit::query()->create([
            'tenant_id' => $ride->tenant_id,
            'ride_id' => $ride->id,
            'method' => $method,
            'gross' => $gross,
            'fee_total' => $fee,
            'asaas_fee' => $parts['asaas_fee'],
            'primary_amount' => $parts['primary'],
            'partners_amount' => $parts['partners'],
            'primary_status' => 'pending',
        ]);
    }

    /** Tarifa real da cobranca (valor bruto menos o liquido que o Asaas informou); 0 se o Asaas nao informou. */
    private function asaasFee(Ride $ride, float $gross): float
    {
        $payment = RidePayment::query()->where('ride_id', $ride->id)->where('status', 'paid')->latest()->first();
        $payload = (array) ($payment?->payload ?? []);
        foreach ([['webhook', 'payment', 'netValue'], ['payment', 'netValue'], ['netValue']] as $path) {
            $v = data_get($payload, implode('.', $path));
            if (is_numeric($v) && (float) $v > 0 && (float) $v <= $gross) {
                return round($gross - (float) $v, 2);
            }
        }

        return 0.0;
    }
}
