<?php
declare(strict_types=1);

// Web layer: routes, validation, sessions. The database and the SMS sender are passed in,
// so tests can give it a temporary database and a fake SMS sender.
// handle() takes the request and returns [status, data, cookie]; public/api/index.php turns that into HTTP.
final class App
{
    public const COOKIE = 'clf_sid';
    private const SESSION_SECONDS = 7 * 24 * 3600;

    // `by` and `desc` are reserved words in MySQL, so they are quoted with backticks.
    private const ITEM_SQL = 'SELECT i.id, i.user_id AS owner, u.name AS `by`, i.type, i.title, i.cat, i.loc, i.date, '
        . 'i.contact, i.description AS `desc`, i.done FROM items i JOIN users u ON u.id = i.user_id';

    private ?array $cookieOut = null;

    private string $uploadDir;

    public function __construct(private PDO $db, private SmsSender $sms, ?string $uploadDir = null)
    {
        $this->uploadDir = rtrim($uploadDir ?? dirname(__DIR__) . '/public/uploads', '/\\');
    }

    public function handle(string $method, string $path, array $body, array $cookies): array
    {
        $this->cookieOut = null;
        $path = '/' . trim($path, '/');
        $user = null;
        $needUser = function () use (&$user, $cookies) {
            $user = $this->sessionUser($cookies);
            return $user;
        };

        if ($method === 'POST' && $path === '/register') return $this->done($this->register($body));
        if ($method === 'POST' && $path === '/login') return $this->done($this->login($body));
        if ($method === 'POST' && $path === '/logout') return $this->done($this->logout($cookies));
        if ($method === 'POST' && $path === '/reset/request') return $this->done($this->resetRequest($body));
        if ($method === 'POST' && $path === '/reset/confirm') return $this->done($this->resetConfirm($body));
        if ($method === 'POST' && $path === '/admin/register') return $this->done($this->adminRegister($body));   // protected by ADMIN_SIGNUP_CODE
        if ($method === 'GET' && $path === '/settings') return $this->done([200, $this->logoInfo()]);   // public: the campus logo

        // everything below needs a signed-in user
        if (!preg_match('#^/(me|items(/\d+(/claims)?)?|claims(/\d+)?|admin/(users|claims|sms|logo)|admin/users/\d+)$#', $path)) return $this->done($this->err(404, 'Not found.'));
        if (!$needUser()) return $this->done($this->err(401, 'Please sign in.'));

        if (str_starts_with($path, '/admin/')) {
            if ($user['role'] !== 'admin') return $this->done($this->err(403, 'Administrators only.'));
            if ($method === 'GET' && $path === '/admin/users') return $this->done($this->adminUsers());
            if ($method === 'GET' && $path === '/admin/claims') return $this->done($this->adminClaims());
            if ($method === 'GET' && $path === '/admin/sms') return $this->done($this->adminSms());
            if ($method === 'POST' && $path === '/admin/logo') return $this->done($this->saveLogo($body));
            if ($method === 'PATCH' && $path === '/admin/logo') return $this->done($this->logoOpacity($body));
            if ($method === 'DELETE' && $path === '/admin/logo') return $this->done($this->deleteLogo());
            if ($method === 'DELETE' && preg_match('#^/admin/users/(\d+)$#', $path, $m)) return $this->done($this->adminDeleteUser($user, (int) $m[1]));
            return $this->done($this->err(404, 'Not found.'));
        }
        if ($method === 'GET' && $path === '/me') return $this->done([200, ['user' => $this->publicUser($user)]]);
        if ($method === 'GET' && $path === '/claims') return $this->done($this->listClaims($user));
        if ($method === 'POST' && preg_match('#^/items/(\d+)/claims$#', $path, $m)) return $this->done($this->createClaim($user, (int) $m[1], $body));
        if ($method === 'PATCH' && preg_match('#^/claims/(\d+)$#', $path, $m)) return $this->done($this->decideClaim($user, (int) $m[1], $body));
        if ($method === 'GET' && $path === '/items') return $this->done($this->listItems());
        if ($method === 'POST' && $path === '/items') return $this->done($this->createItem($user, $body));
        if (preg_match('#^/items/(\d+)$#', $path, $m)) {
            if ($method === 'PATCH') return $this->done($this->updateItem($user, (int) $m[1], $body));
            if ($method === 'DELETE') return $this->done($this->deleteItem($user, (int) $m[1]));
        }
        return $this->done($this->err(404, 'Not found.'));
    }

