
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($currentTitle) ?> | K3 Insight</title>

    <link rel="stylesheet" href="assets/css/style.css?v=<?= (int)filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

<a class="skip-link" href="#main-content">Lewati ke konten utama</a>

<div class="app-layout">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-icon">K3</div>
            <div>
                <h2>K3 Insight</h2>
                <span>Workplace Safety Analytics</span>
            </div>
        </div>
