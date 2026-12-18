<?php
namespace App\Services\Auth;

use App\Services\Auth\Social\AppleProvider;
use App\Services\Auth\Social\FacebookProvider;
use App\Services\Auth\Social\GoogleProvider;
use App\Services\Auth\Social\SocialAuthException;
use App\Services\Auth\Social\SocialIdentity;
use App\Services\Auth\Social\SocialProvider;
use App\Services\Platform\FeatureService;
use App\Services\Platform\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Social sign-in for the reseller console: Google, Facebook and Apple.
 *
 * The administrator stores each provider's keys (encrypted) and switches it on; the sign-in page then offers a
 * button per provider. The browser is sent to the provider, comes back to the callback route, and the platform
 * exchanges the code for a verified identity before deciding what to do:
 *
 *   - the provider account is already connected to a user            -> that user signs in
 *   - the provider verified an e-mail address that is already a user  -> the account is connected, that user signs in
 *   - the e-mail belongs to a user but the provider did not verify it -> nothing is connected; the person is told to
 *                                                                       sign in and connect the provider themselves
 *   - the e-mail belongs to nobody                                    -> a reseller account is created (if allowed)
 *
 * An identity is keyed on the provider's own account id. A bearer token never travels in a URL: the callback hands
 * the browser a single-use ticket which the sign-in page exchanges for the session.
 */
final class SocialLoginService
{
    private const STATE_MINUTES = 10;
    private const TICKET_MINUTES = 5;

    /** @return array<string,SocialProvider> */
    public static function registry(): array
    {
        return ['google' => new GoogleProvider(), 'facebook' => new FacebookProvider(), 'apple' => new AppleProvider()];
    }

    /** The URL the provider must redirect back to; it is what the administrator registers with the provider. */
    public function callbackUrl(string $provider): string
    {
        return rtrim((string)config('app.url'), '/').'/api/auth/social/'.$provider.'/callback';
    }

    // ------------------------------------------------------------------------------------------- administrator

    /**
     * Every provider with its fields, stored state and callback URL, for the administrator console. Secret values
     * are never returned: a field carries `stored` instead.
     *
     * @return array{providers:list<array<string,mixed>>}
     */
    public function describe(): array
    {
        try {
            $rows = DB::table('social_providers')->get()->keyBy('provider');
        } catch (Throwable) {
            $rows = collect();   // the table is not there yet (a release that has not migrated): show every provider as unconfigured
        }
        $providers = [];
        foreach (self::registry() as $key => $driver) {
            $row = $rows->get($key);
            $secrets = $row ? $this->secrets($row->secrets) : [];
            $options = $row ? (json_decode((string)$row->options, true) ?: []) : [];
            $fields = [];
            $configured = true;
            foreach ($driver->fields() as $field) {
                $value = $field['key'] === 'client_id' ? (string)($row->client_id ?? '') : (string)($options[$field['key']] ?? '');
                $stored = $field['secret'] && trim((string)($secrets[$field['key']] ?? '')) !== '';
                if ($field['secret'] ? ! $stored : trim($value) === '') { $configured = false; }
                $fields[] = $field + ['value' => $field['secret'] ? '' : $value, 'stored' => $stored];
            }
            $providers[] = [
                'key' => $key,
                'label' => $driver->label(),
                'enabled' => (bool)($row->enabled ?? false),
                'allow_registration' => (bool)($row->allow_registration ?? true),
                'configured' => $configured,
                'callback_url' => $this->callbackUrl($key),
                'setup' => $driver->setup(),
                'fields' => $fields,
            ];
        }
        return ['providers' => $providers];
    }

