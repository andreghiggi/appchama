<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Como os 15% de cada corrida se dividem: parte do Wanderley (7%) e dos socios (8%), ja descontada a tarifa do Asaas. */
class RideFeeSplit extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id', 'ride_id', 'method', 'gross', 'fee_total', 'asaas_fee', 'primary_amount', 'partners_amount', 'primary_status', 'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'gross' => 'decimal:2', 'fee_total' => 'decimal:2', 'asaas_fee' => 'decimal:2',
            'primary_amount' => 'decimal:2', 'partners_amount' => 'decimal:2', 'settled_at' => 'datetime',
        ];
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }
}
