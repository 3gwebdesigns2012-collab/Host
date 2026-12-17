<?php
namespace App\Http\Controllers;

use App\Support\CustomDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomDomainController extends Controller
{
    /**
     * Marker a domain has to answer with over HTTPS before the platform calls it live. The answer is bound to the
     * Host it was requested on, so a certificate that merely exists for another name cannot make a domain "live".
     */
    public function probe(Request $request)
    {
        return response()->json(['platform' => 'remitova', 'host' => CustomDomain::normalizeHost($request->getHost())], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * ACME HTTP-01 challenge for an add-on domain: the certificate client stores the answer through
     * POST /api/internal/acme/challenges, the certificate authority fetches it here.
     */
    public function acmeChallenge(string $token)
    {
        $row = DB::table('acme_challenges')->where('token', $token)
            ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first(['domain', 'key_authorization']);
        abort_unless($row, 404);
        // Only while the domain is still a verified add-on domain: never answer for a name nobody proved they own.
        abort_unless(DB::table('custom_domains')->where('domain', $row->domain)->whereNotNull('verified_at')->whereNull('suspended_at')->exists(), 404);
        return response((string) $row->key_authorization, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
