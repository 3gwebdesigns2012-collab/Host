<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\JobPosting;
use Illuminate\Database\Seeder;

/** Insert the opening without overwriting any subsequent admin edits. */
class ReceptionistJobPostingSeeder extends Seeder
{
    public function run(): void
    {
        $job = [
            'title' => 'Receptionist',
            'slug' => 'receptionist',
            'department' => 'Operations & Trust',
            'location' => 'Nairobi, Kenya',
            'work_mode' => 'onsite',
            'employment_type' => 'full_time',
            'experience_level' => 'mid',
            'target_user_type' => 'user',
            'description' => '<p>Be the first point of contact for Remitova visitors, clients and partners. Provide a welcoming, professional front-desk experience while coordinating calls, appointments and day-to-day office administration. This full-time, on-site role in Nairobi requires a minimum of 3 years of receptionist, front-office or customer-facing administrative experience.</p>',
            'requirements' => '<ul><li>Minimum of 3 years of experience as a receptionist, front-office assistant or in a similar customer-facing administrative role</li><li>Diploma or certificate in Business Administration, Front Office Operations, Customer Service or a related field</li><li>Excellent spoken and written English and Kiswahili, with professional telephone etiquette</li><li>Proficiency in Microsoft Office or Google Workspace, email and calendar management</li><li>Strong organisation, attention to detail and ability to prioritise multiple requests</li><li>Discretion when handling confidential customer, visitor and company information</li></ul>',
            'responsibilities' => '<ul><li>Welcome visitors, maintain the visitor register and direct guests to the appropriate team</li><li>Answer and route telephone calls, respond to general email enquiries and take accurate messages</li><li>Schedule appointments, coordinate meeting rooms and notify staff of visitor arrivals</li><li>Receive, record and distribute incoming mail, parcels and office correspondence</li><li>Keep the reception area tidy, monitor office supplies and coordinate replenishment</li><li>Maintain accurate front-office records and support the operations team with filing, data entry and routine administration</li><li>Follow visitor access procedures and escalate customer concerns to the relevant team</li></ul>',
            'is_salary_visible' => false,
            'auto_create_account' => false,
            'application_fee_override' => null,
            'parse_resume_enabled' => true,
            'deadline' => now()->addDays(60)->toDateString(),
            'is_featured' => false,
        ];

        $existing = JobPosting::query()->where('slug', $job['slug'])->first();
        if (! $existing) {
            JobPosting::query()->create($job + ['is_active' => true]);
        } elseif (str_contains((string) $existing->description, 'Kenya Auto Deals')) {
            $existing->fill($job)->save();
        }
    }
}
