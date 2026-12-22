<?php
// Native Google OAuth 2.0 helper — no Composer/SDK required.
// Resolves credentials from environment variables first, then
// config/google_credentials.php (same pattern as Database.php / Uploads.php).
class GoogleOAuth {
    private static function resolve(string $env_name, string $const_name): string {
        $val = getenv($env_name);
        if (!$val) {
            $file = __DIR__ . '/google_credentials.php';
            if (file_exists($file)) {
                require_once $file;
                $val = defined($const_name) ? constant($const_name) : '';
            }
        }
        return trim((string) $val);
    }

    public static function clientId(): string {
        return self::resolve('GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_ID');
    }

    public static function clientSecret(): string {
        return self::resolve('GOOGLE_CLIENT_SECRET', 'GOOGLE_CLIENT_SECRET');
    }

    public static function redirectUri(): string {
        $custom = self::resolve('GOOGLE_REDIRECT_URI', 'GOOGLE_REDIRECT_URI');
        if ($custom !== '') {
            return $custom;
        }
        $appUrl = rtrim(getenv('APP_URL') ?: 'https://higoffe-bwy1.onrender.com', '/');
        return $appUrl . '/auth/google_callback.php';
    }

    public static function isConfigured(): bool {
        return self::clientId() !== '' && self::clientSecret() !== '';
    }

    public static function authUrl(string $state): string {
        $params = http_build_query([
            'client_id'     => self::clientId(),
            'redirect_uri'  => self::redirectUri(),
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            'prompt'        => 'select_account',
        ]);
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $params;
    }

    public static function exchangeCode(string $code): ?array {
        $body = http_build_query([
            'code'          => $code,
            'client_id'     => self::clientId(),
            'client_secret' => self::clientSecret(),
            'redirect_uri'  => self::redirectUri(),
            'grant_type'    => 'authorization_code',
        ]);
        return self::httpJson('https://oauth2.googleapis.com/token', 'POST', $body, [
            'Content-Type: application/x-www-form-urlencoded',
        ]);
    }

    public static function fetchUserInfo(string $access_token): ?array {
        return self::httpJson('https://www.googleapis.com/oauth2/v3/userinfo', 'GET', null, [
            'Authorization: Bearer ' . $access_token,
        ]);
    }

    private static function httpJson(string $url, string $method, ?string $body, array $headers): ?array {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_POSTFIELDS     => $body,
            ]);
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($raw === false || $code < 200 || $code >= 300) {
                return null;
            }
            $data = json_decode($raw, true);
            return is_array($data) ? $data : null;
        }
        $ctx = stream_context_create([
            'http' => [
                'method'        => $method,
                'header'        => implode("\r\n", $headers) . "\r\n",
                'content'       => $body ?? '',
                'timeout'       => 12,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) return null;
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /**
     * Redirects to $url, closing the OAuth popup and navigating the opener if
     * the flow was started in a popup window.
     */
    public static function finishRedirect(string $url): never {
        $isPopup = !empty($_SESSION['google_oauth_popup']);
        unset($_SESSION['google_oauth_popup']);
        if ($isPopup) {
            $jsonUrl = json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            header('Content-Type: text/html; charset=UTF-8');
            echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Signing in…</title></head><body><script>';
            echo 'if (window.opener && !window.opener.closed) { window.opener.location.href = ' . $jsonUrl . '; window.close(); }';
            echo ' else { window.location.replace(' . $jsonUrl . '); }';
            echo '</script></body></html>';
            exit;
        }
        header('Location: ' . $url);
        exit;
    }
}
