<?php
/**
 * Database Auto-Migrator (Non-Destructive)
 *
 * File ini memastikan database dan seluruh tabel/kolom yang dibutuhkan aplikasi
 * tersedia saat proses deploy (baik melalui Git/GitHub maupun upload manual),
 * TANPA menghapus, menimpa, atau mengubah data yang sudah ada di production.
 *
 * Cara pakai:
 * 1. Otomatis dipanggil oleh admin/config/koneksi.php (ringan karena memakai versi skema).
 * 2. Dapat juga dijalankan langsung via CLI: php admin/config/database_migrator.php
 */

if (!defined('DB_SCHEMA_VERSION')) {
    define('DB_SCHEMA_VERSION', '2026.12.09.1');
}

/**
 * Membuka koneksi MySQL dan membuat database jika belum ada (aman untuk production).
 */
function connectAndEnsureDatabase($host, $user, $pass, $db) {
    mysqli_report(MYSQLI_REPORT_OFF);

    $koneksi = @mysqli_connect($host, $user, $pass, $db);
    if ($koneksi) {
        @mysqli_set_charset($koneksi, 'utf8mb4');
        return $koneksi;
    }

    $errNo = mysqli_connect_errno();
    // 1049 = Unknown database -> coba buat database jika user MySQL memiliki hak akses
    if ($errNo === 1049) {
        $serverConn = @mysqli_connect($host, $user, $pass);
        if ($serverConn) {
            $dbSafe = str_replace('`', '', $db);
            $created = @mysqli_query(
                $serverConn,
                "CREATE DATABASE IF NOT EXISTS `{$dbSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
            );
            if ($created && @mysqli_select_db($serverConn, $db)) {
                @mysqli_set_charset($serverConn, 'utf8mb4');
                return $serverConn;
            }
            @mysqli_close($serverConn);
        }
    }

    return false;
}

/**
 * Menambahkan kolom ke tabel yang sudah ada hanya jika kolom tersebut belum ada.
 * Tidak pernah menghapus atau mengubah kolom/data yang sudah ada.
 */
function ensureColumnIfMissing($koneksi, $table, $column, $definitionSql, &$logs = []) {
    $tableSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $colEscaped = mysqli_real_escape_string($koneksi, $column);

    $cekTable = @mysqli_query($koneksi, "SHOW TABLES LIKE '{$tableSafe}'");
    if (!$cekTable || mysqli_num_rows($cekTable) === 0) {
        return;
    }

    $cekCol = @mysqli_query($koneksi, "SHOW COLUMNS FROM `{$tableSafe}` LIKE '{$colEscaped}'");
    if ($cekCol && mysqli_num_rows($cekCol) === 0) {
        $ok = @mysqli_query($koneksi, "ALTER TABLE `{$tableSafe}` ADD COLUMN `{$column}` {$definitionSql}");
        $logs[] = ($ok ? '[ADD COL OK] ' : '[ADD COL ERR] ') . "{$tableSafe}.{$column}";
    }
}

/**
 * Membuat seluruh tabel jika belum ada, menambah kolom baru jika hilang,
 * dan mengisi data awal HANYA jika tabel masih benar-benar kosong.
 */
