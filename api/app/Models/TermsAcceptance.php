<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TermsAcceptance extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id', 'user_id', 'role', 'terms_version', 'terms_hash',
        'step1_at', 'step2_at', 'signed_name', 'ip', 'user_agent',
    ];

    protected function casts(): array
    {
        return ['step1_at' => 'datetime', 'step2_at' => 'datetime'];
    }
}
