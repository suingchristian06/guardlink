<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function isLoggedIn() {
    return isset($_SESSION['user']) && is_array($_SESSION['user']) && isset($_SESSION['user']['id']);
}

function requireLogin($ajax = false) {
    if (isLoggedIn()) {
        return;
    }

    if ($ajax) {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => 'Unauthorized. Please login.',
            'type' => 'unauthorized'
        ]);
        exit();
    }

    header('Location: login.php');
    exit();
}

function currentUser() {
    return $_SESSION['user'] ?? null;
}

function requireAdmin($ajax = false) {
    requireLogin($ajax);

    $user = currentUser();
    $role = is_array($user) ? ($user['role'] ?? '') : '';
    if ($role === 'admin') {
        return;
    }

    if ($ajax) {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => 'Forbidden. Admin access required.',
            'type' => 'forbidden'
        ]);
        exit();
    }

    http_response_code(403);
    echo 'Forbidden';
    exit();
}

function requireNotGuard() {
    requireLogin(false);
    $user = currentUser();
    $role = is_array($user) ? ($user['role'] ?? '') : '';
    if ($role === 'guard') {
        header('Location: terminal.php');
        exit();
    }
}

