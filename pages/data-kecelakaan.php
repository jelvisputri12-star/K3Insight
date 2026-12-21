<?php
$canManage = has_role(['administrator', 'hse_manager', 'hse_officer']);
$errors = [];
$sectors = $pdo->query('SELECT id, sector_name FROM sectors ORDER BY sector_name')->fetchAll();
$regions = $pdo->query('SELECT id, region_name FROM regions ORDER BY region_name')->fetchAll();
$severities = ['Ringan', 'Sedang', 'Berat'];
$action = (string) ($_GET['action'] ?? '');
$recordId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['administrator', 'hse_manager', 'hse_officer']);
    require_valid_csrf();
    $operation = (string) ($_POST['operation'] ?? '');
    $postedId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

    if ($operation === 'delete' && $postedId) {
        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare('SELECT id, accident_type FROM accident_records WHERE id = :id FOR UPDATE');
            $check->execute(['id' => $postedId]);
            $existing = $check->fetch();
            if (!$existing) throw new RuntimeException('Catatan tidak ditemukan.');
            $delete = $pdo->prepare('DELETE FROM accident_records WHERE id = :id');
            $delete->execute(['id' => $postedId]);
            audit_log($pdo, 'delete', 'accident_record', $postedId, ['accident_type' => $existing['accident_type']]);
            $pdo->commit();
            set_flash('success', 'Data kecelakaan berhasil dihapus.');
            header('Location: index.php?page=data-kecelakaan'); exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('K3 Insight accident delete failed: ' . $e->getMessage());
            set_flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Data tidak dapat dihapus.');
            header('Location: index.php?page=data-kecelakaan'); exit;
        }
    }

    $date = trim((string) ($_POST['accident_date'] ?? ''));
    $sectorId = filter_var($_POST['sector_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $regionId = filter_var($_POST['region_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $type = trim((string) ($_POST['accident_type'] ?? ''));
    $severity = (string) ($_POST['severity'] ?? '');
    $description = trim((string) ($_POST['description'] ?? ''));
    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) $errors[] = 'Tanggal kejadian tidak valid.';
    elseif ($dateObject > new DateTime('today')) $errors[] = 'Tanggal kejadian tidak boleh di masa depan.';
    if (mb_strlen($type) < 2 || mb_strlen($type) > 150) $errors[] = 'Jenis kecelakaan wajib diisi (2–150 karakter).';
    if (!in_array($severity, $severities, true)) $errors[] = 'Tingkat keparahan tidak valid.';
    if (mb_strlen($description) > 10000) $errors[] = 'Deskripsi maksimal 10.000 karakter.';
    $validSector = $pdo->prepare('SELECT COUNT(*) FROM sectors WHERE id = :id');
    $validSector->execute(['id' => $sectorId]);
    if (!$validSector->fetchColumn()) $errors[] = 'Sektor yang dipilih tidak valid.';
    $validRegion = $pdo->prepare('SELECT COUNT(*) FROM regions WHERE id = :id');
    $validRegion->execute(['id' => $regionId]);
    if (!$validRegion->fetchColumn()) $errors[] = 'Wilayah yang dipilih tidak valid.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            if ($operation === 'update' && $postedId) {
                $update = $pdo->prepare('UPDATE accident_records SET accident_date = :accident_date, sector_id = :sector_id, region_id = :region_id, accident_type = :accident_type, severity = :severity, description = :description WHERE id = :id');
                $update->execute(['accident_date' => $date, 'sector_id' => $sectorId, 'region_id' => $regionId, 'accident_type' => $type, 'severity' => $severity, 'description' => $description !== '' ? $description : null, 'id' => $postedId]);
                if (!$update->rowCount()) {
                    $exists = $pdo->prepare('SELECT COUNT(*) FROM accident_records WHERE id = :id');
                    $exists->execute(['id' => $postedId]);
                    if (!$exists->fetchColumn()) throw new RuntimeException('Catatan tidak ditemukan.');
                }
                audit_log($pdo, 'update', 'accident_record', $postedId, ['accident_date' => $date, 'sector_id' => $sectorId, 'region_id' => $regionId, 'accident_type' => $type, 'severity' => $severity]);
                $savedMessage = 'Data kecelakaan berhasil diperbarui.';
            } elseif ($operation === 'create') {
                $insert = $pdo->prepare('INSERT INTO accident_records (accident_date, sector_id, region_id, accident_type, severity, description) VALUES (:accident_date, :sector_id, :region_id, :accident_type, :severity, :description)');
                $insert->execute(['accident_date' => $date, 'sector_id' => $sectorId, 'region_id' => $regionId, 'accident_type' => $type, 'severity' => $severity, 'description' => $description !== '' ? $description : null]);
                $newId = (int) $pdo->lastInsertId();
                audit_log($pdo, 'create', 'accident_record', $newId, ['accident_date' => $date, 'sector_id' => $sectorId, 'region_id' => $regionId, 'accident_type' => $type, 'severity' => $severity]);
                $savedMessage = 'Data kecelakaan berhasil ditambahkan.';
            } else {
                throw new RuntimeException('Permintaan tidak valid.');
            }
            $pdo->commit();
            set_flash('success', $savedMessage);
            header('Location: index.php?page=data-kecelakaan'); exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('K3 Insight accident save failed: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Data belum dapat disimpan. Periksa kembali pilihan sektor dan wilayah.';
        }
    }
    $action = $operation === 'update' ? 'edit' : 'create';
    $recordId = $postedId;
}

