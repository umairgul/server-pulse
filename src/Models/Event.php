<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;

/**
 * A notable application occurrence: a slow request or query, an exception, or a failed job.
 * Events sharing a "fingerprint" are the same route, query, exception site, or job class.
 *
 * @property int $id
 * @property string $server_id
 * @property string $type
 * @property string $fingerprint
 * @property string $label
 * @property string|null $location
 * @property float|null $duration_ms
 * @property CarbonImmutable $occurred_at
 */
class Event extends Model
{
    public const string SLOW_REQUEST = 'slow_request';

    public const string SLOW_QUERY = 'slow_query';

    public const string EXCEPTION = 'exception';

    public const string FAILED_JOB = 'failed_job';

    public const array TYPES = [self::SLOW_REQUEST, self::SLOW_QUERY, self::EXCEPTION, self::FAILED_JOB];

    public $timestamps = false;

    protected $table = 'server_pulse_events';

    protected $guarded = ['id'];

    public function getConnectionName(): ?string
    {
        $connection = Config::get('server-pulse.database.connection');

        return is_string($connection) ? $connection : parent::getConnectionName();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_ms' => 'float',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
