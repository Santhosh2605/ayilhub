<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    use HasFactory;

    public const KINDS = [
        'application', 'api', 'gateway', 'database', 'queue', 'cache', 'storage', 'external',
    ];

    protected $fillable = [
        'project_id', 'name', 'kind', 'hostname', 'port', 'environment',
        'owner_team', 'description', 'is_external', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_external' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function environmentDefinition(): BelongsTo
    {
        return $this->belongsTo(Environment::class, 'environment', 'code');
    }

    public function outgoingConnections(): HasMany
    {
        return $this->hasMany(ServiceConnection::class, 'source_service_id');
    }

    public function incomingConnections(): HasMany
    {
        return $this->hasMany(ServiceConnection::class, 'target_service_id');
    }

    public function endpoint(): ?string
    {
        if (! $this->hostname) {
            return null;
        }

        return $this->port ? "{$this->hostname}:{$this->port}" : $this->hostname;
    }

    public function environmentLabel(): string
    {
        return $this->environmentDefinition?->name ?? Environment::labelFor($this->environment);
    }
}
