<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\CustomDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * TLS helpers for add-on domains, for the machine that terminates HTTPS (Caddy with on-demand TLS, an acme.sh or
 * certbot hook, the host's AutoSSL). Every call needs the shared secret from CUSTOM_DOMAIN_TLS_SECRET; with no
 * secret configured the endpoints stay switched off.
 */
final class CustomDomainTlsController extends Controller
{
    private function authorize(Request $request): void
    {
        $secret = (string) config('custom_domains.tls_secret', '');
        abort_if($secret === '', 404);
        $given = (string) ($request->header('X-Netbill-Tls-Secret') ?: $request->bearerToken());
        abort_unless($given !== '' && hash_equals($secret, $given), 403, 'Invalid TLS helper secret.');
    }

    /** On-demand TLS ask endpoint: may a certificate be issued for this domain? */
    public function allowed(Request $request)
    {
        $this->authorize($request);
        $domain = CustomDomain::normalizeHost((string) $request->query('domain'));
        $tenant = $domain !== '' ? CustomDomain::resolve($domain) : null;
        abort_unless($tenant !== null, 404, 'Not a live add-on domain of this platform.');
        return response()->json(['allowed' => true, 'domain' => $domain, 'reseller_id' => (int) $tenant['reseller']['id']]);
    }

    /** Store the answer to an ACME HTTP-01 challenge. Only for a domain a reseller has already verified. */
    public function storeChallenge(Request $request)
    {
        $this->authorize($request);
        $d = $request->validate([
            'domain' => ['required', 'string', 'max:190', 'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.[a-z0-9-]{1,63})+$/i'],
            'token' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9_-]+$/'],
            'key_authorization' => ['required', 'string', 'max:500', 'regex:/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)?$/'],
            'expires_in_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'],
        ]);
        $domain = CustomDomain::normalizeHost($d['domain']);
        abort_unless(DB::table('custom_domains')->where('domain', $domain)->whereNotNull('verified_at')->whereNull('suspended_at')->exists(), 422, 'The domain must be a verified add-on domain of this platform.');
        DB::table('acme_challenges')->updateOrInsert(['token' => $d['token']], [
            'domain' => $domain, 'key_authorization' => $d['key_authorization'],
            'expires_at' => now()->addMinutes((int) ($d['expires_in_minutes'] ?? 10080)), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['stored' => true, 'domain' => $domain, 'token' => $d['token'], 'url' => 'http://'.$domain.'/.well-known/acme-challenge/'.$d['token']], 201);
    }

    public function destroyChallenge(Request $request, string $token)
    {
        $this->authorize($request);
        return response()->json(['deleted' => DB::table('acme_challenges')->where('token', $token)->delete() > 0]);
    }
}
