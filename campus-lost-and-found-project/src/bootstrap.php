<?php
declare(strict_types=1);

// Loads every class and the settings. Included by public/api/index.php and by the tests.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Db.php';
require_once __DIR__ . '/Matching.php';
require_once __DIR__ . '/Sms.php';
require_once __DIR__ . '/App.php';

load_env(dirname(__DIR__) . '/.env');
date_default_timezone_set(env('TIMEZONE', 'UTC'));
