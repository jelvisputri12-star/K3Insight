<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
if (current_user()) { header('Location: index.php'); exit; }
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) { header('Location: setup.php'); exit; }
$errors=[]; $submitted=false;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    require_valid_csrf();
    $name=trim((string)($_POST['full_name']??''));
    $username=trim((string)($_POST['username']??''));
    $password=(string)($_POST['password']??'');
    $confirm=(string)($_POST['password_confirm']??'');
    if(auth_is_rate_limited($pdo,'register'))$errors[]='Terlalu banyak permintaan pendaftaran dari jaringan ini. Coba kembali dalam satu jam.';
    else auth_record_attempt($pdo,'register',$username);
    if($name===''||mb_strlen($name)>120)$errors[]='Nama wajib diisi (maksimal 120 karakter).';
    if(!preg_match('/^[a-zA-Z0-9._-]{3,60}$/',$username))$errors[]='Username harus 3–60 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.';
    if(strlen($password)<12)$errors[]='Kata sandi minimal 12 karakter.';
    if($password!==$confirm)$errors[]='Konfirmasi kata sandi tidak sama.';
    if(!$errors){
        try {
            $roleId=(int)$pdo->query("SELECT id FROM roles WHERE role_key='viewer'")->fetchColumn();
            if(!$roleId)throw new RuntimeException('Role Viewer belum tersedia.');
            $q=$pdo->prepare('INSERT INTO users(role_id,full_name,username,password_hash,is_active) VALUES(:r,:n,:u,:p,0)');
            $q->execute(['r'=>$roleId,'n'=>$name,'u'=>$username,'p'=>password_hash($password,PASSWORD_DEFAULT)]);
            $userId=(int)$pdo->lastInsertId();
            audit_log($pdo,'register','user',$userId,['role_key'=>'viewer','approval_required'=>true]);
            $submitted=true;
        } catch(Throwable $e) {
            error_log('K3 Insight registration failed: '.$e->getMessage());
            $errors[]=$e instanceof PDOException && $e->getCode()==='23000'?'Username sudah digunakan. Silakan pilih username lain.':'Pendaftaran belum dapat diproses. Coba kembali atau hubungi administrator.';
        }
    }
}
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Daftar | K3 Insight</title><link rel="stylesheet" href="assets/css/style.css"></head>
<body class="auth-page"><main class="auth-card"><div class="brand-icon">K3</div><p class="eyebrow">AKSES K3 INSIGHT</p><h1>Buat akun</h1>
<?php if($submitted):?><div class="auth-success">Pendaftaran diterima. Akun Anda menggunakan akses Viewer dan menunggu persetujuan administrator. Anda dapat masuk setelah akun diaktifkan.</div><a class="auth-submit auth-submit-link" href="login.php">Kembali ke halaman masuk</a>
<?php else:?><p class="auth-intro">Akun baru akan menunggu persetujuan administrator sebelum dapat digunakan. Gunakan username, bukan alamat email.</p><?php foreach($errors as $error):?><div class="auth-error"><?=e($error)?></div><?php endforeach;?>
<form method="post" autocomplete="off"><?=csrf_field()?><label>Nama lengkap<input name="full_name" maxlength="120" required value="<?=e($_POST['full_name']??'')?>"></label><label>Username<input name="username" minlength="3" maxlength="60" pattern="[A-Za-z0-9._-]{3,60}" required autocomplete="username" value="<?=e($_POST['username']??'')?>"></label><label>Kata sandi (minimal 12 karakter)<input type="password" name="password" minlength="12" required autocomplete="new-password"></label><label>Ulangi kata sandi<input type="password" name="password_confirm" minlength="12" required autocomplete="new-password"></label><button class="auth-submit" type="submit">Kirim pendaftaran</button></form><p class="auth-intro auth-register-link">Sudah punya akun? <a href="login.php">Masuk</a></p><?php endif;?></main></body></html>