    // ---------- helpers ----------
    private function done(array $r): array { return [$r[0], $r[1], $this->cookieOut]; }
    private function err(int $status, string $msg): array { return [$status, ['error' => $msg]]; }
    private function str($v, int $max): string { return is_string($v) ? mb_substr(trim($v), 0, $max) : ''; }
    private function publicUser(array $u): array { return ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'] ?? 'user']; }

    private function normPhone(string $p): string
    {
        $p = preg_replace('/[^\d+]/', '', $p);
        if (preg_match('/^0\d{9}$/', $p)) $p = env('COUNTRY_CODE', '+233') . substr($p, 1); // 055... -> +23355...
        return $p;
    }

    private function dateOk(string $d): bool
    {
        $x = DateTime::createFromFormat('Y-m-d', $d);
        return $x !== false && $x->format('Y-m-d') === $d;
    }

    private function one(string $sql, array $params = []): ?array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    private function run(string $sql, array $params = []): PDOStatement
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st;
    }

    private function shapeItem(array $r): array
    {
        return ['id' => (int) $r['id'], 'owner' => (int) $r['owner'], 'by' => $r['by'], 'type' => $r['type'],
                'title' => $r['title'], 'cat' => $r['cat'], 'loc' => $r['loc'], 'date' => $r['date'],
                'contact' => $r['contact'], 'desc' => $r['desc'], 'done' => (int) $r['done']];
    }

    private function startSession(int $userId): void
    {
        $token = bin2hex(random_bytes(32));
        $expires = time() + self::SESSION_SECONDS;
        $this->run('INSERT INTO sessions(token, user_id, expires) VALUES (?, ?, ?)', [$token, $userId, $expires]);
        $this->cookieOut = ['value' => $token, 'expires' => $expires];
    }

    private function sessionUser(array $cookies): ?array
    {
        $t = $cookies[self::COOKIE] ?? '';
        if (!is_string($t) || $t === '') return null;
        return $this->one('SELECT u.id, u.name, u.email, u.phone, u.role FROM sessions s JOIN users u ON u.id = s.user_id '
            . 'WHERE s.token = ? AND s.expires > ?', [$t, time()]);
    }

    // ---------- accounts ----------
    private function register(array $b): array
    {
        return $this->createUser($b, 'user');
    }

    // Admin sign-up on the website needs the secret code ADMIN_SIGNUP_CODE from the .env file (at least 8 characters).
    private function adminRegister(array $b): array
    {
        $code = env('ADMIN_SIGNUP_CODE');
        if (mb_strlen($code) < 8) {
            return $this->err(403, 'Creating admin accounts on the website is switched off. Add ADMIN_SIGNUP_CODE (at least 8 characters) to the .env file, or use ADMIN_EMAIL and ADMIN_PASSWORD.');
        }
        $given = is_string($b['code'] ?? null) ? $b['code'] : '';
        if (!hash_equals($code, $given)) {
            usleep(600000);   // slows down guessing
            return $this->err(403, 'That admin code is not correct.');
        }
        return $this->createUser($b, 'admin');
    }

