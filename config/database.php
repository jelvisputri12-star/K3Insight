
<?php
$host = 'localhost';
$dbname = 'k3_insight_db';
$username = 'root';
$password = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    error_log('K3 Insight database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die('Koneksi database gagal. Periksa layanan database dan konfigurasi aplikasi.');
}
