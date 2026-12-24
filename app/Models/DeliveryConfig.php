<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class DeliveryConfig extends Model
{
    protected $fillable = [
        'delivery_days', 'lead_days', 'late_direction', 'manual_pause',
        'manual_pause_until', 'scheduled_pause_starts_at', 'scheduled_pause_ends_at', 'pause_message',
        'pickup_only_during_pause',
    ];

    protected $casts = [
        'delivery_days' => 'array',
        'lead_days' => 'integer',
        'manual_pause' => 'boolean',
        'pickup_only_during_pause' => 'boolean',
        'manual_pause_until' => 'datetime',
        'scheduled_pause_starts_at' => 'datetime',
        'scheduled_pause_ends_at' => 'datetime',
    ];

    /**
     * Returns the single delivery config row, creating it with defaults if absent.
     */
    public static function current(): self
    {
        return static::first() ?? static::create([
            'delivery_days' => [0, 1, 2, 3, 4, 5], // Mon–Sat
            'lead_days' => 1,
            'late_direction' => 'after',
        ]);
    }

    public function pauseStatus(?Carbon $at = null): string
    {
        $at ??= now();

        if ($this->manual_pause && (! $this->manual_pause_until || $this->manual_pause_until->isAfter($at))) {
            return 'manual';
        }

        if ($this->scheduled_pause_starts_at && $this->scheduled_pause_ends_at
            && $this->scheduled_pause_starts_at->lte($at) && $this->scheduled_pause_ends_at->isAfter($at)) {
            return 'scheduled';
        }

        return 'open';
    }

    public function isOrderingPaused(?Carbon $at = null): bool
    {
        return $this->pauseStatus($at) !== 'open';
    }

    public function allowsPickupOnlyOrders(?Carbon $at = null): bool
    {
        return $this->isOrderingPaused($at) && $this->pickup_only_during_pause;
    }
}
