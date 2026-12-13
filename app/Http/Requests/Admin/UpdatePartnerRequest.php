<?php

namespace App\Http\Requests\Admin;

use App\Support\SafeMediaPath;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePartnerRequest extends FormRequest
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
            'logo' => $this->hasFile('logo')
                ? ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:10240']
                : ['nullable', 'string', 'max:255', SafeMediaPath::validationRule()],
            'website_url' => ['nullable', 'url:http,https', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
