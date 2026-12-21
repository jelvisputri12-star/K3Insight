<?php
$riskConfig = require __DIR__ . '/../config/risk.php';
$canManage = has_role(['administrator', 'hse_manager', 'hse_officer']);
$statusOptions = $riskConfig['mitigation_statuses'];
$errors = [];
$action = (string) ($_GET['action'] ?? '');
$targetId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['administrator', 'hse_manager', 'hse_officer']);
    require_valid_csrf();
    $operation = (string) ($_POST['operation'] ?? '');
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $activity = trim((string) ($_POST['activity_name'] ?? ''));
    $hazard = trim((string) ($_POST['hazard_source'] ?? ''));
    $consequence = trim((string) ($_POST['potential_consequence'] ?? ''));
    $likelihood = filter_var($_POST['likelihood'] ?? null, FILTER_VALIDATE_INT);
    $impact = filter_var($_POST['impact'] ?? null, FILTER_VALIDATE_INT);
    $controls = trim((string) ($_POST['existing_controls'] ?? ''));
    $plan = trim((string) ($_POST['mitigation_plan'] ?? ''));
    $owner = trim((string) ($_POST['responsible_person'] ?? ''));
    $status = (string) ($_POST['mitigation_status'] ?? 'Belum dimulai');
    $reviewDate = trim((string) ($_POST['review_date'] ?? ''));

    if ($activity === '' || mb_strlen($activity) > 180) $errors[] = 'Aktivitas wajib diisi (maksimal 180 karakter).';
    if ($hazard === '' || mb_strlen($hazard) > 180) $errors[] = 'Sumber bahaya wajib diisi (maksimal 180 karakter).';
    if (mb_strlen($consequence) > 10000 || mb_strlen($controls) > 10000 || mb_strlen($plan) > 10000) $errors[] = 'Kolom uraian maksimal 10.000 karakter.';
    if ($plan === '') $errors[] = 'Rencana mitigasi wajib diisi.';
    if (!is_int($likelihood) || !isset($riskConfig['likelihood'][$likelihood])) $errors[] = 'Likelihood harus bernilai 1–5.';
    if (!is_int($impact) || !isset($riskConfig['impact'][$impact])) $errors[] = 'Impact harus bernilai 1–5.';
    if (!in_array($status, $statusOptions, true)) $errors[] = 'Status mitigasi tidak valid.';
    if ($owner !== '' && mb_strlen($owner) > 120) $errors[] = 'Penanggung jawab maksimal 120 karakter.';
    if ($reviewDate !== '') {
        $date = DateTime::createFromFormat('!Y-m-d', $reviewDate);
        if (!$date || $date->format('Y-m-d') !== $reviewDate) $errors[] = 'Tanggal tinjau tidak valid.';
    }

    if (!$errors) {
        $score = $likelihood * $impact;
        $band = risk_band_for_score($score, $riskConfig);
        try {
            $pdo->beginTransaction();
            if ($operation === 'update' && $id) {
                $previousQuery = $pdo->prepare('SELECT risk_score, risk_level, mitigation_status FROM risk_assessments WHERE id=:id FOR UPDATE');
                $previousQuery->execute(['id' => $id]);
                $previous = $previousQuery->fetch();
                if (!$previous) throw new RuntimeException('Risk assessment tidak ditemukan.');
                $update = $pdo->prepare('UPDATE risk_assessments SET activity_name=:activity_name, hazard_source=:hazard_source, potential_consequence=:potential_consequence, likelihood=:likelihood, impact=:impact, risk_score=:risk_score, risk_level=:risk_level, existing_controls=:existing_controls, mitigation_plan=:mitigation_plan, responsible_person=:responsible_person, mitigation_status=:mitigation_status, review_date=:review_date, updated_by=:updated_by WHERE id=:id');
                $update->execute([
                    'activity_name' => $activity, 'hazard_source' => $hazard, 'potential_consequence' => $consequence ?: null,
                    'likelihood' => $likelihood, 'impact' => $impact, 'risk_score' => $score, 'risk_level' => $band['label'],
                    'existing_controls' => $controls ?: null, 'mitigation_plan' => $plan, 'responsible_person' => $owner ?: null,
                    'mitigation_status' => $status, 'review_date' => $reviewDate ?: null,
                    'updated_by' => current_user()['id'], 'id' => $id
                ]);
                audit_log($pdo, 'update', 'risk_assessment', $id, ['previous_score' => (int)$previous['risk_score'], 'previous_level' => $previous['risk_level'], 'new_score' => $score, 'new_level' => $band['label'], 'previous_status' => $previous['mitigation_status'], 'new_status' => $status]);
                $message = 'Risk assessment berhasil diperbarui.';
            } elseif ($operation === 'create') {
                $insert = $pdo->prepare('INSERT INTO risk_assessments (activity_name, hazard_source, potential_consequence, likelihood, impact, risk_score, risk_level, existing_controls, mitigation_plan, responsible_person, mitigation_status, review_date, created_by, updated_by) VALUES (:activity_name, :hazard_source, :potential_consequence, :likelihood, :impact, :risk_score, :risk_level, :existing_controls, :mitigation_plan, :responsible_person, :mitigation_status, :review_date, :created_by, :updated_by)');
                $insert->execute([
                    'activity_name' => $activity, 'hazard_source' => $hazard, 'potential_consequence' => $consequence ?: null,
                    'likelihood' => $likelihood, 'impact' => $impact, 'risk_score' => $score, 'risk_level' => $band['label'],
                    'existing_controls' => $controls ?: null, 'mitigation_plan' => $plan, 'responsible_person' => $owner ?: null,
                    'mitigation_status' => $status, 'review_date' => $reviewDate ?: null,
                    'created_by' => current_user()['id'], 'updated_by' => current_user()['id']
                ]);
                $id = (int) $pdo->lastInsertId();
                audit_log($pdo, 'create', 'risk_assessment', $id, ['risk_score' => $score, 'risk_level' => $band['label'], 'likelihood' => $likelihood, 'impact' => $impact]);
                $message = 'Identifikasi bahaya berhasil disimpan.';
            } else throw new RuntimeException('Permintaan tidak valid.');
            $pdo->commit();
            set_flash('success', $message);
            header('Location: index.php?page=risk-assessment'); exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('K3 Insight risk assessment save failed: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Risk assessment belum dapat disimpan.';
            $action = $operation === 'update' ? 'edit' : 'create';
            $targetId = $id;
        }
    } else {
        $action = $operation === 'update' ? 'edit' : 'create';
        $targetId = $id;
    }
}

