<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_is_valid(): bool
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

function require_valid_csrf(): void
{
    if (!csrf_is_valid()) {
        http_response_code(400);
        exit('Permintaan tidak valid. Muat ulang halaman dan coba kembali.');
    }
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_auth(): void
{
    global $pdo;
    if (!current_user()) {
        header('Location: login.php');
        exit;
    }
    $statement = $pdo->prepare('SELECT u.id, u.full_name, u.username, r.role_key, r.role_name FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = :id AND u.is_active = 1 LIMIT 1');
    $statement->execute(['id' => current_user()['id']]);
    $freshUser = $statement->fetch();
    if (!$freshUser) {
        unset($_SESSION['user']);
        header('Location: login.php');
        exit;
    }
    $_SESSION['user'] = $freshUser;
}

function has_role(array $allowedRoles): bool
{
    return current_user() !== null && in_array(current_user()['role_key'], $allowedRoles, true);
}

function require_role(array $allowedRoles): void
{
    require_auth();
    if (!has_role($allowedRoles)) {
        http_response_code(403);
        exit('Anda tidak memiliki izin untuk melakukan tindakan ini.');
    }
}

function audit_log(PDO $pdo, string $action, string $entityType, ?int $entityId = null, array $details = []): void
{
    $statement = $pdo->prepare('INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)');
    $user = current_user();
    $statement->execute([
        'user_id' => $user['id'] ?? null,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function auth_attempt_identity(string $username): string
{
    return hash('sha256', strtolower(trim($username)));
}

function auth_attempt_ip(): string
{
    // REMOTE_ADDR is intentionally used; client supplied forwarding headers are not trusted.
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function auth_is_rate_limited(PDO $pdo, string $type, string $username = ''): bool
{
    if ($type === 'register') {
        $q=$pdo->prepare("SELECT COUNT(*) FROM auth_attempts WHERE attempt_type='register' AND ip_address=:ip AND attempted_at>=NOW()-INTERVAL 1 HOUR");
        $q->execute(['ip'=>auth_attempt_ip()]);
        return (int)$q->fetchColumn() >= 5;
    }
    $q=$pdo->prepare("SELECT COUNT(*) FROM auth_attempts WHERE attempt_type='login' AND ip_address=:ip AND attempted_at>=NOW()-INTERVAL 15 MINUTE");
    $q->execute(['ip'=>auth_attempt_ip()]);$ipCount=(int)$q->fetchColumn();
    $q=$pdo->prepare("SELECT COUNT(*) FROM auth_attempts WHERE attempt_type='login' AND ip_address=:ip AND username_hash=:identity AND attempted_at>=NOW()-INTERVAL 15 MINUTE");
    $q->execute(['ip'=>auth_attempt_ip(),'identity'=>auth_attempt_identity($username)]);
    return $ipCount >= 40 || (int)$q->fetchColumn() >= 8;
}

function auth_record_attempt(PDO $pdo, string $type, string $username): void
{
    $q=$pdo->prepare('INSERT INTO auth_attempts(attempt_type,ip_address,username_hash) VALUES(:type,:ip,:identity)');
    $q->execute(['type'=>$type,'ip'=>auth_attempt_ip(),'identity'=>auth_attempt_identity($username)]);
    $pdo->exec('DELETE FROM auth_attempts WHERE attempted_at<NOW()-INTERVAL 1 DAY');
}

function auth_clear_login_failures(PDO $pdo, string $username): void
{
    $q=$pdo->prepare("DELETE FROM auth_attempts WHERE attempt_type='login' AND ip_address=:ip AND username_hash=:identity");
    $q->execute(['ip'=>auth_attempt_ip(),'identity'=>auth_attempt_identity($username)]);
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}
