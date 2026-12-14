<?php

namespace App\Models;

use App\Domains\Maps\Services\ServiceAreaService;
use App\Models\Concerns\BelongsToTenant;
use App\Observers\CityObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(CityObserver::class)]
class City extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'name',
        'state',
        'base_fare',
        'price_per_km',
        'price_per_min',
        'min_fare',
        'stop_fee',
        'wait_rule_enabled',
        'wait_free_min',
        'wait_fee_per_min',
        'wait_max_min',
        'fare_mode',
        'km_tiers',
        'chain_rides_enabled',
        'chain_min_progress_pct',
        'chain_max_pickup_km',
        'active',
        'rides_enabled',
        'driver_signup_enabled',
        'destination_only',
        'offer_max_km',
        'zone_radius_km',
        'departure_address',
        'departure_lat',
        'departure_lng',
    ];

    protected function casts(): array
    {
        return [
            'base_fare' => 'decimal:2',
            'price_per_km' => 'decimal:2',
            'price_per_min' => 'decimal:2',
            'min_fare' => 'decimal:2',
            'wait_rule_enabled' => 'boolean',
            'wait_fee_per_min' => 'decimal:2',
            'stop_fee' => 'decimal:2',
            'km_tiers' => 'array',
            'chain_rides_enabled' => 'boolean',
            'chain_min_progress_pct' => 'integer',
            'chain_max_pickup_km' => 'decimal:1',
            'active' => 'boolean',
            'rides_enabled' => 'boolean',
            'driver_signup_enabled' => 'boolean',
            'destination_only' => 'boolean',
            'offer_max_km' => 'decimal:1',
            'zone_radius_km' => 'decimal:1',
            'departure_lat' => 'decimal:7',
            'departure_lng' => 'decimal:7',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class);
    }

    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }

    /** Motoristas podem se cadastrar pelo app nesta cidade. */
    public function acceptsDriverSignup(): bool
    {
        return $this->active && $this->driver_signup_enabled;
    }

    public function acceptsRides(): bool
    {
        return $this->active
            && $this->rides_enabled
            && $this->hasValidDepartureCoordinates();
    }

    /**
     * Um motorista nesta posicao pode ser chamado? Respeita a distancia maxima ate o embarque e a area da cidade;
     * campo vazio no cadastro desliga a respectiva regra.
     */
    public function podeChamarMotorista(float $distanciaAteEmbarqueKm, ?float $lat, ?float $lng): bool
    {
        if ((float) $this->offer_max_km > 0 && $distanciaAteEmbarqueKm > (float) $this->offer_max_km) {
            return false;
        }

        if ((float) $this->zone_radius_km <= 0 || ! $this->hasValidDepartureCoordinates()) {
            return true;
        }

        if ($lat === null || $lng === null) {
            return false;
        }

        $area = app(ServiceAreaService::class);

        return $area->distanceKm($lat, $lng, self::normalizeCoordinate($this->departure_lat), self::normalizeCoordinate($this->departure_lng))
            <= (float) $this->zone_radius_km;
    }

    public function hasValidDepartureCoordinates(): bool
    {
        $lat = self::normalizeCoordinate($this->departure_lat);
        $lng = self::normalizeCoordinate($this->departure_lng);

        if ($lat === null || $lng === null) {
            return false;
        }

        return $lat >= -90 && $lat <= 90
            && $lng >= -180 && $lng <= 180
            && ! ($lat == 0.0 && $lng == 0.0);
    }

    public static function normalizeCoordinate(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = str_replace(',', '.', trim((string) $value));

        if (! is_numeric($normalized)) {
            return null;
        }

        return (float) $normalized;
    }
}