$editing = null;
if ($action === 'edit' && $targetId) {
    $query = $pdo->prepare('SELECT * FROM risk_assessments WHERE id=:id');
    $query->execute(['id' => $targetId]);
    $editing = $query->fetch();
    if (!$editing) { $errors[] = 'Risk assessment tidak ditemukan.'; $action = ''; }
}
$viewing = null;
if ($action === 'view' && $targetId) {
    $query = $pdo->prepare('SELECT * FROM risk_assessments WHERE id=:id');
    $query->execute(['id' => $targetId]);
    $viewing = $query->fetch();
    if (!$viewing) { $errors[] = 'Risk assessment tidak ditemukan.'; $action = ''; }
}
$filters = [
    'search' => trim((string)($_GET['search'] ?? '')),
    'risk_level' => (string)($_GET['risk_level'] ?? ''),
    'mitigation_status' => (string)($_GET['mitigation_status'] ?? ''),
    'likelihood' => filter_var($_GET['likelihood'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]) ?: '',
    'impact' => filter_var($_GET['impact'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]) ?: ''
];
$where = [];
$params = [];
if ($filters['search'] !== '') {
    $where[] = '(activity_name LIKE :search_activity OR hazard_source LIKE :search_hazard OR responsible_person LIKE :search_owner)';
    $term = '%' . $filters['search'] . '%';
    $params += ['search_activity' => $term, 'search_hazard' => $term, 'search_owner' => $term];
}
$validLevels = array_column($riskConfig['bands'], 'label');
if (in_array($filters['risk_level'], $validLevels, true)) { $where[] = 'risk_level=:risk_level'; $params['risk_level'] = $filters['risk_level']; }
if (in_array($filters['mitigation_status'], $statusOptions, true)) { $where[] = 'mitigation_status=:mitigation_status'; $params['mitigation_status'] = $filters['mitigation_status']; }
if ($filters['likelihood'] !== '') { $where[] = 'likelihood=:filter_likelihood'; $params['filter_likelihood'] = $filters['likelihood']; }
if ($filters['impact'] !== '') { $where[] = 'impact=:filter_impact'; $params['filter_impact'] = $filters['impact']; }
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countQuery = $pdo->prepare('SELECT COUNT(*) FROM risk_assessments' . $whereSql);
$countQuery->execute($params);
$totalFiltered = (int)$countQuery->fetchColumn();
$pageSize = 10;
$totalPages = max(1, (int)ceil($totalFiltered / $pageSize));
$currentPage = min(max(1, (int)($_GET['p'] ?? 1)), $totalPages);
$listQuery = $pdo->prepare('SELECT * FROM risk_assessments' . $whereSql . ' ORDER BY risk_score DESC, updated_at DESC, id DESC LIMIT :limit OFFSET :offset');
foreach ($params as $key => $value) $listQuery->bindValue(':' . $key, $value);
$listQuery->bindValue(':limit', $pageSize, PDO::PARAM_INT);
$listQuery->bindValue(':offset', ($currentPage - 1) * $pageSize, PDO::PARAM_INT);
$listQuery->execute();
$assessments = $listQuery->fetchAll();
$flash = take_flash();
$form = $_POST ?: ($editing ?: []);
?>
<div class="topbar"><form class="search-box" action="index.php" method="get"><input type="hidden" name="page" value="risk-assessment"><span>⌕</span><input name="search" type="search" placeholder="Cari aktivitas atau sumber bahaya" aria-label="Cari risk assessment"><span class="search-shortcut">Ctrl K</span></form><div class="topbar-right"><div class="profile"><div class="profile-avatar"><?= e(strtoupper(substr(current_user()['full_name'], 0, 1))) ?></div><div><div class="profile-name"><?= e(current_user()['full_name']) ?></div><div class="profile-role"><?= e(current_user()['role_name']) ?></div></div></div><form action="logout.php" method="post" class="topbar-logout"><?= csrf_field() ?><button type="submit" title="Keluar">↗</button></form></div></div>
<section class="welcome-row"><div><div class="eyebrow"><span></span> RISK MANAGEMENT</div><h1>Risk Assessment</h1><p>Identifikasi bahaya, ukur likelihood dan impact, lalu rencanakan pengendalian.</p></div><a class="button-primary" href="?page=risk-matrix">Lihat matriks 5×5 →</a></section>
<div class="demo-notice"><span class="demo-notice-icon">ⓘ</span><div><strong>Skor adalah alat prioritisasi</strong><p>Risk Score = Likelihood × Impact. Skala dampak pada penilaian ini berbeda dari kategori severity pada catatan kecelakaan historis.</p></div></div>
<?php if ($flash): ?><div class="form-notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="form-notice error"><?= e($error) ?></div><?php endforeach; ?>