    /**
     * Save one provider. A secret left empty keeps the stored one; `clear_secrets` removes it.
     *
     * @param array<string,mixed> $input
     * @return array{providers:list<array<string,mixed>>}
     * @throws SocialAuthException for an unknown provider
     */
    public function save(string $provider, array $input, ?int $actorId = null): array
    {
        $driver = self::registry()[$provider] ?? throw new SocialAuthException('Unknown provider.');
        $row = DB::table('social_providers')->where('provider', $provider)->first();
        $secrets = $row ? $this->secrets($row->secrets) : [];
        $options = $row ? (json_decode((string)$row->options, true) ?: []) : [];
        $clientId = array_key_exists('client_id', $input) ? trim((string)$input['client_id']) : (string)($row->client_id ?? '');
        $changed = [];
        foreach ($driver->fields() as $field) {
            $key = $field['key'];
            if ($key === 'client_id' || ! array_key_exists($key, $input)) { continue; }
            $value = trim((string)$input[$key]);
            if (! $field['secret']) { $options[$key] = $value; continue; }
            if ($value !== '') { $secrets[$key] = $key === 'private_key' ? AppleProvider::privateKey($value) : $value; $changed[] = $key; }
            elseif (! empty($input['clear_secrets'])) { unset($secrets[$key]); $changed[] = $key; }
        }
        $now = now();
        $values = [
            'enabled' => (bool)($input['enabled'] ?? false),
            'allow_registration' => (bool)($input['allow_registration'] ?? true),
            'client_id' => $clientId !== '' ? $clientId : null,
            'secrets' => $secrets !== [] ? Crypt::encryptString((string)json_encode($secrets, JSON_UNESCAPED_SLASHES)) : null,
            'options' => json_encode($options, JSON_UNESCAPED_SLASHES),
            'updated_by' => $actorId,
            'updated_at' => $now,
        ];
        if ($row) {
            DB::table('social_providers')->where('id', $row->id)->update($values);
        } else {
            DB::table('social_providers')->insert($values + ['provider' => $provider, 'created_at' => $now]);
        }
        // The audit trail records which keys were touched, never their values.
        $this->audit('platform.social_login_updated', $actorId, ['provider' => $provider, 'enabled' => $values['enabled'], 'secrets_changed' => $changed]);
        return $this->describe();
    }

    // ------------------------------------------------------------------------------------------- public sign-in

    /**
     * The providers the sign-in page may offer: switched on and fully configured.
     *
     * @return list<array{key:string,label:string,url:string}>
     */
    public function available(): array
    {
        $available = [];
        try {
            foreach (self::registry() as $key => $driver) {
                if ($this->config($key) !== null) { $available[] = ['key' => $key, 'label' => $driver->label(), 'url' => '/api/auth/social/'.$key.'/redirect']; }
            }
        } catch (Throwable $e) {
            // The sign-in page must never break. No table yet (a release that has not migrated) means no provider is offered.
            Log::debug('social_login_unavailable', ['error' => $e->getMessage()]);
        }
        return $available;
    }

    /**
     * Begin a sign-in (or, with $linkUserId, connect a provider to a signed-in user) and return the provider's URL.
     *
     * @throws SocialAuthException when the provider is unknown, switched off or not fully configured.
     */
    public function start(Request $request, string $provider, ?int $linkUserId = null): string
    {
        $driver = self::registry()[$provider] ?? null;
        $config = $driver ? $this->config($provider) : null;
        if ($driver === null || $config === null) { throw new SocialAuthException('This sign-in method is not available.'); }
        $state = Str::random(40);
        $verifier = Str::random(64);
        // Apple echoes the nonce it is given in the identity token, so the value sent is the hash of a secret.
        $nonce = hash('sha256', Str::random(32));
        $this->prune();
        DB::table('social_auth_states')->insert([
            'token_hash' => hash('sha256', $state),
            'kind' => 'state',
            'provider' => $provider,
            'nonce' => $nonce,
            'return_to' => $this->safeReturnTo($request->query('return_to')),
            'user_id' => $linkUserId,
            'payload' => json_encode(['code_verifier' => $verifier]),
            'ip_address' => $request->ip(),
            'expires_at' => now()->addMinutes(self::STATE_MINUTES),
            'created_at' => now(),
        ]);
        return $driver->authorizeUrl($config, ['state' => $state, 'nonce' => $nonce, 'code_verifier' => $verifier], $this->callbackUrl($provider));
    }

