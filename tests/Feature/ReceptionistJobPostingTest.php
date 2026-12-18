<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use Database\Seeders\JobPostingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceptionistJobPostingTest extends TestCase
{
    use RefreshDatabase;

    public function test_receptionist_is_seeded_once_with_details_and_three_years_experience(): void
    {
        $this->seed(JobPostingsSeeder::class);
        $this->seed(JobPostingsSeeder::class);

        $this->assertSame(1, JobPosting::where('slug', 'receptionist')->count());

        $job = JobPosting::where('slug', 'receptionist')->firstOrFail();

        $this->assertSame('Receptionist', $job->title);
        $this->assertSame('full_time', $job->employment_type);
        $this->assertSame('onsite', $job->work_mode);
        $this->assertSame('mid', $job->experience_level);
        $this->assertTrue($job->is_active);
        $this->assertFalse($job->isExpired());
        $this->assertStringContainsString('Minimum of 3 years', $job->requirements);
        $this->assertStringContainsString('Welcome visitors', $job->responsibilities);
        $this->assertStringContainsString('calendar management', $job->requirements);
        $this->assertNull($job->application_fee_override);
        $this->assertTrue($job->parse_resume_enabled);
    }

    public function test_reseeding_preserves_admin_changes_to_the_opening(): void
    {
        $this->seed(JobPostingsSeeder::class);
        $job = JobPosting::where('slug', 'receptionist')->firstOrFail();
        $job->update(['description' => '<p>Updated by admin.</p>', 'is_active' => false]);

        $this->seed(\Database\Seeders\ReceptionistJobPostingSeeder::class);

        $this->assertSame('<p>Updated by admin.</p>', $job->fresh()->description);
        $this->assertFalse($job->fresh()->is_active);
    }

    public function test_receptionist_is_public_and_uses_the_existing_application_wizard(): void
    {
        $this->seed(JobPostingsSeeder::class);

        $this->get(route('careers', ['q' => 'Receptionist']))
            ->assertOk()
            ->assertSee('Receptionist')
            ->assertSee(route('careers.show', 'receptionist'), false);

        $this->get(route('careers.show', 'receptionist'))
            ->assertOk()
            ->assertSee('Minimum of 3 years')
            ->assertSee('Welcome visitors')
            ->assertSee(route('careers.apply.wizard', 'receptionist'), false);

        $this->get(route('careers.apply.wizard', 'receptionist'))
            ->assertOk()
            ->assertViewIs('careers.apply-wizard')
            ->assertViewHas('job', fn (JobPosting $job) => $job->slug === 'receptionist')
            ->assertSee(route('careers.apply', 'receptionist'), false);
    }
}
