<?php
declare(strict_types=1);

// Database layer: connects to MySQL with PDO, creates the database and tables if they are missing.
//   MYSQL_HOST, MYSQL_PORT, MYSQL_USER, MYSQL_PASSWORD, MYSQL_DATABASE (see .env.example)
final class Db
{
    public static function connect(?string $dbName = null): PDO
    {
        $name = $dbName ?? env('MYSQL_DATABASE', 'lostfound');
        if (!preg_match('/^\w+$/', $name)) {
            throw new InvalidArgumentException('MYSQL_DATABASE may only contain letters, numbers and underscores');
        }
        try {
            $pdo = self::open($name);
        } catch (PDOException $e) {
            if (!str_contains($e->getMessage(), '1049')) throw $e;   // 1049 = unknown database
            self::open(null)->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
            $pdo = self::open($name);
        }
        // Creates missing tables. Also upgrades a database made by an older version (adds the claims and settings tables and users.role).
        if (!$pdo->query("SHOW TABLES LIKE 'settings'")->fetch()) {
            $pdo->exec(file_get_contents(__DIR__ . '/../db/schema.sql'));
            if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch()) {
                $pdo->exec("ALTER TABLE users ADD role ENUM('user','admin') NOT NULL DEFAULT 'user' AFTER hash");
            }
        }
        self::ensureAdmin($pdo);
        return $pdo;
    }

    // The administrator account comes from .env: ADMIN_EMAIL, ADMIN_PASSWORD, ADMIN_NAME, ADMIN_PHONE.
    // If that email already has an account it becomes an administrator; otherwise the account is created.
    public static function ensureAdmin(PDO $pdo): void
    {
        $email = strtolower(trim(env('ADMIN_EMAIL')));
        if ($email === '') return;
        $st = $pdo->prepare('SELECT id, role FROM users WHERE email = ?');
        $st->execute([$email]);
        $row = $st->fetch();
        if ($row) {
            if ($row['role'] !== 'admin') $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$row['id']]);
            return;
        }
        $pw = env('ADMIN_PASSWORD');
        if (mb_strlen($pw) < 6) { error_log('ADMIN_PASSWORD must be at least 6 characters; the admin account was not created'); return; }
        $pdo->prepare("INSERT INTO users(name, email, phone, hash, role) VALUES (?, ?, ?, ?, 'admin')")
            ->execute([env('ADMIN_NAME', 'Administrator'), $email, env('ADMIN_PHONE', '+233000000000'), password_hash($pw, PASSWORD_DEFAULT)]);
    }

    private static function open(?string $name): PDO
    {
        $dsn = 'mysql:host=' . env('MYSQL_HOST', '127.0.0.1') . ';port=' . env('MYSQL_PORT', '3306')
             . ($name ? ';dbname=' . $name : '') . ';charset=utf8mb4';
        return new PDO($dsn, env('MYSQL_USER', 'root'), env('MYSQL_PASSWORD'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    // Used by the tests to remove their temporary database.
    public static function drop(string $name): void
    {
        if (!preg_match('/^\w+$/', $name)) return;
        self::open(null)->exec("DROP DATABASE IF EXISTS `$name`");
    }
}
