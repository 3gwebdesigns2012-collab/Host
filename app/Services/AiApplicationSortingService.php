<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AiProvider;
use App\Models\JobApplication;
use App\Models\JobApplicationSetting;
use App\Support\BrandingConfig;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Part 65 — Bias-Mitigated AI Application Sorting & Shortlisting Engine.
 * Strips applicant name, email, phone, gender, age, ethnicity, and religion cues
 * before scoring candidates 0–100 with a 3-sentence summary and recommendation.
 */
class AiApplicationSortingService
{
    public function __construct(
        protected AiResumeParserService $resumeParser
    ) {}

    /**
     * Score & classify a JobApplication, persisting ai_sort_score, ai_sort_summary,
     * ai_sort_recommendation, and ai_sort_processed_at.
     *
     * @return array{score:int,summary:string,recommendation:string,engine:string}
     */
    public function scoreApplication(JobApplication $application): array
    {
        $settings = JobApplicationSetting::forCurrentTenant(false);
        $job = $application->jobPosting;

        $parsed = $application->resume_parsed_json;
        if (empty($parsed)) {
            $parsed = $this->resumeParser->parseApplication($application, false);
        }

        $shortlistMin = max(1, min(100, (int) ($settings?->shortlist_threshold_score ?? 70)));
        $maybeMin = max(0, min($shortlistMin - 1, (int) ($settings?->maybe_threshold_score ?? 40)));

        $anonymizedPayload = $this->buildBiasMitigatedPayload($application, $parsed);
        $ai = null;
        if ($settings?->ai_sort_enabled ?? true) {
            $ai = $this->tryAiSort($application, $anonymizedPayload, $settings);
        }

        if (is_array($ai) && isset($ai['score'])) {
            $score = max(0, min(100, (int) round((float) $ai['score'])));
            $summary = trim((string) ($ai['summary'] ?? ''));
            $engine = 'ai_provider';
        } else {
            [$score, $summary] = $this->deterministicScore($application, $parsed);
            $engine = 'rule_based_fallback';
        }

        $recommendation = $score >= $shortlistMin ? 'shortlist' : ($score >= $maybeMin ? 'maybe' : 'reject');

        $application->update([
            'ai_sort_score' => $score,
            'ai_sort_summary' => $summary,
            'ai_sort_recommendation' => $recommendation,
            'ai_sort_processed_at' => now(),
        ]);

        $application->appendTimeline(
            'ai_sorted',
            "AI fit score: {$score}/100 — recommendation: ".strtoupper($recommendation)." ({$engine}).",
            'AI HR Analyst'
        );

        return [
            'score' => $score,
            'summary' => $summary,
            'recommendation' => $recommendation,
            'engine' => $engine,
        ];
    }

    /**
     * Strip personally identifying and protected-class attributes to mitigate scoring bias.
     */
    public function buildBiasMitigatedPayload(JobApplication $application, array $parsed): array
    {
        $strip = function (string $text) use ($application): string {
            $t = $this->resumeParser->redactPiiForAi($text);
            foreach (preg_split('/\s+/', trim((string) $application->applicant_name)) ?: [] as $part) {
                if (mb_strlen($part) >= 3) {
                    $t = preg_replace('/\b'.preg_quote($part, '/').'\b/i', '[CANDIDATE]', $t) ?? $t;
                }
            }
            $protected = '/\b(?:male|female|man|woman|mr\.?|mrs\.?|ms\.?|miss|christian|muslim|hindu|catholic|tribe|ethnic|ethnicity|religion|married|single|divorced|pregnant|date of birth|dob|age\s*[:=]?\s*\d{2})\b/i';

            return preg_replace($protected, '[REDACTED]', $t) ?? $t;
        };

        $answers = [];
        foreach ((array) ($application->screening_answers_json ?? []) as $q => $a) {
            $answers[$q] = is_scalar($a) ? $strip((string) $a) : $a;
        }

        return [
            'candidate_id' => $application->application_code,
            'region' => $application->applicant_county,
            'total_experience_years' => (float) ($parsed['total_experience_years'] ?? 0),
            'skills' => (array) ($parsed['skills'] ?? []),
            'certifications' => (array) ($parsed['certifications'] ?? []),
            'languages' => (array) ($parsed['languages'] ?? []),
            'education' => (array) ($parsed['education'] ?? []),
            'experience' => (array) ($parsed['experience'] ?? []),
            'cover_letter_sanitized' => $strip(strip_tags((string) ($application->cover_letter ?? ''))),
            'screening_answers' => $answers,
            'resume_completeness' => (int) data_get($parsed, 'metrics.completeness_score', 0),
        ];
    }

