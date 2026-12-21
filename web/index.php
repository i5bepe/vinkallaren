<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/ai.php';
require __DIR__ . '/app/actions.php';

start_session();

$page = (string)($_GET['p'] ?? 'cellar');

if ($page === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $_SESSION = [];
    session_destroy();
    redirect('?p=login');
}

if (!is_logged_in()) {
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $error = try_login((string)($_POST['password'] ?? ''));
        if ($error === null) {
            redirect('?');
        }
    }
    require __DIR__ . '/app/pages/login.php';
    exit;
}

ensure_schema();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    redirect(handle_action((string)($_POST['action'] ?? '')));
}

$pages = ['cellar', 'pair', 'buy', 'soon', 'history', 'wine', 'edit', 'places'];
if (!in_array($page, $pages, true)) {
    $page = 'cellar';
}
require __DIR__ . "/app/pages/$page.php";
