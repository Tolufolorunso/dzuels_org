<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMediaItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageContent() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:1000'],
            'alt_text' => ['nullable', 'string', 'max:500'],
            'gallery_album_id' => ['nullable', 'integer', 'exists:gallery_albums,id'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'taken_at' => ['nullable', 'date'],
            'is_public' => ['nullable', 'boolean'],
        ];
    }
}
