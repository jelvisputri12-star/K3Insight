<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
if (current_user()) { header('Location: index.php'); exit; }
if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) { header('Location: setup.php'); exit; }
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    if (auth_is_rate_limited($pdo, 'login', $username)) {
        $error = 'Terlalu banyak percobaan masuk. Coba kembali dalam 15 menit.';
    } else {
        $query = $pdo->prepare('SELECT u.id, u.full_name, u.username, u.password_hash, r.role_key, r.role_name FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.username = :username AND u.is_active = 1 LIMIT 1');
        $query->execute(['username' => $username]);
        $user = $query->fetch();
        if ($user && password_verify((string) ($_POST['password'] ?? ''), $user['password_hash'])) {
            unset($user['password_hash']);
            auth_clear_login_failures($pdo, $username);
            session_regenerate_id(true);
            $_SESSION['user'] = $user;
            audit_log($pdo, 'login', 'user', (int) $user['id']);
            header('Location: index.php'); exit;
        }
        auth_record_attempt($pdo, 'login', $username);
        $error = 'Username atau kata sandi tidak sesuai.';
    }
}
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Masuk | K3 Insight</title><link rel="stylesheet" href="assets/css/style.css"></head>
<body class="auth-page"><main class="auth-card"><div class="brand-icon">K3</div><p class="eyebrow">WORKPLACE SAFETY ANALYTICS</p><h1>Masuk ke K3 Insight</h1><p class="auth-intro">Gunakan akun yang terdaftar untuk melanjutkan.</p>
<?php if ($error): ?><div class="auth-error"><?= e($error) ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?><label>Username<input name="username" required autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>"></label><label>Kata sandi<input type="password" name="password" required autocomplete="current-password"></label><button class="auth-submit" type="submit">Masuk</button></form><p class="auth-intro auth-register-link">Belum punya akun? <a href="register.php">Daftar di sini</a></p></main></body></html>
