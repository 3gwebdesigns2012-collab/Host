<?php

return [
    // Fail closed by default: files remain private and unavailable to customers until
    // an administrator enables and configures a scanner.
    'scanning_enabled' => (bool) env('REMITOVA_FILE_SCANNING_ENABLED', false),
    'scanner_binary' => (string) env('REMITOVA_FILE_SCANNER_BINARY', 'clamdscan'),
    'scanner_timeout_seconds' => (int) env('REMITOVA_FILE_SCANNER_TIMEOUT', 25),
];
