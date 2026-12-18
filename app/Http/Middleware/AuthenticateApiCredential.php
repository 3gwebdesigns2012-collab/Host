<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiCredential
{
    public function handle(Request $request, Closure $next): Response
    {
        $identifier = $request->header('X-Remitova-Identifier');
        $secret = $request->header('X-Remitova-Secret');
        if (!$identifier || !$secret) return response()->json(['message'=>'API credentials are required.'], 401);
        $credential = DB::table('remitova_api_credentials')->where('identifier',$identifier)->where('is_active',true)->first();
        if (!$credential || !Hash::check($secret, $credential->secret_hash) || ($credential->expires_at && now()->greaterThan($credential->expires_at))) {
            return response()->json(['message'=>'Invalid API credentials.'], 401);
        }
        $ips = json_decode($credential->allowed_ips ?? '[]', true) ?: [];
        if ($ips && !in_array($request->ip(), $ips, true)) return response()->json(['message'=>'IP address is not allowed.'], 403);
        $apiUser = User::find($credential->user_id);
        if (! $apiUser) return response()->json(['message' => 'API account is unavailable.'], 401);
        $request->attributes->set('api_user', $apiUser);
        $request->attributes->set('api_scopes', json_decode($credential->scopes ?? '[]', true) ?: []);
        DB::table('remitova_api_credentials')->where('id',$credential->id)->update(['last_used_at'=>now()]);
        return $next($request);
    }
}
