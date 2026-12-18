# AI Resume Parsing & Bias-Mitigated Sorting (`Parts 63 & 65`)

## Resume Parser (`App\Services\AiResumeParserService`)
- Pure-PHP extraction supporting **PDF** (FlateDecode streams + text recovery), **DOCX** (`ZipArchive` XML), **DOC**, and **TXT** — zero Node.js or external binaries.
- Optional PII redaction (`ai_redact_pii`) strips emails, phones, and national/tax ID numbers before calling the active `ai_providers` model.
- Deterministic regex/NLP fallback guarantees reliable extraction offline and in CI: `total_experience_years`, `skills`, `certifications`, `education`, `experience`, `languages`, `links`, `completeness_score`, `readability_score`, `confidence_score`, `employment_gaps`, and `keyword_density`.
- Auto-populates empty `bio`, `city`, and `phone` fields on the applicant's provisioned `User` record.

## Bias-Mitigated Sorter (`App\Services\AiApplicationSortingService`)
- Queued via `App\Jobs\ProcessApplicationWithAI` after every job application submission.
- Strips candidate name tokens, contact info, and protected-class markers (gender, age/DOB, marital status, ethnicity, religion) before generating:
  - `ai_sort_score` (0–100; color-coded `>=70` green, `40–69` yellow, `<40` red)
  - 3-sentence objective `ai_sort_summary`
  - `ai_sort_recommendation` (`shortlist` | `maybe` | `reject`) driven by admin-editable thresholds.
- Supports editable tenant prompt (`job_application_settings.ai_sort_prompt`) and per-job override (`job_postings.ai_sort_prompt_override`), manual admin override, thumbs up/down feedback (`ai_sort_feedback`), single re-sort, and bulk AI sort from `/admin/careers/applications`.
