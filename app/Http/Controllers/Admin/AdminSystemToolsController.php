<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\SecurityAuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Super-Admin / Admin ONLY System Tools:
 * 1. Website File Browser & Code Editor (path-jailed inside base_path(), automatic timestamped backups before every write).
 * 2. MariaDB / MySQL Database Table Explorer, Row Editor, Row Inserter & Safe CSV/JSON Exporter.
 *
 * Support Staff are strictly blocked (403) by SupportStaffAccessMiddleware.
 */
class AdminSystemToolsController extends Controller
{
    private const BLOCKED_SEGMENTS = ['.git/config', '.git/credentials', '.git-credentials', 'vendor/', 'node_modules/'];

    private const EDITABLE_EXTENSIONS = [
        'php', 'blade.php', 'html', 'htm', 'css', 'js', 'json', 'xml', 'txt', 'md',
        'yml', 'yaml', 'ini', 'conf', 'htaccess', 'env', 'sql', 'svg', 'sh', 'example', 'dist', 'csv',
    ];

    private const IMMUTABLE_TABLES = ['security_audit_logs', 'migrations'];

    /** Legacy marketplace-only tables remain in historical schemas but are not exposed to Remitova admins. */
    private const RETIRED_MARKETPLACE_TABLES = [
        'addon_settings', 'agent_accompaniment_requests', 'auction_bid_requests', 'auction_lots', 'auction_sources', 'auction_sync_logs',
        'dealer_crm_deals', 'dealer_domains', 'dealer_onboarding_checklists', 'dealer_onboarding_progress',
        'dealer_scorecards', 'dealer_subscriptions', 'dealer_themes', 'dealer_verifications', 'features', 'leads', 'media', 'messages', 'reviews',
        'escrow_settings', 'escrow_transactions', 'finance_applications', 'financing_partners',
        'import_audit_log', 'import_bookings', 'import_contracts', 'import_documents', 'import_documents_verification',
        'import_kyc_checks', 'import_messages', 'import_partners', 'import_payments', 'import_requests',
        'import_sanctions_screenings', 'import_signatures', 'import_stages', 'import_suppliers', 'import_tracking_events',
        'inspection_providers', 'inspection_requests', 'insurance_quotes', 'international_dealers',
        'listing_boosts', 'listing_feature', 'listing_field_definitions', 'listing_price_histories',
        'listing_questions', 'listing_templates', 'listing_versions', 'listings', 'loyalty_points',
        'makes', 'marketplace_auction_bids', 'marketplace_auctions', 'mechanic_bookings', 'mechanic_reviews', 'mechanics',
        'models', 'parts_categories', 'parts_import_bookings', 'parts_listings', 'parts_suppliers', 'price_drop_alerts',
        'professional_bookings', 'professional_packages', 'professional_subscriptions', 'rental_bookings', 'rental_listings',
        'reverse_bid_requests', 'reverse_bids', 'saved_searches', 'subscription_packages', 'trade_in_requests',
        'ussd_sessions', 'vehicle_blockchain_records', 'vehicle_categories', 'vehicle_logbook_anchors', 'vehicle_offers',
        'vehicle_waitlist_requests', 'vin_parts_catalog', 'wishlists', 'world_first_wallets',
    ];

    // ══════════════════════════════════════════════════════════════════════════
    // 1. WEBSITE FILE MANAGER & EDITOR
    // ══════════════════════════════════════════════════════════════════════════

