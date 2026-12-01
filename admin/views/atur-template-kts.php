<?php
// session_start();
require_once __DIR__ . '/../config/koneksi.php';

// Cek sesi login admin (sesuaikan dengan variabel session admin Anda)
// if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

$pesan = "";
$tipe_pesan = "";
$detail_log = [];

// 1. AMBIL DAFTAR TAHUN AJARAN
$q_ta = mysqli_query($koneksi, "SELECT * FROM tahun_ajaran ORDER BY tahun DESC, semester DESC");
$list_ta = [];
$default_ta_id = 0;
$ta_map = [];

while ($row = mysqli_fetch_assoc($q_ta)) {
    $list_ta[] = $row;
    $ta_map[$row['id']] = $row;
    if ($row['is_aktif'] == 1 && $default_ta_id == 0) {
        $default_ta_id = $row['id'];
    }
}
if ($default_ta_id == 0 && count($list_ta) > 0) {
    $default_ta_id = $list_ta[0]['id'];
}

// Tahun ajaran yang sedang dipilih di dropdown
$selected_ta_id = isset($_GET['ta_id']) ? intval($_GET['ta_id']) : $default_ta_id;

// 2. PROSES UPLOAD & EKSTRAK FILE ZIP KTS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_zip_kts'])) {
    $ta_id      = intval($_POST['tahun_ajaran_id']);
    $selected_ta_id = $ta_id;
    $mode_cocok = $_POST['mode_cocok'] ?? 'nisn_atau_nama';

    if (!class_exists('ZipArchive')) {
        $pesan = "Ekstensi PHP ZipArchive belum aktif di server (php.ini). Aktifkan extension=zip terlebih dahulu.";
        $tipe_pesan = "error";
    } elseif (isset($_FILES['file_zip']) && $_FILES['file_zip']['error'] === UPLOAD_ERR_OK) {
        $file_tmp  = $_FILES['file_zip']['tmp_name'];
        $file_name = $_FILES['file_zip']['name'];
        $ext       = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if ($ext !== 'zip') {
            $pesan = "Format file harus berupa arsip .ZIP!";
            $tipe_pesan = "error";
        } else {
            // Folder tujuan ekstraksi: uploads/kts/ta_<id>/
            $sub_folder = "ta_" . $ta_id . "/";
            $target_dir = __DIR__ . "/../uploads/kts/" . $sub_folder;
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }

            // Ambil semua data siswa pada tahun ajaran terpilih untuk dicocokkan
            $q_m = mysqli_query($koneksi, "
                SELECT ks.id, ks.nisn, ks.nis, ks.nama_lengkap 
                FROM siswa_tahun_ajaran sta
                JOIN kartu_siswa ks ON sta.kartu_siswa_id = ks.id
                WHERE sta.tahun_ajaran_id = $ta_id
            ");

            $map_nisn = [];
            $map_nama = [];
            while ($m = mysqli_fetch_assoc($q_m)) {
                $clean_nisn = preg_replace('/[^0-9]/', '', $m['nisn']);
                if (!empty($clean_nisn)) {
                    $map_nisn[$clean_nisn] = $m;
                }
                // Normalisasi nama lengkap (huruf kecil & hanya alfanumerik/spasi)
                $clean_nama = strtolower(trim(preg_replace('/[^a-zA-Z0-9\s]/', '', $m['nama_lengkap'])));
                $clean_nama = preg_replace('/\s+/', ' ', $clean_nama);
                if (!empty($clean_nama)) {
                    $map_nama[$clean_nama] = $m;
                }
            }

            $zip = new ZipArchive;
            if ($zip->open($file_tmp) === TRUE) {
                $cocok_count = 0;
                $gagal_count = 0;
                $allowed_img = ['jpg', 'jpeg', 'png', 'webp'];

                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry_name = $zip->getNameIndex($i);

                    // Lewati folder dan file sistem tersembunyi (seperti __MACOSX)
                    if (substr($entry_name, -1) === '/' || strpos($entry_name, '__MACOSX') !== false) {
                        continue;
                    }

                    $base_file = basename($entry_name);
                    $img_ext   = strtolower(pathinfo($base_file, PATHINFO_EXTENSION));

                    if (!in_array($img_ext, $allowed_img)) {
                        continue;
                    }

                    // Nama file tanpa ekstensi (misal: "0012345678" atau "Ahmad Rizky Pratama" atau "1 - 0012345678")
                    $raw_name = pathinfo($base_file, PATHINFO_FILENAME);
                    $matched_siswa = null;

                    // Pencocokan 1: Cari deretan angka NISN (10 digit atau sesuai data) di dalam nama file
                    if ($mode_cocok === 'nisn' || $mode_cocok === 'nisn_atau_nama') {
                        // Cek kecocokan persis angka atau ekstrak digit dari nama file Canva
                        $digits_only = preg_replace('/[^0-9]/', '', $raw_name);
                        if (isset($map_nisn[$digits_only])) {
                            $matched_siswa = $map_nisn[$digits_only];
                        } else {
                            // Cek jika nama file mengandung NISN (misal: "KTS_0012345678_Ahmad")
                            foreach ($map_nisn as $nisn_key => $data_s) {
                                if (strlen($nisn_key) >= 8 && strpos($raw_name, $nisn_key) !== false) {
                                    $matched_siswa = $data_s;
                                    break;
                                }
                            }
                        }
                    }

                    // Pencocokan 2: Jika belum cocok via NISN, cocokkan berdasarkan Nama Lengkap Siswa
                    if (!$matched_siswa && ($mode_cocok === 'nama' || $mode_cocok === 'nisn_atau_nama')) {
                        $norm_file_name = strtolower(trim(preg_replace('/[^a-zA-Z0-9\s]/', ' ', $raw_name)));
                        $norm_file_name = preg_replace('/\s+/', ' ', $norm_file_name);

                        if (isset($map_nama[$norm_file_name])) {
                            $matched_siswa = $map_nama[$norm_file_name];
                        } else {
                            foreach ($map_nama as $nama_key => $data_s) {
                                if (strlen($nama_key) >= 5 && strpos($norm_file_name, $nama_key) !== false) {
                                    $matched_siswa = $data_s;
                                    break;
                                }
                            }
                        }
                    }

                    // Jika cocok dengan data siswa, ekstrak file & update database
                    if ($matched_siswa) {
                        $safe_filename = $matched_siswa['nisn'] . "_" . time() . "_" . $i . "." . $img_ext;
                        $dest_path     = $target_dir . $safe_filename;
                        $db_rel_path   = $sub_folder . $safe_filename;

                        // Baca stream dari dalam ZIP agar datar (flat) tanpa terbawa struktur subfolder ZIP
                        $file_content = $zip->getFromIndex($i);
                        if ($file_content !== false && file_put_contents($dest_path, $file_content)) {
                            $stmt_up = mysqli_prepare($koneksi, "UPDATE kartu_siswa SET foto_kts = ? WHERE id = ?");
                            mysqli_stmt_bind_param($stmt_up, "si", $db_rel_path, $matched_siswa['id']);
                            mysqli_stmt_execute($stmt_up);
                            mysqli_stmt_close($stmt_up);

                            $cocok_count++;
                            $detail_log[] = [
                                'status' => 'ok',
                                'file'   => $base_file,
                                'siswa'  => $matched_siswa['nama_lengkap'] . " (" . $matched_siswa['nisn'] . ")"
                            ];
                        }
                    } else {
                        $gagal_count++;
                        $detail_log[] = [
                            'status' => 'fail',
                            'file'   => $base_file,
                            'siswa'  => 'Tidak ditemukan kecocokan NISN/Nama pada Tahun Ajaran ini'
                        ];
                    }
                }
                $zip->close();

                $pesan = "Proses ekstrak selesai! Berhasil dicocokkan: <strong>$cocok_count kartu</strong>" . ($gagal_count > 0 ? ", Tidak cocok: <strong>$gagal_count file</strong>." : ".");
                $tipe_pesan = ($cocok_count > 0) ? "success" : "error";
            } else {
                $pesan = "Gagal membuka file ZIP. Pastikan file tidak rusak (corrupt).";
                $tipe_pesan = "error";
            }
        }
    } else {
        $pesan = "Silakan pilih file .ZIP terlebih dahulu.";
        $tipe_pesan = "error";
    }
}

