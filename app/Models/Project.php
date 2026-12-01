<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUSES = ['active', 'in_review', 'planning', 'archived'];

    protected $fillable = [
        'client_id', 'project_type_id', 'owner_id', 'name', 'code', 'description',
        'environment', 'status', 'go_live_at', 'last_reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'go_live_at' => 'date',
            'last_reviewed_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ProjectType::class, 'project_type_id');
    }

    public function environmentDefinition(): BelongsTo
    {
        return $this->belongsTo(Environment::class, 'environment', 'code');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function connections(): HasMany
    {
        return $this->hasMany(ServiceConnection::class);
    }

    public function diagrams(): HasMany
    {
        return $this->hasMany(Diagram::class);
    }

    public function views(): HasMany
    {
        return $this->hasMany(ProjectView::class);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                // whereLike() is case-insensitive by default and compiles to
                // ILIKE on PostgreSQL, where plain LIKE would be case-sensitive.
                $q->where(function (Builder $inner) use ($search) {
                    $inner->whereLike('name', "%{$search}%")
                        ->orWhereLike('code', "%{$search}%")
                        ->orWhereHas('client', fn (Builder $c) => $c->whereLike('name', "%{$search}%"));
                });
            })
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('project_type_id', $type))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['environment'] ?? null, fn (Builder $q, $env) => $q->where('environment', $env));
    }

    public function statusLabel(): string
    {
        return str($this->status)->replace('_', ' ')->title()->toString();
    }

    public function environmentLabel(): string
    {
        return $this->environmentDefinition?->name ?? Environment::labelFor($this->environment);
    }

    public function statusPill(): string
    {
        return match ($this->status) {
            'active' => 'p-emerald',
            'in_review' => 'p-amber',
            'planning' => 'p-sky',
            default => 'p-slate',
        };
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))
            ->filter()
            ->take(2)
            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');
    }
}
