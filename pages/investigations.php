<?php
$canManage = has_role(['administrator', 'hse_manager', 'hse_officer']);
$statuses = ['Belum dimulai', 'Dalam proses', 'Selesai'];
$causes = ['Faktor manusia', 'Mesin/peralatan', 'Metode kerja', 'Lingkungan', 'Manajemen'];
$errors = [];
$action = (string)($_GET['action'] ?? '');
$targetId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['administrator', 'hse_manager', 'hse_officer']);
    require_valid_csrf();
    $operation = (string)($_POST['operation'] ?? '');
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $accidentId = filter_var($_POST['accident_record_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $chronology = trim((string)($_POST['chronology'] ?? ''));
    $directCause = trim((string)($_POST['direct_cause'] ?? ''));
    $indirectCause = trim((string)($_POST['indirect_cause'] ?? ''));
    $rootCause = trim((string)($_POST['root_cause'] ?? ''));
    $causeCategory = (string)($_POST['cause_category'] ?? '');
    $conclusion = trim((string)($_POST['conclusion'] ?? ''));
    $status = (string)($_POST['status'] ?? 'Belum dimulai');
    $whys = [];
    for ($i = 1; $i <= 5; $i++) $whys[$i] = trim((string)($_POST['why_' . $i] ?? ''));

    foreach (['Kronologi' => $chronology, 'Penyebab langsung' => $directCause, 'Akar penyebab' => $rootCause, 'Kesimpulan' => $conclusion] as $label => $value) {
        if ($value === '') $errors[] = $label . ' wajib diisi.';
        elseif (mb_strlen($value) > 10000) $errors[] = $label . ' maksimal 10.000 karakter.';
    }
    if (mb_strlen($indirectCause) > 10000) $errors[] = 'Penyebab tidak langsung maksimal 10.000 karakter.';
    foreach ($whys as $number => $answer) if (mb_strlen($answer) > 3000) $errors[] = 'Jawaban Why ' . $number . ' maksimal 3.000 karakter.';
    if (!in_array($causeCategory, $causes, true)) $errors[] = 'Klasifikasi penyebab tidak valid.';
    if (!in_array($status, $statuses, true)) $errors[] = 'Status investigasi tidak valid.';
    $accidentCheck = $pdo->prepare('SELECT COUNT(*) FROM accident_records WHERE id=:id');
    $accidentCheck->execute(['id' => $accidentId]);
    if (!$accidentId || !$accidentCheck->fetchColumn()) $errors[] = 'Pilih catatan kecelakaan yang tersedia.';
    if ($operation === 'update' && !$id) $errors[] = 'ID investigasi tidak valid.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $previousStatus = null;
            if ($operation === 'update') {
                $previousQuery = $pdo->prepare('SELECT status FROM investigations WHERE id=:id FOR UPDATE');
                $previousQuery->execute(['id' => $id]);
                $previousStatus = $previousQuery->fetchColumn();
                if ($previousStatus === false) throw new RuntimeException('Investigasi tidak ditemukan.');
                $save = $pdo->prepare('UPDATE investigations SET accident_record_id=:accident_id, chronology=:chronology, direct_cause=:direct_cause, indirect_cause=:indirect_cause, root_cause=:root_cause, cause_category=:cause_category, conclusion=:conclusion, status=:status, updated_by=:user_id WHERE id=:id');
                $save->execute(['accident_id'=>$accidentId,'chronology'=>$chronology,'direct_cause'=>$directCause,'indirect_cause'=>$indirectCause ?: null,'root_cause'=>$rootCause,'cause_category'=>$causeCategory,'conclusion'=>$conclusion,'status'=>$status,'user_id'=>current_user()['id'],'id'=>$id]);
                $pdo->prepare('DELETE FROM investigation_whys WHERE investigation_id=:id')->execute(['id'=>$id]);
                $investigationId = $id;
                $auditAction = 'update';
            } elseif ($operation === 'create') {
                $save = $pdo->prepare('INSERT INTO investigations (accident_record_id, chronology, direct_cause, indirect_cause, root_cause, cause_category, conclusion, status, created_by, updated_by) VALUES (:accident_id, :chronology, :direct_cause, :indirect_cause, :root_cause, :cause_category, :conclusion, :status, :user_id, :user_id)');
                $save->execute(['accident_id'=>$accidentId,'chronology'=>$chronology,'direct_cause'=>$directCause,'indirect_cause'=>$indirectCause ?: null,'root_cause'=>$rootCause,'cause_category'=>$causeCategory,'conclusion'=>$conclusion,'status'=>$status,'user_id'=>current_user()['id']]);
                $investigationId = (int)$pdo->lastInsertId();
                $auditAction = 'create';
            } else throw new RuntimeException('Permintaan tidak valid.');

            $whyInsert = $pdo->prepare('INSERT INTO investigation_whys (investigation_id, why_number, answer) VALUES (:investigation_id, :why_number, :answer)');
            foreach ($whys as $number => $answer) if ($answer !== '') $whyInsert->execute(['investigation_id'=>$investigationId,'why_number'=>$number,'answer'=>$answer]);
            audit_log($pdo, $auditAction, 'investigation', $investigationId, ['accident_record_id'=>$accidentId,'cause_category'=>$causeCategory,'previous_status'=>$previousStatus,'new_status'=>$status]);
            $pdo->commit();
            set_flash('success', $operation === 'update' ? 'Investigasi berhasil diperbarui.' : 'Investigasi berhasil dibuat.');
            header('Location: index.php?page=investigations'); exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('K3 Insight investigation save failed: ' . $e->getMessage());
            $errors[] = $e instanceof RuntimeException ? $e->getMessage() : ($e instanceof PDOException && $e->getCode() === '23000' ? 'Kecelakaan tersebut sudah memiliki investigasi.' : 'Investigasi belum dapat disimpan.');
            $action = $operation === 'update' ? 'edit' : 'create';
            $targetId = $id;
        }
    } else { $action = $operation === 'update' ? 'edit' : 'create'; $targetId = $id; }
}

