<?php

namespace App\Http\Controllers\ContentDrafts;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContentDrafts\PublishContentDraftRequest;
use App\Http\Requests\ContentDrafts\StoreContentDraftRequest;
use App\Http\Requests\ContentDrafts\UpdateContentDraftRequest;
use App\Http\Resources\ContentDraftResource;
use App\Models\ContentDrafts\ContentDraft;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContentDraftController extends Controller
{
    // Fallback user ID used when the request comes from the OpenClaw automation agent (no session)
    private const OPENCLAW_DEFAULT_USER_ID = 2;

    public function index(Request $request)
    {
        $validated = $request->validate([
            'status'   => ['nullable', 'string', 'max:50'],
            'source'   => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);

        $drafts = ContentDraft::query()
            ->with(['author:id,name', 'lastEditor:id,name', 'article:id,uuid,slug,is_published,published_at'])
            ->when(!empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(!empty($validated['source']), fn ($q) => $q->where('source', $validated['source']))
            ->latest()
            ->paginate($perPage);

        return ContentDraftResource::collection($drafts);
    }

    public function show(ContentDraft $contentDraft)
    {
        $contentDraft->load([
            'author:id,name',
            'lastEditor:id,name',
            'article:id,uuid,slug,is_published,published_at',
            'revisions' => fn ($q) => $q->latest()->limit(20),
        ]);

        return new ContentDraftResource($contentDraft);
    }

    public function store(StoreContentDraftRequest $request)
    {
        $draft = DB::transaction(function () use ($request) {
            $userId = $this->actorId();

            $draft = new ContentDraft();
            $draft->fill($this->payloadFromRequest($request->validated()));
            $draft->author_id = $draft->author_id ?: $userId;
            $draft->updated_by = $userId;
            $draft->save();

            $this->logRevision($draft, 'created');

            return $draft;
        });

        $draft->load(['author:id,name', 'lastEditor:id,name', 'article:id,uuid,slug,is_published,published_at']);

        return new ContentDraftResource($draft);
    }

    public function update(UpdateContentDraftRequest $request, ContentDraft $contentDraft)
    {
        $contentDraft = DB::transaction(function () use ($request, $contentDraft) {
            $userId = $this->actorId();

            $contentDraft->fill($this->payloadFromRequest($request->validated()));
            $contentDraft->updated_by = $userId;

            // Guard: editing an approved draft reverts it to in_review so it
            // cannot be published with stale content without re-approval.
            if ($contentDraft->status === ContentDraft::STATUS_APPROVED) {
                $contentDraft->status = ContentDraft::STATUS_IN_REVIEW;
                $contentDraft->approved_at = null;
            }

            $contentDraft->save();

            $this->logRevision($contentDraft, 'updated');

            return $contentDraft;
        });

        $contentDraft->load(['author:id,name', 'lastEditor:id,name', 'article:id,uuid,slug,is_published,published_at']);

        return new ContentDraftResource($contentDraft);
    }

    public function approve(ContentDraft $contentDraft)
    {
        $contentDraft = DB::transaction(function () use ($contentDraft) {
            $userId = $this->actorId();

            $contentDraft->status = ContentDraft::STATUS_APPROVED;
            $contentDraft->approved_at = now();
            $contentDraft->updated_by = $userId;
            $contentDraft->save();

            $this->logRevision($contentDraft, 'approved');

            return $contentDraft;
        });

        $contentDraft->load(['author:id,name', 'lastEditor:id,name', 'article:id,uuid,slug,is_published,published_at']);

        return new ContentDraftResource($contentDraft);
    }

    public function publish(PublishContentDraftRequest $request, ContentDraft $contentDraft)
    {
        $contentDraft = DB::transaction(function () use ($request, $contentDraft) {
            $userId = $this->actorId();

            $contentDraft->fill($this->payloadFromRequest($request->validated()));
            $contentDraft->author_id  = $contentDraft->author_id ?: $userId;
            $contentDraft->updated_by = $userId;
            $contentDraft->approved_at = $contentDraft->approved_at ?? now();
            $contentDraft->status = ContentDraft::STATUS_APPROVED;
            $contentDraft->save();

            $this->assertPublishable($contentDraft);
            $this->assertUniqueTitle($contentDraft->title, $contentDraft->article_id);

            $publishedAt = $request->validated()['published_at'] ?? $contentDraft->published_at ?? now();
            $publishedAt = $publishedAt instanceof Carbon ? $publishedAt : Carbon::parse($publishedAt);

            $slug = $this->uniqueArticleSlug(
                $contentDraft->slug ?: Str::slug($contentDraft->title),
                $contentDraft->article_id
            );

            // Replace \App\Models\Articles\Article with your Article model
            $articleData = [
                'title'           => $contentDraft->title,
                'slug'            => $slug,
                'excerpt'         => $contentDraft->excerpt,
                'content'         => $contentDraft->content,
                'author_id'       => $contentDraft->author_id ?: $userId,
                'updated_by'      => $userId,
                'layout'          => $contentDraft->layout,
                'thumbnail'       => $contentDraft->thumbnail,
                'images'          => $contentDraft->images,
                'reading_time'    => $contentDraft->reading_time,
                'toc'             => $contentDraft->toc,
                'structured_data' => $contentDraft->structured_data,
                'canonical_url'   => $contentDraft->canonical_url,
                'bibliography'    => $contentDraft->bibliography,
                'is_published'    => true,
                'published_at'    => $publishedAt,
            ];

            $article = $contentDraft->article ?: new \App\Models\Articles\Article();
            $article->fill($articleData);
            $article->save();

            if (is_array($contentDraft->tags)) {
                // Tags use a polymorphic morph-many pivot — sync at publish time
                $article->tags()->sync($contentDraft->tags);
            }

            $contentDraft->article_id  = $article->id;
            $contentDraft->slug        = $article->slug;
            $contentDraft->status      = ContentDraft::STATUS_PUBLISHED;
            $contentDraft->published_at = $publishedAt;
            $contentDraft->save();

            $this->logRevision($contentDraft, 'published');

            return $contentDraft;
        });

        $contentDraft->load(['author:id,name', 'lastEditor:id,name', 'article:id,uuid,slug,is_published,published_at']);

        return new ContentDraftResource($contentDraft);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function payloadFromRequest(array $data): array
    {
        if (array_key_exists('slug', $data) && !empty($data['slug'])) {
            $data['slug'] = Str::slug($data['slug']);
        }

        if (!array_key_exists('layout', $data) || blank($data['layout']) || $data['layout'] === 'PostLayout') {
            $data['layout'] = 'ShowArticle';
        }

        if (array_key_exists('thumbnail', $data) && !empty($data['thumbnail'])) {
            $data['thumbnail'] = $this->normalizeThumbnail($data['thumbnail'], $data);
        }

        return $data;
    }

    /**
     * Normalize a thumbnail value regardless of how it arrived:
     *   - a remote URL  → download and store locally
     *   - a local path  → copy to the article thumbnail directory
     *   - a filename    → slugify and return
     */
    private function normalizeThumbnail(string $thumbnail, array $data): string
    {
        $thumbnail = trim($thumbnail);

        if ($thumbnail === '') {
            return $thumbnail;
        }

        if ($this->looksLikeRemoteUrl($thumbnail)) {
            return $this->downloadThumbnail($thumbnail, $data);
        }

        if ($this->looksLikeLocalPath($thumbnail)) {
            return $this->copyThumbnailFromLocalPath($thumbnail, $data);
        }

        return $this->normalizeFileName($thumbnail, $data);
    }

    private function downloadThumbnail(string $url, array $data): string
    {
        $response = Http::timeout(30)->get($url);

        if (!$response->successful()) {
            throw ValidationException::withMessages([
                'thumbnail' => ['The thumbnail URL could not be downloaded.'],
            ]);
        }

        $fileName = $this->targetThumbnailFileName($url, $data);

        // Replace 'articles/thumbnails/' with your storage path constant
        Storage::put('articles/thumbnails/' . $fileName, $response->body());

        return $fileName;
    }

    private function copyThumbnailFromLocalPath(string $path, array $data): string
    {
        $relativePath = ltrim($path, '/');

        if (str_starts_with($relativePath, 'app/')) {
            $relativePath = substr($relativePath, 4);
        }

        if (Storage::exists($relativePath)) {
            $fileName = $this->targetThumbnailFileName($relativePath, $data);
            Storage::copy($relativePath, 'articles/thumbnails/' . $fileName);

            return $fileName;
        }

        $absolutePath = str_starts_with($path, '/') ? $path : storage_path('app/' . $relativePath);

        if (!is_file($absolutePath)) {
            throw ValidationException::withMessages([
                'thumbnail' => ['The thumbnail source path was not found.'],
            ]);
        }

        $fileName = $this->targetThumbnailFileName($absolutePath, $data);
        Storage::put('articles/thumbnails/' . $fileName, file_get_contents($absolutePath));

        return $fileName;
    }

    private function targetThumbnailFileName(string $source, array $data): string
    {
        $base = $data['slug']
            ?? (!empty($data['title']) ? Str::slug($data['title']) : null)
            ?? pathinfo(parse_url($source, PHP_URL_PATH) ?: $source, PATHINFO_FILENAME)
            ?? 'article-thumbnail';

        $extension = strtolower(pathinfo(parse_url($source, PHP_URL_PATH) ?: $source, PATHINFO_EXTENSION));

        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $extension = 'png';
        }

        return Str::slug($base) . '.' . $extension;
    }

    private function normalizeFileName(string $thumbnail, array $data): string
    {
        return $this->targetThumbnailFileName($thumbnail, $data);
    }

    private function looksLikeRemoteUrl(string $value): bool
    {
        return str_starts_with($value, 'http://') || str_starts_with($value, 'https://');
    }

    private function looksLikeLocalPath(string $value): bool
    {
        return str_starts_with($value, '/')
            || str_starts_with($value, 'uploads/')
            || str_starts_with($value, 'app/')
            || str_starts_with($value, 'tmp/')
            || str_starts_with($value, 'temp/');
    }

    private function assertPublishable(ContentDraft $contentDraft): void
    {
        $errors = [];

        if (blank($contentDraft->title)) {
            $errors['title'] = ['The title field is required.'];
        }

        if (blank($contentDraft->content)) {
            $errors['content'] = ['The content field is required.'];
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertUniqueTitle(string $title, ?int $articleId = null): void
    {
        // Replace \App\Models\Articles\Article with your Article model
        $exists = \App\Models\Articles\Article::query()
            ->where('title', $title)
            ->when($articleId, fn ($q) => $q->where('id', '!=', $articleId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'title' => ['The title has already been taken by another published article.'],
            ]);
        }
    }

    private function uniqueArticleSlug(string $slug, ?int $articleId = null): string
    {
        $base      = Str::slug($slug);
        $candidate = $base;
        $counter   = 2;

        // Replace \App\Models\Articles\Article with your Article model
        while (
            \App\Models\Articles\Article::query()
                ->where('slug', $candidate)
                ->when($articleId, fn ($q) => $q->where('id', '!=', $articleId))
                ->exists()
        ) {
            $candidate = $base . '-' . $counter;
            $counter++;
        }

        return $candidate;
    }

    private function logRevision(ContentDraft $contentDraft, string $event): void
    {
        $contentDraft->revisions()->create([
            'created_by' => $this->actorId(),
            'event'      => $event,
            'snapshot'   => [
                'status'          => $contentDraft->status,
                'title'           => $contentDraft->title,
                'slug'            => $contentDraft->slug,
                'excerpt'         => $contentDraft->excerpt,
                'content'         => $contentDraft->content,
                'thumbnail'       => $contentDraft->thumbnail,
                'layout'          => $contentDraft->layout,
                'images'          => $contentDraft->images,
                'reading_time'    => $contentDraft->reading_time,
                'toc'             => $contentDraft->toc,
                'structured_data' => $contentDraft->structured_data,
                'canonical_url'   => $contentDraft->canonical_url,
                'bibliography'    => $contentDraft->bibliography,
                'tags'            => $contentDraft->tags,
                'meta'            => $contentDraft->meta,
                'article_id'      => $contentDraft->article_id,
                'approved_at'     => $contentDraft->approved_at,
                'published_at'    => $contentDraft->published_at,
            ],
        ]);
    }

    private function actorId(): int
    {
        return auth()->id() ?: self::OPENCLAW_DEFAULT_USER_ID;
    }
}
