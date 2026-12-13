<?php

namespace Tests\Feature\Console;

use App\Models\GalleryAlbum;
use App\Models\MediaItem;
use App\Models\User;
use Database\Seeders\EventSeeder;
use Database\Seeders\PageSectionSeeder;
use Database\Seeders\PartnerSeeder;
use Database\Seeders\ProgrammeSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\TeamMemberSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CleansUpUploadedFiles;
use Tests\TestCase;

class ArtisanCommandsTest extends TestCase
{
    use CleansUpUploadedFiles;
    use RefreshDatabase;

    private string $tempMetaDir;

    private string $tempIngestRelDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->snapshotUploadsDirectory();

        $this->tempMetaDir = public_path('uploads/test_cmd_meta_'.uniqid());
        @mkdir($this->tempMetaDir, 0755, true);

        $this->tempIngestRelDir = 'storage/framework/testing_ingest_'.uniqid();
        @mkdir(base_path($this->tempIngestRelDir.'/General Outreach'), 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempMetaDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempMetaDir);

        $ingestAbs = base_path($this->tempIngestRelDir);
        if (is_dir($ingestAbs)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($ingestAbs, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $item) {
                if ($item->isDir()) {
                    @rmdir($item->getPathname());
                } else {
                    @unlink($item->getPathname());
                }
            }
            @rmdir($ingestAbs);
        }

        $this->cleanupNewUploadFiles();
        parent::tearDown();
    }

    public function test_make_admin_command_creates_super_admin_and_rejects_invalid_options(): void
    {
        $this->artisan('app:make-admin', [
            '--email' => 'not-an-email',
            '--name' => 'Bad Email',
            '--password' => 'StrongPass123!',
        ])->assertFailed();

        $this->artisan('app:make-admin', [
            '--email' => 'chief@dzuelsfoundation.org',
            '--name' => 'Chief Admin',
            '--password' => 'short',
        ])->assertFailed();

        $this->artisan('app:make-admin', [
            '--email' => 'chief@dzuelsfoundation.org',
            '--name' => 'Chief Admin',
            '--password' => 'StrongPass123!',
        ])->assertSuccessful();

        $user = User::where('email', 'chief@dzuelsfoundation.org')->first();
        $this->assertNotNull($user);
        $this->assertSame('super_admin', $user->role);
    }

    public function test_extract_media_metadata_command_backfills_missing_dimensions_and_honors_limit(): void
    {
        $filename1 = 'cmd_meta_1.webp';
        $filename2 = 'cmd_meta_2.webp';
        foreach ([$filename1, $filename2] as $fname) {
            $img = imagecreatetruecolor(640, 480);
            imagewebp($img, $this->tempMetaDir.'/'.$fname, 85);
            imagedestroy($img);
        }

        $relDir = 'uploads/'.basename($this->tempMetaDir);

        $item1 = MediaItem::create([
            'filename' => $filename1,
            'file_path' => $relDir.'/'.$filename1,
            'file_size' => 1000,
            'mime_type' => 'image/webp',
            'source_type' => 'general',
            'is_public' => true,
        ]);

        $item2 = MediaItem::create([
            'filename' => $filename2,
            'file_path' => $relDir.'/'.$filename2,
            'file_size' => 1000,
            'mime_type' => 'image/webp',
            'source_type' => 'general',
            'is_public' => true,
        ]);

        $this->artisan('media:extract-metadata', ['--limit' => 1])
            ->assertSuccessful();

        $item1->refresh();
        $item2->refresh();

        $this->assertSame(640, $item1->width);
        $this->assertSame(480, $item1->height);
        $this->assertSame('sRGB', $item1->color_space);
        $this->assertNull($item2->width);
    }

    public function test_ingest_gallery_command_rejects_traversal_and_ingests_temp_folder(): void
    {
        $this->artisan('media:ingest-gallery', [
            '--folder' => '../outside-workspace',
        ])->assertFailed();

        $sourcePath = base_path($this->tempIngestRelDir.'/General Outreach/sample_2025.jpg');
        $img = imagecreatetruecolor(800, 600);
        imagejpeg($img, $sourcePath, 85);
        imagedestroy($img);

        $this->artisan('media:ingest-gallery', [
            '--folder' => $this->tempIngestRelDir,
            '--limit' => 1,
        ])->assertSuccessful();

        $this->assertSame(1, MediaItem::count());
    }

    public function test_ingest_techday_command_rejects_invalid_year_and_launch_check_runs(): void
    {
        $this->artisan('media:ingest-techday', [
            '--year' => 1999,
        ])->assertFailed();

        $this->seed([
            SettingSeeder::class,
            PageSectionSeeder::class,
            ProgrammeSeeder::class,
            EventSeeder::class,
            PartnerSeeder::class,
            TeamMemberSeeder::class,
        ]);

        GalleryAlbum::create([
            'title' => 'Seeded Launch Album',
            'slug' => 'seeded-launch-album',
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->artisan('app:launch-check')
            ->expectsOutputToContain('Launch Check Suite')
            ->assertSuccessful();
    }
}
