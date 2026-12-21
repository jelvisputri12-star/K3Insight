# K3 Insight

[English](README.md) | **Bahasa Indonesia**

K3 Insight adalah prototipe **Enterprise Safety Management System (ESMS)** untuk mencatat dan memantau aktivitas keselamatan kerja. Aplikasi mencakup data kecelakaan, analisis, penilaian risiko, investigasi, inspeksi, tindakan CAPA, pelatihan, dan laporan.

> **Transparansi data:** 30 catatan kecelakaan pada database pengembangan adalah data simulasi untuk keperluan prototipe, bukan data resmi perusahaan atau BPJS. Catatan tersebut tidak otomatis dimasukkan oleh migration.

## Fitur

- Dashboard dengan ringkasan dan grafik kecelakaan berbasis database.
- CRUD kecelakaan dengan pencarian, filter, validasi, dan audit log.
- Analisis kecelakaan berdasarkan periode, keparahan, sektor, dan wilayah.
- Risk assessment dengan formula `Likelihood × Impact` dan matriks risiko 5×5.
- Investigasi insiden, analisis 5 Why, dan pencatatan penyebab.
- CAPA dengan prioritas, tenggat, progres, riwayat status, dan tautan ke investigasi, risk assessment, atau temuan inspeksi.
- Jadwal inspeksi, checklist yang dapat digunakan ulang, dan temuan aman/tidak aman.
- Jadwal pelatihan, peserta, kehadiran, penyelesaian, dan riwayat pembaruan peserta.
- Laporan dengan filter tanggal/kategori dan ekspor PDF, Excel `.xlsx`, serta CSV.
- Tren kecelakaan aktual. Baseline prediksi rata-rata bergerak 3 bulan hanya ditampilkan setelah tersedia minimal 24 bulan kalender yang lengkap dan 30 kasus pada periode lengkap.
- Autentikasi dan role Administrator, HSE Manager, HSE Officer, serta Viewer. Pendaftaran publik membuat akun Viewer yang menunggu persetujuan Administrator.

## Teknologi

- PHP Native dan PDO
- MySQL/MariaDB
- HTML5, CSS3, JavaScript
- Chart.js melalui CDN
- XAMPP untuk pengembangan lokal

Ekspor `.xlsx` memerlukan ekstensi PHP `ZipArchive`. Grafik memerlukan koneksi internet untuk memuat Chart.js dari CDN.

## Pratinjau aplikasi

Tangkapan layar berikut berasal dari aplikasi dan database pengembangan. Angka serta catatan kecelakaan yang terlihat merupakan data simulasi.

![Dashboard K3 Insight](docs/screenshots/dashboard.png)

![Halaman laporan K3 Insight](docs/screenshots/reports.png)

## Persyaratan

- XAMPP dengan Apache, MySQL/MariaDB, dan PHP 8.0+ yang mendukung `PDO MySQL`, `mbstring`, serta `ZipArchive`.
- Browser modern.
- Koneksi internet untuk memuat Chart.js dari CDN.

## Instalasi lokal dengan XAMPP

1. Salin atau clone proyek ke `C:\xampp\htdocs\K3Insight`.
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buka phpMyAdmin di `http://localhost/phpmyadmin` dan buat database bernama `k3_insight_db` dengan charset `utf8mb4`.
4. Impor setiap migration dari tab **Import**, satu per satu mengikuti urutan pada bagian berikut. Jangan lewati migration `000_core_schema.sql` pada instalasi database baru.
5. Periksa `config/database.php`. Nilai bawaan untuk XAMPP lokal adalah host `localhost`, database `k3_insight_db`, username `root`, dan password kosong. Sesuaikan dengan konfigurasi mesin Anda. Jangan gunakan password kosong pada server publik.
6. Buka `http://localhost/K3Insight/`. Pada instalasi pertama, aplikasi mengarahkan ke halaman setup Administrator. Buat username dan kata sandi Administrator.
7. Setelah masuk, buat data melalui modul aplikasi. Akun yang mendaftar melalui halaman Daftar berstatus menunggu persetujuan sampai diaktifkan Administrator.

