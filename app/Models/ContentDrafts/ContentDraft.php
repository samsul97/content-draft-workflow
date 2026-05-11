<?php

namespace App\Models\ContentDrafts;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Represents a content draft in the publishing pipeline.
 *
 * Lifecycle: draft → in_review → approved → published
 *            (any state can be archived)
 *
 * The draft is decoupled from the published Article intentionally —
 * edits to an approved draft revert status to in_review automatically,
 * preventing accidental publication of stale content.
 */
class ContentDraft extends Model
{
    use HasFactory;

    public const STATUS_DRAFT     = 'draft';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED  = 'archived';

    protected $fillable = [
        'article_id',
        'author_id',
        'updated_by',
        'source',
        'status',
        'title',
        'slug',
        'excerpt',
        'content',
        'thumbnail',
        'layout',
        'images',
        'reading_time',
        'toc',
        'structured_data',
        'canonical_url',
        'bibliography',
        'tags',
        'meta',
        'approved_at',
        'published_at',
    ];

    protected $casts = [
        'images'          => 'array',
        'toc'             => 'array',
        'structured_data' => 'array',
        'tags'            => 'array',
        'meta'            => 'array',
        'approved_at'     => 'datetime',
        'published_at'    => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $draft) {
            if (empty($draft->uuid)) {
                $draft->uuid = (string) Str::uuid();
            }
        });
    }

    // Replace Article::class with your own Article model
    public function article(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Articles\Article::class);
    }

    // Replace User::class with your own User model
    public function author(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'author_id');
    }

    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'updated_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ContentDraftRevision::class);
    }
}