<?php if (in_array($action, ['create', 'edit'], true) && $canManage): ?>
<article class="panel management-form-panel"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">⚠</div><div><h3><?= $action === 'edit' ? 'Perbarui penilaian risiko' : 'Identifikasi bahaya baru' ?></h3><p>Nilai risiko dihitung saat disimpan sesuai konfigurasi terpusat</p></div></div><a class="mini-link" href="?page=risk-assessment">Batal</a></div>
<form method="post" class="management-form risk-form"><?= csrf_field() ?><input type="hidden" name="operation" value="<?= $action === 'edit' ? 'update' : 'create' ?>"><?php if ($action === 'edit'): ?><input type="hidden" name="id" value="<?= (int)$targetId ?>"><?php endif; ?>
<label>Aktivitas / pekerjaan<input name="activity_name" maxlength="180" required value="<?= e($form['activity_name'] ?? '') ?>" placeholder="Contoh: Pengelasan di area produksi"></label>
<label>Sumber bahaya<input name="hazard_source" maxlength="180" required value="<?= e($form['hazard_source'] ?? '') ?>" placeholder="Contoh: Percikan dan permukaan panas"></label>
<label>Likelihood (kemungkinan)<select name="likelihood" required><?php foreach ($riskConfig['likelihood'] as $value => $label): ?><option value="<?= $value ?>" <?= (string)($form['likelihood'] ?? '') === (string)$value ? 'selected' : '' ?>><?= $value ?> — <?= e($label) ?></option><?php endforeach; ?></select></label>
<label>Impact (dampak)<select name="impact" required><?php foreach ($riskConfig['impact'] as $value => $label): ?><option value="<?= $value ?>" <?= (string)($form['impact'] ?? '') === (string)$value ? 'selected' : '' ?>><?= $value ?> — <?= e($label) ?></option><?php endforeach; ?></select></label>
<label>Status mitigasi<select name="mitigation_status"><?php foreach ($statusOptions as $status): ?><option value="<?= e($status) ?>" <?= ($form['mitigation_status'] ?? 'Belum dimulai') === $status ? 'selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?></select></label>
<label>Penanggung jawab<input name="responsible_person" maxlength="120" value="<?= e($form['responsible_person'] ?? '') ?>" placeholder="Nama atau peran penanggung jawab"></label>
<label>Tanggal tinjau berikutnya<input type="date" name="review_date" value="<?= e($form['review_date'] ?? '') ?>"></label>
<label class="form-wide">Dampak potensial<textarea name="potential_consequence" rows="2" maxlength="10000"><?= e($form['potential_consequence'] ?? '') ?></textarea></label>
<label class="form-wide">Pengendalian yang sudah ada<textarea name="existing_controls" rows="2" maxlength="10000"><?= e($form['existing_controls'] ?? '') ?></textarea></label>
<label class="form-wide">Rencana mitigasi / pengendalian lanjutan<textarea name="mitigation_plan" rows="3" maxlength="10000" required><?= e($form['mitigation_plan'] ?? '') ?></textarea></label>
<div class="form-actions form-wide"><a class="button-secondary" href="?page=risk-assessment">Batal</a><button class="button-primary" type="submit">Simpan penilaian</button></div></form></article>
<?php elseif ($action === 'view' && $viewing): $viewBand = risk_band_for_score((int)$viewing['risk_score'], $riskConfig); ?>
<article class="panel record-detail"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">⚠</div><div><h3>Detail Penilaian Risiko #<?= (int)$viewing['id'] ?></h3><p>Dicatat <?= e($viewing['created_at']) ?> · diperbarui <?= e($viewing['updated_at']) ?></p></div></div><a class="mini-link" href="?page=risk-assessment">Kembali ke daftar</a></div><dl class="detail-grid"><div><dt>Aktivitas / pekerjaan</dt><dd><?= e($viewing['activity_name']) ?></dd></div><div><dt>Sumber bahaya</dt><dd><?= e($viewing['hazard_source']) ?></dd></div><div><dt>Likelihood × Impact</dt><dd><?= (int)$viewing['likelihood'] ?> × <?= (int)$viewing['impact'] ?></dd></div><div><dt>Skor / tingkat risiko</dt><dd><strong><?= (int)$viewing['risk_score'] ?></strong> <span class="risk-badge <?= e($viewBand['class']) ?>"><?= e($viewing['risk_level']) ?></span></dd></div><div><dt>Status mitigasi</dt><dd><?= e($viewing['mitigation_status']) ?></dd></div><div><dt>Penanggung jawab / tinjau</dt><dd><?= e($viewing['responsible_person'] ?: 'Belum ditentukan') ?> · <?= e($viewing['review_date'] ?: 'Belum dijadwalkan') ?></dd></div><div><dt>Dampak potensial</dt><dd><?= nl2br(e($viewing['potential_consequence'] ?: 'Belum dicatat.')) ?></dd></div><div><dt>Pengendalian yang sudah ada</dt><dd><?= nl2br(e($viewing['existing_controls'] ?: 'Belum dicatat.')) ?></dd></div><div class="detail-description"><dt>Rencana mitigasi</dt><dd><?= nl2br(e($viewing['mitigation_plan'])) ?></dd></div></dl><?php if ($canManage): ?><div class="form-actions"><a class="button-secondary" href="?page=capa&action=create&risk_assessment_id=<?= (int)$viewing['id'] ?>">＋ Buat tindakan CAPA</a><a class="button-primary" href="?page=risk-assessment&action=edit&id=<?= (int)$viewing['id'] ?>">Edit penilaian</a></div><?php endif; ?></article>
<?php else: ?>
<section class="risk-summary-grid">
<?php $riskCounts = $pdo->query('SELECT risk_level, COUNT(*) AS total FROM risk_assessments GROUP BY risk_level')->fetchAll(PDO::FETCH_KEY_PAIR); foreach ($riskConfig['bands'] as $band): ?><article class="risk-summary-card <?= e($band['class']) ?>"><span><?= e($band['label']) ?></span><strong><?= number_format((int)($riskCounts[$band['label']] ?? 0)) ?></strong><small>skor <?= $band['min'] ?>–<?= $band['max'] ?></small></article><?php endforeach; ?>
</section>
<section class="panel filter-panel"><form method="get" class="filter-form risk-filter"><input type="hidden" name="page" value="risk-assessment"><label class="filter-search">Pencarian<input name="search" value="<?= e($filters['search']) ?>" placeholder="Aktivitas, bahaya, penanggung jawab"></label><label>Tingkat risiko<select name="risk_level"><option value="">Semua tingkat</option><?php foreach ($validLevels as $level): ?><option <?= $filters['risk_level'] === $level ? 'selected' : '' ?>><?= e($level) ?></option><?php endforeach; ?></select></label><label>Status mitigasi<select name="mitigation_status"><option value="">Semua status</option><?php foreach ($statusOptions as $status): ?><option <?= $filters['mitigation_status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?></select></label><label>Likelihood<select name="likelihood"><option value="">Semua</option><?php foreach ($riskConfig['likelihood'] as $value => $label): ?><option value="<?= $value ?>" <?= (string)$filters['likelihood'] === (string)$value ? 'selected' : '' ?>><?= $value ?></option><?php endforeach; ?></select></label><label>Impact<select name="impact"><option value="">Semua</option><?php foreach ($riskConfig['impact'] as $value => $label): ?><option value="<?= $value ?>" <?= (string)$filters['impact'] === (string)$value ? 'selected' : '' ?>><?= $value ?></option><?php endforeach; ?></select></label><div class="filter-actions"><button class="button-primary" type="submit">Terapkan</button><a class="button-secondary" href="?page=risk-assessment">Reset</a></div></form></section>
<section class="panel recent-panel"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">⚠</div><div><h3>Daftar Penilaian Risiko</h3><p><?= number_format($totalFiltered) ?> penilaian · urut risiko tertinggi</p></div></div><?php if ($canManage): ?><a class="button-primary" href="?page=risk-assessment&action=create">＋ Identifikasi bahaya</a><?php endif; ?></div><div class="table-wrap"><table class="data-table management-table risk-table"><thead><tr><th>AKTIVITAS / BAHAYA</th><th>L</th><th>I</th><th>SKOR</th><th>TINGKAT</th><th>MITIGASI</th><th>TINJAU</th><th>AKSI</th></tr></thead><tbody>
<?php foreach ($assessments as $row): $band = risk_band_for_score((int)$row['risk_score'], $riskConfig); ?><tr><td><strong><?= e($row['activity_name']) ?></strong><small><?= e($row['hazard_source']) ?></small></td><td><?= (int)$row['likelihood'] ?></td><td><?= (int)$row['impact'] ?></td><td><strong><?= (int)$row['risk_score'] ?></strong></td><td><span class="risk-badge <?= e($band['class']) ?>"><?= e($row['risk_level']) ?></span></td><td><?= e($row['mitigation_status']) ?></td><td><?= e($row['review_date'] ?: '—') ?></td><td class="row-actions"><a href="?page=risk-assessment&action=view&id=<?= (int)$row['id'] ?>">Detail</a><?php if ($canManage): ?><a href="?page=risk-assessment&action=edit&id=<?= (int)$row['id'] ?>">Edit</a><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$assessments): ?><tr><td colspan="8"><div class="table-empty"><strong><?= $totalFiltered ? 'Tidak ada hasil untuk filter ini' : 'Belum ada identifikasi bahaya' ?></strong><p>Tambahkan penilaian untuk mulai mengisi risk register dan matriks.</p></div></td></tr><?php endif; ?></tbody></table></div>
<?php if ($totalPages > 1): ?><nav class="pagination" aria-label="Halaman risk assessment"><?php for ($i=1;$i<=$totalPages;$i++): $query=http_build_query(array_merge(['page'=>'risk-assessment'],array_filter($filters,static fn($v)=>$v!==''),['p'=>$i])); ?><a class="<?= $i===$currentPage?'active':'' ?>" href="?<?= e($query) ?>"><?= $i ?></a><?php endfor; ?></nav><?php endif; ?></section>
<?php endif; ?>