$editing = null;
if ($action === 'edit' && $recordId) {
    $statement = $pdo->prepare('SELECT * FROM accident_records WHERE id = :id');
    $statement->execute(['id' => $recordId]);
    $editing = $statement->fetch();
    if (!$editing) { $errors[] = 'Catatan yang diminta tidak ditemukan.'; $action = ''; }
}
$viewing = null;
if ($action === 'view' && $recordId) {
    $statement = $pdo->prepare('SELECT a.*, s.sector_name, r.region_name FROM accident_records a INNER JOIN sectors s ON s.id = a.sector_id INNER JOIN regions r ON r.id = a.region_id WHERE a.id = :id');
    $statement->execute(['id' => $recordId]);
    $viewing = $statement->fetch();
    if (!$viewing) { $errors[] = 'Catatan yang diminta tidak ditemukan.'; $action = ''; }
}

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
    'sector_id' => filter_var($_GET['sector_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: '',
    'region_id' => filter_var($_GET['region_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: '',
    'severity' => (string) ($_GET['severity'] ?? '')
];
$where = [];
$params = [];
if ($filters['search'] !== '') {
    $where[] = '(a.accident_type LIKE :search_type OR a.description LIKE :search_description OR s.sector_name LIKE :search_sector OR r.region_name LIKE :search_region)';
    $term = '%' . $filters['search'] . '%';
    $params['search_type'] = $term; $params['search_description'] = $term; $params['search_sector'] = $term; $params['search_region'] = $term;
}
foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
    $d = DateTime::createFromFormat('!Y-m-d', $filters[$field]);
    if ($filters[$field] !== '' && $d && $d->format('Y-m-d') === $filters[$field]) { $where[] = 'a.accident_date ' . $operator . ' :' . $field; $params[$field] = $filters[$field]; }
    elseif ($filters[$field] !== '') $filters[$field] = '';
}
if ($filters['sector_id'] !== '') { $where[] = 'a.sector_id = :filter_sector'; $params['filter_sector'] = $filters['sector_id']; }
if ($filters['region_id'] !== '') { $where[] = 'a.region_id = :filter_region'; $params['filter_region'] = $filters['region_id']; }
if (in_array($filters['severity'], $severities, true)) { $where[] = 'a.severity = :filter_severity'; $params['filter_severity'] = $filters['severity']; }
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countQuery = $pdo->prepare('SELECT COUNT(*) FROM accident_records a INNER JOIN sectors s ON s.id=a.sector_id INNER JOIN regions r ON r.id=a.region_id' . $whereSql);
$countQuery->execute($params);
$totalFiltered = (int) $countQuery->fetchColumn();
$perPage = 10;
$totalPages = max(1, (int) ceil($totalFiltered / $perPage));
$currentPage = min(max(1, (int) ($_GET['p'] ?? 1)), $totalPages);
$offset = ($currentPage - 1) * $perPage;
$listQuery = $pdo->prepare('SELECT a.id, a.accident_date, a.accident_type, a.severity, s.sector_name, r.region_name FROM accident_records a INNER JOIN sectors s ON s.id=a.sector_id INNER JOIN regions r ON r.id=a.region_id' . $whereSql . ' ORDER BY a.accident_date DESC, a.id DESC LIMIT :limit OFFSET :offset');
foreach ($params as $key => $value) $listQuery->bindValue(':' . $key, $value);
$listQuery->bindValue(':limit', $perPage, PDO::PARAM_INT);
$listQuery->bindValue(':offset', $offset, PDO::PARAM_INT);
$listQuery->execute();
$records = $listQuery->fetchAll();
$flash = take_flash();
$formData = $_POST ?: ($editing ?: []);
?>
<div class="topbar"><form class="search-box" action="index.php" method="get"><input type="hidden" name="page" value="data-kecelakaan"><span>⌕</span><input name="search" type="search" placeholder="Cari data kecelakaan..." aria-label="Cari data kecelakaan"><span class="search-shortcut">Ctrl K</span></form><div class="topbar-right"><div class="profile"><div class="profile-avatar"><?= e(strtoupper(substr(current_user()['full_name'], 0, 1))) ?></div><div><div class="profile-name"><?= e(current_user()['full_name']) ?></div><div class="profile-role"><?= e(current_user()['role_name']) ?></div></div></div><form action="logout.php" method="post" class="topbar-logout"><?= csrf_field() ?><button type="submit" title="Keluar">↗</button></form></div></div>
<section class="welcome-row"><div><div class="eyebrow"><span></span> SAFETY DATA</div><h1>Data Kecelakaan</h1><p>Kelola catatan kejadian dan telusuri data berdasarkan tanggal, sektor, wilayah, atau keparahan.</p></div><span class="section-period">DATA SIMULASI</span></section>
<?php if ($flash): ?><div class="form-notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="form-notice error"><?= e($error) ?></div><?php endforeach; ?>

<?php if ($action === 'view' && $viewing): ?>
<article class="panel record-detail"><div class="panel-heading"><div><div class="panel-title-icon green-icon">▤</div><div><h3>Detail Kecelakaan #<?= (int)$viewing['id'] ?></h3><p>Catatan kejadian lengkap</p></div></div><a class="mini-link" href="?page=data-kecelakaan">Kembali ke daftar</a></div><dl class="detail-grid"><div><dt>Tanggal kejadian</dt><dd><?= e($viewing['accident_date']) ?></dd></div><div><dt>Jenis kecelakaan</dt><dd><?= e($viewing['accident_type']) ?></dd></div><div><dt>Sektor</dt><dd><?= e($viewing['sector_name']) ?></dd></div><div><dt>Wilayah</dt><dd><?= e($viewing['region_name']) ?></dd></div><div><dt>Keparahan</dt><dd><span class="severity-badge <?= e(strtolower($viewing['severity'])) ?>"><?= e($viewing['severity']) ?></span></dd></div><div><dt>Dicatat pada</dt><dd><?= e($viewing['created_at']) ?></dd></div><div class="detail-description"><dt>Deskripsi</dt><dd><?= nl2br(e($viewing['description'] ?: 'Tidak ada deskripsi.')) ?></dd></div></dl><?php if ($canManage): ?><div class="form-actions"><a class="button-secondary" href="?page=data-kecelakaan&action=edit&id=<?= (int)$viewing['id'] ?>">Edit data</a></div><?php endif; ?></article>
<?php elseif (in_array($action, ['create', 'edit'], true) && $canManage): ?>
<article class="panel management-form-panel"><div class="panel-heading"><div><div class="panel-title-icon green-icon">✎</div><div><h3><?= $action === 'edit' ? 'Edit data kecelakaan' : 'Tambah kecelakaan' ?></h3><p>Lengkapi informasi kejadian dengan benar</p></div></div><a class="mini-link" href="?page=data-kecelakaan">Batal</a></div>
<form method="post" class="management-form"><?= csrf_field() ?><input type="hidden" name="operation" value="<?= $action === 'edit' ? 'update' : 'create' ?>"><?php if ($action === 'edit'): ?><input type="hidden" name="id" value="<?= (int)$recordId ?>"><?php endif; ?>
<label>Tanggal kejadian<input type="date" name="accident_date" required value="<?= e($formData['accident_date'] ?? '') ?>"></label>
<label>Jenis kecelakaan<input name="accident_type" maxlength="150" minlength="2" required value="<?= e($formData['accident_type'] ?? '') ?>" placeholder="Contoh: Terjatuh dari ketinggian"></label>
<label>Sektor<select name="sector_id" required><option value="">Pilih sektor</option><?php foreach ($sectors as $sector): ?><option value="<?= (int)$sector['id'] ?>" <?= (string)($formData['sector_id'] ?? '') === (string)$sector['id'] ? 'selected' : '' ?>><?= e($sector['sector_name']) ?></option><?php endforeach; ?></select></label>
<label>Wilayah<select name="region_id" required><option value="">Pilih wilayah</option><?php foreach ($regions as $region): ?><option value="<?= (int)$region['id'] ?>" <?= (string)($formData['region_id'] ?? '') === (string)$region['id'] ? 'selected' : '' ?>><?= e($region['region_name']) ?></option><?php endforeach; ?></select></label>
<label>Tingkat keparahan<select name="severity" required><option value="">Pilih tingkat</option><?php foreach ($severities as $severity): ?><option value="<?= e($severity) ?>" <?= ($formData['severity'] ?? '') === $severity ? 'selected' : '' ?>><?= e($severity) ?></option><?php endforeach; ?></select></label>
<label class="form-wide">Deskripsi kejadian<textarea name="description" rows="4" maxlength="10000" placeholder="Catat kronologi atau kondisi kejadian (opsional)"><?= e($formData['description'] ?? '') ?></textarea></label>
<div class="form-actions form-wide"><a class="button-secondary" href="?page=data-kecelakaan">Batal</a><button class="button-primary" type="submit">Simpan data</button></div></form></article>
<?php else: ?>
<section class="panel filter-panel"><form method="get" class="filter-form"><input type="hidden" name="page" value="data-kecelakaan"><label class="filter-search">Pencarian<input name="search" value="<?= e($filters['search']) ?>" placeholder="Jenis, deskripsi, sektor, wilayah"></label><label>Dari tanggal<input type="date" name="date_from" value="<?= e($filters['date_from']) ?>"></label><label>Sampai tanggal<input type="date" name="date_to" value="<?= e($filters['date_to']) ?>"></label><label>Sektor<select name="sector_id"><option value="">Semua sektor</option><?php foreach ($sectors as $sector): ?><option value="<?= (int)$sector['id'] ?>" <?= (string)$filters['sector_id'] === (string)$sector['id'] ? 'selected' : '' ?>><?= e($sector['sector_name']) ?></option><?php endforeach; ?></select></label><label>Wilayah<select name="region_id"><option value="">Semua wilayah</option><?php foreach ($regions as $region): ?><option value="<?= (int)$region['id'] ?>" <?= (string)$filters['region_id'] === (string)$region['id'] ? 'selected' : '' ?>><?= e($region['region_name']) ?></option><?php endforeach; ?></select></label><label>Keparahan<select name="severity"><option value="">Semua tingkat</option><?php foreach ($severities as $severity): ?><option value="<?= e($severity) ?>" <?= $filters['severity'] === $severity ? 'selected' : '' ?>><?= e($severity) ?></option><?php endforeach; ?></select></label><div class="filter-actions"><button class="button-primary" type="submit">Terapkan</button><a class="button-secondary" href="?page=data-kecelakaan">Reset</a></div></form></section>
<section class="panel recent-panel"><div class="panel-heading"><div><div class="panel-title-icon green-icon">▤</div><div><h3>Catatan Kecelakaan</h3><p><?= number_format($totalFiltered) ?> catatan ditemukan · halaman <?= $currentPage ?> dari <?= $totalPages ?></p></div></div><?php if ($canManage): ?><a class="button-primary" href="?page=data-kecelakaan&action=create">＋ Tambah data</a><?php endif; ?></div><div class="table-wrap"><table class="data-table management-table"><thead><tr><th>TANGGAL</th><th>JENIS KECELAKAAN</th><th>SEKTOR</th><th>WILAYAH</th><th>KEPARAHAN</th><th>AKSI</th></tr></thead><tbody>
<?php foreach ($records as $record): ?><tr><td><?= e($record['accident_date']) ?></td><td><?= e($record['accident_type']) ?></td><td><?= e($record['sector_name']) ?></td><td><?= e($record['region_name']) ?></td><td><span class="severity-badge <?= e(strtolower($record['severity'])) ?>"><?= e($record['severity']) ?></span></td><td class="row-actions"><a href="?page=data-kecelakaan&action=view&id=<?= (int)$record['id'] ?>">Detail</a><?php if ($canManage): ?><a href="?page=data-kecelakaan&action=edit&id=<?= (int)$record['id'] ?>">Edit</a><form method="post" data-confirm="Hapus catatan kecelakaan ini? Tindakan ini tidak dapat dibatalkan."><?= csrf_field() ?><input type="hidden" name="operation" value="delete"><input type="hidden" name="id" value="<?= (int)$record['id'] ?>"><button type="submit" class="delete-link">Hapus</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$records): ?><tr><td colspan="6"><div class="table-empty"><strong>Tidak ada catatan ditemukan</strong><p>Ubah filter atau tambahkan data kecelakaan.</p></div></td></tr><?php endif; ?></tbody></table></div>
<?php if ($totalPages > 1): ?><nav class="pagination" aria-label="Navigasi halaman"><?php for ($i = 1; $i <= $totalPages; $i++): $query = http_build_query(array_merge(['page' => 'data-kecelakaan'], array_filter($filters, static fn($v) => $v !== ''), ['p' => $i])); ?><a class="<?= $i === $currentPage ? 'active' : '' ?>" href="?<?= e($query) ?>"><?= $i ?></a><?php endfor; ?></nav><?php endif; ?></section>
<?php endif; ?>
