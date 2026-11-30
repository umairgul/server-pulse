<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;

/**
 * A threshold breach for one metric on one server. Open until resolved_at is set.
 *
 * @property int $id
 * @property string $server_id
 * @property string $metric
 * @property string $severity
 * @property float $threshold
 * @property float $actual_value
 * @property CarbonImmutable $triggered_at
 * @property CarbonImmutable|null $notified_at
 * @property CarbonImmutable|null $resolved_at
 */
class Alert extends Model
{
    public const string WARNING = 'warning';

    public const string CRITICAL = 'critical';

    public $timestamps = false;

    protected $table = 'server_pulse_alerts';

    protected $guarded = ['id'];

    public function getConnectionName(): ?string
    {
        $connection = Config::get('server-pulse.database.connection');

        return is_string($connection) ? $connection : parent::getConnectionName();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function isActive(): bool
    {
        return $this->resolved_at === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDashboardArray(): array
    {
        return [
            'id' => $this->id,
            'metric' => $this->metric,
            'severity' => $this->severity,
            'threshold' => $this->threshold,
            'actual_value' => $this->actual_value,
            'triggered_at' => $this->triggered_at->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'threshold' => 'float',
            'actual_value' => 'float',
            'triggered_at' => 'immutable_datetime',
            'notified_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
