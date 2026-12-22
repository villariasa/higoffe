<?php
// Shared by auth/register_customer.php, register_seller.php, and
// resend_verification.php — generates a fresh verification token, stores
// it, and emails a branded, multipart (HTML + plain text) verification link.
require_once __DIR__ . '/../config/Mailer.php';

function send_verification_email(PDO $pdo, User $userModel, int $user_id, string $full_name, string $email): bool {
    $token = bin2hex(random_bytes(32));
    $expires_at = date('Y-m-d H:i:s', time() + 24 * 60 * 60);
    $userModel->setVerificationToken($user_id, $token, $expires_at);

    $base_url = rtrim(getenv('APP_URL') ?: 'https://higoffe-bwy1.onrender.com', '/');
    $verify_url = $base_url . '/auth/verify.php?token=' . urlencode($token);
    $logo_url   = $base_url . '/assets/images/logo-nav.png';

    $safe_name = htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8');
    $safe_url  = htmlspecialchars($verify_url, ENT_QUOTES, 'UTF-8');
    $safe_logo = htmlspecialchars($logo_url, ENT_QUOTES, 'UTF-8');

    $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify your Higoffe account</title>
</head>
<body style="margin:0;padding:0;background-color:#faf7f2;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1c1917;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#faf7f2;padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background-color:#ffffff;border:1px solid #e7e5e4;border-radius:20px;overflow:hidden;">
          <!-- Header -->
          <tr>
            <td align="center" style="background-color:#3e2d1f;padding:24px 24px 20px;">
              <img src="{$safe_logo}" alt="Higoffe" height="36" style="display:block;height:36px;width:auto;border:0;">
            </td>
          </tr>
          <!-- Body -->
          <tr>
            <td style="padding:28px 28px 24px;">
              <h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:800;color:#1c1917;">
                Confirm your email address
              </h1>
              <p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#44403c;">
                Hi {$safe_name},
              </p>
              <p style="margin:0 0 22px;font-size:15px;line-height:1.6;color:#44403c;">
                Welcome to <strong>Higoffe</strong>! Tap the button below to verify your email and start discovering local cafés, sharing coffee moments, and ordering.
              </p>
              <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 22px;">
                <tr>
                  <td align="center" style="border-radius:999px;background-color:#e0701a;">
                    <a href="{$safe_url}" target="_blank" style="display:inline-block;padding:13px 28px;font-size:14px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:999px;">
                      Verify Email Address
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin:0 0 12px;font-size:13px;line-height:1.5;color:#78716c;">
                This verification link expires in <strong>24 hours</strong>. If you did not create a Higoffe account, you can safely ignore this message.
              </p>
              <hr style="border:0;border-top:1px solid #f5f5f4;margin:20px 0;">
              <p style="margin:0;font-size:12px;line-height:1.5;color:#a8a29e;word-break:break-all;">
                Button not working? Copy and paste this link into your browser:<br>
                <a href="{$safe_url}" style="color:#5c4330;text-decoration:underline;">{$safe_url}</a>
              </p>
            </td>
          </tr>
          <!-- Footer -->
          <tr>
            <td align="center" style="background-color:#faf7f2;padding:16px 24px;border-top:1px solid #f5f5f4;">
              <p style="margin:0;font-size:11px;color:#a8a29e;">
                Higoffe &middot; Local Café Community &amp; Ordering
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

    $text = "Hi {$full_name},\n\n"
          . "Welcome to Higoffe! Please verify your email address by opening the link below:\n\n"
          . "{$verify_url}\n\n"
          . "This link expires in 24 hours. If you did not create a Higoffe account, you can ignore this email.\n\n"
          . "— Higoffe";

    $mailer = new Mailer($pdo);
    return $mailer->send($email, 'Verify your Higoffe account', $html, $text);
}
