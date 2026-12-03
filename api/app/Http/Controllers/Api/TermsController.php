<?php

namespace App\Http\Controllers\Api;

use App\Domains\Auth\Services\TermsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TermsController extends Controller
{
    public function __construct(private TermsService $terms) {}

    /** Texto vigente (público: o cadastro mostra antes de existir login). */
    public function show(string $role): JsonResponse
    {
        abort_unless(in_array($role, ['driver', 'passenger'], true), 404);
        $t = $this->terms->current($role);

        return response()->json(['role' => $t['role'], 'version' => $t['version'], 'text' => $t['text']]);
    }

    /** Se o usuário logado já aceitou a versão atual. */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $t = $this->terms->current($this->terms->role($user));

        return response()->json([
            'accepted' => $this->terms->hasAccepted($user),
            'version' => $t['version'],
            'text' => $t['text'],
            'name' => $user->name,
        ]);
    }

    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agree' => 'required|accepted',            // etapa 1: "li e concordo"
            'step1_at' => 'required|date',
            'signed_name' => 'required|string|max:160', // etapa 2: o próprio nome
            'version' => 'required|string',
        ]);

        abort_unless($data['version'] === TermsService::VERSION, 409, 'Os termos foram atualizados. Leia a nova versão.');
        $this->terms->accept($request->user(), $request, $data['signed_name'], $data['step1_at']);

        return response()->json(['accepted' => true, 'version' => TermsService::VERSION], 201);
    }
}
