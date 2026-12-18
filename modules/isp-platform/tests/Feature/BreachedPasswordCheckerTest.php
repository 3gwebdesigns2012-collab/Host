<?php
namespace Tests\Feature;

use App\Services\Auth\BreachedPasswordChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BreachedPasswordCheckerTest extends TestCase
{
    use RefreshDatabase;

    public function test_range_api_uses_only_hash_prefix_and_caches_successful_ranges(): void
    {
        Cache::flush(); config(['services.password_breach_check'=>true]);
        $suffix='FE5CCB19BA61C4C0873D391E987982FBBD3';
        Http::fake(['https://api.pwnedpasswords.com/range/*'=>Http::response($suffix.":7\r\n",200)]);
        $checker=app(BreachedPasswordChecker::class);
        self::assertTrue($checker->isBreached('test'));
        self::assertTrue($checker->isBreached('test'));
        Http::assertSentCount(1);
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/range/A94A8') && !str_contains($request->url(),'test'));
    }

    public function test_unavailable_breach_provider_is_reported_as_indeterminate(): void
    {
        Cache::flush(); config(['services.password_breach_check'=>true]);
        Http::fake(['https://api.pwnedpasswords.com/range/*'=>Http::response('unavailable',503)]);
        self::assertNull(app(BreachedPasswordChecker::class)->isBreached('never-send-this-password'));
        Http::assertSent(fn($request)=>!str_contains($request->url(),'never-send-this-password'));
    }
}
