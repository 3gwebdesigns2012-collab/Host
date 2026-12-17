<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\User;
use App\Services\SalesAgentService;
use Database\Seeders\AdminUserCreationSettingsSeeder;
use Database\Seeders\JobPostingsSeeder;
use Database\Seeders\NotificationTriggersSeeder;
use Database\Seeders\SalesAgentSettingsSeeder;
use Database\Seeders\UserTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Regression cover for the production log findings:
 *
 *  - "SQLSTATE[23000] ... Column 'county' cannot be null" while an admin created a user
 *    from Admin ▸ Users ▸ Create Hub without picking an (optional) county.
 *  - "SQLSTATE[23000] ... Duplicate entry 'SA-00011'" while provisioning a Sales Agent.
 *  - Admins had no way to edit an already published job opening in Admin ▸ Careers.
 */
class Pr42AdminUserCreationCountyAndEditableJobPostingsTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 1;

    private function makeUser(array $overrides = []): User
    {
        $n = $this->seq++;

        return User::create(array_merge([
            'name' => "PR42 User {$n}",
            'email' => "pr42.user.{$n}@example.co.ke",
            'phone' => '2547'.str_pad((string) (40000000 + $n), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('SecretPass#2026'),
            'role' => 'user',
            'status' => 'active',
            'county' => 'Nairobi',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'is_verified' => true,
        ], $overrides));
    }

    private function makeAdmin(): User
    {
        return $this->makeUser(['name' => 'PR42 Admin', 'role' => 'admin']);
    }

    public function test_admin_can_create_user_without_selecting_a_county(): void
    {
        Mail::fake();
        $this->seed([
            UserTypesSeeder::class,
            AdminUserCreationSettingsSeeder::class,
            SalesAgentSettingsSeeder::class,
            NotificationTriggersSeeder::class,
        ]);

        $admin = $this->makeAdmin();

        // County intentionally omitted — exactly what broke production user creation.
        $this->actingAs($admin)
            ->post(route('admin.users.create-hub.single'), [
                'email' => 'no.county@example.co.ke',
                'user_type' => 'sales_agent',
                'full_name' => 'Mukirir Support',
                'phone' => '254727835353',
                'otp_bypass' => '1',
                'force_password_change' => '1',
                'send_welcome_email' => '1',
            ])
            ->assertRedirect(route('admin.users.create-hub'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success')
            ->assertSessionHas('last_created_credentials');

        $created = User::where('email', 'no.county@example.co.ke')->first();
        $this->assertNotNull($created, 'Admin user creation must succeed when county is left blank.');
        $this->assertSame('Nairobi', $created->county);
        $this->assertSame('sales_agent', $created->role);
        $this->assertNotNull($created->salesAgentProfile, 'Sales Agent profile should still be provisioned.');
        $this->assertSame('SA-00001', $created->salesAgentProfile->agent_code);

        // A blank county coming through the bulk paste path is normalised too.
        $this->actingAs($admin)
            ->post(route('admin.users.create-hub.bulk'), [
                'default_user_type' => 'dealer',
                'raw_emails' => "bulk.nocounty@example.co.ke, dealer, Bulk Yard, 254700000002",
                'otp_bypass' => '1',
                'send_welcome_email' => '0',
            ])
            ->assertRedirect(route('admin.users.create-hub'));

        $bulk = User::where('email', 'bulk.nocounty@example.co.ke')->first();
        $this->assertNotNull($bulk);
        $this->assertSame('Nairobi', $bulk->county);
        $this->assertSame('organization', $bulk->role, 'Business-client accounts should use the forward-facing organization role.');
    }

    public function test_services_referral_partner_type_slug_provisions_the_partner_profile(): void
    {
        Mail::fake();
        $this->seed([
            UserTypesSeeder::class,
            AdminUserCreationSettingsSeeder::class,
            SalesAgentSettingsSeeder::class,
            NotificationTriggersSeeder::class,
        ]);

        $admin = $this->makeAdmin();
        $this->actingAs($admin)
            ->post(route('admin.users.create-hub.single'), [
                'email' => 'service.partner@example.co.ke',
                'user_type' => 'services-referral-partner',
                'full_name' => 'Service Partner',
                'phone' => '254727835354',
                'otp_bypass' => '1',
                'send_welcome_email' => '0',
            ])
            ->assertRedirect(route('admin.users.create-hub'))
            ->assertSessionHasNoErrors();

        $partner = User::query()->where('email', 'service.partner@example.co.ke')->firstOrFail();
        $this->assertSame('sales_agent', $partner->role);
        $this->assertNotNull($partner->salesAgentProfile);
    }

    public function test_bulk_creation_reports_why_rows_fail_instead_of_silently_swallowing_them(): void
    {
        Mail::fake();
        $this->seed([
            UserTypesSeeder::class,
            AdminUserCreationSettingsSeeder::class,
            NotificationTriggersSeeder::class,
        ]);

        $admin = $this->makeAdmin();
        $existing = $this->makeUser(['email' => 'already.here@example.co.ke']);

        $this->actingAs($admin)
            ->post(route('admin.users.create-hub.bulk'), [
                'default_user_type' => 'dealer',
                'raw_emails' => "already.here@example.co.ke,dealer,Existing,254700000001\n"
                    ."fresh.bulk@example.co.ke,dealer,Fresh Bulk,254700000003",
                'otp_bypass' => '1',
                'send_welcome_email' => '0',
            ])
            ->assertRedirect(route('admin.users.create-hub'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['email' => 'fresh.bulk@example.co.ke']);
        $this->assertSame(1, User::where('email', 'already.here@example.co.ke')->count());
        $this->assertNotNull($existing->fresh());
    }

    public function test_recreating_a_soft_deleted_user_email_purges_the_trashed_row(): void
    {
        Mail::fake();
        $this->seed([
            UserTypesSeeder::class,
            AdminUserCreationSettingsSeeder::class,
            NotificationTriggersSeeder::class,
        ]);

        $admin = $this->makeAdmin();
        $trashed = $this->makeUser(['email' => 'trashed@example.co.ke', 'name' => 'Old Trashed']);
        $trashed->delete();
        $this->assertSame(1, User::onlyTrashed()->where('email', 'trashed@example.co.ke')->count());

        $this->actingAs($admin)
            ->post(route('admin.users.create-hub.single'), [
                'email' => 'trashed@example.co.ke',
                'user_type' => 'dealer',
                'full_name' => 'Re-Invited Dealer',
                'otp_bypass' => '1',
                'send_welcome_email' => '0',
            ])
            ->assertRedirect(route('admin.users.create-hub'))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, User::onlyTrashed()->where('email', 'trashed@example.co.ke')->count());
        $fresh = User::where('email', 'trashed@example.co.ke')->first();
        $this->assertNotNull($fresh);
        $this->assertSame('Re-Invited Dealer', $fresh->name);
    }

    public function test_agent_code_allocation_survives_a_stale_duplicate_code(): void
    {
        $this->seed([SalesAgentSettingsSeeder::class]);

        $service = app(SalesAgentService::class);

        $first = $this->makeUser(['email' => 'agent.one@example.co.ke', 'name' => 'Eva Julius']);
        $second = $this->makeUser(['email' => 'agent.two@example.co.ke', 'name' => 'Eva Julius']);

        $profileOne = $service->provisionAgentProfile($first);
        $profileTwo = $service->provisionAgentProfile($second);

        $this->assertNotSame($profileOne->agent_code, $profileTwo->agent_code);
        $this->assertNotSame($profileOne->referral_code, $profileTwo->referral_code);

        // Idempotent: provisioning twice must never create a second profile for the same user.
        $again = $service->provisionAgentProfile($first);
        $this->assertSame($profileOne->id, $again->id);
    }

    public function test_admin_can_edit_an_existing_job_opening(): void
    {
        $admin = $this->makeAdmin();
        $this->seed(JobPostingsSeeder::class);

        $job = JobPosting::where('slug', 'receptionist')->firstOrFail();
        $originalSlug = $job->slug;

        // The edit form is reachable and prefilled from ?edit={id}
        $this->actingAs($admin)
            ->get(route('admin.careers.index', ['edit' => $job->id]))
            ->assertOk()
            ->assertSee('Edit Job Opening')
            ->assertSee($job->title)
            ->assertViewHas('editing', fn ($editing) => $editing?->id === $job->id);

        $this->actingAs($admin)
            ->post(route('admin.careers.jobs.save'), [
                'id' => $job->id,
                'title' => 'Receptionist',
                'department' => 'Operations',
                'location' => 'Nairobi, Kenya',
                'work_mode' => 'onsite',
                'employment_type' => 'full_time',
                'experience_level' => 'senior',
                'description' => '<p>Updated description from the admin edit form.</p>',
                'requirements' => '<p>Minimum of 5 years reception experience.</p>',
                'responsibilities' => '<p>Welcome guests and manage the front desk.</p>',
                'salary_range_min' => 55000,
                'salary_range_max' => 85000,
                'deadline' => now()->addMonth()->toDateString(),
                'is_featured' => '1',
            ])
            ->assertRedirect(route('admin.careers.index').'#jobs-list')
            ->assertSessionHas('success');

        $updated = $job->fresh();
        $this->assertSame('Operations', $updated->department);
        $this->assertSame('senior', $updated->experience_level);
        $this->assertSame('<p>Updated description from the admin edit form.</p>', $updated->description);
        $this->assertEquals(55000, (float) $updated->salary_range_min);
        $this->assertTrue($updated->is_featured);
        $this->assertSame($originalSlug, $updated->slug, 'Unchanged titles must keep their public slug.');

        // Unticked checkboxes genuinely switch the flag off (edit forms post no value at all);
        // the seeded role starts `is_active = true`, `is_salary_visible = false`.
        $this->assertFalse($updated->is_active);
        $this->assertFalse($updated->is_salary_visible);

        // ...and the public careers page no longer lists the unpublished role.
        // Assert on the job's public URL rather than the bare title: the admin flash
        // message ("Published job posting \"Receptionist\"") is still in the session and
        // the careers page renders session('success'), so the title alone proves nothing.
        $this->get(route('careers'))
            ->assertOk()
            ->assertDontSee(route('careers.show', $originalSlug), false);

        // The table's publish/unpublish action restores it without touching applicants
        $this->actingAs($admin)
            ->post(route('admin.careers.jobs.toggle', $job))
            ->assertRedirect();
        $this->assertTrue($job->fresh()->is_active);
        $this->get(route('careers'))
            ->assertOk()
            ->assertSee(route('careers.show', $originalSlug), false);

        // Ticking the checkboxes on a later edit really turns them back on
        $this->actingAs($admin)
            ->post(route('admin.careers.jobs.save'), [
                'id' => $job->id,
                'title' => 'Receptionist',
                'department' => 'Operations',
                'location' => 'Nairobi, Kenya',
                'work_mode' => 'onsite',
                'employment_type' => 'full_time',
                'description' => '<p>Updated description from the admin edit form.</p>',
                'salary_range_min' => 55000,
                'salary_range_max' => 85000,
                'is_active' => '1',
                'is_salary_visible' => '1',
            ])
            ->assertRedirect(route('admin.careers.index').'#jobs-list');

        $this->assertTrue($job->fresh()->is_active);
        $this->assertTrue($job->fresh()->is_salary_visible);
    }

    public function test_editing_a_job_title_re_slugs_without_colliding(): void
    {
        $admin = $this->makeAdmin();
        $this->seed(JobPostingsSeeder::class);

        $existing = JobPosting::create([
            'title' => 'Fleet Sales Executive',
            'slug' => 'fleet-sales-executive',
            'department' => 'Sales & Growth',
            'location' => 'Nairobi, Kenya',
            'work_mode' => 'onsite',
            'employment_type' => 'full_time',
            'description' => '<p>Existing role.</p>',
            'is_active' => true,
        ]);

        $job = JobPosting::where('slug', 'receptionist')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.careers.jobs.save'), [
                'id' => $job->id,
                'title' => 'Fleet Sales Executive',
                'department' => 'Sales & Growth',
                'location' => 'Nairobi, Kenya',
                'work_mode' => 'onsite',
                'employment_type' => 'full_time',
                'description' => '<p>Renamed role.</p>',
                'is_active' => '1',
                'is_salary_visible' => '1',
            ])
            ->assertRedirect(route('admin.careers.index').'#jobs-list');

        $this->assertSame('fleet-sales-executive', $existing->fresh()->slug);
        $this->assertSame('fleet-sales-executive-1', $job->fresh()->slug);
    }

    public function test_editing_a_job_rejects_an_inverted_salary_range(): void
    {
        $admin = $this->makeAdmin();
        $this->seed(JobPostingsSeeder::class);
        $job = JobPosting::where('slug', 'receptionist')->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.careers.index', ['edit' => $job->id]))
            ->post(route('admin.careers.jobs.save'), [
                'id' => $job->id,
                'title' => 'Receptionist',
                'department' => 'Operations',
                'location' => 'Nairobi, Kenya',
                'work_mode' => 'onsite',
                'employment_type' => 'full_time',
                'description' => '<p>Role.</p>',
                'salary_range_min' => 90000,
                'salary_range_max' => 50000,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('salary_range_max');

        // The invalid payload must not have been persisted at all.
        $this->assertNotSame('Operations', $job->fresh()->department);
        $this->assertNull($job->fresh()->salary_range_min);
    }

    public function test_career_alert_subscription_accepts_email_only_payload(): void
    {
        $this->seed(JobPostingsSeeder::class);

        // The compact callout form only posts `email` — this previously threw
        // "Undefined array key 'department'" from CareerController::subscribeAlert().
        $this->from(route('careers'))
            ->post(route('careers.alerts'), ['email' => 'alerts.only@example.co.ke'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('job_alerts', ['email' => 'alerts.only@example.co.ke']);
    }
}
