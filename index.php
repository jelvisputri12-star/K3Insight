
<?php
// Page controllers may redirect after processing a POST. Buffer the shared shell
// so those redirects are sent before the response body reaches the browser.
ob_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/app.php';

if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    header('Location: setup.php');
    exit;
}
require_auth();

$allowedPages = [
    'dashboard',
    'analisis-risiko',
    'data-kecelakaan',
    'users',
    'risk-assessment',
    'risk-matrix',
    'investigations',
    'capa', 'inspections', 'checklists', 'trainings', 'reports', 'trend-forecast'
];

$page = $_GET['page'] ?? 'dashboard';

if (!in_array($page, $allowedPages, true)) {
    $page = 'dashboard';
}

$pageTitles = [
    'dashboard' => 'Dashboard',
    'analisis-risiko' => 'Analisis Risiko',
    'data-kecelakaan' => 'Data Kecelakaan',
    'users' => 'Manajemen Pengguna',
    'risk-assessment' => 'Risk Assessment',
    'risk-matrix' => 'Risk Matrix',
    'investigations' => 'Investigasi Kecelakaan',
    'capa' => 'Corrective & Preventive Action',
    'inspections' => 'Inspeksi K3', 'checklists' => 'Checklist Inspeksi', 'trainings' => 'Pelatihan K3', 'reports' => 'Laporan', 'trend-forecast' => 'Tren & Prediksi'
];

$currentTitle = $pageTitles[$page];

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<main class="main-content" id="main-content" tabindex="-1">
    <?php
    $pageFile = __DIR__ . '/pages/' . $page . '.php';

    if (file_exists($pageFile)) {
        require $pageFile;
    } else {
        echo '<div class="empty-state">Halaman belum tersedia.</div>';
    }
    ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
