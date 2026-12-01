<?php
declare(strict_types=1);

// Automated tests. Run with:  php tests/run.php   (MySQL must be running; see README)
// Each run uses a temporary MySQL database that is deleted at the end, so your real data is never touched.
require __DIR__ . '/../src/bootstrap.php';
ini_set('error_log', '/dev/null');   // the console SMS provider writes to the error log; keep the test output clean

final class FakeSms implements SmsSender
{
    public array $sent = [];
    public function send(string $to, string $message): bool { $this->sent[] = compact('to', 'message'); return true; }
}

$tests = [];
function test(string $name, callable $fn): void { global $tests; $tests[] = [$name, $fn]; }
function check(bool $ok, string $what = 'condition'): void { if (!$ok) throw new Exception("Expected: $what"); }
function same($expected, $actual, string $what = ''): void
{
    if ($expected !== $actual) throw new Exception("$what expected " . var_export($expected, true) . ' but got ' . var_export($actual, true));
}

$dbName = 'lostfound_test_' . bin2hex(random_bytes(4));
$db = Db::connect($dbName);
$fake = new FakeSms();
$app = new App($db, $fake);
$today = date('Y-m-d');

// A tiny "browser": remembers the session cookie between calls.
function client(App $app): callable
{
    $jar = [];
    return function (string $method, string $path, array $body = []) use ($app, &$jar): array {
        [$status, $data, $cookie] = $app->handle($method, $path, $body, $jar);
        if ($cookie !== null) {
            if ($cookie['value'] === '') unset($jar[App::COOKIE]); else $jar[App::COOKIE] = $cookie['value'];
        }
        return [$status, $data];
    };
}
function user(int $n, ?string $phone = null): array
{
    return ['name' => "User $n", 'email' => "u$n@example.edu", 'phone' => $phone ?? ('0551000' . (100 + $n)), 'password' => 'secret1'];
}
function item(array $o = []): array
{
    return $o + ['type' => 'lost', 'title' => 'Black power bank', 'cat' => 'Phones & electronics', 'loc' => 'Science building',
                 'date' => date('Y-m-d'), 'contact' => 'u1@example.edu', 'desc' => ''];
}
$login = fn($c, $n) => $c('POST', '/login', ['email' => "u$n@example.edu", 'password' => 'secret1']);