function runDatabaseMigration($koneksi) {
    $logs = [];

    // 0. Tabel pelacak versi skema (untuk efisiensi pada request berikutnya)
    $queries = [
        '_schema_migrations' => "CREATE TABLE IF NOT EXISTS `_schema_migrations` (
            `version` VARCHAR(64) NOT NULL,
            `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`version`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 1. Users (Admin & Guru BK)
        'users' => "CREATE TABLE IF NOT EXISTS `users` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `username` VARCHAR(50) NOT NULL,
            `password` VARCHAR(255) NOT NULL,
            `nama_lengkap` VARCHAR(100) NOT NULL,
            `email` VARCHAR(100) DEFAULT NULL,
            `role` VARCHAR(50) NOT NULL DEFAULT 'Administrator',
            `no_wa` VARCHAR(30) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `username` (`username`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 2. Tahun Ajaran
        'tahun_ajaran' => "CREATE TABLE IF NOT EXISTS `tahun_ajaran` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `tahun` VARCHAR(10) NOT NULL,
            `semester` ENUM('Ganjil','Genap') NOT NULL,
            `is_aktif` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 3. Posts (Berita & Pengumuman)
        'posts' => "CREATE TABLE IF NOT EXISTS `posts` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `judul` VARCHAR(255) NOT NULL,
            `slug` VARCHAR(255) NOT NULL,
            `kategori` ENUM('Berita','Pengumuman') NOT NULL DEFAULT 'Berita',
            `konten` TEXT NOT NULL,
            `media` VARCHAR(255) DEFAULT NULL,
            `user_id` INT(11) NOT NULL,
            `status` ENUM('Diterbitkan','Draf') NOT NULL DEFAULT 'Diterbitkan',
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `jumlah_like` INT(11) DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `slug` (`slug`),
            KEY `user_id` (`user_id`),
            CONSTRAINT `posts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 4. Post Media
        'post_media' => "CREATE TABLE IF NOT EXISTS `post_media` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `post_id` INT(11) NOT NULL,
            `tipe` ENUM('file','link') NOT NULL DEFAULT 'file',
            `jenis` ENUM('gambar','video','suara') NOT NULL DEFAULT 'gambar',
            `url_atau_file` TEXT NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `post_id` (`post_id`),
            CONSTRAINT `post_media_ibfk_1` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 5. Post Comments
        'post_comments' => "CREATE TABLE IF NOT EXISTS `post_comments` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `post_id` INT(11) NOT NULL,
            `nama` VARCHAR(100) NOT NULL,
            `email` VARCHAR(100) NOT NULL,
            `komentar` TEXT NOT NULL,
            `status` ENUM('Pending','Disetujui','Ditolak') DEFAULT 'Disetujui',
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `post_id` (`post_id`),
            CONSTRAINT `post_comments_ibfk_1` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 6. Guru & Tendik
        'guru_tendik' => "CREATE TABLE IF NOT EXISTS `guru_tendik` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `nama` VARCHAR(150) NOT NULL,
            `jabatan` VARCHAR(100) NOT NULL,
            `mapel` VARCHAR(100) NOT NULL,
            `nip` VARCHAR(50) NOT NULL,
            `foto` VARCHAR(255) NOT NULL DEFAULT 'assets/img/default.jpg',
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 7. Ekstrakurikuler
        'ekstrakurikuler' => "CREATE TABLE IF NOT EXISTS `ekstrakurikuler` (
            `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
            `nama` VARCHAR(120) NOT NULL,
            `pembina` VARCHAR(120) NOT NULL,
            `kategori` VARCHAR(60) NOT NULL,
            `ikon` VARCHAR(50) NOT NULL DEFAULT 'award',
            `deskripsi` TEXT NOT NULL,
            `jumlah_siswa` INT(10) UNSIGNED NOT NULL DEFAULT 0,
            `urutan` INT(11) NOT NULL DEFAULT 0,
            `status` ENUM('Aktif','Nonaktif') NOT NULL DEFAULT 'Aktif',
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_status_urutan` (`status`,`urutan`,`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 8. Kartu Siswa
        'kartu_siswa' => "CREATE TABLE IF NOT EXISTS `kartu_siswa` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `nisn` VARCHAR(20) NOT NULL,
            `nis` VARCHAR(20) DEFAULT NULL,
            `nama_lengkap` VARCHAR(100) NOT NULL,
            `tempat_lahir` VARCHAR(50) DEFAULT NULL,
            `tanggal_lahir` DATE DEFAULT NULL,
            `alamat` TEXT DEFAULT NULL,
            `foto_kts` VARCHAR(255) DEFAULT NULL,
            `username_belajar_id` VARCHAR(100) DEFAULT NULL,
            `password_belajar_id` VARCHAR(255) DEFAULT NULL,
            `username_erapor` VARCHAR(100) DEFAULT NULL,
            `password_erapor` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `nisn` (`nisn`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 9. Siswa Tahun Ajaran
        'siswa_tahun_ajaran' => "CREATE TABLE IF NOT EXISTS `siswa_tahun_ajaran` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `kartu_siswa_id` INT(11) NOT NULL,
            `tahun_ajaran_id` INT(11) NOT NULL,
            `kelas` VARCHAR(20) DEFAULT NULL,
            `status_siswa` ENUM('Aktif','Lulus','Pindah','Cuti') DEFAULT 'Aktif',
            PRIMARY KEY (`id`),
            KEY `fk_sta_kartu_siswa` (`kartu_siswa_id`),
            KEY `fk_sta_tahun_ajaran` (`tahun_ajaran_id`),
            CONSTRAINT `fk_sta_kartu_siswa` FOREIGN KEY (`kartu_siswa_id`) REFERENCES `kartu_siswa` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_sta_tahun_ajaran` FOREIGN KEY (`tahun_ajaran_id`) REFERENCES `tahun_ajaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 10. KTS Template
        'kts_template' => "CREATE TABLE IF NOT EXISTS `kts_template` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `tahun_ajaran_id` INT(11) NOT NULL,
            `bg_depan` VARCHAR(255) DEFAULT NULL,
            `bg_belakang` VARCHAR(255) DEFAULT NULL,
            `warna_tema` VARCHAR(20) DEFAULT '#0284c7',
            `judul_kartu` VARCHAR(100) DEFAULT 'KARTU TANDA SISWA',
            `nama_sekolah` VARCHAR(100) DEFAULT 'SMAN 8 BANDA ACEH',
            `ketentuan_belakang` TEXT DEFAULT NULL,
            `tempat_ttd` VARCHAR(50) DEFAULT 'Banda Aceh',
            `jabatan_ttd` VARCHAR(100) DEFAULT 'Kepala Sekolah',
            `nama_kepsek` VARCHAR(100) DEFAULT 'Dr. Erlawana, S.Pd., M.Pd',
            `nip_kepsek` VARCHAR(50) DEFAULT '19720315 199702 2 001',
            `file_ttd_stempel` VARCHAR(255) DEFAULT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `tahun_ajaran_id` (`tahun_ajaran_id`),
            CONSTRAINT `kts_template_ibfk_1` FOREIGN KEY (`tahun_ajaran_id`) REFERENCES `tahun_ajaran` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        // 11. Guru BK
        'guru_bk' => "CREATE TABLE IF NOT EXISTS `guru_bk` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `user_id` INT(11) DEFAULT NULL,
            `nama` VARCHAR(120) NOT NULL,
            `nip` VARCHAR(60) DEFAULT NULL,
            `jabatan` VARCHAR(120) NOT NULL DEFAULT 'Guru Bimbingan Konseling (BK)',
            `no_wa` VARCHAR(30) NOT NULL,
            `jam_layanan` VARCHAR(150) NOT NULL DEFAULT 'Senin - Jumat, 07.30 - 15.00 WIB',
            `aktif` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 12. Masukan & Saran
        'masukan_saran' => "CREATE TABLE IF NOT EXISTS `masukan_saran` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `nomor_tiket` VARCHAR(30) NOT NULL,
            `nama` VARCHAR(100) NOT NULL,
            `email` VARCHAR(120) NOT NULL,
            `no_hp` VARCHAR(30) DEFAULT NULL,
            `peran` VARCHAR(50) DEFAULT 'Masyarakat Umum',
            `kategori` VARCHAR(50) NOT NULL DEFAULT 'Saran',
            `subjek` VARCHAR(200) NOT NULL,
            `pesan` TEXT NOT NULL,
            `status` ENUM('Menunggu','Diproses','Dibalas','Selesai') NOT NULL DEFAULT 'Menunggu',
            `balasan_admin` TEXT DEFAULT NULL,
            `dibalas_oleh` INT(11) DEFAULT NULL,
            `nama_admin_pembalas` VARCHAR(100) DEFAULT NULL,
            `dibalas_pada` DATETIME DEFAULT NULL,
            `email_terkirim` TINYINT(1) NOT NULL DEFAULT 0,
            `email_terkirim_pada` DATETIME DEFAULT NULL,
            `email_log` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `nomor_tiket` (`nomor_tiket`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 13. Layanan Pengaduan
        'pengaduan' => "CREATE TABLE IF NOT EXISTS `pengaduan` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `nomor_tiket` VARCHAR(30) NOT NULL,
            `is_anonim` TINYINT(1) NOT NULL DEFAULT 0,
            `nama_pelapor` VARCHAR(100) NOT NULL,
            `email_pelapor` VARCHAR(120) DEFAULT NULL,
            `no_wa_pelapor` VARCHAR(30) DEFAULT NULL,
            `peran_pelapor` VARCHAR(50) NOT NULL DEFAULT 'Siswa',
            `kelas` VARCHAR(40) DEFAULT NULL,
            `kategori` VARCHAR(80) NOT NULL DEFAULT 'Konseling Pribadi / Sosial',
            `urgensi` ENUM('Normal','Penting','Darurat') NOT NULL DEFAULT 'Normal',
            `tujuan` ENUM('Guru BK','Admin Sekolah','Guru BK & Admin') NOT NULL DEFAULT 'Guru BK & Admin',
            `guru_bk_id` INT(11) DEFAULT NULL,
            `judul` VARCHAR(200) NOT NULL,
            `isi_pengaduan` TEXT NOT NULL,
            `lampiran` VARCHAR(255) DEFAULT NULL,
            `jalur` VARCHAR(20) NOT NULL DEFAULT 'Web',
            `status` ENUM('Baru','Ditangani BK','Dalam Proses','Selesai') NOT NULL DEFAULT 'Baru',
            `tanggapan` TEXT DEFAULT NULL,
            `catatan_internal_bk` TEXT DEFAULT NULL,
            `ditanggapi_oleh_id` INT(11) DEFAULT NULL,
            `ditanggapi_oleh_nama` VARCHAR(100) DEFAULT NULL,
            `ditanggapi_oleh_role` VARCHAR(50) DEFAULT NULL,
            `ditanggapi_pada` DATETIME DEFAULT NULL,
            `email_terkirim` TINYINT(1) NOT NULL DEFAULT 0,
            `email_log` TEXT DEFAULT NULL,
            `wa_notif_terkirim` TINYINT(1) NOT NULL DEFAULT 0,
            `wa_notif_log` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `nomor_tiket` (`nomor_tiket`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 14. Pengaturan Email (SMTP)
        'pengaturan_email' => "CREATE TABLE IF NOT EXISTS `pengaturan_email` (
            `id` INT(11) NOT NULL DEFAULT 1,
            `metode` ENUM('smtp','mail') NOT NULL DEFAULT 'smtp',
            `smtp_host` VARCHAR(150) NOT NULL DEFAULT 'smtp.gmail.com',
            `smtp_port` INT(11) NOT NULL DEFAULT 587,
            `smtp_enkripsi` ENUM('tls','ssl','none') NOT NULL DEFAULT 'tls',
            `smtp_username` VARCHAR(150) NOT NULL DEFAULT '',
            `smtp_password` VARCHAR(255) NOT NULL DEFAULT '',
            `from_email` VARCHAR(150) NOT NULL DEFAULT 'sman8bandaaceh01@gmail.com',
            `from_name` VARCHAR(150) NOT NULL DEFAULT 'SMA Negeri 8 Banda Aceh',
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // 15. Pengaturan WA Gateway
        'pengaturan_wa' => "CREATE TABLE IF NOT EXISTS `pengaturan_wa` (
            `id` INT(11) NOT NULL DEFAULT 1,
            `gateway_aktif` TINYINT(1) NOT NULL DEFAULT 0,
            `provider` VARCHAR(50) NOT NULL DEFAULT 'fonnte',
            `api_url` VARCHAR(255) NOT NULL DEFAULT 'https://api.fonnte.com/send',
            `api_token` VARCHAR(255) NOT NULL DEFAULT '',
            `target_default` VARCHAR(60) NOT NULL DEFAULT '6287883891042',
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($queries as $tableName => $sql) {
        $cek = @mysqli_query($koneksi, "SHOW TABLES LIKE '{$tableName}'");
        $existed = ($cek && mysqli_num_rows($cek) > 0);
        $ok = @mysqli_query($koneksi, $sql);
        if (!$existed) {
            $logs[] = ($ok ? '[CREATE TABLE OK] ' : '[CREATE TABLE ERR: ' . mysqli_error($koneksi) . '] ') . $tableName;
        }
    }

    // Penambahan kolom aman (jika tabel lama di production belum memiliki kolom baru)
    ensureColumnIfMissing($koneksi, 'users', 'role', "VARCHAR(50) NOT NULL DEFAULT 'Administrator' AFTER `email`", $logs);
    ensureColumnIfMissing($koneksi, 'users', 'no_wa', "VARCHAR(30) DEFAULT NULL AFTER `role`", $logs);
    ensureColumnIfMissing($koneksi, 'posts', 'jumlah_like', "INT(11) DEFAULT 0", $logs);
    ensureColumnIfMissing($koneksi, 'kts_template', 'file_ttd_stempel', "VARCHAR(255) DEFAULT NULL", $logs);
    ensureColumnIfMissing($koneksi, 'masukan_saran', 'email_terkirim_pada', "DATETIME DEFAULT NULL AFTER `email_terkirim`", $logs);
    ensureColumnIfMissing($koneksi, 'masukan_saran', 'email_log', "TEXT DEFAULT NULL AFTER `email_terkirim_pada`", $logs);
    ensureColumnIfMissing($koneksi, 'pengaduan', 'catatan_internal_bk', "TEXT DEFAULT NULL AFTER `tanggapan`", $logs);
    ensureColumnIfMissing($koneksi, 'pengaduan', 'wa_notif_terkirim', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `email_log`", $logs);
    ensureColumnIfMissing($koneksi, 'pengaduan', 'wa_notif_log', "TEXT DEFAULT NULL AFTER `wa_notif_terkirim`", $logs);

    // Seed awal HANYA jika tabel masih benar-benar kosong (tidak pernah mengubah/menghapus data existing)
    @mysqli_query(
        $koneksi,
        "INSERT IGNORE INTO `pengaturan_email` (`id`, `metode`, `smtp_host`, `smtp_port`, `smtp_enkripsi`, `from_email`, `from_name`)
         VALUES (1, 'smtp', 'smtp.gmail.com', 587, 'tls', 'sman8bandaaceh01@gmail.com', 'SMA Negeri 8 Banda Aceh')"
    );

    @mysqli_query(
        $koneksi,
        "INSERT IGNORE INTO `pengaturan_wa` (`id`, `gateway_aktif`, `provider`, `api_url`, `api_token`, `target_default`)
         VALUES (1, 0, 'fonnte', 'https://api.fonnte.com/send', '', '6287883891042')"
    );

    $cekBk = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM `guru_bk`");
    if ($cekBk && ($rBk = mysqli_fetch_assoc($cekBk)) && (int)$rBk['jml'] === 0) {
        @mysqli_query(
            $koneksi,
            "INSERT INTO `guru_bk` (`nama`, `jabatan`, `no_wa`, `jam_layanan`, `aktif`)
             VALUES ('Tim Layanan Bimbingan Konseling (BK)', 'Koordinator Layanan BK SMAN 8 Banda Aceh', '6287883891042', 'Senin - Jumat, 07.30 - 15.00 WIB', 1)"
        );
        $logs[] = '[SEED EMPTY] guru_bk (kontak awal)';
    }

    // Jika deploy benar-benar baru (tabel users kosong), buat 1 akun admin awal (admin / admin123)
    $cekUsers = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM `users`");
    if ($cekUsers && ($rUser = mysqli_fetch_assoc($cekUsers)) && (int)$rUser['jml'] === 0) {
        $defaultPassHash = password_hash('admin123', PASSWORD_DEFAULT);
        $stmtAdmin = @mysqli_prepare(
            $koneksi,
            "INSERT INTO `users` (`username`, `password`, `nama_lengkap`, `email`, `role`) VALUES ('admin', ?, 'Administrator Sekolah', 'sman8bandaaceh01@gmail.com', 'Administrator')"
        );
        if ($stmtAdmin) {
            mysqli_stmt_bind_param($stmtAdmin, "s", $defaultPassHash);
            mysqli_stmt_execute($stmtAdmin);
            mysqli_stmt_close($stmtAdmin);
            $logs[] = '[SEED EMPTY] users (admin default untuk DB baru)';
        }
    }

    // Catat versi skema saat ini agar tidak perlu migrasi berulang pada request berikutnya
    $verEsc = mysqli_real_escape_string($koneksi, DB_SCHEMA_VERSION);
    @mysqli_query($koneksi, "INSERT IGNORE INTO `_schema_migrations` (`version`) VALUES ('{$verEsc}')");

    return $logs;
}

/**
 * Mengecek versi skema secara cepat dan hanya menjalankan migrasi jika belum diterapkan.
 */
function autoEnsureDatabaseSchema($koneksi) {
    static $checkedThisRequest = false;
    if ($checkedThisRequest || !$koneksi) {
        return;
    }
    $checkedThisRequest = true;

    $cekMig = @mysqli_query($koneksi, "SHOW TABLES LIKE '_schema_migrations'");
    if ($cekMig && mysqli_num_rows($cekMig) > 0) {
        $verEsc = mysqli_real_escape_string($koneksi, DB_SCHEMA_VERSION);
        $cekVer = @mysqli_query($koneksi, "SELECT `version` FROM `_schema_migrations` WHERE `version` = '{$verEsc}' LIMIT 1");
        if ($cekVer && mysqli_num_rows($cekVer) > 0) {
            return;
        }
    }

    runDatabaseMigration($koneksi);
}

// Dukungan eksekusi langsung melalui CLI untuk deploy manual/CI: php admin/config/database_migrator.php
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/koneksi.php';
    $logs = runDatabaseMigration($koneksi);
    echo "Migrasi database selesai (Versi skema: " . DB_SCHEMA_VERSION . ").\n";
    if (empty($logs)) {
        echo "Semua tabel dan kolom sudah tersedia. Tidak ada data yang diubah atau dihapus.\n";
    } else {
        foreach ($logs as $line) {
            echo " - {$line}\n";
        }
    }
}
?>
