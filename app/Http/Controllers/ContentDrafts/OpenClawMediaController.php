<?php

namespace App\Http\Controllers\ContentDrafts;

use App\Http\Controllers\Controller;
use App\Models\OpenClawMediaAsset;
use App\Models\OpenClawMediaProfile;
use App\Models\OpenClawPublishLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Media asset management for the OpenClaw automation agent.
 *
 * OpenClaw generates content using AI services (fal.ai, etc.) and calls
 * these endpoints to register and track every media file it produces or
 * downloads. Assets are grouped by "profile" (channel × purpose) so the
 * same batch pipeline works across TikTok, Instagram, article thumbnails, etc.
 *
 * All paths follow the pattern:
 *   {storage_root}/{profile_slug}/{asset_type}/{Y}/{m}/{d}/{filename}
 */
class OpenClawMediaController extends Controller
{
    public function profiles(Request $request)
    {
        $validated = $request->validate([
            'channel_group' => ['nullable', 'string', 'max:50'],
            'is_active'     => ['nullable', 'boolean'],
        ]);

        $profiles = OpenClawMediaProfile::query()
            ->when(
                array_key_exists('channel_group', $validated) && !blank($validated['channel_group']),
                fn ($q) => $q->where('channel_group', $validated['channel_group'])
            )
            ->when(
                array_key_exists('is_active', $validated),
                fn ($q) => $q->where('is_active', (bool) $validated['is_active'])
            )
            ->orderBy('channel_group')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $profiles->map(fn (OpenClawMediaProfile $p) => $this->transformProfile($p))->values(),
        ]);
    }

    public function uploadAsset(Request $request)
    {
        $validated = $request->validate([
            'file'          => ['required', 'file', 'max:512000'],
            'profile_slug'  => ['nullable', 'string', 'max:255'],
            'profile_id'    => ['nullable', 'integer', 'exists:open_claw_media_profiles,id'],
            'asset_type'    => ['required', 'string', 'max:50'],
            'source_driver' => ['nullable', 'string', 'max:50'],
            'batch_key'     => ['nullable', 'string', 'max:255'],
            'title'         => ['nullable', 'string', 'max:255'],
            'slug'          => ['nullable', 'string', 'max:255'],
            'metadata'      => ['nullable', 'array'],
        ]);

        $profile   = $this->resolveProfile($validated);
        $file      = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $filename  = $this->makeFileName($validated, $file->getClientOriginalName(), $extension);
        $path      = $this->buildAssetPath($profile, $validated['asset_type'], $filename);

        Storage::putFileAs(dirname($path), $file, basename($path));

        $asset = OpenClawMediaAsset::query()->create([
            'open_claw_media_profile_id' => $profile->id,
            'batch_key'                  => $validated['batch_key'] ?? null,
            'source_driver'              => $validated['source_driver'] ?? 'openclaw',
            'asset_type'                 => $validated['asset_type'],
            'status'                     => 'stored',
            'filename'                   => $filename,
            'original_name'              => $file->getClientOriginalName(),
            'disk'                       => 'local',
            'path'                       => $path,
            'mime_type'                  => $file->getMimeType(),
            'extension'                  => $extension,
            'size_bytes'                 => $file->getSize(),
            'checksum'                   => @hash_file('sha256', $file->getRealPath()) ?: null,
            'metadata'                   => $validated['metadata'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'data'    => $this->transformAsset($asset->load('profile')),
        ], 201);
    }

    public function registerRemoteAsset(Request $request)
    {
        $validated = $request->validate([
            'remote_url'    => ['required', 'url', 'max:2048'],
            'profile_slug'  => ['nullable', 'string', 'max:255'],
            'profile_id'    => ['nullable', 'integer', 'exists:open_claw_media_profiles,id'],
            'asset_type'    => ['required', 'string', 'max:50'],
            'source_driver' => ['nullable', 'string', 'max:50'],
            'batch_key'     => ['nullable', 'string', 'max:255'],
            'title'         => ['nullable', 'string', 'max:255'],
            'slug'          => ['nullable', 'string', 'max:255'],
            'metadata'      => ['nullable', 'array'],
        ]);

        $profile  = $this->resolveProfile($validated);
        $response = Http::timeout(120)->get($validated['remote_url']);

        if (!$response->successful()) {
            throw ValidationException::withMessages([
                'remote_url' => ['The remote asset could not be downloaded.'],
            ]);
        }

        $extension = $this->guessExtension(
            $validated['remote_url'],
            (string) $response->header('Content-Type')
        );
        $filename = $this->makeFileName(
            $validated,
            basename(parse_url($validated['remote_url'], PHP_URL_PATH) ?: 'asset'),
            $extension
        );
        $path = $this->buildAssetPath($profile, $validated['asset_type'], $filename);

        Storage::put($path, $response->body());

        $asset = OpenClawMediaAsset::query()->create([
            'open_claw_media_profile_id' => $profile->id,
            'batch_key'                  => $validated['batch_key'] ?? null,
            'source_driver'              => $validated['source_driver'] ?? 'fal_ai',
            'asset_type'                 => $validated['asset_type'],
            'status'                     => 'stored',
            'filename'                   => $filename,
            'original_name'              => basename(parse_url($validated['remote_url'], PHP_URL_PATH) ?: $filename),
            'disk'                       => 'local',
            'path'                       => $path,
            'mime_type'                  => $response->header('Content-Type'),
            'extension'                  => $extension,
            'size_bytes'                 => strlen($response->body()),
            'checksum'                   => hash('sha256', $response->body()),
            'remote_url'                 => $validated['remote_url'],
            'metadata'                   => $validated['metadata'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'data'    => $this->transformAsset($asset->load('profile')),
        ], 201);
    }

    public function indexAssets(Request $request)
    {
        $validated = $request->validate([
            'profile_slug' => ['nullable', 'string', 'max:255'],
            'asset_type'   => ['nullable', 'string', 'max:50'],
            'status'       => ['nullable', 'string', 'max:50'],
            'batch_key'    => ['nullable', 'string', 'max:255'],
            'per_page'     => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $assets = OpenClawMediaAsset::query()
            ->with('profile')
            ->when(!empty($validated['profile_slug']), function ($q) use ($validated) {
                $q->whereHas('profile', fn ($pq) => $pq->where('slug', $validated['profile_slug']));
            })
            ->when(!empty($validated['asset_type']), fn ($q) => $q->where('asset_type', $validated['asset_type']))
            ->when(!empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(!empty($validated['batch_key']), fn ($q) => $q->where('batch_key', $validated['batch_key']))
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => collect($assets->items())
                ->map(fn (OpenClawMediaAsset $a) => $this->transformAsset($a))
                ->values(),
            'meta' => [
                'current_page' => $assets->currentPage(),
                'per_page'     => $assets->perPage(),
                'total'        => $assets->total(),
                'last_page'    => $assets->lastPage(),
            ],
        ]);
    }

    public function showAsset(OpenClawMediaAsset $asset)
    {
        return response()->json([
            'data' => $this->transformAsset(
                $asset->load(['profile', 'publishLogs' => fn ($q) => $q->latest()])
            ),
        ]);
    }

    public function storePublishLog(Request $request)
    {
        $validated = $request->validate([
            'profile_slug'    => ['nullable', 'string', 'max:255'],
            'profile_id'      => ['nullable', 'integer', 'exists:open_claw_media_profiles,id'],
            'asset_id'        => ['nullable', 'integer', 'exists:open_claw_media_assets,id'],
            'batch_key'       => ['nullable', 'string', 'max:255'],
            'platform'        => ['required', 'string', 'max:50'],
            'status'          => ['required', 'string', 'max:50'],
            'external_post_id'=> ['nullable', 'string', 'max:255'],
            'external_url'    => ['nullable', 'url', 'max:2048'],
            'message'         => ['nullable', 'string'],
            'payload'         => ['nullable', 'array'],
            'response'        => ['nullable', 'array'],
            'metadata'        => ['nullable', 'array'],
            'published_at'    => ['nullable', 'date'],
        ]);

        $asset = null;
        if (!empty($validated['asset_id'])) {
            $asset = OpenClawMediaAsset::query()->with('profile')->findOrFail($validated['asset_id']);
        }

        $profile = $asset?->profile ?? $this->resolveProfile($validated);

        if ($asset && $asset->open_claw_media_profile_id !== $profile->id) {
            throw ValidationException::withMessages([
                'asset_id' => ['The selected asset does not belong to the selected profile.'],
            ]);
        }

        $log = OpenClawPublishLog::query()->create([
            'open_claw_media_profile_id' => $profile->id,
            'open_claw_media_asset_id'   => $asset?->id,
            'batch_key'                  => $validated['batch_key'] ?? $asset?->batch_key,
            'platform'                   => $validated['platform'],
            'status'                     => $validated['status'],
            'external_post_id'           => $validated['external_post_id'] ?? null,
            'external_url'               => $validated['external_url'] ?? null,
            'message'                    => $validated['message'] ?? null,
            'payload'                    => $validated['payload'] ?? null,
            'response'                   => $validated['response'] ?? null,
            'metadata'                   => $validated['metadata'] ?? null,
            'published_at'               => !empty($validated['published_at'])
                ? Carbon::parse($validated['published_at'])
                : null,
        ]);

        return response()->json([
            'success' => true,
            'data'    => $this->transformPublishLog($log->load(['profile', 'asset'])),
        ], 201);
    }

    public function indexPublishLogs(Request $request)
    {
        $validated = $request->validate([
            'profile_slug' => ['nullable', 'string', 'max:255'],
            'platform'     => ['nullable', 'string', 'max:50'],
            'status'       => ['nullable', 'string', 'max:50'],
            'batch_key'    => ['nullable', 'string', 'max:255'],
            'per_page'     => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $logs = OpenClawPublishLog::query()
            ->with(['profile', 'asset'])
            ->when(!empty($validated['profile_slug']), function ($q) use ($validated) {
                $q->whereHas('profile', fn ($pq) => $pq->where('slug', $validated['profile_slug']));
            })
            ->when(!empty($validated['platform']), fn ($q) => $q->where('platform', $validated['platform']))
            ->when(!empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(!empty($validated['batch_key']), fn ($q) => $q->where('batch_key', $validated['batch_key']))
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => collect($logs->items())
                ->map(fn (OpenClawPublishLog $log) => $this->transformPublishLog($log))
                ->values(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'per_page'     => $logs->perPage(),
                'total'        => $logs->total(),
                'last_page'    => $logs->lastPage(),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function resolveProfile(array $validated): OpenClawMediaProfile
    {
        if (!empty($validated['profile_id'])) {
            return OpenClawMediaProfile::query()->findOrFail($validated['profile_id']);
        }

        if (!empty($validated['profile_slug'])) {
            return OpenClawMediaProfile::query()
                ->where('slug', $validated['profile_slug'])
                ->firstOrFail();
        }

        throw ValidationException::withMessages([
            'profile_slug' => ['profile_slug or profile_id is required.'],
        ]);
    }

    private function makeFileName(array $validated, string $originalName, string $extension): string
    {
        $baseName = $validated['slug']
            ?? (!empty($validated['title']) ? Str::slug($validated['title']) : null)
            ?? pathinfo($originalName, PATHINFO_FILENAME)
            ?? 'asset';

        return Str::slug($baseName) . '.' . strtolower($extension);
    }

    private function buildAssetPath(OpenClawMediaProfile $profile, string $assetType, string $filename): string
    {
        $now = now();

        return implode('/', [
            trim($profile->storage_root ?: OpenClawMediaAsset::STORAGE_ROOT, '/'),
            $profile->slug,
            Str::slug($assetType),
            $now->format('Y'),
            $now->format('m'),
            $now->format('d'),
            $filename,
        ]);
    }

    private function guessExtension(string $remoteUrl, string $contentType): string
    {
        $pathExtension = strtolower(
            pathinfo(parse_url($remoteUrl, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION)
        );

        if ($pathExtension !== '') {
            return $pathExtension;
        }

        return match (strtolower(trim(explode(';', $contentType)[0]))) {
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
            'video/mp4'       => 'mp4',
            'video/quicktime' => 'mov',
            'audio/mpeg'      => 'mp3',
            'audio/wav'       => 'wav',
            default           => 'bin',
        };
    }

    private function transformProfile(OpenClawMediaProfile $profile): array
    {
        return [
            'id'            => $profile->id,
            'uuid'          => $profile->uuid,
            'channel_group' => $profile->channel_group,
            'name'          => $profile->name,
            'slug'          => $profile->slug,
            'description'   => $profile->description,
            'platforms'     => $profile->platforms ?? [],
            'storage_root'  => $profile->storage_root,
            'is_active'     => (bool) $profile->is_active,
            'metadata'      => $profile->metadata ?? [],
        ];
    }

    private function transformAsset(OpenClawMediaAsset $asset): array
    {
        return [
            'id'           => $asset->id,
            'uuid'         => $asset->uuid,
            'profile'      => $asset->relationLoaded('profile') && $asset->profile
                ? $this->transformProfile($asset->profile)
                : ['id' => $asset->open_claw_media_profile_id],
            'batch_key'    => $asset->batch_key,
            'source_driver'=> $asset->source_driver,
            'asset_type'   => $asset->asset_type,
            'status'       => $asset->status,
            'filename'     => $asset->filename,
            'original_name'=> $asset->original_name,
            'disk'         => $asset->disk,
            'path'         => $asset->path,
            'mime_type'    => $asset->mime_type,
            'extension'    => $asset->extension,
            'size_bytes'   => $asset->size_bytes,
            'checksum'     => $asset->checksum,
            'remote_url'   => $asset->remote_url,
            'public_url'   => $asset->public_url,
            'metadata'     => $asset->metadata ?? [],
            'publish_logs' => $asset->relationLoaded('publishLogs')
                ? $asset->publishLogs->map(fn ($log) => $this->transformPublishLog($log))->values()
                : null,
            'created_at'   => $asset->created_at,
            'updated_at'   => $asset->updated_at,
        ];
    }

    private function transformPublishLog(OpenClawPublishLog $log): array
    {
        return [
            'id'               => $log->id,
            'uuid'             => $log->uuid,
            'profile'          => $log->relationLoaded('profile') && $log->profile
                ? $this->transformProfile($log->profile)
                : ['id' => $log->open_claw_media_profile_id],
            'asset'            => $log->relationLoaded('asset') && $log->asset
                ? ['id' => $log->asset->id, 'uuid' => $log->asset->uuid, 'filename' => $log->asset->filename, 'asset_type' => $log->asset->asset_type]
                : ($log->open_claw_media_asset_id ? ['id' => $log->open_claw_media_asset_id] : null),
            'batch_key'        => $log->batch_key,
            'platform'         => $log->platform,
            'status'           => $log->status,
            'external_post_id' => $log->external_post_id,
            'external_url'     => $log->external_url,
            'message'          => $log->message,
            'payload'          => $log->payload ?? [],
            'response'         => $log->response ?? [],
            'metadata'         => $log->metadata ?? [],
            'published_at'     => $log->published_at,
            'created_at'       => $log->created_at,
            'updated_at'       => $log->updated_at,
        ];
    }
}
