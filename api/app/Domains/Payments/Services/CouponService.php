<?php

namespace App\Domains\Payments\Services;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Ride;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Cupom de desconto e indicacao. O desconto vale so para pagamento pelo app (Pix/cartao) e quem banca e a plataforma, nunca o
 * motorista: o limite e a parte dos socios na comissao (comissao menos os 7% do Wanderley), com folga de 25% para a tarifa do Asaas.
 */
class CouponService
{
    public function normalizar(string $codigo): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
    }

    /** Desconto maximo permitido para uma corrida (em R$). */
    public function tetoDaCorrida(Tenant $tenant, float $tarifa): float
    {
        $comissao = (float) ($tenant->platform_commission_pct ?? 15);
        $primario = (float) ($tenant->fee_primary_pct ?? 7);

        return round(max(0, $tarifa * (($comissao - $primario) / 100) * 0.75), 2);
    }

    /**
     * @return array{coupon: Coupon, discount: float}
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException 422 com a razao em portugues
     */
    public function validar(User $user, string $codigo, float $tarifa, ?string $cityId = null): array
    {
        $codigo = $this->normalizar($codigo);
        $tenant = $user->tenant ?? Tenant::query()->findOrFail($user->tenant_id);
        $c = Coupon::query()->where('tenant_id', $user->tenant_id)->where('code', $codigo)->first();
        abort_unless($c && $c->active, 422, 'Cupom não encontrado.');
        abort_if($c->user_id && $c->user_id !== $user->id, 422, 'Cupom não encontrado.');
        abort_if($c->starts_at && $c->starts_at->isFuture(), 422, 'Este cupom ainda não começou.');
        abort_if($c->expires_at && $c->expires_at->isPast(), 422, 'Este cupom venceu.');
        abort_if($c->city_id && $cityId && $c->city_id !== $cityId, 422, 'Este cupom não vale nesta cidade.');

        $usos = CouponRedemption::query()->where('coupon_id', $c->id)->whereIn('status', ['reserved', 'used']);
        abort_if($c->max_uses !== null && (clone $usos)->count() >= $c->max_uses, 422, 'Este cupom já esgotou.');
        abort_if((clone $usos)->where('user_id', $user->id)->count() >= max(1, (int) $c->per_user_limit), 422, 'Você já usou este cupom.');
        if ($c->first_ride_only) {
            abort_if(Ride::query()->where('passenger_id', $user->id)->where('status', 'completed')->exists(), 422, 'Este cupom vale só para a primeira corrida.');
        }

        $bruto = $c->kind === 'percent' ? $tarifa * ((float) $c->value / 100) : (float) $c->value;
        if ($c->kind === 'percent' && $c->max_discount !== null) {
            $bruto = min($bruto, (float) $c->max_discount);
        }
        $desconto = round(min($bruto, $this->tetoDaCorrida($tenant, $tarifa), max(0, $tarifa - 1)), 2);
        abort_unless($desconto > 0, 422, 'Este cupom não dá desconto nesta corrida.');

        return ['coupon' => $c, 'discount' => $desconto];
    }

    /** Reserva o uso para a corrida (libera se ela for cancelada). */
    public function reservar(Ride $ride, Coupon $c, float $desconto): void
    {
        CouponRedemption::query()->create(['tenant_id' => $ride->tenant_id, 'coupon_id' => $c->id, 'user_id' => $ride->passenger_id, 'ride_id' => $ride->id, 'amount' => $desconto, 'status' => 'reserved']);
        $ride->forceFill(['coupon_id' => $c->id, 'discount_amount' => $desconto])->save();
    }

    public function liberar(Ride $ride): void
    {
        CouponRedemption::query()->where('ride_id', $ride->id)->where('status', 'reserved')->update(['status' => 'released']);
    }

    /** Corrida concluida: o uso vale de vez e a indicacao premia quem indicou. */
    public function consumir(Ride $ride): void
    {
        CouponRedemption::query()->where('ride_id', $ride->id)->where('status', 'reserved')->update(['status' => 'used']);
        $this->premiarIndicador($ride);
    }

    /** Valor que o passageiro realmente paga (corrida menos desconto). */
    public function valorCobrado(Ride $ride): float
    {
        $tarifa = (float) ($ride->final_fare ?? $ride->estimated_fare ?? 0);

        return round(max(1, $tarifa - (float) $ride->discount_amount), 2);
    }

    // ---- indicacao

    public function codigoDeIndicacao(User $user): string
    {
        if ($user->referral_code) {
            return $user->referral_code;
        }
        do {
            $codigo = strtoupper(Str::random(6));
        } while (User::withoutGlobalScopes()->where('referral_code', $codigo)->exists());
        $user->forceFill(['referral_code' => $codigo])->save();

        return $codigo;
    }

    /** O novo passageiro digita o codigo do amigo: ganha um cupom de primeira corrida. */
    public function usarIndicacao(User $novo, string $codigo): Coupon
    {
        $codigo = $this->normalizar($codigo);
        abort_if($novo->referred_by, 422, 'Você já usou um código de indicação.');
        abort_if(Ride::query()->where('passenger_id', $novo->id)->where('status', 'completed')->exists(), 422, 'O código de indicação vale só antes da primeira corrida.');
        $indicador = User::withoutGlobalScopes()->where('tenant_id', $novo->tenant_id)->where('role', 'passenger')->where('referral_code', $codigo)->first();
        abort_unless($indicador && $indicador->id !== $novo->id, 422, 'Código de indicação não encontrado.');

        $valor = (float) (Tenant::query()->find($novo->tenant_id)?->referral_discount ?? 5);
        $novo->forceFill(['referred_by' => $indicador->id])->save();

        return $this->criarDeIndicacao($novo, $valor, 'Indicação de '.explode(' ', trim((string) $indicador->name))[0], true);
    }

    private function premiarIndicador(Ride $ride): void
    {
        $passageiro = User::withoutGlobalScopes()->find($ride->passenger_id);
        if (! $passageiro?->referred_by) {
            return;
        }
        // so na primeira corrida concluida do indicado
        if (Ride::withoutGlobalScopes()->where('passenger_id', $passageiro->id)->where('status', 'completed')->where('id', '!=', $ride->id)->exists()) {
            return;
        }
        $indicador = User::withoutGlobalScopes()->find($passageiro->referred_by);
        if (! $indicador) {
            return;
        }
        $valor = (float) (Tenant::query()->find($ride->tenant_id)?->referral_discount ?? 5);
        $this->criarDeIndicacao($indicador, $valor, 'Premio por indicar '.explode(' ', trim((string) $passageiro->name))[0], false);
    }

    private function criarDeIndicacao(User $dono, float $valor, string $descricao, bool $primeiraCorrida): Coupon
    {
        return Coupon::query()->create([
            'tenant_id' => $dono->tenant_id, 'code' => 'IND'.strtoupper(Str::random(7)), 'description' => $descricao, 'kind' => 'fixed', 'value' => $valor,
            'max_uses' => 1, 'per_user_limit' => 1, 'user_id' => $dono->id, 'first_ride_only' => $primeiraCorrida, 'expires_at' => now()->addDays(60), 'active' => true,
        ]);
    }
}
