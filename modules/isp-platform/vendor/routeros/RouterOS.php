<?php
/**
 * NetFlow ISP - Pure PHP MikroTik RouterOS API Socket Client
 * Fully self-contained. No Composer or third-party dependencies required.
 * Implements RouterOS API protocol v6.43+ and legacy challenge-response.
 */

namespace NetFlow\RouterOS;

class RouterOSClient {
    private $socket = null;
    private bool $connected = false;
    private int $timeout = 5;
    private int $port = 8728;
    private string $host;
    private string $username;
    private string $password;

    public function __construct(string $host, string $username, string $password, int $port = 8728, int $timeout = 5) {
        $this->host = $host;
        $this->username = $username;
        $this->password = $password;
        $this->port = $port;
        $this->timeout = $timeout;
    }

    public function connect(): bool {
        $errno = 0;
        $errstr = '';
        $this->socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->timeout);

        if (!$this->socket) {
            return false;
        }

        stream_set_timeout($this->socket, $this->timeout);

        // RouterOS 6.43+ login negotiation
        $this->writeWord('/login');
        $this->writeWord('=name=' . $this->username);
        $this->writeWord('=password=' . $this->password);
        $this->writeWord(''); // Word terminator

        $response = $this->readResponse();

        if (isset($response['!done'])) {
            // Check for challenge response (RouterOS < 6.43)
            if (isset($response['!done']['ret'])) {
                $challenge = pack('H*', $response['!done']['ret']);
                $md = md5(chr(0) . $this->password . $challenge);
                $this->writeWord('/login');
                $this->writeWord('=name=' . $this->username);
                $this->writeWord('=response=00' . $md);
                $this->writeWord('');
                $res2 = $this->readResponse();
                if (isset($res2['!done'])) {
                    $this->connected = true;
                    return true;
                }
                return false;
            }
            $this->connected = true;
            return true;
        }

        return false;
    }

    public function comm(string $command, array $params = []): array {
        if (!$this->connected) {
            if (!$this->connect()) {
                return ['!trap' => [['message' => 'Unable to connect to router socket']]];
            }
        }

        $this->writeWord($command);
        foreach ($params as $key => $val) {
            if (is_numeric($key)) {
                $this->writeWord($val);
            } else {
                $this->writeWord('=' . $key . '=' . $val);
            }
        }
        $this->writeWord('');

        return $this->readResponse();
    }

    private function writeWord(string $word): void {
        $len = strlen($word);
        $this->writeLength($len);
        fwrite($this->socket, $word);
    }

    private function writeLength(int $len): void {
        if ($len < 0x80) {
            fwrite($this->socket, chr($len));
        } elseif ($len < 0x4000) {
            $len |= 0x8000;
            fwrite($this->socket, chr(($len >> 8) & 0xFF) . chr($len & 0xFF));
        } elseif ($len < 0x200000) {
            $len |= 0xC00000;
            fwrite($this->socket, chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF));
        } elseif ($len < 0x10000000) {
            $len |= 0xE0000000;
            fwrite($this->socket, chr(($len >> 24) & 0xFF) . chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF));
        } else {
            fwrite($this->socket, chr(0xF0) . chr(($len >> 24) & 0xFF) . chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF));
        }
    }

    private function readResponse(): array {
        $result = [];
        $currentType = null;
        $currentRecord = [];

        while (true) {
            $word = $this->readWord();
            if ($word === null || $word === '') {
                if ($currentType) {
                    $result[$currentType][] = $currentRecord;
                    if ($currentType === '!done' || $currentType === '!fatal') {
                        break;
                    }
                    $currentType = null;
                    $currentRecord = [];
                }
                continue;
            }

            if (str_starts_with($word, '!')) {
                $currentType = $word;
            } elseif (str_starts_with($word, '=')) {
                $parts = explode('=', substr($word, 1), 2);
                $key = $parts[0];
                $val = $parts[1] ?? '';
                $currentRecord[$key] = $val;
            }
        }

        return $result;
    }

    private function readWord(): ?string {
        $byte = fread($this->socket, 1);
        if ($byte === false || strlen($byte) === 0) {
            return null;
        }

        $len = ord($byte);
        if (($len & 0x80) === 0x00) {
            // single byte
        } elseif (($len & 0xC0) === 0x80) {
            $len &= ~0x80;
            $len = ($len << 8) + ord(fread($this->socket, 1));
        } elseif (($len & 0xE0) === 0xC0) {
            $len &= ~0xC0;
            $len = ($len << 8) + ord(fread($this->socket, 1));
            $len = ($len << 8) + ord(fread($this->socket, 1));
        } elseif (($len & 0xF0) === 0xE0) {
            $len &= ~0xE0;
            $len = ($len << 8) + ord(fread($this->socket, 1));
            $len = ($len << 8) + ord(fread($this->socket, 1));
            $len = ($len << 8) + ord(fread($this->socket, 1));
        } elseif ($len === 0xF0) {
            $len = ord(fread($this->socket, 1));
            $len = ($len << 8) + ord(fread($this->socket, 1));
            $len = ($len << 8) + ord(fread($this->socket, 1));
            $len = ($len << 8) + ord(fread($this->socket, 1));
        }

        if ($len === 0) {
            return '';
        }

        $received = '';
        while (strlen($received) < $len) {
            $chunk = fread($this->socket, $len - strlen($received));
            if ($chunk === false) break;
            $received .= $chunk;
        }

        return $received;
    }

    public function disconnect(): void {
        if ($this->socket) {
            @fclose($this->socket);
            $this->socket = null;
            $this->connected = false;
        }
    }

    public function __destruct() {
        $this->disconnect();
    }
}