test('TC-01 register creates an account and signs the user in', function () use ($app) {
    $c = client($app);
    same(201, $c('POST', '/register', user(1))[0]);
    [$s, $d] = $c('GET', '/me');
    same(200, $s); same('u1@example.edu', $d['user']['email']);
});
test('TC-02 register rejects a password shorter than 6 characters', function () use ($app) {
    same(400, client($app)('POST', '/register', ['password' => '123'] + user(2))[0]);
});
test('TC-03 register rejects a duplicate email', function () use ($app) {
    same(409, client($app)('POST', '/register', user(1))[0]);
});
test('TC-04 register rejects an invalid phone number', function () use ($app) {
    same(400, client($app)('POST', '/register', ['phone' => 'abc'] + user(3))[0]);
});
test('TC-05 login fails with a wrong password and works with the right one', function () use ($app) {
    $c = client($app);
    same(401, $c('POST', '/login', ['email' => 'u1@example.edu', 'password' => 'wrong!!'])[0]);
    same(200, $c('POST', '/login', ['email' => 'u1@example.edu', 'password' => 'secret1'])[0]);
});
test('TC-06 the item list needs a signed-in user', function () use ($app) {
    same(401, client($app)('GET', '/items')[0]);
});
test('TC-07 a signed-in user can post an item and see it in the list', function () use ($app, $login) {
    $c = client($app); $login($c, 1);
    same(201, $c('POST', '/items', item())[0]);
    $titles = array_column($c('GET', '/items')[1]['items'], 'title');
    check(in_array('Black power bank', $titles, true), 'item in list');
});
test('TC-08 posting rejects a missing title and a future date', function () use ($app, $login) {
    $c = client($app); $login($c, 1);
    same(400, $c('POST', '/items', item(['title' => '']))[0]);
    same(400, $c('POST', '/items', item(['date' => '2999-01-01']))[0]);
    same(400, $c('POST', '/items', item(['date' => '2026-13-45']))[0]);
});
test('TC-09 only the owner can mark returned or remove an item', function () use ($app, $login) {
    $a = client($app); $b = client($app);
    $login($a, 1); $b('POST', '/register', user(4));
    $id = $a('POST', '/items', item(['title' => 'Green umbrella', 'cat' => 'Other', 'loc' => 'Bus stop']))[1]['item']['id'];
    same(403, $b('PATCH', "/items/$id", ['done' => true])[0]);
    same(403, $b('DELETE', "/items/$id")[0]);
    same(200, $a('PATCH', "/items/$id", ['done' => true])[0]);
    same(200, $a('DELETE', "/items/$id")[0]);
    same(404, $a('DELETE', "/items/$id")[0]);
});
test('TC-10 a matching found item sends an SMS to the owner of the lost item', function () use ($app, $fake) {
    $owner = client($app); $finder = client($app);
    $owner('POST', '/register', user(5, '0244555001'));
    $owner('POST', '/items', item(['title' => 'Silver Dell laptop', 'cat' => 'Phones & electronics', 'loc' => 'Main library', 'contact' => 'u5@example.edu']));
    $finder('POST', '/register', user(6));
    $before = count($fake->sent);
    [$s, $d] = $finder('POST', '/items', item(['type' => 'found', 'title' => 'Laptop, silver', 'cat' => 'Phones & electronics', 'loc' => 'Main library', 'contact' => 'u6@example.edu']));
    same(201, $s); same(1, count($d['matches']), 'matches');
    same($before + 1, count($fake->sent), 'sms count');
    $last = end($fake->sent);
    same('+233244555001', $last['to']);   // 0244555001 is converted to +233...
    check(str_contains($last['message'], 'Silver Dell laptop'), 'message names the lost item');
});
test('TC-11 no SMS is sent when the category differs', function () use ($app, $fake) {
    $a = client($app); $b = client($app);
    $a('POST', '/register', user(7));
    $a('POST', '/items', item(['title' => 'Blue backpack', 'cat' => 'Bags', 'loc' => 'Cafeteria']));
    $b('POST', '/register', user(8));
    $before = count($fake->sent);
    [, $d] = $b('POST', '/items', item(['type' => 'found', 'title' => 'Blue backpack', 'cat' => 'Clothing', 'loc' => 'Cafeteria']));
    same(0, count($d['matches']), 'matches'); same($before, count($fake->sent), 'sms count');
});
test('TC-12 password reset: wrong code fails, right code changes the password', function () use ($app, $fake) {
    $c = client($app);
    $c('POST', '/register', user(9));
    $before = count($fake->sent);
    $c('POST', '/reset/request', ['email' => 'u9@example.edu']);
    same($before + 1, count($fake->sent));
    preg_match('/\d{6}/', end($fake->sent)['message'], $m);
    $code = $m[0]; $wrong = $code === '123456' ? '654321' : '123456';
    same(400, $c('POST', '/reset/confirm', ['email' => 'u9@example.edu', 'code' => $wrong, 'password' => 'newpass1'])[0]);
    same(200, $c('POST', '/reset/confirm', ['email' => 'u9@example.edu', 'code' => $code, 'password' => 'newpass1'])[0]);
    same(401, client($app)('POST', '/login', ['email' => 'u9@example.edu', 'password' => 'secret1'])[0]);
    same(200, client($app)('POST', '/login', ['email' => 'u9@example.edu', 'password' => 'newpass1'])[0]);
});
test('TC-13 a reset request for an unknown email sends no SMS and gives the same answer', function () use ($app, $fake) {
    $before = count($fake->sent);
    same(200, client($app)('POST', '/reset/request', ['email' => 'nobody@example.edu'])[0]);
    same($before, count($fake->sent));
});
test('TC-14 logout ends the session', function () use ($app, $login) {
    $c = client($app); $login($c, 1);
    same(200, $c('GET', '/me')[0]);
    $c('POST', '/logout');
    same(401, $c('GET', '/me')[0]);
});
test('TC-15 passwords are never stored as plain text', function () use ($db) {
    $hash = $db->query("SELECT hash FROM users WHERE email = 'u1@example.edu'")->fetchColumn();
    check($hash !== 'secret1' && strlen($hash) >= 60, 'hash is not the password');
    check(password_verify('secret1', $hash), 'hash verifies');
});

