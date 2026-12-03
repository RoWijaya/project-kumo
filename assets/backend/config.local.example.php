<?php
declare(strict_types=1);

// Copy to config.local.php for local development. Keep the copy outside Git.
return [
    'database' => [
        'host' => '127.0.0.1',
        'username' => 'root',
        'password' => '',
        'name' => 'users',
    ],
    'base_url' => 'http://localhost/Kumo',
    'mail_from' => '',
    'smtp' => [
        'host' => '',
        'port' => 587,
        'encryption' => 'tls',
        'username' => '',
        'password' => '',
    ],
    'google' => [
        'client_id' => '',
        'client_secret' => '',
        'redirect_uri' => '',
    ],
];
