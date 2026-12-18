<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use App\Services\DeploymentUpgradeService;
use App\Services\EnvEditorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PDO;
use Throwable;

/**
 * Hostinger-ready Web Installer (/install).
 *
 * Collects Domain/URL, MySQL database details, Email SMTP settings, SMS provider keys
 * (Vertext / Africa's Talking + active provider), and Super Admin logins ONCE.
 * Once installed (`storage/installed.lock`), subsequent deployments NEVER prompt again
 * and instead automatically run pending migrations & idempotent seeding.
 */
class InstallerController extends Controller
{
    public function __construct(
        protected EnvEditorService $envEditor,
    ) {}

    public function index(Request $request): View
    {
        $requirements = [
            'PHP >= 8.2 (8.3+ recommended)' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'PDO Extension' => extension_loaded('pdo'),
            'PDO MySQL Driver' => extension_loaded('pdo_mysql'),
            'OpenSSL Extension' => extension_loaded('openssl'),
            'Mbstring Extension' => extension_loaded('mbstring'),
            'Tokenizer Extension' => extension_loaded('tokenizer'),
            'cURL Extension' => extension_loaded('curl'),
            'JSON Extension' => extension_loaded('json'),
            'Fileinfo Extension' => extension_loaded('fileinfo'),
            'GD or Imagick (Images)' => extension_loaded('gd') || extension_loaded('imagick'),
        ];

        $permissions = [
            'storage/' => is_writable(storage_path()),
            'storage/framework/' => is_writable(storage_path('framework')),
            'storage/logs/' => is_writable(storage_path('logs')),
            'bootstrap/cache/' => is_writable(base_path('bootstrap/cache')),
            'Project root (.env writable)' => file_exists(base_path('.env')) ? is_writable(base_path('.env')) : is_writable(base_path()),
        ];

        $detectedUrl = rtrim($request->getSchemeAndHttpHost(), '/');

        return view('installer.index', compact('requirements', 'permissions', 'detectedUrl'));
    }

