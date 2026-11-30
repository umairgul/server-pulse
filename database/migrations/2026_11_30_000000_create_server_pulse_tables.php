<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        $connection = Config::get('server-pulse.database.connection');

        return is_string($connection) ? $connection : null;
    }

    public function up(): void
    {
        Schema::create('server_pulse_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('server_id');
            $table->timestamp('collected_at');
            $table->unsignedInteger('period_seconds');
            $table->unsignedInteger('samples');
            $table->decimal('cpu', 5, 2)->nullable();
            $table->decimal('cpu_max', 5, 2)->nullable();
            $table->decimal('memory', 5, 2)->nullable();
            $table->decimal('disk', 5, 2)->nullable();
            $table->double('network_rx')->nullable();
            $table->double('network_tx')->nullable();
            $table->decimal('load', 8, 2)->nullable();
            $table->unsignedInteger('queue')->nullable();
            $table->unsignedInteger('requests')->nullable();
            $table->unsignedInteger('request_errors')->nullable();
            $table->unsignedInteger('slow_requests')->nullable();
            $table->decimal('response_ms', 10, 2)->nullable();
            $table->unsignedInteger('queries')->nullable();
            $table->unsignedInteger('slow_queries')->nullable();
            $table->unsignedInteger('jobs_processed')->nullable();
            $table->unsignedInteger('jobs_failed')->nullable();
            $table->decimal('job_ms', 12, 2)->nullable();
            $table->unsignedInteger('exceptions')->nullable();

            $table->unique(['server_id', 'collected_at']);
            $table->index('collected_at');
        });

        Schema::create('server_pulse_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('server_id');
            $table->string('metric');
            $table->string('severity');
            $table->decimal('threshold', 10, 2);
            $table->decimal('actual_value', 10, 2);
            $table->timestamp('triggered_at');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();

            $table->index(['server_id', 'metric', 'resolved_at']);
            $table->index('triggered_at');
        });

        Schema::create('server_pulse_events', function (Blueprint $table) {
            $table->id();
            $table->string('server_id');
            $table->string('type');
            $table->string('fingerprint', 64);
            $table->text('label');
            $table->string('location')->nullable();
            $table->decimal('duration_ms', 12, 2)->nullable();
            $table->timestamp('occurred_at');

            $table->index(['server_id', 'type', 'occurred_at']);
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_pulse_events');
        Schema::dropIfExists('server_pulse_alerts');
        Schema::dropIfExists('server_pulse_snapshots');
    }
};
