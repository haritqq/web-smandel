<?php
/**
 * Memastikan tabel masukan_saran dan pengaturan_email tersedia di database.
 */
function ensureMasukanSaranTables($koneksi) {
    static $initialized = false;
    if ($initialized) {
        return;
    }

    $sqlMasukan = "CREATE TABLE IF NOT EXISTS masukan_saran (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nomor_tiket VARCHAR(30) NOT NULL UNIQUE,
        nama VARCHAR(100) NOT NULL,
        email VARCHAR(120) NOT NULL,
        no_hp VARCHAR(30) DEFAULT NULL,
        peran VARCHAR(50) DEFAULT 'Masyarakat Umum',
        kategori VARCHAR(50) NOT NULL DEFAULT 'Saran',
        subjek VARCHAR(200) NOT NULL,
        pesan TEXT NOT NULL,
        status ENUM('Menunggu', 'Diproses', 'Dibalas', 'Selesai') NOT NULL DEFAULT 'Menunggu',
        balasan_admin TEXT DEFAULT NULL,
        dibalas_oleh INT DEFAULT NULL,
        nama_admin_pembalas VARCHAR(100) DEFAULT NULL,
        dibalas_pada DATETIME DEFAULT NULL,
        email_terkirim TINYINT(1) NOT NULL DEFAULT 0,
        email_terkirim_pada DATETIME DEFAULT NULL,
        email_log TEXT DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    mysqli_query($koneksi, $sqlMasukan);

    $sqlEmail = "CREATE TABLE IF NOT EXISTS pengaturan_email (
        id INT PRIMARY KEY DEFAULT 1,
        metode ENUM('smtp', 'mail') NOT NULL DEFAULT 'smtp',
        smtp_host VARCHAR(150) NOT NULL DEFAULT 'smtp.gmail.com',
        smtp_port INT NOT NULL DEFAULT 587,
        smtp_enkripsi ENUM('tls', 'ssl', 'none') NOT NULL DEFAULT 'tls',
        smtp_username VARCHAR(150) NOT NULL DEFAULT '',
        smtp_password VARCHAR(255) NOT NULL DEFAULT '',
        from_email VARCHAR(150) NOT NULL DEFAULT 'sman8bandaaceh01@gmail.com',
        from_name VARCHAR(150) NOT NULL DEFAULT 'SMA Negeri 8 Banda Aceh',
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    mysqli_query($koneksi, $sqlEmail);

    $cekDefault = mysqli_query($koneksi, "SELECT id FROM pengaturan_email WHERE id = 1");
    if ($cekDefault && mysqli_num_rows($cekDefault) === 0) {
        mysqli_query($koneksi, "INSERT INTO pengaturan_email (id, metode, smtp_host, smtp_port, smtp_enkripsi, from_email, from_name) VALUES (1, 'smtp', 'smtp.gmail.com', 587, 'tls', 'sman8bandaaceh01@gmail.com', 'SMA Negeri 8 Banda Aceh')");
    }

    $initialized = true;
}

/**
 * Menghasilkan nomor tiket unik dengan format MSN-YYYYMMDD-XXXX
 */
function generateNomorTiket($koneksi) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $datePart = date('Ymd');

    for ($attempt = 0; $attempt < 15; $attempt++) {
        $rand = '';
        for ($i = 0; $i < 4; $i++) {
            $rand .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $tiket = "MSN-{$datePart}-{$rand}";

        $stmt = mysqli_prepare($koneksi, "SELECT id FROM masukan_saran WHERE nomor_tiket = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $tiket);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $exists = ($res && mysqli_num_rows($res) > 0);
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $tiket;
        }
    }

    return "MSN-{$datePart}-" . strtoupper(substr(uniqid(), -5));
}
?>
