<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserAccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected User $editor;

    protected User $support;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create([
            'name' => 'Lead Administrator',
            'email' => 'superadmin@dzuelsfoundation.org',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->editor = User::factory()->create([
            'name' => 'Content Specialist',
            'email' => 'editor@dzuelsfoundation.org',
            'role' => 'editor',
            'is_active' => true,
        ]);

        $this->support = User::factory()->create([
            'name' => 'Support Desk',
            'email' => 'support@dzuelsfoundation.org',
            'role' => 'support',
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_from_user_management(): void
    {
        $response = $this->get('/admin/users');
        $response->assertRedirect('/admin/login');

        $this->post('/admin/news', ['title' => 'Guest Post'])->assertRedirect('/admin/login');
        $this->put('/admin/settings', ['site_name' => 'Hacked'])->assertRedirect('/admin/login');
    }

    public function test_editor_is_forbidden_from_user_management_and_settings(): void
    {
        $response = $this->actingAs($this->editor)->get('/admin/users');
        $response->assertStatus(403);

        $responseSettings = $this->actingAs($this->editor)->get('/admin/settings');
        $responseSettings->assertStatus(403);

        foreach ([$this->editor, $this->support] as $nonSuperAdmin) {
            $this->actingAs($nonSuperAdmin)->post('/admin/users', [
                'name' => 'Escalated Admin',
                'email' => 'escalated@example.com',
                'role' => 'super_admin',
                'password' => 'secretPass123',
                'password_confirmation' => 'secretPass123',
            ])->assertForbidden();

            $this->actingAs($nonSuperAdmin)->put('/admin/settings', [
                'site_name' => 'Tampered Name',
            ])->assertForbidden();

            $this->actingAs($nonSuperAdmin)->postJson('/admin/settings/test-gemini', [
                'api_key' => 'test',
            ])->assertForbidden();
        }
    }

    public function test_editor_can_access_cms_pages(): void
    {
        $response = $this->actingAs($this->editor)->get('/admin/pages');
        $response->assertStatus(200);
    }

    public function test_super_admin_can_view_users_list(): void
    {
        $response = $this->actingAs($this->superAdmin)->get('/admin/users');

        $response->assertStatus(200);
        $response->assertSee('Lead Administrator');
        $response->assertSee('Content Specialist');
        $response->assertSee('Support Desk');
    }

    public function test_super_admin_can_create_staff_account(): void
    {
        $response = $this->actingAs($this->superAdmin)->post('/admin/users', [
            'name' => 'New Staff Member',
            'email' => 'newstaff@dzuelsfoundation.org',
            'role' => 'editor',
            'password' => 'secretPass123',
            'password_confirmation' => 'secretPass123',
            'is_active' => '1',
        ]);

        $response->assertRedirect('/admin/users');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'name' => 'New Staff Member',
            'email' => 'newstaff@dzuelsfoundation.org',
            'role' => 'editor',
            'is_active' => 1,
        ]);

        $newUser = User::where('email', 'newstaff@dzuelsfoundation.org')->first();
        $this->assertTrue(Hash::check('secretPass123', $newUser->password));

        $inactiveResp = $this->actingAs($this->superAdmin)->post('/admin/users', [
            'name' => 'Inactive Staff',
            'email' => 'inactivestaff@dzuelsfoundation.org',
            'role' => 'support',
            'password' => 'secretPass123',
            'password_confirmation' => 'secretPass123',
            'is_active' => '0',
        ]);
        $inactiveResp->assertRedirect('/admin/users');
        $this->assertDatabaseHas('users', [
            'email' => 'inactivestaff@dzuelsfoundation.org',
            'is_active' => 0,
        ]);
    }

    public function test_super_admin_can_update_staff_account(): void
    {
        $response = $this->actingAs($this->superAdmin)->put("/admin/users/{$this->editor->id}", [
            'name' => 'Senior Content Specialist',
            'email' => 'editor@dzuelsfoundation.org',
            'role' => 'editor',
            'is_active' => '1',
        ]);

        $response->assertRedirect('/admin/users');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $this->editor->id,
            'name' => 'Senior Content Specialist',
        ]);
    }

    public function test_super_admin_cannot_delete_themselves(): void
    {
        $response = $this->actingAs($this->superAdmin)->delete("/admin/users/{$this->superAdmin->id}");

        $response->assertRedirect();
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $this->superAdmin->id,
        ]);
    }

    public function test_super_admin_cannot_demote_or_deactivate_last_super_admin(): void
    {
        // Only one superAdmin exists in this test
        $response = $this->actingAs($this->superAdmin)->put("/admin/users/{$this->superAdmin->id}", [
            'name' => 'Lead Administrator',
            'email' => 'superadmin@dzuelsfoundation.org',
            'role' => 'editor', // Attempting demotion
            'is_active' => '1',
        ]);

        $response->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $this->superAdmin->id,
            'role' => 'super_admin',
        ]);
    }

    public function test_super_admin_can_toggle_user_status(): void
    {
        $this->assertTrue($this->editor->is_active);

        $response = $this->actingAs($this->superAdmin)->patch("/admin/users/{$this->editor->id}/toggle");

        $response->assertRedirect();
        $this->assertFalse($this->editor->fresh()->is_active);
    }

    public function test_deactivated_user_cannot_login(): void
    {
        $this->editor->update(['is_active' => false]);

        $response = $this->post('/admin/login', [
            'email' => 'editor@dzuelsfoundation.org',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_support_role_can_access_support_routes_but_is_forbidden_from_content_and_admin_routes(): void
    {
        $event = Event::create([
            'title' => 'Support View Event',
            'slug' => 'support-view-event',
            'summary' => 'Event summary for support role check.',
            'description' => 'Full event description for support role check.',
            'start_date' => now()->addWeek(),
            'status' => 'upcoming',
            'is_active' => true,
        ]);

        // Allowed for support
        $this->actingAs($this->support)->get('/admin')->assertOk();
        $this->actingAs($this->support)->get('/admin/profile')->assertOk();
        $this->actingAs($this->support)->get('/admin/inquiries')->assertOk();
        $this->actingAs($this->support)->get('/admin/messages')->assertOk();
        $this->actingAs($this->support)->get("/admin/events/{$event->id}/registrations")->assertOk();

        // Forbidden for support
        foreach ([
            '/admin/media',
            '/admin/pages',
            '/admin/team',
            '/admin/partners',
            '/admin/programmes',
            '/admin/events',
            '/admin/gallery',
            '/admin/news',
            '/admin/subscribers',
            '/admin/users',
            '/admin/settings',
        ] as $forbiddenGet) {
            $this->actingAs($this->support)->get($forbiddenGet)->assertForbidden();
        }

        $this->actingAs($this->support)->post('/admin/ai/generate', ['field_name' => 'title'])->assertForbidden();
        $this->actingAs($this->support)->post('/admin/news', ['title' => 'Blocked'])->assertForbidden();
        $this->actingAs($this->support)->post('/admin/gallery', ['title' => 'Blocked'])->assertForbidden();
        $this->actingAs($this->support)->post('/admin/media/upload', [])->assertForbidden();

        $registration = EventRegistration::create([
            'event_id' => $event->id,
            'full_name' => 'Reg User',
            'email' => 'reg@example.com',
            'phone' => '+2348000000001',
        ]);

        $this->actingAs($this->support)
            ->delete("/admin/events/{$event->id}/registrations/{$registration->id}")
            ->assertForbidden();
    }

    public function test_editor_role_can_access_content_and_media_routes_and_super_admin_can_access_all_routes(): void
    {
        $this->actingAs($this->editor)->get('/admin/media')->assertOk();
        $this->actingAs($this->editor)->get('/admin/team')->assertOk();
        $this->actingAs($this->editor)->get('/admin/partners')->assertOk();
        $this->actingAs($this->editor)->get('/admin/programmes')->assertOk();
        $this->actingAs($this->editor)->get('/admin/events')->assertOk();
        $this->actingAs($this->editor)->get('/admin/gallery')->assertOk();
        $this->actingAs($this->editor)->get('/admin/news')->assertOk();
        $this->actingAs($this->editor)->get('/admin/subscribers')->assertOk();
        $this->actingAs($this->editor)->postJson('/admin/ai/generate', [])->assertUnprocessable();

        $this->actingAs($this->superAdmin)->get('/admin/settings')->assertOk();
        $this->actingAs($this->superAdmin)->get('/admin/pages')->assertOk();
        $this->actingAs($this->superAdmin)->get('/admin/media')->assertOk();
        $this->actingAs($this->superAdmin)->get('/admin/subscribers')->assertOk();
    }

    public function test_destroy_registration_is_scoped_to_parent_event(): void
    {
        $eventA = Event::create([
            'title' => 'Event A',
            'slug' => 'event-a-scope',
            'summary' => 'Summary A',
            'description' => 'Description A',
            'start_date' => now()->addWeek(),
            'status' => 'upcoming',
            'is_active' => true,
        ]);

        $eventB = Event::create([
            'title' => 'Event B',
            'slug' => 'event-b-scope',
            'summary' => 'Summary B',
            'description' => 'Description B',
            'start_date' => now()->addWeeks(2),
            'status' => 'upcoming',
            'is_active' => true,
        ]);

        $registration = EventRegistration::create([
            'event_id' => $eventA->id,
            'full_name' => 'Scoped Attendee',
            'email' => 'scoped@example.com',
            'phone' => '+2348000000002',
        ]);

        $this->actingAs($this->superAdmin)
            ->delete("/admin/events/{$eventB->id}/registrations/{$registration->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('event_registrations', ['id' => $registration->id]);
    }

    public function test_unchecking_is_active_on_user_edit_deactivates_account(): void
    {
        $response = $this->actingAs($this->superAdmin)->put("/admin/users/{$this->editor->id}", [
            'name' => 'Content Specialist',
            'email' => 'editor@dzuelsfoundation.org',
            'role' => 'editor',
            'is_active' => '0',
        ]);

        $response->assertRedirect('/admin/users');
        $this->assertFalse($this->editor->fresh()->is_active);
    }
}