    public function filesIndex(Request $request): View
    {
        $relDir = $this->sanitizeRelPath((string) $request->query('dir', ''));
        $absDir = $this->resolveSafePath($relDir, true);
        $base = realpath(base_path()) ?: base_path();

        $dirs = [];
        $files = [];
        if ($absDir && is_dir($absDir)) {
            foreach (scandir($absDir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $childRel = ltrim(($relDir !== '' ? $relDir.'/' : '').$entry, '/');
                if ($this->isBlockedPath($childRel)) {
                    continue;
                }
                $childAbs = $absDir.DIRECTORY_SEPARATOR.$entry;
                if (is_dir($childAbs)) {
                    $dirs[] = [
                        'name' => $entry,
                        'path' => $childRel,
                        'mtime' => @filemtime($childAbs) ?: time(),
                    ];
                } elseif (is_file($childAbs)) {
                    $size = @filesize($childAbs) ?: 0;
                    $files[] = [
                        'name' => $entry,
                        'path' => $childRel,
                        'size' => $size,
                        'mtime' => @filemtime($childAbs) ?: time(),
                        'editable' => $this->isEditableFile($entry, $size),
                    ];
                }
            }
        }
        usort($dirs, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        usort($files, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $editRel = $this->sanitizeRelPath((string) $request->query('file', ''));
        $editContent = null;
        $editMeta = null;
        $backups = [];
        if ($editRel !== '' && ! $this->isBlockedPath($editRel)) {
            $editAbs = $this->resolveSafePath($editRel, false);
            if ($editAbs && is_file($editAbs)) {
                $size = @filesize($editAbs) ?: 0;
                if ($this->isEditableFile(basename($editAbs), $size)) {
                    $editContent = (string) File::get($editAbs);
                    $editMeta = [
                        'path' => $editRel,
                        'size' => $size,
                        'writable' => is_writable($editAbs),
                        'mtime' => @filemtime($editAbs) ?: time(),
                        'lines' => substr_count($editContent, "\n") + 1,
                    ];
                    $backups = $this->listBackupsFor($editRel);
                }
            }
        }

        $breadcrumbs = [];
        if ($relDir !== '') {
            $acc = '';
            foreach (explode('/', $relDir) as $seg) {
                $acc = ltrim($acc.'/'.$seg, '/');
                $breadcrumbs[] = ['label' => $seg, 'path' => $acc];
            }
        }

        return view('admin.system.files', compact('relDir', 'dirs', 'files', 'editRel', 'editContent', 'editMeta', 'backups', 'breadcrumbs', 'base'));
    }

    public function filesSave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'path' => 'required|string|max:320',
            'content' => 'nullable|string|max:2097152',
        ]);

        $rel = $this->sanitizeRelPath($data['path']);
        if ($rel === '' || $this->isBlockedPath($rel)) {
            return back()->with('error', 'Access to that file path is restricted.');
        }

        $abs = $this->resolveSafePath($rel, false);
        if (! $abs || ! is_file($abs)) {
            return back()->with('error', 'File not found inside workspace root.');
        }

        if (! $this->isEditableFile(basename($abs), max(strlen((string) ($data['content'] ?? '')), @filesize($abs) ?: 0))) {
            return back()->with('error', 'Only safe text/code files under 2 MB can be edited in the browser.');
        }

        $newContent = (string) ($data['content'] ?? '');
        $oldContent = (string) File::get($abs);

        // Lightweight PHP syntax sanity guard if saving a plain .php file
        if (str_ends_with(strtolower($rel), '.php') && ! str_ends_with(strtolower($rel), '.blade.php')) {
            if (! str_contains($newContent, '<?php')) {
                return back()->withInput()->with('error', 'Refused to save PHP file without opening <?php tag.');
            }
            if (function_exists('token_get_all')) {
                try {
                    @token_get_all($newContent, TOKEN_PARSE);
                } catch (\ParseError $pe) {
                    return back()->withInput()->with('error', 'PHP syntax error detected before saving: '.$pe->getMessage().' (line '.$pe->getLine().')');
                }
            }
        }

        // Save timestamped backup before overwriting
        $backupName = $this->createBackup($rel, $oldContent);
        File::put($abs, $newContent);

        AdminAuditLog::recordChange('system_files', $rel, ['bytes' => strlen($oldContent), 'sha1' => sha1($oldContent)], ['bytes' => strlen($newContent), 'sha1' => sha1($newContent), 'backup' => $backupName]);
        SecurityAuditLog::record('admin.file.edited', 'warning', 'file', $rel, ['sha1' => sha1($oldContent)], ['sha1' => sha1($newContent), 'backup' => $backupName]);

        $dir = dirname($rel);

        return redirect()
            ->route('admin.system.files', ['dir' => $dir === '.' ? '' : $dir, 'file' => $rel])
            ->with('success', "Saved {$rel} successfully (backup created: {$backupName}).");
    }

