<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Jobs;

use App\Models\JobApplication;
use App\Services\AiApplicationSortingService;
use App\Services\AiResumeParserService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Part 65 — Queued AI Application Processing Job.
 * Runs bias-mitigated resume parsing and candidate fit scoring asynchronously.
 */
class ProcessApplicationWithAI implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 45;

    public function __construct(
        public int $applicationId,
        public ?int $tenantId = null
    ) {
        if ($this->tenantId === null && function_exists('current_tenant_id')) {
            $this->tenantId = (int) (current_tenant_id() ?: 1);
        }
    }

    public function handle(AiResumeParserService $parser, AiApplicationSortingService $sorter): void
    {
        $application = JobApplication::withoutGlobalScopes()->find($this->applicationId);
        if (! $application) {
            return;
        }

        // Rehydrate tenant context inside async queue worker so tenant-scoped settings & AI config match
        $tid = (int) ($application->tenant_id ?: ($this->tenantId ?: 1));
        $tm = app(\App\Services\TenantManager::class);
        $previousTenant = $tm->current();
        $jobTenant = \App\Models\Tenant::query()->find($tid);
        if ($jobTenant) {
            $tm->setCurrent($jobTenant);
        }

        try {
            if (empty($application->resume_parsed_json)) {
                $parser->parseApplication($application, true);
            }

            $fresh = $application->fresh();
            if ($fresh) {
                $sorter->scoreApplication($fresh);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('ProcessApplicationWithAI non-fatal error', [
                'application_id' => $this->applicationId,
                'error' => $e->getMessage(),
            ]);
        } finally {
            $tm->setCurrent($previousTenant);
        }
    }
}