$lost = ['id' => 1, 'type' => 'lost', 'title' => 'Black Anker power bank', 'cat' => 'Phones', 'loc' => 'Library', 'done' => 0];
$found = ['id' => 2, 'type' => 'found', 'title' => 'Power bank with cable', 'cat' => 'Phones', 'loc' => 'Cafeteria', 'done' => 0];
test('TC-16 isMatch: same category and a shared title word', fn() => same(true, Matching::isMatch($lost, $found)));
test('TC-17 isMatch: two lost items never match', fn() => same(false, Matching::isMatch($lost, ['type' => 'lost'] + $found)));
test('TC-18 isMatch: returned items are ignored', fn() => same(false, Matching::isMatch($lost, ['done' => 1] + $found)));
test('TC-19 isMatch: same place also matches when titles differ', fn() =>
    same(true, Matching::isMatch($lost, ['title' => 'Charger', 'loc' => 'Library'] + $found)));
test('TC-20 findMatches keeps only matching items', fn() =>
    same([2], array_column(Matching::findMatches($lost, [$found, ['id' => 3, 'cat' => 'Bags'] + $found]), 'id')));

function lastStatus(PDO $db): string { return (string) $db->query('SELECT status FROM sms_log ORDER BY id DESC LIMIT 1')->fetchColumn(); }
test('TC-21 SMS console provider logs the message', function () use ($db) {
    same(true, (new Sms($db, ['provider' => 'console', 'at_username' => '', 'at_key' => '']))->send('+233551000100', 'hello'));
    same('console', lastStatus($db));
});
test("TC-22 SMS Africa's Talking provider calls the sandbox API with the right fields", function () use ($db) {
    $call = null;
    $http = function (string $url, array $headers, string $body) use (&$call): array { $call = compact('url', 'headers', 'body'); return ['status' => 201, 'body' => '{}']; };
    $ok = (new Sms($db, ['provider' => 'africastalking', 'at_username' => 'sandbox', 'at_key' => 'k'], $http))->send('+233551000100', 'hi');
    same(true, $ok);
    same('https://api.sandbox.africastalking.com/version1/messaging', $call['url']);
    check(in_array('apiKey: k', $call['headers'], true), 'apiKey header');
    check(str_contains($call['body'], 'to=%2B233551000100'), 'to field');
    same('sent', lastStatus($db));
});
test('TC-23 a failing SMS provider is logged and does not throw', function () use ($db) {
    $http = fn(string $u, array $h, string $b): array => ['status' => 401, 'body' => ''];
    same(false, (new Sms($db, ['provider' => 'africastalking', 'at_username' => 'sandbox', 'at_key' => ''], $http))->send('+233551000100', 'hi'));
    check(str_starts_with(lastStatus($db), 'failed'), 'logged as failed');
});

$ark = ['provider' => 'arkesel', 'at_username' => '', 'at_key' => '', 'arkesel_key' => 'KEY123', 'sender' => 'CampusLF'];
test('TC-24 Arkesel provider sends the documented request', function () use ($db, $ark) {
    $call = null;
    $http = function (string $url, array $headers, string $body) use (&$call): array { $call = compact('url', 'headers', 'body'); return ['status' => 200, 'body' => '{"status":"success","data":[]}']; };
    same(true, (new Sms($db, $ark, $http))->send('+233504113377', 'Your code is 123456'));
    same('https://sms.arkesel.com/api/v2/sms/send', $call['url']);
    check(in_array('api-key: KEY123', $call['headers'], true), 'api-key header');
    $sent = json_decode($call['body'], true);
    same(['+233504113377'], $sent['recipients']); same('CampusLF', $sent['sender']); same('Your code is 123456', $sent['message']);
    same('sent', lastStatus($db));
});
test('TC-25 Arkesel answering HTTP 200 with an error is treated as a failure and the reason is logged', function () use ($db, $ark) {
    $http = fn(string $u, array $h, string $b): array => ['status' => 200, 'body' => '{"status":"error","message":"Insufficient balance"}'];
    same(false, (new Sms($db, $ark, $http))->send('+233504113377', 'hi'));
    check(str_contains(lastStatus($db), 'Insufficient balance'), 'reason in sms_log');
});
test('TC-26 Arkesel without an API key fails with a clear message', function () use ($db, $ark) {
    same(false, (new Sms($db, ['arkesel_key' => ''] + $ark, fn() => ['status' => 200, 'body' => '{}']))->send('+233504113377', 'hi'));
    check(str_contains(lastStatus($db), 'ARKESEL_API_KEY'), 'missing key explained');
});

