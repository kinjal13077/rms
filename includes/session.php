<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('CART_MAX_QTY', 5);

/**
 * Appends ?v=<last-modified time> to a static asset so browsers and the
 * host's cache fetch the new file after every upload.
 */
function asset_v($path) {
    $file = __DIR__ . '/../' . $path;
    return is_file($file) ? '?v=' . filemtime($file) : '';
}

/** Per-session token the chat assistant sends back with every request (CSRF protection). */
function assistantToken() {
    if (empty($_SESSION['assistant_token'])) {
        $_SESSION['assistant_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['assistant_token'];
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit();
    }
}

function requireAdmin() {
    if (!isLoggedIn() || !isAdmin()) {
        header("Location: ../login.php");
        exit();
    }
}

function itemImageUrl($image, $uploadsPrefix = 'uploads/') {
    if (preg_match('/^https?:\/\//i', $image)) {
        return $image;
    }
    return $uploadsPrefix . $image;
}

/**
 * Returns [page, perPage, offset, totalPages] for a given total row count.
 */
function paginate($totalRows, $perPage = 10) {
    $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;
    return [$page, $perPage, $offset, $totalPages];
}

/**
 * Renders Prev/Next + numbered pagination links, preserving existing query
 * params (e.g. status/rating filters) except 'page'.
 */
function renderPagination($page, $totalPages) {
    if ($totalPages <= 1) {
        return;
    }
    $params = $_GET;
    $buildUrl = function ($p) use ($params) {
        $params['page'] = $p;
        return '?' . http_build_query($params);
    };
    echo '<div class="pagination">';
    if ($page > 1) {
        echo '<a href="' . htmlspecialchars($buildUrl($page - 1)) . '"><i class="fa-solid fa-chevron-left"></i></a>';
    }
    $start = max(1, $page - 2);
    $end = min($totalPages, $page + 2);
    if ($start > 1) {
        echo '<a href="' . htmlspecialchars($buildUrl(1)) . '">1</a>';
        if ($start > 2) echo '<span class="pagination-dots">&hellip;</span>';
    }
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $page ? ' class="active"' : '';
        echo '<a href="' . htmlspecialchars($buildUrl($i)) . '"' . $active . '>' . $i . '</a>';
    }
    if ($end < $totalPages) {
        if ($end < $totalPages - 1) echo '<span class="pagination-dots">&hellip;</span>';
        echo '<a href="' . htmlspecialchars($buildUrl($totalPages)) . '">' . $totalPages . '</a>';
    }
    if ($page < $totalPages) {
        echo '<a href="' . htmlspecialchars($buildUrl($page + 1)) . '"><i class="fa-solid fa-chevron-right"></i></a>';
    }
    echo '</div>';
}
