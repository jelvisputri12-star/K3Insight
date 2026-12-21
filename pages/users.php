<?php
require_role(['administrator']);
$roles = $pdo->query('SELECT id, role_key, role_name FROM roles ORDER BY id')->fetchAll();
$errors = [];
$action = (string) ($_GET['action'] ?? '');
$targetId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $operation = (string) ($_POST['operation'] ?? '');
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    try {
        $pdo->beginTransaction();
        if ($operation === 'toggle' && $id) {
            $lookup = $pdo->prepare('SELECT u.id, u.is_active, r.role_key FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=:id FOR UPDATE');
            $lookup->execute(['id' => $id]);
            $target = $lookup->fetch();
            if (!$target) throw new RuntimeException('Akun tidak ditemukan.');
            if ((int) $target['is_active'] === 1) {
                if ($id === (int) current_user()['id']) throw new RuntimeException('Anda tidak dapat menonaktifkan akun yang sedang digunakan.');
                if ($target['role_key'] === 'administrator') {
                    $activeAdmins = $pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.role_key='administrator' AND u.is_active=1 FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
                    if (count($activeAdmins) <= 1) throw new RuntimeException('Administrator aktif terakhir tidak dapat dinonaktifkan.');
                }
                $newStatus = 0;
            } else $newStatus = 1;
            $update = $pdo->prepare('UPDATE users SET is_active=:active WHERE id=:id');
            $update->execute(['active' => $newStatus, 'id' => $id]);
            audit_log($pdo, $newStatus ? 'activate' : 'deactivate', 'user', $id);
            $pdo->commit();
            set_flash('success', $newStatus ? 'Akun berhasil diaktifkan.' : 'Akun berhasil dinonaktifkan.');
            header('Location: index.php?page=users'); exit;
        }

        $name = trim((string) ($_POST['full_name'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $roleId = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $password = (string) ($_POST['password'] ?? '');
        if ($name === '' || mb_strlen($name) > 120) $errors[] = 'Nama wajib diisi (maksimal 120 karakter).';
        if (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $username)) $errors[] = 'Username harus 3–60 karakter dan hanya berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
        $roleCheck = $pdo->prepare('SELECT role_key FROM roles WHERE id=:id');
        $roleCheck->execute(['id' => $roleId]);
        $roleKey = $roleCheck->fetchColumn();
        if (!$roleKey) $errors[] = 'Role yang dipilih tidak valid.';
        if ($operation === 'create' && strlen($password) < 12) $errors[] = 'Kata sandi awal minimal 12 karakter.';
        if ($operation === 'update' && $password !== '' && strlen($password) < 12) $errors[] = 'Kata sandi baru minimal 12 karakter.';
        if ($id && $id === (int) current_user()['id'] && $roleKey !== 'administrator') $errors[] = 'Role akun administrator yang sedang digunakan tidak dapat diturunkan.';

        if ($operation === 'update' && $id) {
            $currentRole = $pdo->prepare('SELECT r.role_key, u.is_active FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=:id FOR UPDATE');
            $currentRole->execute(['id' => $id]);
            $current = $currentRole->fetch();
            if (!$current) $errors[] = 'Akun pengguna tidak ditemukan.';
            elseif ($current['role_key'] === 'administrator' && (int)$current['is_active'] === 1 && $roleKey !== 'administrator') {
                $activeAdmins = $pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.role_key='administrator' AND u.is_active=1 FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
                if (count($activeAdmins) <= 1) $errors[] = 'Role administrator aktif terakhir tidak dapat diubah.';
            }
        }

        if ($errors) {
            $pdo->rollBack();
            $action = $operation === 'update' ? 'edit' : 'create';
            $targetId = $id;
        } elseif ($operation === 'create') {
            $insert = $pdo->prepare('INSERT INTO users (role_id, full_name, username, password_hash) VALUES (:role_id, :full_name, :username, :password_hash)');
            $insert->execute(['role_id' => $roleId, 'full_name' => $name, 'username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
            $newId = (int) $pdo->lastInsertId();
            audit_log($pdo, 'create', 'user', $newId, ['username' => $username, 'role_key' => $roleKey]);
            $pdo->commit();
            set_flash('success', 'Akun pengguna berhasil dibuat. Sampaikan username dan kata sandi awal melalui jalur aman.');
            header('Location: index.php?page=users'); exit;
        } elseif ($operation === 'update' && $id) {
            if ($password !== '') {
                $update = $pdo->prepare('UPDATE users SET role_id=:role_id, full_name=:full_name, username=:username, password_hash=:password_hash WHERE id=:id');
                $update->execute(['role_id' => $roleId, 'full_name' => $name, 'username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
            } else {
                $update = $pdo->prepare('UPDATE users SET role_id=:role_id, full_name=:full_name, username=:username WHERE id=:id');
                $update->execute(['role_id' => $roleId, 'full_name' => $name, 'username' => $username, 'id' => $id]);
            }
            audit_log($pdo, 'update', 'user', $id, ['username' => $username, 'role_key' => $roleKey, 'password_reset' => $password !== '']);
            $pdo->commit();
            set_flash('success', 'Akun pengguna berhasil diperbarui.');
            header('Location: index.php?page=users'); exit;
        } else {
            $pdo->rollBack();
            $errors[] = 'Permintaan tidak valid.';
            $action = 'create';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('K3 Insight user management failed: ' . $e->getMessage());
        $errors[] = $e instanceof RuntimeException ? $e->getMessage() : ($e instanceof PDOException && $e->getCode() === '23000' ? 'Username tersebut sudah digunakan.' : 'Perubahan akun belum dapat disimpan.');
        if ($operation === 'update') { $action = 'edit'; $targetId = $id; } else $action = 'create';
    }
}

$editing = null;
if ($action === 'edit' && $targetId) {
    $query = $pdo->prepare('SELECT id, full_name, username, role_id FROM users WHERE id=:id');
    $query->execute(['id' => $targetId]);
    $editing = $query->fetch();
    if (!$editing) { $errors[] = 'Akun pengguna tidak ditemukan.'; $action = ''; }
}
$flash = take_flash();
$userRows = $pdo->query('SELECT u.id, u.full_name, u.username, u.is_active, u.created_at, r.role_key, r.role_name FROM users u JOIN roles r ON r.id=u.role_id ORDER BY u.is_active DESC, r.id ASC, u.full_name ASC')->fetchAll();
$form = $_POST ?: ($editing ?: []);
?>
<div class="topbar"><div class="section-period">SYSTEM ACCESS</div><div class="topbar-right"><div class="profile"><div class="profile-avatar"><?= e(strtoupper(substr(current_user()['full_name'], 0, 1))) ?></div><div><div class="profile-name"><?= e(current_user()['full_name']) ?></div><div class="profile-role"><?= e(current_user()['role_name']) ?></div></div></div><form action="logout.php" method="post" class="topbar-logout"><?= csrf_field() ?><button type="submit" title="Keluar">↗</button></form></div></div>
<section class="welcome-row"><div><div class="eyebrow"><span></span> SYSTEM</div><h1>Manajemen Pengguna</h1><p>Atur akun dan role. Akun nonaktif tidak dapat masuk ke aplikasi.</p></div><span class="section-period"><?= count($userRows) ?> AKUN</span></section>
<?php if ($flash): ?><div class="form-notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="form-notice error"><?= e($error) ?></div><?php endforeach; ?>
<?php if (in_array($action, ['create', 'edit'], true)): ?>
<article class="panel management-form-panel"><div class="panel-heading"><div><div class="panel-title-icon green-icon">♙</div><div><h3><?= $action === 'edit' ? 'Edit akun pengguna' : 'Buat akun pengguna' ?></h3><p>Role menentukan izin di sisi server</p></div></div><a class="mini-link" href="?page=users">Kembali</a></div>
<form method="post" class="management-form"><?= csrf_field() ?><input type="hidden" name="operation" value="<?= $action === 'edit' ? 'update' : 'create' ?>"><?php if ($action === 'edit'): ?><input type="hidden" name="id" value="<?= (int)$targetId ?>"><?php endif; ?>
<label>Nama lengkap<input name="full_name" maxlength="120" required value="<?= e($form['full_name'] ?? '') ?>"></label><label>Username<input name="username" minlength="3" maxlength="60" required value="<?= e($form['username'] ?? '') ?>"></label>
<label>Role<select name="role_id" required><?php foreach ($roles as $role): ?><option value="<?= (int)$role['id'] ?>" <?= (string)($form['role_id'] ?? '') === (string)$role['id'] ? 'selected' : '' ?>><?= e($role['role_name']) ?></option><?php endforeach; ?></select></label>
<label><?= $action === 'edit' ? 'Kata sandi baru (opsional)' : 'Kata sandi awal (minimal 12 karakter)' ?><input type="password" name="password" <?= $action === 'create' ? 'required minlength="12"' : 'minlength="12"' ?> autocomplete="new-password"></label>
<div class="form-actions form-wide"><a class="button-secondary" href="?page=users">Batal</a><button class="button-primary" type="submit">Simpan akun</button></div></form></article>
<?php else: ?>
<section class="panel recent-panel"><div class="panel-heading"><div><div class="panel-title-icon green-icon">♙</div><div><h3>Akun terdaftar</h3><p>Nonaktifkan akun untuk mencabut akses tanpa menghapus riwayat audit.</p></div></div><a class="button-primary" href="?page=users&action=create">＋ Tambah pengguna</a></div><div class="table-wrap"><table class="data-table management-table"><thead><tr><th>NAMA</th><th>USERNAME</th><th>ROLE</th><th>STATUS</th><th>AKUN DIBUAT</th><th>AKSI</th></tr></thead><tbody>
<?php foreach ($userRows as $row): ?><tr><td><?= e($row['full_name']) ?></td><td><?= e($row['username']) ?></td><td><?= e($row['role_name']) ?></td><td><span class="severity-badge <?= (int)$row['is_active'] ? 'ringan' : 'berat' ?>"><?= (int)$row['is_active'] ? 'Aktif' : 'Menunggu persetujuan' ?></span></td><td><?= e($row['created_at']) ?></td><td class="row-actions"><a href="?page=users&action=edit&id=<?= (int)$row['id'] ?>">Edit</a><?php if ((int)$row['id'] !== (int)current_user()['id']): ?><form method="post" data-confirm="<?= (int)$row['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?> akun <?= e($row['username']) ?>?"><?= csrf_field() ?><input type="hidden" name="operation" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button type="submit" class="<?= (int)$row['is_active'] ? 'delete-link' : 'row-action-link' ?>"><?= (int)$row['is_active'] ? 'Nonaktifkan' : 'Setujui / aktifkan' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<?php endif; ?>
