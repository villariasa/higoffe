<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../includes/auth_check.php';

$user_id = (string) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
if ($role !== 'customer' && $role !== 'seller') {
    http_response_code(403);
    exit;
}

$pdo = (new Database())->connect();
header('Cache-Control: no-store');
include __DIR__ . '/_conversation_list.php';
