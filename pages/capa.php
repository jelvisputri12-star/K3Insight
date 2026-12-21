<?php
$canManage = has_role(['administrator', 'hse_manager', 'hse_officer']);
$priorities = ['Rendah', 'Sedang', 'Tinggi'];
$storedStatuses = ['Belum dikerjakan', 'Dalam proses', 'Selesai'];
$displayStatuses = ['Belum dikerjakan', 'Dalam proses', 'Selesai', 'Terlambat'];
$errors = [];
$action = (string)($_GET['action'] ?? '');
$targetId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role(['administrator', 'hse_manager', 'hse_officer']);
    require_valid_csrf();
    $operation = (string)($_POST['operation'] ?? '');
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $investigationId = filter_var($_POST['investigation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $riskAssessmentId = filter_var($_POST['risk_assessment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $inspectionFindingId = filter_var($_POST['inspection_finding_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $description = trim((string)($_POST['action_description'] ?? ''));
    $owner = trim((string)($_POST['responsible_person'] ?? ''));
    $startDate = trim((string)($_POST['start_date'] ?? ''));
    $dueDate = trim((string)($_POST['due_date'] ?? ''));
    $priority = (string)($_POST['priority'] ?? 'Sedang');
    $status = (string)($_POST['status'] ?? 'Belum dikerjakan');
    $progressNote = trim((string)($_POST['progress_note'] ?? ''));
    if ($description === '' || mb_strlen($description) > 10000) $errors[] = 'Deskripsi tindakan wajib diisi (maksimal 10.000 karakter).';
    if ($owner === '' || mb_strlen($owner) > 120) $errors[] = 'Penanggung jawab wajib diisi (maksimal 120 karakter).';
    $start = DateTime::createFromFormat('!Y-m-d', $startDate);
    $due = DateTime::createFromFormat('!Y-m-d', $dueDate);
    if (!$start || $start->format('Y-m-d') !== $startDate) $errors[] = 'Tanggal mulai tidak valid.';
    if (!$due || $due->format('Y-m-d') !== $dueDate) $errors[] = 'Tenggat waktu tidak valid.';
    if ($start && $due && $due < $start) $errors[] = 'Tenggat waktu harus sama atau setelah tanggal mulai.';
    if (!in_array($priority, $priorities, true)) $errors[] = 'Prioritas tidak valid.';
    if (!in_array($status, $storedStatuses, true)) $errors[] = 'Status tindakan tidak valid.';
    if (mb_strlen($progressNote) > 10000) $errors[] = 'Catatan progres maksimal 10.000 karakter.';
    if ($investigationId) {
        $check=$pdo->prepare('SELECT COUNT(*) FROM investigations WHERE id=:id');
        $check->execute(['id'=>$investigationId]);
        if (!$check->fetchColumn()) $errors[] = 'Investigasi sumber tidak ditemukan.';
    }
    if ($riskAssessmentId) {
        $check=$pdo->prepare('SELECT COUNT(*) FROM risk_assessments WHERE id=:id');
        $check->execute(['id'=>$riskAssessmentId]);
        if (!$check->fetchColumn()) $errors[] = 'Risk assessment sumber tidak ditemukan.';
    }
    if ($inspectionFindingId) {
        $check=$pdo->prepare('SELECT COUNT(*) FROM inspection_findings WHERE id=:id');
        $check->execute(['id'=>$inspectionFindingId]);
        if(!$check->fetchColumn())$errors[]='Temuan inspeksi sumber tidak ditemukan.';
    }
    if ($operation === 'update' && !$id) $errors[] = 'ID tindakan tidak valid.';
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            if ($operation === 'update') {
                $previousQuery=$pdo->prepare('SELECT status FROM capa_actions WHERE id=:id FOR UPDATE');
                $previousQuery->execute(['id'=>$id]);
                $previousStatus=$previousQuery->fetchColumn();
                if ($previousStatus===false) throw new RuntimeException('Tindakan CAPA tidak ditemukan.');
                $save=$pdo->prepare('UPDATE capa_actions SET investigation_id=:investigation_id, risk_assessment_id=:risk_assessment_id, inspection_finding_id=:inspection_finding_id, action_description=:description, responsible_person=:owner, start_date=:start_date, due_date=:due_date, priority=:priority, status=:status, progress_note=:progress_note, updated_by=:user_id WHERE id=:id');
                $save->execute(['investigation_id'=>$investigationId,'risk_assessment_id'=>$riskAssessmentId,'inspection_finding_id'=>$inspectionFindingId,'description'=>$description,'owner'=>$owner,'start_date'=>$startDate,'due_date'=>$dueDate,'priority'=>$priority,'status'=>$status,'progress_note'=>$progressNote?:null,'user_id'=>current_user()['id'],'id'=>$id]);
                $capaId=$id;
                $event='update';
            }
            elseif ($operation === 'create') {
                $save=$pdo->prepare('INSERT INTO capa_actions (investigation_id, risk_assessment_id, inspection_finding_id, action_description, responsible_person, start_date, due_date, priority, status, progress_note, created_by, updated_by) VALUES (:investigation_id,:risk_assessment_id,:inspection_finding_id,:description,:owner,:start_date,:due_date,:priority,:status,:progress_note,:user_id,:user_id)');
                $save->execute(['investigation_id'=>$investigationId,'risk_assessment_id'=>$riskAssessmentId,'inspection_finding_id'=>$inspectionFindingId,'description'=>$description,'owner'=>$owner,'start_date'=>$startDate,'due_date'=>$dueDate,'priority'=>$priority,'status'=>$status,'progress_note'=>$progressNote?:null,'user_id'=>current_user()['id']]);
                $capaId=(int)$pdo->lastInsertId();
                $previousStatus=null;
                $event='create';
            }
            else throw new RuntimeException('Permintaan tidak valid.');
            $history=$pdo->prepare('INSERT INTO capa_updates (capa_action_id, old_status, new_status, progress_note, changed_by) VALUES (:capa_id,:old_status,:new_status,:progress_note,:user_id)');
            $history->execute(['capa_id'=>$capaId,'old_status'=>$previousStatus,'new_status'=>$status,'progress_note'=>$progressNote?:null,'user_id'=>current_user()['id']]);
            audit_log($pdo,$event,'capa_action',$capaId,['previous_status'=>$previousStatus,'new_status'=>$status,'priority'=>$priority,'due_date'=>$dueDate,'investigation_id'=>$investigationId,'risk_assessment_id'=>$riskAssessmentId,'inspection_finding_id'=>$inspectionFindingId]);
            $pdo->commit();
            set_flash('success',$operation==='update'?'Tindakan CAPA dan riwayat progres berhasil diperbarui.':'Tindakan CAPA berhasil dibuat.');
            header('Location: index.php?page=capa');
            exit;
        }
        catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            error_log('K3 Insight CAPA save failed: '.$e->getMessage());
            $errors[]=$e instanceof RuntimeException?$e->getMessage():'Tindakan CAPA belum dapat disimpan.';
            $action=$operation==='update'?'edit':'create';
            $targetId=$id;
        }
    }
    else {
        $action=$operation==='update'?'edit':'create';
        $targetId=$id;
    }
}
$editing=null;
if($action==='edit'&&$targetId){
    $q=$pdo->prepare('SELECT * FROM capa_actions WHERE id=:id');
    $q->execute(['id'=>$targetId]);
    $editing=$q->fetch();
    if(!$editing){
        $errors[]='Tindakan CAPA tidak ditemukan.';
        $action='';
    }
}
$viewing=null;
$historyRows=[];
if($action==='view'&&$targetId){
    $q=$pdo->prepare('SELECT c.*,i.id AS investigation_number,a.accident_type,a.accident_date,ra.activity_name AS risk_activity,f.checklist_label,f.inspection_id,ins.location AS inspection_location FROM capa_actions c LEFT JOIN investigations i ON i.id=c.investigation_id LEFT JOIN accident_records a ON a.id=i.accident_record_id LEFT JOIN risk_assessments ra ON ra.id=c.risk_assessment_id LEFT JOIN inspection_findings f ON f.id=c.inspection_finding_id LEFT JOIN inspections ins ON ins.id=f.inspection_id WHERE c.id=:id');
    $q->execute(['id'=>$targetId]);
    $viewing=$q->fetch();
    if(!$viewing){
        $errors[]='Tindakan CAPA tidak ditemukan.';
        $action='';
    }
    else{
        $q=$pdo->prepare('SELECT u.old_status,u.new_status,u.progress_note,u.created_at,users.full_name FROM capa_updates u LEFT JOIN users ON users.id=u.changed_by WHERE u.capa_action_id=:id ORDER BY u.created_at DESC,u.id DESC');
        $q->execute(['id'=>$targetId]);
        $historyRows=$q->fetchAll();
    }
}
$investigations=$pdo->query('SELECT i.id,i.status,a.accident_date,a.accident_type FROM investigations i JOIN accident_records a ON a.id=i.accident_record_id ORDER BY a.accident_date DESC,i.id DESC')->fetchAll();
$riskAssessments=$pdo->query('SELECT id,activity_name,hazard_source,risk_score,risk_level FROM risk_assessments ORDER BY risk_score DESC,id DESC')->fetchAll();
$inspectionFindings=$pdo->query("SELECT f.id,f.checklist_label,ins.id AS inspection_id,ins.location,ins.inspection_datetime FROM inspection_findings f JOIN inspections ins ON ins.id=f.inspection_id WHERE f.condition_status='Tidak aman' ORDER BY ins.inspection_datetime DESC,f.id DESC")->fetchAll();
$filters=['search'=>trim((string)($_GET['search']??'')),'status'=>(string)($_GET['status']??''),'priority'=>(string)($_GET['priority']??'')];
$where=[];
$params=[];
if($filters['search']!==''){
    $where[]='(c.action_description LIKE :description_search OR c.responsible_person LIKE :owner_search OR a.accident_type LIKE :accident_search OR ra.activity_name LIKE :risk_search)';
    $term='%'.$filters['search'].'%';
    $params+=['description_search'=>$term,'owner_search'=>$term,'accident_search'=>$term,'risk_search'=>$term];
}
if($filters['status']==='Terlambat')$where[]="(c.status<>'Selesai' AND c.due_date<CURDATE())";
elseif($filters['status']==='Selesai'){
    $where[]="c.status='Selesai'";
}
elseif(in_array($filters['status'],['Belum dikerjakan','Dalam proses'],true)){
    $where[]='c.status=:status AND (c.due_date>=CURDATE() OR c.status=\'Selesai\')';
    $params['status']=$filters['status'];
}
if(in_array($filters['priority'],$priorities,true)){
    $where[]='c.priority=:priority';
    $params['priority']=$filters['priority'];
}
$whereSql=$where?' WHERE '.implode(' AND ',$where):'';
$summary=$pdo->query("SELECT COUNT(*) AS total,SUM(CASE WHEN status<>'Selesai' AND due_date<CURDATE() THEN 1 ELSE 0 END) AS overdue,SUM(CASE WHEN status='Selesai' THEN 1 ELSE 0 END) AS completed FROM capa_actions")->fetch();
$count=$pdo->prepare('SELECT COUNT(*) FROM capa_actions c LEFT JOIN investigations i ON i.id=c.investigation_id LEFT JOIN accident_records a ON a.id=i.accident_record_id LEFT JOIN risk_assessments ra ON ra.id=c.risk_assessment_id'.$whereSql);
$count->execute($params);
$total=(int)$count->fetchColumn();
$pageSize=10;
$totalPages=max(1,(int)ceil($total/$pageSize));
$currentPage=min(max(1,(int)($_GET['p']??1)),$totalPages);
$list=$pdo->prepare("SELECT c.id,c.action_description,c.responsible_person,c.start_date,c.due_date,c.priority,c.status,c.investigation_id,c.risk_assessment_id,a.accident_type,ra.activity_name AS risk_activity,CASE WHEN c.status<>'Selesai' AND c.due_date<CURDATE() THEN 'Terlambat' ELSE c.status END AS display_status FROM capa_actions c LEFT JOIN investigations i ON i.id=c.investigation_id LEFT JOIN accident_records a ON a.id=i.accident_record_id LEFT JOIN risk_assessments ra ON ra.id=c.risk_assessment_id".$whereSql." ORDER BY (c.status<>'Selesai' AND c.due_date<CURDATE()) DESC,FIELD(c.priority,'Tinggi','Sedang','Rendah'),c.due_date ASC,c.id DESC LIMIT :limit OFFSET :offset");
foreach($params as $key=>$value)$list->bindValue(':'.$key,$value);
$list->bindValue(':limit',$pageSize,PDO::PARAM_INT);
$list->bindValue(':offset',($currentPage-1)*$pageSize,PDO::PARAM_INT);
$list->execute();
$rows=$list->fetchAll();
$flash=take_flash();
$form=$_POST?:($editing?:[]);
if(!$editing&&$action==='create'&&isset($_GET['investigation_id']))$form['investigation_id']=(int)$_GET['investigation_id'];
if(!$editing&&$action==='create'&&isset($_GET['risk_assessment_id']))$form['risk_assessment_id']=(int)$_GET['risk_assessment_id'];
if(!$editing&&$action==='create'&&isset($_GET['inspection_finding_id']))$form['inspection_finding_id']=(int)$_GET['inspection_finding_id'];
?>
<div class="topbar">
<form class="search-box" action="index.php" method="get">
<input type="hidden" name="page" value="capa">
<span>⌕</span>
<input name="search" type="search" placeholder="Cari tindakan atau penanggung jawab" aria-label="Cari tindakan CAPA">
<span class="search-shortcut">Ctrl K</span>
</form>
<div class="topbar-right">
<div class="profile">
<div class="profile-avatar"><?= e(strtoupper(substr(current_user()['full_name'],0,1))) ?></div>
<div>
<div class="profile-name"><?= e(current_user()['full_name']) ?></div>
<div class="profile-role"><?= e(current_user()['role_name']) ?></div>
</div>
</div>
<form action="logout.php" method="post" class="topbar-logout"><?= csrf_field() ?><button type="submit" title="Keluar">↗</button>
</form>
</div>
</div>
<section class="welcome-row">
<div>
<div class="eyebrow">
<span>
</span> INCIDENT MANAGEMENT</div>
<h1>Corrective &amp; Preventive Action</h1>
<p>Kelola pemilik tindakan, tenggat, prioritas, dan riwayat penyelesaian.</p>
</div><?php if($canManage): ?><a class="button-primary" href="?page=capa&action=create">＋ Buat tindakan</a><?php endif;
?></section>
<section class="risk-summary-grid capa-summary">
<article class="risk-summary-card stat-green">
<span>Total tindakan</span>
<strong><?= number_format((int)$summary['total']) ?></strong>
<small>semua status</small>
</article>
<article class="risk-summary-card risk-high">
<span>Terlambat</span>
<strong><?= number_format((int)$summary['overdue']) ?></strong>
<small>belum selesai dan melewati tenggat</small>
</article>
<article class="risk-summary-card risk-low">
<span>Selesai</span>
<strong><?= number_format((int)$summary['completed']) ?></strong>
<small>status penyelesaian</small>
</article>
</section>
<?php if($flash): ?><div class="form-notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif;
?><?php foreach($errors as $error): ?><div class="form-notice error"><?= e($error) ?></div><?php endforeach;
?>
<?php if(in_array($action,['create','edit'],true)&&$canManage): ?>
<article class="panel management-form-panel">
<div class="panel-heading">
<div>
<div class="panel-title-icon green-icon">✓</div>
<div>
<h3><?= $action==='edit'?'Perbarui tindakan':'Tindakan baru' ?></h3>
<p>Setiap penyimpanan menambahkan catatan pada riwayat tindakan</p>
</div>
</div>
<a class="mini-link" href="?page=capa">Batal</a>
</div>
<form method="post" class="management-form incident-form"><?= csrf_field() ?><input type="hidden" name="operation" value="<?= $action==='edit'?'update':'create' ?>"><?php if($action==='edit'): ?><input type="hidden" name="id" value="<?= (int)$targetId ?>"><?php endif;
?>
<label>Sumber inspeksi (opsional)<select name="inspection_finding_id">
<option value="">Tidak ditautkan</option><?php foreach($inspectionFindings as $finding): ?><option value="<?= (int)$finding['id'] ?>" <?= (string)($form['inspection_finding_id']??'')===(string)$finding['id']?'selected':'' ?>><?= e($finding['location'].' · '.$finding['checklist_label'].' · '.$finding['inspection_datetime']) ?></option><?php endforeach;
?></select>
</label>
<label>Sumber investigasi (opsional)<select name="investigation_id">
<option value="">Tidak ditautkan</option><?php foreach($investigations as $investigation): ?><option value="<?= (int)$investigation['id'] ?>" <?= (string)($form['investigation_id']??'')===(string)$investigation['id']?'selected':'' ?>>#<?= (int)$investigation['id'] ?> · <?= e($investigation['accident_date']) ?> · <?= e($investigation['accident_type']) ?></option><?php endforeach;
?></select>
</label>
<label>Sumber Risk Assessment (opsional)<select name="risk_assessment_id">
<option value="">Tidak ditautkan</option><?php foreach($riskAssessments as $riskAssessment): ?><option value="<?= (int)$riskAssessment['id'] ?>" <?= (string)($form['risk_assessment_id']??'')===(string)$riskAssessment['id']?'selected':'' ?>>#<?= (int)$riskAssessment['id'] ?> · <?= e($riskAssessment['activity_name']) ?> · skor <?= (int)$riskAssessment['risk_score'] ?> (<?= e($riskAssessment['risk_level']) ?>)</option><?php endforeach;
?></select>
</label>
<label class="form-wide">Deskripsi tindakan<textarea name="action_description" rows="4" maxlength="10000" required><?= e($form['action_description']??'') ?></textarea>
</label>
<label>Penanggung jawab<input name="responsible_person" maxlength="120" required value="<?= e($form['responsible_person']??'') ?>" placeholder="Nama atau peran yang ditetapkan">
</label>
<label>Prioritas<select name="priority"><?php foreach($priorities as $priority): ?><option value="<?= e($priority) ?>" <?= ($form['priority']??'Sedang')===$priority?'selected':'' ?>><?= e($priority) ?></option><?php endforeach;
?></select>
</label>
<label>Tanggal mulai<input type="date" name="start_date" required value="<?= e($form['start_date']??date('Y-m-d')) ?>">
</label>
<label>Tenggat waktu<input type="date" name="due_date" required value="<?= e($form['due_date']??'') ?>">
</label>
<label>Status tindakan<select name="status"><?php foreach($storedStatuses as $status): ?><option value="<?= e($status) ?>" <?= ($form['status']??'Belum dikerjakan')===$status?'selected':'' ?>><?= e($status) ?></option><?php endforeach;
?></select>
</label>
<label class="form-wide">Catatan progres<textarea name="progress_note" rows="3" maxlength="10000" placeholder="Perkembangan, hambatan, atau bukti verbal progres"><?= e($form['progress_note']??'') ?></textarea>
</label>
<div class="form-actions form-wide">
<a class="button-secondary" href="?page=capa">Batal</a>
<button class="button-primary" type="submit">Simpan tindakan</button>
</div>
</form>
</article>
<?php elseif($action==='view'&&$viewing): $late=$viewing['status']!=='Selesai'&&$viewing['due_date']<date('Y-m-d');
?>
<article class="panel record-detail">
<div class="panel-heading">
<div>
<div class="panel-title-icon green-icon">✓</div>
<div>
<h3>Tindakan CAPA #<?= (int)$viewing['id'] ?></h3>
<p>Dibuat <?= e($viewing['created_at']) ?> · diperbarui <?= e($viewing['updated_at']) ?></p>
</div>
</div>
<a class="mini-link" href="?page=capa">Kembali ke daftar</a>
</div>
<dl class="detail-grid">
<div>
<dt>Sumber inspeksi</dt>
<dd><?php if(!empty($viewing["inspection_finding_id"])): ?><a class="text-link" href="?page=inspections&amp;action=view&amp;id=<?= (int)$viewing["inspection_id"] ?>"><?= e(($viewing["inspection_location"]??"Inspeksi")." · ".($viewing["checklist_label"]??"Temuan")) ?></a><?php else: ?>Tidak ditautkan<?php endif;
?></dd>
</div>
<div>
<dt>Sumber investigasi</dt>
<dd><?php if($viewing['investigation_id']): ?><a class="text-link" href="?page=investigations&action=view&id=<?= (int)$viewing['investigation_id'] ?>">Investigasi #<?= (int)$viewing['investigation_id'] ?> · <?= e($viewing['accident_type']??'') ?></a><?php else: ?>Tidak ditautkan<?php endif;
?></dd>
</div>
<div>
<dt>Sumber Risk Assessment</dt>
<dd><?php if($viewing['risk_assessment_id']): ?><a class="text-link" href="?page=risk-assessment&action=view&id=<?= (int)$viewing['risk_assessment_id'] ?>"><?= e($viewing['risk_activity']??'Risk assessment') ?></a><?php else: ?>Tidak ditautkan<?php endif;
?></dd>
</div>
<div>
<dt>Prioritas / status</dt>
<dd><?= e($viewing['priority']) ?> · <span class="severity-badge <?= $late?'berat':($viewing['status']==='Selesai'?'ringan':'sedang') ?>"><?= $late?'Terlambat':e($viewing['status']) ?></span>
</dd>
</div>
<div>
<dt>Penanggung jawab</dt>
<dd><?= e($viewing['responsible_person']) ?></dd>
</div>
<div>
<dt>Mulai / tenggat</dt>
<dd><?= e($viewing['start_date']) ?> / <?= e($viewing['due_date']) ?></dd>
</div>
<div class="detail-description">
<dt>Deskripsi tindakan</dt>
<dd><?= nl2br(e($viewing['action_description'])) ?></dd>
</div>
<div class="detail-description">
<dt>Catatan progres terbaru</dt>
<dd><?= nl2br(e($viewing['progress_note']?:'Belum ada catatan.')) ?></dd>
</div>
</dl><?php if($canManage): ?><div class="form-actions">
<a class="button-primary" href="?page=capa&action=edit&id=<?= (int)$viewing['id'] ?>">Perbarui progres</a>
</div><?php endif;
?></article>
<section class="panel history-panel">
<div class="panel-heading">
<div>
<div class="panel-title-icon yellow-icon">◷</div>
<div>
<h3>Riwayat Tindakan</h3>
<p>Perubahan status dan catatan progres</p>
</div>
</div>
</div>
<div class="table-wrap">
<table class="data-table">
<thead>
<tr>
<th>WAKTU</th>
<th>PERUBAHAN STATUS</th>
<th>CATATAN PROGRES</th>
<th>OLEH</th>
</tr>
</thead>
<tbody><?php foreach($historyRows as $entry): ?><tr>
<td><?= e($entry['created_at']) ?></td>
<td><?= e($entry['old_status']?:'Dibuat') ?> → <?= e($entry['new_status']) ?></td>
<td><?= nl2br(e($entry['progress_note']?:'—')) ?></td>
<td><?= e($entry['full_name']?:'Akun tidak tersedia') ?></td>
</tr><?php endforeach;
?><?php if(!$historyRows): ?><tr>
<td colspan="4">Belum ada riwayat.</td>
</tr><?php endif;
?></tbody>
</table>
</div>
</section>
<?php else: ?>
<section class="panel filter-panel">
<form method="get" class="filter-form capa-filter">
<input type="hidden" name="page" value="capa">
<label class="filter-search">Pencarian<input name="search" value="<?= e($filters['search']) ?>" placeholder="Deskripsi, pemilik, kejadian sumber">
</label>
<label>Status<select name="status">
<option value="">Semua status</option><?php foreach($displayStatuses as $status): ?><option <?= $filters['status']===$status?'selected':'' ?>><?= e($status) ?></option><?php endforeach;
?></select>
</label>
<label>Prioritas<select name="priority">
<option value="">Semua prioritas</option><?php foreach($priorities as $priority): ?><option <?= $filters['priority']===$priority?'selected':'' ?>><?= e($priority) ?></option><?php endforeach;
?></select>
</label>
<div class="filter-actions">
<button class="button-primary" type="submit">Terapkan</button>
<a class="button-secondary" href="?page=capa">Reset</a>
</div>
</form>
</section>
<section class="panel recent-panel">
<div class="panel-heading">
<div>
<div class="panel-title-icon green-icon">✓</div>
<div>
<h3>Daftar Tindakan</h3>
<p><?= number_format($total) ?> tindakan · keterlambatan dihitung dari tenggat dan status hari ini</p>
</div>
</div><?php if($canManage): ?><a class="button-primary" href="?page=capa&action=create">＋ Buat tindakan</a><?php endif;
?></div>
<div class="table-wrap">
<table class="data-table management-table capa-table">
<thead>
<tr>
<th>TINDAKAN / SUMBER</th>
<th>PENANGGUNG JAWAB</th>
<th>TENGGAT</th>
<th>PRIORITAS</th>
<th>STATUS</th>
<th>AKSI</th>
</tr>
</thead>
<tbody><?php foreach($rows as $row): ?><tr>
<td>
<strong><?= e(mb_strimwidth($row['action_description'],0,95,'…')) ?></strong>
<small><?= $row['investigation_id']?'Investigasi #'.(int)$row['investigation_id'].' · ':'' ?><?= $row['risk_assessment_id']?'Risk #'.(int)$row['risk_assessment_id'].' · ':'' ?><?= e($row['accident_type']?:($row['risk_activity']?:'Sumber umum')) ?></small>
</td>
<td><?= e($row['responsible_person']) ?></td>
<td><?= e($row['due_date']) ?></td>
<td>
<span class="severity-badge <?= $row['priority']==='Tinggi'?'berat':($row['priority']==='Sedang'?'sedang':'ringan') ?>"><?= e($row['priority']) ?></span>
</td>
<td>
<span class="severity-badge <?= $row['display_status']==='Terlambat'?'berat':($row['display_status']==='Selesai'?'ringan':'sedang') ?>"><?= e($row['display_status']) ?></span>
</td>
<td class="row-actions">
<a href="?page=capa&action=view&id=<?= (int)$row['id'] ?>">Detail</a><?php if($canManage): ?><a href="?page=capa&action=edit&id=<?= (int)$row['id'] ?>">Update</a><?php endif;
?></td>
</tr><?php endforeach;
?><?php if(!$rows): ?><tr>
<td colspan="6">
<div class="table-empty">
<strong>Belum ada tindakan untuk filter ini</strong>
<p>Buat CAPA dari halaman investigasi atau tambahkan tindakan umum.</p>
</div>
</td>
</tr><?php endif;
?></tbody>
</table>
</div><?php if($totalPages>1): ?><nav class="pagination" aria-label="Halaman CAPA"><?php for($i=1;
$i<=$totalPages;
$i++):$query=http_build_query(array_merge(['page'=>'capa'],array_filter($filters,static fn($v)=>$v!==''),['p'=>$i]));
?><a class="<?= $i===$currentPage?'active':'' ?>" href="?<?= e($query) ?>"><?= $i ?></a><?php endfor;
?></nav><?php endif;
?></section>
<?php endif;
?>
