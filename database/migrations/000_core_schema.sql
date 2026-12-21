-- Bootstrap the original K3 Insight tables for a clean local installation.
-- No accident records are seeded. Add real or clearly identified demo entries through the application.
CREATE TABLE IF NOT EXISTS sectors (
    id INT NOT NULL AUTO_INCREMENT,
    sector_name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS regions (
    id INT NOT NULL AUTO_INCREMENT,
    region_name VARCHAR(100) NOT NULL,
    province VARCHAR(100) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS accident_records (
    id INT NOT NULL AUTO_INCREMENT,
    accident_date DATE NOT NULL,
    sector_id INT NOT NULL,
    region_id INT NOT NULL,
    accident_type VARCHAR(150) NOT NULL,
    severity ENUM('Ringan','Sedang','Berat') NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY sector_id (sector_id),
    KEY region_id (region_id),
    CONSTRAINT fk_core_accident_sector FOREIGN KEY (sector_id) REFERENCES sectors (id),
    CONSTRAINT fk_core_accident_region FOREIGN KEY (region_id) REFERENCES regions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS recommendations (
    id INT NOT NULL AUTO_INCREMENT,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('Rendah','Sedang','Tinggi') DEFAULT 'Sedang',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO sectors (id, sector_name, description) VALUES
(1, 'Konstruksi', 'Pekerjaan pembangunan gedung dan infrastruktur'),
(2, 'Manufaktur', 'Kegiatan produksi dan pengolahan barang'),
(3, 'Transportasi dan Pergudangan', 'Kegiatan transportasi dan penyimpanan barang'),
(4, 'Pertanian', 'Kegiatan pertanian dan perkebunan'),
(5, 'Pertambangan', 'Kegiatan eksplorasi dan pengolahan hasil tambang'),
(6, 'Perdagangan', 'Kegiatan perdagangan dan distribusi');

INSERT IGNORE INTO regions (id, region_name, province) VALUES
(1, 'Surabaya', 'Jawa Timur'),
(2, 'Malang', 'Jawa Timur'),
(3, 'Sidoarjo', 'Jawa Timur'),
(4, 'Gresik', 'Jawa Timur'),
(5, 'Bandung', 'Jawa Barat'),
(6, 'Bekasi', 'Jawa Barat'),
(7, 'Jakarta Selatan', 'DKI Jakarta'),
(8, 'Semarang', 'Jawa Tengah'),
(9, 'Yogyakarta', 'DI Yogyakarta'),
(10, 'Makassar', 'Sulawesi Selatan');
