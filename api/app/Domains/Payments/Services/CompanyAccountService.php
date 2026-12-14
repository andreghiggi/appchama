<?php

namespace App\Domains\Payments\Services;

use App\Models\Company;
use App\Models\User;

class CompanyAccountService
{
    /** Empresa ativa que autoriza este passageiro (ou null). */
    public function daPessoa(User $user): ?Company
    {
        return Company::query()->where('tenant_id', $user->tenant_id)->where('active', true)->get()
            ->first(fn (Company $c) => $c->autoriza((string) $user->phone));
    }

    /** Confere autorizacao e limite do mes antes de aceitar a corrida. */
    public function liberar(User $user, float $tarifa): Company
    {
        $empresa = $this->daPessoa($user);
        abort_unless($empresa, 422, 'Seu telefone não está autorizado em nenhuma conta empresa.');
        if ($empresa->monthly_limit !== null && $empresa->consumoDoMes() + $tarifa > (float) $empresa->monthly_limit) {
            abort(422, 'O limite mensal da conta da sua empresa foi atingido. Fale com a empresa ou pague pelo app.');
        }

        return $empresa;
    }
}
