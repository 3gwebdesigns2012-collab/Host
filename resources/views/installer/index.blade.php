{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Remitova Setup Wizard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body{font-family:'Plus Jakarta Sans',Inter,sans-serif;} [x-cloak]{display:none!important;}</style>
</head>
<body class="bg-[#0b1325] text-slate-900 min-h-screen py-10 px-4">
    <div class="max-w-4xl mx-auto" x-data="{
        dbStatus: '',
        dbOk: false,
        smtpStatus: '',
        testingDb: false,
        testingSmtp: false,
        installing: false,
        smsProvider: '{{ old('sms_provider', 'vertext') }}',
        async testDb() {
            this.testingDb = true; this.dbStatus = 'Testing MySQL connection...';
            const f = document.getElementById('installerForm');
            const body = {
                db_host: f.db_host.value, db_port: f.db_port.value,
                db_database: f.db_database.value, db_username: f.db_username.value, db_password: f.db_password.value
            };
            try {
                const res = await fetch('{{ route('installer.test-db') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
                    body: JSON.stringify(body)
                });
                const data = await res.json();
                this.dbOk = !!(data.ok || data.success);
                this.dbStatus = data.message || (this.dbOk ? 'Connected!' : 'Connection failed.');
            } catch (e) {
                this.dbOk = false; this.dbStatus = 'Network error while testing database.';
            } finally { this.testingDb = false; }
        },
        async testSmtp() {
            this.testingSmtp = true; this.smtpStatus = 'Testing SMTP server socket...';
            const f = document.getElementById('installerForm');
            try {
                const res = await fetch('{{ route('installer.test-smtp') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
                    body: JSON.stringify({ mail_host: f.mail_host.value, mail_port: f.mail_port.value })
                });
                const data = await res.json();
                this.smtpStatus = data.message || 'Done.';
            } catch (e) { this.smtpStatus = 'Unable to test SMTP.'; }
            finally { this.testingSmtp = false; }
        }
    }">
        <div class="text-center text-white mb-8">
            <div class="inline-flex items-center gap-2 bg-emerald-500/20 border border-emerald-400/40 text-emerald-300 text-xs font-bold px-3.5 py-1 rounded-full mb-3">
                🇰🇪 Hostinger Laravel + MySQL One-Time Installer
            </div>
            <div class="mb-3">@include('partials.logo', ['variant' => 'dark'])</div>
            <h1 class="text-3xl font-extrabold tracking-tight">Remitova Digital Services Platform</h1>
            <p class="text-slate-300 text-sm mt-2 max-w-xl mx-auto">
                Configure your MySQL database, Super Admin account, domain URL, email SMTP, and SMS provider API keys once. Future deployments automatically migrate and seed without ever prompting again.
            </p>
        </div>

        <!-- Server Requirements Checklist -->
        <div class="bg-white/5 border border-slate-700 rounded-2xl p-4 mb-6 text-xs text-slate-200 grid grid-cols-2 sm:grid-cols-4 gap-2">
            @foreach($requirements as $label => $passed)
                <div class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg {{ $passed ? 'bg-emerald-950/60 text-emerald-300 border border-emerald-700/40' : 'bg-red-950/60 text-red-300 border border-red-700/40' }}">
                    <span>{{ $passed ? '✓' : '✗' }}</span>
                    <span class="truncate font-semibold">{{ $label }}</span>
                </div>
            @endforeach
        </div>

        @if(session('error'))
            <div class="mb-5 bg-red-100 border border-red-300 text-red-900 rounded-xl px-4 py-3 text-sm font-semibold">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-5 bg-red-100 border border-red-300 text-red-900 rounded-xl px-4 py-3 text-sm">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
                </ul>
            </div>
        @endif

        <form id="installerForm" method="POST" action="{{ route('installer.run') }}" @submit="installing = true" class="bg-white rounded-2xl shadow-2xl overflow-hidden">
            @csrf
            <div class="h-1.5 w-full" style="background:linear-gradient(90deg,#000 0%,#000 28%,#dc2626 28%,#dc2626 60%,#15803d 60%,#15803d 100%)"></div>

            <div class="p-6 sm:p-8 space-y-8">
                <!-- 1. Site & Domain -->
                <section>
                    <h2 class="text-base font-extrabold text-slate-900 mb-3 flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-red-600 text-white text-xs flex items-center justify-center">1</span> Site &amp; Domain Details</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Site Name *</label>
                            <input type="text" name="app_name" value="{{ old('app_name', 'Remitova') }}" required class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Site URL / Domain *</label>
                            <input type="url" name="app_url" value="{{ old('app_url', $detectedUrl ?? url('/')) }}" required placeholder="{{ url('/') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                    </div>
                </section>

                <!-- 2. MySQL Database -->
                <section class="pt-6 border-t border-slate-200">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <h2 class="text-base font-extrabold text-slate-900 flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-red-600 text-white text-xs flex items-center justify-center">2</span> Hostinger MySQL Database</h2>
                        <button type="button" @click="testDb()" :disabled="testingDb" class="text-xs font-bold px-3 py-1.5 rounded-lg bg-slate-900 text-white hover:bg-slate-700">
                            <span x-text="testingDb ? 'Testing...' : 'Test DB Connection'"></span>
                        </button>
                    </div>
                    <p x-show="dbStatus" x-cloak class="mb-3 text-xs font-bold px-3 py-2 rounded-lg" :class="dbOk ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200'" x-text="dbStatus"></p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                        <div class="sm:col-span-2">
                            <label class="block font-semibold text-slate-700 mb-1">MySQL Host *</label>
                            <input type="text" name="db_host" value="{{ old('db_host', '127.0.0.1') }}" required class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Port *</label>
                            <input type="number" name="db_port" value="{{ old('db_port', 3306) }}" required class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Database Name *</label>
                            <input type="text" name="db_database" value="{{ old('db_database') }}" required placeholder="u123456789_kad" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Database Username *</label>
                            <input type="text" name="db_username" value="{{ old('db_username') }}" required placeholder="u123456789_admin" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Database Password</label>
                            <input type="password" name="db_password" value="{{ old('db_password') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                    </div>
                </section>

                <!-- 3. Super Admin Account -->
                <section class="pt-6 border-t border-slate-200">
                    <h2 class="text-base font-extrabold text-slate-900 mb-3 flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-red-600 text-white text-xs flex items-center justify-center">3</span> Super Admin Account</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Admin Full Name *</label>
                            <input type="text" name="admin_name" value="{{ old('admin_name', 'Remitova Administrator') }}" required class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Admin Email *</label>
                            <input type="email" name="admin_email" value="{{ old('admin_email', 'admin@yourdomain.com') }}" required class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Admin Phone (Kenya) *</label>
                            <input type="text" name="admin_phone" value="{{ old('admin_phone') }}" placeholder="+254 7XX XXX XXX" required class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Initial Seed Dataset</label>
                            <select name="seed_profile" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                                <option value="quick" selected>Quick Launch (core settings, service catalog and workspace setup)</option>
                                <option value="full">Full Business Seed (service packages, support content, technology partner profiles and regional data)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Admin Password (min 8) *</label>
                            <input type="password" name="admin_password" required minlength="8" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Confirm Password *</label>
                            <input type="password" name="admin_password_confirmation" required minlength="8" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                    </div>
                </section>

                <!-- 4. Email SMTP -->
                <section class="pt-6 border-t border-slate-200">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <h2 class="text-base font-extrabold text-slate-900 flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-red-600 text-white text-xs flex items-center justify-center">4</span> Email SMTP Settings (for OTP &amp; Lead Alerts)</h2>
                        <button type="button" @click="testSmtp()" :disabled="testingSmtp" class="text-xs font-bold px-3 py-1.5 rounded-lg bg-slate-100 text-slate-800 border border-slate-300 hover:bg-slate-200">Test SMTP Socket</button>
                    </div>
                    <p x-show="smtpStatus" x-cloak class="mb-3 text-xs font-semibold px-3 py-2 rounded-lg bg-slate-100 text-slate-700" x-text="smtpStatus"></p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Mailer</label>
                            <select name="mail_mailer" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                                <option value="smtp" selected>SMTP (Hostinger / Mailgun / Brevo)</option>
                                <option value="log">Log (Local testing)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">SMTP Host</label>
                            <input type="text" name="mail_host" value="{{ old('mail_host', 'smtp.hostinger.com') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">SMTP Port</label>
                            <input type="number" name="mail_port" value="{{ old('mail_port', 465) }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">SMTP Username</label>
                            <input type="text" name="mail_username" value="{{ old('mail_username') }}" placeholder="noreply@yourdomain.com" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">SMTP Password</label>
                            <input type="password" name="mail_password" value="{{ old('mail_password') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Encryption</label>
                            <select name="mail_encryption" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                                <option value="ssl" selected>SSL (465 — Hostinger default)</option>
                                <option value="tls">TLS (587)</option>
                                <option value="none">None</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-semibold text-slate-700 mb-1">From Email Address</label>
                            <input type="email" name="mail_from_address" value="{{ old('mail_from_address', 'noreply@yourdomain.com') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">From Name</label>
                            <input type="text" name="mail_from_name" value="{{ old('mail_from_name', 'Remitova') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                    </div>
                </section>

                <!-- 5. SMS Provider API Keys -->
                <section class="pt-6 border-t border-slate-200">
                    <h2 class="text-base font-extrabold text-slate-900 mb-3 flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-red-600 text-white text-xs flex items-center justify-center">5</span> SMS Provider API Keys (Saved Encrypted in DB)</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm mb-4">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Active SMS Sender *</label>
                            <select name="sms_active_provider" x-model="smsProvider" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                                <option value="vertext">Vertext SMS Kenya (https://api.vertext.co.ke)</option>
                                <option value="africastalking">Africa's Talking Kenya</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Vertext Base URL</label>
                            <input type="url" name="vertext_base_url" value="{{ old('vertext_base_url', 'https://api.vertext.co.ke') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-semibold text-slate-700 mb-1">Vertext API Key (<code>X-API-Key</code> header)</label>
                            <input type="password" name="vertext_api_key" value="{{ old('vertext_api_key') }}" placeholder="Enter your Vertext API key (editable later in Admin → SMS Center)" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Africa's Talking Username</label>
                            <input type="text" name="at_username" value="{{ old('at_username', 'sandbox') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Africa's Talking API Key</label>
                            <input type="password" name="at_api_key" value="{{ old('at_api_key') }}" placeholder="Optional" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Africa's Talking Sender ID</label>
                            <input type="text" name="at_sender_id" value="{{ old('at_sender_id', 'KENYAAUTO') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                        </div>
                    </div>
                    <p class="text-xs text-slate-500">All keys are encrypted using Laravel's <code>Crypt</code> inside the MySQL <code>settings</code> table and can be updated anytime in Admin → Settings or Admin → SMS Center.</p>
                </section>

                <div class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <p class="text-xs text-slate-500">Once installed, <code>storage/installed.lock</code> locks this wizard permanently.</p>
                    <button type="submit" :disabled="installing" class="w-full sm:w-auto bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold px-8 py-3.5 rounded-xl shadow-lg transition">
                        <span x-text="installing ? 'Installing, Migrating & Seeding...' : 'Install Remitova Now →'"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</body>
</html>