$editing = null;
$editingWhys = [];
if ($action === 'edit' && $targetId) {
    $query = $pdo->prepare('SELECT * FROM investigations WHERE id=:id'); $query->execute(['id'=>$targetId]); $editing = $query->fetch();
    if (!$editing) { $errors[]='Investigasi tidak ditemukan.'; $action=''; }
    else { $query=$pdo->prepare('SELECT why_number, answer FROM investigation_whys WHERE investigation_id=:id');$query->execute(['id'=>$targetId]);foreach($query->fetchAll() as $why)$editingWhys[(int)$why['why_number']]=$why['answer']; }
}
$viewing = null; $viewWhys=[]; $viewAccident=null;
if ($action === 'view' && $targetId) {
    $query=$pdo->prepare('SELECT i.*, a.accident_date, a.accident_type, a.severity, s.sector_name, r.region_name FROM investigations i JOIN accident_records a ON a.id=i.accident_record_id JOIN sectors s ON s.id=a.sector_id JOIN regions r ON r.id=a.region_id WHERE i.id=:id');
    $query->execute(['id'=>$targetId]);$viewing=$query->fetch();
    if (!$viewing) {$errors[]='Investigasi tidak ditemukan.';$action='';}
    else {$query=$pdo->prepare('SELECT why_number, answer FROM investigation_whys WHERE investigation_id=:id ORDER BY why_number');$query->execute(['id'=>$targetId]);$viewWhys=$query->fetchAll();$viewAccident=$viewing;}
}
$filters=['search'=>trim((string)($_GET['search']??'')),'status'=>(string)($_GET['status']??''),'cause_category'=>(string)($_GET['cause_category']??'')];
$where=[];$params=[];
if($filters['search']!==''){$where[]='(a.accident_type LIKE :type_search OR a.description LIKE :description_search OR i.root_cause LIKE :root_search)';$term='%'.$filters['search'].'%';$params+=['type_search'=>$term,'description_search'=>$term,'root_search'=>$term];}
if(in_array($filters['status'],$statuses,true)){$where[]='i.status=:status';$params['status']=$filters['status'];}
if(in_array($filters['cause_category'],$causes,true)){$where[]='i.cause_category=:cause_category';$params['cause_category']=$filters['cause_category'];}
$whereSql=$where?' WHERE '.implode(' AND ',$where):'';
$count=$pdo->prepare('SELECT COUNT(*) FROM investigations i JOIN accident_records a ON a.id=i.accident_record_id'.$whereSql);$count->execute($params);$total=(int)$count->fetchColumn();
$pageSize=10;$totalPages=max(1,(int)ceil($total/$pageSize));$currentPage=min(max(1,(int)($_GET['p']??1)),$totalPages);
$list=$pdo->prepare('SELECT i.id,i.status,i.cause_category,i.updated_at,a.accident_date,a.accident_type,a.severity,s.sector_name,r.region_name FROM investigations i JOIN accident_records a ON a.id=i.accident_record_id JOIN sectors s ON s.id=a.sector_id JOIN regions r ON r.id=a.region_id'.$whereSql.' ORDER BY i.updated_at DESC,i.id DESC LIMIT :limit OFFSET :offset');foreach($params as $key=>$value)$list->bindValue(':'.$key,$value);$list->bindValue(':limit',$pageSize,PDO::PARAM_INT);$list->bindValue(':offset',($currentPage-1)*$pageSize,PDO::PARAM_INT);$list->execute();$rows=$list->fetchAll();
$accidentsQuery=$pdo->query("SELECT a.id,a.accident_date,a.accident_type,a.severity,s.sector_name,r.region_name FROM accident_records a JOIN sectors s ON s.id=a.sector_id JOIN regions r ON r.id=a.region_id WHERE NOT EXISTS (SELECT 1 FROM investigations i WHERE i.accident_record_id=a.id) ORDER BY a.accident_date DESC,a.id DESC");$availableAccidents=$accidentsQuery->fetchAll();
if($editing && !array_filter($availableAccidents,static fn($a)=>(int)$a['id']===(int)$editing['accident_record_id'])){$q=$pdo->prepare('SELECT a.id,a.accident_date,a.accident_type,a.severity,s.sector_name,r.region_name FROM accident_records a JOIN sectors s ON s.id=a.sector_id JOIN regions r ON r.id=a.region_id WHERE a.id=:id');$q->execute(['id'=>$editing['accident_record_id']]);if($current=$q->fetch())$availableAccidents[]=$current;}
$flash=take_flash();$form=$_POST?:($editing?:[]);
?>
<div class="topbar"><form class="search-box" action="index.php" method="get"><input type="hidden" name="page" value="investigations"><span>⌕</span><input name="search" type="search" placeholder="Cari insiden atau akar penyebab" aria-label="Cari investigasi"><span class="search-shortcut">Ctrl K</span></form><div class="topbar-right"><div class="profile"><div class="profile-avatar"><?= e(strtoupper(substr(current_user()['full_name'],0,1))) ?></div><div><div class="profile-name"><?= e(current_user()['full_name']) ?></div><div class="profile-role"><?= e(current_user()['role_name']) ?></div></div></div><form action="logout.php" method="post" class="topbar-logout"><?= csrf_field() ?><button type="submit" title="Keluar">↗</button></form></div></div>
<section class="welcome-row"><div><div class="eyebrow"><span></span> INCIDENT MANAGEMENT</div><h1>Investigasi Kecelakaan</h1><p>Hubungkan temuan dengan kejadian, telusuri penyebab, dan dokumentasikan 5 Why.</p></div><?php if($canManage): ?><a class="button-primary" href="?page=investigations&action=create">＋ Mulai investigasi</a><?php endif; ?></section>
<?php if($flash): ?><div class="form-notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?><?php foreach($errors as $error): ?><div class="form-notice error"><?= e($error) ?></div><?php endforeach; ?>

