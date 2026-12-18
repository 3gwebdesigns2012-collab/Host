<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Remitova\RemitovaIspClient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class IspAdminBridgeController extends Controller
{
    public function __construct(private readonly RemitovaIspClient $isp) {}

    /** The platform administrator opens the independently deployed ISP operations console. */
    public function launch(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user && method_exists($user, 'isAdmin') && $user->isAdmin(), 403);
        return $this->issueHandoff($request, 'admin_console');
    }

    /** Existing ISP reseller members use their verified Remitova identity for a remote membership check. */
    public function launchReseller(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user, 401);
        abort_unless($user->email_verified_at !== null, 403,
            'Verify your Remitova email address before opening the reseller workspace.');
        return $this->issueHandoff($request, 'reseller_console');
    }

    private function issueHandoff(Request $request, string $purpose): Response
    {
        $user = $request->user();
        try {
            $handoff = $this->isp->createSsoTicket([
                'main_user_id' => (int) $user->id,
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'phone' => $user->phone ? (string) $user->phone : null,
                'role' => $purpose === 'admin_console' ? 'admin' : 'user',
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'purpose' => $purpose,
            ], 'remitova-sso-'.Str::uuid()->toString());
        } catch (Throwable $exception) {
            report($exception);
            // A bridge outage must degrade to an actionable admin notice, never an unhandled 500.
            return redirect()->route('admin.remitova.isp')->with('error',
                'The ISP workspace is temporarily unavailable. Please retry shortly.');
        }

        return response()->view('admin.remitova.isp-handoff', [
            'ticket' => $handoff['ticket'],
            'purpose' => $purpose,
            'consumeUrl' => $handoff['consume_url'],
        ])->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
