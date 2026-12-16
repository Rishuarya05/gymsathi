<?php
/**
 * Default configuration. Do NOT put passwords here.
 * Copy config.local.example.php to config.local.php and override what you need there.
 */
$config = [
    'app_name'  => 'GymSathi',          // placeholder product name — change any time
    'tagline'   => 'The smart way to run your gym',
    'debug'     => false,
    'timezone'  => 'Asia/Kolkata',
    'currency'  => '₹',

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'gymsathi',
        'user'    => 'root',
        'pass'    => '',                  // your real one goes in config.local.php
        'charset' => 'utf8mb4',
    ],

    // SaaS rules
    'trial_days'      => 14,   // free trial for a new gym
    'grace_days'      => 5,    // days after expiry before the account becomes read-only
    'warn_days'       => 7,    // show "subscription ending" banner this many days before
    'expiring_days'   => 7,    // a member is "expiring soon" within this many days

    // Platform contact shown to gyms whose subscription has ended
    'support_phone'   => '',
    'support_name'    => 'GymSathi Support',

    'upload_max_mb'   => 15,   // phones shrink photos before sending; this is the limit if they can't

    // Public address of the site, e.g. https://gymsathi.in — used in links that go out on
    // WhatsApp and in notifications. Leave empty to use the address the page was opened with.
    'app_url'         => '',

    // Phone notifications (Web Push) are free. Push services ask for a contact for the sender:
    // put your own support email (mailto:you@domain) or website (https://…) here.
    'push_subject'    => '',

    // Email is optional and free: reminders and password links also go out by email when this is filled in
    // (in config.local.php). With Gmail: turn on 2-step verification, then make an "App password".
    'mail' => [
        'host' => '',            // smtp.gmail.com
        'port' => 587,
        'user' => '',            // you@gmail.com
        'pass' => '',            // the 16-letter app password, not your normal one
        'from' => '',            // leave empty to use 'user'
        'daily_limit' => 400,    // Gmail allows 500 a day
    ],
];

// GS_CONFIG_LOCAL lets a test/staging setup point at a different local config file.
$local = getenv('GS_CONFIG_LOCAL') ?: __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
