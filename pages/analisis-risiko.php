<?php
// Analisis diringkas langsung dari catatan kecelakaan yang tersimpan.
$totalCases = (int) $pdo->query('SELECT COUNT(*) FROM accident_records')->fetchColumn();

$severityCounts = ['Ringan' => 0, 'Sedang' => 0, 'Berat' => 0];
foreach ($pdo->query('SELECT severity, COUNT(*) AS total FROM accident_records GROUP BY severity') as $row) {
    if (array_key_exists($row['severity'], $severityCounts)) {
        $severityCounts[$row['severity']] = (int) $row['total'];
    }
}

$sectorRows = $pdo->query("SELECT s.sector_name, COUNT(a.id) AS total,
    SUM(CASE WHEN a.severity = 'Berat' THEN 1 ELSE 0 END) AS severe
    FROM sectors s LEFT JOIN accident_records a ON a.sector_id = s.id
    GROUP BY s.id, s.sector_name ORDER BY total DESC, s.sector_name ASC")->fetchAll();
$regionRows = $pdo->query("SELECT r.region_name,
    COUNT(a.id) AS total,
    SUM(CASE WHEN a.severity = 'Ringan' THEN 1 ELSE 0 END) AS ringan,
    SUM(CASE WHEN a.severity = 'Sedang' THEN 1 ELSE 0 END) AS sedang,
    SUM(CASE WHEN a.severity = 'Berat' THEN 1 ELSE 0 END) AS berat
    FROM regions r LEFT JOIN accident_records a ON a.region_id = r.id
    GROUP BY r.id, r.region_name ORDER BY total DESC, r.region_name ASC")->fetchAll();
$typeRows = $pdo->query("SELECT accident_type, COUNT(*) AS total FROM accident_records
    WHERE accident_type IS NOT NULL AND TRIM(accident_type) <> ''
    GROUP BY accident_type ORDER BY total DESC, accident_type ASC")->fetchAll();

$latestDate = $pdo->query('SELECT MAX(accident_date) FROM accident_records')->fetchColumn();
$endDate = $latestDate ? new DateTime($latestDate) : new DateTime();
$endDate->modify('first day of this month');
$startDate = (clone $endDate)->modify('-11 months');
$endExclusive = (clone $endDate)->modify('+1 month');
$monthlyQuery = $pdo->prepare("SELECT DATE_FORMAT(accident_date, '%Y-%m') AS month_key, COUNT(*) AS total
    FROM accident_records WHERE accident_date >= :start_date AND accident_date < :end_date
    GROUP BY month_key ORDER BY month_key ASC");
$monthlyQuery->execute(['start_date' => $startDate->format('Y-m-d'), 'end_date' => $endExclusive->format('Y-m-d')]);
$monthlyMap = [];
foreach ($monthlyQuery->fetchAll() as $row) $monthlyMap[$row['month_key']] = (int) $row['total'];
$monthLabels = $monthlyTotals = [];
for ($i = 0; $i < 12; $i++) {
    $month = (clone $startDate)->modify("+{$i} months");
    $monthLabels[] = $month->format('M Y');
    $monthlyTotals[] = $monthlyMap[$month->format('Y-m')] ?? 0;
}

$top = static function (array $rows, string $key = 'total'): ?array {
    foreach ($rows as $row) if ((int) $row[$key] > 0) return $row;
    return null;
};
$topSector = $top($sectorRows);
$topSevereSector = $top($sectorRows, 'severe');
$topRegion = $top($regionRows);
$topType = $top($typeRows);
$dominantSeverity = null;
foreach ($severityCounts as $name => $count) {
    if ($count > 0 && ($dominantSeverity === null || $count > $severityCounts[$dominantSeverity])) $dominantSeverity = $name;
}
$severityPercent = static fn(int $count): float => $totalCases > 0 ? round($count / $totalCases * 100, 1) : 0;
$half = (int) floor(count($monthlyTotals) / 2);
$firstHalf = array_sum(array_slice($monthlyTotals, 0, $half));
$secondHalf = array_sum(array_slice($monthlyTotals, $half));
$trendText = $secondHalf > $firstHalf ? 'meningkat' : ($secondHalf < $firstHalf ? 'menurun' : 'tetap');
$trendComparison = $totalCases > 0
    ? 'Dalam dua paruh periode 12 bulan terakhir, jumlah kasus ' . $trendText . ' dari ' . $firstHalf . ' menjadi ' . $secondHalf . ' kasus.'
    : 'Tren belum dapat dihitung karena belum ada catatan kecelakaan.';
$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
?>
<div class="topbar">
    <form class="search-box" action="index.php" method="get"><input type="hidden" name="page" value="data-kecelakaan"><span>⌕</span><input name="search" type="search" placeholder="Cari data, sektor, atau wilayah..." aria-label="Cari data kecelakaan"><span class="search-shortcut">Ctrl K</span></form>
    <div class="topbar-right"><div class="profile"><div class="profile-avatar"><?= e(strtoupper(substr(current_user()['full_name'], 0, 1))) ?></div><div><div class="profile-name"><?= e(current_user()['full_name']) ?></div><div class="profile-role"><?= e(current_user()['role_name']) ?></div></div></div><form action="logout.php" method="post" class="topbar-logout"><?= csrf_field() ?><button type="submit" title="Keluar">↗</button></form></div>
</div>

<section class="welcome-row">
    <div><div class="eyebrow"><span></span> ANALISIS BERBASIS DATA</div><h1>Analisis Risiko Kecelakaan</h1>
    <p>Kenali pola keparahan, sektor, wilayah, jenis, dan perubahan kasus dari data tercatat.</p></div>
    <div class="welcome-date"><span>◷</span> <?= date('d F Y') ?></div>
</section>

<?php if ($totalCases === 0): ?>
<div class="demo-notice"><span class="demo-notice-icon">ⓘ</span><div><strong>Belum ada data kecelakaan</strong><p>Grafik dan insight akan terisi otomatis setelah catatan kecelakaan ditambahkan.</p></div></div>
<?php else: ?>
<div class="demo-notice"><span class="demo-notice-icon">✓</span><div><strong><?= number_format($totalCases) ?> catatan dianalisis</strong><p>Periode tren: <?= htmlspecialchars($startDate->format('M Y')) ?> – <?= htmlspecialchars((clone $endExclusive)->modify('-1 month')->format('M Y')) ?>. Ringkasan kategori mencakup seluruh catatan.</p></div></div>
<?php endif; ?>

<section class="section-heading"><div><h2>Ringkasan Keparahan</h2><p>Jumlah dan proporsi dari seluruh catatan kecelakaan</p></div><span class="section-period">SEMUA PERIODE</span></section>
<section class="stats-grid analysis-stats">
<?php foreach (['Ringan' => 'stat-green', 'Sedang' => 'stat-yellow', 'Berat' => 'stat-purple'] as $severity => $class): ?>
    <article class="stat-card <?= $class ?>"><div class="stat-top"><div class="stat-icon"><?= $severity === 'Berat' ? '!' : '▣' ?></div><span class="stat-trend"><?= number_format($severityPercent($severityCounts[$severity]), 1) ?>%</span></div>
    <p class="stat-label">Kecelakaan <?= htmlspecialchars($severity) ?></p><h3><?= number_format($severityCounts[$severity]) ?></h3><div class="stat-footer"><span>Dari <?= number_format($totalCases) ?> kasus</span></div></article>
<?php endforeach; ?>
    <article class="stat-card stat-green"><div class="stat-top"><div class="stat-icon">⌁</div><span class="stat-trend">12 BULAN</span></div><p class="stat-label">Kasus pada periode tren</p><h3><?= number_format(array_sum($monthlyTotals)) ?></h3><div class="stat-footer"><span><?= htmlspecialchars($trendText) ?> pada paruh terbaru</span></div></article>
</section>

<section class="analytics-grid analysis-chart-grid">
    <article class="panel"><div class="panel-heading"><div><div class="panel-title-icon green-icon">⌁</div><div><h3>Tren Kecelakaan Bulanan</h3><p>Catatan aktual dalam 12 bulan hingga bulan data terbaru</p></div></div></div><div class="chart-container analysis-trend-chart"><canvas id="riskTrendChart"></canvas></div><p class="analysis-chart-note"><?= htmlspecialchars($trendComparison) ?></p></article>
    <article class="panel"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">◉</div><div><h3>Komposisi Keparahan</h3><p>Proporsi kecelakaan per kategori</p></div></div></div><div class="chart-container analysis-donut-chart"><canvas id="riskSeverityChart"></canvas></div></article>
</section>

<section class="analytics-grid analysis-chart-grid">
    <article class="panel"><div class="panel-heading"><div><div class="panel-title-icon green-icon">▥</div><div><h3>Kecelakaan Berdasarkan Sektor</h3><p>Kasus total dan kasus berat</p></div></div></div><div class="chart-container analysis-bar-chart"><canvas id="riskSectorChart"></canvas></div>
    <?php if ($topSector): ?><p class="analysis-chart-note"><strong><?= htmlspecialchars($topSector['sector_name']) ?></strong> memiliki kasus terbanyak (<?= number_format((int)$topSector['total']) ?>); sektor dengan kasus berat terbanyak: <strong><?= htmlspecialchars($topSevereSector['sector_name']) ?></strong> (<?= number_format((int)$topSevereSector['severe']) ?>).</p><?php else: ?><p class="analysis-chart-note">Belum ada kasus yang tercatat pada sektor.</p><?php endif; ?></article>
    <article class="panel"><div class="panel-heading"><div><div class="panel-title-icon green-icon">⌖</div><div><h3>Kecelakaan Berdasarkan Wilayah</h3><p>Jumlah kasus pada setiap wilayah terdaftar</p></div></div></div><div class="chart-container analysis-bar-chart"><canvas id="riskRegionChart"></canvas></div>
    <?php if ($topRegion): ?><p class="analysis-chart-note">Kasus terbanyak tercatat di <strong><?= htmlspecialchars($topRegion['region_name']) ?></strong> (<?= number_format((int)$topRegion['total']) ?>).</p><?php else: ?><p class="analysis-chart-note">Belum ada kasus yang tercatat pada wilayah.</p><?php endif; ?></article>
</section>

<section class="analytics-grid analysis-chart-grid">
    <article class="panel"><div class="panel-heading"><div><div class="panel-title-icon yellow-icon">⚒</div><div><h3>Jenis Kecelakaan</h3><p>Frekuensi jenis yang tercatat pada database</p></div></div></div><div class="chart-container analysis-bar-chart"><canvas id="riskTypeChart"></canvas></div>
    <?php if ($topType): ?><p class="analysis-chart-note">Jenis yang paling sering: <strong><?= htmlspecialchars($topType['accident_type']) ?></strong> (<?= number_format((int)$topType['total']) ?> kasus).</p><?php else: ?><p class="analysis-chart-note">Jenis kecelakaan belum tersedia pada catatan.</p><?php endif; ?></article>
    <article class="panel"><div class="panel-heading"><div><div class="panel-title-icon green-icon">▤</div><div><h3>Keparahan per Wilayah</h3><p>Rincian kategori Ringan, Sedang, dan Berat</p></div></div></div><div class="table-wrap"><table class="data-table analysis-table"><thead><tr><th>WILAYAH</th><th>TOTAL</th><th>RINGAN</th><th>SEDANG</th><th>BERAT</th></tr></thead><tbody>
    <?php foreach ($regionRows as $region): ?><tr><td><?= htmlspecialchars($region['region_name']) ?></td><td><?= number_format((int)$region['total']) ?></td><td><?= number_format((int)$region['ringan']) ?></td><td><?= number_format((int)$region['sedang']) ?></td><td><?= number_format((int)$region['berat']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></article>
</section>

<section class="section-heading analysis-insight-heading"><div><h2>Insight Otomatis</h2><p>Kesimpulan disusun dari agregasi data saat halaman dibuka</p></div></section>
<section class="analysis-insights">
<?php if ($totalCases === 0): ?><article class="analysis-insight-card"><span>ⓘ</span><div><strong>Belum cukup data untuk menyimpulkan pola</strong><p>Insight akan muncul setelah data kecelakaan tersedia.</p></div></article>
<?php else: ?>
<?php foreach ([
    $topSector ? ['Sektor dengan kasus terbanyak', $topSector['sector_name'] . ' mencatat ' . $topSector['total'] . ' dari ' . $totalCases . ' kasus.'] : null,
    $topSevereSector ? ['Sektor dengan kasus berat terbanyak', $topSevereSector['sector_name'] . ' mencatat ' . $topSevereSector['severe'] . ' kasus berat.'] : null,
    $topRegion ? ['Wilayah dengan kasus terbanyak', $topRegion['region_name'] . ' mencatat ' . $topRegion['total'] . ' kasus.'] : null,
    $topType ? ['Jenis kecelakaan yang paling sering', $topType['accident_type'] . ' tercatat ' . $topType['total'] . ' kali.'] : null,
    $dominantSeverity ? ['Keparahan dominan', $dominantSeverity . ' merupakan kategori terbanyak dengan ' . $severityCounts[$dominantSeverity] . ' kasus (' . number_format($severityPercent($severityCounts[$dominantSeverity]), 1) . '%).'] : null,
    ['Perubahan tren', $trendComparison]
] as $insight): if ($insight): ?><article class="analysis-insight-card"><span>✦</span><div><strong><?= htmlspecialchars($insight[0]) ?></strong><p><?= htmlspecialchars($insight[1]) ?></p></div></article><?php endif; endforeach; ?>
<?php endif; ?>
</section>

<script>
window.riskAnalysisData = <?= json_encode([
    'severityLabels' => array_keys($severityCounts), 'severityValues' => array_values($severityCounts),
    'monthLabels' => $monthLabels, 'monthlyTotals' => $monthlyTotals,
    'sectorLabels' => array_column($sectorRows, 'sector_name'), 'sectorTotals' => array_map('intval', array_column($sectorRows, 'total')), 'sectorSevere' => array_map('intval', array_column($sectorRows, 'severe')),
    'regionLabels' => array_column($regionRows, 'region_name'), 'regionTotals' => array_map('intval', array_column($regionRows, 'total')),
    'typeLabels' => array_column($typeRows, 'accident_type'), 'typeTotals' => array_map('intval', array_column($typeRows, 'total'))
], $jsonFlags) ?>;
</script>
