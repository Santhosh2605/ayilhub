<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceConnection extends Model
{
    use HasFactory;

    public const PROTOCOLS = ['rest', 'soap', 'grpc', 'graphql', 'jdbc', 'amqp', 'kafka', 'saml', 'oidc', 'sftp', 'tcp'];

    public const STATUSES = ['healthy', 'degraded', 'down', 'unknown'];

    protected $fillable = [
        'project_id', 'source_service_id', 'target_service_id', 'name', 'protocol',
        'direction', 'port', 'auth_method', 'data_classification', 'description',
        'status', 'latency_ms', 'last_checked_at',
    ];

    protected function casts(): array
    {
        return ['last_checked_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'source_service_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'target_service_id');
    }

    /** CSS class for the coloured status dot on the dashboard. */
    public function statusDot(): string
    {
        return match ($this->status) {
            'healthy' => 'ok',
            'degraded' => 'warn',
            'down' => 'down',
            default => 'warn',
        };
    }

    public function latencyLabel(): string
    {
        if ($this->status === 'down') {
            return 'timeout';
        }

        if ($this->latency_ms === null) {
            return 'not checked';
        }

        return $this->latency_ms >= 1000
            ? round($this->latency_ms / 1000, 1).'s'
            : $this->latency_ms.'ms';
    }
}
