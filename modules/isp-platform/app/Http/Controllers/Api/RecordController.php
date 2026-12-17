<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\PlatformSettings;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\BlogDraftBatchException;
use App\Support\CsvSanitizer;
use App\Support\HtmlSanitizer;
use App\Support\PublicPageCatalog;
use App\Support\RecordCatalog;
use App\Support\ResellerRolePolicy;
use Database\Seeders\PublicContentSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Generic record endpoints behind the feature pages (admin and reseller consoles). The catalogue
 * (RecordCatalog) defines each resource's table, scope and editable plain fields; this controller
 * exposes list / schema / create / update / delete / toggle / CSV for them with tenant isolation,
 * role checks, validation derived from the field types and hash-chained audit rows.
 */
final class RecordController extends Controller
{
    private function context(Request $request, string $resource): array
    {
        $def = RecordCatalog::find($resource);
        abort_unless($def, 404, 'Unknown resource.');
        $portal = $request->segment(2) === 'admin' ? 'admin' : 'reseller';
        $actor = $request->user();
        abort_unless($actor, 401);
        $tenantId = 0; $role = 'operator';
        if ($portal === 'admin') {
            abort_unless($actor->role === 'main_admin' && PlatformSettings::admin2faSatisfied($actor->two_factor_enabled), 403, 'Main-administrator access is required.');
        } else {
            $tenantId = app(ResellerTenantResolver::class)->resolve($request, ['reseller', 'reseller_admin', 'owner', 'agent']);
            $membershipRole = DB::table('reseller_members')->where('user_id', $actor->id)->where('reseller_id', $tenantId)->value('role');
            $role = ResellerRolePolicy::canManage((string)$actor->role, $membershipRole) ? 'manager' : (ResellerRolePolicy::canOperate((string)$actor->role, $membershipRole) ? 'operator' : 'none');
            abort_if($role === 'none', 403, 'Your account and reseller membership do not permit this operation.');
            // Defence in depth behind the route allow-list: platform tables without a tenant column are never reachable from a workspace.
            abort_unless(($def['scope'] ?? '') === 'reseller' || ! empty($def['nullable_reseller']) || ! empty($def['radius_scope']) || ! empty($def['user_owned']), 403, 'This record type is managed by the platform.');
        }
        return [$def, $portal, (int)$actor->id, $tenantId, $role];
    }

    private function query(array $def, string $portal, int $tenantId, int $actorId, Request $request)
    {
        $q = DB::table($def['table']);
        if (($def['scope'] ?? '') === 'reseller') { $q->where('reseller_id', $tenantId); }
        elseif (! empty($def['nullable_reseller'])) {
            if ($portal === 'reseller') { $q->where('reseller_id', $tenantId); }
            elseif ($request->query('tenant')) { $q->where('reseller_id', (int)$request->query('tenant')); }
            else { $q->whereNull('reseller_id'); }
        }
        elseif (! empty($def['tenant_scope'])) {
            // Admin-governed rows that belong to a reseller (applications, tickets, reviews…): the platform sees every row
            // and may narrow with ?tenant=; the reseller portal never reaches these (context() rejects tenant_scope).
            if ($request->query('tenant')) { $q->where('reseller_id', (int)$request->query('tenant')); }
        }
        if (($def['table'] ?? '') === 'site_pages') {
            $kind = (string)$request->query('kind', 'all');
            if ($kind === 'blog') { $q->where('is_blog_post', true); }
            elseif ($kind === 'page') { $q->where('is_blog_post', false); }
            $status = (string)$request->query('status', 'all');
            if ($status === 'published') { $q->where('published', true); }
            elseif ($status === 'draft') { $q->where('published', false); }
            if (($category = trim((string)$request->query('category', ''))) !== '' && Schema::hasColumn('site_pages', 'category')) { $q->where('category', $category); }
        }
        // Soft-deleted rows (extended admin tables) stay out of the lists unless ?deleted=1 asks for the bin.
        if (! empty($def['soft_delete']) && ($def['scope'] ?? '') === 'platform') {
            $request->boolean('deleted') ? $q->whereNotNull('deleted_at') : $q->whereNull('deleted_at');
        }
        if (! empty($def['user_owned'])) { $q->where('user_id', $actorId); }
        // FreeRADIUS tables carry no tenant column: a reseller only sees rows for its own session usernames (nb-s<id>).
        if (! empty($def['radius_scope']) && $portal === 'reseller') { $q->whereIn('username', DB::table('client_sessions')->where('reseller_id', $tenantId)->selectRaw("CONCAT('".\App\Services\Routeros\RouterUserCredentials::PREFIX."', id)")); }
        if (! empty($def['read_only']) && ($def['table'] ?? '') === 'report_runs' && $portal === 'reseller') { $q->where('reseller_id', $tenantId); }
        return $q;
    }

