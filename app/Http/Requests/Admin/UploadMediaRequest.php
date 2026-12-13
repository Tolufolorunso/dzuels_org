<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;

class UploadMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageContent() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($failureMessage = $this->getUploadFailureMessage()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => $failureMessage,
                'errors' => [
                    'image' => [$failureMessage],
                ],
            ], 422));
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:15360'],
            'images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:15360'],
            'gallery_album_id' => ['nullable', 'integer', 'exists:gallery_albums,id'],
            'collection_id' => ['nullable', 'integer', 'exists:gallery_albums,id'],
            'source_type' => ['nullable', 'string', 'max:50'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.image' => 'The uploaded file must be an image (JPEG, PNG, WebP, or GIF).',
            'image.mimes' => 'The image must be a file of type: jpeg, png, jpg, webp, gif.',
            'image.max' => 'The image must not exceed 15 MB.',
            'images.*.image' => 'Each uploaded file must be an image (JPEG, PNG, WebP, or GIF).',
            'images.*.mimes' => 'Each image must be a file of type: jpeg, png, jpg, webp, gif.',
            'images.*.max' => 'Each image must not exceed 15 MB.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson() || $this->wantsJson()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => $validator->errors()->first() ?: 'The uploaded file failed validation.',
                'errors' => $validator->errors(),
            ], 422));
        }

        parent::failedValidation($validator);
    }

    protected function getUploadFailureMessage(): ?string
    {
        $contentLength = (int) $this->server('CONTENT_LENGTH', 0);
        $postMaxSize = ini_get('post_max_size') ?: '8M';
        $postMaxBytes = $this->parseIniSize($postMaxSize);

        if ($contentLength > 0 && $postMaxBytes > 0 && $contentLength > $postMaxBytes && empty($this->all()) && empty($this->allFiles())) {
            return "The uploaded payload exceeds the server maximum POST limit of {$postMaxSize}.";
        }

        $rawImage = $this->file('image');
        if ($rawImage instanceof UploadedFile && ! $rawImage->isValid()) {
            return $this->formatUploadedFileError($rawImage);
        }

        $rawImages = $this->file('images');
        if (is_array($rawImages)) {
            foreach ($rawImages as $file) {
                if ($file instanceof UploadedFile && ! $file->isValid()) {
                    return $this->formatUploadedFileError($file);
                }
            }
        }

        return null;
    }

    protected function formatUploadedFileError(UploadedFile $file): string
    {
        $name = $file->getClientOriginalName() ?: 'The file';
        $maxFileSize = ini_get('upload_max_filesize') ?: '2M';

        return match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE => "{$name} exceeds the server maximum upload limit of {$maxFileSize}.",
            UPLOAD_ERR_FORM_SIZE => "{$name} exceeds the form upload limit.",
            UPLOAD_ERR_PARTIAL => "{$name} was only partially uploaded. Please try again.",
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary directory is missing. Please contact administrator.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write upload to server disk.',
            default => "{$name} failed to upload.",
        };
    }

    protected function parseIniSize(string $size): int
    {
        $size = trim($size);
        if ($size === '') {
            return 0;
        }

        $unit = strtolower(substr($size, -1));
        $value = (int) $size;

        return match ($unit) {
            'g' => $value * 1024 * 1024 * 1024,
            'm' => $value * 1024 * 1024,
            'k' => $value * 1024,
            default => $value,
        };
    }
}
