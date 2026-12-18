<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\SalesAgentProfile;
use Illuminate\Database\Seeder;

class JobApplicationsSeeder extends Seeder
{
    public function run(): void
    {
        if (JobApplication::query()->count() >= 10) {
            return;
        }

        $jobs = JobPosting::query()->get();
        if ($jobs->isEmpty()) {
            return;
        }

        $agents = SalesAgentProfile::query()->get();
        $firstNames = ['John', 'Mary', 'David', 'Lucy', 'Daniel', 'Ann', 'Joseph', 'Jane', 'Stephen', 'Beatrice', 'Paul', 'Sarah', 'Patrick', 'Caroline', 'George', 'Rose', 'Victor', 'Nancy', 'Collins', 'Lilian', 'Kelvin', 'Winnie', 'Alex', 'Sharon', 'Eric'];
        $lastNames = ['Mwangi', 'Otieno', 'Kimani', 'Wambui', 'Kibet', 'Adhiambo', 'Mutuku', 'Njeri', 'Onyango', 'Korir', 'Maina', 'Chepkoech', 'Kariuki', 'Omar', 'Barasa', 'Wafula', 'Gitau', 'Naliaka', 'Kiprono', 'Mwikali'];
        $counties = ['Nairobi', 'Kiambu', 'Mombasa', 'Kisumu', 'Nakuru', 'Uasin Gishu', 'Machakos', 'Kajiado', 'Nyeri', 'Meru', 'Kakamega', 'Kilifi'];
        $statuses = ['pending', 'pending', 'reviewed', 'shortlisted', 'interviewed', 'offered', 'hired', 'rejected'];

        $isQuick = env('SEED_PROFILE', 'full') === 'quick' || app()->runningUnitTests();
        $total = $isQuick ? 12 : 50;

        for ($i = 1; $i <= $total; $i++) {
            $code = 'APP-2026-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            if (JobApplication::where('application_code', $code)->exists()) {
                continue;
            }

            $fn = $firstNames[($i - 1) % count($firstNames)];
            $ln = $lastNames[($i * 3) % count($lastNames)];
            $job = $jobs[($i - 1) % $jobs->count()];
            $status = $statuses[$i % count($statuses)];
            $refAgent = ($agents->isNotEmpty() && $i % 3 === 0) ? $agents[$i % $agents->count()] : null;

            JobApplication::create([
                'application_code' => $code,
                'job_posting_id' => $job->id,
                'applicant_name' => "{$fn} {$ln}",
                'applicant_email' => strtolower("{$fn}.{$ln}.{$i}@example.co.ke"),
                'applicant_phone' => '2547'.str_pad((string) (20000000 + $i * 137), 8, '0', STR_PAD_LEFT),
                'applicant_county' => $counties[$i % count($counties)],
                'cover_letter' => "I am eager to join Remitova as {$job->title}. I bring a strong interest in technology, customer service and digital solutions, along with local knowledge of {$counties[$i % count($counties)]} County.",
                'referred_by_agent_id' => $refAgent?->id,
                'referral_code_used' => $refAgent?->referral_code,
                'status' => $status,
                'interview_at' => in_array($status, ['interviewed', 'offered'], true) ? now()->addDays(2 + ($i % 5)) : null,
                'offer_salary_kes' => in_array($status, ['offered', 'hired'], true) ? ($job->salary_range_min ?: 45000) : null,
                'rejection_reason' => $status === 'rejected' ? 'Role filled for current county intake; kept on file for future openings.' : null,
                'applied_at' => now()->subDays($total - $i),
            ]);
        }

        // Sync application counts on job postings
        foreach ($jobs as $job) {
            $job->update(['applications_count' => $job->applications()->count()]);
        }
    }
}
