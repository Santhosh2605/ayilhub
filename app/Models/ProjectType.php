<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectType extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'color', 'description', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** Hex value used by the dashboard donut chart and project avatars. */
    public function hex(): string
    {
        return match ($this->color) {
            'violet' => '#8b5cf6',
            'sky' => '#0ea5e9',
            'emerald' => '#10b981',
            'amber' => '#f59e0b',
            default => '#94a3b8',
        };
    }

    /** Gradient used for the square project icon in tables. */
    public function gradient(): string
    {
        return match ($this->color) {
            'violet' => 'linear-gradient(135deg,#a78bfa,#7c3aed)',
            'sky' => 'linear-gradient(135deg,#38bdf8,#0284c7)',
            'emerald' => 'linear-gradient(135deg,#34d399,#059669)',
            'amber' => 'linear-gradient(135deg,#fbbf24,#d97706)',
            default => 'linear-gradient(135deg,#94a3b8,#475569)',
        };
    }
}
