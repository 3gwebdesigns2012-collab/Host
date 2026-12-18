<?php
namespace App\Support;

use App\Services\Platform\PlatformSettings;

/**
 * The RouterOS agent that reports a router's health every minute.
 *
 * RouterOS scripting has no SHA-256, so an agent cannot sign its body the way the JSON API mode does. The agent
 * therefore authenticates with the router's own heartbeat secret as a bearer token (only ever over HTTPS) and
 * proves freshness with a random nonce instead of a timestamp, which the server stores to block a replay.
 */
final class RouterHeartbeatAgent
{
    /** Name of the RouterOS script and of the scheduler entry that runs it. */
    public const NAME = 'netbill-heartbeat';

    /** The script body: System > Scripts > netbill-heartbeat > Source. */
    public static function script(int $routerId, string $token, string $baseUrl): string
    {
        $url = self::escape(rtrim($baseUrl, '/').'/api/router-heartbeat/'.$routerId);
        $token = self::escape($token);
        $brand = self::brandName();
        return implode("\n", [
            '# '.$brand.' heartbeat agent (RouterOS 7). Reports this router\'s health every minute.',
            ':local token "'.$token.'"',
            ':local url "'.$url.'"',
            ':local cpu 0',
            ':local mem 0',
            ':do {',
            '    :set cpu [/system/resource/get cpu-load]',
            '    :local total [/system/resource/get total-memory]',
            '    :local free [/system/resource/get free-memory]',
            '    :if ($total > 0) do={ :set mem (100 - (($free * 100) / $total)) }',
            '} on-error={ }',
            ':local body ("health=online&cpu_percent=" . $cpu . "&memory_percent=" . $mem)',
            ':local nonce [:rndnum from=1 to=2000000000]',
            ':do {',
            '    /tool/fetch mode=https check-certificate=yes http-method=post http-header-field="Authorization: Bearer $token,X-Router-Nonce: $nonce" http-data="$body" $url',
            '} on-error={ }',
        ]);
    }

    /** The same agent as an importable file: `/import file-name=netbill-heartbeat.rsc` (replaces an older agent). */
    public static function importFile(int $routerId, string $token, string $baseUrl): string
    {
        $brand = self::brandName();
        return implode("\n", [
            '# '.$brand.' heartbeat agent for router #'.$routerId.'. Import: /import file-name=netbill-heartbeat.rsc',
            ':if ([:len [/system/script find name='.self::NAME.']] > 0) do={ /system/script remove [find name='.self::NAME.'] }',
            ':if ([:len [/system/scheduler find name='.self::NAME.']] > 0) do={ /system/scheduler remove [find name='.self::NAME.'] }',
            '/system/script add name='.self::NAME.' policy=read,write,test source="'.self::escape(self::script($routerId, $token, $baseUrl)).'"',
            '/system/scheduler add name='.self::NAME.' interval=1m start-time=startup on-event="/system/script run '.self::NAME.'" policy=read,write,test comment="'.self::escape($brand.' heartbeat').'"',
        ])."\n";
    }

    /**
     * The two RouterOS API commands that create the agent (the server sends them for the console's one-click
     * install; an older agent is removed first). Attribute values are sent verbatim, so the multi-line source
     * needs no quoting.
     *
     * @return array<int, array{command:string, words:array<string,string>}>
     */
    public static function installCommands(int $routerId, string $token, string $baseUrl): array
    {
        return [
            ['command' => '/system/script/add', 'words' => [
                'name' => self::NAME,
                'policy' => 'read,write,test',
                'source' => self::script($routerId, $token, $baseUrl),
            ]],
            ['command' => '/system/scheduler/add', 'words' => [
                'name' => self::NAME,
                'interval' => '1m',
                'start-time' => 'startup',
                'on-event' => '/system/script run '.self::NAME,
                'policy' => 'read,write,test',
                'comment' => self::brandName().' heartbeat',
            ]],
        ];
    }

    /** Current website brand used in the descriptions shown inside RouterOS. */
    private static function brandName(): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) PlatformSettings::value('brand', 'name', 'RemitOva')));
        return $name !== '' ? mb_substr($name, 0, 64) : 'RemitOva';
    }

    /** Quote a value for a RouterOS double-quoted string. */
    private static function escape(string $value): string
    {
        return str_replace(["\\", '"', "\r", "\n"], ['\\\\', '\\"', '', '\\n'], $value);
    }
}
