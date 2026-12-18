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
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Part 63 — AI Resume Parsing & Profile Population.
 * Pure-PHP text extraction for PDF, DOCX, DOC, and TXT resumes + active AI provider call
 * with deterministic regex/NLP fallback so parsing always succeeds offline or in CI.
 */
class AiResumeParserService
{
    /**
     * Extract plain text from a stored resume file inside storage/app/.
     */
    public function extractRawText(string $absolutePath): string
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return '';
        }

        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        $bytes = (string) @file_get_contents($absolutePath);
        if ($bytes === '') {
            return '';
        }

        if ($ext === 'docx' && class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($absolutePath) === true) {
                $xml = $zip->getFromName('word/document.xml') ?: '';
                $zip->close();
                if ($xml !== '') {
                    $xml = str_replace(['</w:p>', '</w:tr>', '<w:br/>'], "\n", $xml);

                    return trim(preg_replace('/[ \t]+/', ' ', strip_tags($xml)) ?? '');
                }
            }
        }

        if ($ext === 'pdf') {
            $chunks = [];
            // Decompress FlateDecode streams when possible
            if (preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $bytes, $m)) {
                foreach ($m[1] as $raw) {
                    $dec = @gzuncompress(trim($raw)) ?: @gzinflate(trim($raw)) ?: $raw;
                    if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)/s', $dec, $tm)) {
                        $chunks[] = implode(' ', array_map('stripcslashes', $tm[1]));
                    }
                }
            }
            $extracted = trim(implode("\n", $chunks));
            if (mb_strlen($extracted) >= 20) {
                return $this->cleanText($extracted);
            }
        }

        // Plain text / fallback printable ASCII extraction (works for fake PDFs with readable text too)
        $printable = preg_replace('/[^\x20-\x7E\r\n\t]/', ' ', $bytes) ?? '';
        $printable = preg_replace('/\b(?:obj|endobj|endstream|stream|xref|trailer|startxref|FlateDecode|Filter)\b/', ' ', $printable) ?? $printable;

        return $this->cleanText($printable);
    }

    /**
     * Parse raw resume text into structured JSON + quality metrics.
     *
     * @return array<string, mixed>
     */
    public function parseText(string $rawText, ?JobApplicationSetting $settings = null, array $hints = []): array
    {
        $settings ??= JobApplicationSetting::forCurrentTenant(false);
        $clean = $this->cleanText($rawText);
        $redactPii = (bool) ($settings?->ai_redact_pii ?? true);

        // Try configured AI provider first if enabled and reachable with real key
        $aiResult = null;
        if (($settings?->ai_resume_parsing_enabled ?? true) && mb_strlen($clean) >= 40) {
            $aiResult = $this->tryAiProvider($redactPii ? $this->redactPiiForAi($clean) : $clean, $settings);
        }

        $fallback = $this->deterministicParse($clean, $hints);
        $merged = is_array($aiResult) ? array_replace_recursive($fallback, array_filter($aiResult, fn ($v) => $v !== null && $v !== '')) : $fallback;

        // Quality & heuristic analytics
        $wordCount = str_word_count($clean);
        $experienceYears = (float) ($merged['total_experience_years'] ?? $this->estimateExperienceYears($clean));
        $skills = array_values(array_unique(array_filter(array_map('trim', (array) ($merged['skills'] ?? [])))));
        $merged['skills'] = array_slice($skills, 0, 30);
        $merged['total_experience_years'] = $experienceYears;

        $completeness = 0;
        if (! empty($merged['full_name'])) {
            $completeness += 15;
        }
        if (! empty($merged['email'])) {
            $completeness += 15;
        }
        if (! empty($merged['phone'])) {
            $completeness += 15;
        }
        if (! empty($merged['location'])) {
            $completeness += 10;
        }
        if (! empty($merged['summary'])) {
            $completeness += 10;
        }
        if (! empty($merged['experience'])) {
            $completeness += 15;
        }
        if (! empty($merged['education'])) {
            $completeness += 10;
        }
        if (count($merged['skills']) >= 3) {
            $completeness += 10;
        }

        $merged['metrics'] = [
            'word_count' => $wordCount,
            'completeness_score' => min(100, $completeness),
            'readability_score' => $wordCount >= 120 ? min(98, 65 + (int) min(33, $wordCount / 15)) : max(40, 40 + (int) ($wordCount / 4)),
            'confidence_score' => is_array($aiResult) ? max(78, min(97, $completeness)) : max(52, min(88, $completeness)),
            'parser_engine' => is_array($aiResult) ? 'ai_provider' : 'rule_based_fallback',
            'pii_redacted_for_ai' => $redactPii,
            'employment_gaps' => $this->detectEmploymentGaps($clean),
            'keyword_density' => $this->computeKeywordDensity($clean),
            'parsed_at' => now()->toIso8601String(),
        ];

        return $this->sanitizeUtf8Recursive($merged);
    }

    /**
     * Parse and persist on a JobApplication, optionally auto-populating its User profile.
     *
     * @return array<string, mixed>
     */
    public function parseApplication(JobApplication $application, bool $populateUser = true): array
    {
        $rawText = (string) ($application->resume_raw_text ?? '');
        if ($rawText === '' && $application->resume_path) {
            $rawText = $this->extractRawText(storage_path('app/'.$application->resume_path));
        }

        $rawText = $this->cleanText($rawText);
        $compositeText = trim($rawText."\n\n".strip_tags((string) ($application->cover_letter ?? '')));
        $parsed = $this->sanitizeUtf8Recursive($this->parseText($compositeText, JobApplicationSetting::forCurrentTenant(false), [
            'name' => $application->applicant_name,
            'email' => $application->applicant_email,
            'phone' => $application->applicant_phone,
            'location' => trim(($application->applicant_county ?? '').' '.($application->applicant_country ?? '')),
        ]));

        $confidence = (int) ($parsed['metrics']['confidence_score'] ?? 65);
        $application->update([
            'resume_raw_text' => mb_strcut($rawText, 0, 60000, 'UTF-8'),
            'resume_parsed_json' => $parsed,
            'resume_parse_confidence' => $confidence,
        ]);

        if ($populateUser) {
            $user = $application->autoCreatedUser ?? $application->user;
            if ($user) {
                $this->populateUserProfile($user, $parsed);
            }
        }

        return $parsed;
    }

    public function populateUserProfile(User $user, array $parsed): void
    {
        $updates = [];
        if (empty($user->bio) && ! empty($parsed['summary'])) {
            $updates['bio'] = mb_substr((string) $parsed['summary'], 0, 500);
        }
        if (empty($user->county) && ! empty($parsed['location'])) {
            $updates['county'] = mb_substr((string) $parsed['location'], 0, 80);
        }
        if (empty($user->phone) && ! empty($parsed['phone'])) {
            $updates['phone'] = mb_substr((string) $parsed['phone'], 0, 32);
        }
        if (! empty($updates)) {
            $user->forceFill($updates)->save();
        }
    }

    public function redactPiiForAi(string $text): string
    {
        $text = preg_replace('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', '[REDACTED_EMAIL]', $text) ?? $text;
        $text = preg_replace('/(?:\+?\d[\d\s\-().]{7,}\d)/', '[REDACTED_PHONE]', $text) ?? $text;
        $text = preg_replace('/\b(?:ID|National ID|Passport|PIN|KRA|NIN|BVN)\s*[:#]?\s*[A-Z0-9\-]{5,18}\b/i', '[REDACTED_ID]', $text) ?? $text;

        return $text;
    }

    protected function tryAiProvider(string $text, ?JobApplicationSetting $settings): ?array
    {
        try {
            if (! Schema::hasTable('ai_providers')) {
                return null;
            }
            $provider = AiProvider::query()->where('is_active', true)->orderByDesc('is_default')->first();
            $apiKey = $provider?->decryptedApiKey() ?? ($provider?->api_key ?? null);
            if (! $provider || empty($apiKey) || str_starts_with((string) $apiKey, 'demo') || app()->runningUnitTests()) {
                return null;
            }

            $limit = max(1000, min(12000, (int) ($settings?->ai_resume_token_limit ?? 4000)));
            $snippet = mb_substr($text, 0, $limit * 3);
            $endpoint = rtrim((string) ($provider->base_url ?: 'https://api.openai.com/v1'), '/').'/chat/completions';
            $model = (string) ($settings?->ai_resume_model ?: $provider->default_model ?: 'gpt-4o-mini');

            $resp = Http::connectTimeout(3)
                ->timeout(6)
                ->withToken((string) $apiKey)
                ->post($endpoint, [
                    'model' => $model,
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => 'Extract structured JSON from this resume with keys: full_name, summary, location, total_experience_years (number), experience (array of {title,company,period,highlights}), education (array of {degree,institution,year}), skills (string[]), certifications (string[]), languages (string[]), links ({linkedin,portfolio,github}). Return valid JSON only.'],
                        ['role' => 'user', 'content' => $snippet],
                    ],
                ]);

            if ($resp->successful()) {
                $content = (string) data_get($resp->json(), 'choices.0.message.content', '');
                $decoded = json_decode($content, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        } catch (\Throwable $e) {
            Log::info('AI resume parser fallback triggered: '.$e->getMessage());
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function deterministicParse(string $text, array $hints = []): array
    {
        preg_match('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $text, $em);
        preg_match('/(?:\+?\d{1,3}[\s\-]?)?(?:0?\d{2,3}[\s\-]?){2,4}\d{2,4}/', $text, $ph);
        preg_match('/https?:\/\/(?:www\.)?linkedin\.com\/in\/[^\s,;)]+/i', $text, $li);
        preg_match('/https?:\/\/(?:www\.)?github\.com\/[^\s,;)]+/i', $text, $gh);

        $skillBank = [
            'Software Development', 'Web Development', 'Mobile Development', 'PHP', 'Laravel', 'JavaScript',
            'TypeScript', 'Python', 'Java', 'C#', 'SQL', 'MySQL', 'PostgreSQL', 'Redis', 'API Integration',
            'Cloud Computing', 'AWS', 'Azure', 'Google Cloud', 'DevOps', 'Docker', 'Kubernetes', 'Linux',
            'Cybersecurity', 'Network Security', 'Penetration Testing', 'Quality Assurance', 'Test Automation',
            'UI/UX Design', 'Product Management', 'Project Management', 'Business Analysis', 'Data Analysis',
            'SEO', 'Digital Marketing', 'Content Writing', 'Social Media', 'CRM', 'Sales', 'B2B Sales',
            'Lead Generation', 'Negotiation', 'Customer Service', 'Technical Support', 'IT Support',
            'Accounting', 'Excel', 'Leadership', 'Communication', 'Swahili', 'English', 'French', 'Arabic',
            'Portuguese', 'Photography', 'Videography', 'Copywriting', 'KYC',
        ];
        $foundSkills = [];
        foreach ($skillBank as $skill) {
            if (preg_match('/\b'.preg_quote($skill, '/').'\b/i', $text)) {
                $foundSkills[] = $skill;
            }
        }

        $certBank = ['CPA', 'ACCA', 'CIM', 'PMP', 'ISO 27001', 'AWS', 'Azure', 'Google Cloud', 'Google Analytics', 'HubSpot', 'CFA', 'CFE', 'CompTIA A+', 'CompTIA Security+', 'CCNA', 'ITIL', 'CISSP', 'CEH'];
        $foundCerts = [];
        foreach ($certBank as $cert) {
            if (preg_match('/\b'.preg_quote($cert, '/').'\b/i', $text)) {
                $foundCerts[] = $cert;
            }
        }

        $eduDegrees = [];
        if (preg_match_all('/\b(PhD|Doctorate|Master(?:s|\'s)?|MBA|Bachelor(?:s|\'s)?|BSc|BA|BCom|BBA|Diploma|Higher Diploma|Certificate|KCSE)\b[^\n.;]{0,90}/i', $text, $dm)) {
            foreach (array_slice($dm[0], 0, 5) as $line) {
                $eduDegrees[] = [
                    'degree' => trim($line),
                    'institution' => '',
                    'year' => preg_match('/\b(19|20)\d{2}\b/', $line, $ym) ? $ym[0] : '',
                ];
            }
        }

        $experience = [];
        if (preg_match_all('/\b(Software Engineer|Software Developer|Web Developer|Mobile Developer|DevOps Engineer|Cloud Engineer|Security Analyst|Cybersecurity Analyst|QA Engineer|Quality Assurance Analyst|Product Manager|Project Manager|Business Analyst|Account Manager|Marketing Officer|Customer Success Manager|Technical Support Specialist|IT Support Engineer|Operations Manager|Business Development Manager|Team Lead|Analyst|Administrator|Coordinator|Intern)\b[^\n.;]{0,90}/i', $text, $xm)) {
            foreach (array_slice(array_unique($xm[0]), 0, 6) as $line) {
                $experience[] = [
                    'title' => trim($line),
                    'company' => '',
                    'period' => preg_match('/\b(20\d{2}\s*[-–]\s*(?:20\d{2}|present|current))\b/i', $line, $pm) ? $pm[1] : '',
                    'highlights' => '',
                ];
            }
        }

        $langBank = ['English', 'Swahili', 'Kiswahili', 'French', 'Arabic', 'Portuguese', 'Amharic', 'Zulu', 'Yoruba', 'Hausa', 'Igbo', 'Kinyarwanda', 'Luganda', 'Shona'];
        $foundLangs = [];
        foreach ($langBank as $l) {
            if (preg_match('/\b'.preg_quote($l, '/').'\b/i', $text)) {
                $foundLangs[] = $l === 'Kiswahili' ? 'Swahili' : $l;
            }
        }
        if (empty($foundLangs)) {
            $foundLangs = ['English'];
        }

        $summary = '';
        $sentences = preg_split('/(?<=[.!?])\s+/', trim(preg_replace('/\s+/', ' ', $text) ?? '')) ?: [];
        if (! empty($sentences[0]) && mb_strlen($sentences[0]) >= 25) {
            $summary = mb_substr(implode(' ', array_slice($sentences, 0, 2)), 0, 340);
        }

        return [
            'full_name' => trim((string) ($hints['name'] ?? '')),
            'email' => strtolower(trim((string) ($em[0] ?? ($hints['email'] ?? '')))),
            'phone' => trim((string) ($hints['phone'] ?? ($ph[0] ?? ''))),
            'location' => trim((string) ($hints['location'] ?? '')),
            'summary' => $summary,
            'total_experience_years' => $this->estimateExperienceYears($text),
            'experience' => $experience,
            'education' => $eduDegrees,
            'skills' => $foundSkills,
            'certifications' => $foundCerts,
            'languages' => array_values(array_unique($foundLangs)),
            'references' => preg_match('/\brefer(?:ee|ence)s?\b/i', $text) ? ['Available on resume'] : [],
            'links' => [
                'linkedin' => $li[0] ?? null,
                'github' => $gh[0] ?? null,
                'portfolio' => null,
            ],
        ];
    }

    protected function estimateExperienceYears(string $text): float
    {
        if (preg_match('/(\d{1,2})\+?\s*years?\s*(?:of\s+)?(?:experience|exp|in\s+sales|in\s+marketing|in\s+technology|in\s+IT|work)/i', $text, $m)) {
            return (float) min(40, (int) $m[1]);
        }
        if (preg_match_all('/\b(199\d|20[0-2]\d)\b/', $text, $ym)) {
            $years = array_map('intval', $ym[1]);
            $min = min($years);
            $max = min((int) date('Y'), max($years));
            if ($max > $min && ($max - $min) <= 30) {
                return (float) ($max - $min);
            }
        }

        return 0.0;
    }

    /**
     * @return array<int, string>
     */
    protected function detectEmploymentGaps(string $text): array
    {
        if (! preg_match_all('/\b(20[0-2]\d)\b/', $text, $ym)) {
            return [];
        }
        $years = array_values(array_unique(array_map('intval', $ym[1])));
        sort($years);
        $gaps = [];
        for ($i = 1; $i < count($years); $i++) {
            if ($years[$i] - $years[$i - 1] >= 3) {
                $gaps[] = $years[$i - 1].'–'.$years[$i].' ('.($years[$i] - $years[$i - 1]).' yrs gap)';
            }
        }

        return array_slice($gaps, 0, 4);
    }

    /**
     * @return array<string, int>
     */
    protected function computeKeywordDensity(string $text): array
    {
        $keywords = ['software', 'technology', 'cloud', 'security', 'development', 'marketing', 'customer', 'client', 'project', 'support', 'sales', 'data', 'management'];
        $lower = mb_strtolower($text);
        $out = [];
        foreach ($keywords as $kw) {
            $cnt = substr_count($lower, $kw);
            if ($cnt > 0) {
                $out[$kw] = $cnt;
            }
        }
        arsort($out);

        return array_slice($out, 0, 8, true);
    }

    protected function cleanText(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // Strip invalid UTF-8 byte sequences (common inside compressed binary PDF streams)
        if (! mb_check_encoding($text, 'UTF-8')) {
            $converted = function_exists('iconv') ? @iconv('UTF-8', 'UTF-8//IGNORE', $text) : false;
            $text = is_string($converted) && $converted !== ''
                ? $converted
                : mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }

        // Remove NUL bytes and non-printable control characters (keeping \t, \n, \r)
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $text) ?? $text;
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Recursively ensure all parsed values are valid UTF-8 so JSON casting & MariaDB utf8mb4 never throw.
     *
     * @param  mixed  $value
     * @return mixed
     */
    protected function sanitizeUtf8Recursive(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->cleanText($value);
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $cleanKey = is_string($k) ? $this->cleanText($k) : $k;
                $out[$cleanKey] = $this->sanitizeUtf8Recursive($v);
            }

            return $out;
        }

        return $value;
    }
}
