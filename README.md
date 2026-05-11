# Content Draft Workflow

A Laravel module that powers the content publishing pipeline for my personal branding backend. It was built to give my AI automation agent (OpenClaw) a reliable, auditable way to create and publish articles — without bypassing any human review step.

## Problem

I run an AI agent (OpenClaw) that generates article drafts using GPT and publishes them to my personal site. The naive approach — just insert a row into the articles table — had two failure modes:

1. The agent could accidentally publish half-finished content if a workflow step failed midway.
2. There was no way to review, reject, or revise AI-generated content before it went live.

The solution was a dedicated draft table with an explicit state machine, a revision audit trail, and a separate set of API endpoints for the agent — isolated from the main user auth flow.

## How It Works

Content moves through five states:

```
draft → in_review → approved → published
              ↑           |
              └───────────┘ (editing an approved draft reverts it to in_review)

Any state → archived
```

The revert-on-edit rule is the most important invariant. Without it, a reviewer could approve a draft, the agent could silently edit the content, and the updated version would go live without re-review. The guard in `ContentDraftController::update()` enforces this automatically.

Publishing is transactional: it creates or updates the Article record, syncs tags via a polymorphic pivot, and updates the draft status — all in a single `DB::transaction()`. If any step fails, nothing is committed.

## Structure

```
app/
├── Http/
│   ├── Controllers/ContentDrafts/
│   │   ├── ContentDraftController.php     — draft lifecycle (CRUD + approve + publish)
│   │   ├── OpenClawUploadController.php   — thumbnail file upload for the agent
│   │   └── OpenClawMediaController.php    — media asset registry + publish logs
│   ├── Middleware/
│   │   └── VerifyOpenClawApiKey.php       — API key auth for agent endpoints
│   ├── Requests/ContentDrafts/
│   │   ├── StoreContentDraftRequest.php
│   │   ├── UpdateContentDraftRequest.php
│   │   ├── PublishContentDraftRequest.php
│   │   └── StoreArticleThumbnailRequest.php
│   └── Resources/
│       └── ContentDraftResource.php
├── Models/ContentDrafts/
│   ├── ContentDraft.php                   — draft model with status constants
│   └── ContentDraftRevision.php           — immutable audit record per event
database/migrations/
│   ├── ..._create_content_drafts_table.php
│   ├── ..._create_content_draft_revisions_table.php
│   ├── ..._create_open_claw_media_profiles_table.php
│   ├── ..._create_open_claw_media_assets_table.php
│   └── ..._create_open_claw_publish_logs_table.php
routes/
    └── api.php                            — human routes (sanctum) + agent routes (API key)
```

## API Reference

### Human endpoints (auth: Laravel Sanctum)

| Method | Path | Description |
|--------|------|-------------|
| `GET`  | `/api/v1/content-drafts/index` | List drafts, filterable by `status` and `source` |
| `GET`  | `/api/v1/content-drafts/show/{id}` | Single draft with last 20 revisions |
| `POST` | `/api/v1/content-drafts/store` | Create a new draft |
| `POST` | `/api/v1/content-drafts/update/{id}` | Update draft (auto-reverts approved → in_review) |
| `POST` | `/api/v1/content-drafts/approve/{id}` | Mark as approved |
| `POST` | `/api/v1/content-drafts/publish/{id}` | Publish: creates/updates Article, syncs tags |

### OpenClaw agent endpoints (auth: `X-OpenClaw-Key` header)

| Method | Path | Description |
|--------|------|-------------|
| `POST` | `/api/v1/openclaw/content-drafts/store` | Agent creates a draft |
| `POST` | `/api/v1/openclaw/uploads/article-thumbnail` | Upload thumbnail file |
| `POST` | `/api/v1/openclaw/media-assets/upload` | Upload any media file |
| `POST` | `/api/v1/openclaw/media-assets/register-remote` | Download + register a remote URL as an asset |
| `GET`  | `/api/v1/openclaw/media-assets/index` | List assets (filterable by type, batch, status) |
| `GET`  | `/api/v1/openclaw/media-assets/show/{id}` | Single asset with publish history |
| `POST` | `/api/v1/openclaw/publish-logs/store` | Log a publish event (Twitter, LinkedIn, etc.) |
| `GET`  | `/api/v1/openclaw/publish-logs/index` | Query publish history |
| `GET`  | `/api/v1/openclaw/profiles/index` | List media profiles |

