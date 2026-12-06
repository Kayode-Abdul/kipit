<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BlogPost extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    protected $appends = [
        'cover_image_url',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->connection = config('tenancy.database.central_connection', 'mysql');
    }

    public function getCoverImageUrlAttribute(): ?string
    {
        $path = $this->cover_image;

        if (is_array($path)) {
            $path = $path[0] ?? null;
        }

        if (is_string($path) && str_starts_with(trim($path), '[')) {
            $decoded = json_decode($path, true);
            $path = is_array($decoded) ? ($decoded[0] ?? null) : $path;
        }

        if (! filled($path) || ! is_string($path)) {
            return null;
        }

        if (preg_match('#^https?://#i', $path) || str_starts_with($path, '/')) {
            return $path;
        }

        // Prefer root-relative URLs (shared-host safe).
        return '/storage/'.ltrim($path, '/');
    }

    public function bodyHtml(): string
    {
        $html = (string) ($this->body ?? '');

        // Normalize absolute /storage URLs baked with a wrong APP_URL at upload time.
        $html = preg_replace('#https?://[^"\']+/storage/#i', '/storage/', $html) ?? $html;

        return $html;
    }

    protected static function booted(): void
    {
        static::saving(function (self $post): void {
            if (empty($post->slug) && ! empty($post->title)) {
                $post->slug = Str::slug($post->title);
            }

            if ($post->status === 'published' && empty($post->published_at)) {
                $post->published_at = now();
            }
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'author_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === 'published'
            && $this->published_at
            && $this->published_at->lte(now());
    }
}
