<?php

// Test-only key and isolation; never borrow a live application's encryption key.
$key = 'base64:'.base64_encode(random_bytes(32));
foreach (['APP_KEY' => $key, 'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'PAPAN_PUSH_ENABLED' => 'false'] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}
require dirname(__DIR__).'/vendor/autoload.php';