<?php if(in_array($action,['create','edit'],true)&&$canManage): ?>
<article class="panel management-form-panel"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">⌕</div><div><h3><?= $action==='edit'?'Perbarui investigasi':'Investigasi baru' ?></h3><p>Setiap catatan kecelakaan hanya memiliki satu investigasi aktif</p></div></div><a class="mini-link" href="?page=investigations">Batal</a></div>
<form method="post" class="management-form incident-form"><?= csrf_field() ?><input type="hidden" name="operation" value="<?= $action==='edit'?'update':'create' ?>"><?php if($action==='edit'): ?><input type="hidden" name="id" value="<?= (int)$targetId ?>"><?php endif; ?>
<label class="form-wide">Catatan kecelakaan<select name="accident_record_id" required><option value="">Pilih kecelakaan</option><?php foreach($availableAccidents as $accident): ?><option value="<?= (int)$accident['id'] ?>" <?= (string)($form['accident_record_id']??'')===(string)$accident['id']?'selected':'' ?>>#<?= (int)$accident['id'] ?> · <?= e($accident['accident_date']) ?> · <?= e($accident['accident_type']) ?> · <?= e($accident['sector_name']) ?> / <?= e($accident['region_name']) ?></option><?php endforeach; ?></select></label>
<label>Kronologi<textarea name="chronology" rows="4" maxlength="10000" required><?= e($form['chronology']??'') ?></textarea></label><label>Penyebab langsung<textarea name="direct_cause" rows="4" maxlength="10000" required><?= e($form['direct_cause']??'') ?></textarea></label>
<label>Penyebab tidak langsung<textarea name="indirect_cause" rows="4" maxlength="10000"><?= e($form['indirect_cause']??'') ?></textarea></label><label>Akar penyebab<textarea name="root_cause" rows="4" maxlength="10000" required><?= e($form['root_cause']??'') ?></textarea></label>
<label>Klasifikasi penyebab<select name="cause_category" required><option value="">Pilih faktor utama</option><?php foreach($causes as $cause): ?><option value="<?= e($cause) ?>" <?= ($form['cause_category']??'')===$cause?'selected':'' ?>><?= e($cause) ?></option><?php endforeach; ?></select></label><label>Status investigasi<select name="status"><?php foreach($statuses as $status): ?><option value="<?= e($status) ?>" <?= ($form['status']??'Belum dimulai')===$status?'selected':'' ?>><?= e($status) ?></option><?php endforeach; ?></select></label>
<fieldset class="why-fieldset form-wide"><legend>Analisis 5 Why</legend><p>Isi rantai pertanyaan “mengapa” untuk membantu menelusuri akar masalah. Isian dapat disesuaikan dengan temuan.</p><div class="why-grid"><?php for($i=1;$i<=5;$i++): ?><label>Why <?= $i ?><textarea name="why_<?= $i ?>" rows="2" maxlength="3000"><?= e($_POST['why_'.$i]??($editingWhys[$i]??'')) ?></textarea></label><?php endfor; ?></div></fieldset>
<label class="form-wide">Kesimpulan investigasi<textarea name="conclusion" rows="3" maxlength="10000" required><?= e($form['conclusion']??'') ?></textarea></label><div class="form-actions form-wide"><a class="button-secondary" href="?page=investigations">Batal</a><button class="button-primary" type="submit">Simpan investigasi</button></div></form></article>
<?php elseif($action==='view'&&$viewing): ?>
<article class="panel record-detail"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">⌕</div><div><h3>Investigasi #<?= (int)$viewing['id'] ?></h3><p>Terhubung ke kecelakaan #<?= (int)$viewing['accident_record_id'] ?> · <?= e($viewing['accident_date']) ?></p></div></div><a class="mini-link" href="?page=investigations">Kembali ke daftar</a></div><dl class="detail-grid"><div><dt>Kejadian</dt><dd><?= e($viewing['accident_type']) ?> · <?= e($viewing['sector_name']) ?> · <?= e($viewing['region_name']) ?></dd></div><div><dt>Severity historis</dt><dd><?= e($viewing['severity']) ?></dd></div><div><dt>Status investigasi</dt><dd><?= e($viewing['status']) ?></dd></div><div><dt>Klasifikasi penyebab</dt><dd><?= e($viewing['cause_category']) ?></dd></div><div><dt>Kronologi</dt><dd><?= nl2br(e($viewing['chronology'])) ?></dd></div><div><dt>Penyebab langsung / tidak langsung</dt><dd><?= nl2br(e($viewing['direct_cause'])) ?><br><?= nl2br(e($viewing['indirect_cause']?:'Tidak dicatat.')) ?></dd></div><div><dt>Akar penyebab</dt><dd><?= nl2br(e($viewing['root_cause'])) ?></dd></div><div><dt>Kesimpulan</dt><dd><?= nl2br(e($viewing['conclusion'])) ?></dd></div></dl><h3 class="subsection-title">Analisis 5 Why</h3><?php if($viewWhys): ?><ol class="why-read-list"><?php foreach($viewWhys as $why): ?><li><strong>Why <?= (int)$why['why_number'] ?></strong><span><?= nl2br(e($why['answer'])) ?></span></li><?php endforeach; ?></ol><?php else: ?><p class="muted-note">Belum ada jawaban 5 Why yang dicatat.</p><?php endif; ?><div class="form-actions"><a class="button-secondary" href="?page=capa&action=create&investigation_id=<?= (int)$viewing['id'] ?>">＋ Buat tindakan CAPA</a><?php if($canManage): ?><a class="button-primary" href="?page=investigations&action=edit&id=<?= (int)$viewing['id'] ?>">Edit investigasi</a><?php endif; ?></div></article>
<?php else: ?>
<section class="panel filter-panel"><form method="get" class="filter-form incident-filter"><input type="hidden" name="page" value="investigations"><label class="filter-search">Pencarian<input name="search" value="<?= e($filters['search']) ?>" placeholder="Jenis kecelakaan, deskripsi, akar penyebab"></label><label>Status<select name="status"><option value="">Semua status</option><?php foreach($statuses as $status): ?><option <?= $filters['status']===$status?'selected':'' ?>><?= e($status) ?></option><?php endforeach; ?></select></label><label>Klasifikasi<select name="cause_category"><option value="">Semua faktor</option><?php foreach($causes as $cause): ?><option <?= $filters['cause_category']===$cause?'selected':'' ?>><?= e($cause) ?></option><?php endforeach; ?></select></label><div class="filter-actions"><button class="button-primary" type="submit">Terapkan</button><a class="button-secondary" href="?page=investigations">Reset</a></div></form></section>
<section class="panel recent-panel"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">⌕</div><div><h3>Catatan Investigasi</h3><p><?= number_format($total) ?> investigasi · kecelakaan tanpa investigasi tersedia untuk dibuat</p></div></div></div><div class="table-wrap"><table class="data-table management-table incident-table"><thead><tr><th>KEJADIAN</th><th>TANGGAL</th><th>SEKTOR / WILAYAH</th><th>FAKTOR UTAMA</th><th>STATUS</th><th>AKSI</th></tr></thead><tbody><?php foreach($rows as $row): ?><tr><td><strong><?= e($row['accident_type']) ?></strong><small>#<?= (int)$row['id'] ?> · keparahan <?= e($row['severity']) ?></small></td><td><?= e($row['accident_date']) ?></td><td><?= e($row['sector_name']??'') ?><?= isset($row['region_name'])?' / '.e($row['region_name']):'' ?></td><td><?= e($row['cause_category']) ?></td><td><?= e($row['status']) ?></td><td class="row-actions"><a href="?page=investigations&action=view&id=<?= (int)$row['id'] ?>">Detail</a><?php if($canManage): ?><a href="?page=investigations&action=edit&id=<?= (int)$row['id'] ?>">Edit</a><?php endif; ?></td></tr><?php endforeach; ?><?php if(!$rows): ?><tr><td colspan="6"><div class="table-empty"><strong>Belum ada investigasi untuk filter ini</strong><p>Pilih kejadian yang tersedia untuk memulai investigasi.</p></div></td></tr><?php endif; ?></tbody></table></div><?php if($totalPages>1): ?><nav class="pagination" aria-label="Halaman investigasi"><?php for($i=1;$i<=$totalPages;$i++):$query=http_build_query(array_merge(['page'=>'investigations'],array_filter($filters,static fn($v)=>$v!==''),['p'=>$i])); ?><a class="<?= $i===$currentPage?'active':'' ?>" href="?<?= e($query) ?>"><?= $i ?></a><?php endfor; ?></nav><?php endif; ?></section>
<?php endif; ?>
