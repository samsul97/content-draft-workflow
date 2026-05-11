<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContentDraftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'uuid'            => $this->uuid,
            'article_id'      => $this->article_id,
            'source'          => $this->source,
            'status'          => $this->status,
            'title'           => $this->title,
            'slug'            => $this->slug,
            'excerpt'         => $this->excerpt,
            'content'         => $this->content,
            'thumbnail'       => $this->thumbnail,
            'layout'          => $this->layout,
            'images'          => $this->images,
            'reading_time'    => $this->reading_time,
            'toc'             => $this->toc,
            'structured_data' => $this->structured_data,
            'canonical_url'   => $this->canonical_url,
            'bibliography'    => $this->bibliography,
            'tags'            => $this->tags ?? [],
            'meta'            => $this->meta ?? [],
            'approved_at'     => $this->approved_at,
            'published_at'    => $this->published_at,
            'author'          => [
                'id'   => $this->author_id,
                'name' => $this->author?->name,
            ],
            'last_editor'     => [
                'id'   => $this->updated_by,
                'name' => $this->lastEditor?->name,
            ],
            'article'         => $this->article ? [
                'id'           => $this->article->id,
                'uuid'         => $this->article->uuid,
                'slug'         => $this->article->slug,
                'is_published' => (bool) $this->article->is_published,
                'published_at' => $this->article->published_at,
            ] : null,
            'revisions'       => $this->whenLoaded('revisions', function () {
                return $this->revisions->map(fn ($r) => [
                    'id'         => $r->id,
                    'event'      => $r->event,
                    'snapshot'   => $r->snapshot,
                    'created_by' => $r->created_by,
                    'created_at' => $r->created_at,
                ])->values();
            }),
            'created_at'      => $this->created_at,
            'updated_at'      => $this->updated_at,
        ];
    }
}
