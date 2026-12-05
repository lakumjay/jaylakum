<?php
// Sanket Tuition Classes SaaS - configuration.
// Priority: config.local.php (not in git) > environment variables > defaults below.
// On cPanel: copy config.example.php to config.local.php and fill your MySQL details.
if (file_exists(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

define('APP_NAME', 'Sanket Tuition Classes');
define('APP_URL', getenv('APP_URL') ?: 'https://sanket.jaylakum.com');

if (!defined('DB_DRIVER')) define('DB_DRIVER', getenv('DB_DRIVER') ?: 'mysql'); // mysql | sqlite
if (!defined('DB_HOST'))   define('DB_HOST',   getenv('DB_HOST')   ?: 'localhost');
if (!defined('DB_NAME'))   define('DB_NAME',   getenv('DB_NAME')   ?: 'sanket_saas');
if (!defined('DB_USER'))   define('DB_USER',   getenv('DB_USER')   ?: 'root');
if (!defined('DB_PASS'))   define('DB_PASS',   getenv('DB_PASS')   ?: '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
if (!defined('DB_SQLITE_PATH')) define('DB_SQLITE_PATH', getenv('DB_SQLITE_PATH') ?: __DIR__ . '/sanket.sqlite');

// Uploads
define('UPLOAD_DIR', __DIR__ . '/uploads');
define('UPLOAD_MAX_MB', 5);
define('UPLOAD_ALLOWED', ['jpg','jpeg','png','pdf','docx']);
