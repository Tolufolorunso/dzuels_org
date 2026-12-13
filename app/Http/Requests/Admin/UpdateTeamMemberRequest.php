<?php

namespace App\Http\Requests\Admin;

use App\Support\SafeMediaPath;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTeamMemberRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', 'max:255'],
            'group' => ['required', 'string', 'in:trustee,management,advisor'],
            'field' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'string'],
            'photo' => $this->hasFile('photo')
                ? ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:4096']
                : ['nullable', 'string', 'max:255', SafeMediaPath::validationRule()],
            'remove_photo' => ['nullable', 'boolean'],
            'linkedin_url' => ['nullable', 'url:http,https', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
