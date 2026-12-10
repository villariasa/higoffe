<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class User {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getById(int $user_id) {
        $sql = "SELECT * FROM users WHERE user_id = :user_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $user_id]);
        return $stmt->fetch();
    }

    public function getByEmail(string $email) {
        $sql = "SELECT * FROM users WHERE email = :email";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["email" => $email]);
        return $stmt->fetch();
    }

    public function getByGoogleId(string $google_id) {
        $sql = "SELECT * FROM users WHERE google_id = :google_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["google_id" => $google_id]);
        return $stmt->fetch();
    }

    public function linkGoogleId(int $user_id, string $google_id, string $avatar_url = ''): void {
        $sql = "UPDATE users
                SET google_id = :google_id,
                    email_verified = TRUE,
                    avatar_url = CASE WHEN (avatar_url IS NULL OR avatar_url = '') AND :avatar_url != '' THEN :avatar_url2 ELSE avatar_url END
                WHERE user_id = :user_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "google_id"   => $google_id,
            "avatar_url"  => $avatar_url,
            "avatar_url2" => $avatar_url,
            "user_id"     => $user_id,
        ]);
    }

    public function createFromGoogle(string $role, string $full_name, string $email, string $google_id, string $avatar_url = ''): int {
        $password_hash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
        $user_id = IdGenerator::next($this->pdo, 'users', 'user_id');
        $sql = "INSERT INTO users (user_id, role, full_name, email, password_hash, phone, google_id, avatar_url, email_verified)
                VALUES (:user_id, :role, :full_name, :email, :password_hash, '', :google_id, :avatar_url, TRUE)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "user_id"       => $user_id,
            "role"          => $role,
            "full_name"     => $full_name,
            "email"         => $email,
            "password_hash" => $password_hash,
            "google_id"     => $google_id,
            "avatar_url"    => $avatar_url,
        ]);
        return $user_id;
    }

    public function create(string $role, string $full_name, string $email, string $password, string $phone = '') {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $user_id = IdGenerator::next($this->pdo, 'users', 'user_id');
        $sql = "INSERT INTO users (user_id, role, full_name, email, password_hash, phone)
                VALUES (:user_id, :role, :full_name, :email, :password_hash, :phone)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "user_id"       => $user_id,
            "role"          => $role,
            "full_name"     => $full_name,
            "email"         => $email,
            "password_hash" => $password_hash,
            "phone"         => $phone,
        ]);
        return $user_id;
    }

    public function updateProfile(int $user_id, string $bio, string $avatar_url, string $full_name): void {
        $sql = "UPDATE users SET bio = :bio, avatar_url = :avatar_url, full_name = :full_name WHERE user_id = :user_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["bio" => $bio, "avatar_url" => $avatar_url, "full_name" => $full_name, "user_id" => $user_id]);
    }

    public function setVerificationToken(int $user_id, string $token, string $expires_at): void {
        $sql = "UPDATE users SET verification_token = :token, verification_token_expires_at = :expires_at
                WHERE user_id = :user_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["token" => $token, "expires_at" => $expires_at, "user_id" => $user_id]);
    }

    public function getByVerificationToken(string $token) {
        $sql = "SELECT * FROM users WHERE verification_token = :token";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["token" => $token]);
        return $stmt->fetch();
    }

    public function markVerified(int $user_id): void {
        $sql = "UPDATE users
                SET email_verified = TRUE, verification_token = NULL, verification_token_expires_at = NULL
                WHERE user_id = :user_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $user_id]);
    }

    public function setSuspended(int $user_id, bool $is_suspended) {
        $sql = "UPDATE users SET is_suspended = :is_suspended WHERE user_id = :user_id";
        $stmt = $this->pdo->prepare($sql);
        // pdo_pgsql turns PHP false into '' which Postgres rejects for
        // boolean columns — bind as 'true'/'false' strings instead.
        return $stmt->execute(["is_suspended" => $is_suspended ? 'true' : 'false', "user_id" => $user_id]);
    }

    // Hard-delete a user. The DB schema uses ON DELETE CASCADE / SET NULL on
    // child tables (conversations, orders, posts, notifications, etc.) so the
    // row can be removed cleanly. Admin accounts are protected — an admin
    // cannot delete themselves or another admin this way.
    public function delete(int $user_id, int $requesting_admin_id): bool {
        if ($user_id === $requesting_admin_id) {
            return false; // can't delete yourself
        }
        // Guard: never delete another admin.
        $check = $this->pdo->prepare("SELECT role FROM users WHERE user_id = :id");
        $check->execute(["id" => $user_id]);
        $target = $check->fetch();
        if (!$target || $target['role'] === 'admin') {
            return false;
        }
        $stmt = $this->pdo->prepare("DELETE FROM users WHERE user_id = :user_id");
        $stmt->execute(["user_id" => $user_id]);
        return $stmt->rowCount() === 1;
    }

    // Admin user list
    public function getAll() {
        $sql = "SELECT * FROM users ORDER BY user_id";
        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll();
    }

    public function getThemePref(int $user_id): string {
        $stmt = $this->pdo->prepare("SELECT theme_pref FROM users WHERE user_id = :user_id");
        $stmt->execute(["user_id" => $user_id]);
        $val = (string) ($stmt->fetchColumn() ?: 'system');
        return in_array($val, ['system', 'light', 'dark'], true) ? $val : 'system';
    }

    public function setThemePref(int $user_id, string $pref): bool {
        if (!in_array($pref, ['system', 'light', 'dark'], true)) {
            return false;
        }
        $stmt = $this->pdo->prepare("UPDATE users SET theme_pref = :pref WHERE user_id = :user_id");
        return $stmt->execute(["pref" => $pref, "user_id" => $user_id]);
    }
}
