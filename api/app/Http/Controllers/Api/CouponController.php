<?php

namespace App\Http\Controllers\Api;

use App\Domains\Payments\Services\CouponService;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function __construct(private CouponService $cupons) {}

    /** Mostra o desconto antes de pedir a corrida. */
    public function validar(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPassenger(), 403);
        $d = $request->validate(['code' => 'required|string|max:30', 'fare' => 'required|numeric|min:0', 'city_id' => 'nullable|uuid']);
        $r = $this->cupons->validar($request->user(), $d['code'], (float) $d['fare'], $d['city_id'] ?? null);

        return response()->json(['code' => $r['coupon']->code, 'discount' => $r['discount'], 'pay' => round(max(1, (float) $d['fare'] - $r['discount']), 2), 'description' => $r['coupon']->description]);
    }

    /** Codigo de indicacao do passageiro (gera na primeira vez) e o texto pronto para compartilhar. */
    public function indicacao(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPassenger(), 403);
        $codigo = $this->cupons->codigoDeIndicacao($request->user());
        $valor = (float) ($request->user()->tenant?->referral_discount ?? 5);

        return response()->json(['code' => $codigo, 'discount' => $valor, 'already_referred' => (bool) $request->user()->referred_by]);
    }

    public function usarIndicacao(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPassenger(), 403);
        $d = $request->validate(['code' => 'required|string|max:12']);
        $c = $this->cupons->usarIndicacao($request->user(), $d['code']);

        return response()->json(['coupon' => $c->code, 'discount' => (float) $c->value], 201);
    }

    /** A conta empresa desta pessoa (se o telefone estiver autorizado): o app mostra "Pagar pela empresa". */
    public function empresa(Request $request): JsonResponse
    {
        $c = app(\App\Domains\Payments\Services\CompanyAccountService::class)->daPessoa($request->user());

        return response()->json(['company' => $c ? ['id' => $c->id, 'name' => $c->name, 'monthly_limit' => $c->monthly_limit !== null ? (float) $c->monthly_limit : null, 'used' => $c->consumoDoMes()] : null]);
    }

    /** Cupons pessoais ainda disponiveis (de indicacao). */
    public function meus(Request $request): JsonResponse
    {
        $lista = Coupon::query()->where('user_id', $request->user()->id)->where('active', true)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get()
            ->filter(fn (Coupon $c) => CouponRedemption::query()->where('coupon_id', $c->id)->whereIn('status', ['reserved', 'used'])->count() < max(1, (int) ($c->max_uses ?? 1)))
            ->map(fn (Coupon $c) => ['code' => $c->code, 'description' => $c->description, 'discount' => (float) $c->value, 'expires_at' => $c->expires_at?->toIso8601String()])->values();

        return response()->json(['data' => $lista]);
    }
}
