<?php

namespace App\Http\Controllers;

use App\Services\Remitova\HostingProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RemitovaAccountController extends Controller
{
    public function openServicePanel(Request $request, int $id, HostingProvisioner $provisioner): Response
    {
        $instance = DB::table('remitova_service_instances')->where('id', $id)->where('user_id', $request->user()->id)->where('tenant_id', function_exists('current_tenant_id') ? current_tenant_id() : 1)->first();
        abort_unless($instance, 404);
        abort_unless($instance->status === 'active' && $instance->server_id, 422, 'An active hosting service is required.');
        $server = DB::table('remitova_servers')->where('id', $instance->server_id)->where('status', 'active')
            ->where(function ($query) use ($instance) {
                $query->whereNull('tenant_id');
                if ($instance->tenant_id) $query->orWhere('tenant_id', $instance->tenant_id);
            })->first();
        abort_unless($server, 422, 'The hosting panel is currently unavailable.');

        try {
            $url = $provisioner->singleSignOn($server, $instance);
        } catch (\RuntimeException $exception) {
            return redirect()->back()->withErrors(['hosting_panel' => $exception->getMessage()]);
        }

        DB::table('remitova_audit_logs')->insert([
            'user_id' => $request->user()->id, 'tenant_id' => $instance->tenant_id,
            'action' => 'service.panel_sso_requested', 'subject_type' => 'service_instance',
            'subject_id' => $id, 'ip_address' => $request->ip(),
            'metadata' => json_encode(['server_id' => $server->id, 'module' => $server->module]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->away($url, 302, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function revealServiceCredentials(Request $request, int $id): Response
    {
        $instance = DB::table('remitova_service_instances')->where('id', $id)->where('user_id', $request->user()->id)->where('tenant_id', function_exists('current_tenant_id') ? current_tenant_id() : 1)->first();
        abort_unless($instance, 404);
        abort_if(! $instance->credential_ciphertext || $instance->credentials_viewed_at, 410, 'These one-time credentials have already been revealed. Contact support if you need a password reset.');
        try {
            $credentials = json_decode(Crypt::decryptString($instance->credential_ciphertext), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(410, 'These credentials are no longer available. Contact support for a reset.');
        }
        $revealed = DB::table('remitova_service_instances')->where('id', $id)
            ->where('user_id', $request->user()->id)
            ->where('tenant_id', function_exists('current_tenant_id') ? current_tenant_id() : 1)
            ->whereNull('credentials_viewed_at')->update([
                'credential_ciphertext' => null, 'credentials_viewed_at' => now(), 'updated_at' => now(),
            ]);
        abort_unless($revealed === 1, 410, 'These one-time credentials have already been revealed. Contact support if you need a password reset.');
        DB::table('remitova_audit_logs')->insert([
            'user_id' => $request->user()->id, 'tenant_id' => $instance->tenant_id, 'action' => 'service.credentials_revealed',
            'subject_type' => 'service_instance', 'subject_id' => $id, 'ip_address' => $request->ip(),
            'metadata' => json_encode(['username' => $credentials['username'] ?? null]), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return response()->view('remitova.credentials', ['credentials' => $credentials, 'instanceName' => $instance->name])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
