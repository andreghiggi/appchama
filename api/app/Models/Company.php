<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Empresa que paga as corridas dos funcionarios em fatura mensal. */
class Company extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'name', 'document', 'monthly_limit', 'members_phones', 'active'];

    protected function casts(): array
    {
        return ['monthly_limit' => 'decimal:2', 'members_phones' => 'array', 'active' => 'boolean'];
    }

    /** Telefone (so numeros) autorizado? Compara os 10 ultimos digitos. */
    public function autoriza(string $telefone): bool
    {
        $fim = substr(preg_replace('/\D/', '', $telefone) ?? '', -10);
        if (strlen($fim) < 10) {
            return false;
        }
        foreach ((array) $this->members_phones as $p) {
            if (substr(preg_replace('/\D/', '', (string) $p) ?? '', -10) === $fim) {
                return true;
            }
        }

        return false;
    }

    /** Quanto a empresa ja consumiu no mes (corridas nao canceladas). */
    public function consumoDoMes(?\DateTimeInterface $mes = null): float
    {
        $ini = \Illuminate\Support\Carbon::instance($mes ?? now())->timezone('America/Sao_Paulo')->startOfMonth()->utc();

        return round((float) Ride::withoutGlobalScopes()->where('company_id', $this->id)
            ->whereNotIn('status', ['canceled_by_passenger', 'canceled_by_driver', 'no_drivers_available'])
            ->where('requested_at', '>=', $ini)->where('requested_at', '<', $ini->copy()->addMonth())
            ->sum(\DB::raw('coalesce(final_fare, estimated_fare, 0)')), 2);
    }
}
