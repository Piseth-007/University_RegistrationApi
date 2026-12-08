<?php

namespace Tests\Feature;

use App\Models\PortalNotification;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicAndSupportApiTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;
    private Role $staffRole;
    private Role $studentRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::create(['name' => 'admin', 'description' => 'System administrator']);
        $this->staffRole = Role::create(['name' => 'staff', 'description' => 'University Staff']);
        $this->studentRole = Role::create(['name' => 'student', 'description' => 'University Student']);
    }

    public function test_public_can_submit_contact_inquiry_and_staff_can_reply(): void
    {
        $res = $this->postJson('/api/v1/contact', [
            'full_name' => 'Sovann Dara',
            'email' => 'sovann@example.com',
            'phone' => '+855 12 345 678',
            'subject' => 'Admission Requirements',
            'message' => 'What documents are required for Computer Science?',
        ])->assertCreated();

        $inquiryId = $res->json('data.id');

        $staff = User::factory()->create(['role_id' => $this->staffRole->id]);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/admin/contact-inquiries?status=new')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->patchJson("/api/v1/admin/contact-inquiries/{$inquiryId}", [
            'admin_reply' => 'Please upload your National ID, BacII certificate, and portrait photo.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'replied');
    }

    public function test_student_support_ticket_and_staff_reply_notifies_student(): void
    {
        $student = User::factory()->create(['role_id' => $this->studentRole->id]);
        $otherStudent = User::factory()->create(['role_id' => $this->studentRole->id]);
        $staff = User::factory()->create(['role_id' => $this->staffRole->id]);

        Sanctum::actingAs($student);

        $createRes = $this->postJson('/api/v1/support-tickets', [
            'category' => 'Document Upload',
            'subject' => 'Unable to upload PDF',
            'message' => 'My BacII scan is 6MB, how can I compress it?',
        ])->assertCreated();

        $ticketId = $createRes->json('data.id');

        $this->getJson('/api/v1/support-tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Other student cannot view this ticket
        Sanctum::actingAs($otherStudent);
        $this->getJson("/api/v1/support-tickets/{$ticketId}")->assertForbidden();

        // Staff replies and resolves ticket -> student gets notification
        Sanctum::actingAs($staff);
        $this->patchJson("/api/v1/admin/support-tickets/{$ticketId}", [
            'status' => SupportTicket::STATUS_RESOLVED,
            'staff_reply' => 'Please reduce the PDF below 5 MB or upload a clear JPG scan.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', SupportTicket::STATUS_RESOLVED);

        $this->assertDatabaseHas('portal_notifications', [
            'user_id' => $student->id,
            'action_route' => '/help-support',
        ]);
    }

    public function test_news_cms_crud_and_public_published_filtering(): void
    {
        $admin = User::factory()->create(['role_id' => $this->adminRole->id]);
        Sanctum::actingAs($admin);

        // Published article
        $pubRes = $this->postJson('/api/v1/admin/news', [
            'title' => '2026-2027 First Intake Admissions Open',
            'category' => 'Admissions',
            'summary' => 'Online registration is now open for all faculties.',
            'content' => 'Full admission details for the 2026-2027 academic year.',
            'is_featured' => true,
            'is_published' => true,
        ])->assertCreated();

        $slug = $pubRes->json('data.slug');
        $id = $pubRes->json('data.id');

        // Draft (unpublished) article
        $draftRes = $this->postJson('/api/v1/admin/news', [
            'title' => 'Internal Draft Notice',
            'category' => 'Announcements',
            'summary' => 'Not published yet.',
            'content' => 'Draft body.',
            'is_published' => false,
        ])->assertCreated();

        $draftSlug = $draftRes->json('data.slug');

        // Public list only shows published article
        $this->getJson('/api/v1/news')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', $slug);

        $this->getJson("/api/v1/news/{$slug}")->assertOk();
        $this->getJson("/api/v1/news/{$draftSlug}")->assertNotFound();

        // Admin can update & delete
        $this->putJson("/api/v1/admin/news/{$id}", [
            'title' => '2026-2027 Admissions Extended',
        ])->assertOk();

        $this->deleteJson("/api/v1/admin/news/{$id}")->assertOk();
    }
}
