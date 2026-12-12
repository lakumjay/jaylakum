<?php
declare(strict_types=1);

/**
 * Loads the server only config.local.php (gitignored, denied by .htaccess).
 * Returns null when it is missing or incomplete, so the installer can show
 * Gujarati setup instructions instead of a raw error.
 *
 * @return array{db_host:string,db_name:string,db_user:string,db_pass:string,db_charset:string}|null
 */
function water_config(): ?array
{
    static $config = false;
    if ($config !== false) {
        return $config;
    }
    $config = null;
    $file = __DIR__ . '/config.local.php';
    if (!is_file($file)) {
        return null;
    }
    $loaded = require $file;
    if (!is_array($loaded)) {
        return null;
    }
    foreach (['db_host', 'db_name', 'db_user', 'db_pass'] as $key) {
        if (!isset($loaded[$key]) || !is_string($loaded[$key]) || $loaded[$key] === '') {
            return null;
        }
    }
    $loaded['db_charset'] = isset($loaded['db_charset']) && is_string($loaded['db_charset']) && $loaded['db_charset'] !== ''
        ? $loaded['db_charset']
        : 'utf8mb4';
    $config = $loaded;
    return $config;
}
