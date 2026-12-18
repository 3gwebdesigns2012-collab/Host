<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class MainAdminSsoController extends Controller
{
    public function consume(Request $request): Response
    {
        $data = $request->validate(['ticket' => ['required', 'string', 'size:64', 'regex:/^[A-Za-z0-9]+$/']]);
        $ticketHash = hash('sha256', $data['ticket']);

        [$ispUserId, $purpose] = DB::transaction(function () use ($ticketHash, $request): array {
            $ticket = DB::table('main_sso_tickets')->where('ticket_hash', $ticketHash)->lockForUpdate()->first();
            abort_unless($ticket && in_array($ticket->purpose, ['admin_console', 'reseller_console'], true)
                && $ticket->consumed_at === null && now()->lt($ticket->expires_at), 403,
                'This sign-in handoff is expired or has already been used. Return to Remitova and try again.');

            // Identity claims are captured by the authenticated internal API at ticket creation.
            // The ISP application never reads the Remitova database or accepts browser-supplied claims.
            abort_unless($ticket->main_name !== '' && filter_var($ticket->main_email, FILTER_VALIDATE_EMAIL)
                && in_array((string) $ticket->main_role, ['user', 'admin', 'main_admin'], true), 403,
                'The Remitova identity snapshot for this handoff is incomplete.');
            $mainUser = (object) [
                'id' => (int) $ticket->main_user_id,
                'name' => (string) $ticket->main_name,
                'email' => strtolower((string) $ticket->main_email),
                'phone' => $ticket->main_phone,
                'role' => (string) $ticket->main_role,
                'email_verified_at' => $ticket->main_email_verified_at,
            ];
            $purpose = (string) $ticket->purpose;

            if ($purpose === 'admin_console') {
                abort_unless(in_array((string) $mainUser->role, ['admin', 'main_admin'], true), 403,
                    'Only a main Remitova administrator can open ISP controls.');
                $ispUserId = $this->adminUser((object) $mainUser);
            } else {
                abort_unless($mainUser->email_verified_at !== null, 403,
                    'Verify your Remitova email address before opening the reseller workspace.');
                $email = strtolower((string) $mainUser->email);
                $moduleUser = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                abort_unless($moduleUser && in_array((string) $moduleUser->role, ['reseller', 'reseller_admin', 'owner', 'agent'], true)
                    && DB::table('reseller_members')->where('user_id', (int) $moduleUser->id)->exists(), 403,
                    'No ISP reseller membership matches this verified Remitova email. Ask your reseller owner to invite this email address.');
                abort_unless(DB::table('reseller_members as members')
                    ->join('resellers', 'resellers.id', '=', 'members.reseller_id')
                    ->where('members.user_id', (int) $moduleUser->id)
                    ->whereIn('resellers.status', ['active', 'trial'])
                    ->where(function ($query): void {
                        $query->whereNull('resellers.subscription_ends_at')->orWhere('resellers.subscription_ends_at', '>', now());
                    })->exists(), 403, 'Your reseller workspace is inactive or its subscription has expired.');
                $ispUserId = (int) $moduleUser->id;

                // Claim the verified-email identity mapping once. Unique constraints prevent one ISP user
                // or one Remitova account from being silently linked to multiple identities.
                $existingLink = DB::table('main_user_links')->where('main_user_id', (int) $mainUser->id)->first();
                abort_unless(!$existingLink || (int) $existingLink->isp_user_id === $ispUserId, 403,
                    'This Remitova account is already linked to a different ISP identity. Contact support.');
                $reverseLink = DB::table('main_user_links')->where('isp_user_id', $ispUserId)->first();
                abort_unless(!$reverseLink || (int) $reverseLink->main_user_id === (int) $mainUser->id, 403,
                    'This ISP account is already linked to a different Remitova identity. Contact support.');
                DB::table('main_user_links')->updateOrInsert(
                    ['main_user_id' => (int) $mainUser->id],
                    ['isp_user_id' => $ispUserId, 'updated_at' => now(), 'created_at' => $existingLink->created_at ?? now()]
                );
            }

            $now = now();
            $updated = DB::table('main_sso_tickets')->where('id', $ticket->id)
                ->whereNull('consumed_at')->where('expires_at', '>', $now)
                ->update(['consumed_at' => $now, 'ticket_ciphertext' => null, 'updated_at' => $now]);
            abort_unless($updated === 1, 403, 'This sign-in handoff has already been used.');

            if (DB::getSchemaBuilder()->hasTable('audit_events')) {
                DB::table('audit_events')->insert([
                    'actor_id' => $ispUserId,
                    'event' => $purpose === 'admin_console' ? 'auth.main_site_admin_sso' : 'auth.main_site_reseller_sso',
                    'subject_type' => 'main_user',
                    'subject_id' => (string) $mainUser->id,
                    'metadata' => json_encode(['source' => 'remitova_main_site'], JSON_THROW_ON_ERROR),
                    'ip_address' => $request->ip(),
                    'created_at' => $now,
                ]);
            }

            return [$ispUserId, $purpose];
        });

        $user = User::query()->findOrFail($ispUserId);
        $token = $user->createToken($purpose === 'admin_console' ? 'remitova-main-admin' : 'remitova-reseller')->plainTextToken;

        $view = $purpose === 'admin_console' ? 'sso.consume-complete' : 'sso.reseller-consume-complete';
        return response()->view($view, ['token' => $token])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function adminUser(object $mainUser): int
    {
        $link = DB::table('main_user_links')->where('main_user_id', (int) $mainUser->id)->first();
        $ispUser = $link ? DB::table('users')->where('id', (int) $link->isp_user_id)->first() : null;
        if ($link && ! $ispUser) {
            DB::table('main_user_links')->where('id', $link->id)->delete();
        }
        if (! $ispUser) {
            $ispUser = DB::table('users')->where('email', strtolower((string) $mainUser->email))->first();
        }

        $now = now();
        $randomPassword = Hash::make(Str::random(96));
        if ($ispUser) {
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)
                ->where('tokenable_id', (int) $ispUser->id)->delete();
            DB::table('users')->where('id', (int) $ispUser->id)->update([
                'name' => (string) $mainUser->name,
                'email' => strtolower((string) $mainUser->email),
                'phone' => $mainUser->phone,
                'role' => 'main_admin',
                'password' => $randomPassword,
                'verified_at' => $now,
                'email_verified_at' => $now,
                'updated_at' => $now,
            ]);
            $ispUserId = (int) $ispUser->id;
        } else {
            $ispUserId = (int) DB::table('users')->insertGetId([
                'name' => (string) $mainUser->name,
                'email' => strtolower((string) $mainUser->email),
                'phone' => $mainUser->phone,
                'role' => 'main_admin',
                'password' => $randomPassword,
                'verified_at' => $now,
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('main_user_links')->updateOrInsert(
            ['main_user_id' => (int) $mainUser->id],
            ['isp_user_id' => $ispUserId, 'updated_at' => $now, 'created_at' => $link->created_at ?? $now]
        );

        return $ispUserId;
    }
}
