<?php

use App\Http\Controllers\ContentDrafts\ContentDraftController;
use App\Http\Controllers\ContentDrafts\OpenClawMediaController;
use App\Http\Controllers\ContentDrafts\OpenClawUploadController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Content Draft Routes
|--------------------------------------------------------------------------
|
| Protected by auth:sanctum + verified middleware.
| These endpoints are used by the dashboard/admin UI.
|
*/

Route::middleware(['auth:sanctum', 'verified'])->prefix('v1')->group(function () {
    Route::prefix('content-drafts')->group(function () {
        Route::get('index', [ContentDraftController::class, 'index']);
        Route::get('show/{contentDraft}', [ContentDraftController::class, 'show']);
        Route::post('store', [ContentDraftController::class, 'store']);
        Route::post('update/{contentDraft}', [ContentDraftController::class, 'update']);
        Route::post('approve/{contentDraft}', [ContentDraftController::class, 'approve']);
        Route::post('publish/{contentDraft}', [ContentDraftController::class, 'publish']);
    });
});

/*
|--------------------------------------------------------------------------
| OpenClaw Agent Routes
|--------------------------------------------------------------------------
|
| Protected by VerifyOpenClawApiKey middleware (API key via header).
| These endpoints are consumed by the OpenClaw automation agent — not
| by human users. Authentication uses a static API key rather than
| session tokens so the agent can call them from n8n/cron workflows
| without a browser session.
|
| Header: X-OpenClaw-Key: <your-key>
|    OR:  Authorization: Bearer <your-key>
|
*/

Route::middleware(['openclaw.api'])->prefix('v1/openclaw')->group(function () {

    // Content drafts (agent can create drafts directly)
    Route::prefix('content-drafts')->group(function () {
        Route::post('store', [ContentDraftController::class, 'store']);
    });

    // Article thumbnail upload
    Route::prefix('uploads')->group(function () {
        Route::post('article-thumbnail', [OpenClawUploadController::class, 'storeArticleThumbnail']);
    });

    // Media asset management
    Route::prefix('media-assets')->group(function () {
        Route::get('index', [OpenClawMediaController::class, 'indexAssets']);
        Route::get('show/{asset}', [OpenClawMediaController::class, 'showAsset']);
        Route::post('upload', [OpenClawMediaController::class, 'uploadAsset']);
        Route::post('register-remote', [OpenClawMediaController::class, 'registerRemoteAsset']);
    });

    // Publish log (tracks where/when assets were published on social platforms)
    Route::prefix('publish-logs')->group(function () {
        Route::get('index', [OpenClawMediaController::class, 'indexPublishLogs']);
        Route::post('store', [OpenClawMediaController::class, 'storePublishLog']);
    });

    // Media profiles (channel × purpose configuration)
    Route::prefix('profiles')->group(function () {
        Route::get('index', [OpenClawMediaController::class, 'profiles']);
    });
});
