<?php
require_once __DIR__ . '/../includes/reporting.php';

$definitions = report_definitions();
$reportKey = (string) ($_GET['report'] ?? 'accidents');

if (!isset($definitions[$reportKey])) {
    $reportKey = 'accidents';
}

[$rows, $filters, $definition] = report_rows($pdo, $reportKey, $_GET);
$categoryOptions = report_category_options($pdo, $reportKey);
$totalRows = count($rows);
$pageSize = 25;
$totalPages = max(1, (int) ceil($totalRows / $pageSize));
$currentPage = min(max(1, (int) ($_GET['p'] ?? 1)), $totalPages);
$visibleRows = array_slice($rows, ($currentPage - 1) * $pageSize, $pageSize);

$exportQuery = http_build_query([
    'page' => 'reports',
    'report' => $reportKey,
    'from' => $filters['from'],
    'to' => $filters['to'],
    'category' => $filters['category'],
]);
?>

<section class="welcome-row">
    <div>
        <div class="eyebrow"><span></span> REPORTS</div>
        <h1>Laporan K3</h1>
        <p>Susun laporan dari data tersimpan. Filter yang dipilih ikut diterapkan pada file ekspor.</p>
    </div>
</section>

<section class="panel filter-panel">
    <form method="get" class="filter-form report-filter">
        <input type="hidden" name="page" value="reports">

        <label>
            Laporan
            <select name="report">
                <?php foreach ($definitions as $key => $item): ?>
                    <option value="<?= e($key) ?>" <?= $reportKey === $key ? 'selected' : '' ?>>
                        <?= e($item['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Dari tanggal
            <input type="date" name="from" value="<?= e($filters['from']) ?>">
        </label>

        <label>
            Sampai tanggal
            <input type="date" name="to" value="<?= e($filters['to']) ?>">
        </label>

        <label>
            <?= e($definition['category_title'] ?? 'Kategori') ?>
            <select name="category">
                <option value="">Semua kategori</option>
                <?php foreach ($categoryOptions as $option): ?>
                    <option value="<?= e($option) ?>" <?= $filters['category'] === $option ? 'selected' : '' ?>>
                        <?= e($option) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <div class="filter-actions">
            <button class="button-primary" type="submit">Tampilkan</button>
            <a class="button-secondary" href="?page=reports&amp;report=<?= e($reportKey) ?>">Reset</a>
        </div>
    </form>
</section>

<section class="risk-summary-grid report-summary">
    <article class="risk-summary-card stat-green">
        <span>Baris sesuai filter</span>
        <strong><?= number_format($totalRows) ?></strong>
        <small><?= e($definition['title']) ?></small>
    </article>

    <article class="risk-summary-card risk-low">
        <span>Rentang tanggal</span>
        <strong class="report-range">
            <?= e($filters['from'] ?: 'Semua') ?> – <?= e($filters['to'] ?: 'Semua') ?>
        </strong>
        <small><?= $filters['category'] !== '' ? e($filters['category']) : 'Semua kategori' ?></small>
    </article>
</section>

<section class="panel recent-panel">
    <div class="panel-heading">
        <div>
            <div class="panel-title-icon green-icon">▤</div>
            <div>
                <h3><?= e($definition['title']) ?></h3>
                <p>
                    <?php if ($totalRows > 0): ?>
                        <?= number_format(($currentPage - 1) * $pageSize + 1) ?>–<?= number_format(min($currentPage * $pageSize, $totalRows)) ?>
                        dari <?= number_format($totalRows) ?>
                    <?php else: ?>
                        Tidak ada data sesuai filter
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <div class="report-export-actions">
            <a class="button-secondary" href="report-export.php?<?= e($exportQuery) ?>&amp;format=csv">CSV</a>
            <a class="button-secondary" href="report-export.php?<?= e($exportQuery) ?>&amp;format=xlsx">Excel (.xlsx)</a>
            <a class="button-primary" href="report-export.php?<?= e($exportQuery) ?>&amp;format=pdf">PDF</a>
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table report-table">
            <thead>
                <tr>
                    <?php if ($visibleRows): ?>
                        <?php foreach (array_keys($visibleRows[0]) as $heading): ?>
                            <th><?= e($heading) ?></th>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($visibleRows as $row): ?>
                    <tr>
                        <?php foreach ($row as $value): ?>
                            <td><?= nl2br(e($value ?? '—')) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$visibleRows): ?>
                    <tr>
                        <td colspan="9">
                            <div class="table-empty">
                                <strong>Belum ada data untuk laporan ini</strong>
                                <p>Ubah filter atau tambahkan data pada modul terkait.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Halaman laporan">
            <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
                <?php
                $query = http_build_query([
                    'page' => 'reports',
                    'report' => $reportKey,
                    'from' => $filters['from'],
                    'to' => $filters['to'],
                    'category' => $filters['category'],
                    'p' => $pageNumber,
                ]);
                ?>
                <a class="<?= $pageNumber === $currentPage ? 'active' : '' ?>" href="?<?= e($query) ?>">
                    <?= $pageNumber ?>
                </a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>
