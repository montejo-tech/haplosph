<?php

declare(strict_types=1);

// Phase 1 test runner. Run from the project folder:  php tests/run.php
// It uses only the *_test database and refuses to run against any other database.

putenv('APP_ENV=testing');
putenv('APP_DEBUG=true');
putenv('DB_DATABASE=tenant_rental_management_test');

require dirname(__DIR__).'/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Installer;
use App\Core\Permission;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\Validator;

if (PHP_SAPI !== 'cli') {
    exit("Run this file from the command line.\n");
}

$testDb = (string) Config::get('database.database');
if (!str_ends_with($testDb, '_test')) {
    fwrite(STDERR, "Refusing to run: database '{$testDb}' does not end in _test.\n");
    exit(1);
}

$results = ['passed' => 0, 'failed' => []];

function check(string $name, callable $test): void
{
    global $results;
    try {
        $test();
        $results['passed']++;
        echo "  ok    {$name}\n";
    } catch (Throwable $e) {
        $results['failed'][] = $name.' — '.$e->getMessage();
        echo "  FAIL  {$name}\n        ".$e->getMessage()."\n";
    }
}

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

echo "Unit checks\n";

check('validator: required rejects empty values', static function (): void {
    expect(Validator::make(['name' => '  '], ['name' => ['required']])->fails(), 'blank name should fail');
});

check('validator: email rule accepts a valid address and rejects a bad one', static function (): void {
    expect(!Validator::make(['email' => 'a@b.test'], ['email' => ['required', 'email']])->fails(), 'valid email failed');
    expect(Validator::make(['email' => 'not-an-email'], ['email' => ['email']])->fails(), 'bad email passed');
});

check('validator: max and min limit length', static function (): void {
    expect(Validator::make(['code' => str_repeat('x', 191)], ['code' => ['max:190']])->fails(), 'overlong value passed');
    expect(Validator::make(['code' => 'ab'], ['code' => ['min:3']])->fails(), 'short value passed');
});

check('validator: in rule accepts only listed options', static function (): void {
    expect(Validator::make(['s' => 'paid'], ['s' => ['in:open,paid']])->fails() === false, 'listed option failed');
    expect(Validator::make(['s' => 'lost'], ['s' => ['in:open,paid']])->fails(), 'unlisted option passed');
});

check('csrf: accepts the session token and rejects others', static function (): void {
    $token = Csrf::token();
    expect(Csrf::verify($token), 'session token rejected');
    expect(!Csrf::verify('forged'), 'forged token accepted');
    expect(!Csrf::verify(null), 'missing token accepted');
});

check('installer: splits SQL into statements and drops comment lines', static function (): void {
    $parts = Installer::statements("-- note\nCREATE TABLE a (x INT);\nINSERT INTO a VALUES (1);\n");
    expect(count($parts) === 2, 'expected 2 statements, got '.count($parts));
    expect(str_starts_with($parts[0], 'CREATE TABLE'), 'first statement wrong');
});

check('router: matches named parameters', static function (): void {
    $router = new Router();
    $router->get('/items/{id}', static fn (Request $r, string $id): Response => Response::html('item-'.$id));
    $response = $router->dispatch(new Request('GET', '/items/42'));
    expect($response->body() === 'item-42', 'parameter not passed: '.$response->body());
});

check('router: unknown path gives 404', static function (): void {
    $response = (new Router())->dispatch(new Request('GET', '/nothing-here'));
    expect($response->status() === 404, 'expected 404, got '.$response->status());
});

check('router: known path with wrong method gives 405', static function (): void {
    $router = new Router();
    $router->post('/only-post', static fn (Request $r): Response => Response::html('ok'));
    $response = $router->dispatch(new Request('GET', '/only-post'));
    expect($response->status() === 405, 'expected 405, got '.$response->status());
});

check('error pages do not show internal detail', static function (): void {
    $body = Response::abort(404)->body();
    expect(str_contains($body, 'We could not find the page'), 'friendly 404 text missing');
    expect(!str_contains($body, 'Stack trace'), 'stack trace text leaked');
});

echo "\nDatabase checks (".$testDb.")\n";