// ---------- claims ----------
function postFound(callable $c, string $title = 'Student ID card'): int
{
    return $c('POST', '/items', item(['type' => 'found', 'title' => $title, 'cat' => 'Keys & cards', 'loc' => 'Student union']))[1]['item']['id'];
}
test('TC-27 a claim on another person\'s item is saved as pending and texts the poster', function () use ($app, $fake) {
    $a = client($app); $b = client($app);
    $a('POST', '/register', user(20, '0244777020')); $b('POST', '/register', user(21));
    $id = postFound($a);
    $before = count($fake->sent);
    [$s, $d] = $b('POST', "/items/$id/claims", ['message' => 'My name is on the back of the card']);
    same(201, $s); same('pending', $d['claim']['status']);
    same($before + 1, count($fake->sent), 'sms count');
    same('+233244777020', end($fake->sent)['to']);
});
test('TC-28 you cannot claim your own post, a returned item, or send a too-short message', function () use ($app) {
    $a = client($app); $b = client($app);
    $a('POST', '/register', user(22)); $b('POST', '/register', user(23));
    $id = postFound($a, 'Silver ring');
    same(400, $a('POST', "/items/$id/claims", ['message' => 'it is mine really'])[0]);
    same(400, $b('POST', "/items/$id/claims", ['message' => 'hi'])[0]);
    $a('PATCH', "/items/$id", ['done' => true]);
    same(400, $b('POST', "/items/$id/claims", ['message' => 'it is mine really'])[0]);
    same(404, $b('POST', '/items/999999/claims', ['message' => 'it is mine really'])[0]);
});
test('TC-29 the same person cannot claim the same item twice', function () use ($app) {
    $a = client($app); $b = client($app);
    $a('POST', '/register', user(24)); $b('POST', '/register', user(25));
    $id = postFound($a, 'Black wallet');
    same(201, $b('POST', "/items/$id/claims", ['message' => 'brown stitching inside'])[0]);
    same(409, $b('POST', "/items/$id/claims", ['message' => 'brown stitching inside'])[0]);
});
test('TC-30 only the poster (or an admin) can decide; approving returns the item, texts the claimant and shows contact', function () use ($app, $fake) {
    $a = client($app); $b = client($app); $c = client($app);
    $a('POST', '/register', user(26)); $b('POST', '/register', user(27, '0201000027')); $c('POST', '/register', user(28));
    $id = postFound($a, 'Blue scarf');
    $claimId = $b('POST', "/items/$id/claims", ['message' => 'it has a small tear'])[1]['claim']['id'];
    [, $before] = $a('GET', '/claims');
    check(!isset($before['incoming'][0]['claimant_phone']), 'contact hidden while pending');
    same(403, $c('PATCH', "/claims/$claimId", ['decision' => 'approved'])[0]);
    same(400, $a('PATCH', "/claims/$claimId", ['decision' => 'maybe'])[0]);
    $sent = count($fake->sent);
    same(200, $a('PATCH', "/claims/$claimId", ['decision' => 'approved'])[0]);
    same($sent + 1, count($fake->sent), 'sms count');
    same('+233201000027', end($fake->sent)['to']);
    same(409, $a('PATCH', "/claims/$claimId", ['decision' => 'rejected'])[0]);
    $done = array_values(array_filter($a('GET', '/items')[1]['items'], fn($i) => $i['id'] === $id))[0]['done'];
    same(1, $done, 'item returned');
    [, $after] = $a('GET', '/claims');
    same('u27@example.edu', $after['incoming'][0]['claimant_email']);
    same('approved', $b('GET', '/claims')[1]['mine'][0]['status']);
});
test('TC-31 approving one claim rejects the other pending claims on that item', function () use ($app) {
    $a = client($app); $b = client($app); $c = client($app);
    $a('POST', '/register', user(29)); $b('POST', '/register', user(30)); $c('POST', '/register', user(31));
    $id = postFound($a, 'Red umbrella');
    $cb = $b('POST', "/items/$id/claims", ['message' => 'it is red with a wooden handle'])[1]['claim']['id'];
    $c('POST', "/items/$id/claims", ['message' => 'I lost a red one last week']);
    $a('PATCH', "/claims/$cb", ['decision' => 'approved']);
    same('rejected', $c('GET', '/claims')[1]['mine'][0]['status']);
});

