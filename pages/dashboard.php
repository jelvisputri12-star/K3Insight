
<?php
// =====================================================
// K3 INSIGHT - DASHBOARD
// Data diambil langsung dari database
// =====================================================

// 1. RINGKASAN DATA
$totalCases = (int) $pdo->query(
    "SELECT COUNT(*) FROM accident_records"
)->fetchColumn();

$severeCases = (int) $pdo->query(
    "SELECT COUNT(*) FROM accident_records WHERE severity = 'Berat'"
)->fetchColumn();

$totalSectors = (int) $pdo->query(
    "SELECT COUNT(*) FROM sectors"
)->fetchColumn();

$totalRegions = (int) $pdo->query(
    "SELECT COUNT(*) FROM regions"
)->fetchColumn();

$isDemo = ($totalCases === 0);


// 2. DATA GRAFIK TREN 12 BULAN
$latestDate = $pdo->query(
    "SELECT MAX(accident_date) FROM accident_records"
)->fetchColumn();

$endDate = $latestDate
    ? new DateTime($latestDate)
    : new DateTime();

$endDate->modify('first day of this month');

$startDate = clone $endDate;
$startDate->modify('-11 months');

$endExclusive = clone $endDate;
$endExclusive->modify('+1 month');

$monthlyQuery = $pdo->prepare("
    SELECT
        DATE_FORMAT(accident_date, '%Y-%m') AS month_key,
        COUNT(*) AS total,
        SUM(CASE WHEN severity = 'Berat' THEN 1 ELSE 0 END) AS severe
    FROM accident_records
    WHERE accident_date >= :start_date
      AND accident_date < :end_date
    GROUP BY month_key
    ORDER BY month_key ASC
");

$monthlyQuery->execute([
    'start_date' => $startDate->format('Y-m-d'),
    'end_date' => $endExclusive->format('Y-m-d')
]);

$monthlyRows = $monthlyQuery->fetchAll(PDO::FETCH_ASSOC);

$monthlyMap = [];

foreach ($monthlyRows as $row) {
    $monthlyMap[$row['month_key']] = $row;
}

$months = [];
$monthlyCases = [];
$monthlySevere = [];

for ($i = 0; $i < 12; $i++) {
    $date = clone $startDate;
    $date->modify("+{$i} months");

    $key = $date->format('Y-m');

    $months[] = $date->format('M');
    $monthlyCases[] = isset($monthlyMap[$key])
        ? (int) $monthlyMap[$key]['total']
        : 0;

    $monthlySevere[] = isset($monthlyMap[$key])
        ? (int) $monthlyMap[$key]['severe']
        : 0;
}


// 3. DATA KECELAKAAN BERDASARKAN SEKTOR
$sectorRows = $pdo->query("
    SELECT
        s.sector_name,
        COUNT(a.id) AS total
    FROM sectors s
    LEFT JOIN accident_records a
        ON a.sector_id = s.id
    GROUP BY s.id, s.sector_name
    ORDER BY total DESC, s.sector_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$sectorNames = [];
$sectorTotals = [];

foreach ($sectorRows as $row) {
    $sectorNames[] = $row['sector_name'];
    $sectorTotals[] = (int) $row['total'];
}

$topSector = null;

foreach ($sectorRows as $row) {
    if ((int) $row['total'] > 0) {
        $topSector = $row;
        break;
    }
}


// 4. DATA TINGKAT KEPARAHAN
$severityRows = $pdo->query("
    SELECT severity, COUNT(*) AS total
    FROM accident_records
    GROUP BY severity
")->fetchAll(PDO::FETCH_ASSOC);

$severityData = [
    'Ringan' => 0,
    'Sedang' => 0,
    'Berat' => 0
];

foreach ($severityRows as $row) {
    if (isset($severityData[$row['severity']])) {
        $severityData[$row['severity']] = (int) $row['total'];
    }
}


// 5. AKTIVITAS DATA TERBARU
$latestCases = $pdo->query("
    SELECT
        a.accident_date,
        a.accident_type,
        a.severity,
        s.sector_name,
        r.region_name
    FROM accident_records a
    INNER JOIN sectors s ON a.sector_id = s.id
    INNER JOIN regions r ON a.region_id = r.id
    ORDER BY a.accident_date DESC, a.id DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);


// 6. INSIGHT OTOMATIS BERDASARKAN DATA
$insightTitle = 'Belum ada data kecelakaan';
$insightDescription = 'Tambahkan data kecelakaan untuk mendapatkan analisis keselamatan kerja.';

if ($totalCases > 0) {
    if ($topSector) {
        $topPercentage = round(
            ((int) $topSector['total'] / $totalCases) * 100,
            1
        );

        $insightTitle = 'Sektor ' . $topSector['sector_name'] . ' memiliki kasus terbanyak';

        $insightDescription =
            'Tercatat ' . $topSector['total'] .
            ' kasus atau ' . $topPercentage .
            '% dari seluruh kecelakaan. Sektor ini dapat menjadi prioritas evaluasi keselamatan kerja.';
    } else {
        $insightTitle = 'Data kecelakaan sudah tersedia';
        $insightDescription = 'Belum terdapat kasus yang terhubung dengan sektor pekerjaan.';
    }

    if ($severeCases > 0) {
        $severePercentage = round(
            ($severeCases / $totalCases) * 100,
            1
        );

        $insightDescription .=
            ' Sebanyak ' . $severeCases .
            ' kasus termasuk kategori berat (' .
            $severePercentage . '%).';
    }
}


// 7. DATA UNTUK JAVASCRIPT
$severityValues = array_values($severityData);
?>

<!-- TOPBAR -->
<div class="topbar">
    <form class="search-box" action="index.php" method="get">
        <input type="hidden" name="page" value="data-kecelakaan">
        <span>⌕</span><input name="search" type="search" placeholder="Cari data, sektor, atau wilayah..." aria-label="Cari data kecelakaan">
        <span class="search-shortcut">Ctrl K</span>
    </form>

    <div class="topbar-right">
        <div class="profile">
            <div class="profile-avatar"><?= e(strtoupper(substr(current_user()['full_name'], 0, 1))) ?></div>
            <div>
                <div class="profile-name"><?= e(current_user()['full_name']) ?></div>
                <div class="profile-role"><?= e(current_user()['role_name']) ?></div>
            </div>
        </div>
        <form action="logout.php" method="post" class="topbar-logout"><?= csrf_field() ?><button type="submit" title="Keluar">↗</button></form>
    </div>
</div>


<!-- WELCOME -->
<section class="welcome-row">
    <div>
        <div class="eyebrow">
            <span></span> WORKPLACE SAFETY ANALYTICS
        </div>

        <h1>Selamat datang kembali!</h1>

        <p>
            Pantau kondisi keselamatan kerja dan temukan insight
            dari data kecelakaan.
        </p>
    </div>

    <div class="welcome-date">
        <span>◷</span>
        <?= date('d F Y') ?>
    </div>
</section>


<!-- STATUS DATA -->
<?php if ($isDemo): ?>
    <div class="demo-notice">
        <span class="demo-notice-icon">ⓘ</span>
        <div>
            <strong>Belum ada data kecelakaan</strong>
            <p>
                Grafik akan menampilkan data setelah data kecelakaan
                dimasukkan ke dalam sistem.
            </p>
        </div>
    </div>
<?php else: ?>
    <div class="demo-notice">
        <span class="demo-notice-icon">✓</span>
        <div>
            <strong>Data database berhasil terhubung</strong>
            <p>
                Dashboard menampilkan <?= number_format($totalCases) ?>
                catatan kecelakaan dari database K3 Insight.
                Data yang digunakan merupakan data simulasi untuk keperluan prototipe.
            </p>
        </div>
    </div>
<?php endif; ?>


<!-- HERO -->
<section class="hero">
    <div class="hero-content">
        <span class="hero-label">SAFETY STARTS WITH INSIGHT</span>

        <h2>
            Kenali Risiko.<br>
            <span>Cegah Sebelum Terjadi.</span>
        </h2>

        <p>
            Ubah data kecelakaan menjadi informasi yang bermakna
            untuk mendukung lingkungan kerja yang lebih aman.
        </p>

        <a href="?page=analisis-risiko" class="hero-button">
            Jelajahi Analisis <span>→</span>
        </a>
    </div>

    <div class="hero-art">
        <div class="hero-circle circle-one"></div>
        <div class="hero-circle circle-two"></div>
        <div class="hero-helmet">🦺</div>
        <div class="hero-sticker">✦</div>

        <div class="hero-floating-card">
            <span>SAFETY FIRST</span>
            <strong>Stay Alert, Stay Safe</strong>
        </div>
    </div>
</section>


<!-- RINGKASAN -->
<section class="section-heading">
    <div>
        <h2>Ringkasan Keselamatan</h2>
        <p>Gambaran umum data yang tercatat di sistem</p>
    </div>

    <span class="section-period">SEMUA PERIODE</span>
</section>


<section class="stats-grid">

    <article class="stat-card stat-green">
        <div class="stat-top">
            <div class="stat-icon">▣</div>
            <span class="stat-trend">TOTAL</span>
        </div>

        <p class="stat-label">Total Kasus Kecelakaan</p>
        <h3><?= number_format($totalCases) ?></h3>

        <div class="stat-footer">
            <span>Seluruh kasus tercatat</span>
            <span class="stat-mini-icon">↗</span>
        </div>
    </article>


    <article class="stat-card stat-yellow">
        <div class="stat-top">
            <div class="stat-icon">!</div>
            <span class="stat-trend">PERHATIAN</span>
        </div>

        <p class="stat-label">Kasus dengan Keparahan Berat</p>
        <h3><?= number_format($severeCases) ?></h3>

        <div class="stat-footer">
            <span>Memerlukan perhatian khusus</span>
            <span class="stat-mini-icon">↗</span>
        </div>
    </article>


    <article class="stat-card stat-blue">
        <div class="stat-top">
            <div class="stat-icon">▤</div>
            <span class="stat-trend">SEKTOR</span>
        </div>

        <p class="stat-label">Sektor Pekerjaan</p>
        <h3><?= number_format($totalSectors) ?></h3>

        <div class="stat-footer">
            <span>Sektor terdaftar</span>
            <span class="stat-mini-icon">↗</span>
        </div>
    </article>


    <article class="stat-card stat-purple">
        <div class="stat-top">
            <div class="stat-icon">⌖</div>
            <span class="stat-trend">WILAYAH</span>
        </div>

        <p class="stat-label">Wilayah Terdaftar</p>
        <h3><?= number_format($totalRegions) ?></h3>

        <div class="stat-footer">
            <span>Wilayah pemantauan</span>
            <span class="stat-mini-icon">↗</span>
        </div>
    </article>

</section>


<!-- MONITORING -->
<section class="section-heading chart-section-heading">
    <div>
        <h2>Monitoring & Analisis</h2>
        <p>Visualisasi pola kecelakaan kerja berdasarkan data</p>
    </div>

    <a href="?page=data-kecelakaan" class="text-link">
        Kelola data →
    </a>
</section>


<section class="analytics-grid">

    <!-- GRAFIK TREN -->
    <article class="panel trend-panel">
        <div class="panel-heading">
            <div>
                <div class="panel-title-icon green-icon">⌁</div>

                <div>
                    <h3>Tren Kecelakaan Kerja</h3>
                    <p>Perkembangan kasus dalam 12 bulan terakhir</p>
                </div>
            </div>

            <span class="panel-chip">12 BULAN</span>
        </div>

        <div class="chart-container trend-chart">
            <canvas id="accidentChart"></canvas>
        </div>

        <div class="chart-legend-note">
            <span><i class="legend-dot green-dot"></i> Total kasus</span>
            <span><i class="legend-dot yellow-dot"></i> Kasus berat</span>
        </div>
    </article>


    <!-- GRAFIK KEPARAHAN -->
    <article class="panel severity-panel">
        <div class="panel-heading">
            <div>
                <div class="panel-title-icon yellow-icon">◉</div>

                <div>
                    <h3>Tingkat Keparahan</h3>
                    <p>Distribusi kasus berdasarkan tingkat keparahan</p>
                </div>
            </div>
        </div>

        <div class="severity-content">
            <div class="severity-chart">
                <canvas id="severityChart"></canvas>

                <div class="donut-center">
                    <strong><?= number_format($totalCases) ?></strong>
                    <span>Kasus aktual</span>
                </div>
            </div>

            <div class="severity-legend">
                <div>
                    <i class="legend-dot light-green-dot"></i>
                    <span>Ringan</span>
                    <strong><?= $severityData['Ringan'] ?></strong>
                </div>

                <div>
                    <i class="legend-dot yellow-dot"></i>
                    <span>Sedang</span>
                    <strong><?= $severityData['Sedang'] ?></strong>
                </div>

                <div>
                    <i class="legend-dot red-dot"></i>
                    <span>Berat</span>
                    <strong><?= $severityData['Berat'] ?></strong>
                </div>
            </div>
        </div>
    </article>

</section>


<!-- ANALISIS SEKTOR DAN INSIGHT -->
<section class="lower-grid">

    <article class="panel sector-panel">
        <div class="panel-heading">
            <div>
                <div class="panel-title-icon green-icon">▥</div>

                <div>
                    <h3>Kasus Berdasarkan Sektor</h3>
                    <p>Perbandingan jumlah kasus per sektor pekerjaan</p>
                </div>
            </div>

            <a href="?page=analisis-risiko" class="mini-link">
                Detail →
            </a>
        </div>

        <div class="chart-container sector-chart">
            <canvas id="sectorChart"></canvas>
        </div>
    </article>


    <article class="panel insight-panel">
        <div class="insight-topline">
            <span class="insight-bulb">✦</span>
            <span>INSIGHT OF THE DAY</span>
        </div>

        <h3><?= htmlspecialchars($insightTitle) ?></h3>

        <p><?= htmlspecialchars($insightDescription) ?></p>

        <div class="insight-bottom">
            <span>Analisis berbasis data</span>

            <a href="?page=analisis-risiko">
                Lihat analisis →
            </a>
        </div>
    </article>

</section>


<!-- AKTIVITAS TERBARU -->
<section class="panel recent-panel">
    <div class="panel-heading">
        <div>
            <div class="panel-title-icon blue-icon">▤</div>

            <div>
                <h3>Aktivitas Data Terbaru</h3>
                <p>Catatan kecelakaan kerja yang terakhir dimasukkan</p>
            </div>
        </div>

        <a href="?page=data-kecelakaan" class="mini-link">
            Lihat semua →
        </a>
    </div>


    <?php if (!empty($latestCases)): ?>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>TANGGAL</th>
                        <th>JENIS KECELAKAAN</th>
                        <th>SEKTOR</th>
                        <th>WILAYAH</th>
                        <th>KEPARAHAN</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($latestCases as $case): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars($case['accident_date']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($case['accident_type']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($case['sector_name']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($case['region_name']) ?>
                            </td>

                            <td>
                                <span class="severity-badge <?= strtolower($case['severity']) ?>">
                                    <?= htmlspecialchars($case['severity']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php else: ?>

        <div class="table-empty">
            <span>▤</span>
            <strong>Belum ada aktivitas data</strong>
            <p>
                Data kecelakaan yang dimasukkan akan muncul di bagian ini.
            </p>
        </div>

    <?php endif; ?>

</section>


<!-- DATA UNTUK CHART.JS -->
<script>
const monthLabels = <?= json_encode($months) ?>;
const monthlyCases = <?= json_encode($monthlyCases) ?>;
const monthlySevere = <?= json_encode($monthlySevere) ?>;

const sectorLabels = <?= json_encode(
    $sectorNames,
    JSON_UNESCAPED_UNICODE
) ?>;

const sectorData = <?= json_encode($sectorTotals) ?>;

const severityValues = <?= json_encode($severityValues) ?>;
</script>
