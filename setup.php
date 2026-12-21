<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';

if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    header('Location: login.php');
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $name = trim((string) ($_POST['full_name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if ($name === '' || mb_strlen($name) > 120) $errors[] = 'Nama wajib diisi (maksimal 120 karakter).';
    if (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $username)) $errors[] = 'Username harus 3–60 karakter dan hanya berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    if (strlen($password) < 12) $errors[] = 'Kata sandi admin minimal 12 karakter.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $pdo->query('SELECT id FROM roles WHERE role_key = "administrator" FOR UPDATE')->fetchColumn();
            if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                $pdo->rollBack();
                header('Location: login.php');
                exit;
            }
            $roleId = (int) $pdo->query('SELECT id FROM roles WHERE role_key = "administrator"')->fetchColumn();
            $insert = $pdo->prepare('INSERT INTO users (role_id, full_name, username, password_hash) VALUES (:role_id, :full_name, :username, :password_hash)');
            $insert->execute(['role_id' => $roleId, 'full_name' => $name, 'username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();
            $_SESSION['user'] = ['id' => $userId, 'full_name' => $name, 'username' => $username, 'role_key' => 'administrator', 'role_name' => 'Administrator'];
            session_regenerate_id(true);
            audit_log($pdo, 'create', 'user', $userId, ['role' => 'administrator', 'source' => 'first_run_setup']);
            $pdo->commit();
            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('K3 Insight initial administrator setup failed: ' . $e->getMessage());
            $errors[] = 'Akun admin belum dapat dibuat. Periksa konfigurasi database atau gunakan username lain.';
        }
    }
}
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Setup Admin | K3 Insight</title><link rel="stylesheet" href="assets/css/style.css"></head>
<body class="auth-page"><main class="auth-card"><div class="brand-icon">K3</div><p class="eyebrow">PENYIAPAN PERTAMA</p><h1>Buat administrator</h1><p class="auth-intro">Akun administrator pertama mengelola akses ke K3 Insight. Halaman ini otomatis terkunci setelah akun dibuat.</p>
<?php foreach ($errors as $error): ?><div class="auth-error"><?= e($error) ?></div><?php endforeach; ?>
<form method="post" autocomplete="off"><?= csrf_field() ?><label>Nama lengkap<input name="full_name" maxlength="120" required value="<?= e($_POST['full_name'] ?? '') ?>"></label><label>Username<input name="username" minlength="3" maxlength="60" required value="<?= e($_POST['username'] ?? '') ?>"></label><label>Kata sandi (minimal 12 karakter)<input type="password" name="password" minlength="12" required autocomplete="new-password"></label><button class="auth-submit" type="submit">Buat akun admin</button></form></main></body></html>
