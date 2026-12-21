<?php
$riskConfig = require __DIR__ . '/../config/risk.php';
$matrix = [];
for ($likelihood = 1; $likelihood <= 5; $likelihood++) {
    for ($impact = 1; $impact <= 5; $impact++) $matrix[$likelihood][$impact] = 0;
}
foreach ($pdo->query('SELECT likelihood, impact, COUNT(*) AS total FROM risk_assessments GROUP BY likelihood, impact') as $row) {
    $matrix[(int)$row['likelihood']][(int)$row['impact']] = (int)$row['total'];
}
$highThreshold = 0;
foreach ($riskConfig['bands'] as $band) if ($band['label'] === 'Tinggi') $highThreshold = $band['min'];
$summaryQuery = $pdo->prepare("SELECT COUNT(*) AS total,
    SUM(CASE WHEN risk_score >= :high_threshold THEN 1 ELSE 0 END) AS priority_count,
    SUM(CASE WHEN mitigation_status <> 'Selesai' THEN 1 ELSE 0 END) AS open_mitigations
    FROM risk_assessments");
$summaryQuery->execute(['high_threshold' => $highThreshold]);
$summary = $summaryQuery->fetch();
$highestRisks = $pdo->query("SELECT id, activity_name, hazard_source, likelihood, impact, risk_score, risk_level, mitigation_status
    FROM risk_assessments ORDER BY risk_score DESC, updated_at DESC, id DESC LIMIT 8")->fetchAll();
?>
<div class="topbar"><form class="search-box" action="index.php" method="get"><input type="hidden" name="page" value="risk-assessment"><span>⌕</span><input name="search" type="search" placeholder="Cari aktivitas atau bahaya" aria-label="Cari risk assessment"><span class="search-shortcut">Ctrl K</span></form><div class="topbar-right"><div class="profile"><div class="profile-avatar"><?= e(strtoupper(substr(current_user()['full_name'], 0, 1))) ?></div><div><div class="profile-name"><?= e(current_user()['full_name']) ?></div><div class="profile-role"><?= e(current_user()['role_name']) ?></div></div></div><form action="logout.php" method="post" class="topbar-logout"><?= csrf_field() ?><button type="submit" title="Keluar">↗</button></form></div></div>
<section class="welcome-row"><div><div class="eyebrow"><span></span> RISK MANAGEMENT</div><h1>Matriks Risiko 5×5</h1><p>Jumlah penilaian yang tersimpan pada tiap kombinasi likelihood dan impact.</p></div><a class="button-primary" href="?page=risk-assessment">Buka risk register →</a></section>
<div class="demo-notice"><span class="demo-notice-icon">ⓘ</span><div><strong><?= e($riskConfig['formula']) ?></strong><p>Likelihood berarti kemungkinan kejadian; impact berarti konsekuensi potensial. Impact di sini adalah skala penilaian risiko, bukan severity kecelakaan historis. Kategori skor mengikuti rentang konfigurasi bersama di <code>config/risk.php</code>.</p></div></div>
<section class="risk-summary-grid matrix-summary">
<article class="risk-summary-card stat-green"><span>Total penilaian</span><strong><?= number_format((int)$summary['total']) ?></strong><small>bahaya teridentifikasi</small></article>
<article class="risk-summary-card risk-high"><span>Prioritas tinggi / ekstrem</span><strong><?= number_format((int)$summary['priority_count']) ?></strong><small>skor mulai <?= $highThreshold ?></small></article>
<article class="risk-summary-card stat-yellow"><span>Mitigasi belum selesai</span><strong><?= number_format((int)$summary['open_mitigations']) ?></strong><small>perlu pemantauan</small></article>
</section>
<section class="panel matrix-panel"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">▦</div><div><h3>Likelihood × Impact</h3><p>Pilih sel untuk melihat daftar penilaian pada kombinasi tersebut</p></div></div><span class="panel-chip">5 × 5</span></div>
<div class="risk-matrix-layout"><div class="matrix-y-label">IMPACT · DAMPAK</div><div class="risk-matrix-content"><div class="risk-matrix-grid"><div class="matrix-corner">I \ L</div><?php foreach ($riskConfig['likelihood'] as $likelihood => $label): ?><div class="matrix-axis-head"><strong><?= $likelihood ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?>
<?php for ($impact = 5; $impact >= 1; $impact--): ?><div class="matrix-impact-head"><strong><?= $impact ?></strong><span><?= e($riskConfig['impact'][$impact]) ?></span></div><?php for ($likelihood = 1; $likelihood <= 5; $likelihood++): $score = $likelihood * $impact; $band = risk_band_for_score($score, $riskConfig); $count = $matrix[$likelihood][$impact]; $href = '?page=risk-assessment&likelihood=' . $likelihood . '&impact=' . $impact; ?><a class="matrix-cell <?= e($band['class']) ?> <?= $count ? 'has-assessments' : '' ?>" href="<?= e($href) ?>" aria-label="Likelihood <?= $likelihood ?>, impact <?= $impact ?>, skor <?= $score ?>, <?= $band['label'] ?>, <?= $count ?> penilaian"><small><?= $score ?> · <?= e($band['label']) ?></small><strong><?= $count ? number_format($count) : '—' ?></strong></a><?php endfor; ?><?php endfor; ?></div><div class="matrix-x-label">LIKELIHOOD · KEMUNGKINAN KEJADIAN →</div></div></div>
<div class="risk-legend"><?php foreach ($riskConfig['bands'] as $band): ?><span><i class="risk-swatch <?= e($band['class']) ?>"></i><strong><?= e($band['label']) ?></strong><small>Skor <?= $band['min'] ?>–<?= $band['max'] ?></small></span><?php endforeach; ?></div></section>

<section class="panel recent-panel"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">⚠</div><div><h3>Risiko dengan Skor Tertinggi</h3><p>Prioritas ditentukan oleh skor tersimpan</p></div></div><a class="mini-link" href="?page=risk-assessment">Lihat semua →</a></div><div class="table-wrap"><table class="data-table management-table risk-table"><thead><tr><th>AKTIVITAS / BAHAYA</th><th>L</th><th>I</th><th>SKOR</th><th>TINGKAT</th><th>MITIGASI</th><th>AKSI</th></tr></thead><tbody>
<?php foreach ($highestRisks as $risk): $band = risk_band_for_score((int)$risk['risk_score'], $riskConfig); ?><tr><td><strong><?= e($risk['activity_name']) ?></strong><small><?= e($risk['hazard_source']) ?></small></td><td><?= (int)$risk['likelihood'] ?></td><td><?= (int)$risk['impact'] ?></td><td><strong><?= (int)$risk['risk_score'] ?></strong></td><td><span class="risk-badge <?= e($band['class']) ?>"><?= e($risk['risk_level']) ?></span></td><td><?= e($risk['mitigation_status']) ?></td><td><a class="mini-link" href="?page=risk-assessment&action=view&id=<?= (int)$risk['id'] ?>">Detail</a></td></tr><?php endforeach; ?>
<?php if (!$highestRisks): ?><tr><td colspan="7"><div class="table-empty"><strong>Matriks masih kosong</strong><p>Simpan risk assessment untuk menampilkan data pada matriks.</p></div></td></tr><?php endif; ?></tbody></table></div></section>
