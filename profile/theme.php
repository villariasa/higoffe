<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../includes/auth_check.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$pref = (string) ($_POST['theme_pref'] ?? '');
if (!in_array($pref, ['system', 'light', 'dark'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid theme preference']);
    exit;
}

$pdo = (new Database())->connect();
$ok = (new User($pdo))->setThemePref((string) $_SESSION['user_id'], $pref);
if ($ok) {
    $_SESSION['theme_pref'] = $pref;
}

echo json_encode(['ok' => $ok, 'theme_pref' => $pref]);
