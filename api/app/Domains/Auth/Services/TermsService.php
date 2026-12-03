<?php

namespace App\Domains\Auth\Services;

use App\Models\TermsAcceptance;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Termos de uso do motorista e do passageiro, com aceite em duas etapas (marcar "li e concordo" e confirmar digitando
 * o próprio nome). Os textos ficam em resources/terms/{driver,passenger}.md; ao mudar o texto, suba a versão aqui
 * para todo mundo aceitar de novo.
 */
class TermsService
{
    public const VERSION = '2026-12-02.1';

    public function role(User $user): string
    {
        return $user->isDriver() ? 'driver' : 'passenger';
    }

    /** @return array{role: string, version: string, hash: string, text: string} */
    public function current(string $role): array
    {
        $role = $role === 'driver' ? 'driver' : 'passenger';
        $texto = (string) @file_get_contents(resource_path("terms/{$role}.md"));

        return ['role' => $role, 'version' => self::VERSION, 'hash' => hash('sha256', $texto), 'text' => $texto];
    }

    public function hasAccepted(User $user): bool
    {
        return TermsAcceptance::query()
            ->withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('role', $this->role($user))
            ->where('terms_version', self::VERSION)
            ->exists();
    }

    /** Bloqueia a ação (pedir corrida, ficar online, aceitar corrida) enquanto o aceite da versão atual não existir. */
    public function assertAccepted(User $user): void
    {
        // verificacoes automaticas antigas (corrida, encadeada) nao passam pela tela de termos: desligam a trava com app.terms_enforce=false
        if (config('app.terms_enforce', true) === false || $this->hasAccepted($user)) {
            return;
        }

        throw new HttpResponseException(response()->json([
            'message' => 'Para continuar, leia e aceite os termos de uso.',
            'terms_required' => true,
        ], 403));
    }

    public function accept(User $user, Request $request, string $signedName, string $step1At): TermsAcceptance
    {
        $nome = fn (string $v) => Str::of(Str::ascii($v))->lower()->squish()->toString();
        if ($nome($signedName) === '' || $nome($signedName) !== $nome((string) $user->name)) {
            throw new HttpResponseException(response()->json([
                'message' => 'Digite o seu nome completo exatamente como está no cadastro.',
                'errors' => ['signed_name' => ['O nome não confere com o cadastro.']],
            ], 422));
        }

        $step1 = \Illuminate\Support\Carbon::parse($step1At);
        if ($step1->isFuture() || $step1->lt(now()->subHours(2))) {
            $step1 = now()->subSecond(); // relógio do aparelho fora do normal: vale o instante do servidor
        }

        $curr = $this->current($this->role($user));

        return TermsAcceptance::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'role' => $curr['role'],
            'terms_version' => $curr['version'],
            'terms_hash' => $curr['hash'],
            'step1_at' => $step1,
            'step2_at' => now(),
            'signed_name' => mb_substr(trim($signedName), 0, 160),
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}
