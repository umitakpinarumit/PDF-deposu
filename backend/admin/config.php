<?php
session_name('yokdil_admin');
session_start();

define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'yokdil2025!');

require_once dirname(__DIR__) . '/config.php';

function requireLogin(): void {
    if (empty($_SESSION['admin_logged_in'])) {
        header('Location: index.php'); exit;
    }
}

function db(): PDO { return getDB(); }
