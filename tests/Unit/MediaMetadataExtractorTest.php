<?php

namespace Tests\Unit;

use App\Services\MediaMetadataExtractor;
use Tests\TestCase;

class MediaMetadataExtractorTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = storage_path('framework/testing_metadata_'.uniqid());
        @mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);
        parent::tearDown();
    }

    public function test_extracts_dimensions_aspect_ratio_mime_and_srgb_for_gd_image(): void
    {
        $extractor = new MediaMetadataExtractor;
        $path = $this->tempDir.'/sample_photo.webp';

        $img = imagecreatetruecolor(1600, 900);
        imagewebp($img, $path, 85);
        imagedestroy($img);

        $meta = $extractor->extract($path);

        $this->assertSame(1600, $meta['width']);
        $this->assertSame(900, $meta['height']);
        $this->assertSame('image/webp', $meta['mime_type']);
        $this->assertSame('sRGB', $meta['color_space']);
        $this->assertGreaterThan(0, $meta['file_size']);
    }

    public function test_handles_missing_and_corrupt_files_gracefully(): void
    {
        $extractor = new MediaMetadataExtractor;

        $missing = $extractor->extract($this->tempDir.'/does-not-exist.webp');
        $this->assertNull($missing['width']);
        $this->assertNull($missing['height']);
        $this->assertNull($missing['taken_at']);
        $this->assertSame(0, $missing['file_size']);
        $this->assertFalse($missing['has_exif']);

        $corruptPath = $this->tempDir.'/corrupt.webp';
        file_put_contents($corruptPath, 'NOT_AN_IMAGE_BINARY_STREAM');
        $corrupt = $extractor->extract($corruptPath);

        $this->assertNull($corrupt['width']);
        $this->assertNull($corrupt['height']);
        $this->assertGreaterThan(0, $corrupt['file_size']);
        $this->assertFalse($corrupt['has_exif']);
    }

    public function test_parses_exif_datetime_when_exif_segment_is_present(): void
    {
        $extractor = new MediaMetadataExtractor;
        $jpegPath = $this->tempDir.'/with_exif.jpg';

        $img = imagecreatetruecolor(800, 600);
        imagejpeg($img, $jpegPath, 80);
        imagedestroy($img);

        if (function_exists('exif_read_data')) {
            // Build minimal TIFF + IFD0 + ExifIFD with DateTimeOriginal (0x9003) and Make (0x010F)
            $tiffHeader = "II*\0".pack('V', 8);
            $ifd0 = pack('v', 2);
            $makeStr = "Canon\0";
            $dateStr = "2025:10:25 14:30:00\0";

            $ifd0EntriesStart = 8;
            $ifd0Size = 2 + (2 * 12) + 4; // 30 bytes -> ends at offset 38
            $makeOffset = $ifd0EntriesStart + $ifd0Size; // 38
            $exifIfdOffset = $makeOffset + strlen($makeStr); // 44
            $exifIfdSize = 2 + 12 + 4; // 18 -> ends at 62
            $dateOffset = $exifIfdOffset + $exifIfdSize; // 62

            $ifd0 .= pack('vvVV', 0x010F, 2, strlen($makeStr), $makeOffset);
            $ifd0 .= pack('vvVV', 0x8769, 4, 1, $exifIfdOffset);
            $ifd0 .= pack('V', 0);

            $exifIfd = pack('v', 1)
                .pack('vvVV', 0x9003, 2, strlen($dateStr), $dateOffset)
                .pack('V', 0);

            $app1Body = "Exif\0\0".$tiffHeader.$ifd0.$makeStr.$exifIfd.$dateStr;
            $app1Segment = "\xFF\xE1".pack('n', strlen($app1Body) + 2).$app1Body;

            $rawJpeg = file_get_contents($jpegPath);
            file_put_contents($jpegPath, "\xFF\xD8".$app1Segment.substr($rawJpeg, 2));

            $meta = $extractor->extract($jpegPath);
            $this->assertTrue($meta['has_exif']);
            $this->assertSame('Canon', $meta['camera_make']);
            $this->assertNotNull($meta['taken_at']);
            $this->assertSame('2025-10-25 14:30:00', $meta['taken_at']->format('Y-m-d H:i:s'));
        } else {
            $meta = $extractor->extract($jpegPath);
            $this->assertSame(800, $meta['width']);
        }
    }
}
