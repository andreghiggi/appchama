<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'code', 'description', 'kind', 'value', 'max_discount', 'max_uses', 'per_user_limit', 'city_id', 'user_id', 'first_ride_only', 'starts_at', 'expires_at', 'active'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'max_discount' => 'decimal:2', 'first_ride_only' => 'boolean', 'active' => 'boolean', 'starts_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function redemptions()
    {
        return $this->hasMany(CouponRedemption::class);
    }
}
