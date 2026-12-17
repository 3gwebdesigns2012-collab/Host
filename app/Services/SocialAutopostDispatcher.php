<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Services;

use App\Models\BlogPost;
use App\Models\SocialAutopostAccount;
use App\Support\BrandingConfig;
use App\Support\SocialPlatformCatalog;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pure-PHP outbound HTTP dispatcher for all 28 Blog Social Autopost platforms.
 * Zero extra Composer SDKs required (runs cleanly on shared Hostinger PHP 8.3).
 */
class SocialAutopostDispatcher
{
    private const TIMEOUT_SECONDS = 20;

    /**
     * Strict outbound HTTPS URL validation to block SSRF / private network targets.
     *
     * @return array{ok: bool, error: ?string}
     */
    public static function validateOutboundUrl(string $url): array
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return ['ok' => false, 'error' => 'URL is empty.'];
        }

        $parts = @parse_url($trimmed);
        if (! is_array($parts)) {
            return ['ok' => false, 'error' => 'URL could not be parsed.'];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return ['ok' => false, 'error' => 'Only secure https:// URLs are allowed for outbound social & webhook connections.'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['ok' => false, 'error' => 'Embedded username/password credentials in URLs are disallowed.'];
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            return ['ok' => false, 'error' => 'URL host is missing.'];
        }

        $blockedHosts = [
            'localhost',
            'localhost.localdomain',
            'ip6-localhost',
            'ip6-loopback',
            'metadata.google.internal',
            'metadata',
        ];
        if (in_array($host, $blockedHosts, true)
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')) {
            return ['ok' => false, 'error' => "Blocked internal or loopback host: {$host}."];
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return ['ok' => false, 'error' => "Blocked private or reserved IP address: {$host}."];
            }
        }

        return ['ok' => true, 'error' => null];
    }

    /**
     * Publish a blog article to the given configured account (Direct API or Easy Webhook Bridge).
     *
     * @param  array<string, mixed>  $payload  ['caption', 'url', 'canonical_url', 'image_url', 'featured_image_url', 'hashtags', 'tags']
     * @return array{ok: bool, http_status: ?int, external_id: ?string, external_url: ?string, response: ?string, error: ?string}
     */
    public function dispatch(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        if ($account->connection_mode === 'rss_only') {
            return $this->fail(null, 'Account is in RSS-Only mode; external RSS reader pulls /blog/feed.xml automatically.');
        }

        $meta = $account->platformMeta();

        try {
            if ($account->connection_mode === 'webhook_bridge' || empty($meta['supports_native_api'])) {
                return $this->sendWebhookBridge($account, $post, $payload, isTest: false);
            }

            return match ((string) $account->platform) {
                'telegram' => $this->sendTelegram($account, $post, $payload),
                'discord' => $this->sendDiscord($account, $post, $payload),
                'slack' => $this->sendSlack($account, $post, $payload),
                'bluesky' => $this->sendBluesky($account, $post, $payload),
                'mastodon' => $this->sendMastodon($account, $payload),
                'devto' => $this->sendDevto($account, $post, $payload),
                'hashnode' => $this->sendHashnode($account, $post, $payload),
                'wordpress' => $this->sendWordpress($account, $post, $payload),
                'ghost' => $this->sendGhost($account, $post, $payload),
                'raindrop' => $this->sendRaindrop($account, $post, $payload),
                'facebook' => $this->sendFacebook($account, $post, $payload),
                'instagram' => $this->sendInstagram($account, $payload),
                'threads' => $this->sendThreads($account, $payload),
                'tumblr' => $this->sendTumblr($account, $post, $payload),
                'twitter' => $this->sendTwitter($account, $payload),
                'linkedin' => $this->sendLinkedin($account, $post, $payload),
                'pinterest' => $this->sendPinterest($account, $post, $payload),
                'reddit' => $this->sendReddit($account, $post, $payload),
                'medium' => $this->sendMedium($account, $post, $payload),
                'blogger' => $this->sendBlogger($account, $post, $payload),
                'whatsapp_channel' => $this->sendWhatsapp($account, $payload),
                'vk' => $this->sendVk($account, $payload),
                'tiktok' => $this->sendTiktok($account, $post, $payload),
                'google_business' => $this->sendGoogleBusiness($account, $post, $payload),
                default => $this->sendWebhookBridge($account, $post, $payload, isTest: false),
            };
        } catch (Throwable $e) {
            return $this->fail(null, 'Dispatch exception: '.$e->getMessage());
        }
    }

    /**
     * Verify credentials safely without spamming real audience channels where read endpoints exist.
     *
     * @return array{ok: bool, http_status: ?int, message: string}
     */
    public function testConnection(SocialAutopostAccount $account): array
    {
        if ($account->connection_mode === 'rss_only') {
            return ['ok' => true, 'http_status' => 200, 'message' => 'RSS-Only mode active. Share /blog/feed.xml or /blog/feed.json with your external scheduler.'];
        }

        $meta = $account->platformMeta();
        if ($account->connection_mode === 'webhook_bridge' || empty($meta['supports_native_api'])) {
            try {
                $dummy = new BlogPost([
                    'title' => 'Test Ping — Blog Social Autopost Connected',
                    'slug' => 'social-autopost-test-ping',
                    'category' => 'Technology Guides',
                    'excerpt' => 'Connection check from your Admin Blog Social Autopost Hub. Your webhook is receiving JSON cleanly.',
                    'content' => '<p>Connection test ping.</p>',
                    'tags' => ['test', 'autopost'],
                    'published_at' => now(),
                ]);
                $brand = BrandingConfig::site();
                $base = function_exists('site_url') ? rtrim(site_url('/'), '/') : rtrim((string) config('app.url'), '/');
                $res = $this->sendWebhookBridge($account, $dummy, [
                    'caption' => "Test connection from {$brand['trade_name']} Blog Social Autopost! {$base}/blog",
                    'url' => "{$base}/blog",
                    'canonical_url' => "{$base}/blog",
                    'image_url' => "{$base}/images/remitova-og.jpg",
                    'featured_image_url' => "{$base}/images/remitova-og.jpg",
                    'hashtags' => '#TestConnection #BlogAutopost',
                    'tags' => ['test', 'autopost'],
                ], isTest: true);

                return [
                    'ok' => $res['ok'],
                    'http_status' => $res['http_status'],
                    'message' => $res['ok']
                        ? 'Webhook accepted test payload (HTTP '.($res['http_status'] ?? 200).').'
                        : ($res['error'] ?? 'Webhook test failed.'),
                ];
            } catch (Throwable $e) {
                return ['ok' => false, 'http_status' => null, 'message' => 'Webhook test failed: '.$e->getMessage()];
            }
        }

        try {
            $platform = (string) $account->platform;

            return match ($platform) {
                'telegram' => $this->checkGet(
                    'https://api.telegram.org/bot'.rawurlencode($account->credential('bot_token')).'/getMe',
                    [],
                    static fn (Response $r) => $r->successful() && (bool) $r->json('ok'),
                    static fn (Response $r) => 'Connected bot @'.$r->json('result.username', 'ok').' (target: '.$account->publicValue('chat_id').').'
                ),
                'discord' => $this->checkValidatedGet(
                    $account->credential('webhook_url'),
                    [],
                    static fn (Response $r) => 'Discord webhook verified: '.$r->json('name', 'Active webhook').'.'
                ),
                'slack' => $this->testSlackWebhook($account),
                'bluesky' => $this->testBluesky($account),
                'mastodon' => $this->checkValidatedGet(
                    rtrim($account->publicValue('instance_url'), '/').'/api/v1/accounts/verify_credentials',
                    ['Authorization' => 'Bearer '.$account->credential('access_token')],
                    static fn (Response $r) => 'Connected Mastodon account @'.$r->json('acct', 'verified').'.'
                ),
                'devto' => $this->checkGet(
                    'https://dev.to/api/users/me',
                    ['api-key' => $account->credential('api_key')],
                    static fn (Response $r) => $r->successful() && $r->json('username') !== null,
                    static fn (Response $r) => 'Connected DEV.to user @'.$r->json('username').'.'
                ),
                'hashnode' => $this->testHashnode($account),
                'wordpress' => $this->testWordpress($account),
                'ghost' => $this->testGhost($account),
                'raindrop' => $this->checkGet(
                    'https://api.raindrop.io/rest/v1/user',
                    ['Authorization' => 'Bearer '.$account->credential('access_token')],
                    static fn (Response $r) => $r->successful(),
                    static fn (Response $r) => 'Connected Raindrop user: '.$r->json('user.fullName', 'verified').'.'
                ),
                'facebook' => $this->checkGet(
                    'https://graph.facebook.com/v21.0/'.rawurlencode($account->publicValue('page_id')).'?fields=id,name&access_token='.rawurlencode($account->credential('access_token')),
                    [],
                    static fn (Response $r) => $r->successful() && $r->json('id') !== null,
                    static fn (Response $r) => 'Connected Facebook Page: '.$r->json('name', $r->json('id')).'.'
                ),
                'instagram' => $this->checkGet(
                    'https://graph.facebook.com/v21.0/'.rawurlencode($account->publicValue('ig_user_id')).'?fields=id,username&access_token='.rawurlencode($account->credential('access_token')),
                    [],
                    static fn (Response $r) => $r->successful() && $r->json('id') !== null,
                    static fn (Response $r) => 'Connected Instagram Business @'.$r->json('username', $r->json('id')).'.'
                ),
                'threads' => $this->checkGet(
                    'https://graph.threads.net/v1.0/'.rawurlencode($account->publicValue('threads_user_id')).'?fields=id,username&access_token='.rawurlencode($account->credential('access_token')),
                    [],
                    static fn (Response $r) => $r->successful() && $r->json('id') !== null,
                    static fn (Response $r) => 'Connected Threads @'.$r->json('username', $r->json('id')).'.'
                ),
                'tumblr' => $this->testTumblr($account),
                'twitter' => $this->testTwitter($account),
                'linkedin' => $this->checkGet(
                    'https://api.linkedin.com/v2/userinfo',
                    ['Authorization' => 'Bearer '.$account->credential('access_token')],
                    static fn (Response $r) => $r->successful(),
                    static fn (Response $r) => 'Connected LinkedIn profile: '.$r->json('name', 'verified').'.'
                ),
                'pinterest' => $this->checkGet(
                    'https://api.pinterest.com/v5/user_account',
                    ['Authorization' => 'Bearer '.$account->credential('access_token')],
                    static fn (Response $r) => $r->successful(),
                    static fn (Response $r) => 'Connected Pinterest @'.$r->json('username', 'verified').'.'
                ),
                'reddit' => $this->testReddit($account),
                'medium' => $this->checkGet(
                    'https://api.medium.com/v1/me',
                    ['Authorization' => 'Bearer '.$account->credential('access_token')],
                    static fn (Response $r) => $r->successful() && $r->json('data.id') !== null,
                    static fn (Response $r) => 'Connected Medium @'.$r->json('data.username', 'verified').' (ID: '.$r->json('data.id').').'
                ),
                'blogger' => $this->testBlogger($account),
                'whatsapp_channel' => $this->checkGet(
                    'https://graph.facebook.com/v21.0/'.rawurlencode($account->publicValue('phone_number_id')).'?fields=display_phone_number,verified_name',
                    ['Authorization' => 'Bearer '.$account->credential('access_token')],
                    static fn (Response $r) => $r->successful(),
                    static fn (Response $r) => 'Connected WhatsApp Business: '.$r->json('display_phone_number', 'verified').'.'
                ),
                'vk' => $this->checkGet(
                    'https://api.vk.com/method/users.get?v=5.199&access_token='.rawurlencode($account->credential('access_token')),
                    [],
                    static fn (Response $r) => $r->successful() && $r->json('error') === null,
                    static fn (Response $r) => 'Connected VK token successfully.'
                ),
                'tiktok' => $this->checkGet(
                    'https://open.tiktokapis.com/v2/user/info/?fields=open_id,display_name',
                    ['Authorization' => 'Bearer '.$account->credential('access_token')],
                    static fn (Response $r) => $r->successful(),
                    static fn (Response $r) => 'Connected TikTok account: '.$r->json('data.user.display_name', 'verified').'.'
                ),
                'google_business' => $this->testGoogleBusiness($account),
                default => ['ok' => false, 'http_status' => null, 'message' => "Unsupported platform '{$platform}'."],
            };
        } catch (Throwable $e) {
            return ['ok' => false, 'http_status' => null, 'message' => 'Test failed: '.$e->getMessage()];
        }
    }

    /**
     * RFC 5849 OAuth 1.0a HMAC-SHA1 Authorization header (pure PHP — for Tumblr & X/Twitter).
     *
     * @param  array<string, string>  $extraParams  Query or form-encoded params (omit JSON body per RFC 5849)
     */
    public static function buildOAuth1Header(
        string $method,
        string $url,
        array $extraParams,
        string $consumerKey,
        string $consumerSecret,
        string $token,
        string $tokenSecret,
        ?string $nonce = null,
        ?int $timestamp = null
    ): string {
        $oauth = [
            'oauth_consumer_key' => $consumerKey,
            'oauth_nonce' => $nonce ?? bin2hex(random_bytes(16)),
            'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp' => (string) ($timestamp ?? time()),
            'oauth_token' => $token,
            'oauth_version' => '1.0',
        ];

        $parts = @parse_url($url) ?: [];
        $baseUrl = strtolower((string) ($parts['scheme'] ?? 'https')).'://'
            .strtolower((string) ($parts['host'] ?? ''))
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .(string) ($parts['path'] ?? '/');

        $queryParams = [];
        if (! empty($parts['query'])) {
            parse_str((string) $parts['query'], $queryParams);
        }

        $all = array_merge($queryParams, $extraParams, $oauth);
        $encoded = [];
        foreach ($all as $k => $v) {
            if (is_array($v)) {
                foreach ($v as $item) {
                    $encoded[] = [rawurlencode((string) $k), rawurlencode((string) $item)];
                }
            } else {
                $encoded[] = [rawurlencode((string) $k), rawurlencode((string) $v)];
            }
        }
        usort($encoded, static fn (array $a, array $b) => $a[0] === $b[0] ? strcmp($a[1], $b[1]) : strcmp($a[0], $b[0]));

        $paramString = implode('&', array_map(static fn (array $pair) => $pair[0].'='.$pair[1], $encoded));
        $baseString = strtoupper($method).'&'.rawurlencode($baseUrl).'&'.rawurlencode($paramString);
        $signingKey = rawurlencode($consumerSecret).'&'.rawurlencode($tokenSecret);
        $oauth['oauth_signature'] = base64_encode(hash_hmac('sha1', $baseString, $signingKey, true));

        ksort($oauth);
        $headerParts = [];
        foreach ($oauth as $k => $v) {
            $headerParts[] = rawurlencode($k).'="'.rawurlencode($v).'"';
        }

        return 'OAuth '.implode(', ', $headerParts);
    }

    /**
     * Pure-PHP HS256 JWT token for Ghost Admin API (`{id}:{hex_secret}`).
     */
    public static function buildGhostJwt(string $adminApiKey, ?int $now = null): string
    {
        $segments = explode(':', trim($adminApiKey), 2);
        if (count($segments) !== 2 || $segments[0] === '' || $segments[1] === '') {
            throw new \InvalidArgumentException('Ghost Admin API key must use the format {id}:{hex_secret}.');
        }
        [$id, $hexSecret] = $segments;
        if (! ctype_xdigit($hexSecret) || strlen($hexSecret) % 2 !== 0) {
            throw new \InvalidArgumentException('Ghost Admin API secret portion must be valid hexadecimal.');
        }
        $secretBin = hex2bin($hexSecret);
        if ($secretBin === false || $secretBin === '') {
            throw new \InvalidArgumentException('Invalid Ghost Admin API hex secret.');
        }

        $ts = $now ?? time();
        $header = self::base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT', 'kid' => $id]));
        $payload = self::base64UrlEncode((string) json_encode(['iat' => $ts, 'exp' => $ts + 300, 'aud' => '/admin/']));
        $sig = self::base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $secretBin, true));

        return "{$header}.{$payload}.{$sig}";
    }

    public static function base64UrlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    // =========================================================================
    // INDIVIDUAL PLATFORM DISPATCHERS
    // =========================================================================

    private function sendTelegram(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $token = $account->credential('bot_token');
        $chatId = $account->publicValue('chat_id');
        if ($token === '' || $chatId === '') {
            return $this->fail(null, 'Missing Telegram Bot Token or Channel Chat ID.');
        }

        $btnLabel = $account->publicValue('button_label') ?: 'Read Full Guide ↗';
        $replyMarkup = [
            'inline_keyboard' => [
                [['text' => $btnLabel, 'url' => (string) $payload['url']]],
            ],
        ];
        $baseApi = 'https://api.telegram.org/bot'.rawurlencode($token);

        if ($account->include_image && ! empty($payload['image_url'])) {
            $res = Http::timeout(self::TIMEOUT_SECONDS)->post("{$baseApi}/sendPhoto", [
                'chat_id' => $chatId,
                'photo' => (string) $payload['image_url'],
                'caption' => Str::limit((string) $payload['caption'], 980, '…'),
                'reply_markup' => $replyMarkup,
            ]);
            if ($res->successful() && (bool) $res->json('ok')) {
                $msgId = (string) $res->json('result.message_id', '');
                $handle = ltrim($chatId, '@');
                $extUrl = str_starts_with($chatId, '@') && $msgId !== '' ? "https://t.me/{$handle}/{$msgId}" : null;

                return $this->ok($res->status(), $msgId, $extUrl, $res->body());
            }
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)->post("{$baseApi}/sendMessage", [
            'chat_id' => $chatId,
            'text' => Str::limit((string) $payload['caption'], 4000, '…'),
            'disable_web_page_preview' => false,
            'reply_markup' => $replyMarkup,
        ]);

        if ($res->successful() && (bool) $res->json('ok')) {
            $msgId = (string) $res->json('result.message_id', '');
            $handle = ltrim($chatId, '@');
            $extUrl = str_starts_with($chatId, '@') && $msgId !== '' ? "https://t.me/{$handle}/{$msgId}" : null;

            return $this->ok($res->status(), $msgId, $extUrl, $res->body());
        }

        return $this->fail($res->status(), (string) $res->json('description', 'Telegram API error'), $res->body());
    }

    private function sendDiscord(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $url = $account->credential('webhook_url');
        $v = self::validateOutboundUrl($url);
        if (! $v['ok']) {
            return $this->fail(null, (string) $v['error']);
        }

        $brand = BrandingConfig::site()['trade_name'] ?? 'Blog';
        $embed = [
            'title' => Str::limit((string) $post->title, 250),
            'url' => (string) $payload['url'],
            'description' => Str::limit((string) ($post->excerpt ?: strip_tags((string) $post->content)), 380),
            'color' => 14427686, // #dc2626
            'footer' => ['text' => trim(($post->category ?: 'Editorial').' · '.$brand)],
            'timestamp' => ($post->published_at ?? now())->toIso8601String(),
        ];
        if ($account->include_image && ! empty($payload['image_url'])) {
            $embed['image'] = ['url' => (string) $payload['image_url']];
        }

        $body = [
            'content' => Str::limit((string) ($payload['hashtags'] ?? ''), 300),
            'embeds' => [$embed],
        ];
        if ($account->publicValue('bot_username') !== '') {
            $body['username'] = $account->publicValue('bot_username');
        }

        $waitUrl = str_contains($url, '?') ? "{$url}&wait=true" : "{$url}?wait=true";
        $res = Http::timeout(self::TIMEOUT_SECONDS)->post($waitUrl, $body);

        return $res->successful()
            ? $this->ok($res->status(), (string) $res->json('id', ''), null, $res->body())
            : $this->fail($res->status(), 'Discord webhook rejected payload (HTTP '.$res->status().').', $res->body());
    }

    private function sendSlack(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $url = $account->credential('webhook_url');
        $v = self::validateOutboundUrl($url);
        if (! $v['ok']) {
            return $this->fail(null, (string) $v['error']);
        }

        $blocks = [
            [
                'type' => 'header',
                'text' => ['type' => 'plain_text', 'text' => Str::limit((string) $post->title, 145), 'emoji' => true],
            ],
            [
                'type' => 'section',
                'text' => ['type' => 'mrkdwn', 'text' => Str::limit((string) ($post->excerpt ?: strip_tags((string) $post->content)), 600)."\n\n*<".(string) $payload['url'].'|Read Full Guide ↗>*'],
            ],
        ];
        if ($account->include_image && ! empty($payload['image_url'])) {
            $blocks[] = [
                'type' => 'image',
                'image_url' => (string) $payload['image_url'],
                'alt_text' => Str::limit((string) $post->title, 120),
            ];
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)->post($url, [
            'text' => (string) $payload['caption'],
            'blocks' => $blocks,
        ]);

        return $res->successful()
            ? $this->ok($res->status(), null, null, $res->body())
            : $this->fail($res->status(), 'Slack webhook error (HTTP '.$res->status().').', $res->body());
    }

    private function sendBluesky(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $handle = ltrim($account->publicValue('handle'), '@');
        $appPass = $account->credential('app_password');
        $pds = rtrim($account->publicValue('pds_url') ?: 'https://bsky.social', '/');
        $v = self::validateOutboundUrl($pds);
        if (! $v['ok']) {
            return $this->fail(null, (string) $v['error']);
        }
        if ($handle === '' || $appPass === '') {
            return $this->fail(null, 'Missing Bluesky handle or App Password.');
        }

        $session = Http::timeout(self::TIMEOUT_SECONDS)->post("{$pds}/xrpc/com.atproto.server.createSession", [
            'identifier' => $handle,
            'password' => $appPass,
        ]);
        if (! $session->successful()) {
            return $this->fail($session->status(), (string) $session->json('message', 'Bluesky authentication failed.'), $session->body());
        }

        $jwt = (string) $session->json('accessJwt', '');
        $did = (string) $session->json('did', '');
        $text = (string) $payload['caption'];
        $link = (string) $payload['url'];

        $record = [
            '$type' => 'app.bsky.feed.post',
            'text' => $text,
            'createdAt' => now()->toIso8601ZuluString(),
            'embed' => [
                '$type' => 'app.bsky.embed.external',
                'external' => [
                    'uri' => $link,
                    'title' => Str::limit((string) $post->title, 200),
                    'description' => Str::limit((string) ($post->excerpt ?: strip_tags((string) $post->content)), 280),
                ],
            ],
        ];

        $pos = strpos($text, $link);
        if ($pos !== false) {
            $record['facets'] = [[
                'index' => ['byteStart' => $pos, 'byteEnd' => $pos + strlen($link)],
                'features' => [['$type' => 'app.bsky.richtext.facet#link', 'uri' => $link]],
            ]];
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($jwt)
            ->post("{$pds}/xrpc/com.atproto.repo.createRecord", [
                'repo' => $did,
                'collection' => 'app.bsky.feed.post',
                'record' => $record,
            ]);

        if ($res->successful()) {
            $uri = (string) $res->json('uri', '');
            $rkey = $uri !== '' ? basename(str_replace('at://', '', $uri)) : '';
            $extUrl = $rkey !== '' ? "https://bsky.app/profile/{$handle}/post/{$rkey}" : null;

            return $this->ok($res->status(), $uri, $extUrl, $res->body());
        }

        return $this->fail($res->status(), (string) $res->json('message', 'Bluesky post error.'), $res->body());
    }

    private function sendMastodon(SocialAutopostAccount $account, array $payload): array
    {
        $instance = rtrim($account->publicValue('instance_url'), '/');
        $v = self::validateOutboundUrl($instance);
        if (! $v['ok']) {
            return $this->fail(null, (string) $v['error']);
        }
        $token = $account->credential('access_token');
        if ($token === '') {
            return $this->fail(null, 'Missing Mastodon access token.');
        }

        $vis = in_array($account->publicValue('visibility'), ['public', 'unlisted', 'private'], true)
            ? $account->publicValue('visibility')
            : 'public';

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->post("{$instance}/api/v1/statuses", [
                'status' => Str::limit((string) $payload['caption'], 495, '…'),
                'visibility' => $vis,
            ]);

        return $res->successful()
            ? $this->ok($res->status(), (string) $res->json('id', ''), (string) ($res->json('url') ?: '') ?: null, $res->body())
            : $this->fail($res->status(), (string) $res->json('error', 'Mastodon API error.'), $res->body());
    }

    private function sendDevto(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $apiKey = $account->credential('api_key');
        if ($apiKey === '') {
            return $this->fail(null, 'Missing DEV.to API key.');
        }

        $rawTags = is_array($payload['tags'] ?? null) ? $payload['tags'] : [];
        $devTags = [];
        foreach ($rawTags as $t) {
            $clean = strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $t));
            if ($clean !== '') {
                $devTags[] = substr($clean, 0, 24);
            }
            if (count($devTags) >= 4) {
                break;
            }
        }
        if ($devTags === []) {
            $devTags = ['technology', 'itservices'];
        }

        $canonical = (string) ($payload['canonical_url'] ?: $payload['url']);
        $published = strtolower($account->publicValue('publish_status') ?: 'published') !== 'draft';
        $bodyMd = trim((string) $post->content)."\n\n<hr><p><em>Originally published at <a href=\"".e($canonical).'">'.e($canonical).'</a>.</em></p>';

        $article = [
            'title' => (string) $post->title,
            'published' => $published,
            'body_markdown' => $bodyMd,
            'canonical_url' => $canonical,
            'description' => Str::limit((string) ($post->excerpt ?: strip_tags((string) $post->content)), 155),
            'tags' => $devTags,
        ];
        if ($account->include_image && ! empty($payload['image_url'])) {
            $article['main_image'] = (string) $payload['image_url'];
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withHeaders(['api-key' => $apiKey, 'Accept' => 'application/vnd.forem.api-v1+json'])
            ->post('https://dev.to/api/articles', ['article' => $article]);

        return $res->successful()
            ? $this->ok($res->status(), (string) $res->json('id', ''), (string) ($res->json('url') ?: '') ?: null, $res->body())
            : $this->fail($res->status(), (string) $res->json('error', 'DEV.to API error.'), $res->body());
    }

    private function sendHashnode(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $token = $account->credential('access_token');
        $pubId = $account->publicValue('publication_id');
        if ($token === '' || $pubId === '') {
            return $this->fail(null, 'Missing Hashnode token or Publication ID.');
        }

        $canonical = (string) ($payload['canonical_url'] ?: $payload['url']);
        $mutation = 'mutation PublishPost($input: PublishPostInput!) { publishPost(input: $input) { post { id url } } }';
        $input = [
            'title' => (string) $post->title,
            'publicationId' => $pubId,
            'contentMarkdown' => trim((string) $post->content)."\n\n---\n*Originally published at [{$canonical}]({$canonical}).*",
            'originalArticleURL' => $canonical,
            'tags' => [],
        ];
        if ($account->include_image && ! empty($payload['image_url'])) {
            $input['coverImageOptions'] = ['coverImageURL' => (string) $payload['image_url']];
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withHeaders(['Authorization' => $token])
            ->post('https://gql.hashnode.com', [
                'query' => $mutation,
                'variables' => ['input' => $input],
            ]);

        $errors = $res->json('errors');
        if ($res->successful() && empty($errors) && $res->json('data.publishPost.post.id')) {
            return $this->ok(
                $res->status(),
                (string) $res->json('data.publishPost.post.id'),
                (string) ($res->json('data.publishPost.post.url') ?: '') ?: null,
                $res->body()
            );
        }

        $errMsg = is_array($errors) && isset($errors[0]['message']) ? (string) $errors[0]['message'] : 'Hashnode GraphQL error.';

        return $this->fail($res->status(), $errMsg, $res->body());
    }

    private function sendWordpress(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $siteUrl = rtrim($account->publicValue('site_url'), '/');
        $v = self::validateOutboundUrl($siteUrl);
        if (! $v['ok']) {
            return $this->fail(null, (string) $v['error']);
        }
        $user = $account->publicValue('username');
        $appPass = $account->credential('app_password');
        if ($user === '' || $appPass === '') {
            return $this->fail(null, 'Missing WordPress username or Application Password.');
        }

        $status = in_array($account->publicValue('post_status'), ['publish', 'draft', 'pending'], true)
            ? $account->publicValue('post_status')
            : 'publish';
        $canonical = (string) ($payload['canonical_url'] ?: $payload['url']);
        $imgHtml = ($account->include_image && ! empty($payload['image_url']))
            ? '<p><img src="'.e((string) $payload['image_url']).'" alt="'.e((string) $post->title).'"></p>'
            : '';

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withBasicAuth($user, $appPass)
            ->post("{$siteUrl}/wp-json/wp/v2/posts", [
                'title' => (string) $post->title,
                'content' => $imgHtml.(string) $post->content.'<p><em>Originally published at <a href="'.e($canonical).'">'.e($canonical).'</a>.</em></p>',
                'excerpt' => (string) ($post->excerpt ?: ''),
                'status' => $status,
            ]);

        return $res->successful()
            ? $this->ok($res->status(), (string) $res->json('id', ''), (string) ($res->json('link') ?: '') ?: null, $res->body())
            : $this->fail($res->status(), (string) $res->json('message', 'WordPress REST API error.'), $res->body());
    }

    private function sendGhost(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $siteUrl = rtrim($account->publicValue('site_url'), '/');
        $v = self::validateOutboundUrl($siteUrl);
        if (! $v['ok']) {
            return $this->fail(null, (string) $v['error']);
        }
        $jwt = self::buildGhostJwt($account->credential('admin_api_key'));
        $status = in_array($account->publicValue('post_status'), ['published', 'draft'], true)
            ? $account->publicValue('post_status')
            : 'published';
        $canonical = (string) ($payload['canonical_url'] ?: $payload['url']);

        $ghostPost = [
            'title' => (string) $post->title,
            'html' => (string) $post->content,
            'custom_excerpt' => Str::limit((string) ($post->excerpt ?: ''), 290),
            'canonical_url' => $canonical,
            'status' => $status,
        ];
        if ($account->include_image && ! empty($payload['image_url'])) {
            $ghostPost['feature_image'] = (string) $payload['image_url'];
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withHeaders(['Authorization' => "Ghost {$jwt}"])
            ->post("{$siteUrl}/ghost/api/admin/posts/?source=html", ['posts' => [$ghostPost]]);

        return $res->successful()
            ? $this->ok($res->status(), (string) $res->json('posts.0.id', ''), (string) ($res->json('posts.0.url') ?: '') ?: null, $res->body())
            : $this->fail($res->status(), (string) $res->json('errors.0.message', 'Ghost Admin API error.'), $res->body());
    }

    private function sendRaindrop(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $token = $account->credential('access_token');
        if ($token === '') {
            return $this->fail(null, 'Missing Raindrop.io token.');
        }

        $colId = (int) ($account->publicValue('collection_id') ?: 0);
        $body = [
            'link' => (string) $payload['url'],
            'title' => (string) $post->title,
            'excerpt' => Str::limit((string) ($post->excerpt ?: ''), 400),
            'tags' => array_slice(array_values(array_filter(is_array($payload['tags'] ?? null) ? $payload['tags'] : [])), 0, 8),
            'pleaseParse' => new \stdClass(),
        ];
        if ($colId > 0) {
            $body['collection'] = ['$id' => $colId];
        }
        if ($account->include_image && ! empty($payload['image_url'])) {
            $body['cover'] = (string) $payload['image_url'];
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->post('https://api.raindrop.io/rest/v1/raindrop', $body);

        return $res->successful()
            ? $this->ok($res->status(), (string) $res->json('item._id', ''), (string) ($res->json('item.link') ?: '') ?: null, $res->body())
            : $this->fail($res->status(), (string) $res->json('errorMessage', 'Raindrop API error.'), $res->body());
    }

    private function sendFacebook(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $pageId = $account->publicValue('page_id');
        $token = $account->credential('access_token');
        if ($pageId === '' || $token === '') {
            return $this->fail(null, 'Missing Facebook Page ID or Page Access Token.');
        }

        $asPhoto = strtolower($account->publicValue('post_as_photo')) === 'photo'
            && $account->include_image
            && ! empty($payload['image_url']);

        if ($asPhoto) {
            $res = Http::timeout(self::TIMEOUT_SECONDS)
                ->asForm()
                ->post('https://graph.facebook.com/v21.0/'.rawurlencode($pageId).'/photos', [
                    'url' => (string) $payload['image_url'],
                    'caption' => (string) $payload['caption'],
                    'published' => 'true',
                    'access_token' => $token,
                ]);
        } else {
            $res = Http::timeout(self::TIMEOUT_SECONDS)
                ->asForm()
                ->post('https://graph.facebook.com/v21.0/'.rawurlencode($pageId).'/feed', [
                    'message' => (string) $payload['caption'],
                    'link' => (string) $payload['url'],
                    'access_token' => $token,
                ]);
        }

        if ($res->successful() && ($res->json('id') || $res->json('post_id'))) {
            $extId = (string) ($res->json('post_id') ?: $res->json('id'));

            return $this->ok($res->status(), $extId, "https://www.facebook.com/{$extId}", $res->body());
        }

        return $this->fail($res->status(), (string) $res->json('error.message', 'Facebook Graph API error.'), $res->body());
    }

    private function sendInstagram(SocialAutopostAccount $account, array $payload): array
    {
        $igId = $account->publicValue('ig_user_id');
        $token = $account->credential('access_token');
        if ($igId === '' || $token === '') {
            return $this->fail(null, 'Missing Instagram Business Account ID or Access Token.');
        }
        if (empty($payload['image_url'])) {
            return $this->fail(null, 'Instagram requires a public HTTPS image URL.');
        }

        $create = Http::timeout(self::TIMEOUT_SECONDS)
            ->asForm()
            ->post('https://graph.facebook.com/v21.0/'.rawurlencode($igId).'/media', [
                'image_url' => (string) $payload['image_url'],
                'caption' => Str::limit((string) $payload['caption'], 2180, '…'),
                'access_token' => $token,
            ]);
        if (! $create->successful() || ! $create->json('id')) {
            return $this->fail($create->status(), (string) $create->json('error.message', 'Instagram media container creation failed.'), $create->body());
        }

        $publish = Http::timeout(self::TIMEOUT_SECONDS)
            ->asForm()
            ->post('https://graph.facebook.com/v21.0/'.rawurlencode($igId).'/media_publish', [
                'creation_id' => (string) $create->json('id'),
                'access_token' => $token,
            ]);

        return $publish->successful() && $publish->json('id')
            ? $this->ok($publish->status(), (string) $publish->json('id'), null, $publish->body())
            : $this->fail($publish->status(), (string) $publish->json('error.message', 'Instagram media publish failed.'), $publish->body());
    }

    private function sendThreads(SocialAutopostAccount $account, array $payload): array
    {
        $userId = $account->publicValue('threads_user_id');
        $token = $account->credential('access_token');
        if ($userId === '' || $token === '') {
            return $this->fail(null, 'Missing Threads User ID or Access Token.');
        }

        $create = Http::timeout(self::TIMEOUT_SECONDS)
            ->asForm()
            ->post('https://graph.threads.net/v1.0/'.rawurlencode($userId).'/threads', [
                'media_type' => 'TEXT',
                'text' => Str::limit((string) $payload['caption'], 495, '…'),
                'link_attachment' => (string) $payload['url'],
                'access_token' => $token,
            ]);
        if (! $create->successful() || ! $create->json('id')) {
            return $this->fail($create->status(), (string) $create->json('error.message', 'Threads container creation failed.'), $create->body());
        }

        $publish = Http::timeout(self::TIMEOUT_SECONDS)
            ->asForm()
            ->post('https://graph.threads.net/v1.0/'.rawurlencode($userId).'/threads_publish', [
                'creation_id' => (string) $create->json('id'),
                'access_token' => $token,
            ]);

        return $publish->successful() && $publish->json('id')
            ? $this->ok($publish->status(), (string) $publish->json('id'), null, $publish->body())
            : $this->fail($publish->status(), (string) $publish->json('error.message', 'Threads publish failed.'), $publish->body());
    }

    private function sendTumblr(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $blogId = preg_replace('#^https?://#i', '', rtrim($account->publicValue('blog_identifier'), '/'));
        if (! is_string($blogId) || $blogId === '') {
            return $this->fail(null, 'Missing Tumblr blog hostname (e.g. yourblog.tumblr.com).');
        }

        $endpoint = 'https://api.tumblr.com/v2/blog/'.rawurlencode($blogId).'/posts';
        $contentBlocks = [];
        if ($account->include_image && ! empty($payload['image_url'])) {
            $contentBlocks[] = [
                'type' => 'image',
                'media' => [['url' => (string) $payload['image_url']]],
                'alt_text' => Str::limit((string) $post->title, 180),
            ];
        }
        $contentBlocks[] = [
            'type' => 'text',
            'subtype' => 'heading2',
            'text' => (string) $post->title,
        ];
        $contentBlocks[] = [
            'type' => 'text',
            'text' => (string) ($post->excerpt ?: Str::limit(strip_tags((string) $post->content), 280)),
        ];
        $contentBlocks[] = [
            'type' => 'link',
            'url' => (string) $payload['url'],
            'title' => (string) $post->title,
            'description' => Str::limit((string) ($post->excerpt ?: ''), 200),
        ];

        $tags = array_slice(array_values(array_filter(is_array($payload['tags'] ?? null) ? $payload['tags'] : [])), 0, 10);
        if ($post->category) {
            array_unshift($tags, (string) $post->category);
        }
        $tagsCsv = implode(',', array_unique($tags));

        $body = [
            'content' => $contentBlocks,
            'tags' => $tagsCsv,
            'source_url' => (string) ($payload['canonical_url'] ?: $payload['url']),
            'state' => 'published',
        ];

        $tokenSecret = $account->credential('token_secret');
        $consumerKey = $account->publicValue('client_id');
        $consumerSecret = $account->credential('client_secret');
        $accessToken = $account->credential('access_token');

        if ($tokenSecret !== '' && $consumerKey !== '' && $consumerSecret !== '' && $accessToken !== '') {
            $auth = self::buildOAuth1Header('POST', $endpoint, [], $consumerKey, $consumerSecret, $accessToken, $tokenSecret);
            $res = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders(['Authorization' => $auth, 'Accept' => 'application/json'])
                ->post($endpoint, $body);
        } else {
            $accessToken = $this->maybeRefreshOAuth2($account, 'https://api.tumblr.com/v2/oauth2/token');
            if ($accessToken === '') {
                return $this->fail(null, 'Missing Tumblr OAuth2 access token (or OAuth1 keys).');
            }
            $res = Http::timeout(self::TIMEOUT_SECONDS)
                ->withToken($accessToken)
                ->acceptJson()
                ->post($endpoint, $body);
        }

        if ($res->successful() && ($res->json('response.id_string') || $res->json('response.id'))) {
            $extId = (string) ($res->json('response.id_string') ?: $res->json('response.id'));
            $host = str_contains($blogId, '.') ? $blogId : "{$blogId}.tumblr.com";

            return $this->ok($res->status(), $extId, "https://{$host}/post/{$extId}", $res->body());
        }

        $err = (string) ($res->json('errors.0.detail') ?: $res->json('meta.msg', 'Tumblr API v2 error.'));

        return $this->fail($res->status(), $err, $res->body());
    }

    private function sendTwitter(SocialAutopostAccount $account, array $payload): array
    {
        $endpoint = 'https://api.x.com/2/tweets';
        $body = ['text' => (string) $payload['caption']];

        $tokenSecret = $account->credential('token_secret');
        $consumerKey = $account->publicValue('client_id');
        $consumerSecret = $account->credential('client_secret');
        $accessToken = $account->credential('access_token');

        if ($tokenSecret !== '' && $consumerKey !== '' && $consumerSecret !== '' && $accessToken !== '') {
            $auth = self::buildOAuth1Header('POST', $endpoint, [], $consumerKey, $consumerSecret, $accessToken, $tokenSecret);
            $res = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders(['Authorization' => $auth])
                ->acceptJson()
                ->post($endpoint, $body);
        } else {
            $accessToken = $this->maybeRefreshOAuth2($account, 'https://api.x.com/2/oauth2/token', useBasicAuth: true);
            if ($accessToken === '') {
                return $this->fail(null, 'Missing X (Twitter) access token or OAuth 1.0a keys.');
            }
            $res = Http::timeout(self::TIMEOUT_SECONDS)
                ->withToken($accessToken)
                ->acceptJson()
                ->post($endpoint, $body);
        }

        if ($res->successful() && $res->json('data.id')) {
            $id = (string) $res->json('data.id');

            return $this->ok($res->status(), $id, "https://x.com/i/web/status/{$id}", $res->body());
        }

        $err = (string) ($res->json('detail') ?: $res->json('title', 'X API v2 error.'));

        return $this->fail($res->status(), $err, $res->body());
    }

    private function sendLinkedin(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $author = $account->publicValue('author_urn');
        $token = $account->credential('access_token');
        if ($author === '' || $token === '') {
            return $this->fail(null, 'Missing LinkedIn Author URN or Access Token.');
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->withHeaders(['X-Restli-Protocol-Version' => '2.0.0'])
            ->post('https://api.linkedin.com/v2/ugcPosts', [
                'author' => $author,
                'lifecycleState' => 'PUBLISHED',
                'specificContent' => [
                    'com.linkedin.ugc.ShareContent' => [
                        'shareCommentary' => ['text' => Str::limit((string) $payload['caption'], 2800, '…')],
                        'shareMediaCategory' => 'ARTICLE',
                        'media' => [[
                            'status' => 'READY',
                            'description' => ['text' => Str::limit((string) ($post->excerpt ?: ''), 250)],
                            'originalUrl' => (string) $payload['url'],
                            'title' => ['text' => Str::limit((string) $post->title, 195)],
                        ]],
                    ],
                ],
                'visibility' => [
                    'com.linkedin.ugc.MemberNetworkVisibility' => 'PUBLIC',
                ],
            ]);

        if ($res->successful()) {
            $id = (string) ($res->json('id') ?: $res->header('x-restli-id', ''));
            $extUrl = $id !== '' ? 'https://www.linkedin.com/feed/update/'.rawurlencode($id) : null;

            return $this->ok($res->status(), $id, $extUrl, $res->body());
        }

        return $this->fail($res->status(), (string) $res->json('message', 'LinkedIn API error.'), $res->body());
    }

    private function sendPinterest(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $boardId = $account->publicValue('board_id');
        $token = $account->credential('access_token');
        if ($boardId === '' || $token === '') {
            return $this->fail(null, 'Missing Pinterest Board ID or Access Token.');
        }
        if (empty($payload['image_url'])) {
            return $this->fail(null, 'Pinterest Pin requires a public HTTPS image URL.');
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->post('https://api.pinterest.com/v5/pins', [
                'board_id' => $boardId,
                'title' => Str::limit((string) $post->title, 98),
                'description' => Str::limit((string) $payload['caption'], 495, '…'),
                'link' => (string) $payload['url'],
                'alt_text' => Str::limit((string) $post->title, 180),
                'media_source' => [
                    'source_type' => 'image_url',
                    'url' => (string) $payload['image_url'],
                ],
            ]);

        if ($res->successful() && $res->json('id')) {
            $id = (string) $res->json('id');

            return $this->ok($res->status(), $id, "https://www.pinterest.com/pin/{$id}/", $res->body());
        }

        return $this->fail($res->status(), (string) $res->json('message', 'Pinterest API v5 error.'), $res->body());
    }

    private function sendReddit(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $sr = preg_replace('#^/?r/#i', '', $account->publicValue('subreddit'));
        if (! is_string($sr) || $sr === '') {
            return $this->fail(null, 'Missing target subreddit name.');
        }

        $token = $this->maybeRefreshOAuth2($account, 'https://www.reddit.com/api/v1/access_token', useBasicAuth: true, userAgent: 'RemitovaBlogAutopost/1.0');
        if ($token === '') {
            return $this->fail(null, 'Missing Reddit OAuth access/refresh token.');
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->withHeaders(['User-Agent' => 'RemitovaBlogAutopost/1.0'])
            ->asForm()
            ->post('https://oauth.reddit.com/api/submit', [
                'api_type' => 'json',
                'sr' => $sr,
                'kind' => 'link',
                'title' => Str::limit((string) $post->title, 295),
                'url' => (string) $payload['url'],
                'resubmit' => 'true',
                'sendreplies' => 'false',
            ]);

        $errors = $res->json('json.errors');
        if ($res->successful() && empty($errors)) {
            $id = (string) $res->json('json.data.id', '');
            $extUrl = (string) ($res->json('json.data.url') ?: '') ?: null;

            return $this->ok($res->status(), $id, $extUrl, $res->body());
        }

        $msg = is_array($errors) && isset($errors[0][1]) ? (string) $errors[0][1] : 'Reddit submit API error.';

        return $this->fail($res->status(), $msg, $res->body());
    }

    private function sendMedium(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $token = $account->credential('access_token');
        if ($token === '') {
            return $this->fail(null, 'Missing Medium integration token.');
        }

        $authorId = $account->publicValue('author_id');
        if ($authorId === '') {
            $me = Http::timeout(self::TIMEOUT_SECONDS)->withToken($token)->get('https://api.medium.com/v1/me');
            if (! $me->successful() || ! $me->json('data.id')) {
                return $this->fail($me->status(), 'Could not auto-detect Medium Author ID via /v1/me.', $me->body());
            }
            $authorId = (string) $me->json('data.id');
            $cfg = is_array($account->public_config) ? $account->public_config : [];
            $cfg['author_id'] = $authorId;
            $account->forceFill(['public_config' => $cfg])->save();
        }

        $status = in_array($account->publicValue('publish_status'), ['public', 'draft', 'unlisted'], true)
            ? $account->publicValue('publish_status')
            : 'public';
        $canonical = (string) ($payload['canonical_url'] ?: $payload['url']);

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->post('https://api.medium.com/v1/users/'.rawurlencode($authorId).'/posts', [
                'title' => (string) $post->title,
                'contentFormat' => 'html',
                'content' => '<h1>'.e((string) $post->title).'</h1>'.(string) $post->content.'<p><em>Originally published at <a href="'.e($canonical).'">'.e($canonical).'</a>.</em></p>',
                'canonicalUrl' => $canonical,
                'tags' => array_slice(array_values(array_filter(is_array($payload['tags'] ?? null) ? $payload['tags'] : [])), 0, 5),
                'publishStatus' => $status,
            ]);

        return $res->successful() && $res->json('data.id')
            ? $this->ok($res->status(), (string) $res->json('data.id'), (string) ($res->json('data.url') ?: '') ?: null, $res->body())
            : $this->fail($res->status(), (string) $res->json('errors.0.message', 'Medium API error.'), $res->body());
    }

    private function sendBlogger(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $blogId = $account->publicValue('blog_id');
        if ($blogId === '') {
            return $this->fail(null, 'Missing Google Blogger Blog ID.');
        }

        $token = $this->maybeRefreshOAuth2($account, 'https://oauth2.googleapis.com/token');
        if ($token === '') {
            return $this->fail(null, 'Missing Google OAuth access/refresh token.');
        }

        $imgHtml = ($account->include_image && ! empty($payload['image_url']))
            ? '<p><img src="'.e((string) $payload['image_url']).'" alt="'.e((string) $post->title).'" style="max-width:100%;height:auto;"></p>'
            : '';
        $canonical = (string) ($payload['canonical_url'] ?: $payload['url']);

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->post('https://www.googleapis.com/blogger/v3/blogs/'.rawurlencode($blogId).'/posts/', [
                'kind' => 'blogger#post',
                'title' => (string) $post->title,
                'content' => $imgHtml.(string) $post->content.'<p><a href="'.e($canonical).'">Read the original guide here ↗</a></p>',
                'labels' => array_values(array_filter(array_slice(array_merge([$post->category], is_array($payload['tags'] ?? null) ? $payload['tags'] : []), 0, 8))),
            ]);

        return $res->successful() && $res->json('id')
            ? $this->ok($res->status(), (string) $res->json('id'), (string) ($res->json('url') ?: '') ?: null, $res->body())
            : $this->fail($res->status(), (string) $res->json('error.message', 'Blogger API v3 error.'), $res->body());
    }

    private function sendWhatsapp(SocialAutopostAccount $account, array $payload): array
    {
        $phoneId = $account->publicValue('phone_number_id');
        $to = preg_replace('/[^0-9]/', '', $account->publicValue('recipient_phone'));
        $token = $account->credential('access_token');
        if ($phoneId === '' || ! is_string($to) || $to === '' || $token === '') {
            return $this->fail(null, 'Missing WhatsApp Phone Number ID, recipient phone, or token.');
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->post('https://graph.facebook.com/v21.0/'.rawurlencode($phoneId).'/messages', [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'text',
                'text' => [
                    'preview_url' => true,
                    'body' => Str::limit((string) $payload['caption'], 1500, '…'),
                ],
            ]);

        return $res->successful() && $res->json('messages.0.id')
            ? $this->ok($res->status(), (string) $res->json('messages.0.id'), null, $res->body())
            : $this->fail($res->status(), (string) $res->json('error.message', 'WhatsApp Cloud API error.'), $res->body());
    }

    private function sendVk(SocialAutopostAccount $account, array $payload): array
    {
        $ownerId = $account->publicValue('owner_id');
        $token = $account->credential('access_token');
        if ($ownerId === '' || $token === '') {
            return $this->fail(null, 'Missing VK owner_id or access token.');
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->asForm()
            ->post('https://api.vk.com/method/wall.post', [
                'owner_id' => $ownerId,
                'from_group' => str_starts_with($ownerId, '-') ? 1 : 0,
                'message' => (string) $payload['caption'],
                'attachments' => (string) $payload['url'],
                'access_token' => $token,
                'v' => '5.199',
            ]);

        if ($res->successful() && $res->json('response.post_id')) {
            $postId = (string) $res->json('response.post_id');

            return $this->ok($res->status(), $postId, "https://vk.com/wall{$ownerId}_{$postId}", $res->body());
        }

        return $this->fail($res->status(), (string) $res->json('error.error_msg', 'VK wall.post API error.'), $res->body());
    }

    private function sendTiktok(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $token = $account->credential('access_token');
        if ($token === '') {
            return $this->fail(null, 'Missing TikTok OAuth Access Token (tip: switch to Easy Webhook Bridge for 1-minute Make/Buffer setup).');
        }
        if (empty($payload['image_url'])) {
            return $this->fail(null, 'TikTok photo post requires a public HTTPS image URL.');
        }

        $privacy = in_array($account->publicValue('privacy_level'), ['PUBLIC_TO_EVERYONE', 'MUTUAL_FOLLOW_FRIENDS', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY'], true)
            ? $account->publicValue('privacy_level')
            : 'SELF_ONLY';

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->post('https://open.tiktokapis.com/v2/post/publish/content/init/', [
                'post_info' => [
                    'title' => Str::limit((string) $post->title, 90),
                    'description' => Str::limit((string) $payload['caption'], 2100, '…'),
                    'privacy_level' => $privacy,
                ],
                'source_info' => [
                    'source' => 'PULL_FROM_URL',
                    'photo_cover_index' => 0,
                    'photo_images' => [(string) $payload['image_url']],
                ],
                'post_mode' => 'DIRECT_POST',
                'media_type' => 'PHOTO',
            ]);

        if ($res->successful() && $res->json('data.publish_id')) {
            return $this->ok($res->status(), (string) $res->json('data.publish_id'), null, $res->body());
        }

        return $this->fail($res->status(), (string) $res->json('error.message', 'TikTok Content Posting API error.'), $res->body());
    }

    private function sendGoogleBusiness(SocialAutopostAccount $account, BlogPost $post, array $payload): array
    {
        $loc = ltrim($account->publicValue('location_name'), '/');
        if ($loc === '') {
            return $this->fail(null, 'Missing Google Business location resource name (tip: switch to Easy Webhook Bridge).');
        }
        $token = $this->maybeRefreshOAuth2($account, 'https://oauth2.googleapis.com/token');
        if ($token === '') {
            return $this->fail(null, 'Missing Google Business OAuth access/refresh token.');
        }

        $body = [
            'languageCode' => 'en',
            'summary' => Str::limit((string) $payload['caption'], 1400, '…'),
            'topicType' => 'STANDARD',
            'callToAction' => [
                'actionType' => 'LEARN_MORE',
                'url' => (string) $payload['url'],
            ],
        ];
        if ($account->include_image && ! empty($payload['image_url'])) {
            $body['media'] = [[
                'mediaFormat' => 'PHOTO',
                'sourceUrl' => (string) $payload['image_url'],
            ]];
        }

        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($token)
            ->post("https://mybusiness.googleapis.com/v4/{$loc}/localPosts", $body);

        return $res->successful()
            ? $this->ok($res->status(), (string) $res->json('name', ''), (string) ($res->json('searchUrl') ?: '') ?: null, $res->body())
            : $this->fail($res->status(), (string) $res->json('error.message', 'Google Business Profile API error.'), $res->body());
    }

    /**
     * Universal Easy Webhook Bridge (Make.com, Zapier, IFTTT, Pabbly, n8n, Buffer/Custom, or any platform override).
     */
    private function sendWebhookBridge(SocialAutopostAccount $account, BlogPost $post, array $payload, bool $isTest): array
    {
        $webhookUrl = $account->credential('bridge_webhook_url');
        $v = self::validateOutboundUrl($webhookUrl);
        if (! $v['ok']) {
            return $this->fail(null, (string) $v['error']);
        }

        $brand = BrandingConfig::site();
        $isIfttt = $account->platform === 'ifttt' || str_contains(strtolower($webhookUrl), 'maker.ifttt.com');

        if ($isIfttt) {
            $body = [
                'value1' => (string) $payload['caption'],
                'value2' => (string) $payload['url'],
                'value3' => (string) ($payload['image_url'] ?? ''),
            ];
        } else {
            $body = [
                'event' => $isTest ? 'social_autopost.test' : 'blog.published',
                'is_test' => $isTest,
                'platform' => (string) $account->platform,
                'platform_name' => (string) ($account->platformMeta()['name'] ?? $account->platform),
                'account_label' => (string) $account->label,
                'sent_at' => now()->toIso8601String(),
                'brand' => [
                    'name' => (string) ($brand['trade_name'] ?? 'Remitova'),
                    'country' => (string) ($brand['country_name'] ?? 'Kenya'),
                ],
                'caption' => (string) $payload['caption'],
                'hashtags' => (string) ($payload['hashtags'] ?? ''),
                'post' => [
                    'id' => $post->id,
                    'title' => (string) $post->title,
                    'slug' => (string) $post->slug,
                    'url' => (string) $payload['url'],
                    'canonical_url' => (string) ($payload['canonical_url'] ?: $payload['url']),
                    'excerpt' => (string) ($post->excerpt ?: ''),
                    'category' => (string) ($post->category ?: 'Editorial'),
                    'tags' => is_array($payload['tags'] ?? null) ? array_values($payload['tags']) : [],
                    'og_image_url' => (string) ($payload['image_url'] ?? ''),
                    'featured_image_url' => (string) ($payload['featured_image_url'] ?? ''),
                    'reading_time_minutes' => (int) ($post->reading_time_minutes ?: 3),
                    'published_at' => optional($post->published_at ?? now())->toIso8601String(),
                    'html_content' => Str::limit((string) $post->content, 12000, ''),
                ],
            ];
        }

        $jsonBody = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'RemitovaBlogAutopost/1.0',
            'X-Remitova-Event' => $isTest ? 'social_autopost.test' : 'blog.published',
            'X-Remitova-Platform' => (string) $account->platform,
            // Keep the former header names during migration so existing custom receivers continue working.
            'X-KAD-Event' => $isTest ? 'social_autopost.test' : 'blog.published',
            'X-KAD-Platform' => (string) $account->platform,
        ];

        $bearer = $account->credential('bridge_bearer_token');
        if ($bearer !== '') {
            $headers['Authorization'] = "Bearer {$bearer}";
        }
        $secret = $account->credential('bridge_signing_secret');
        if ($secret !== '') {
            $signature = 'sha256='.hash_hmac('sha256', $jsonBody, $secret);
            $headers['X-Remitova-Signature'] = $signature;
            // Retain the previous alias until external webhook receivers migrate.
            $headers['X-KAD-Signature'] = $signature;
        }

        try {
            $res = Http::timeout(self::TIMEOUT_SECONDS)
                ->withHeaders($headers)
                ->withBody($jsonBody, 'application/json')
                ->post($webhookUrl);
        } catch (Throwable $e) {
            return $this->fail(null, 'Webhook connection error: '.$e->getMessage());
        }

        if ($res->successful()) {
            $extId = (string) ($res->json('id') ?: $res->json('request_id') ?: '');
            $extUrl = (string) ($res->json('url') ?: '') ?: null;

            return $this->ok($res->status(), $extId, $extUrl, $res->body());
        }

        return $this->fail($res->status(), 'Webhook endpoint returned HTTP '.$res->status().'.', $res->body());
    }

    // =========================================================================
    // TEST & TOKEN REFRESH HELPERS
    // =========================================================================

    private function maybeRefreshOAuth2(
        SocialAutopostAccount $account,
        string $tokenUrl,
        bool $useBasicAuth = false,
        ?string $userAgent = null
    ): string {
        $current = $account->credential('access_token');
        $refresh = $account->credential('refresh_token');
        $clientId = $account->publicValue('client_id');
        $clientSecret = $account->credential('client_secret');

        $needsRefresh = $current === ''
            || ($account->oauth_expires_at !== null && $account->oauth_expires_at->copy()->subMinutes(5)->isPast());

        if (! $needsRefresh || $refresh === '' || $clientId === '' || $clientSecret === '') {
            return $current;
        }

        $req = Http::timeout(self::TIMEOUT_SECONDS)->asForm();
        if ($userAgent) {
            $req = $req->withHeaders(['User-Agent' => $userAgent]);
        }
        $params = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
        ];
        if ($useBasicAuth) {
            $req = $req->withBasicAuth($clientId, $clientSecret);
        } else {
            $params['client_id'] = $clientId;
            $params['client_secret'] = $clientSecret;
        }

        $res = $req->post($tokenUrl, $params);
        if ($res->successful() && $res->json('access_token')) {
            $newToken = (string) $res->json('access_token');
            $update = ['access_token' => $newToken];
            if ($res->json('refresh_token')) {
                $update['refresh_token'] = (string) $res->json('refresh_token');
            }
            $account->mergeCredentials($update);
            $expiresIn = (int) $res->json('expires_in', 0);
            if ($expiresIn > 0) {
                $account->oauth_expires_at = now()->addSeconds($expiresIn);
            }
            $account->save();

            return $newToken;
        }

        return $current;
    }

    private function checkGet(string $url, array $headers, callable $okCheck, callable $okMsg): array
    {
        $res = Http::timeout(self::TIMEOUT_SECONDS)->withHeaders($headers)->get($url);
        if ($okCheck($res)) {
            return ['ok' => true, 'http_status' => $res->status(), 'message' => (string) $okMsg($res)];
        }

        return ['ok' => false, 'http_status' => $res->status(), 'message' => 'HTTP '.$res->status().': '.Str::limit(trim($res->body()), 220)];
    }

    private function checkValidatedGet(string $url, array $headers, callable $okMsg): array
    {
        $v = self::validateOutboundUrl($url);
        if (! $v['ok']) {
            return ['ok' => false, 'http_status' => null, 'message' => (string) $v['error']];
        }

        return $this->checkGet($url, $headers, static fn (Response $r) => $r->successful(), $okMsg);
    }

    private function testSlackWebhook(SocialAutopostAccount $account): array
    {
        $url = $account->credential('webhook_url');
        $v = self::validateOutboundUrl($url);
        if (! $v['ok']) {
            return ['ok' => false, 'http_status' => null, 'message' => (string) $v['error']];
        }
        $brand = BrandingConfig::site()['trade_name'] ?? 'Blog';
        $res = Http::timeout(self::TIMEOUT_SECONDS)->post($url, ['text' => "✅ {$brand} Blog Social Autopost connected!"]);

        return [
            'ok' => $res->successful(),
            'http_status' => $res->status(),
            'message' => $res->successful() ? 'Slack webhook delivered test message.' : 'Slack returned HTTP '.$res->status().'.',
        ];
    }

    private function testBluesky(SocialAutopostAccount $account): array
    {
        $pds = rtrim($account->publicValue('pds_url') ?: 'https://bsky.social', '/');
        $v = self::validateOutboundUrl($pds);
        if (! $v['ok']) {
            return ['ok' => false, 'http_status' => null, 'message' => (string) $v['error']];
        }
        $res = Http::timeout(self::TIMEOUT_SECONDS)->post("{$pds}/xrpc/com.atproto.server.createSession", [
            'identifier' => ltrim($account->publicValue('handle'), '@'),
            'password' => $account->credential('app_password'),
        ]);

        return [
            'ok' => $res->successful() && (bool) $res->json('accessJwt'),
            'http_status' => $res->status(),
            'message' => $res->successful()
                ? 'Authenticated Bluesky handle @'.$res->json('handle', $account->publicValue('handle')).'.'
                : (string) $res->json('message', 'Bluesky auth failed (HTTP '.$res->status().').'),
        ];
    }

    private function testHashnode(SocialAutopostAccount $account): array
    {
        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withHeaders(['Authorization' => $account->credential('access_token')])
            ->post('https://gql.hashnode.com', ['query' => '{ me { username } }']);
        $user = $res->json('data.me.username');

        return [
            'ok' => $res->successful() && ! empty($user),
            'http_status' => $res->status(),
            'message' => ! empty($user) ? "Connected Hashnode user @{$user}." : 'Hashnode auth failed (HTTP '.$res->status().').',
        ];
    }

    private function testWordpress(SocialAutopostAccount $account): array
    {
        $siteUrl = rtrim($account->publicValue('site_url'), '/');
        $v = self::validateOutboundUrl($siteUrl);
        if (! $v['ok']) {
            return ['ok' => false, 'http_status' => null, 'message' => (string) $v['error']];
        }
        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withBasicAuth($account->publicValue('username'), $account->credential('app_password'))
            ->get("{$siteUrl}/wp-json/wp/v2/users/me");

        return [
            'ok' => $res->successful(),
            'http_status' => $res->status(),
            'message' => $res->successful()
                ? 'Connected WordPress user: '.$res->json('name', $account->publicValue('username')).'.'
                : (string) $res->json('message', 'WordPress auth failed (HTTP '.$res->status().').'),
        ];
    }

    private function testGhost(SocialAutopostAccount $account): array
    {
        $siteUrl = rtrim($account->publicValue('site_url'), '/');
        $v = self::validateOutboundUrl($siteUrl);
        if (! $v['ok']) {
            return ['ok' => false, 'http_status' => null, 'message' => (string) $v['error']];
        }
        $jwt = self::buildGhostJwt($account->credential('admin_api_key'));
        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withHeaders(['Authorization' => "Ghost {$jwt}"])
            ->get("{$siteUrl}/ghost/api/admin/site/");

        return [
            'ok' => $res->successful(),
            'http_status' => $res->status(),
            'message' => $res->successful()
                ? 'Connected Ghost publication: '.$res->json('site.title', 'verified').'.'
                : (string) $res->json('errors.0.message', 'Ghost auth failed (HTTP '.$res->status().').'),
        ];
    }

    private function testTumblr(SocialAutopostAccount $account): array
    {
        $blogId = preg_replace('#^https?://#i', '', rtrim($account->publicValue('blog_identifier'), '/'));
        $endpoint = 'https://api.tumblr.com/v2/user/info';
        $tokenSecret = $account->credential('token_secret');
        if ($tokenSecret !== '' && $account->publicValue('client_id') !== '' && $account->credential('client_secret') !== '') {
            $auth = self::buildOAuth1Header('GET', $endpoint, [], $account->publicValue('client_id'), $account->credential('client_secret'), $account->credential('access_token'), $tokenSecret);
            $res = Http::timeout(self::TIMEOUT_SECONDS)->withHeaders(['Authorization' => $auth])->get($endpoint);
        } else {
            $tok = $this->maybeRefreshOAuth2($account, 'https://api.tumblr.com/v2/oauth2/token');
            $res = Http::timeout(self::TIMEOUT_SECONDS)->withToken($tok)->get($endpoint);
        }

        return [
            'ok' => $res->successful() && $res->json('response.user.name') !== null,
            'http_status' => $res->status(),
            'message' => $res->successful()
                ? 'Connected Tumblr user '.$res->json('response.user.name')." (blog: {$blogId})."
                : (string) $res->json('meta.msg', 'Tumblr auth failed (HTTP '.$res->status().').'),
        ];
    }

    private function testTwitter(SocialAutopostAccount $account): array
    {
        $endpoint = 'https://api.x.com/2/users/me';
        $tokenSecret = $account->credential('token_secret');
        if ($tokenSecret !== '' && $account->publicValue('client_id') !== '' && $account->credential('client_secret') !== '') {
            $auth = self::buildOAuth1Header('GET', $endpoint, [], $account->publicValue('client_id'), $account->credential('client_secret'), $account->credential('access_token'), $tokenSecret);
            $res = Http::timeout(self::TIMEOUT_SECONDS)->withHeaders(['Authorization' => $auth])->get($endpoint);
        } else {
            $tok = $this->maybeRefreshOAuth2($account, 'https://api.x.com/2/oauth2/token', useBasicAuth: true);
            $res = Http::timeout(self::TIMEOUT_SECONDS)->withToken($tok)->get($endpoint);
        }

        return [
            'ok' => $res->successful() && $res->json('data.username') !== null,
            'http_status' => $res->status(),
            'message' => $res->successful()
                ? 'Connected X account @'.$res->json('data.username').'.'
                : (string) ($res->json('detail') ?: 'X auth failed (HTTP '.$res->status().').'),
        ];
    }

    private function testReddit(SocialAutopostAccount $account): array
    {
        $tok = $this->maybeRefreshOAuth2($account, 'https://www.reddit.com/api/v1/access_token', useBasicAuth: true, userAgent: 'RemitovaBlogAutopost/1.0');
        $res = Http::timeout(self::TIMEOUT_SECONDS)
            ->withToken($tok)
            ->withHeaders(['User-Agent' => 'RemitovaBlogAutopost/1.0'])
            ->get('https://oauth.reddit.com/api/v1/me');

        return [
            'ok' => $res->successful() && $res->json('name') !== null,
            'http_status' => $res->status(),
            'message' => $res->successful()
                ? 'Connected Reddit u/'.$res->json('name').' → r/'.ltrim($account->publicValue('subreddit'), 'r/').'.'
                : 'Reddit auth failed (HTTP '.$res->status().').',
        ];
    }

    private function testBlogger(SocialAutopostAccount $account): array
    {
        $tok = $this->maybeRefreshOAuth2($account, 'https://oauth2.googleapis.com/token');
        $blogId = rawurlencode($account->publicValue('blog_id'));

        return $this->checkGet(
            "https://www.googleapis.com/blogger/v3/blogs/{$blogId}",
            ['Authorization' => "Bearer {$tok}"],
            static fn (Response $r) => $r->successful() && $r->json('id') !== null,
            static fn (Response $r) => 'Connected Blogger: '.$r->json('name', 'verified').'.'
        );
    }

    private function testGoogleBusiness(SocialAutopostAccount $account): array
    {
        $tok = $this->maybeRefreshOAuth2($account, 'https://oauth2.googleapis.com/token');
        $loc = ltrim($account->publicValue('location_name'), '/');

        return $this->checkGet(
            "https://mybusiness.googleapis.com/v4/{$loc}",
            ['Authorization' => "Bearer {$tok}"],
            static fn (Response $r) => $r->successful(),
            static fn (Response $r) => 'Connected Google Business location: '.$r->json('locationName', $loc).'.'
        );
    }

    private function ok(?int $status, ?string $extId, ?string $extUrl, ?string $rawBody = null): array
    {
        return [
            'ok' => true,
            'http_status' => $status,
            'external_id' => $extId !== '' ? $extId : null,
            'external_url' => $extUrl,
            'response' => $rawBody !== null ? Str::limit($rawBody, 800) : null,
            'error' => null,
        ];
    }

    private function fail(?int $status, string $error, ?string $rawBody = null): array
    {
        return [
            'ok' => false,
            'http_status' => $status,
            'external_id' => null,
            'external_url' => null,
            'response' => $rawBody !== null ? Str::limit($rawBody, 800) : null,
            'error' => Str::limit($error, 500),
        ];
    }
}
