<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Backup extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'requested_by', 'status', 'trigger', 'tier', 'filename', 'disk', 'size',
        'checksum', 'manifest', 'verification_status', 'verified_at',
        'verification_notes', 'error', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'manifest' => 'array',
            'size' => 'integer',
            'verified_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isInProgress(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_RUNNING], true);
    }

    /**
     * Fail off any backup left mid-flight by a crashed worker, a killed
     * container, or a restore that captured one in progress. Without this a
     * single stuck row blocks every future backup forever.
     *
     * @return int number of rows reaped
     */
    public static function reapStale(): int
    {
        $cutoff = now()->subSeconds((int) config('archhub.backup.timeout') + 300);

        return static::query()
            ->whereIn('status', [self::STATUS_PENDING, self::STATUS_RUNNING])
            ->where(fn ($q) => $q->where('started_at', '<', $cutoff)
                ->orWhere(fn ($inner) => $inner->whereNull('started_at')->where('created_at', '<', $cutoff)))
            ->update([
                'status' => self::STATUS_FAILED,
                'error' => 'Abandoned: no worker finished this backup. Marked failed automatically.',
                'finished_at' => now(),
            ]);
    }

    /** Is a backup genuinely in flight right now? */
    public static function hasActiveRun(): bool
    {
        static::reapStale();

        return static::whereIn('status', [self::STATUS_PENDING, self::STATUS_RUNNING])->exists();
    }

    /** Absolute path of the archive, or null when it is gone. */
    public function absolutePath(): ?string
    {
        if (! $this->filename) {
            return null;
        }

        $disk = Storage::disk($this->disk);

        return $disk->exists($this->filename) ? $disk->path($this->filename) : null;
    }

    public function exists(): bool
    {
        return $this->absolutePath() !== null;
    }

    public function humanSize(): string
    {
        $bytes = $this->size;

        return match (true) {
            $bytes >= 1073741824 => round($bytes / 1073741824, 2).' GB',
            $bytes >= 1048576 => round($bytes / 1048576, 1).' MB',
            $bytes >= 1024 => round($bytes / 1024).' KB',
            default => $bytes.' B',
        };
    }

    public function statusPill(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'p-emerald',
            self::STATUS_FAILED => 'p-rose',
            self::STATUS_RUNNING => 'p-sky',
            default => 'p-slate',
        };
    }

    public function verificationPill(): string
    {
        return match ($this->verification_status) {
            'verified' => 'p-emerald',
            'failed' => 'p-rose',
            'running' => 'p-sky',
            default => 'p-slate',
        };
    }

    public function duration(): ?string
    {
        if (! $this->started_at || ! $this->finished_at) {
            return null;
        }

        $seconds = $this->finished_at->diffInSeconds($this->started_at);

        return $seconds >= 60 ? floor($seconds / 60).'m '.($seconds % 60).'s' : $seconds.'s';
    }
}
