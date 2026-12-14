<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pedido de socorro (botao SOS) durante uma corrida. Aparece no painel para a equipe atender. */
class SosAlert extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'ride_id', 'user_id', 'lat', 'lng', 'note', 'resolved_at'];

    protected function casts(): array
    {
        return ['lat' => 'decimal:7', 'lng' => 'decimal:7', 'resolved_at' => 'datetime'];
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
