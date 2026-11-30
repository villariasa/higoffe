<?php
require_once __DIR__ . '/../config/GoogleOAuth.php';
require_once __DIR__ . '/../includes/session_bootstrap.php';
higoffe_session_start();

if (!GoogleOAuth::isConfigured()) {
    header('Location: /auth/login.php?google_error=' . urlencode('Google sign-in is not configured yet.'));
    exit;
}

$state = bin2hex(random_bytes(24));
$_SESSION['google_oauth_state'] = $state;

header('Location: ' . GoogleOAuth::authUrl($state));
exit;
