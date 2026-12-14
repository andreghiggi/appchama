<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255', 'regex:/^(Expo|Exponent)PushToken\[.+\]$/'],
            'platform' => 'nullable|string|max:20',
            // 2 = app com os canais novos de som alto (ofertas_v2 / default_v2); sem o campo = app antigo
            'canais' => 'nullable|integer|min:1|max:9',
        ]);
        $user = $request->user();

        // O mesmo aparelho pode trocar de conta: o token passa a pertencer a quem entrou por último.
        DeviceToken::withoutGlobalScopes()->updateOrCreate(
            ['token' => $data['token']],
            ['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'platform' => $data['platform'] ?? null, 'canais' => $data['canais'] ?? 1, 'last_used_at' => now()],
        );

        return response()->json(['registrado' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => 'required|string|max:255']);
        DeviceToken::withoutGlobalScopes()->where('token', $data['token'])->where('user_id', $request->user()->id)->delete();

        return response()->json(['removido' => true]);
    }
}
