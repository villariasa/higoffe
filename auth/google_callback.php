<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/GoogleOAuth.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../includes/session_bootstrap.php';
higoffe_session_start();

$state = (string) ($_GET['state'] ?? '');
$code  = (string) ($_GET['code'] ?? '');
$savedState = (string) ($_SESSION['google_oauth_state'] ?? '');
unset($_SESSION['google_oauth_state']);

if ($code === '' || $savedState === '' || !hash_equals($savedState, $state)) {
    header('Location: /auth/login.php?google_error=' . urlencode('Google sign-in was cancelled or expired.'));
    exit;
}

$tokenData = GoogleOAuth::exchangeCode($code);
$accessToken = (string) ($tokenData['access_token'] ?? '');
if ($accessToken === '') {
    header('Location: /auth/login.php?google_error=' . urlencode('Could not verify Google login. Please try again.'));
    exit;
}

// Decode id_token JWT directly from Google's HTTPS token response to avoid an extra round-trip
$profile = null;
if (!empty($tokenData['id_token'])) {
    $parts = explode('.', (string) $tokenData['id_token']);
    if (count($parts) === 3) {
        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        if (is_array($payload) && !empty($payload['sub']) && !empty($payload['email'])) {
            $profile = $payload;
        }
    }
}
if (!$profile) {
    $profile = GoogleOAuth::fetchUserInfo($accessToken);
}
$googleId = (string) ($profile['sub'] ?? '');
$email    = strtolower(trim((string) ($profile['email'] ?? '')));
$name     = trim((string) ($profile['name'] ?? 'Higoffe User'));
$picture  = trim((string) ($profile['picture'] ?? ''));

if ($googleId === '' || $email === '' || empty($profile['email_verified'])) {
    header('Location: /auth/login.php?google_error=' . urlencode('Your Google account must have a verified email address.'));
    exit;
}

$pdo = (new Database())->connect();
$userModel = new User($pdo);

// Check by google_id first, then fall back to matching existing email
$user = $userModel->getByGoogleId($googleId);
if (!$user) {
    $user = $userModel->getByEmail($email);
    if ($user) {
        $userModel->linkGoogleId((string) $user['user_id'], $googleId, $picture);
        $user = $userModel->getById((string) $user['user_id']);
    }
}

if ($user) {
    if (!empty($user['is_suspended'])) {
        header('Location: /auth/login.php?google_error=' . urlencode('This account has been suspended.'));
        exit;
    }
    $_SESSION['user_id']    = $user['user_id'];
    $_SESSION['role']       = $user['role'];
    $_SESSION['full_name']  = $user['full_name'];
    $_SESSION['avatar_url'] = $user['avatar_url'] ?? '';
    header('Location: ' . ($user['role'] === 'admin' ? '/admin/index.php' : '/feed/index.php'));
    exit;
}

// New user — let them choose Customer or Seller before creating the account
$_SESSION['pending_google_user'] = [
    'google_id'  => $googleId,
    'email'      => $email,
    'full_name'  => $name !== '' ? $name : 'Higoffe User',
    'avatar_url' => $picture,
];
header('Location: /auth/google_choose_role.php');
exit;
