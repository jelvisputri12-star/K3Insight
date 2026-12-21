<?php
$canManage = has_role(['administrator', 'hse_manager', 'hse_officer']);
$statuses = ['Terjadwal', 'Dalam proses', 'Selesai', 'Dibatalkan'];
$priorities = ['Rendah', 'Sedang', 'Tinggi'];
$action = (string) ($_GET['action'] ?? '');
$id = (int) ($_GET['id'] ?? 0);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['administrator', 'hse_manager', 'hse_officer']);
    require_valid_csrf();

    $operation = (string) ($_POST['operation'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($operation === 'finding') {
        $inspectionId = (int) ($_POST['inspection_id'] ?? 0);
        $itemId = (int) ($_POST['checklist_item_id'] ?? 0);
        $label = trim((string) ($_POST['checklist_label'] ?? ''));
        $condition = (string) ($_POST['condition_status'] ?? '');
        $description = trim((string) ($_POST['finding_description'] ?? ''));
        $priority = (string) ($_POST['priority'] ?? 'Rendah');

        if (
            !in_array($condition, ['Aman', 'Tidak aman'], true)
            || !in_array($priority, $priorities, true)
            || ($condition === 'Tidak aman' && $description === '')
        ) {
            $errors[] = 'Isi temuan tidak valid; deskripsi wajib untuk kondisi tidak aman.';
        }

        if ($itemId) {
            $query = $pdo->prepare(
                'SELECT item_name FROM inspection_checklists WHERE id = :id AND is_active = 1'
            );
            $query->execute(['id' => $itemId]);
            $label = (string) $query->fetchColumn();
        }

        if ($label === '' || mb_strlen($label) > 180) {
            $errors[] = 'Pilih item checklist aktif atau isi nama temuan.';
        }

        if (!$errors) {
            $query = $pdo->prepare(
                'INSERT INTO inspection_findings (
                    inspection_id, checklist_item_id, checklist_label, condition_status,
                    finding_description, priority, created_by, updated_by
                ) VALUES (:i, :item, :label, :condition, :d, :p, :u, :u)'
            );
            $query->execute([
                'i' => $inspectionId,
                'item' => $itemId ?: null,
                'label' => $label,
                'condition' => $condition,
                'd' => $description ?: null,
                'p' => $priority,
                'u' => current_user()['id'],
            ]);

            $findingId = (int) $pdo->lastInsertId();
            audit_log($pdo, 'create', 'inspection_finding', $findingId, [
                'inspection_id' => $inspectionId,
                'condition' => $condition,
            ]);
            set_flash('success', 'Temuan inspeksi ditambahkan.');
            header('Location: index.php?page=inspections&action=view&id=' . $inspectionId);
            exit;
        }
    } else {
        $location = trim((string) ($_POST['location'] ?? ''));
        $inspector = trim((string) ($_POST['inspector_name'] ?? ''));
        $datetime = str_replace('T', ' ', trim((string) ($_POST['inspection_datetime'] ?? '')));

        if (strlen($datetime) === 16) {
            $datetime .= ':00';
        }

        $status = (string) ($_POST['status'] ?? 'Terjadwal');
        $summary = trim((string) ($_POST['summary'] ?? ''));
        $validDatetime = DateTime::createFromFormat('Y-m-d H:i:s', $datetime);

        if (
            $location === ''
            || mb_strlen($location) > 180
            || $inspector === ''
            || mb_strlen($inspector) > 120
            || !$validDatetime
            || $validDatetime->format('Y-m-d H:i:s') !== $datetime
            || !in_array($status, $statuses, true)
            || mb_strlen($summary) > 5000
        ) {
            $errors[] = 'Periksa lokasi, nama pemeriksa, waktu, status, dan ringkasan.';
        }

        if (!$errors) {
            if ($operation === 'update') {
                $query = $pdo->prepare(
                    'UPDATE inspections SET location = :l, inspector_name = :n,
                        inspection_datetime = :d, status = :s, summary = :x,
                        updated_by = :u WHERE id = :id'
                );
                $query->execute([
                    'l' => $location,
                    'n' => $inspector,
                    'd' => $datetime,
                    's' => $status,
                    'x' => $summary ?: null,
                    'u' => current_user()['id'],
                    'id' => $id,
                ]);
            } else {
                $query = $pdo->prepare(
                    'INSERT INTO inspections (
                        location, inspector_name, inspection_datetime, status,
                        summary, created_by, updated_by
                    ) VALUES (:l, :n, :d, :s, :x, :u, :u)'
                );
                $query->execute([
                    'l' => $location,
                    'n' => $inspector,
                    'd' => $datetime,
                    's' => $status,
                    'x' => $summary ?: null,
                    'u' => current_user()['id'],
                ]);
                $id = (int) $pdo->lastInsertId();
            }

            audit_log($pdo, $operation, 'inspection', $id, ['status' => $status]);
            set_flash('success', 'Jadwal inspeksi tersimpan.');
            header(
                'Location: index.php?page=inspections'
                . ($operation === 'update' ? '&action=view&id=' . $id : '')
            );
            exit;
        }
    }

    $action = $operation === 'finding'
        ? 'view'
        : ($operation === 'update' ? 'edit' : 'create');
}

