<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Mensagem do chat entre passageiro e motorista durante a corrida. */
class RideMessage extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'ride_id', 'sender_id', 'body', 'read_at'];

    public function sender(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withoutGlobalScopes();
    }

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