    /**
     * Handle the provider's callback and return the path the browser is sent to next: the sign-in page with a
     * reason when it did not work, the security page when a provider was connected, or the page that exchanges the
     * single-use ticket for a session.
     */
    public function complete(Request $request, string $provider): string
    {
        $driver = self::registry()[$provider] ?? null;
        $config = $driver ? $this->config($provider) : null;
        if ($driver === null || $config === null) { return $this->loginUrl('unavailable'); }
        $callback = $request->all();   // query string, plus the form Apple posts
        $error = (string)($callback['error'] ?? '');
        if ($error !== '') { return $this->loginUrl($error === 'access_denied' ? 'cancelled' : 'failed'); }
        $state = (string)($callback['state'] ?? '');
        if ($state === '' || (string)($callback['code'] ?? '') === '') { return $this->loginUrl('failed'); }
        $row = $this->consume('state', $state);
        if ($row === null || $row->provider !== $provider) { return $this->loginUrl('expired'); }
        $payload = json_decode((string)$row->payload, true) ?: [];
        $flow = ['state' => $state, 'nonce' => (string)$row->nonce, 'code_verifier' => (string)($payload['code_verifier'] ?? '')];
        try {
            $identity = $driver->identity($config, $callback, $flow, $this->callbackUrl($provider));
        } catch (Throwable $e) {
            Log::warning('social_login_exchange_failed', ['provider' => $provider, 'error' => $e->getMessage()]);
            return $this->loginUrl('failed');
        }
        try {
            return $row->user_id ? $this->connect((int)$row->user_id, $identity) : $this->resolve($request, $config, $identity, (string)$row->return_to);
        } catch (Throwable $e) {
            Log::error('social_login_resolve_failed', ['provider' => $provider, 'error' => $e->getMessage()]);
            return $this->loginUrl('failed');
        }
    }

    /**
     * Exchange the single-use login ticket for a console session.
     *
     * @return array{0:int,1:array<string,mixed>} HTTP status and JSON body
     */
    public function finish(Request $request, string $ticket): array
    {
        $row = $this->consume('login', $ticket);
        if ($row === null) { return [422, ['message' => 'This sign-in has expired or has already been used. Please sign in again.']]; }
        $user = DB::table('users')->where('id', $row->user_id)->first();
        if ($user === null) { return [422, ['message' => 'This sign-in has expired or has already been used. Please sign in again.']]; }
        if (FeatureService::isIpBanned($request->ip())) { return [403, ['message' => 'This network is not allowed to sign in.']]; }
        if ($user->role === 'main_admin') { return [403, ['message' => 'Platform administrators must use the administrator sign-in page.', 'admin_login' => true]]; }
        if (! FeatureService::ipWhitelistAllows((int)$user->id, $request->ip())) {
            return [403, ['message' => 'Sign-in from this network is not allowed: your workspace restricts console access to approved IP addresses.', 'ip_not_allowed' => true]];
        }
        FeatureService::clearFailures((string)$user->email, $request->ip());
        [$status, $body] = app(LoginSessionService::class)->issue($request, $user, 'social');
        if ($status === 200 && empty($body['two_factor_enrolment_required']) && $row->return_to) { $body['redirect'] = (string)$row->return_to; }
        $this->audit('auth.social_login', (int)$user->id, ['provider' => $row->provider]);
        return [$status, $body];
    }

    // ------------------------------------------------------------------------------------------- connected accounts

    /** The URL a signed-in user is sent to in order to connect a provider to their own account. */
    public function linkIntent(Request $request, int $userId, string $provider): string
    {
        return $this->start($request, $provider, $userId);
    }

    /** @return array{connections:list<array<string,mixed>>,available:list<array{key:string,label:string}>} */
    public function connections(int $userId): array
    {
        $registry = self::registry();
        $rows = DB::table('social_identities')->where('user_id', $userId)->orderBy('provider')->get(['id', 'provider', 'email', 'display_name', 'created_at', 'last_login_at']);
        $connections = [];
        foreach ($rows as $row) {
            $connections[] = [
                'id' => (int)$row->id,
                'provider' => (string)$row->provider,
                'label' => isset($registry[$row->provider]) ? $registry[$row->provider]->label() : ucfirst((string)$row->provider),
                'email' => $row->email,
                'name' => $row->display_name,
                'linked_at' => $row->created_at,
                'last_login_at' => $row->last_login_at,
            ];
        }
        $available = [];
        foreach ($this->available() as $provider) { $available[] = ['key' => $provider['key'], 'label' => $provider['label']]; }
        return ['connections' => $connections, 'available' => $available];
    }

    /** Remove one connection that belongs to the user. */
    public function disconnect(int $userId, int $identityId): bool
    {
        $provider = DB::table('social_identities')->where('id', $identityId)->where('user_id', $userId)->value('provider');
        if ($provider === null) { return false; }
        DB::table('social_identities')->where('id', $identityId)->where('user_id', $userId)->delete();
        $this->audit('auth.social_disconnected', $userId, ['provider' => $provider]);
        return true;
    }

