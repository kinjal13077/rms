<?php
/**
 * Shared bootstrap for admin pages. Include it BEFORE admin_header.php so a
 * page can handle its POST actions and redirect (Post/Redirect/Get) before
 * any HTML has been sent.
 */
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/session.php';
requireAdmin();

/** Per-session token every admin form sends back (CSRF protection). */
function admin_csrf_token() {
    if (empty($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['admin_csrf'];
}

function admin_csrf_field() {
    return '<input type="hidden" name="csrf" value="' . admin_csrf_token() . '">';
}

function admin_csrf_valid() {
    return isset($_POST['csrf']) && is_string($_POST['csrf'])
        && hash_equals(admin_csrf_token(), $_POST['csrf']);
}

/** Stores a one-time message shown at the top of the next admin page. */
function admin_flash($type, $message) {
    $_SESSION['admin_flash'] = ['type' => $type === 'error' ? 'error' : 'success', 'message' => $message];
}

function admin_take_flash() {
    if (empty($_SESSION['admin_flash'])) {
        return null;
    }
    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
    return $flash;
}

/** Redirects back to the list page, keeping the current page number and filter. */
function admin_redirect($page, array $keep = ['page', 'status', 'rating']) {
    $params = [];
    foreach ($keep as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $params[$key] = $_GET[$key];
        }
    }
    header('Location: ' . $page . ($params ? '?' . http_build_query($params) : ''));
    exit();
}

/** Current URL minus the given query keys (used for "close modal" links). */
function admin_url_without($page, array $drop = ['edit']) {
    $params = $_GET;
    foreach ($drop as $key) {
        unset($params[$key]);
    }
    return $page . ($params ? '?' . http_build_query($params) : '');
}
