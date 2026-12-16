<?php
/**
 * Copy this file to config.local.php and fill in your own values.
 * config.local.php is private to this machine — never commit or upload it.
 */
return [
    'debug' => true,

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'gymsathi',
        'user' => 'root',
        'pass' => 'YOUR_MYSQL_PASSWORD',
    ],

    'support_phone' => '9XXXXXXXXX',

    // When the site is live (see README → "Before going live"):
    // 'app_url'      => 'https://yourdomain.in',
    // 'push_subject' => 'mailto:support@yourdomain.in',

    // Free email (optional). Reminders to members with an email address, and "forgot password" links:
    // 'mail' => ['host' => 'smtp.gmail.com', 'port' => 587, 'user' => 'you@gmail.com', 'pass' => 'your app password'],
];
