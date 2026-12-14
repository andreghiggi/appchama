<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Motorista favorito (vem primeiro) ou bloqueado (nunca recebe a corrida) para um passageiro. */
class PassengerDriverPref extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'passenger_id', 'driver_id', 'kind'];
}
