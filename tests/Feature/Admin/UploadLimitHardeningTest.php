<?php

namespace Tests\Feature\Admin;

use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Models\User;
use App\Services\ImageOptimizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use ReflectionMethod;
use Tests\Concerns\CleansUpUploadedFiles;
use Tests\TestCase;

class UploadLimitHardeningTest extends TestCase
{
    use CleansUpUploadedFiles;
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->snapshotUploadsDirectory();

        $this->admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        $this->cleanupNewUploadFiles();
        parent::tearDown();
    }

    public function test_post_max_size_payload_truncation_returns_structured_422_json(): void
    {
        $postMax = ini_get('post_max_size') ?: '8M';

        // Full middleware stack enforces 413 Content Too Large when CONTENT_LENGTH > post_max_size
        $this->actingAs($this->admin)
            ->withServerVariables(['CONTENT_LENGTH' => (string) (1024 * 1024 * 512)])
            ->postJson(route('admin.media.upload'), [])
            ->assertStatus(413);

        // When PHP SAPI truncates POST/FILES into UploadMediaRequest directly, structured 422 JSON is returned
        $response = $this->actingAs($this->admin)
            ->withoutMiddleware(ValidatePostSize::class)
            ->withServerVariables(['CONTENT_LENGTH' => (string) (1024 * 1024 * 512)])
            ->postJson(route('admin.media.upload'), []);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ])
            ->assertJsonStructure(['success', 'message', 'errors' => ['image']]);

        $this->assertStringContainsString($postMax, $response->json('message'));
    }

    public function test_ini_size_upload_error_returns_structured_422_json(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'ini_err_');
        file_put_contents($tmpPath, 'dummy');

        try {
            $erroredUpload = new UploadedFile(
                $tmpPath,
                'oversized-camera.jpg',
                'image/jpeg',
                UPLOAD_ERR_INI_SIZE,
                true
            );

            $response = $this->actingAs($this->admin)->post(
                route('admin.media.upload'),
                ['image' => $erroredUpload],
                ['Accept' => 'application/json']
            );

            $response->assertStatus(422)
                ->assertJson([
                    'success' => false,
                ])
                ->assertJsonStructure(['success', 'message', 'errors' => ['image']]);

            $this->assertStringContainsString('exceeds the server maximum upload limit', $response->json('message'));
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_batch_images_validation_returns_structured_422_json_on_invalid_item(): void
    {
        $validImage = UploadedFile::fake()->image('valid.webp', 400, 300);
        $invalidFile = UploadedFile::fake()->create('malicious.pdf', 120, 'application/pdf');

        $response = $this->actingAs($this->admin)->post(
            route('admin.media.upload'),
            [
                'images' => [$validImage, $invalidFile],
            ],
            ['Accept' => 'application/json']
        );

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ])
            ->assertJsonStructure(['success', 'message', 'errors' => ['images.1']]);
    }

    public function test_image_optimizer_store_direct_fallback_enforces_16mb_ceiling(): void
    {
        $optimizer = app(ImageOptimizerService::class);
        $method = new ReflectionMethod(ImageOptimizerService::class, 'storeDirectFallback');
        $method->setAccessible(true);

        $oversizedPath = tempnam(sys_get_temp_dir(), 'fallback_cap_');
        $handle = fopen($oversizedPath, 'wb');
        ftruncate($handle, (16 * 1024 * 1024) + 1024);
        fclose($handle);

        try {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('File exceeds maximum allowed upload size for fallback storage.');

            $method->invoke($optimizer, $oversizedPath, public_path('uploads/test_fallback'), 'uploads/test_fallback', 'webp', true);
        } finally {
            @unlink($oversizedPath);
        }
    }

    public function test_gallery_album_upload_rejects_partial_failure_batch_when_non_image_is_included(): void
    {
        $album = GalleryAlbum::create([
            'title' => 'Partial Failure Batch Test',
            'slug' => 'partial-failure-batch-test',
            'is_active' => true,
            'is_public' => true,
        ]);

        $validPhoto = UploadedFile::fake()->image('valid_shot.jpg', 600, 400);
        $badFile = UploadedFile::fake()->create('not_an_image.pdf', 200, 'application/pdf');

        $response = $this->actingAs($this->admin)->post(
            route('admin.gallery.photos.upload', $album),
            [
                'photos' => [$validPhoto, $badFile],
                'year' => '2026',
            ]
        );

        $response->assertSessionHasErrors(['photos.1']);
        $this->assertSame(0, GalleryPhoto::where('gallery_album_id', $album->id)->count());
    }
}