try {
    Installer::recreateTestDatabase($testDb);
    $applied = Installer::migrate();
    expect($applied === ['0001_foundation.sql'], 'unexpected migrations: '.implode(',', $applied));
    expect(Installer::migrate() === [], 'migrations ran twice');
    Installer::seedDemo();
    Installer::seedDemo();
    echo "  ok    database rebuilt, migrated once, seed run twice\n";
    $results['passed']++;
} catch (Throwable $e) {
    $results['failed'][] = 'database setup — '.$e->getMessage();
    echo "  FAIL  database setup\n        ".$e->getMessage()."\n";
}

check('seed: demo accounts are created once', static function (): void {
    $count = (int) Database::value('SELECT COUNT(*) FROM users WHERE is_demo = 1');
    expect($count === 6, "expected 6 demo users, found {$count}");
});

check('seed: passwords are stored as bcrypt hashes, not plain text', static function (): void {
    $hash = (string) Database::value("SELECT password_hash FROM users WHERE email = 'admin@tenantrental.test'");
    expect(str_starts_with($hash, '$2y$'), 'hash is not bcrypt');
    expect($hash !== Installer::DEMO_PASSWORD, 'password stored as plain text');
});

check('auth: correct password signs in', static function (): void {
    Session::forget('auth.user_id');
    Session::forget('auth.organization_id');
    Auth::reset();
    $result = Auth::attempt('admin@tenantrental.test', Installer::DEMO_PASSWORD, '127.0.0.1');
    expect($result === 'ok', "expected ok, got {$result}");
    expect(Auth::check(), 'not signed in after ok');
});

check('auth: admin holds users.manage, cashier does not', static function (): void {
    expect(Auth::can('users.manage'), 'admin lacks users.manage');
    Auth::reset();
    $cashier = (int) Database::value("SELECT id FROM users WHERE email = 'cashier@tenantrental.test'");
    Session::put('auth.user_id', $cashier);
    Session::put('auth.organization_id', 1);
    expect(!Auth::can('users.manage'), 'cashier can manage users');
    expect(Auth::can('payments.record'), 'cashier cannot record payments');
});

check('auth: wrong password and unknown email are both refused', static function (): void {
    expect(Auth::attempt('admin@tenantrental.test', 'wrong-password', '127.0.0.1') === 'invalid', 'wrong password not refused');
    expect(Auth::attempt('nobody@tenantrental.test', 'anything', '127.0.0.1') === 'invalid', 'unknown email not refused');
});

check('auth: successful sign-in is written to the activity log', static function (): void {
    Auth::attempt('admin@tenantrental.test', Installer::DEMO_PASSWORD, '127.0.0.1');
    $count = (int) Database::value("SELECT COUNT(*) FROM activity_logs WHERE action = 'auth.login'");
    expect($count >= 1, 'no auth.login row');
});

check('permissions: roles from another organization never count', static function (): void {
    $admin = (int) Database::value("SELECT id FROM users WHERE email = 'admin@tenantrental.test'");
    expect(Permission::keys($admin, 999) === [], 'permissions leaked to an organization the user is not in');
    expect(!Permission::has($admin, 999, 'dashboard.view'), 'dashboard.view leaked across organizations');
});

check('throttle: six failures for one email block the next attempt', static function (): void {
    $email = 'throttle@tenantrental.test';
    for ($i = 0; $i < 5; $i++) {
        Auth::attempt($email, 'nope', '10.0.0.9');
    }
    expect(Auth::attempt($email, 'nope', '10.0.0.9') === 'throttled', 'attempt was not throttled');
});

check('auth: a disabled account cannot sign in', static function (): void {
    Database::run("UPDATE users SET status = 'disabled' WHERE email = 'maintenance@tenantrental.test'");
    $result = Auth::attempt('maintenance@tenantrental.test', Installer::DEMO_PASSWORD, '127.0.0.2');
    Database::run("UPDATE users SET status = 'active' WHERE email = 'maintenance@tenantrental.test'");
    expect($result === 'disabled', "expected disabled, got {$result}");
});

Database::disconnect();

echo "\n".$results['passed'].' passed, '.count($results['failed'])." failed\n";
foreach ($results['failed'] as $failure) {
    echo " - {$failure}\n";
}

exit($results['failed'] === [] ? 0 : 1);
