<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BulkMediaActionRequest extends FormRequest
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
            'action' => ['required', 'string', 'in:assign_album,set_visibility,update_date,delete'],
            'media_ids' => ['required', 'array', 'min:1'],
            'media_ids.*' => ['integer', 'exists:media_items,id'],
            'gallery_album_id' => ['nullable', 'integer', 'exists:gallery_albums,id'],
            'is_public' => ['nullable', 'boolean'],
            'taken_at' => ['nullable', 'date'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2035'],
        ];
    }
}
