<?php
declare(strict_types=1);

// Settings come from environment variables or from a .env file in the project folder.
function load_env(string $file): void
{
    if (!is_file($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if (getenv($key) === false) putenv($key . '=' . trim($value)); // real environment variables win
    }
}

function env(string $key, string $default = ''): string
{
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

function sms_config(): array
{
    return [
        'provider'    => env('SMS_PROVIDER', 'console'),
        'at_username' => env('AT_USERNAME', 'sandbox'),
        'at_key'      => env('AT_API_KEY'),
        'arkesel_key' => env('ARKESEL_API_KEY'),
        'arkesel_url' => env('ARKESEL_URL', 'https://sms.arkesel.com/api/v2/sms/send'),
        'sender'      => env('SMS_SENDER_ID', 'CampusLF'),   // the name that shows on the phone (max 11 characters)
    ];
}