    // ------------------------------------------------------------------------------------------- internals

    /**
     * The stored, decrypted configuration of a provider, or null when it is switched off or a field is missing:
     * a half-configured provider must never start a sign-in.
     *
     * @return array{client_id:string,allow_registration:bool,secrets:array<string,string>,options:array<string,string>}|null
     */
    private function config(string $provider): ?array
    {
        $driver = self::registry()[$provider] ?? null;
        if ($driver === null) { return null; }
        try {
            $row = DB::table('social_providers')->where('provider', $provider)->first();
        } catch (Throwable) {
            return null;
        }
        if ($row === null || ! $row->enabled) { return null; }
        $secrets = $this->secrets($row->secrets);
        $options = json_decode((string)$row->options, true) ?: [];
        foreach ($driver->fields() as $field) {
            $value = $field['key'] === 'client_id' ? (string)$row->client_id : ($field['secret'] ? (string)($secrets[$field['key']] ?? '') : (string)($options[$field['key']] ?? ''));
            if (trim($value) === '') { return null; }
        }
        return ['client_id' => (string)$row->client_id, 'allow_registration' => (bool)$row->allow_registration, 'secrets' => $secrets, 'options' => $options];
    }

    /** @return array<string,string> */
    private function secrets(?string $stored): array
    {
        if (! is_string($stored) || $stored === '') { return []; }
        try {
            $json = json_decode(Crypt::decryptString($stored), true);
        } catch (Throwable $e) {
            // A key that cannot be decrypted (APP_KEY changed) is treated as "not configured" and logged, never guessed.
            Log::error('social_provider_secrets_unreadable', ['error' => $e->getMessage()]);
            return [];
        }
        return is_array($json) ? $json : [];
    }

    /**
     * Decide what a verified identity means: an existing connection, an account with the same verified e-mail, or
     * a new reseller account.
     *
     * @param array{client_id:string,allow_registration:bool,secrets:array<string,string>,options:array<string,string>} $config
     */
    private function resolve(Request $request, array $config, SocialIdentity $identity, ?string $returnTo): string
    {
        $existing = DB::table('social_identities')->where('provider', $identity->provider)->where('provider_user_id', $identity->subject)->first();
        if ($existing !== null) {
            $user = DB::table('users')->where('id', $existing->user_id)->first();
            if ($user !== null) {
                if ($user->role === 'main_admin') { return $this->loginUrl('admin'); }
                $this->touch((int)$existing->id, $identity);
                return $this->ticket($request, $user, $identity->provider, $returnTo);
            }
        }
        if ($identity->email === null) { return $this->loginUrl('no_email'); }
        $user = DB::table('users')->where('email', $identity->email)->first();
        if ($user !== null) {
            if ($user->role === 'main_admin') { return $this->loginUrl('admin'); }
            // An e-mail the provider has not verified proves nothing: connecting it to somebody's account would let
            // anyone who registered it at the provider take that account over.
            if (! $identity->emailVerified) { return $this->loginUrl('exists'); }
            $this->attach((int)$user->id, $identity);
            $this->audit('auth.social_linked', (int)$user->id, ['provider' => $identity->provider, 'how' => 'verified_email']);
            return $this->ticket($request, $user, $identity->provider, $returnTo);
        }
        if (! $config['allow_registration']) { return $this->loginUrl('registration_closed'); }
        return $this->ticket($request, DB::table('users')->where('id', $this->createAccount($identity))->first(), $identity->provider, $returnTo);
    }

    /** Connect a provider to the signed-in user who started the flow. */
    private function connect(int $userId, SocialIdentity $identity): string
    {
        $user = DB::table('users')->where('id', $userId)->first();
        if ($user === null || $user->role === 'main_admin') { return '/security?social_error=admin'; }
        $existing = DB::table('social_identities')->where('provider', $identity->provider)->where('provider_user_id', $identity->subject)->first();
        if ($existing !== null) {
            return (int)$existing->user_id === $userId ? '/security?social_linked='.$identity->provider : '/security?social_error=other_account';
        }
        $this->attach($userId, $identity);
        $this->audit('auth.social_linked', $userId, ['provider' => $identity->provider, 'how' => 'signed_in']);
        return '/security?social_linked='.$identity->provider;
    }

