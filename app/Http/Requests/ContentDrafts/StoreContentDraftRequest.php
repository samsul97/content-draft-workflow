<?php

namespace App\Http\Requests\ContentDrafts;

use App\Models\ContentDrafts\ContentDraft;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContentDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source'         => ['nullable', 'string', 'max:50'],
            'status'         => ['nullable', Rule::in([
                ContentDraft::STATUS_DRAFT,
                ContentDraft::STATUS_IN_REVIEW,
                ContentDraft::STATUS_APPROVED,
                ContentDraft::STATUS_ARCHIVED,
            ])],
            'title'          => ['required', 'string', 'max:255'],
            'slug'           => ['nullable', 'string', 'max:255'],
            'excerpt'        => ['nullable', 'string'],
            'content'        => ['nullable', 'string'],
            'thumbnail'      => ['nullable', 'string', 'max:255'],
            'layout'         => ['nullable', 'string', 'max:255'],
            'images'         => ['nullable', 'array'],
            'reading_time'   => ['nullable', 'integer', 'min:0'],
            'toc'            => ['nullable', 'array'],
            'structured_data'=> ['nullable', 'array'],
            'canonical_url'  => ['nullable', 'string', 'max:255'],
            'bibliography'   => ['nullable', 'string'],
            'tags'           => ['nullable', 'array'],
            'tags.*'         => ['integer', 'exists:tags,id'],
            'meta'           => ['nullable', 'array'],
        ];
    }
}
