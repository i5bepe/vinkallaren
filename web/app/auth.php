<?php
declare(strict_types=1);

const SESSION_DAYS = 30;
const LOGIN_MAX_FAILS = 8;      // per adress
const LOGIN_MAX_FAILS_ALL = 60; // totalt, mot utspridda gissningar
const LOGIN_WINDOW_MIN = 15;

function start_session(): void
{
    $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.gc_maxlifetime', (string)(SESSION_DAYS * 86400));
    session_name('vinkallare');
    session_set_cookie_params([
        'lifetime' => SESSION_DAYS * 86400,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}

function is_local_request(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && empty($_SERVER['HTTP_X_FORWARDED_FOR']);
}

function login_required(): bool
{
    return (config()['password_hash'] ?? '') !== '';
}

function is_logged_in(): bool
{
    if (!login_required()) {
        if (!is_local_request()) {
            http_response_code(503);
            exit('Inget lösenord är konfigurerat. Sätt password_hash i config.php.');
        }
        return true;
    }
    return !empty($_SESSION['auth']);
}

function client_hash(): string
{
    return hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
}

/** För många misslyckade försök den senaste kvarten? */
function login_blocked(): bool
{
    $since = 'at > NOW() - INTERVAL ' . LOGIN_WINDOW_MIN . ' MINUTE';
    $mine = (int)q("SELECT COUNT(*) FROM vin_login_fails WHERE client = ? AND $since", [client_hash()])->fetchColumn();
    $all = (int)q("SELECT COUNT(*) FROM vin_login_fails WHERE $since")->fetchColumn();
    return $mine >= LOGIN_MAX_FAILS || $all >= LOGIN_MAX_FAILS_ALL;
}

/** Returnerar null vid lyckad inloggning, annars ett felmeddelande. */
function try_login(string $password): ?string
{
    if (login_blocked()) {
        return 'För många försök. Vänta ' . LOGIN_WINDOW_MIN . ' minuter och försök igen.';
    }
    if (password_verify($password, config()['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['auth'] = true;
        return null;
    }
    q('INSERT INTO vin_login_fails (client) VALUES (?)', [client_hash()]);
    q('DELETE FROM vin_login_fails WHERE at < NOW() - INTERVAL 1 DAY');
    sleep(1);
    return 'Fel lösenord.';
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ogiltig formulärtoken. Ladda om sidan och försök igen.');
    }
}

function flash(string $msg): void
{
    $_SESSION['flash'] = $msg;
}

function take_flash(): ?string
{
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}
