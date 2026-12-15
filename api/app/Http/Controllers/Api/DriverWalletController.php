<?php

namespace App\Http\Controllers\Api;

use App\Domains\Payments\Services\DriverWalletService;
use App\Domains\Payments\Services\DriverWithdrawalService;
use App\Domains\Payments\Services\EarningsReportService;
use App\Http\Controllers\Controller;
use App\Models\DriverWithdrawal;
use App\Domains\Payments\Services\DriverWalletRechargeService;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DriverWalletController extends Controller
{
    public function __construct(
        private DriverWalletService $walletService,
        private DriverWithdrawalService $withdrawalService,
        private DriverWalletRechargeService $rechargeService,
        private EarningsReportService $earningsReport,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403);

        $summary = $this->walletService->summaryForDriver($driver);

        return response()->json([
            ...$summary,
            'payout_pix_key' => $driver->payout_pix_key,
            'payout_pix_key_type' => $driver->payout_pix_key_type,
            'has_card_machine' => (bool) $driver->has_card_machine,
            'accepts_needs' => array_values((array) ($driver->accepts_needs ?? [])),
            'withdraw_quote' => $this->withdrawalService->quote($driver, Tenant::query()->findOrFail($driver->user->tenant_id)),
            'needs_cpf' => blank($request->user()->cpf),
        ]);
    }

    public function updatePayoutAccount(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403);

        $data = $request->validate([
            'pix_key' => 'required|string|max:120',
            'pix_key_type' => 'required|in:CPF,CNPJ,EMAIL,PHONE,EVP',
            'has_card_machine' => 'nullable|boolean',
        ]);

        $driver->update([
            'payout_pix_key' => $data['pix_key'],
            'payout_pix_key_type' => $data['pix_key_type'],
            ...(array_key_exists('has_card_machine', $data) ? ['has_card_machine' => (bool) $data['has_card_machine']] : []),
        ]);

        return response()->json(['message' => 'Chave Pix atualizada.']);
    }

    /** O que o motorista atende (bagagem, pet, cadeirinha, acessibilidade, ar). Corrida com essas necessidades so chega a quem atende. */
    public function updateAcceptedNeeds(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403);
        $data = $request->validate(['needs' => 'present|array|max:5', 'needs.*' => 'string|in:bagagem,pet,cadeirinha,acessivel,ar']);
        $driver->update(['accepts_needs' => array_values(array_unique($data['needs']))]);

        return response()->json(['accepts_needs' => $driver->accepts_needs]);
    }

    public function recharge(Request $request): JsonResponse
    {
        $driver = $request->user()->driver; abort_unless($driver, 403);
        $data = $request->validate([
            'amount' => 'required|numeric|min:20',
            'cpf' => ['nullable', 'string', 'size:11', 'regex:/^\d{11}$/'],
        ]);
        $user = $request->user();
        if (blank($user->cpf) && ! empty($data['cpf'])) {
            abort_unless(\App\Support\Cpf::isValid($data['cpf']), 422, 'CPF inválido.');
            $user->update(['cpf' => $data['cpf']]);
        }
        abort_unless(filled($user->cpf), 422, 'Informe seu CPF para gerar o Pix de recarga.');
        $tenant = Tenant::query()->findOrFail($driver->user->tenant_id);
        return response()->json($this->rechargeService->createPix($driver, $tenant, (float) $data['amount']), 201);
    }

    public function requestWithdrawal(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403);

        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        $tenant = Tenant::query()->findOrFail($driver->user->tenant_id);
        $withdrawal = $this->withdrawalService->request($driver, (float) $data['amount'], $tenant);

        return response()->json($withdrawal, 201);
    }

    /** Antes de confirmar o saque: minimo, saques gratis que sobram e a taxa que seria cobrada. */
    public function withdrawalQuote(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403);

        $tenant = Tenant::query()->findOrFail($driver->user->tenant_id);

        return response()->json($this->withdrawalService->quote($driver, $tenant));
    }

    public function earningsReport(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403);

        $weeks = (int) $request->integer('weeks', 12);
        $weeks = max(1, min(26, $weeks));

        return response()->json(['weeks' => $this->earningsReport->weeklyReport($driver, $weeks)]);
    }

    /** Ganhos liquidos por dia (corridas concluidas), para o grafico do motorista. */
    public function earningsChart(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403);
        $dias = max(7, min(30, (int) $request->integer('days', 14)));
        $inicio = now()->timezone('America/Sao_Paulo')->startOfDay()->subDays($dias - 1);

        $linhas = \App\Models\Ride::query()
            ->where('driver_id', $driver->user_id)->where('status', 'completed')->where('completed_at', '>=', $inicio->copy()->utc())
            ->get(['completed_at', 'driver_net_amount', 'final_fare', 'estimated_fare', 'distance_km'])
            ->groupBy(fn ($r) => $r->completed_at->timezone('America/Sao_Paulo')->format('Y-m-d'));

        $out = [];
        for ($i = 0; $i < $dias; $i++) {
            $dia = $inicio->copy()->addDays($i)->format('Y-m-d');
            $rs = $linhas[$dia] ?? collect();
            $out[] = ['date' => $dia, 'rides' => $rs->count(), 'net' => round((float) $rs->sum(fn ($r) => (float) ($r->driver_net_amount ?? $r->final_fare ?? $r->estimated_fare)), 2), 'km' => round((float) $rs->sum(fn ($r) => (float) $r->distance_km), 1)];
        }

        $totalKm = round(array_sum(array_column($out, 'km')), 1);
        $total = round(array_sum(array_column($out, 'net')), 2);

        return response()->json(['days' => $out, 'total' => $total, 'km' => $totalKm, 'rides' => array_sum(array_column($out, 'rides')), 'per_km' => $totalKm > 0 ? round($total / $totalKm, 2) : 0]);
    }

    public function listWithdrawals(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        abort_unless($driver, 403);

        $withdrawals = DriverWithdrawal::query()
            ->where('driver_id', $driver->user_id)
            ->latest()
            ->limit(30)
            ->get();

        return response()->json(['data' => $withdrawals]);
    }
}
