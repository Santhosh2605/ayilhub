<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Diagram extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPES = [
        'solution' => 'Solution Architecture',
        'network' => 'Network Topology',
        'integration' => 'Integration Flow',
        'data_flow' => 'Data Flow',
        'deployment' => 'Deployment',
    ];

    /** Extensions the browser can render inline in the lightbox. */
    public const INLINE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'];

    protected $fillable = [
        'project_id', 'uploaded_by', 'title', 'description', 'diagram_type', 'version',
        'environment', 'file_path', 'original_name', 'extension', 'mime_type',
        'file_size', 'checksum', 'is_current',
    ];

    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
            'file_size' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                // Case-insensitive on every driver; ILIKE on PostgreSQL.
                $q->where(function (Builder $inner) use ($search) {
                    $inner->whereLike('title', "%{$search}%")
                        ->orWhereHas('project', fn (Builder $p) => $p->whereLike('name', "%{$search}%"));
                });
            })
            ->when($filters['project'] ?? null, fn (Builder $q, $project) => $q->where('project_id', $project))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('diagram_type', $type));
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->diagram_type] ?? 'Diagram';
    }

    /** True when the file can be shown directly in an <img> tag. */
    public function isInlineViewable(): bool
    {
        return in_array(strtolower($this->extension), self::INLINE_EXTENSIONS, true);
    }

    public function isPdf(): bool
    {
        return strtolower($this->extension) === 'pdf';
    }

    public function formatLabel(): string
    {
        return strtoupper($this->extension);
    }

    public function humanSize(): string
    {
        $bytes = $this->file_size;

        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024).' KB';
        }

        return $bytes.' B';
    }
}
