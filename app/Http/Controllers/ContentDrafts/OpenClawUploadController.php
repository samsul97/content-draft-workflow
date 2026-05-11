<?php

namespace App\Http\Controllers\ContentDrafts;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContentDrafts\StoreArticleThumbnailRequest;
use Illuminate\Support\Str;

/**
 * Handles file uploads submitted by the OpenClaw automation agent.
 *
 * OpenClaw is a personal AI automation agent that generates and publishes
 * articles. This controller accepts thumbnail uploads from it and stores
 * them under the article thumbnail directory.
 */
class OpenClawUploadController extends Controller
{
    public function storeArticleThumbnail(StoreArticleThumbnailRequest $request)
    {
        $validated = $request->validated();
        $file = $request->file('file');

        $baseName = $validated['slug']
            ?? (!empty($validated['title']) ? Str::slug($validated['title']) : null)
            ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)
            ?? 'article-thumbnail';

        $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
        $fileName  = Str::slug($baseName) . '.' . $extension;

        // Replace 'articles/thumbnails' with your storage path constant
        $file->storeAs('articles/thumbnails', $fileName);

        return response()->json([
            'success' => true,
            'data'    => [
                'filename'  => $fileName,
                'thumbnail' => $fileName,
                'path'      => 'articles/thumbnails/' . $fileName,
                'type'      => 'article',
            ],
        ], 201);
    }
}