    private function rules(array $def, bool $creating): array
    {
        $rules = [];
        foreach ($def['fields'] as $name => $f) {
            $req = ! empty($f['required']) ? 'required' : 'nullable';
            $rules[$name] = match ($f['type']) {
                'text' => [$req, 'string', 'max:' . ($f['max'] ?? 160)],
                'textarea' => [$req, 'string', 'max:20000'],
                'number' => array_merge([$req, 'integer', 'min:' . ($f['min'] ?? 0)], isset($f['max']) ? ['max:' . $f['max']] : []),
                'decimal' => [$req, 'numeric', 'between:-999999999999,999999999999'],
                'boolean' => ['nullable', 'boolean'],
                'select' => [$req, 'in:' . implode(',', array_keys($f['options'] ?? []))],
                'datetime' => [$req, 'date'],
                'lines' => [$req, 'string', 'max:20000'],
                'url' => [$req, 'string', 'max:'.($f['max'] ?? 500), static function ($attribute, $value, $fail) {
                    if ($value === null || $value === '') { return; }
                    if (str_starts_with((string)$value, '/') && !str_starts_with((string)$value, '//')) { return; }
                    if (!filter_var((string)$value, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url((string)$value, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                        $fail('Use an HTTP(S) URL or a same-site path beginning with one slash.');
                    }
                }],
                'image' => [$req, 'string', 'max:'.($f['max'] ?? 500), static function ($attribute, $value, $fail) {
                    if ($value === null || $value === '') { return; }
                    $path = (string)$value;
                    if (preg_match('#^/storage/content-media/[0-9a-f-]{36}\\.(?:jpg|jpeg|png|webp)$#i', $path) === 1
                        || preg_match('#^/og/cms/[a-z0-9]+(?:-[a-z0-9]+)*\\.svg$#', $path) === 1) { return; }
                    $fail('Upload an image in the CMS or use the generated RemitOva artwork; image URLs cannot be entered here.');
                }],
                'ref' => [$req, 'integer'],
                'session' => [$req, 'string', 'max:64'],
                default => ['nullable', 'string'],
            };
            if (($def['table'] ?? '') === 'site_pages' && $name === 'slug') {
                $rules[$name] = [$req, 'string', 'max:120', static function ($attribute, $value, $fail) {
                    if (!PublicPageCatalog::validSlug((string)$value)) { $fail('Use a lowercase URL slug with letters, numbers and hyphens; reserved site URLs cannot be used.'); }
                }];
            }
            // On update a field is only validated when the request carries it ('sometimes' is its own rule, never a pipe inside one string).
            if (! $creating) { array_unshift($rules[$name], 'sometimes'); }
        }
        return $rules;
    }

    /** Normalised values for the database (plain inputs → typed columns, textareas → JSON arrays). */
    private function values(array $def, array $input, bool $creating, int $actorId): array
    {
        $out = [];
        foreach ($def['fields'] as $name => $f) {
            if (! array_key_exists($name, $input)) { continue; }
            $v = $input[$name];
            $out[$name] = match ($f['type']) {
                'boolean' => (bool)$v,
                'number' => ($v === '' || $v === null) ? null : (int)$v,
                'decimal' => ($v === '' || $v === null) ? null : (string)$v,
                'datetime' => ($v === '' || $v === null) ? null : \Illuminate\Support\Carbon::parse($v)->format('Y-m-d H:i:s'),
                'ref' => ($v === '' || $v === null) ? null : (int)$v,
                'session' => ($v === '' || $v === null) ? null : (string)$v,
                'lines' => json_encode(array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$v) ?: []), static fn($l) => $l !== '')), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'text', 'textarea', 'url', 'image' => ($v === '' ? null : trim((string)$v)),
                'select' => (($v === '' || $v === null) ? ($f['default'] ?? null) : (string)$v),
                default => $v,
            };
            if (($def['table'] ?? '') === 'site_pages' && $name === 'content' && is_string($out[$name] ?? null)) {
                $out[$name] = HtmlSanitizer::clean($out[$name]);
            }
            if ($f['type'] === 'boolean' && $creating && ! array_key_exists($name, $input)) { $out[$name] = (bool)($f['default'] ?? false); }
        }
        foreach (['created_by', 'updated_by', 'published_by', 'banned_by'] as $stamp) {
            if (! empty($def[$stamp])) { $out[$stamp] = $actorId; }
        }
        if ($creating) {
            foreach ($def['fields'] as $name => $f) {
                if ($f['type'] === 'boolean' && ! array_key_exists($name, $out)) { $out[$name] = (bool)($f['default'] ?? false); }
                if ($f['type'] === 'select' && ! array_key_exists($name, $out)) { $out[$name] = $f['default'] ?? null; }
            }
        }
        return $out;
    }

    private function audit(int $tenantId, int $actorId, string $event, string $resource, $subjectId, array $meta): void
    {
        AuditHashChain::record(['reseller_id' => $tenantId ?: null, 'actor_id' => $actorId, 'event' => $event, 'subject_type' => $resource, 'subject_id' => (string)$subjectId, 'metadata' => json_encode($meta)]);
    }

    /** Actor IP + reason for the immutable audit entry; typed reasons are mandatory where the catalogue demands one. */
    private function auditMeta(Request $request, array $extra = []): array
    {
        $reason = trim((string)$request->input('reason', $request->query('reason', '')));
        return ['ip' => $request->ip()] + ($reason !== '' ? ['reason' => mb_substr($reason, 0, 500)] : []) + $extra;
    }

    /** Add branded OG art and preserve review requirements for changed generated posts. */
    private function stampSitePagePublication(string $resource, array $values, ?object $existing = null, int $actorId = 0): array
    {
        if ($resource !== 'site-pages') { return $values; }
        $slug = (string) ($values['slug'] ?? $existing->slug ?? '');
        $generatedImage = '/og/cms/'.$slug.'.svg';
        $oldGeneratedImage = $existing ? '/og/cms/'.(string) $existing->slug.'.svg' : null;
        foreach (['image_url', 'seo_image_url'] as $field) {
            $current = array_key_exists($field, $values) ? $values[$field] : ($existing->{$field} ?? null);
            if ($current === null || $current === '' || ($oldGeneratedImage !== null && $current === $oldGeneratedImage)) {
                $values[$field] = $generatedImage;
            }
        }

        $generatedDraft = $existing !== null && (int) ($existing->generation_sequence ?? 0) > 0;
        $editorialFields = ['slug', 'title', 'summary', 'content', 'seo_title', 'seo_description', 'seo_keywords', 'category', 'image_url', 'seo_image_url', 'canonical_url', 'is_blog_post'];
        $editorialContentChanged = false;
        if ($generatedDraft) {
            foreach ($editorialFields as $field) {
                if (array_key_exists($field, $values) && $values[$field] !== ($existing->{$field} ?? null)) {
                    $editorialContentChanged = true;
                    break;
                }
            }
        }

        if ($generatedDraft && $editorialContentChanged) {
            // The CMS edit form submits its current publication/review switches with the content.
            // Ignore those stale values after an editorial change: save as an unpublished draft and
            // require a fresh review action before a separate publication action can succeed.
            $values['editorial_reviewed'] = false;
            $values['editorial_reviewed_at'] = null;
            $values['editorial_reviewed_by'] = null;
            $values['published'] = false;
            $values['published_at'] = null;
        } elseif ($generatedDraft && array_key_exists('editorial_reviewed', $values) && ! (bool) $values['editorial_reviewed']) {
            // Unreviewing from the CMS form has the same fail-safe outcome as the review toggle.
            $values['editorial_reviewed_at'] = null;
            $values['editorial_reviewed_by'] = null;
            if ((bool) ($existing->editorial_reviewed ?? false) && (bool) ($existing->published ?? false)) {
                $values['published'] = false;
                $values['published_at'] = null;
            }
        }

        $wasReviewed = (bool) ($existing->editorial_reviewed ?? false);
        $wasPublished = (bool) ($existing->published ?? false);
        $reviewed = array_key_exists('editorial_reviewed', $values)
            ? (bool) $values['editorial_reviewed']
            : $wasReviewed;
        $published = array_key_exists('published', $values)
            ? (bool) $values['published']
            : $wasPublished;

        // Auto-published generated posts may be saved without a false-positive review error.
        // Re-publishing an unpublished generated post still requires a saved human review.
        if ($generatedDraft && $published && ! $wasPublished && ! $wasReviewed) {
            abort(422, 'Mark the saved draft as editorially reviewed first, then publish it.');
        }
        if ($generatedDraft && $published && ! $wasPublished && ! $reviewed) {
            abort(422, 'A generated blog draft cannot be published while its editorial review is incomplete.');
        }

        if (array_key_exists('editorial_reviewed', $values)) {
            if ($reviewed && ! $wasReviewed) {
                $values['editorial_reviewed_at'] = now();
                $values['editorial_reviewed_by'] = $actorId > 0 ? $actorId : null;
            } elseif (! $reviewed) {
                $values['editorial_reviewed_at'] = null;
                $values['editorial_reviewed_by'] = null;
            }
        }

        $publishedAt = $values['published_at'] ?? ($existing->published_at ?? null);
        if ($published && ! $publishedAt) { $values['published_at'] = now(); }
        if ($generatedDraft && array_key_exists('published', $values) && ! $published) { $values['published_at'] = null; }
        return $values;
    }

    /** Row snapshot for before/after audit payloads; secrets and explicitly hidden fields never reach the log. */
    private function snapshot(object $row, array $def = []): array
    {
        $r = [];
        $excluded = $def['response_exclude'] ?? [];
        foreach ((array)$row as $k => $v) {
            if (in_array($k, $excluded, true)) { continue; }
            $r[$k] = preg_match('/secret|password|passwd|token|api_key|pin|private_key/i', (string)$k) ? '[redacted]' : $v;
        }
        return $r;
    }

    /** Rows formatted for the page: JSON list fields become new-line text (forms) / comma text (tables). */
    private function shape(array $def, object $row): array
    {
        $r = (array)$row;
        foreach (($def['response_exclude'] ?? []) as $name) { unset($r[$name]); }
        foreach ($def['fields'] as $name => $f) {
            if (! array_key_exists($name, $r)) { continue; }
            if (in_array($f['type'], ['lines'], true)) {
                $list = json_decode((string)($r[$name] ?? 'null'), true);
                $r[$name] = is_array($list) ? implode("\n", array_map('strval', $list)) : '';
                $r[$name . '__list'] = is_array($list) ? $list : [];
            } elseif ($f['type'] === 'boolean') { $r[$name] = (bool)$r[$name]; }
            elseif ($f['type'] === 'select') { $r[$name . '__label'] = $f['options'][$r[$name]] ?? $r[$name]; }
        }
        return $r;
    }

    private function lookups(array $def, int $tenantId): array
    {
        $out = [];
        if (! empty($def['radius_scope']) && $tenantId > 0) {
            $out['sessions'] = DB::table('client_sessions as s')->leftJoin('isp_clients as c', 'c.id', '=', 's.isp_client_id')->where('s.reseller_id', $tenantId)->orderByDesc('s.id')->limit(300)->get(['s.id', 's.status', 's.paid_until', 'c.name', 'c.phone'])->map(static fn($r) => ['id' => \App\Services\Routeros\RouterUserCredentials::username((int)$r->id), 'name' => \App\Services\Routeros\RouterUserCredentials::username((int)$r->id).' · '.($r->name ?: $r->phone ?: 'client').' ('.$r->status.')'])->all();
        }
        foreach ($def['fields'] as $f) {
            if ($f['type'] !== 'ref') { continue; }
            $table = $f['ref']['table']; $nameColumn = $f['ref']['name'] ?? 'name';
            $out[$table] ??= DB::table($table)->select(['id', $nameColumn])->when($tenantId > 0, static fn($q) => $q->where('reseller_id', $tenantId))->orderBy($nameColumn)->limit(500)->get()->map(static fn($r) => ['id' => (int)$r->id, 'name' => (string)($r->{$nameColumn} ?? $r->id)])->all();
        }
        return $out;
    }

    public function index(Request $request, string $resource)
    {
        [$def, $portal, $actorId, $tenantId] = $this->context($request, $resource);
        $q = $this->query($def, $portal, $tenantId, $actorId, $request);
        $s = trim((string)$request->query('q', ''));
        $searchColumns = $def['search'] ?? [];
        if ($s !== '' && $searchColumns !== []) {
            if (($def['table'] ?? '') === 'site_pages') {
                $available = array_flip(Schema::getColumnListing('site_pages'));
                $searchColumns = array_values(array_filter($searchColumns, static fn($column) => isset($available[$column])));
            }
            if ($searchColumns !== []) {
                $q->where(static function ($w) use ($s, $searchColumns) { foreach ($searchColumns as $col) { $w->orWhere($col, 'like', '%'.$s.'%'); } });
            }
        }
        if (($def['table'] ?? '') === 'site_pages') {
            $perPage = max(10, min(100, (int)$request->query('per_page', PublicPageCatalog::ADMIN_PAGE_SIZE)));
            // The editorial list must not COUNT or sort the full, million-row draft catalogue on
            // every filter change. Only fetch visible columns, use the indexed primary-key order,
            // and return one extra row to tell the UI whether another page exists.
            $available = array_flip(Schema::getColumnListing('site_pages'));
            $columns = array_values(array_filter(array_unique(array_merge(['id'], array_keys($def['columns']))), static fn($column) => isset($available[$column])));
            $page = $q->select($columns)->reorder()->orderByDesc('id')->simplePaginate($perPage)->appends($request->query());
            $rows = $page->getCollection()->map(fn($r) => $this->shape($def, $r))->values();
            $pagination = ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'has_more' => $page->hasMorePages()];
        } else {
            [$orderCol, $orderDir] = $def['order'];
            $rows = $q->orderBy($orderCol, $orderDir)->limit(500)->get()->map(fn($r) => $this->shape($def, $r))->values();
            $pagination = null;
        }
        $result = ['resource' => $resource, 'label' => $def['label'], 'columns' => $def['columns'], 'fields' => $this->schemaFields($def, $portal), 'rows' => $rows, 'lookups' => $this->lookups($def, $tenantId), 'reason_required' => ! empty($def['reason']), 'soft_delete' => ! empty($def['soft_delete']), 'toggle' => $def['toggle'] ?? null, 'read_only' => ! empty($def['read_only'])];
        if ($pagination !== null) { $result['pagination'] = $pagination; }
        return response()->json($result);
    }

    /** Full record retrieval for edit forms; CMS list payloads intentionally omit long article bodies. */
    public function show(Request $request, string $resource, int $id)
    {
        [$def, $portal, $actorId, $tenantId] = $this->context($request, $resource);
        $row = $this->query($def, $portal, $tenantId, $actorId, $request)->where('id', $id)->first();
        abort_unless($row, 404);
        return response()->json(['id' => $id, 'row' => $this->shape($def, $row)]);
    }

    /** Generate and publish the fixed 2,000-post Admin batch under an exclusive lock and transaction. */
    public function generateBlogDrafts(Request $request, PublicContentSeeder $seeder)
    {
        [, $portal, $actorId] = $this->context($request, 'site-pages');
        abort_unless($portal === 'admin', 403);
        $lock = Cache::lock('cms-blog-draft-generation', 300);
        abort_unless($lock->get(), 409, 'A blog post batch is already running. Wait for it to finish before starting another.');

        try {
            $result = DB::transaction(function () use ($seeder, $request, $actorId): array {
                $batchSize = PublicPageCatalog::BLOG_ADMIN_GENERATION_BATCH_SIZE;
                $blogCount = (int)DB::table('site_pages')->where('is_blog_post', true)->count();
                abort_if($blogCount + $batchSize > PublicPageCatalog::BLOG_TARGET, 422, 'The configured blog target has room for fewer than 2,000 more posts. No posts were created.');
                abort_if((int)DB::table('site_pages')->count() + $batchSize > PublicPageCatalog::MAX_RECORDS, 422, 'The public content safety limit has room for fewer than 2,000 more records. No posts were created.');

                try {
                    $batch = $seeder->seedBlogBatch(PublicPageCatalog::BLOG_TARGET, $batchSize);
                } catch (BlogDraftBatchException $exception) {
                    abort(422, $exception->getMessage());
                }
                abort_unless($batch['created'] === $batchSize, 409, 'The full 2,000-post batch was not inserted. No partial batch was kept.');
                $this->audit(0, $actorId, 'blog.posts.generated_and_published', 'site-pages', 'batch', $this->auditMeta($request, [
                    'created' => $batch['created'],
                    'sequence_from' => $batch['sequence_from'],
                    'sequence_to' => $batch['sequence_to'],
                    'duplicates_skipped' => $batch['duplicates_skipped'],
                    'similarity_threshold' => $batch['similarity_threshold'],
                    'published' => $batch['published'],
                ]));

                return $batch;
            });
        } finally {
            $lock->release();
        }

        return response()->json([
            'message' => '2,000 blog posts were generated and published with topic-specific RemitOva-branded Open Graph images.',
            'result' => $result,
        ], 201);
    }

    /** Publish a bounded group of existing generated drafts without changing their human-review status. */
    public function publishGeneratedBlogPosts(Request $request)
    {
        [, $portal, $actorId] = $this->context($request, 'site-pages');
        abort_unless($portal === 'admin', 403);
        $lock = Cache::lock('cms-blog-draft-generation', 300);
        abort_unless($lock->get(), 409, 'A blog post batch is already running. Wait for it to finish before publishing.');

        try {
            $result = DB::transaction(function () use ($request, $actorId): array {
                $pending = DB::table('site_pages')
                    ->where('is_blog_post', true)
                    ->where('generation_sequence', '>', 0)
                    ->where('published', false);
                $ids = (clone $pending)->orderBy('id')->limit(PublicPageCatalog::BLOG_SEED_MAX_BATCH_SIZE)->pluck('id');
                $publishedCount = 0;
                $publishedAt = now();

                foreach ($ids->chunk(500) as $idChunk) {
                    $publishedCount += DB::table('site_pages')->whereIn('id', $idChunk->all())
                        ->where('is_blog_post', true)->where('generation_sequence', '>', 0)->where('published', false)
                        ->update(['published' => true, 'published_at' => $publishedAt, 'updated_at' => $publishedAt]);
                }

                $remaining = (int)DB::table('site_pages')
                    ->where('is_blog_post', true)->where('generation_sequence', '>', 0)->where('published', false)->count();
                if ($publishedCount > 0) {
                    $this->audit(0, $actorId, 'blog.posts.generated_drafts_bulk_published', 'site-pages', 'batch', $this->auditMeta($request, [
                        'published' => $publishedCount,
                        'remaining' => $remaining,
                        'human_review_status_changed' => false,
                    ]));
                }

                return ['published' => $publishedCount, 'remaining' => $remaining];
            });
        } finally {
            $lock->release();
        }

        $message = $result['published'] === 0
            ? 'No unpublished generated blog posts were found.'
            : ($result['remaining'] === 0
                ? number_format($result['published']).' generated blog posts are now published.'
                : number_format($result['published']).' generated blog posts are now published; '.number_format($result['remaining']).' remain. Run Publish all generated drafts again for the next batch.');

        return response()->json(['message' => $message, 'result' => $result]);
    }

    private function schemaFields(array $def, string $portal = 'reseller'): array
    {
        $out = [];
        foreach ($def['fields'] as $name => $f) {
            if ($f['type'] === 'session' && $portal === 'reseller') { $f = ['type' => 'ref', 'label' => $f['label'], 'required' => $f['required'] ?? false, 'hint' => $f['hint'] ?? '', 'ref' => ['table' => 'sessions', 'name' => 'username']]; }
            if ($f['type'] === 'session') { $f = ['type' => 'text', 'label' => $f['label'], 'required' => $f['required'] ?? false, 'hint' => $f['hint'] ?? '', 'max' => 64]; }
            $out[$name] = ['type' => $f['type'], 'label' => $f['label'], 'required' => ! empty($f['required']), 'hint' => $f['hint'] ?? ''] + (isset($f['options']) ? ['options' => $f['options']] : []) + (isset($f['ref']) ? ['ref' => $f['ref']['table']] : []) + (array_key_exists('default', $f) ? ['default' => $f['default']] : []) + (array_key_exists('max', $f) ? ['max' => $f['max']] : []) + (array_key_exists('min', $f) ? ['min' => $f['min']] : []) + (!empty($f['rich']) ? ['rich' => true] : []);
        }
        return $out;
    }

    /** A reseller may only write RADIUS rows for its own hotspot sessions. */
    private function assertRadiusUsername(array $def, string $portal, int $tenantId, ?string $username): void
    {
        if (empty($def['radius_scope']) || $portal !== 'reseller') { return; }
        $owned = DB::table('client_sessions')->where('reseller_id', $tenantId)->selectRaw("CONCAT('".\App\Services\Routeros\RouterUserCredentials::PREFIX."', id) AS u")->pluck('u')->all();
        abort_unless($username !== null && in_array($username, $owned, true), 422, 'Pick one of your own hotspot sessions (username).');
    }

    /** Column combinations that must stay unique inside the tenant (plain inputs, friendly message instead of a database error). */
    private function assertUnique(array $def, string $portal, int $tenantId, array $values, ?int $exceptId = null): void
    {
        foreach (($def['unique'] ?? []) as $columns) {
            $cols = (array)$columns; $q = DB::table($def['table']);
            foreach ($cols as $c) { if (! array_key_exists($c, $values)) { continue 2; } $q->where($c, $values[$c]); }
            if (in_array('reseller_id', $cols, true)) { $q->where('reseller_id', $portal === 'reseller' ? $tenantId : ($values['reseller_id'] ?? null)); }
            if ($exceptId) { $q->where('id', '<>', $exceptId); }
            abort_if($q->exists(), 422, 'A record with the same '.implode(' + ', array_diff($cols, ['reseller_id'])).' already exists.');
        }
    }

    public function store(Request $request, string $resource)
    {
        [$def, $portal, $actorId, $tenantId, $role] = $this->context($request, $resource);
        abort_if(! empty($def['read_only']), 403, 'This list is read-only.');
        abort_if($portal === 'reseller' && ($role !== 'manager' && ($def['role'] ?? 'manager') !== 'operator'), 403, 'Only a manager can change this.');
        if ($resource === 'site-pages') { abort_if(DB::table('site_pages')->count() >= PublicPageCatalog::MAX_RECORDS, 422, 'The public content safety limit of '.number_format(PublicPageCatalog::MAX_RECORDS).' records has been reached. Archive or remove unused drafts before adding more.'); }
        $input = $request->validate($this->rules($def, true));
        $values = $this->values($def, $input, true, $actorId);
        $values = $this->stampSitePagePublication($resource, $values, null, $actorId);
        if (($def['scope'] ?? '') === 'reseller' || ! empty($def['nullable_reseller']) || ! empty($def['tenant_scope'])) { $values['reseller_id'] = $portal === 'reseller' ? $tenantId : ($request->input('reseller_id') ? (int)$request->input('reseller_id') : null); }
        $this->assertUnique($def, $portal, $tenantId, $values);
        $this->assertRadiusUsername($def, $portal, $tenantId, isset($values['username']) ? (string)$values['username'] : null);
        if (! empty($def['user_owned'])) { $values['user_id'] = $actorId; }
        if (! empty($def['timestamps'])) { $values['created_at'] = now(); $values['updated_at'] = now(); }
        $id = DB::table($def['table'])->insertGetId($values);
        $this->audit($tenantId, $actorId, 'record.created', $resource, $id, $this->auditMeta($request, ['after' => $this->snapshot((object)$values, $def)]));
        return response()->json(['id' => $id, 'row' => $this->shape($def, DB::table($def['table'])->where('id', $id)->first())], 201);
    }

    public function update(Request $request, string $resource, int $id)
    {
        [$def, $portal, $actorId, $tenantId, $role] = $this->context($request, $resource);
        abort_if(! empty($def['read_only']), 403, 'This list is read-only.');
        abort_if($portal === 'reseller' && ($role !== 'manager' && ($def['role'] ?? 'manager') !== 'operator'), 403, 'Only a manager can change this.');
        $q = $this->query($def, $portal, $tenantId, $actorId, $request);
        $row = $q->where('id', $id)->first(); abort_unless($row, 404);
        $input = $request->validate($this->rules($def, false));
        $values = $this->values($def, $input, false, $actorId);
        $values = $this->stampSitePagePublication($resource, $values, $row, $actorId);
        $this->assertRadiusUsername($def, $portal, $tenantId, (string)($values['username'] ?? $row->username ?? ''));
        $this->assertUnique($def, $portal, $tenantId, array_merge((array)$row, $values), $id);
        if (! empty($def['timestamps'])) { $values['updated_at'] = now(); }
        $changed = array_filter($values, static fn($v, $k) => ($row->{$k} ?? null) != $v, ARRAY_FILTER_USE_BOTH);
        DB::table($def['table'])->where('id', $id)->update($values);
        $this->audit($tenantId, $actorId, 'record.updated', $resource, $id, $this->auditMeta($request, ['fields' => array_keys($changed), 'before' => array_intersect_key($this->snapshot($row, $def), $changed), 'after' => $changed]));
        return response()->json(['id' => $id, 'row' => $this->shape($def, DB::table($def['table'])->where('id', $id)->first())]);
    }

    public function destroy(Request $request, string $resource, int $id)
    {
        [$def, $portal, $actorId, $tenantId, $role] = $this->context($request, $resource);
        abort_if(! empty($def['read_only']), 403, 'This list is read-only.');
        abort_if($portal === 'reseller' && $role !== 'manager', 403, 'Only a manager can delete this.');
        $q = $this->query($def, $portal, $tenantId, $actorId, $request);
        $row = $q->where('id', $id)->first(); abort_unless($row, 404);
        $meta = $this->auditMeta($request, ['row' => $this->snapshot($row, $def)]);
        abort_if(! empty($def['reason']) && ! isset($meta['reason']), 422, 'Type a reason for this action; it is recorded in the audit log.');
        $soft = ! empty($def['soft_delete']) && $portal === 'admin';
        if ($soft) {
            DB::table($def['table'])->where('id', $id)->update(['deleted_at' => now()] + (! empty($def['timestamps']) ? ['updated_at' => now()] : []));
        } else {
            DB::table($def['table'])->where('id', $id)->delete();
        }
        $this->audit($tenantId, $actorId, $soft ? 'record.soft_deleted' : 'record.deleted', $resource, $id, $meta);
        return response()->json(['deleted' => $id, 'soft' => $soft]);
    }

    /** Bring a soft-deleted governance row back (admin bin view). */
    public function restore(Request $request, string $resource, int $id)
    {
        [$def, $portal, $actorId, $tenantId] = $this->context($request, $resource);
        abort_unless(! empty($def['soft_delete']) && $portal === 'admin', 403, 'This list has no bin.');
        $row = DB::table($def['table'])->where('id', $id)->first(); abort_unless($row, 404);
        abort_if($row->deleted_at === null, 422, 'This record is not in the bin.');
        DB::table($def['table'])->where('id', $id)->update(['deleted_at' => null] + (! empty($def['timestamps']) ? ['updated_at' => now()] : []));
        $this->audit($tenantId, $actorId, 'record.restored', $resource, $id, $this->auditMeta($request));
        return response()->json(['restored' => $id, 'row' => $this->shape($def, DB::table($def['table'])->where('id', $id)->first())]);
    }

    public function toggle(Request $request, string $resource, int $id)
    {
        [$def, $portal, $actorId, $tenantId, $role] = $this->context($request, $resource);
        $field = (string)($request->input('field') ?? ($def['toggle'] ?? ''));
        abort_unless($field !== '' && isset($def['fields'][$field]) && $def['fields'][$field]['type'] === 'boolean', 422, 'This record has no switch.');
        abort_if($portal === 'reseller' && $role !== 'manager' && ($def['role'] ?? 'manager') !== 'operator', 403, 'Only a manager can change this.');
        $q = $this->query($def, $portal, $tenantId, $actorId, $request);
        $row = $q->where('id', $id)->first(); abort_unless($row, 404);
        $next = ! (bool) $row->{$field};
        if ($resource === 'site-pages' && $field === 'published' && $next && ! empty($row->generation_sequence)) {
            abort_unless((bool) $row->editorial_reviewed, 422, 'Review the saved generated draft before publishing it.');
        }
        $changes = [$field => $next] + (! empty($def['timestamps']) ? ['updated_at' => now()] : []);
        $implicitUnpublish = false;
        if ($resource === 'site-pages' && $field === 'published') {
            if ($next && empty($row->published_at)) { $changes['published_at'] = now(); }
            if (! $next && ! empty($row->generation_sequence)) { $changes['published_at'] = null; }
        }
        if ($resource === 'site-pages' && $field === 'editorial_reviewed') {
            $changes['editorial_reviewed_at'] = $next ? now() : null;
            $changes['editorial_reviewed_by'] = $next ? $actorId : null;
            if (! $next && ! empty($row->generation_sequence) && (bool) $row->published) {
                $changes['published'] = false;
                $changes['published_at'] = null;
                $implicitUnpublish = true;
            }
        }
        DB::table($def['table'])->where('id', $id)->update($changes);
        $this->audit($tenantId, $actorId, 'record.toggled', $resource, $id, $this->auditMeta($request, [
            'field' => $field, 'before' => (bool) $row->{$field}, 'after' => $next,
            'implicitly_unpublished' => $implicitUnpublish,
        ]));
        $response = ['id' => $id, $field => $next];
        if ($implicitUnpublish) { $response['published'] = false; }
        return response()->json($response);
    }

    public function export(Request $request, string $resource)
    {
        [$def, $portal, $actorId, $tenantId] = $this->context($request, $resource);
        $q = $this->query($def, $portal, $tenantId, $actorId, $request);
        $columns = $def['columns'];
        [$orderCol, $orderDir] = $def['order'];
        $rows = $q->orderBy($orderCol, $orderDir)->limit(20000)->get();
        return response()->streamDownload(static function () use ($rows, $columns) {
            $out = fopen('php://output', 'w'); fputcsv($out, array_values($columns));
            foreach ($rows as $row) { fputcsv($out, CsvSanitizer::row(array_map(static fn($c) => is_scalar($row->{$c} ?? null) ? $row->{$c} : json_encode($row->{$c}), array_keys($columns)))); }
            fclose($out);
        }, $resource.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }
}