    public function testDatabase(Request $request): JsonResponse
    {
        $data = $request->validate([
            'db_host' => 'required|string|max:191',
            'db_port' => 'required|integer|min:1|max:65535',
            'db_database' => 'required|string|max:191',
            'db_username' => 'required|string|max:191',
            'db_password' => 'nullable|string|max:255',
        ]);

        try {
            $dsn = "mysql:host={$data['db_host']};port={$data['db_port']};dbname={$data['db_database']};charset=utf8mb4";
            $pdo = new PDO($dsn, $data['db_username'], (string) ($data['db_password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 8,
            ]);
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

            return response()->json([
                'ok' => true,
                'message' => "Connected successfully to MySQL ({$version}) database '{$data['db_database']}'.",
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Connection failed: '.$e->getMessage(),
            ], 422);
        }
    }

    public function testSmtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mail_host' => 'required|string|max:191',
            'mail_port' => 'required|integer|min:1|max:65535',
        ]);

        $errno = 0;
        $errstr = '';
        $conn = @fsockopen($data['mail_host'], (int) $data['mail_port'], $errno, $errstr, 5);
        if (is_resource($conn)) {
            fclose($conn);

            return response()->json([
                'ok' => true,
                'message' => "SMTP socket reachable at {$data['mail_host']}:{$data['mail_port']}.",
            ]);
        }

        return response()->json([
            'ok' => false,
            'message' => "Could not reach {$data['mail_host']}:{$data['mail_port']} ({$errstr}).",
        ], 422);
    }

    public function run(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // Site & Domain
            'app_name' => 'required|string|max:120',
            'app_url' => 'required|url|max:255',
            'app_timezone' => 'nullable|string|max:64',

            // Database (Hostinger MySQL)
            'db_host' => 'required|string|max:191',
            'db_port' => 'required|integer|min:1|max:65535',
            'db_database' => 'required|string|max:191',
            'db_username' => 'required|string|max:191',
            'db_password' => 'nullable|string|max:255',

            // Email SMTP
            'mail_mailer' => 'required|in:smtp,log,sendmail',
            'mail_host' => 'nullable|string|max:191',
            'mail_port' => 'nullable|integer|min:1|max:65535',
            'mail_username' => 'nullable|string|max:191',
            'mail_password' => 'nullable|string|max:255',
            'mail_encryption' => 'nullable|in:ssl,tls,none',
            'mail_from_address' => 'required|email|max:191',
            'mail_from_name' => 'required|string|max:120',

            // SMS Providers
            'sms_active_provider' => 'required|in:vertext,africastalking',
            'vertext_api_key' => 'nullable|string|max:255',
            'vertext_base_url' => 'nullable|url|max:255',
            'at_username' => 'nullable|string|max:120',
            'at_api_key' => 'nullable|string|max:255',
            'at_sender_id' => 'nullable|string|max:40',

            // Super Admin Login
            'admin_name' => 'required|string|max:120',
            'admin_email' => 'required|email|max:191',
            'admin_phone' => 'required|string|max:32',
            'admin_password' => 'required|string|min:8|confirmed',

            // Seeding Profile
            'seed_profile' => 'required|in:quick,full,core_only',
        ]);

        // 1. Verify MySQL connection first before touching .env
        try {
            $dsn = "mysql:host={$data['db_host']};port={$data['db_port']};dbname={$data['db_database']};charset=utf8mb4";
            new PDO($dsn, $data['db_username'], (string) ($data['db_password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 10,
            ]);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors([
                'db_host' => 'Could not connect to MySQL database: '.$e->getMessage(),
            ]);
        }

        @set_time_limit(600);
        @ini_set('memory_limit', '512M');

        $appUrl = rtrim($data['app_url'], '/');
        $appKey = (string) config('app.key');
        if ($appKey === '') {
            $appKey = 'base64:'.base64_encode(random_bytes(32));
        }

        // 2. Write .env file permanently for Hostinger runtime
        $this->envEditor->update([
            'APP_NAME' => $data['app_name'],
            'APP_ENV' => 'production',
            'APP_KEY' => $appKey,
            'APP_DEBUG' => false,
            'APP_TIMEZONE' => ($data['app_timezone'] ?? '') ?: 'Africa/Nairobi',
            'APP_URL' => $appUrl,
            'APP_INSTALLED' => true,

            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $data['db_host'],
            'DB_PORT' => $data['db_port'],
            'DB_DATABASE' => $data['db_database'],
            'DB_USERNAME' => $data['db_username'],
            'DB_PASSWORD' => (string) ($data['db_password'] ?? ''),

            'SEED_PROFILE' => $data['seed_profile'] === 'full' ? 'full' : 'quick',
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',

            'MAIL_MAILER' => $data['mail_mailer'],
            'MAIL_HOST' => (string) ($data['mail_host'] ?? ''),
            'MAIL_PORT' => (string) ($data['mail_port'] ?? 465),
            'MAIL_USERNAME' => (string) ($data['mail_username'] ?? ''),
            'MAIL_PASSWORD' => (string) ($data['mail_password'] ?? ''),
            'MAIL_ENCRYPTION' => ($data['mail_encryption'] ?? 'ssl') === 'none' ? '' : ($data['mail_encryption'] ?? 'ssl'),
            'MAIL_FROM_ADDRESS' => $data['mail_from_address'],
            'MAIL_FROM_NAME' => $data['mail_from_name'],

            'SMS_ACTIVE_PROVIDER' => $data['sms_active_provider'],
            'VERTEXT_API_KEY' => (string) ($data['vertext_api_key'] ?? ''),
            'VERTEXT_BASE_URL' => rtrim((string) (($data['vertext_base_url'] ?? '') ?: 'https://api.vertext.co.ke/v1'), '/'),
            'AFRICASTALKING_USERNAME' => (string) (($data['at_username'] ?? '') ?: 'sandbox'),
            'AFRICASTALKING_API_KEY' => (string) ($data['at_api_key'] ?? ''),
            'AFRICASTALKING_SENDER_ID' => (string) ($data['at_sender_id'] ?? ''),
        ]);

        // Clear any stale config cache created before running the web installer
        try {
            Artisan::call('config:clear');
        } catch (Throwable) {
            // Safe to ignore when uncached
        }

        // 3. Reconfigure active DB connection immediately in current PHP process
        Config::set('app.key', $appKey);
        Config::set('app.name', $data['app_name']);
        Config::set('app.url', $appUrl);
        Config::set('database.default', 'mysql');
        Config::set('database.connections.mysql.host', $data['db_host']);
        Config::set('database.connections.mysql.port', $data['db_port']);
        Config::set('database.connections.mysql.database', $data['db_database']);
        Config::set('database.connections.mysql.username', $data['db_username']);
        Config::set('database.connections.mysql.password', (string) ($data['db_password'] ?? ''));
        DB::purge('mysql');
        DB::reconnect('mysql');

        try {
            // 4. Run all migrations cleanly
            Artisan::call('migrate', ['--force' => true]);

            // 5. Seed Remitova settings, CMS content, roles, regional reference data, service catalog and notifications
            putenv('SEED_PROFILE='.($data['seed_profile'] === 'full' ? 'full' : 'quick'));
            $_ENV['SEED_PROFILE'] = $data['seed_profile'] === 'full' ? 'full' : 'quick';

            if ($data['seed_profile'] === 'core_only') {
                app(\App\Services\DeploymentUpgradeService::class)->syncCoreReferenceTables(true);
                foreach ([
                    'Database\\Seeders\\FaqSeeder',
                    'Database\\Seeders\\TestimonialsSeeder',
                ] as $seeder) {
                    Artisan::call('db:seed', ['--class' => $seeder, '--force' => true]);
                }
            } else {
                Artisan::call('db:seed', ['--force' => true]);
            }

            // 6. Persist installer settings into `settings` DB table so admin controls everything in DB
            Setting::setValue('general.site_name', $data['app_name'], 'general');
            Setting::setValue('general.app_url', $appUrl, 'general');
            Setting::setValue('general.timezone', ($data['app_timezone'] ?? '') ?: 'Africa/Nairobi', 'general');
            Setting::setValue('general.email', $data['mail_from_address'], 'general');
            Setting::setValue('general.phone', $data['admin_phone'], 'general');

            Setting::setValue('smtp.mailer', $data['mail_mailer'], 'smtp');
            Setting::setValue('smtp.host', $data['mail_host'] ?? '', 'smtp');
            Setting::setValue('smtp.port', $data['mail_port'] ?? 465, 'smtp', 'integer');
            Setting::setValue('smtp.username', $data['mail_username'] ?? '', 'smtp');
            if (! empty($data['mail_password'])) {
                Setting::setValue('smtp.password', $data['mail_password'], 'smtp', 'secret', true);
            }
            Setting::setValue('smtp.encryption', $data['mail_encryption'] ?? 'ssl', 'smtp');
            Setting::setValue('smtp.from_address', $data['mail_from_address'], 'smtp');
            Setting::setValue('smtp.from_name', $data['mail_from_name'], 'smtp');

            Setting::setValue('sms.active_provider', $data['sms_active_provider'], 'sms');
            if (! empty($data['vertext_api_key'])) {
                Setting::setValue('sms.vertext_api_key', $data['vertext_api_key'], 'sms', 'secret', true);
            }
            Setting::setValue('sms.vertext_base_url', rtrim((string) (($data['vertext_base_url'] ?? '') ?: 'https://api.vertext.co.ke/v1'), '/'), 'sms');
            Setting::setValue('sms.at_username', ($data['at_username'] ?? '') ?: 'sandbox', 'sms');
            if (! empty($data['at_api_key'])) {
                Setting::setValue('sms.at_api_key', $data['at_api_key'], 'sms', 'secret', true);
            }
            Setting::setValue('sms.at_sender_id', $data['at_sender_id'] ?? '', 'sms');

            // Update social callback URLs with chosen live domain
            foreach (['google', 'facebook', 'apple'] as $sp) {
                Setting::setValue("social.{$sp}_redirect_uri", "{$appUrl}/auth/{$sp}/callback", 'social_login');
            }

            // 7. Create / update Super Admin account (pre-verified)
            $admin = User::withTrashed()->updateOrCreate(
                ['email' => strtolower(trim($data['admin_email']))],
                [
                    'name' => $data['admin_name'],
                    'phone' => $data['admin_phone'],
                    'whatsapp_number' => preg_replace('/\D+/', '', $data['admin_phone']),
                    'password' => Hash::make($data['admin_password']),
                    'role' => 'admin',
                    'status' => 'active',
                    'is_verified' => true,
                    'is_banned' => false,
                    'kyc_status' => 'verified',
                    'county' => 'Nairobi',
                    'referral_code' => 'ADMIN'.strtoupper(Str::random(4)),
                    'email_verified_at' => now(),
                    'phone_verified_at' => now(),
                    'account_verified_at' => now(),
                    'verification_channel' => 'installer',
                    'deleted_at' => null,
                ]
            );

            // Create public/storage symlink if permitted
            try {
                if (! file_exists(public_path('storage'))) {
                    Artisan::call('storage:link');
                }
            } catch (Throwable) {
                // Shared host fallback handled safely
            }

            // 8. Lock installer permanently — future deploys auto-migrate without prompting DB!
            DeploymentUpgradeService::markInstalled([
                'app_url' => $appUrl,
                'admin_email' => $admin->email,
                'seed_profile' => $data['seed_profile'],
                'sms_provider' => $data['sms_active_provider'],
            ]);

            Auth::login($admin);
            $request->session()->regenerate();

            return redirect()->route('admin.dashboard')
                ->with('success', 'Installation completed! Future deployments will automatically run pending migrations and seeders without asking for database credentials.');
        } catch (Throwable $e) {
            return back()->withInput()->withErrors([
                'install' => 'Installation error: '.$e->getMessage(),
            ]);
        }
    }
}
