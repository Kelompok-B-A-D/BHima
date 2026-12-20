<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Announcement extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SCHEDULED,
        self::STATUS_PUBLISHED,
        self::STATUS_ARCHIVED,
    ];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Draf',
        self::STATUS_SCHEDULED => 'Dijadwalkan',
        self::STATUS_PUBLISHED => 'Terbit',
        self::STATUS_ARCHIVED => 'Diarsipkan',
    ];

    /** @var list<string> */
    public const CATEGORIES = [
        'Pengumuman Umum',
        'Regulasi Baru',
        'Transparansi Anggaran',
        'Layanan Publik',
        'Penyuluhan Hukum',
        'Jadwal Layanan',
    ];

    /**
     * Allowed status transitions.
     * Archived announcements must return to draft before being re-scheduled or re-published.
     *
     * @var array<string, list<string>>
     */
    private const TRANSITIONS = [
        self::STATUS_DRAFT => [
            self::STATUS_DRAFT,
            self::STATUS_SCHEDULED,
            self::STATUS_PUBLISHED,
            self::STATUS_ARCHIVED,
        ],
        self::STATUS_SCHEDULED => [
            self::STATUS_SCHEDULED,
            self::STATUS_DRAFT,
            self::STATUS_PUBLISHED,
            self::STATUS_ARCHIVED,
        ],
        self::STATUS_PUBLISHED => [
            self::STATUS_PUBLISHED,
            self::STATUS_DRAFT,
            self::STATUS_ARCHIVED,
        ],
        self::STATUS_ARCHIVED => [
            self::STATUS_ARCHIVED,
            self::STATUS_DRAFT,
        ],
    ];

    /** @var list<string> */
    private const SEARCHABLE_COLUMNS = [
        'title',
        'reference_number',
        'summary',
        'issuer',
        'category',
        'content',
    ];

    /** @var list<string> */
    protected $fillable = [
        'title',
        'slug',
        'reference_number',
        'category',
        'summary',
        'content',
        'issuer',
        'attachment_path',
        'attachment_name',
        'status',
        'is_pinned',
        'published_at',
        'expires_at',
        'reference_url',
        'created_by',
        'updated_by',
        'published_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Announcement $announcement): void {
            if (blank($announcement->slug)) {
                $announcement->slug = static::generateUniqueSlug($announcement->title);
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * Only announcements visible to the public right now:
     * published or scheduled with published_at reached, and not expired.
     */
    public function scopePublished(Builder $query, ?Carbon $at = null): Builder
    {
        $now = $at ?? now();

        return $query
            ->whereIn('status', [self::STATUS_PUBLISHED, self::STATUS_SCHEDULED])
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->where(function (Builder $expiryQuery) use ($now): void {
                $expiryQuery
                    ->whereNull('expires_at')
                    ->orWhere('expires_at', '>', $now);
            });
    }

    public function scopeScheduled(Builder $query, ?Carbon $at = null): Builder
    {
        $now = $at ?? now();

        return $query
            ->where('status', self::STATUS_SCHEDULED)
            ->where(function (Builder $scheduleQuery) use ($now): void {
                $scheduleQuery
                    ->whereNull('published_at')
                    ->orWhere('published_at', '>', $now);
            });
    }

    public function scopeExpired(Builder $query, ?Carbon $at = null): Builder
    {
        $now = $at ?? now();

        return $query
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now);
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        if ($status !== null && in_array($status, self::STATUSES, true)) {
            return $query->where('status', $status);
        }

        return $query;
    }

    public function scopeCategory(Builder $query, ?string $category): Builder
    {
        if ($category !== null && in_array($category, self::CATEGORIES, true)) {
            return $query->where('category', $category);
        }

        return $query;
    }

    public function scopePinnedFirst(Builder $query): Builder
    {
        return $query
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $keyword = trim((string) $term);
        if ($keyword === '') {
            return $query;
        }

        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword).'%';

        return $query->where(function (Builder $searchQuery) use ($pattern): void {
            foreach (self::SEARCHABLE_COLUMNS as $column) {
                $searchQuery->orWhereRaw($column." LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    /**
     * @return list<string>
     */
    public function allowedTransitions(): array
    {
        return self::TRANSITIONS[$this->status] ?? [];
    }

    public function canTransitionTo(string $targetStatus): bool
    {
        return in_array($targetStatus, $this->allowedTransitions(), true);
    }

    public function isExpired(?Carbon $at = null): bool
    {
        $now = $at ?? now();

        return $this->expires_at !== null && $this->expires_at->lessThanOrEqualTo($now);
    }

    public function isPubliclyVisible(?Carbon $at = null): bool
    {
        $now = $at ?? now();

        if ($this->trashed()) {
            return false;
        }

        if (! in_array($this->status, [self::STATUS_PUBLISHED, self::STATUS_SCHEDULED], true)) {
            return false;
        }

        if ($this->published_at === null || $this->published_at->greaterThan($now)) {
            return false;
        }

        return ! $this->isExpired($now);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public static function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($title), 200, '');
        if ($base === '') {
            $base = 'pengumuman';
        }

        $candidate = $base;
        $suffix = 2;

        while (static::slugExists($candidate, $ignoreId)) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    private static function slugExists(string $slug, ?int $ignoreId): bool
    {
        return static::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->exists();
    }
}
