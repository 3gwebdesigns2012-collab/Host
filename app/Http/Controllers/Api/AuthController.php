<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'nullable|in:user,dealer,organization',
            'phone' => 'nullable|string|max:30',
            'county' => 'nullable|string|max:60',
            'organization_name' => 'nullable|required_if:role,organization,dealer|string|max:160',
        ]);

        $user = User::create([
            'name' => HtmlSanitizer::plain($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => in_array(($validated['role'] ?? 'user'), ['dealer', 'organization'], true) ? 'organization' : 'user',
            'phone' => HtmlSanitizer::plain($validated['phone'] ?? ''),
            'county' => HtmlSanitizer::plain($validated['county'] ?? 'Nairobi'),
            'organization_name' => HtmlSanitizer::plain($validated['organization_name'] ?? '') ?: null,
        ]);

        $token = $user->createToken('mobile-api')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'token' => $token,
            'user' => $user,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid credentials.'], 401);
        }

        if ($user->is_banned) {
            return response()->json(['status' => 'error', 'message' => 'Account suspended.'], 403);
        }

        $token = $user->createToken('mobile-api')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'user' => $request->user(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['status' => 'success', 'message' => 'Logged out.']);
    }
}
