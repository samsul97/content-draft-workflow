<?php

namespace App\Http\Requests\ContentDrafts;

use Illuminate\Foundation\Http\FormRequest;

class PublishContentDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'published_at'   => ['nullable', 'date'],
            'title'          => ['sometimes', 'required', 'string', 'max:255'],
            'slug'           => ['sometimes', 'nullable', 'string', 'max:255'],
            'excerpt'        => ['sometimes', 'nullable', 'string'],
            'content'        => ['sometimes', 'nullable', 'string'],
            'thumbnail'      => ['sometimes', 'nullable', 'string', 'max:255'],
            'layout'         => ['sometimes', 'nullable', 'string', 'max:255'],
            'images'         => ['sometimes', 'nullable', 'array'],
            'reading_time'   => ['sometimes', 'nullable', 'integer', 'min:0'],
            'toc'            => ['sometimes', 'nullable', 'array'],
            'structured_data'=> ['sometimes', 'nullable', 'array'],
            'canonical_url'  => ['sometimes', 'nullable', 'string', 'max:255'],
            'bibliography'   => ['sometimes', 'nullable', 'string'],
            'tags'           => ['sometimes', 'nullable', 'array'],
            'tags.*'         => ['integer', 'exists:tags,id'],
        ];
    }
}
