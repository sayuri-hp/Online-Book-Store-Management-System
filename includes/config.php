<?php
declare(strict_types=1);

// Lightweight .env file loader for secure credentials
if (!function_exists('load_env_file')) {
    function load_env_file(string $path): void
    {
        if (!file_exists($path) || !is_readable($path)) {
            return;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (strpos($line, '=') !== false) {
                [$key, $val] = explode('=', $line, 2);
                $key = trim($key);
                $val = trim($val);
                $val = trim($val, "\"'");
                if (!getenv($key) && $key !== '') {
                    putenv("$key=$val");
                    $_ENV[$key] = $val;
                    $_SERVER[$key] = $val;
                }
            }
        }
    }
}
load_env_file(__DIR__ . '/../.env');
load_env_file(__DIR__ . '/../../.env');

// Canonical Application URL (e.g. https://my-bookstore.vercel.app)
define('APP_URL', rtrim((string)(getenv('APP_URL') ?: ''), '/'));

// Database configuration ('auto' uses MySQL when running, otherwise SQLite fallback)
define('DB_DRIVER', getenv('DB_DRIVER') ?: 'auto'); // 'auto', 'mysql', or 'sqlite'
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'online_bookstore');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

// Google OAuth 2.0 Configuration
// Obtain Client ID and Client Secret from Google Cloud Console -> APIs & Services -> Credentials
define('GOOGLE_CLIENT_ID', getenv('GOOGLE_CLIENT_ID') ?: '');
define('GOOGLE_CLIENT_SECRET', getenv('GOOGLE_CLIENT_SECRET') ?: '');
define('GOOGLE_REDIRECT_URI', getenv('GOOGLE_REDIRECT_URI') ?: '');

function is_google_oauth_configured(): bool
{
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
}

// =========================================================================
// PayMongo Payment Gateway Configuration
// =========================================================================
// Obtain your API Keys from PayMongo Dashboard:
// 1. Log in to https://dashboard.paymongo.com/
// 2. Toggle to "Test Mode" in the top header
// 3. Go to Developers -> API Keys
// 4. Copy Secret Key (sk_test_...) and Public Key (pk_test_...)
//
// Set your credentials in .env OR directly below:
// - PAYMONGO_SECRET_KEY: Server-side secret key (sk_test_...). NEVER expose in JS or frontend!
// - PAYMONGO_PUBLIC_KEY: Public key (pk_test_...)
// - PAYMONGO_WEBHOOK_SECRET: (Optional) Webhook signing secret (whsec_...)
define('PAYMONGO_SECRET_KEY', getenv('PAYMONGO_SECRET_KEY') ?: '');
define('PAYMONGO_PUBLIC_KEY', getenv('PAYMONGO_PUBLIC_KEY') ?: '');
define('PAYMONGO_WEBHOOK_SECRET', getenv('PAYMONGO_WEBHOOK_SECRET') ?: '');
define('PAYMONGO_ENVIRONMENT', getenv('PAYMONGO_ENVIRONMENT') ?: 'test'); // 'test' or 'live'

// Backward-compatible aliases for system checks
define('PAYMENT_GATEWAY_PROVIDER', (PAYMONGO_SECRET_KEY !== '' && str_starts_with(PAYMONGO_SECRET_KEY, 'sk_')) ? 'paymongo' : '');
define('PAYMENT_GATEWAY_PUBLIC_KEY', PAYMONGO_PUBLIC_KEY);
define('PAYMENT_GATEWAY_SECRET_KEY', PAYMONGO_SECRET_KEY);

function is_online_payment_configured(): bool
{
    return PAYMENT_GATEWAY_PROVIDER !== '' && PAYMENT_GATEWAY_SECRET_KEY !== '' && str_starts_with(PAYMENT_GATEWAY_SECRET_KEY, 'sk_');
}