    protected function tryAiSort(JobApplication $application, array $payload, ?JobApplicationSetting $settings): ?array
    {
        try {
            if (! Schema::hasTable('ai_providers') || app()->runningUnitTests()) {
                return null;
            }
            $provider = AiProvider::query()->where('is_active', true)->orderByDesc('is_default')->first();
            $apiKey = $provider?->decryptedApiKey() ?? ($provider?->api_key ?? null);
            if (! $provider || empty($apiKey) || str_starts_with((string) $apiKey, 'demo')) {
                return null;
            }

            $job = $application->jobPosting;
            $company = BrandingConfig::site()['trade_name'];
            $promptTpl = $job?->ai_sort_prompt_override ?: ($settings?->ai_sort_prompt ?: JobApplicationSetting::DEFAULT_AI_SORT_PROMPT);
            $systemPrompt = strtr($promptTpl, [
                '{job_title}' => (string) ($job?->title ?? 'Role'),
                '{company}' => $company,
            ]);

            $endpoint = rtrim((string) ($provider->base_url ?: 'https://api.openai.com/v1'), '/').'/chat/completions';
            $model = (string) ($settings?->ai_sort_model ?: $provider->default_model ?: 'gpt-4o-mini');

            $resp = Http::connectTimeout(3)
                ->timeout(6)
                ->withToken((string) $apiKey)
                ->post($endpoint, [
                    'model' => $model,
                    'temperature' => 0.15,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt.' Return JSON with exact keys: score (integer 0-100), summary (3 sentences max), recommendation ("shortlist"|"maybe"|"reject").'],
                        ['role' => 'user', 'content' => (string) json_encode([
                            'job' => [
                                'title' => $job?->title,
                                'department' => $job?->department,
                                'requirements' => strip_tags((string) ($job?->requirements ?? '')),
                                'responsibilities' => strip_tags((string) ($job?->responsibilities ?? '')),
                            ],
                            'candidate' => $payload,
                        ], JSON_INVALID_UTF8_SUBSTITUTE)],
                    ],
                ]);

            if ($resp->successful()) {
                $decoded = json_decode((string) data_get($resp->json(), 'choices.0.message.content', ''), true);
                if (is_array($decoded) && isset($decoded['score'])) {
                    return $decoded;
                }
            }
        } catch (\Throwable $e) {
            Log::info('AI sort fallback triggered: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Objective, bias-free weighted rubric fallback (0–100) + crisp 3-sentence summary.
     *
     * @return array{0:int,1:string}
     */
    protected function deterministicScore(JobApplication $application, array $parsed): array
    {
        $job = $application->jobPosting;
        $jobCorpus = mb_strtolower(strip_tags(implode(' ', [
            (string) ($job?->title ?? ''),
            (string) ($job?->department ?? ''),
            (string) ($job?->description ?? ''),
            (string) ($job?->requirements ?? ''),
            (string) ($job?->responsibilities ?? ''),
        ])));

        $candCorpus = mb_strtolower(strip_tags(implode(' ', [
            (string) ($application->cover_letter ?? ''),
            (string) ($application->resume_raw_text ?? ''),
            implode(' ', (array) ($parsed['skills'] ?? [])),
            json_encode($application->screening_answers_json ?? []),
        ])));

        // 1. Experience score (max 28)
        $years = (float) ($parsed['total_experience_years'] ?? 0);
        $expScore = $years >= 5 ? 28 : ($years >= 3 ? 23 : ($years >= 1 ? 16 : 9));

        // 2. Skill & job keyword alignment (max 30)
        $jobTokens = array_values(array_unique(array_filter(
            preg_split('/[^a-z0-9]+/', $jobCorpus) ?: [],
            fn ($w) => strlen($w) >= 4 && ! in_array($w, ['with', 'that', 'this', 'from', 'will', 'have', 'your', 'about', 'team', 'work', 'role', 'must', 'good', 'strong'], true)
        )));
        $matches = 0;
        foreach (array_slice($jobTokens, 0, 50) as $tok) {
            if (str_contains($candCorpus, $tok)) {
                $matches++;
            }
        }
        $skillsCount = count((array) ($parsed['skills'] ?? []));
        $skillScore = min(30, ($matches * 3) + min(12, $skillsCount * 2));

        // 3. Education & certifications (max 16)
        $eduCount = count((array) ($parsed['education'] ?? []));
        $certCount = count((array) ($parsed['certifications'] ?? []));
        $eduScore = min(16, ($eduCount > 0 ? 10 : 4) + ($certCount * 3));

        // 4. Cover letter & screening thoroughness (max 18)
        $coverWords = str_word_count(strip_tags((string) ($application->cover_letter ?? '')));
        $answeredCount = count(array_filter((array) ($application->screening_answers_json ?? []), fn ($v) => trim((string) $v) !== ''));
        $thoroughScore = ($coverWords >= 40 ? 10 : ($coverWords >= 12 ? 6 : 2)) + min(8, $answeredCount * 2);

        // 5. Application completeness & uploaded CV (max 8)
        $completeScore = ! empty($application->resume_path) ? 5 : 0;

        $total = max(15, min(98, (int) round($expScore + $skillScore + $eduScore + $thoroughScore + $completeScore)));

        $roleTitle = (string) ($job?->title ?? 'the position');
        $topSkills = array_slice((array) ($parsed['skills'] ?? []), 0, 4);
        $skillText = ! empty($topSkills) ? implode(', ', $topSkills) : 'general commercial competencies';
        $expText = $years > 0 ? "{$years}+ years of indicated experience" : 'entry-level or unspecified tenure';

        $s1 = "Candidate demonstrates {$expText} aligned with {$roleTitle}, matching {$matches} key requirement terms.";
        $s2 = "Highlighted competencies include {$skillText}, backed by ".($eduCount > 0 ? "{$eduCount} listed academic credential(s)" : 'practical submission details').($certCount > 0 ? " and {$certCount} certification(s)." : '.');
        $s3 = $total >= 70
            ? 'Overall profile completeness and role alignment strongly support advancing to shortlist and interview review.'
            : ($total >= 40
                ? 'Submission shows moderate alignment and warrants human review of practical portfolio or screening responses.'
                : 'Limited verifiable requirement overlap was extracted; recommend additional qualification checks before advancing.');

        return [$total, "{$s1} {$s2} {$s3}"];
    }
}