    private function createUser(array $b, string $role): array
    {
        $name = $this->str($b['name'] ?? null, 40);
        $email = strtolower($this->str($b['email'] ?? null, 80));
        $phone = $this->normPhone($this->str($b['phone'] ?? null, 20));
        $pw = is_string($b['password'] ?? null) ? $b['password'] : '';
        if ($name === '') return $this->err(400, 'Enter your full name.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $this->err(400, 'Enter a valid email address.');
        if (!preg_match('/^\+\d{9,15}$/', $phone)) return $this->err(400, 'Enter a valid phone number for SMS alerts.');
        if (mb_strlen($pw) < 6) return $this->err(400, 'Use a password with at least 6 characters.');
        $exists = $this->err(409, 'An account with this email already exists. Sign in instead.');
        if ($this->one('SELECT 1 AS x FROM users WHERE email = ?', [$email])) return $exists;
        try {
            $this->run('INSERT INTO users(name, email, phone, hash, role) VALUES (?, ?, ?, ?, ?)',
                [$name, $email, $phone, password_hash($pw, PASSWORD_DEFAULT), $role]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') return $exists;   // two sign-ups at the same moment
            throw $e;
        }
        $id = (int) $this->db->lastInsertId();
        $this->startSession($id);
        return [201, ['user' => ['id' => $id, 'name' => $name, 'email' => $email, 'role' => $role]]];
    }

    private function login(array $b): array
    {
        $email = strtolower($this->str($b['email'] ?? null, 80));
        $pw = is_string($b['password'] ?? null) ? $b['password'] : '';
        if (!empty($b['admin']) && !$this->one("SELECT 1 AS x FROM users WHERE role = 'admin' LIMIT 1")) {
            return $this->err(403, 'No administrator account exists yet. Use the “Create admin account” link, or set ADMIN_EMAIL and ADMIN_PASSWORD in the .env file.');
        }
        $u = $this->one('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$u || !password_verify($pw, $u['hash'])) return $this->err(401, 'Email or password is incorrect.'); 
        if (!empty($b['admin']) && $u['role'] !== 'admin') return $this->err(403, 'This account is not an administrator.');
        $this->startSession((int) $u['id']);
        return [200, ['user' => $this->publicUser($u)]];
    }

    private function logout(array $cookies): array
    {
        $t = $cookies[self::COOKIE] ?? '';
        if (is_string($t) && $t !== '') $this->run('DELETE FROM sessions WHERE token = ?', [$t]);
        $this->cookieOut = ['value' => '', 'expires' => 1];
        return [200, ['ok' => true]];
    }

    // ---------- password reset by SMS code ----------
    private function resetRequest(array $b): array
    {
        $email = strtolower($this->str($b['email'] ?? null, 80));
        $u = $this->one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($u) {
            $code = (string) random_int(100000, 999999);
            $this->run('REPLACE INTO reset_codes(email, code_hash, expires, tries) VALUES (?, ?, ?, 0)',
                [$email, hash('sha256', $code), time() + 600]);
            $this->sms->send($u['phone'], "Campus Lost & Found reset code: $code. It expires in 10 minutes.");
        }
        return [200, ['ok' => true]];   // same answer whether or not the email exists
    }

    private function resetConfirm(array $b): array
    {
        $email = strtolower($this->str($b['email'] ?? null, 80));
        $code = is_string($b['code'] ?? null) ? trim($b['code']) : '';
        $pw = is_string($b['password'] ?? null) ? $b['password'] : '';
        if (mb_strlen($pw) < 6) return $this->err(400, 'Use a password with at least 6 characters.');
        $row = $this->one('SELECT * FROM reset_codes WHERE email = ?', [$email]);
        $invalid = $this->err(400, 'That code is invalid or has expired.');
        if (!$row || (int) $row['expires'] < time() || (int) $row['tries'] >= 5) return $invalid;
        if (!hash_equals($row['code_hash'], hash('sha256', $code))) {
            $this->run('UPDATE reset_codes SET tries = tries + 1 WHERE email = ?', [$email]);
            return $invalid;
        }
        $this->run('UPDATE users SET hash = ? WHERE email = ?', [password_hash($pw, PASSWORD_DEFAULT), $email]);
        $this->run('DELETE FROM reset_codes WHERE email = ?', [$email]);
        $this->run('DELETE FROM sessions WHERE user_id = (SELECT id FROM users WHERE email = ?)', [$email]);
        return [200, ['ok' => true]];
    }

    // ---------- items ----------
    private function listItems(): array
    {
        $rows = $this->run(self::ITEM_SQL . ' ORDER BY i.date DESC, i.id DESC')->fetchAll();
        return [200, ['items' => array_map([$this, 'shapeItem'], $rows)]];
    }

    private function createItem(array $user, array $b): array
    {
        $type = $b['type'] ?? '';
        $title = $this->str($b['title'] ?? null, 60);
        $cat = $this->str($b['cat'] ?? null, 40);
        $loc = $this->str($b['loc'] ?? null, 40);
        $date = $this->str($b['date'] ?? null, 10);
        $contact = $this->str($b['contact'] ?? null, 60);
        $desc = $this->str($b['desc'] ?? null, 240);
        if (!in_array($type, ['lost', 'found'], true)) return $this->err(400, 'Choose lost or found.');
        if ($title === '' || $cat === '' || $loc === '' || $contact === '' || !$this->dateOk($date)) {
            return $this->err(400, 'Add the item name, the date and a way to reach you.');
        }
        if ($date > date('Y-m-d')) return $this->err(400, 'The date can’t be in the future.');

        $this->run('INSERT INTO items(user_id, type, title, cat, loc, date, contact, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$user['id'], $type, $title, $cat, $loc, $date, $contact, $desc]);
        $id = (int) $this->db->lastInsertId();
        $saved = $this->shapeItem($this->one(self::ITEM_SQL . ' WHERE i.id = ?', [$id]));

        $open = array_map([$this, 'shapeItem'], $this->run(
            self::ITEM_SQL . ' WHERE i.done = 0 AND i.type <> ? AND i.user_id <> ?', [$type, $user['id']])->fetchAll());
        $matches = array_slice(Matching::findMatches($saved, $open), 0, 3);
        foreach ($matches as $m) {
            $owner = $this->one('SELECT phone FROM users WHERE id = ?', [$m['owner']]);
            $text = $saved['type'] === 'found'
                ? "Campus Lost & Found: someone found \"{$saved['title']}\" at {$saved['loc']}. It may be your \"{$m['title']}\". Contact: {$saved['contact']}"
                : "Campus Lost & Found: someone lost \"{$saved['title']}\" near {$saved['loc']}. It may match what you found (\"{$m['title']}\"). Contact: {$saved['contact']}";
            $this->sms->send($owner['phone'], $text);
        }
        return [201, ['item' => $saved, 'matches' => array_map(
            fn($m) => ['id' => $m['id'], 'title' => $m['title'], 'loc' => $m['loc']], $matches)]];
    }

    // Returns an error response, or null when the signed-in user owns the item.
    private function checkOwner(array $user, int $id): ?array
    {
        $it = $this->one('SELECT id, user_id FROM items WHERE id = ?', [$id]);
        if (!$it) return $this->err(404, 'Item not found.');
        if ((int) $it['user_id'] !== (int) $user['id'] && $user['role'] !== 'admin') return $this->err(403, 'You can only change your own posts.');
        return null;
    }

    private function updateItem(array $user, int $id, array $b): array
    {
        if ($e = $this->checkOwner($user, $id)) return $e;
        $this->run('UPDATE items SET done = ? WHERE id = ?', [empty($b['done']) ? 0 : 1, $id]);
        return [200, ['ok' => true]];
    }

    private function deleteItem(array $user, int $id): array
    {
        if ($e = $this->checkOwner($user, $id)) return $e;
        $this->run('DELETE FROM items WHERE id = ?', [$id]);
        return [200, ['ok' => true]];
    }

    // ---------- claims ----------
    private function shapeClaim(array $r): array
    {
        $r['id'] = (int) $r['id'];
        if (isset($r['item_id'])) $r['item_id'] = (int) $r['item_id'];
        return $r;
    }

    private function createClaim(array $user, int $itemId, array $b): array
    {
        if ($user['role'] === 'admin') return $this->err(403, 'Administrators decide claims; they can’t make them. Use a student account.');
        $item = $this->one('SELECT i.id, i.user_id, i.title, i.done, u.phone AS owner_phone FROM items i JOIN users u ON u.id = i.user_id WHERE i.id = ?', [$itemId]);
        if (!$item) return $this->err(404, 'Item not found.');
        if ((int) $item['user_id'] === (int) $user['id']) return $this->err(400, 'You can’t claim your own post.');
        if ((int) $item['done'] === 1) return $this->err(400, 'This item has already been returned.');
        $message = $this->str($b['message'] ?? null, 300);
        if (mb_strlen($message) < 5) return $this->err(400, 'Write a short message that shows why this is yours (at least 5 characters).');
        try {
            $this->run('INSERT INTO claims(item_id, user_id, message) VALUES (?, ?, ?)', [$itemId, $user['id'], $message]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') return $this->err(409, 'You already sent a claim for this item.');
            throw $e;
        }
        $id = (int) $this->db->lastInsertId();
        $this->sms->send($item['owner_phone'], "Campus Lost & Found: someone sent a claim for your post \"{$item['title']}\". Open the app to review it.");
        return [201, ['claim' => ['id' => $id, 'item_id' => $itemId, 'status' => 'pending']]];
    }

    private function listClaims(array $user): array
    {
        $mine = $this->run('SELECT id, item_id, status, message, created FROM claims WHERE user_id = ? ORDER BY id DESC', [$user['id']])->fetchAll();
        $incoming = $this->run('SELECT c.id, c.item_id, i.title AS item_title, u.name AS claimant_name, u.email AS claimant_email, '
            . 'u.phone AS claimant_phone, c.message, c.status, c.created FROM claims c JOIN items i ON i.id = c.item_id '
            . 'JOIN users u ON u.id = c.user_id WHERE i.user_id = ? ORDER BY c.id DESC', [$user['id']])->fetchAll();
        foreach ($incoming as &$c) {
            if ($c['status'] !== 'approved') unset($c['claimant_email'], $c['claimant_phone']);   // contact is shown only after approval
        }
        unset($c);
        return [200, ['mine' => array_map([$this, 'shapeClaim'], $mine), 'incoming' => array_map([$this, 'shapeClaim'], $incoming)]];
    }

    private function decideClaim(array $user, int $id, array $b): array
    {
        $c = $this->one('SELECT c.id, c.item_id, c.status, c.user_id AS claimant_id, i.user_id AS owner_id, i.title, i.contact, '
            . 'u.phone AS claimant_phone FROM claims c JOIN items i ON i.id = c.item_id JOIN users u ON u.id = c.user_id WHERE c.id = ?', [$id]);
        if (!$c) return $this->err(404, 'Claim not found.');
        if ((int) $c['owner_id'] !== (int) $user['id'] && $user['role'] !== 'admin') return $this->err(403, 'Only the person who posted the item, or an administrator, can decide a claim.');
        $decision = $b['decision'] ?? '';
        if (!in_array($decision, ['approved', 'rejected'], true)) return $this->err(400, 'Choose approved or rejected.');
        if ($c['status'] !== 'pending') return $this->err(409, 'This claim was already decided.');

        $this->db->beginTransaction();
        try {
            $this->run('UPDATE claims SET status = ?, decided = NOW() WHERE id = ?', [$decision, $id]);
            if ($decision === 'approved') {
                $this->run('UPDATE items SET done = 1 WHERE id = ?', [$c['item_id']]);
                $this->run("UPDATE claims SET status = 'rejected', decided = NOW() WHERE item_id = ? AND status = 'pending'", [$c['item_id']]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $this->sms->send($c['claimant_phone'], $decision === 'approved'
            ? "Campus Lost & Found: your claim for \"{$c['title']}\" was approved. Contact: {$c['contact']}"
            : "Campus Lost & Found: your claim for \"{$c['title']}\" was not approved.");
        return [200, ['ok' => true]];
    }

    // ---------- administrator ----------
    private function adminUsers(): array
    {
        $rows = $this->run('SELECT u.id, u.name, u.email, u.phone, u.role, u.created, '
            . '(SELECT COUNT(*) FROM items i WHERE i.user_id = u.id) AS items FROM users u ORDER BY u.id')->fetchAll();
        foreach ($rows as &$r) { $r['id'] = (int) $r['id']; $r['items'] = (int) $r['items']; }
        unset($r);
        return [200, ['users' => $rows]];
    }

    private function adminClaims(): array
    {
        $rows = $this->run('SELECT c.id, c.item_id, i.title AS item_title, i.type AS item_type, u.name AS claimant_name, '
            . 'c.message, c.status, c.created FROM claims c JOIN items i ON i.id = c.item_id JOIN users u ON u.id = c.user_id '
            . "ORDER BY c.status = 'pending' DESC, c.id DESC")->fetchAll();
        return [200, ['claims' => array_map([$this, 'shapeClaim'], $rows)]];
    }

    private function adminDeleteUser(array $admin, int $id): array
    {
        $u = $this->one('SELECT id, role FROM users WHERE id = ?', [$id]);
        if (!$u) return $this->err(404, 'User not found.');
        if ((int) $u['id'] === (int) $admin['id'] || $u['role'] === 'admin') return $this->err(400, 'You can’t remove an administrator account.');
        $this->run('DELETE FROM users WHERE id = ?', [$id]);   // their posts, claims and sessions are removed with them
        return [200, ['ok' => true]];
    }

    private function adminSms(): array
    {
        $rows = $this->run('SELECT id, to_phone, message, status, created FROM sms_log ORDER BY id DESC LIMIT 100')->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['message'] = preg_replace('/(reset code: )\d{6}/', '$1******', (string) $r['message']);   // an admin must not be able to read reset codes
        }
        unset($r);
        return [200, ['sms' => $rows]];
    }

    // ---------- campus logo: one logo for everyone, set by an administrator ----------
    private function setting(string $name, string $default = ''): string
    {
        $r = $this->one('SELECT val FROM settings WHERE name = ?', [$name]);
        return $r ? (string) $r['val'] : $default;
    }

    private function putSetting(string $name, string $value): void
    {
        $this->run('REPLACE INTO settings(name, val) VALUES (?, ?)', [$name, $value]);
    }

    private function logoInfo(): array
    {
        $file = $this->setting('logo_file');
        if ($file === '' || !is_file($this->uploadDir . '/' . $file)) return ['logo' => null];
        return ['logo' => ['url' => 'uploads/' . $file . '?v=' . $this->setting('logo_ver', '1'), 'opacity' => (int) $this->setting('logo_opacity', '15')]];
    }

    private function clampOpacity($v): int { return max(3, min(40, (int) $v)); }

    private function saveLogo(array $b): array
    {
        $img = is_string($b['image'] ?? null) ? $b['image'] : '';
        if (strlen($img) > 3000000 || !preg_match('#^data:image/(png|jpeg|webp);base64,#', substr($img, 0, 40), $m)) {
            return $this->err(400, 'Choose a PNG, JPG or WebP image under 2 MB.');
        }
        $bin = base64_decode(substr($img, strlen($m[0])), true);
        $info = $bin === false ? false : @getimagesizefromstring($bin);
        $mime = ['png' => 'image/png', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];
        if (!$info || $info['mime'] !== $mime[$m[1]] || $info[0] > 4000 || $info[1] > 4000) return $this->err(400, 'That file is not a valid image.');
        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0755, true)) throw new RuntimeException('Could not create the uploads folder');
        foreach (glob($this->uploadDir . '/campus-logo.*') ?: [] as $old) @unlink($old);
        $file = 'campus-logo.' . ($m[1] === 'jpeg' ? 'jpg' : $m[1]);   // fixed name: nothing the user types becomes a file name
        if (file_put_contents($this->uploadDir . '/' . $file, $bin) === false) throw new RuntimeException('Could not save the logo');
        $this->putSetting('logo_file', $file);
        $this->putSetting('logo_ver', (string) time());
        $this->putSetting('logo_opacity', (string) $this->clampOpacity($b['opacity'] ?? 15));
        return [200, $this->logoInfo()];
    }

    private function logoOpacity(array $b): array
    {
        if ($this->setting('logo_file') === '') return $this->err(400, 'Upload a logo first.');
        $this->putSetting('logo_opacity', (string) $this->clampOpacity($b['opacity'] ?? 15));
        return [200, $this->logoInfo()];
    }

    private function deleteLogo(): array
    {
        foreach (glob($this->uploadDir . '/campus-logo.*') ?: [] as $old) @unlink($old);
        $this->run("DELETE FROM settings WHERE name IN ('logo_file', 'logo_ver', 'logo_opacity')");
        return [200, ['logo' => null]];
    }
}