$flash = take_flash();
$editing = null;
$view = null;
$findings = [];
$items = $pdo->query(
    'SELECT id, item_name, category FROM inspection_checklists
     WHERE is_active = 1 ORDER BY category, item_name'
)->fetchAll();

if ($action === 'edit' && $id) {
    $query = $pdo->prepare('SELECT * FROM inspections WHERE id = :id');
    $query->execute(['id' => $id]);
    $editing = $query->fetch();
}

if ($action === 'view' && $id) {
    $query = $pdo->prepare('SELECT * FROM inspections WHERE id = :id');
    $query->execute(['id' => $id]);
    $view = $query->fetch();

    if ($view) {
        $query = $pdo->prepare(
            'SELECT f.*, c.category FROM inspection_findings f
             LEFT JOIN inspection_checklists c ON c.id = f.checklist_item_id
             WHERE f.inspection_id = :id ORDER BY f.id DESC'
        );
        $query->execute(['id' => $id]);
        $findings = $query->fetchAll();
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$sql = 'SELECT i.*, COUNT(f.id) finding_count,
            SUM(f.condition_status = "Tidak aman") unsafe_count
        FROM inspections i
        LEFT JOIN inspection_findings f ON f.inspection_id = i.id
        WHERE (:search = "" OR i.location LIKE :term OR i.inspector_name LIKE :term)
            AND (:status = "" OR i.status = :status)
        GROUP BY i.id
        ORDER BY i.inspection_datetime DESC';
$query = $pdo->prepare($sql);
$query->execute([
    'search' => $search,
    'term' => "%$search%",
    'status' => $statusFilter,
]);
$rows = $query->fetchAll();
?>

<section class="welcome-row">
    <div>
        <div class="eyebrow"><span></span> SAFETY MONITORING</div>
        <h1>Inspeksi K3</h1>
        <p>Jadwalkan inspeksi, catat temuan, dan tindak lanjuti kondisi tidak aman.</p>
    </div>
    <?php if ($canManage): ?>
        <a class="button-primary" href="?page=inspections&amp;action=create">＋ Jadwalkan inspeksi</a>
    <?php endif; ?>
</section>

<?php if ($flash): ?>
    <div class="form-notice success"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php foreach ($errors as $error): ?>
    <div class="form-notice error"><?= e($error) ?></div>
<?php endforeach; ?>

<?php if (in_array($action, ['create', 'edit'], true) && $canManage): ?>
    <?php $form = $editing ?: []; ?>
    <article class="panel management-form-panel">
        <div class="panel-heading">
            <div>
                <div class="panel-title-icon green-icon">⌕</div>
                <div><h3><?= $editing ? 'Perbarui jadwal' : 'Jadwal inspeksi baru' ?></h3></div>
            </div>
            <a class="mini-link" href="?page=inspections">Batal</a>
        </div>
        <form method="post" class="management-form">
            <?= csrf_field() ?>
            <input type="hidden" name="operation" value="<?= $editing ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= $id ?>">
            <label>Lokasi
                <input name="location" maxlength="180" required value="<?= e($form['location'] ?? '') ?>">
            </label>
            <label>Nama pemeriksa
                <input name="inspector_name" maxlength="120" required
                    value="<?= e($form['inspector_name'] ?? current_user()['full_name']) ?>">
            </label>
            <label>Waktu inspeksi
                <input type="datetime-local" name="inspection_datetime" required
                    value="<?= e(isset($form['inspection_datetime'])
                        ? date('Y-m-d\\TH:i', strtotime($form['inspection_datetime']))
                        : date('Y-m-d\\TH:i')) ?>">
            </label>
            <label>Status
                <select name="status">
                    <?php foreach ($statuses as $status): ?>
                        <option <?= ($form['status'] ?? 'Terjadwal') === $status ? 'selected' : '' ?>>
                            <?= e($status) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="form-wide">Ringkasan
                <textarea name="summary" maxlength="5000" rows="3"><?= e($form['summary'] ?? '') ?></textarea>
            </label>
            <div class="form-actions form-wide"><button class="button-primary">Simpan inspeksi</button></div>
        </form>
    </article>
<?php elseif ($action === 'view' && $view): ?>
    <article class="panel record-detail">
        <div class="panel-heading">
            <div>
                <div class="panel-title-icon green-icon">⌕</div>
                <div>
                    <h3><?= e($view['location']) ?></h3>
                    <p><?= e($view['inspection_datetime']) ?> · <?= e($view['inspector_name']) ?> · <?= e($view['status']) ?></p>
                </div>
            </div>
            <?php if ($canManage): ?>
                <a class="mini-link" href="?page=inspections&amp;action=edit&amp;id=<?= $id ?>">Ubah jadwal</a>
            <?php endif; ?>
        </div>
        <p><?= nl2br(e($view['summary'] ?: 'Belum ada ringkasan.')) ?></p>
    </article>

    <section class="panel recent-panel">
        <div class="panel-heading">
            <div>
                <div class="panel-title-icon yellow-icon">⚑</div>
                <div><h3>Temuan inspeksi</h3><p><?= count($findings) ?> temuan tercatat</p></div>
            </div>
        </div>
        <?php if ($canManage): ?>
            <form method="post" class="management-form finding-form">
                <?= csrf_field() ?>
                <input type="hidden" name="operation" value="finding">
                <input type="hidden" name="inspection_id" value="<?= $id ?>">
                <label>Checklist aktif
                    <select name="checklist_item_id">
                        <option value="">Temuan khusus (isi nama di bawah)</option>
                        <?php foreach ($items as $item): ?>
                            <option value="<?= $item['id'] ?>">
                                <?= e($item['category'] . ' · ' . $item['item_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Nama temuan khusus<input name="checklist_label" maxlength="180"></label>
                <label>Kondisi
                    <select name="condition_status"><option>Aman</option><option>Tidak aman</option></select>
                </label>
                <label>Prioritas
                    <select name="priority">
                        <?php foreach ($priorities as $priority): ?>
                            <option><?= e($priority) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-wide">Deskripsi
                    <textarea name="finding_description" rows="2" maxlength="5000"></textarea>
                </label>
                <div class="form-actions form-wide"><button class="button-primary">Tambah temuan</button></div>
            </form>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>ITEM</th><th>KONDISI</th><th>PRIORITAS</th><th>DESKRIPSI / TINDAKAN</th></tr></thead>
                <tbody>
                    <?php foreach ($findings as $finding): ?>
                        <tr>
                            <td><?= e($finding['checklist_label']) ?></td>
                            <td><?= e($finding['condition_status']) ?></td>
                            <td><?= e($finding['priority']) ?></td>
                            <td>
                                <?= e($finding['finding_description'] ?: '—') ?>
                                <?php if ($finding['condition_status'] === 'Tidak aman' && $canManage): ?>
                                    <a class="text-link" href="?page=capa&amp;action=create&amp;inspection_finding_id=<?= (int) $finding['id'] ?>">Buat CAPA</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$findings): ?>
                        <tr><td colspan="4">Belum ada temuan.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <section class="panel filter-panel">
        <form method="get" class="filter-form">
            <input type="hidden" name="page" value="inspections">
            <label class="filter-search">Cari lokasi/pemeriksa
                <input name="search" value="<?= e($search) ?>">
            </label>
            <label>Status
                <select name="status">
                    <option value="">Semua</option>
                    <?php foreach ($statuses as $status): ?>
                        <option <?= $statusFilter === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="filter-actions"><button class="button-primary">Terapkan</button></div>
        </form>
    </section>

    <section class="panel recent-panel">
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>WAKTU</th><th>LOKASI</th><th>PEMERIKSA</th><th>STATUS</th><th>TEMUAN</th><th>AKSI</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><?= e($row['inspection_datetime']) ?></td>
                            <td><?= e($row['location']) ?></td>
                            <td><?= e($row['inspector_name']) ?></td>
                            <td><?= e($row['status']) ?></td>
                            <td><?= (int) $row['finding_count'] ?> (<?= (int) $row['unsafe_count'] ?> tidak aman)</td>
                            <td><a href="?page=inspections&amp;action=view&amp;id=<?= (int) $row['id'] ?>">Detail</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                        <tr><td colspan="6">Belum ada inspeksi.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
