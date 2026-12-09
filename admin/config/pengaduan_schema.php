<?php
/**
 * Memastikan tabel dan kolom yang dibutuhkan untuk Layanan Pengaduan & Guru BK tersedia.
 */
function ensurePengaduanTables($koneksi) {
    static $initialized = false;
    if ($initialized) {
        return;
    }

    // 1. Pastikan kolom role & no_wa ada di tabel users agar Guru BK bisa login lewat web
    $cekRole = mysqli_query($koneksi, "SHOW COLUMNS FROM users LIKE 'role'");
    if ($cekRole && mysqli_num_rows($cekRole) === 0) {
        mysqli_query($koneksi, "ALTER TABLE users ADD COLUMN role VARCHAR(50) NOT NULL DEFAULT 'Administrator' AFTER email");
    }

    $cekWa = mysqli_query($koneksi, "SHOW COLUMNS FROM users LIKE 'no_wa'");
    if ($cekWa && mysqli_num_rows($cekWa) === 0) {
        mysqli_query($koneksi, "ALTER TABLE users ADD COLUMN no_wa VARCHAR(30) DEFAULT NULL AFTER role");
    }

    // 2. Tabel Daftar Guru BK (untuk akses Web & WhatsApp)
    $sqlGuruBk = "CREATE TABLE IF NOT EXISTS guru_bk (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT DEFAULT NULL,
        nama VARCHAR(120) NOT NULL,
        nip VARCHAR(60) DEFAULT NULL,
        jabatan VARCHAR(120) NOT NULL DEFAULT 'Guru Bimbingan Konseling (BK)',
        no_wa VARCHAR(30) NOT NULL,
        jam_layanan VARCHAR(150) NOT NULL DEFAULT 'Senin - Jumat, 07.30 - 15.00 WIB',
        aktif TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    mysqli_query($koneksi, $sqlGuruBk);

    // Seed data awal kontak BK sekolah jika tabel guru_bk masih kosong
    $cekBk = mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM guru_bk");
    if ($cekBk && ($rBk = mysqli_fetch_assoc($cekBk)) && (int)$rBk['jml'] === 0) {
        mysqli_query(
            $koneksi,
            "INSERT INTO guru_bk (nama, jabatan, no_wa, jam_layanan, aktif)
             VALUES ('Tim Layanan Bimbingan Konseling (BK)', 'Koordinator Layanan BK SMAN 8 Banda Aceh', '6287883891042', 'Senin - Jumat, 07.30 - 15.00 WIB', 1)"
        );
    }

    // 3. Tabel Layanan Pengaduan
    $sqlPengaduan = "CREATE TABLE IF NOT EXISTS pengaduan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nomor_tiket VARCHAR(30) NOT NULL UNIQUE,
        is_anonim TINYINT(1) NOT NULL DEFAULT 0,
        nama_pelapor VARCHAR(100) NOT NULL,
        email_pelapor VARCHAR(120) DEFAULT NULL,
        no_wa_pelapor VARCHAR(30) DEFAULT NULL,
        peran_pelapor VARCHAR(50) NOT NULL DEFAULT 'Siswa',
        kelas VARCHAR(40) DEFAULT NULL,
        kategori VARCHAR(80) NOT NULL DEFAULT 'Konseling Pribadi / Sosial',
        urgensi ENUM('Normal', 'Penting', 'Darurat') NOT NULL DEFAULT 'Normal',
        tujuan ENUM('Guru BK', 'Admin Sekolah', 'Guru BK & Admin') NOT NULL DEFAULT 'Guru BK & Admin',
        guru_bk_id INT DEFAULT NULL,
        judul VARCHAR(200) NOT NULL,
        isi_pengaduan TEXT NOT NULL,
        lampiran VARCHAR(255) DEFAULT NULL,
        jalur VARCHAR(20) NOT NULL DEFAULT 'Web',
        status ENUM('Baru', 'Ditangani BK', 'Dalam Proses', 'Selesai') NOT NULL DEFAULT 'Baru',
        tanggapan TEXT DEFAULT NULL,
        catatan_internal_bk TEXT DEFAULT NULL,
        ditanggapi_oleh_id INT DEFAULT NULL,
        ditanggapi_oleh_nama VARCHAR(100) DEFAULT NULL,
        ditanggapi_oleh_role VARCHAR(50) DEFAULT NULL,
        ditanggapi_pada DATETIME DEFAULT NULL,
        email_terkirim TINYINT(1) NOT NULL DEFAULT 0,
        email_log TEXT DEFAULT NULL,
        wa_notif_terkirim TINYINT(1) NOT NULL DEFAULT 0,
        wa_notif_log TEXT DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    mysqli_query($koneksi, $sqlPengaduan);

    // 4. Tabel Pengaturan WhatsApp Gateway (Opsional untuk notifikasi otomatis ke WA Guru BK)
    $sqlWaSetting = "CREATE TABLE IF NOT EXISTS pengaturan_wa (
        id INT PRIMARY KEY DEFAULT 1,
        gateway_aktif TINYINT(1) NOT NULL DEFAULT 0,
        provider VARCHAR(50) NOT NULL DEFAULT 'fonnte',
        api_url VARCHAR(255) NOT NULL DEFAULT 'https://api.fonnte.com/send',
        api_token VARCHAR(255) NOT NULL DEFAULT '',
        target_default VARCHAR(60) NOT NULL DEFAULT '6287883891042',
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    mysqli_query($koneksi, $sqlWaSetting);

    $cekWaDefault = mysqli_query($koneksi, "SELECT id FROM pengaturan_wa WHERE id = 1");
    if ($cekWaDefault && mysqli_num_rows($cekWaDefault) === 0) {
        mysqli_query(
            $koneksi,
            "INSERT INTO pengaturan_wa (id, gateway_aktif, provider, api_url, api_token, target_default)
             VALUES (1, 0, 'fonnte', 'https://api.fonnte.com/send', '', '6287883891042')"
        );
    }

    $initialized = true;
}

/**
 * Menghasilkan nomor tiket pengaduan unik dengan format PGD-YYYYMMDD-XXXX
 */
function generateTiketPengaduan($koneksi) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $datePart = date('Ymd');

    for ($attempt = 0; $attempt < 15; $attempt++) {
        $rand = '';
        for ($i = 0; $i < 4; $i++) {
            $rand .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $tiket = "PGD-{$datePart}-{$rand}";

        $stmt = mysqli_prepare($koneksi, "SELECT id FROM pengaduan WHERE nomor_tiket = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $tiket);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $exists = ($res && mysqli_num_rows($res) > 0);
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $tiket;
        }
    }

    return "PGD-{$datePart}-" . strtoupper(substr(uniqid(), -5));
}
?>
