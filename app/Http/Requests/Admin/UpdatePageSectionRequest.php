<?php

namespace App\Http\Requests\Admin;

use App\Support\SafeMediaPath;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePageSectionRequest extends FormRequest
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
            'headline' => ['nullable', 'string', 'max:255'],
            'subheadline' => ['nullable', 'string', 'max:255'],
            'body_text' => ['nullable', 'string'],
            'button_text' => ['nullable', 'string', 'max:100'],
            'button_url' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || trim($value) === '') {
                        return;
                    }
                    $trimmed = trim($value);
                    if ((str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) || str_starts_with($trimmed, '#')) {
                        return;
                    }
                    if (! preg_match('#^https?://#i', $trimmed) || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
                        $fail('The button URL must be a relative path or an http/https URL.');
                    }
                },
            ],
            'image_path' => ['nullable', 'string', 'max:255', SafeMediaPath::validationRule()],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:10240'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'meta_data' => ['nullable', 'array'],
            'meta_data.tagline' => ['nullable', 'string', 'max:255'],
            'meta_data.pillars' => ['nullable', 'array'],
            'meta_data.pillars.*.title' => ['nullable', 'string', 'max:150'],
            'meta_data.pillars.*.ministry' => ['nullable', 'string', 'max:150'],
            'meta_data.pillars.*.description' => ['nullable', 'string', 'max:500'],
            'meta_data.pillars.*.icon' => ['nullable', 'string', 'max:50'],
            'meta_data.photos' => ['nullable', 'array'],
            'meta_data.photos.*.image' => ['nullable', 'string', 'max:255', SafeMediaPath::validationRule()],
            'meta_data.photos.*.label' => ['nullable', 'string', 'max:100'],
            'meta_data.photos.*.alt' => ['nullable', 'string', 'max:255'],
            'meta_data.milestones' => ['nullable', 'array'],
            'meta_data.milestones.*.value' => ['nullable', 'string', 'max:50'],
            'meta_data.milestones.*.label' => ['nullable', 'string', 'max:100'],
            'meta_data.badge' => ['nullable', 'array'],
            'meta_data.badge.kicker' => ['nullable', 'string', 'max:100'],
            'meta_data.badge.title' => ['nullable', 'string', 'max:255'],
            'meta_data.badge.location' => ['nullable', 'string', 'max:100'],
            'meta_data.bullets' => ['nullable', 'array'],
            'meta_data.bullets.*' => ['nullable', 'string', 'max:255'],
        ];
    }
}
