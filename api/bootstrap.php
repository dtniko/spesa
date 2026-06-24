<?php

// Load .env if present (overrides nothing if the env var is already set by the shell)
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line !== '' && !str_starts_with($line, '#') && str_contains($line, '=')) {
            [$key, $val] = explode('=', $line, 2);
            $key = trim($key);
            if (getenv($key) === false) { // don't override shell env
                putenv("{$key}=" . trim($val));
            }
        }
    }
}

require_once __DIR__ . '/FileCache.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PromoQuiConnector.php';