// 3. PROSES HAPUS KTS SATUAN (OPSIONAL JIKA ADMIN INGIN RESET)
if (isset($_GET['hapus_kts_id']) && isset($_GET['ta_id'])) {
    $del_id = intval($_GET['hapus_kts_id']);
    $q_cek = mysqli_query($koneksi, "SELECT foto_kts FROM kartu_siswa WHERE id = $del_id");
    if ($r_cek = mysqli_fetch_assoc($q_cek)) {
        if (!empty($r_cek['foto_kts'])) {
            $full_path = __DIR__ . "/../uploads/kts/" . $r_cek['foto_kts'];
            if (file_exists($full_path)) {
                @unlink($full_path);
            }
        }
        mysqli_query($koneksi, "UPDATE kartu_siswa SET foto_kts = NULL WHERE id = $del_id");
        $pesan = "File KTS siswa berhasil dihapus/direset.";
        $tipe_pesan = "success";
    }
}

// 4. AMBIL DAFTAR SISWA PADA TAHUN AJARAN / ANGKATAN TERPILIH
$q_siswa = mysqli_query($koneksi, "
    SELECT ks.*, sta.kelas, sta.status_siswa 
    FROM siswa_tahun_ajaran sta
    JOIN kartu_siswa ks ON sta.kartu_siswa_id = ks.id
    WHERE sta.tahun_ajaran_id = $selected_ta_id
    ORDER BY sta.kelas ASC, ks.nama_lengkap ASC
");

$total_siswa = mysqli_num_rows($q_siswa);
$sudah_ada_kts = 0;
$data_siswa_list = [];
while ($s = mysqli_fetch_assoc($q_siswa)) {
    if (!empty($s['foto_kts']) && file_exists(__DIR__ . '/../uploads/kts/' . $s['foto_kts'])) {
        $sudah_ada_kts++;
        $s['file_valid'] = true;
    } else {
        $s['file_valid'] = false;
    }
    $data_siswa_list[] = $s;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola & Import ZIP KTS - Admin</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        .container { max-width: 1200px; margin: 0 auto; }
        .header-bar { display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 20px 28px; border-radius: 16px; box-shadow: 0 4px 12px rgba(0,0,0,0.04); margin-bottom: 24px; flex-wrap: wrap; gap: 15px; }
        .header-bar h1 { margin: 0; font-size: 22px; color: #0f172a; }
        .card { background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.04); margin-bottom: 24px; }
        .grid-2 { display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 24px; }
        @media (max-width: 900px) { .grid-2 { grid-template-columns: 1fr; } }

        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 13px; font-weight: 700; color: #334155; margin-bottom: 6px; }
        .form-control { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 14px; box-sizing: border-box; }
        
        .drop-zone { border: 2px dashed #38bdf8; background: #f0f9ff; border-radius: 14px; padding: 28px 20px; text-align: center; transition: all 0.2s; }
        .drop-zone:hover { background: #e0f2fe; border-color: #0284c7; }

        .btn { padding: 10px 18px; border-radius: 8px; border: none; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; text-decoration: none; }
        .btn-primary { background: #0284c7; color: #fff; }
        .btn-primary:hover { background: #0369a1; }
        .btn-outline { background: #f8fafc; border: 1px solid #cbd5e1; color: #334155; }
        .btn-danger-outline { background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; }

        .stat-box { display: flex; gap: 12px; margin-bottom: 16px; }
        .stat-item { flex: 1; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; text-align: center; }
        .stat-item h4 { margin: 0; font-size: 22px; color: #0284c7; }
        .stat-item span { font-size: 12px; color: #64748b; font-weight: 600; }

        .guide-list { padding-left: 18px; margin: 0; font-size: 13px; color: #475569; line-height: 1.65; }
        .guide-list li { margin-bottom: 6px; }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #e2e8f0; font-size: 14px; }
        th { background: #f8fafc; color: #475569; font-weight: 700; }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-warn { background: #fef3c7; color: #b45309; }

        .log-box { max-height: 220px; overflow-y: auto; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; margin-top: 16px; font-size: 13px; }
        .log-row { display: flex; justify-content: space-between; padding: 6px 8px; border-bottom: 1px solid #e2e8f0; }
        .log-row:last-child { border-bottom: none; }
    </style>
</head>
<body>

<div class="container">
    
    <!-- HEADER & FILTER TAHUN AJARAN -->
    <div class="header-bar">
        <div>
            <h1>Import & Kelola Kartu Tanda Siswa (ZIP)</h1>
            <small style="color: #64748b;">Unggah hasil desain KTS dari Canva/aplikasi lain dalam bentuk .ZIP untuk dicocokkan otomatis dengan data siswa</small>
        </div>

        <form method="GET" style="display: flex; align-items: center; gap: 10px;">
            <?php if (isset($_GET['page'])): ?>
                <input type="hidden" name="page" value="<?= htmlspecialchars($_GET['page']); ?>">
            <?php endif; ?>
            <label style="font-weight: 600; font-size: 14px;">Tahun Ajaran:</label>
            <select name="ta_id" onchange="this.form.submit()" class="form-control" style="width: auto; min-width: 220px; font-weight: 600;">
                <?php foreach ($list_ta as $ta): ?>
                    <option value="<?= $ta['id']; ?>" <?= ($selected_ta_id == $ta['id']) ? 'selected' : ''; ?>>
                        <?= $ta['tahun']; ?> - <?= $ta['semester']; ?> <?= $ta['is_aktif'] ? '(Aktif)' : ''; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if (!empty($pesan)): ?>
        <div style="padding: 14px 20px; border-radius: 10px; margin-bottom: 20px; font-size: 14px; background: <?= $tipe_pesan === 'success' ? '#dcfce7' : '#fee2e2'; ?>; color: <?= $tipe_pesan === 'success' ? '#166534' : '#991b1b'; ?>;">
            <?= $pesan; ?>
        </div>
    <?php endif; ?>

    <!-- AREA UPLOAD ZIP & PANDUAN -->
    <div class="grid-2">
        <!-- KOLOM KIRI: FORM UPLOAD ZIP -->
        <div class="card">
            <h3 style="margin-top: 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="folder-archive" style="color: #0284c7;"></i> Upload Arsip KTS (.ZIP)
            </h3>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="tahun_ajaran_id" value="<?= $selected_ta_id; ?>">

                <div class="form-group">
                    <label>Metode Pencocokan Nama File di Dalam ZIP</label>
                    <select name="mode_cocok" class="form-control">
                        <option value="nisn_atau_nama" selected>Otomatis (Cocokkan NISN terlebih dahulu, lalu Nama Lengkap)</option>
                        <option value="nisn">Hanya berdasarkan NISN (Contoh: 0012345678.jpg)</option>
                        <option value="nama">Hanya berdasarkan Nama Lengkap (Contoh: Ahmad Rizky Pratama.jpg)</option>
                    </select>
                </div>

                <div class="form-group">
                    <div class="drop-zone">
                        <i data-lucide="upload-cloud" style="width: 38px; height: 38px; color: #0284c7; margin-bottom: 8px;"></i>
                        <div style="font-weight: 700; color: #0f172a; margin-bottom: 4px;">Pilih File ZIP Berisi Gambar KTS (JPG/PNG)</div>
                        <p style="font-size: 12px; color: #64748b; margin: 0 0 14px 0;">Anda dapat mengunggah puluhan hingga ratusan file kartu sekaligus dalam 1 arsip .ZIP</p>
                        <input type="file" name="file_zip" accept=".zip,application/zip" required style="background: #fff; padding: 8px; border-radius: 8px; border: 1px solid #bae6fd; max-width: 100%;">
                    </div>
                </div>

                <button type="submit" name="upload_zip_kts" class="btn btn-primary" style="width: 100%; justify-content: center; padding: 12px;">
                    <i data-lucide="cpu"></i> Ekstrak & Cocokkan Otomatis ke Data Siswa
                </button>
            </form>

            <!-- LOG HASIL EKSTRAKSI -->
            <?php if (!empty($detail_log)): ?>
                <div class="log-box">
                    <strong style="display: block; margin-bottom: 8px; color: #0f172a;">Rincian Hasil Pencocokan File:</strong>
                    <?php foreach ($detail_log as $log): ?>
                        <div class="log-row">
                            <span style="font-family: monospace; font-weight: 600;"><?= htmlspecialchars($log['file']); ?></span>
                            <span style="color: <?= $log['status'] === 'ok' ? '#16a34a' : '#dc2626'; ?>; font-weight: 600;">
                                <?= $log['status'] === 'ok' ? '✓ ' . htmlspecialchars($log['siswa']) : '✕ ' . htmlspecialchars($log['siswa']); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- KOLOM KANAN: RINGKASAN & PANDUAN CANVA -->
        <div class="card">
            <h3 style="margin-top: 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="info" style="color: #0284c7;"></i> Statistik & Panduan Desain Canva
            </h3>

            <div class="stat-box">
                <div class="stat-item">
                    <h4><?= $total_siswa; ?></h4>
                    <span>Total Siswa</span>
                </div>
                <div class="stat-item">
                    <h4 style="color: #16a34a;"><?= $sudah_ada_kts; ?></h4>
                    <span>KTS Terpasang</span>
                </div>
                <div class="stat-item">
                    <h4 style="color: #d97706;"><?= $total_siswa - $sudah_ada_kts; ?></h4>
                    <span>Belum Ada KTS</span>
                </div>
            </div>

            <div style="background: #f8fafc; border-radius: 12px; padding: 16px; border: 1px solid #e2e8f0;">
                <strong style="display: block; font-size: 13px; color: #0f172a; margin-bottom: 8px;">Tips Ekspor dari Canva (Bulk Create):</strong>
                <ol class="guide-list">
                    <li>Gunakan fitur <strong>Buat Banyak (Bulk Create)</strong> di Canva dengan menghubungkan kolom <code>NISN</code> atau <code>Nama</code> dari Excel.</li>
                    <li>Saat mengunduh di Canva sebagai <strong>JPG/PNG</strong>, aktifkan opsi penamaan halaman berdasarkan kolom <strong>NISN</strong> atau <strong>Nama Lengkap</strong> (Canva akan otomatis mengunduhnya dalam bentuk <strong>.ZIP</strong>).</li>
                    <li>Jika jumlah siswa banyak (misal 291 siswa), Anda bisa membaginya menjadi 3–4 file ZIP terpisah (misal per 80–100 kartu) lalu unggah satu per satu di halaman ini.</li>
                    <li>Sistem akan mengekstrak seluruh gambar ke folder <code>uploads/kts/ta_<?= $selected_ta_id; ?>/</code> dan langsung menautkannya ke akun masing-masing siswa.</li>
                </ol>
            </div>
        </div>
    </div>

    <!-- TABEL DAFTAR SISWA PADA TAHUN AJARAN TERPILIH -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
            <h3 style="margin: 0; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="users" style="color: #0284c7;"></i> Daftar Siswa Tahun Ajaran Ini
            </h3>
            <input type="text" id="cariTabel" onkeyup="filterTabel()" placeholder="Cari NISN / Nama / Kelas..." class="form-control" style="width: 260px;">
        </div>

        <div style="overflow-x: auto;">
            <table id="tabelSiswa">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>NISN</th>
                        <th>Nama Lengkap</th>
                        <th>Kelas</th>
                        <th>Preview KTS</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($data_siswa_list) > 0): ?>
                        <?php $no = 1; foreach ($data_siswa_list as $s): ?>
                            <tr>
                                <td><?= $no++; ?></td>
                                <td><strong><?= htmlspecialchars($s['nisn']); ?></strong></td>
                                <td><?= htmlspecialchars($s['nama_lengkap']); ?></td>
                                <td><?= htmlspecialchars($s['kelas'] ?? '-'); ?></td>
                                <td>
                                    <?php if ($s['file_valid']): ?>
                                        <a href="../uploads/kts/<?= htmlspecialchars($s['foto_kts']); ?>" target="_blank">
                                            <img src="../uploads/kts/<?= htmlspecialchars($s['foto_kts']); ?>" alt="KTS" style="height: 44px; border-radius: 6px; border: 1px solid #cbd5e1;">
                                        </a>
                                    <?php else: ?>
                                        <span style="font-size: 12px; color: #94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($s['file_valid']): ?>
                                        <span class="badge badge-success">✓ Terpasang</span>
                                    <?php else: ?>
                                        <span class="badge badge-warn">Belum Upload</span>
                                    <?php endif; ?>
                                </td>
                                <td style="white-space: nowrap;">
                                    <a href="../kts.php?nisn=<?= urlencode($s['nisn']); ?>&tgl_lahir=<?= urlencode($s['tanggal_lahir']); ?>&tahun_ajaran_id=<?= $selected_ta_id; ?>" target="_blank" class="btn btn-outline" style="padding: 6px 10px; font-size: 12px;">
                                        <i data-lucide="external-link" style="width: 14px; height: 14px;"></i> Lihat
                                    </a>
                                    <?php if ($s['file_valid']): ?>
                                        <a href="?<?= isset($_GET['page']) ? 'page=' . urlencode($_GET['page']) . '&' : ''; ?>ta_id=<?= $selected_ta_id; ?>&hapus_kts_id=<?= $s['id']; ?>" onclick="return confirm('Hapus file KTS untuk siswa ini?')" class="btn btn-danger-outline" style="padding: 6px 10px; font-size: 12px;">
                                            <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #64748b; padding: 24px;">
                                Belum ada data siswa yang terdaftar pada tahun ajaran ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
    lucide.createIcons();

    function filterTabel() {
        const input = document.getElementById("cariTabel").value.toLowerCase();
        const rows = document.querySelectorAll("#tabelSiswa tbody tr");
        rows.forEach(row => {
            const text = row.innerText.toLowerCase();
            row.style.display = text.includes(input) ? "" : "none";
        });
    }
</script>
</body>
</html>