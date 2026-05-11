<?php

namespace App\Models\ContentDrafts;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable audit record for a ContentDraft state change.
 *
 * Stores a full JSON snapshot of the draft at the moment of each event
 * rather than a diff. This makes it trivial to restore any prior state
 * without replay logic, at the cost of storage space.
 */
class ContentDraftRevision extends Model
{
    use HasFactory;

    protected $fillable = [
        'content_draft_id',
        'created_by',
        'event',
        'snapshot',
    ];

    protected $casts = [
        'snapshot' => 'array',
    ];

    public function draft(): BelongsTo
    {
        return $this->belongsTo(ContentDraft::class, 'content_draft_id');
    }

    // Replace with your own User model
    public function author(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
