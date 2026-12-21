<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';
require_auth();
require_once __DIR__ . '/includes/reporting.php';

$reportKey = (string) ($_GET['report'] ?? 'accidents');
$format = (string) ($_GET['format'] ?? 'csv');

if (!isset(report_definitions()[$reportKey]) || !in_array($format, ['csv', 'xlsx', 'pdf'], true)) {
    http_response_code(400);
    exit('Permintaan ekspor tidak valid.');
}

[$rows, $filters, $definition] = report_rows($pdo, $reportKey, $_GET);
$filename = 'k3-insight-' . $reportKey . '-' . date('Ymd-His');
$simulated = (bool) ($definition['simulated'] ?? false);

if ($format === 'xlsx') {
    $xlsx = report_xlsx($rows, $definition['title'], $filters, $simulated);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Content-Length: ' . strlen($xlsx));
    header('X-Content-Type-Options: nosniff');
    echo $xlsx;
    exit;
}

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    header('X-Content-Type-Options: nosniff');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Laporan' => $definition['title']]);
    fputcsv($output, [
        'Dari tanggal', $filters['from'] ?: 'Semua',
        'Sampai tanggal', $filters['to'] ?: 'Semua',
        'Kategori', $filters['category'] ?: 'Semua',
    ]);

    if ($simulated) {
        fputcsv($output, ['Catatan', 'Data simulasi untuk keperluan prototipe']);
    }

    if ($rows) {
        fputcsv($output, array_keys($rows[0]));

        foreach ($rows as $row) {
            $values = array_map(static function ($value) {
                $value = (string) ($value ?? '');

                return preg_match('/^[\t\r ]*[=+@-]/', $value) ? "'" . $value : $value;
            }, array_values($row));

            fputcsv($output, $values);
        }
    } else {
        fputcsv($output, ['Tidak ada data untuk filter ini']);
    }

    fclose($output);
    exit;
}

$pdf = report_pdf($rows, $definition['title'], $filters, $simulated);
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
header('Content-Length: ' . strlen($pdf));
header('X-Content-Type-Options: nosniff');
echo $pdf;
