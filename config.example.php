<?php
// Copy this file to config.php on the server and fill it in. Never commit config.php.
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'nexstlrg_cypy',
        'user' => 'CHANGE_ME',
        'pass' => 'CHANGE_ME',
    ],
    'timezone' => 'Africa/Nairobi',
    // Only needed for a brand-new database with no users: a random string of 32+ characters.
    'setup_key' => 'REPLACE_WITH_A_LONG_RANDOM_STRING',
];
