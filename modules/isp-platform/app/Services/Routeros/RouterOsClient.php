<?php
namespace App\Services\Routeros;

use RuntimeException;

/**
 * Minimal, dependency-free MikroTik RouterOS API client (binary protocol, RouterOS v6/v7).
 *
 * Handles the plain-text login used since 6.43 and the challenge/response login for older builds,
 * strictly bounded reads (no infinite loops on EOF) and returns every reply as
 * ['replies' => [ [attr => value, ...], ... ], 'trap' => ?string, 'done' => bool].
 */
final class RouterOsClient
{
    private $socket = null;
    private bool $connected = false;

    public function __construct(private readonly string $host, private readonly string $username, private readonly string $password, private readonly int $port = 8728, private readonly int $timeout = 4)
    {
    }

    public function connect(): void
    {
        if ($this->connected) { return; }
        $errno = 0; $errstr = '';
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->timeout);
        if (!$socket) { throw new RouterUnreachableException("Router {$this->host}:{$this->port} unreachable ({$errstr})"); }
        stream_set_timeout($socket, $this->timeout);
        $this->socket = $socket;

        $this->writeSentence(['/login', '=name=' . $this->username, '=password=' . $this->password]);
        $result = $this->readSentence();
        if (!empty($result['trap'])) { $this->disconnect(); throw new RouterUnreachableException('Router login rejected: ' . $result['trap']); }
        if (empty($result['done'])) { $this->disconnect(); throw new RouterUnreachableException('Router login failed'); }
        // RouterOS < 6.43 replies with a challenge instead of accepting the plaintext password.
        $ret = $result['replies'][0]['ret'] ?? null;
        if (is_string($ret) && $ret !== '') {
            $challenge = pack('H*', $ret);
            $response = '00' . md5(chr(0) . $this->password . $challenge);
            $this->writeSentence(['/login', '=name=' . $this->username, '=response=' . $response]);
            $second = $this->readSentence();
            if (!empty($second['trap']) || empty($second['done'])) { $this->disconnect(); throw new RouterUnreachableException('Router challenge login rejected'); }
        }
        $this->connected = true;
    }

    /** Executes one command sentence. String keys become attribute words (=key=value) unless they start with '?' (query), int-keyed values are sent verbatim. */
    public function comm(string $command, array $words = []): array
    {
        $this->connect();
        $sentence = [$command];
        foreach ($words as $key => $value) {
            if (is_int($key)) { $sentence[] = (string)$value; continue; }
            // Attribute words are "=key=value"; query/property words ("?name=x", "?#name") keep their own prefix.
            $sentence[] = str_starts_with($key, '?') ? $key . '=' . (string)$value : '=' . $key . '=' . (string)$value;
        }
        try {
            $this->writeSentence($sentence);
            return $this->readSentence();
        } catch (\Throwable $e) {
            $this->disconnect();
            throw $e;
        }
    }

    /** Prints rows matching the given attribute filters, e.g. print('/ip/hotspot/user', ['name' => 'x']) → [['.id' => '*1', 'name' => 'x'], ...]. */
    public function print(string $path, array $filters = []): array
    {
        $words = [];
        foreach ($filters as $key => $value) { $words['?' . $key] = (string)$value; }
        $result = $this->comm($path . '/print', $words);
        if (!empty($result['trap'])) { throw new RuntimeException('Router print failed: ' . $result['trap']); }
        return $result['replies'];
    }

    public function disconnect(): void
    {
        if (is_resource($this->socket)) { @fclose($this->socket); }
        $this->socket = null;
        $this->connected = false;
    }

    public function __destruct() { $this->disconnect(); }

    private function writeSentence(array $words): void
    {
        foreach ($words as $word) { $this->writeWord((string)$word); }
        $this->writeLength(0);
    }

    private function writeWord(string $word): void
    {
        $this->writeLength(strlen($word));
        fwrite($this->socket, $word);
    }

    private function writeLength(int $length): void
    {
        if ($length < 0x80) { fwrite($this->socket, chr($length)); return; }
        if ($length < 0x4000) { fwrite($this->socket, chr(($length >> 8) | 0x80) . chr($length & 0xFF)); return; }
        if ($length < 0x200000) { fwrite($this->socket, chr(($length >> 16) | 0xC0) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF)); return; }
        if ($length < 0x10000000) { fwrite($this->socket, chr(($length >> 24) | 0xE0) . chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF)); return; }
        fwrite($this->socket, chr(0xF0) . chr(($length >> 24) & 0xFF) . chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF));
    }

    private function readLength(): int
    {
        $byte = $this->readBytes(1);
        $first = ord($byte);
        if (($first & 0x80) === 0) { return $first; }
        if (($first & 0xC0) === 0x80) { return (($first & ~0xC0) << 8) + ord($this->readBytes(1)); }
        if (($first & 0xE0) === 0xC0) { $n = $first & ~0xE0; foreach (str_split($this->readBytes(2)) as $b) { $n = ($n << 8) + ord($b); } return $n; }
        if (($first & 0xF0) === 0xE0) { $n = $first & ~0xF0; foreach (str_split($this->readBytes(3)) as $b) { $n = ($n << 8) + ord($b); } return $n; }
        $n = 0; foreach (str_split($this->readBytes(4)) as $b) { $n = ($n << 8) + ord($b); } return $n;
    }

    private function readBytes(int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($this->socket, $length - strlen($data));
            if ($chunk === false || $chunk === '') { throw new RouterUnreachableException('Router closed the connection'); }
            $data .= $chunk;
        }
        return $data;
    }

    private function readWord(): ?string
    {
        $length = $this->readLength();
        return $length === 0 ? null : $this->readBytes($length);
    }

    /** Reads one reply (many sentences) until !done / !fatal; returns structured output. */
    private function readSentence(): array
    {
        $replies = []; $trap = null; $done = false; $current = [];
        while (true) {
            $word = $this->readWord();
            if ($word === null) { if ($current) { $replies[] = $current; $current = []; } continue; }
            if ($word === '!done') { if ($current) { $replies[] = $current; } $done = true; break; }
            if ($word === '!fatal') { throw new RouterUnreachableException('Router reported a fatal API error'); }
            if ($word === '!trap') { $current = ['!trap' => true]; continue; }
            if (str_starts_with($word, '=')) {
                [$key, $value] = explode('=', substr($word, 1), 2) + [1 => ''];
                if (isset($current['!trap'])) { $trap = ($trap ? $trap . '; ' : '') . $key . ': ' . $value; $current = []; continue; }
                $current[$key] = $value;
                continue;
            }
            if (str_starts_with($word, '!')) { continue; }
            $current[] = $word;
        }
        return ['replies' => $replies, 'trap' => $trap, 'done' => $done];
    }
}