// ---------- administrator ----------
test('TC-32 a normal user cannot use the admin routes', function () use ($app, $login) {
    $c = client($app); $login($c, 1);
    same(403, $c('GET', '/admin/users')[0]);
    same(403, $c('GET', '/admin/claims')[0]);
    same(403, $c('DELETE', '/admin/users/1')[0]);
});
putenv('ADMIN_EMAIL=admin@example.edu'); putenv('ADMIN_PASSWORD=adminpass1'); putenv('ADMIN_NAME=Site Admin'); putenv('ADMIN_PHONE=0244000999');
test('TC-33 the admin account is created from the .env settings and signs in through the admin login', function () use ($app, $db) {
    Db::ensureAdmin($db); Db::ensureAdmin($db);   // running twice must not create a second account
    same(1, (int) $db->query("SELECT COUNT(*) FROM users WHERE email = 'admin@example.edu'")->fetchColumn(), 'one admin row');
    $c = client($app);
    [$s, $d] = $c('POST', '/login', ['email' => 'admin@example.edu', 'password' => 'adminpass1', 'admin' => true]);
    same(200, $s); same('admin', $d['user']['role']);
    same(200, $c('GET', '/admin/users')[0]);
});
test('TC-34 a normal user is refused at the admin login, even with the right password', function () use ($app) {
    same(403, client($app)('POST', '/login', ['email' => 'u1@example.edu', 'password' => 'secret1', 'admin' => true])[0]);
    same(200, client($app)('POST', '/login', ['email' => 'u1@example.edu', 'password' => 'secret1'])[0]);
});
test('TC-35 an admin can see every user, decide any claim, remove any item and remove a normal user', function () use ($app, $db) {
    $adm = client($app); $adm('POST', '/login', ['email' => 'admin@example.edu', 'password' => 'adminpass1']);
    $a = client($app); $b = client($app);
    $a('POST', '/register', user(32)); $b('POST', '/register', user(33));
    $id = postFound($a, 'Grey jacket');
    $claim = $b('POST', "/items/$id/claims", ['message' => 'it has my initials inside'])[1]['claim']['id'];
    check(count($adm('GET', '/admin/claims')[1]['claims']) > 0, 'admin sees claims');
    $users = $adm('GET', '/admin/users')[1]['users'];
    check(in_array('+233551000132', array_column($users, 'phone'), true), 'admin sees phone numbers');
    same(200, $adm('PATCH', "/claims/$claim", ['decision' => 'approved'])[0]);
    same(200, $adm('DELETE', "/items/$id")[0]);
    $uid = (int) $db->query("SELECT id FROM users WHERE email = 'u33@example.edu'")->fetchColumn();
    same(200, $adm('DELETE', "/admin/users/$uid")[0]);
    same(0, (int) $db->query("SELECT COUNT(*) FROM claims WHERE user_id = $uid")->fetchColumn(), 'their claims go with them');
});
test('TC-36 an admin account cannot be removed through the admin routes', function () use ($app, $db) {
    $adm = client($app); $adm('POST', '/login', ['email' => 'admin@example.edu', 'password' => 'adminpass1']);
    $id = (int) $db->query("SELECT id FROM users WHERE email = 'admin@example.edu'")->fetchColumn();
    same(400, $adm('DELETE', "/admin/users/$id")[0]);
});
test('TC-37 an existing user whose email is ADMIN_EMAIL becomes an admin', function () use ($app, $db) {
    client($app)('POST', '/register', user(34));
    putenv('ADMIN_EMAIL=u34@example.edu');
    Db::ensureAdmin($db);
    putenv('ADMIN_EMAIL=admin@example.edu');
    same('admin', $db->query("SELECT role FROM users WHERE email = 'u34@example.edu'")->fetchColumn());
});
test('TC-38 a database made by the older version is upgraded (claims table and role column added)', function () {
    $name = 'lostfound_test_old_' . bin2hex(random_bytes(3));
    $pdo = new PDO('mysql:host=' . env('MYSQL_HOST', '127.0.0.1') . ';port=' . env('MYSQL_PORT', '3306'), env('MYSQL_USER', 'root'), env('MYSQL_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE DATABASE `$name`");
    $pdo->exec("USE `$name`");
    $pdo->exec("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(40) NOT NULL, email VARCHAR(80) NOT NULL UNIQUE, phone VARCHAR(20) NOT NULL, hash VARCHAR(255) NOT NULL, created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE items (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, type ENUM('lost','found') NOT NULL, title VARCHAR(60) NOT NULL, cat VARCHAR(40) NOT NULL, loc VARCHAR(40) NOT NULL, date DATE NOT NULL, contact VARCHAR(60) NOT NULL, description VARCHAR(240) NOT NULL DEFAULT '', done TINYINT(1) NOT NULL DEFAULT 0, created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users(name,email,phone,hash) VALUES ('Old User','old@example.edu','+233551000000','x')");
    try {
        $upgraded = Db::connect($name);
        check((bool) $upgraded->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch(), 'role column added');
        check((bool) $upgraded->query("SHOW TABLES LIKE 'claims'")->fetch(), 'claims table added');
        check((bool) $upgraded->query("SHOW TABLES LIKE 'settings'")->fetch(), 'settings table added');
        same('user', $upgraded->query("SELECT role FROM users WHERE email = 'old@example.edu'")->fetchColumn(), 'old users keep working');
    } finally { Db::drop($name); }
});

// ---------- admin-only extras: campus logo, SMS log, admin cannot claim ----------
$pngDataUrl = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
$uploadDir = sys_get_temp_dir() . '/clf-test-' . bin2hex(random_bytes(4));
$appUp = new App($db, $fake, $uploadDir);
test('TC-39 an administrator cannot make a claim', function () use ($app) {
    $a = client($app); $a('POST', '/register', user(40));
    $id = postFound($a, 'Old watch');
    $adm = client($app); $adm('POST', '/login', ['email' => 'admin@example.edu', 'password' => 'adminpass1']);
    same(403, $adm('POST', "/items/$id/claims", ['message' => 'this is mine for sure'])[0]);
});
test('TC-40 the logo setting is public, but only an admin can change it', function () use ($appUp, $pngDataUrl) {
    [$s, $d] = client($appUp)('GET', '/settings');
    same(200, $s); same(null, $d['logo']);
    $u = client($appUp); $u('POST', '/login', ['email' => 'u1@example.edu', 'password' => 'secret1']);
    same(403, $u('POST', '/admin/logo', ['image' => $pngDataUrl])[0]);
    same(401, client($appUp)('POST', '/admin/logo', ['image' => $pngDataUrl])[0]);
});
test('TC-41 an admin uploads a logo; everyone, even signed out, can then see its address', function () use ($appUp, $pngDataUrl, $uploadDir) {
    $adm = client($appUp); $adm('POST', '/login', ['email' => 'admin@example.edu', 'password' => 'adminpass1']);
    [$s, $d] = $adm('POST', '/admin/logo', ['image' => $pngDataUrl, 'opacity' => 20]);
    same(200, $s); same(20, $d['logo']['opacity']);
    check(str_starts_with($d['logo']['url'], 'uploads/campus-logo.png'), 'url');
    check(is_file($uploadDir . '/campus-logo.png'), 'file saved');
    [, $public] = client($appUp)('GET', '/settings');
    same(20, $public['logo']['opacity']);
});
test('TC-42 uploads that are not PNG, JPG or WebP images are refused', function () use ($appUp, $uploadDir) {
    $adm = client($appUp); $adm('POST', '/login', ['email' => 'admin@example.edu', 'password' => 'adminpass1']);
    same(400, $adm('POST', '/admin/logo', ['image' => 'data:image/svg+xml;base64,' . base64_encode('<svg onload="alert(1)"></svg>')])[0]);
    same(400, $adm('POST', '/admin/logo', ['image' => 'data:image/png;base64,' . base64_encode('this is not a picture')])[0]);
    same(400, $adm('POST', '/admin/logo', ['image' => 'data:text/html;base64,' . base64_encode('<script>1</script>')])[0]);
    same(400, $adm('POST', '/admin/logo', [])[0]);
    check(count(glob($uploadDir . '/*')) === 1, 'only the real logo is in the uploads folder');
});
test('TC-43 visibility is limited to 3-40%, and removing the logo deletes the file', function () use ($appUp, $uploadDir) {
    $adm = client($appUp); $adm('POST', '/login', ['email' => 'admin@example.edu', 'password' => 'adminpass1']);
    same(40, $adm('PATCH', '/admin/logo', ['opacity' => 99])[1]['logo']['opacity']);
    same(3, $adm('PATCH', '/admin/logo', ['opacity' => 0])[1]['logo']['opacity']);
    same(200, $adm('DELETE', '/admin/logo')[0]);
    same(null, client($appUp)('GET', '/settings')[1]['logo']);
    check(!is_file($uploadDir . '/campus-logo.png'), 'file deleted');
    same(400, $adm('PATCH', '/admin/logo', ['opacity' => 10])[0]);
});
test('TC-44 the admin SMS log hides reset codes and is closed to normal users', function () use ($app, $db) {
    // this test needs messages that really reach sms_log, so it uses the real Sms class (console provider)
    $real = new App($db, new Sms($db, ['provider' => 'console', 'at_username' => '', 'at_key' => '']));
    $c = client($real); $c('POST', '/register', user(41));
    $c('POST', '/reset/request', ['email' => 'u41@example.edu']);
    $adm = client($real); $adm('POST', '/login', ['email' => 'admin@example.edu', 'password' => 'adminpass1']);
    [$s, $d] = $adm('GET', '/admin/sms');
    same(200, $s);
    $texts = implode(' ', array_column($d['sms'], 'message'));
    check(str_contains($texts, 'reset code: ******'), 'code is masked');
    check(!preg_match('/reset code: \d{6}/', $texts), 'no real code is shown');
    same(403, $c('GET', '/admin/sms')[0]);
});

// ---------- creating an admin account on the website ----------
test('TC-45 admin sign-up on the website is switched off until ADMIN_SIGNUP_CODE is set', function () use ($app) {
    putenv('ADMIN_SIGNUP_CODE=');
    [$s, $d] = client($app)('POST', '/admin/register', user(50) + ['code' => 'anything-at-all']);
    same(403, $s); check(str_contains($d['error'], 'switched off'), 'explains how to switch it on');
    putenv('ADMIN_SIGNUP_CODE=short');
    same(403, client($app)('POST', '/admin/register', user(50) + ['code' => 'short'])[0], 'a code under 8 characters is not accepted');
});
test('TC-46 with the right code an admin account is created and works; a wrong code is refused', function () use ($app) {
    putenv('ADMIN_SIGNUP_CODE=campus-admin-2026');
    same(403, client($app)('POST', '/admin/register', user(51) + ['code' => 'campus-admin-2025'])[0]);
    $c = client($app);
    [$s, $d] = $c('POST', '/admin/register', user(51) + ['code' => 'campus-admin-2026']);
    same(201, $s); same('admin', $d['user']['role']);
    same(200, $c('GET', '/admin/users')[0]);
    same(200, client($app)('POST', '/login', ['email' => 'u51@example.edu', 'password' => 'secret1', 'admin' => true])[0]);
});
test('TC-47 admin sign-up still checks the fields and refuses a duplicate email', function () use ($app) {
    putenv('ADMIN_SIGNUP_CODE=campus-admin-2026');
    same(400, client($app)('POST', '/admin/register', ['password' => '123'] + user(52) + ['code' => 'campus-admin-2026'])[0]);
    same(409, client($app)('POST', '/admin/register', user(51) + ['code' => 'campus-admin-2026'])[0]);
});
test('TC-48 the admin login explains when no administrator exists yet', function () use ($fake) {
    putenv('ADMIN_EMAIL=');
    $name = 'lostfound_test_noadmin_' . bin2hex(random_bytes(3));
    $d2 = Db::connect($name);
    try {
        [$s, $d] = client(new App($d2, $fake))('POST', '/login', ['email' => 'x@example.edu', 'password' => 'whatever1', 'admin' => true]);
        same(403, $s); check(str_contains($d['error'], 'No administrator account exists'), 'message');
    } finally { Db::drop($name); putenv('ADMIN_EMAIL=admin@example.edu'); }
});

$pass = 0; $fail = 0;
foreach ($tests as [$name, $fn]) {
    try { $fn(); $pass++; echo "ok     $name\n"; }
    catch (Throwable $e) { $fail++; echo "FAILED $name\n       " . $e->getMessage() . "\n"; }
}
Db::drop($dbName);
foreach (glob($uploadDir . '/*') ?: [] as $f) @unlink($f);
@rmdir($uploadDir);
echo "\n", count($tests), " tests, $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
