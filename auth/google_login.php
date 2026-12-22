<?php
require_once __DIR__ . '/../config/GoogleOAuth.php';
require_once __DIR__ . '/../includes/session_bootstrap.php';
higoffe_session_start();

$_SESSION['google_oauth_popup'] = !empty($_GET['popup']);

if (!GoogleOAuth::isConfigured()) {
    GoogleOAuth::finishRedirect('/auth/login.php?google_error=' . urlencode('Google sign-in is not configured yet.'));
}

$state = bin2hex(random_bytes(24));
$_SESSION['google_oauth_state'] = $state;

header('Location: ' . GoogleOAuth::authUrl($state));
exit;