## Urutan migration

Jalankan satu per satu sesuai nomor:

| File | Isi |
| --- | --- |
| `database/migrations/000_core_schema.sql` | Tabel sektor, wilayah, kecelakaan, rekomendasi serta data referensi sektor/wilayah |
| `database/migrations/001_phase1_security.sql` | Role, pengguna, dan audit log |
| `database/migrations/002_risk_assessments.sql` | Risk assessment |
| `database/migrations/003_incident_management.sql` | Investigasi, 5 Why, CAPA, dan riwayat CAPA |
| `database/migrations/004_capa_risk_assessment_link.sql` | Relasi CAPA ke risk assessment |
| `database/migrations/005_safety_monitoring.sql` | Inspeksi, checklist, temuan, pelatihan, peserta, dan riwayat peserta |
| `database/migrations/006_capa_inspection_link.sql` | Relasi CAPA ke temuan inspeksi |
| `database/migrations/007_auth_rate_limits.sql` | Penyimpanan ringkas untuk pembatasan percobaan login dan pendaftaran |

> Migration menyiapkan skema dan data referensi sektor/wilayah. Migration tidak mengisi kecelakaan simulasi atau data karyawan.

## Peta modul

```mermaid
flowchart LR
    D[Dashboard dan analisis] --> A[Data kecelakaan]
    A --> I[Investigasi]
    A --> R[Risk assessment dan matriks]
    C[Checklist] --> S[Inspeksi K3]
    S --> F[Temuan inspeksi]
    I --> P[CAPA]
    R --> P
    F --> P
    T[Pelatihan dan peserta] --> L[Laporan]
    P --> L
    S --> L
    A --> L
    L --> X[PDF / Excel / CSV]
```

Antarmuka memakai sidebar hijau-putih dengan aksen kuning, kartu ringkasan, tabel, filter, dan grafik. Dashboard dan laporan menampilkan data sesuai isi database.

## Struktur proyek

```text
K3Insight/
├── assets/                 # CSS dan JavaScript/Chart.js
├── config/                 # Koneksi PDO, autentikasi, konfigurasi risiko
├── database/migrations/    # Migration SQL bernomor
├── includes/               # Layout bersama dan query laporan
├── pages/                  # Halaman modul aplikasi
├── index.php               # Router dan autentikasi aplikasi
├── login.php
├── register.php
├── report-export.php       # Endpoint PDF, XLSX, CSV
└── setup.php               # Setup Administrator pertama
```

## Pemeriksaan manual

Belum ada test suite otomatis. Untuk pemeriksaan dasar setelah instalasi:

1. Masuk sebagai Administrator dan buat satu catatan kecelakaan.
2. Coba pencarian/filter, buka detail, edit, lalu hapus catatan uji.
3. Buat risk assessment dan periksa skor serta kategorinya pada matriks.
4. Buat inspeksi, tambahkan temuan tidak aman, lalu buat CAPA dari temuan tersebut.
5. Buat jadwal pelatihan dan uji pencatatan kehadiran peserta.
6. Uji filter laporan dan buka hasil PDF, `.xlsx`, dan CSV.
7. Daftarkan akun uji, setujui sebagai Administrator, lalu pastikan Viewer tidak dapat mengubah data.

Gunakan data uji yang tidak berisi informasi pribadi nyata. Hapus kembali data uji setelah pemeriksaan.

## Catatan pengembangan

- Batas kategori risiko dikonfigurasi terpusat di `config/risk.php`.
- Akun Administrator awal hanya dapat dibuat ketika tabel pengguna masih kosong.
- Pendaftaran publik tidak langsung memberi akses; Administrator harus mengaktifkan akun.
- Prediksi sengaja tidak ditampilkan jika riwayat data belum mencukupi. Hasil baseline bukan kepastian kejadian.
- Untuk penggunaan di luar localhost, siapkan kredensial database yang aman, HTTPS, backup/pemulihan database, dan pembatasan akses server.
