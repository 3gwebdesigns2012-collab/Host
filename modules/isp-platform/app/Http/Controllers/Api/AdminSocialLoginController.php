<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\SocialLoginService;
use Illuminate\Http\Request;

/**
 * Social sign-in keys for the main admin: Google, Facebook and Apple. Secrets are write-only - they are stored
 * encrypted, never returned, and the activity log records which key was touched, not its value.
 */
final class AdminSocialLoginController extends Controller
{
    public function index(SocialLoginService $social)
    {
        return response()->json($social->describe());
    }

    public function update(Request $request, string $provider, SocialLoginService $social)
    {
        $driver = SocialLoginService::registry()[$provider] ?? null;
        abort_if($driver === null, 404, 'Unknown provider.');
        $rules = [
            'enabled' => 'required|boolean',
            'allow_registration' => 'required|boolean',
            'clear_secrets' => 'sometimes|boolean',
        ];
        foreach ($driver->fields() as $field) {
            $rules[$field['key']] = $field['type'] === 'textarea' ? 'nullable|string|max:8000' : 'nullable|string|max:'.($field['secret'] ? '2000' : '255');
        }
        $data = $request->validate($rules);
        return response()->json($social->save($provider, $data, (int)$request->user()->id));
    }
}