### Example: publish a draft

```bash
# 1. Create a draft (from agent)
POST /api/v1/openclaw/content-drafts/store
X-OpenClaw-Key: your-key

{
  "title": "How I Built a Rooftop Catfish Farm",
  "content": "...",
  "source": "openclaw"
}

# 2. Approve it (from dashboard)
POST /api/v1/content-drafts/approve/42
Authorization: Bearer sanctum-token

# 3. Publish it (from dashboard or agent)
POST /api/v1/content-drafts/publish/42
Authorization: Bearer sanctum-token

{
  "published_at": "2026-05-15T09:00:00Z"
}
```

### Thumbnail normalization

The `thumbnail` field in store/update/publish accepts three formats and handles each transparently:

| Input | Behavior |
|-------|----------|
| `https://example.com/image.jpg` | Downloaded via HTTP, stored locally |
| `uploads/fal_ai/…/image.jpg` | Copied from local storage path |
| `my-article-hero` | Slugified, used as filename |

## Key Design Decisions

**Why snapshots instead of diffs for revision history?**
Full JSON snapshots are simpler to implement and make point-in-time restores trivial — no replay logic needed. The cost is storage; the benefit is reliability. At article-draft scale, storage is not the bottleneck.

**Why auto-revert approved → in_review on edit?**
An approved draft represents a human sign-off on specific content. If the content changes after approval, the sign-off is no longer valid. The guard in `update()` enforces this automatically so reviewers don't have to remember to re-approve.

**Why DB transactions in publish()?**
Publishing touches three things: the draft record, the Article record, and the tag pivot table. Wrapping them in a transaction means partial failures (e.g., a tag sync error) leave the system in a consistent state — the draft stays approved and can be retried.

**Why a separate API key for the agent instead of Sanctum?**
The agent runs in automated n8n and cron workflows with no browser session. A static API key is simpler to rotate and audit in that context. The middleware uses `hash_equals()` for timing-safe comparison to prevent key enumeration via timing side-channels.

**Why store tags as a JSON array on the draft?**
Tag associations are only meaningful once a draft is published. Storing tag IDs on the draft (not in a pivot table) keeps the draft table self-contained and avoids orphan pivots if a draft is discarded. Sync to the actual tag pivot happens atomically during `publish()`.

## What I Would Add Next

- **Integration tests** — the publish flow has enough moving parts (transaction, tag sync, slug generation) that a test suite hitting a real database would catch regressions that mocks would miss.
- **Role-based authorization** — right now `FormRequest::authorize()` returns `true`. In production, only editors should be able to approve/publish; authors should only be able to create/update their own drafts.
- **OpenAPI spec** — the agent endpoints are currently documented only in this README; a machine-readable spec would allow generating a typed SDK for the agent to use.
- **Idempotency keys** on agent write endpoints, so retries after network failures don't create duplicate drafts.

## Setup

1. Copy the files into your Laravel project, adjusting namespaces as needed.
2. Replace `\App\Models\Articles\Article` and `\App\Models\User` with your own models.
3. Run migrations: `php artisan migrate`
4. Register the `VerifyOpenClawApiKey` middleware in `app/Http/Kernel.php` as `openclaw.api`.
5. Add to `config/services.php`:
   ```php
   'openclaw' => [
       'api_key' => env('OPENCLAW_API_KEY'),
   ],
   ```
6. Set `OPENCLAW_API_KEY` in your `.env`.
7. Include `routes/api.php` from your main route service provider.
