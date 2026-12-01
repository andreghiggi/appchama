<?php

namespace App\Http\Controllers\Api;

use App\Domains\Auth\Services\AccountDeletionService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function destroy(Request $request, AccountDeletionService $exclusao): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'in:EXCLUIR']], ['confirm.*' => 'Confirme a exclusão da conta.']);

        $exclusao->excluir($request->user());

        return response()->json(['message' => 'Conta excluída.']);
    }
}
