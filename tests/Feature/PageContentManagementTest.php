<?php

namespace Tests\Feature;

use App\Models\PageSection;
use App\Models\Partner;
use App\Models\User;
use Database\Seeders\PageSectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CleansUpUploadedFiles;
use Tests\TestCase;

class PageContentManagementTest extends TestCase
{
    use CleansUpUploadedFiles;
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->snapshotUploadsDirectory();
        $this->seed(PageSectionSeeder::class);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        $this->cleanupNewUploadFiles();
        parent::tearDown();
    }

    public function test_guest_is_redirected_from_admin_pages(): void
    {
        $response = $this->get('/admin/pages');
        $response->assertRedirect('/admin/login');
    }

    public function test_admin_can_view_pages_list(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/pages');

        $response->assertStatus(200);
        $response->assertSee('Home Page');
        $response->assertSee('About Us');
        $response->assertSee('Programmes Index');
        $response->assertSee('Contact Us');
        $response->assertSee('Donate & Support');
        $response->assertSee('Get Involved');
    }

    public function test_admin_can_view_page_editor(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/pages/home');

        $response->assertStatus(200);
        $response->assertSee('Editing Home Page');
        $response->assertSee('Section: Hero');
        $response->assertSee('Section: Who We Are');
    }

    public function test_admin_can_update_page_section(): void
    {
        $response = $this->actingAs($this->admin)->put('/admin/pages/home/sections/hero', [
            'headline' => 'New Hero Headline Text',
            'subheadline' => 'Custom Subheadline',
            'body_text' => 'New body copy description for testing.',
            'button_text' => 'Custom Button',
            'button_url' => '/donate',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('page_sections', [
            'page_key' => 'home',
            'section_key' => 'hero',
            'headline' => 'New Hero Headline Text',
            'subheadline' => 'Custom Subheadline',
            'body_text' => 'New body copy description for testing.',
            'button_text' => 'Custom Button',
            'button_url' => '/donate',
        ]);
    }

    public function test_admin_can_upload_section_image(): void
    {
        $fakeImage = UploadedFile::fake()->image('test-banner.webp', 800, 600);

        $response = $this->actingAs($this->admin)->put('/admin/pages/home/sections/hero', [
            'headline' => 'Updated Banner',
            'image' => $fakeImage,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $section = PageSection::where('page_key', 'home')->where('section_key', 'hero')->first();
        $this->assertNotNull($section);
        $this->assertNotNull($section->image_path);
        $this->assertStringStartsWith('uploads/cms/', $section->image_path);
        $this->assertStringEndsWith('.webp', $section->image_path);

        $fullPath = public_path($section->image_path);
        $this->assertTrue(File::exists($fullPath));

        // Clean up created file
        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    public function test_admin_can_update_famoyinka_library_photos_and_view_on_homepage(): void
    {
        $payload = [
            'headline' => 'Famoyinka Memorial Sanctuary Test',
            'subheadline' => 'Literacy Haven',
            'body_text' => 'Updated library sanctuary description.',
            'button_text' => 'Read More',
            'button_url' => '/programmes/famoyinka-memorial-library',
            'meta_data' => [
                'photos' => [
                    [
                        'image' => 'uploads/test/custom-photo-01.webp',
                        'label' => 'Custom Book Club',
                        'alt' => 'Students at book club',
                    ],
                    [
                        'image' => 'uploads/test/custom-photo-02.webp',
                        'label' => 'Art Showcase',
                        'alt' => 'Students drawing',
                    ],
                    [
                        'image' => 'uploads/test/custom-photo-03.webp',
                        'label' => 'Debate Circle',
                        'alt' => 'Debate competition',
                    ],
                    [
                        'image' => 'uploads/test/custom-photo-04.webp',
                        'label' => 'Nature Tour',
                        'alt' => 'Trip excursion',
                    ],
                ],
            ],
        ];

        $response = $this->actingAs($this->admin)->put('/admin/pages/home/sections/famoyinka_library', $payload);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('page_sections', [
            'page_key' => 'home',
            'section_key' => 'famoyinka_library',
            'headline' => 'Famoyinka Memorial Sanctuary Test',
            'subheadline' => 'Literacy Haven',
        ]);

        $homeResponse = $this->get('/');
        $homeResponse->assertStatus(200);
        $homeResponse->assertSee('Famoyinka Memorial Sanctuary Test');
        $homeResponse->assertSee('Custom Book Club');
        $homeResponse->assertSee('Art Showcase');
        $homeResponse->assertSee('Debate Circle');
        $homeResponse->assertSee('Nature Tour');
        $homeResponse->assertSee('uploads/test/custom-photo-01.webp');
    }

    public function test_invalid_page_key_returns_404(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/pages/non_existent_page');
        $response->assertStatus(404);
    }

    public function test_page_section_rejects_javascript_or_unsafe_button_url_schemes(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)', '//evil.example/phish'] as $unsafeUrl) {
            $response = $this->actingAs($this->admin)->put('/admin/pages/home/sections/hero', [
                'headline' => 'Hero Headline',
                'button_url' => $unsafeUrl,
            ]);

            $response->assertSessionHasErrors('button_url');
        }

        $safeRelative = $this->actingAs($this->admin)->put('/admin/pages/home/sections/hero', [
            'headline' => 'Hero Headline',
            'button_url' => '/programmes',
        ]);
        $safeRelative->assertSessionDoesntHaveErrors('button_url');
    }

    public function test_inline_styler_does_not_leak_raw_javascript_into_page_editor(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/pages/home');

        $response->assertOk();
        $response->assertSee('x-data="inlineStyler(', false);
        $response->assertDontSee('escaped.replace(/\\[crimson\\]', false);
        $response->assertDontSee('$1</span>\');', false);
    }

    public function test_admin_can_edit_and_toggle_partners_sections_on_home_and_about(): void
    {
        Partner::create([
            'name' => 'Test Partner Org',
            'logo' => 'front/images/ascend.jpg',
            'website_url' => 'https://example.org',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $homeEdit = $this->actingAs($this->admin)->get('/admin/pages/home');
        $homeEdit->assertOk();
        $homeEdit->assertSee('Section: Partners');
        $homeEdit->assertSeeText('Partner Organizations & Logos');
        $homeEdit->assertSeeText('Test Partner Org');

        $aboutEdit = $this->actingAs($this->admin)->get('/admin/pages/about');
        $aboutEdit->assertOk();
        $aboutEdit->assertSee('Section: Partners');
        $aboutEdit->assertSeeText('Partner Organizations & Logos');

        $this->actingAs($this->admin)->put('/admin/pages/home/sections/partners', [
            'subheadline' => 'Global Allies',
            'headline' => 'Trusted Institutional Supporters',
            'body_text' => 'Working together across Nigeria.',
            'is_active' => '1',
        ])->assertRedirect();

        $this->actingAs($this->admin)->put('/admin/pages/about/sections/partners', [
            'subheadline' => 'Institutional Allies',
            'headline' => 'Strategic Community Partners',
            'body_text' => 'Scaling education through shared commitment.',
            'is_active' => '1',
        ])->assertRedirect();

        $this->get('/')->assertOk()
            ->assertSeeText('Global Allies')
            ->assertSeeText('Trusted Institutional Supporters')
            ->assertSeeText('Working together across Nigeria.');

        $this->get('/about')->assertOk()
            ->assertSeeText('Institutional Allies')
            ->assertSeeText('Strategic Community Partners')
            ->assertSeeText('Scaling education through shared commitment.');

        // Hiding on Home hides the section on /
        $this->actingAs($this->admin)->post('/admin/pages/home/sections/partners/toggle-status')->assertRedirect();
        $this->get('/')->assertOk()->assertDontSeeText('Trusted Institutional Supporters');
    }

    public function test_admin_can_add_and_remove_partner_from_pages_editor(): void
    {
        $logo = UploadedFile::fake()->image('inline-partner.png', 200, 100);

        $storeResponse = $this->actingAs($this->admin)->post('/admin/partners', [
            'return_page' => 'about',
            'name' => 'Inline Added Partner',
            'website_url' => 'https://inline-partner.example.org',
            'sort_order' => 1,
            'is_active' => '1',
            'logo' => $logo,
        ]);

        $storeResponse->assertRedirect(route('admin.pages.edit', 'about'));
        $partner = Partner::where('name', 'Inline Added Partner')->firstOrFail();

        $this->get('/about')->assertOk()->assertSee('alt="Inline Added Partner"', false);

        $destroyResponse = $this->actingAs($this->admin)->delete('/admin/partners/'.$partner->id, [
            'return_page' => 'about',
        ]);

        $destroyResponse->assertRedirect(route('admin.pages.edit', 'about'));
        $this->assertDatabaseMissing('partners', ['id' => $partner->id]);
    }
}
