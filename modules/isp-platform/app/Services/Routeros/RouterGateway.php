<?php
namespace App\Services\Routeros;

/** Abstraction over one MikroTik router so provisioning logic is testable without network I/O. */
interface RouterGateway
{
    /** @param array<string,string>|array<int,string> $words */
    public function comm(string $command, array $words = []): array;

    /** @return array<int, array<string,string>> */
    public function print(string $path, array $filters = []): array;

    public function name(): string;

    /** Full running configuration as RouterOS script text (`/export`), secrets masked by default. */
    public function export(bool $hideSensitive = true): string;
}
