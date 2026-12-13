<?php

namespace Tests\Unit;

use App\Services\ImageOptimizerService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImageOptimizerServiceTest extends TestCase
{
    protected ImageOptimizerService $optimizer;

    protected string $testTempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->optimizer = app(ImageOptimizerService::class);
        $this->testTempDir = public_path('uploads/test_unit');

        if (! file_exists($this->testTempDir)) {
            @mkdir($this->testTempDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        if (file_exists($this->testTempDir)) {
            foreach (glob($this->testTempDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->testTempDir);
        }
        parent::tearDown();
    }

    public function test_optimizer_detects_gd_availability(): void
    {
        $this->assertTrue($this->optimizer->isGdAvailable());
    }

    public function test_optimizer_converts_image_to_webp_strictly_under_180kb_and_cleans_source(): void
    {
        // Generate a simulated 2000x1500 high-res image
        $tempSource = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_img_'.bin2hex(random_bytes(8)).'.jpg';
        $canvas = imagecreatetruecolor(2000, 1500);

        // Fill with randomized gradient/noise to test compression resistance
        for ($y = 0; $y < 1500; $y += 30) {
            $color = imagecolorallocate($canvas, ($y * 7) % 255, ($y * 13) % 255, ($y * 19) % 255);
            imagefilledrectangle($canvas, 0, $y, 2000, $y + 30, $color);
        }

        imagejpeg($canvas, $tempSource, 95);
        imagedestroy($canvas);

        $this->assertFileExists($tempSource);
        $sourceSize = filesize($tempSource);
        $this->assertGreaterThan(50000, $sourceSize);

        // Execute optimization
        $savedRelativePath = $this->optimizer->optimize(
            $tempSource,
            'uploads/test_unit',
            1600,
            1600,
            82,
            ImageOptimizerService::MAX_BYTES
        );

        $savedFullPath = public_path($savedRelativePath);

        // Verify output properties
        $this->assertFileExists($savedFullPath);
        $this->assertStringEndsWith('.webp', $savedRelativePath);

        $outputSize = filesize($savedFullPath);
        $this->assertLessThanOrEqual(
            ImageOptimizerService::MAX_BYTES,
            $outputSize,
            "Optimized image size ({$outputSize} bytes) exceeded maximum ceiling of 180 KB"
        );

        // Verify source file was cleaned up / deleted
        $this->assertFileDoesNotExist($tempSource, 'Original source file was not deleted after optimization');

        // Cleanup
        if (file_exists($savedFullPath)) {
            @unlink($savedFullPath);
        }
    }

    public function test_optimizer_handles_uploaded_file_instance_and_deletes_temp(): void
    {
        $uploaded = UploadedFile::fake()->image('test_upload.png', 1200, 900);
        $tempPath = $uploaded->getRealPath();
        $this->assertFileExists($tempPath);

        $savedRelativePath = $this->optimizer->optimize(
            $uploaded,
            'uploads/test_unit',
            1200,
            900
        );

        $savedFullPath = public_path($savedRelativePath);

        $this->assertFileExists($savedFullPath);
        $this->assertStringEndsWith('.webp', $savedRelativePath);
        $this->assertLessThanOrEqual(ImageOptimizerService::MAX_BYTES, filesize($savedFullPath));

        // Cleanup
        if (file_exists($savedFullPath)) {
            @unlink($savedFullPath);
        }
    }

    public function test_optimizer_rejects_svg_fallback_to_prevent_stored_xss(): void
    {
        $svgPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_svg_'.bin2hex(random_bytes(8)).'.svg';
        file_put_contents($svgPath, '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="100"><rect width="200" height="100" fill="blue"/></svg>');

        try {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Unsupported image format for fallback storage: .svg');

            $this->optimizer->optimize(
                $svgPath,
                'uploads/test_unit'
            );
        } finally {
            @unlink($svgPath);
        }
    }

    public function test_optimizer_rejects_unsupported_extension_on_fallback(): void
    {
        $txtPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_script_'.bin2hex(random_bytes(8)).'.sh';
        file_put_contents($txtPath, '#!/bin/bash\necho "hello"');

        try {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Unsupported image format for fallback storage');

            $this->optimizer->optimize(
                $txtPath,
                'uploads/test_unit'
            );
        } finally {
            @unlink($txtPath);
        }
    }

    public function test_optimizer_get_environment_status_returns_structured_diagnostics(): void
    {
        $status = $this->optimizer->getEnvironmentStatus();

        $this->assertIsArray($status);
        $this->assertArrayHasKey('is_operational', $status);
        $this->assertArrayHasKey('active_engine', $status);
        $this->assertArrayHasKey('gd', $status);
        $this->assertArrayHasKey('imagick', $status);
        $this->assertArrayHasKey('php', $status);
        $this->assertArrayHasKey('storage', $status);

        $this->assertTrue($status['gd']['loaded']);
        $this->assertTrue($status['gd']['available']);
        $this->assertSame('gd', $status['active_engine']);
    }

    public function test_optimizer_test_compression_executes_successfully(): void
    {
        $result = $this->optimizer->testCompression();

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertSame('gd', $result['engine']);
        $this->assertArrayHasKey('output_bytes', $result);
        $this->assertGreaterThan(0, $result['output_bytes']);
        $this->assertLessThanOrEqual(ImageOptimizerService::MAX_BYTES, $result['output_bytes']);
    }
}
