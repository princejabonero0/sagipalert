<?php
require __DIR__ . '/inc/bootstrap.php';
if (!empty($_SESSION['uid'])) {
    $uid = (int)$_SESSION['uid'];
    $pdo = db();
    $st = $pdo->prepare('SELECT agency_id FROM users WHERE id = ?');
    $st->execute([$uid]);
    $agencyId = (int)($st->fetchColumn() ?: 0);
    if ($agencyId) {
        $pdo->prepare("UPDATE agencies SET operational_status='Offline' WHERE id=?")->execute([$agencyId]);
    }
    audit('logout', 'User logged out', $uid);
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
redirect('login.php');