    private function createAccount(SocialIdentity $identity): int
    {
        $now = now();
        $trialDays = PlatformSettings::trialDays();
        $name = $identity->name ?: Str::before((string)$identity->email, '@');
        $userId = DB::transaction(function () use ($identity, $name, $now, $trialDays): int {
            // No usable password exists until the person sets one through "Forgot password?".
            $id = (int)DB::table('users')->insertGetId([
                'name' => $name,
                'email' => $identity->email,
                'phone' => null,
                'role' => 'reseller',
                'password' => Hash::make(Str::random(48)),
                'verified_at' => $now,
                'email_verified_at' => $identity->emailVerified ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $resellerId = (int)DB::table('resellers')->insertGetId([
                'name' => $name,
                'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
                'status' => 'trial',
                'subscription_ends_at' => $trialDays > 0 ? $now->copy()->addDays($trialDays) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('reseller_members')->insert(['reseller_id' => $resellerId, 'user_id' => $id, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
            $this->attach($id, $identity);
            return $id;
        });
        $this->audit('auth.social_account_created', $userId, ['provider' => $identity->provider, 'email_verified' => $identity->emailVerified]);
        return $userId;
    }

    private function attach(int $userId, SocialIdentity $identity): void
    {
        DB::table('social_identities')->insert([
            'user_id' => $userId,
            'provider' => $identity->provider,
            'provider_user_id' => $identity->subject,
            'email' => $identity->email,
            'email_verified' => $identity->emailVerified,
            'display_name' => $identity->name,
            'avatar_url' => $identity->avatar,
            'profile' => $this->json($identity->profile),
            'last_login_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function touch(int $identityId, SocialIdentity $identity): void
    {
        DB::table('social_identities')->where('id', $identityId)->update([
            'email' => $identity->email,
            'email_verified' => $identity->emailVerified,
            'display_name' => $identity->name,
            'avatar_url' => $identity->avatar,
            'profile' => $this->json($identity->profile),
            'last_login_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A single-use login ticket for the browser to exchange; the bearer token itself never appears in a URL. */
    private function ticket(Request $request, object $user, string $provider, ?string $returnTo): string
    {
        $ticket = Str::random(48);
        DB::table('social_auth_states')->insert([
            'token_hash' => hash('sha256', $ticket),
            'kind' => 'login',
            'provider' => $provider,
            'return_to' => $returnTo,
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
            'expires_at' => now()->addMinutes(self::TICKET_MINUTES),
            'created_at' => now(),
        ]);
        return '/auth/social/finish?ticket='.$ticket;
    }

    /**
     * Spend a hand-off: exactly one caller can consume a state or a ticket, and only before it expires.
     *
     * @return object|null the row, or null when it is unknown, already used or expired
     */
    private function consume(string $kind, string $token): ?object
    {
        if ($token === '') { return null; }
        $hash = hash('sha256', $token);
        $spent = DB::table('social_auth_states')->where('token_hash', $hash)->where('kind', $kind)->whereNull('consumed_at')->where('expires_at', '>', now())->update(['consumed_at' => now()]);
        return $spent === 1 ? DB::table('social_auth_states')->where('token_hash', $hash)->first() : null;
    }

    private function prune(): void
    {
        try { DB::table('social_auth_states')->where('expires_at', '<', now())->delete(); } catch (Throwable) {}
    }

    /** Only a path on this site may be returned to after a sign-in. */
    private function safeReturnTo(mixed $path): ?string
    {
        $path = trim((string)$path);
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) { return null; }
        if (preg_match('#^/(login|register|verify|logout|auth/social|admin/login|mfa)(/|\?|$)#', $path) === 1) { return null; }
        return mb_substr($path, 0, 500);
    }

    private function loginUrl(string $reason): string
    {
        return '/login?social_error='.$reason;
    }

    /** @param array<string,mixed> $metadata */
    private function audit(string $event, ?int $userId, array $metadata): void
    {
        try {
            DB::table('audit_events')->insert(['actor_id' => $userId, 'event' => $event, 'subject_type' => 'user', 'subject_id' => (string)$userId, 'metadata' => $this->json($metadata), 'ip_address' => request()->ip(), 'created_at' => now()]);
        } catch (Throwable) {}
    }

    /** @param array<string,mixed> $value */
    private function json(array $value): ?string
    {
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return $json === false ? null : $json;
    }
}
