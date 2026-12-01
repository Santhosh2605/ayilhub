<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Environment extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'name', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'environment', 'code');
    }

    public static function labelFor(?string $code): string
    {
        if (! $code) {
            return '';
        }

        return static::query()->where('code', $code)->value('name')
            ?? Str::of($code)->replace(['_', '-'], ' ')->title()->toString();
    }
}