    public function filesCreate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'dir' => 'nullable|string|max:260',
            'name' => 'required|string|max:120',
            'kind' => 'required|string|in:file,folder',
            'content' => 'nullable|string|max:524288',
        ]);

        $dir = $this->sanitizeRelPath((string) ($data['dir'] ?? ''));
        $name = basename(trim($data['name']));
        if ($name === '' || $name === '.' || $name === '..' || preg_match('/[\\\\\/\x00]/', $name)) {
            return back()->with('error', 'Invalid file or folder name.');
        }

        $rel = ltrim(($dir !== '' ? $dir.'/' : '').$name, '/');
        if ($this->isBlockedPath($rel)) {
            return back()->with('error', 'Restricted path.');
        }

        $parentAbs = $this->resolveSafePath($dir, true);
        if (! $parentAbs || ! is_dir($parentAbs)) {
            return back()->with('error', 'Parent directory does not exist.');
        }

        $targetAbs = $parentAbs.DIRECTORY_SEPARATOR.$name;
        if (file_exists($targetAbs)) {
            return back()->with('error', 'A file or folder with that name already exists.');
        }

        if ($data['kind'] === 'folder') {
            File::makeDirectory($targetAbs, 0755, true);
            SecurityAuditLog::record('admin.folder.created', 'info', 'folder', $rel);

            return redirect()->route('admin.system.files', ['dir' => $rel])->with('success', "Folder '{$rel}' created.");
        }

        if (! $this->isEditableFile($name, 0)) {
            return back()->with('error', 'File extension is not in the safe text/code allowlist.');
        }

        File::put($targetAbs, (string) ($data['content'] ?? ''));
        SecurityAuditLog::record('admin.file.created', 'warning', 'file', $rel);

        return redirect()->route('admin.system.files', ['dir' => $dir, 'file' => $rel])->with('success', "File '{$rel}' created.");
    }

    public function filesRestoreBackup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'path' => 'required|string|max:320',
            'backup' => 'required|string|max:200',
        ]);

        $rel = $this->sanitizeRelPath($data['path']);
        $abs = $this->resolveSafePath($rel, false);
        $backupFile = storage_path('app/private/admin-file-backups/'.basename($data['backup']));

        if (! $abs || ! is_file($abs) || ! is_file($backupFile)) {
            return back()->with('error', 'Backup or target file not found.');
        }

        File::put($abs, (string) File::get($backupFile));
        SecurityAuditLog::record('admin.file.restored', 'warning', 'file', $rel, null, ['backup' => basename($data['backup'])]);

        $dir = dirname($rel);

        return redirect()->route('admin.system.files', ['dir' => $dir === '.' ? '' : $dir, 'file' => $rel])
            ->with('success', "Restored {$rel} from backup ".basename($data['backup']).'.');
    }

    protected function sanitizeRelPath(string $raw): string
    {
        $clean = str_replace(['\\', "\0"], ['/', ''], trim($raw));
        $parts = array_filter(explode('/', $clean), static fn ($p) => $p !== '' && $p !== '.' && $p !== '..');

        return implode('/', $parts);
    }

    protected function isBlockedPath(string $rel): bool
    {
        $low = strtolower(ltrim($rel, '/'));
        if ($low === '.git' || str_starts_with($low, '.git/')) {
            return true;
        }
        foreach (self::BLOCKED_SEGMENTS as $seg) {
            if (str_starts_with($low, $seg) || str_contains($low, '/'.$seg)) {
                return true;
            }
        }

        return false;
    }

    protected function resolveSafePath(string $rel, bool $allowRoot): ?string
    {
        $root = realpath(base_path());
        if (! $root) {
            return null;
        }
        if ($rel === '') {
            return $allowRoot ? $root : null;
        }
        $candidate = realpath($root.DIRECTORY_SEPARATOR.$rel);
        if (! $candidate) {
            return null;
        }
        if ($candidate !== $root && ! str_starts_with($candidate, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $candidate;
    }

    protected function isEditableFile(string $filename, int $size): bool
    {
        if ($size > 2_097_152) {
            return false;
        }
        $low = strtolower($filename);
        if (in_array($low, ['.htaccess', '.env', '.env.example', '.user.ini', 'robots.txt', 'llms.txt', 'composer.json'], true)) {
            return true;
        }
        $ext = pathinfo($low, PATHINFO_EXTENSION);

        return in_array($ext, self::EDITABLE_EXTENSIONS, true);
    }

    protected function createBackup(string $rel, string $content): string
    {
        $dir = storage_path('app/private/admin-file-backups');
        if (! is_dir($dir)) {
            File::makeDirectory($dir, 0750, true);
        }
        $slug = preg_replace('/[^A-Za-z0-9._-]/', '_', $rel) ?: 'file';
        $name = date('Ymd_His').'_'.substr(sha1($rel), 0, 8).'_'.mb_substr($slug, -80).'.bak';
        File::put($dir.DIRECTORY_SEPARATOR.$name, $content);

        return $name;
    }

    /**
     * @return list<string>
     */
    protected function listBackupsFor(string $rel): array
    {
        $dir = storage_path('app/private/admin-file-backups');
        if (! is_dir($dir)) {
            return [];
        }
        $tag = '_'.substr(sha1($rel), 0, 8).'_';
        $matches = [];
        foreach (scandir($dir) ?: [] as $f) {
            if (str_contains($f, $tag) && str_ends_with($f, '.bak')) {
                $matches[] = $f;
            }
        }
        rsort($matches);

        return array_slice($matches, 0, 10);
    }

    // ══════════════════════════════════════════════════════════════════════════
    // 2. DATABASE TABLE EXPLORER, EDITOR & INSERTER
    // ══════════════════════════════════════════════════════════════════════════

    public function databaseIndex(Request $request): View
    {
        $dbName = (string) DB::getDatabaseName();
        $tables = $this->listDatabaseTables($dbName);
        $validNames = array_column($tables, 'name');

        $selected = trim((string) $request->query('table', ''));
        if ($selected !== '' && ! in_array($selected, $validNames, true)) {
            $selected = '';
        }

        $columns = [];
        $primaryKey = null;
        $rows = null;
        $search = trim((string) $request->query('q', ''));
        $isImmutable = in_array($selected, self::IMMUTABLE_TABLES, true);
        $editRow = null;

        if ($selected !== '') {
            $columns = $this->describeTable($selected);
            foreach ($columns as $col) {
                if ($col['key'] === 'PRI') {
                    $primaryKey = $col['field'];
                    break;
                }
            }
            $query = DB::table($selected);
            if ($search !== '') {
                $colNames = array_column($columns, 'field');
                $query->where(static function ($sub) use ($colNames, $search) {
                    foreach (array_slice($colNames, 0, 12) as $cn) {
                        $sub->orWhere($cn, 'like', "%{$search}%");
                    }
                });
            }
            if ($primaryKey) {
                $query->orderByDesc($primaryKey);
            }
            $rows = $query->paginate(25)->withQueryString();

            $editPk = $request->query('edit');
            if ($primaryKey && $editPk !== null && $editPk !== '') {
                $editRow = DB::table($selected)->where($primaryKey, $editPk)->first();
            }
        }

        return view('admin.system.database', compact(
            'dbName', 'tables', 'selected', 'columns', 'primaryKey', 'rows', 'search', 'isImmutable', 'editRow'
        ));
    }

    public function databaseInsert(Request $request, string $table): RedirectResponse
    {
        $this->assertValidMutableTable($table);
        $columns = $this->describeTable($table);
        $payload = $this->extractRowPayload($request, $columns, true);

        try {
            $newId = DB::table($table)->insertGetId($payload);
        } catch (Throwable) {
            try {
                DB::table($table)->insert($payload);
                $newId = 'inserted';
            } catch (Throwable $e) {
                return back()->withInput()->with('error', 'Insert failed: '.$e->getMessage());
            }
        }

        SecurityAuditLog::record('admin.db.insert', 'warning', $table, (string) $newId, null, array_keys($payload));

        return redirect()->route('admin.system.database', ['table' => $table])
            ->with('success', "Inserted new record into `{$table}` (ID: {$newId}).");
    }

    public function databaseUpdate(Request $request, string $table): RedirectResponse
    {
        $this->assertValidMutableTable($table);
        $columns = $this->describeTable($table);
        $pk = trim((string) $request->input('_pk_col', 'id'));
        $pkVal = $request->input('_pk_val');
        $colNames = array_column($columns, 'field');

        if (! in_array($pk, $colNames, true) || $pkVal === null || $pkVal === '') {
            return back()->with('error', 'Valid primary key is required to update a row.');
        }

        $payload = $this->extractRowPayload($request, $columns, false);
        unset($payload[$pk]);

        if ($payload === []) {
            return back()->with('error', 'No editable columns submitted.');
        }

        try {
            DB::table($table)->where($pk, $pkVal)->limit(1)->update($payload);
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'Update failed: '.$e->getMessage());
        }

        SecurityAuditLog::record('admin.db.update', 'warning', $table, (string) $pkVal, null, ['columns' => array_keys($payload)]);

        return redirect()->route('admin.system.database', ['table' => $table])
            ->with('success', "Updated row {$pk}={$pkVal} in `{$table}`.");
    }

    public function databaseDelete(Request $request, string $table): RedirectResponse
    {
        $this->assertValidMutableTable($table);
        $columns = $this->describeTable($table);
        $pk = trim((string) $request->input('_pk_col', 'id'));
        $pkVal = $request->input('_pk_val');
        if (! in_array($pk, array_column($columns, 'field'), true) || $pkVal === null || $pkVal === '') {
            return back()->with('error', 'Valid primary key is required to delete a row.');
        }

        try {
            DB::table($table)->where($pk, $pkVal)->limit(1)->delete();
        } catch (Throwable $e) {
            return back()->with('error', 'Delete blocked (possibly referenced by a foreign key): '.$e->getMessage());
        }

        SecurityAuditLog::record('admin.db.delete', 'high', $table, (string) $pkVal);

        return redirect()->route('admin.system.database', ['table' => $table])
            ->with('success', "Deleted row {$pk}={$pkVal} from `{$table}`.");
    }

    public function databaseExport(Request $request, string $table): StreamedResponse
    {
        $valid = array_column($this->listDatabaseTables((string) DB::getDatabaseName()), 'name');
        abort_unless(in_array($table, $valid, true) && ! in_array($table, self::RETIRED_MARKETPLACE_TABLES, true), 404);
        $format = $request->query('format', 'csv') === 'json' ? 'json' : 'csv';
        $rows = DB::table($table)->limit(5000)->get();

        SecurityAuditLog::record('admin.db.export', 'info', $table, $format, null, ['rows' => $rows->count()]);

        if ($format === 'json') {
            return response()->streamDownload(static function () use ($rows) {
                echo json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }, "{$table}-".date('Ymd').'.json', ['Content-Type' => 'application/json']);
        }

        return response()->streamDownload(static function () use ($rows) {
            $out = fopen('php://output', 'w');
            if ($out && $rows->isNotEmpty()) {
                $headers = array_keys((array) $rows->first());
                fputcsv($out, $headers);
                foreach ($rows as $r) {
                    $vals = array_map(static fn ($v) => SecurityAuditLog::csvSafe(is_scalar($v) || $v === null ? $v : json_encode($v)), array_values((array) $r));
                    fputcsv($out, $vals);
                }
            }
            if ($out) {
                fclose($out);
            }
        }, "{$table}-".date('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return list<array{name:string,rows:int,size_kb:float,engine:string}>
     */
    protected function listDatabaseTables(string $dbName): array
    {
        $rows = DB::select(
            'SELECT TABLE_NAME as name, TABLE_ROWS as approx_rows, ROUND((DATA_LENGTH + INDEX_LENGTH)/1024, 1) as size_kb, ENGINE as engine
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = "BASE TABLE"
             ORDER BY TABLE_NAME ASC',
            [$dbName]
        );

        $visibleRows = array_filter(
            $rows,
            static fn ($row): bool => ! in_array((string) $row->name, self::RETIRED_MARKETPLACE_TABLES, true)
        );

        return array_values(array_map(static fn ($r) => [
            'name' => (string) $r->name,
            'rows' => (int) ($r->approx_rows ?? 0),
            'size_kb' => (float) ($r->size_kb ?? 0),
            'engine' => (string) ($r->engine ?? 'InnoDB'),
        ], $visibleRows));
    }

    /**
     * @return list<array{field:string,type:string,nullable:bool,key:string,default:mixed,extra:string}>
     */
    protected function describeTable(string $table): array
    {
        $safe = preg_replace('/[^A-Za-z0-9_]/', '', $table) ?? '';
        if ($safe === '') {
            return [];
        }
        $cols = DB::select("DESCRIBE `{$safe}`");

        return array_map(static fn ($c) => [
            'field' => (string) $c->Field,
            'type' => (string) $c->Type,
            'nullable' => strtoupper((string) $c->Null) === 'YES',
            'key' => (string) ($c->Key ?? ''),
            'default' => $c->Default,
            'extra' => (string) ($c->Extra ?? ''),
        ], $cols);
    }

    protected function assertValidMutableTable(string $table): void
    {
        abort_if(in_array($table, self::RETIRED_MARKETPLACE_TABLES, true), 404);
        abort_if(in_array($table, self::IMMUTABLE_TABLES, true), 403, 'This table is append-only / immutable and cannot be altered.');
        $valid = array_column($this->listDatabaseTables((string) DB::getDatabaseName()), 'name');
        abort_unless(in_array($table, $valid, true), 404);
    }

    /**
     * @param  list<array<string,mixed>>  $columns
     * @return array<string,mixed>
     */
    protected function extractRowPayload(Request $request, array $columns, bool $isInsert): array
    {
        $input = (array) $request->input('cols', []);
        $nullFlags = (array) $request->input('nulls', []);
        $payload = [];

        foreach ($columns as $col) {
            $name = $col['field'];
            if ($isInsert && str_contains(strtolower((string) $col['extra']), 'auto_increment')) {
                if (! isset($input[$name]) || $input[$name] === '') {
                    continue;
                }
            }
            if (! empty($nullFlags[$name]) && $col['nullable']) {
                $payload[$name] = null;
                continue;
            }
            if (! array_key_exists($name, $input)) {
                continue;
            }
            $val = $input[$name];
            if ($val === '' && $isInsert && ($name === 'created_at' || $name === 'updated_at')) {
                $payload[$name] = now();
                continue;
            }
            if ($val === '' && ! $isInsert && $name === 'updated_at') {
                $payload[$name] = now();
                continue;
            }
            if ($val === '' && $col['nullable']) {
                $payload[$name] = null;
                continue;
            }
            $payload[$name] = $val;
        }

        return $payload;
    }
}
