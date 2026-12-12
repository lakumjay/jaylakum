<?php
declare(strict_types=1);

// Copy this file to config.local.php on the server only and fill in the
// MySQL details from cPanel. config.local.php is gitignored and must
// never be committed.
return [
    'db_host' => 'localhost',
    'db_name' => 'YOUR_DATABASE_NAME',
    'db_user' => 'YOUR_DATABASE_USER',
    'db_pass' => 'YOUR_DATABASE_PASSWORD',
    'db_charset' => 'utf8mb4',
];
