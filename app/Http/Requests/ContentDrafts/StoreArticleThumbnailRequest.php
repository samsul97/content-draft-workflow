<?php

namespace App\Http\Requests\ContentDrafts;

use Illuminate\Foundation\Http\FormRequest;

class StoreArticleThumbnailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file'  => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'slug'  => ['nullable', 'string', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
        ];
    }
}
