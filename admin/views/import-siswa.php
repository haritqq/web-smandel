<?php
// session_start();
require_once __DIR__ . '/../config/koneksi.php';

$pesan = "";
$tipe_pesan = "";
$log_import = [];

// 1. AMBIL DAFTAR TAHUN AJARAN
$q_ta = mysqli_query($koneksi, "SELECT * FROM tahun_ajaran ORDER BY tahun DESC, semester DESC");
$list_ta = [];
$default_ta_id = 0;
while ($row = mysqli_fetch_assoc($q_ta)) {
    $list_ta[] = $row;
    if ($row['is_aktif'] == 1 && $default_ta_id == 0) {
        $default_ta_id = $row['id'];
    }
}
if ($default_ta_id == 0 && count($list_ta) > 0) {
    $default_ta_id = $list_ta[0]['id'];
}
$selected_ta_id = isset($_POST['tahun_ajaran_id']) ? intval($_POST['tahun_ajaran_id']) : (isset($_GET['ta_id']) ? intval($_GET['ta_id']) : $default_ta_id);

// =========================================================================
// FUNGSI PARSER OTOMATIS UNTUK DATA YANG TERGABUNG (NIS/NISN & TTL)
// =========================================================================

/**
 * Memisahkan NIS dan NISN yang tergabung dalam 1 kolom
 * Contoh input: "2026001 / 0012345678", "2026001-0012345678", atau hanya "0012345678"
 */
function pisahNisNisn($raw) {
    $raw = trim((string)$raw);
    $nis = '';
    $nisn = '';

    // Pecah berdasarkan pemisah umum (/, -, |, spasi, newline)
    $parts = preg_split('/[\s\/\|\-\n\r]+/', $raw, -1, PREG_SPLIT_NO_EMPTY);

    foreach ($parts as $p) {
        $digits = preg_replace('/[^0-9]/', '', $p);
        if (strlen($digits) === 10 && empty($nisn)) {
            $nisn = $digits; // NISN standar nasional selalu 10 digit
        } elseif (!empty($digits) && empty($nis)) {
            $nis = $digits;
        }
    }

    // Fallback jika NISN belum terdeteksi tapi ada angka >= 9 digit
    if (empty($nisn)) {
        foreach ($parts as $p) {
            $digits = preg_replace('/[^0-9]/', '', $p);
            if (strlen($digits) >= 9) {
                $nisn = str_pad($digits, 10, '0', STR_PAD_LEFT);
                if ($nis === $digits) $nis = '';
                break;
            }
        }
    }

    return ['nis' => $nis, 'nisn' => $nisn];
}

/**
 * Memisahkan Tempat & Tanggal Lahir yang tergabung dalam 1 kolom
 * Contoh input: "Banda Aceh, 14 Mei 2008", "Banda Aceh, 14-05-2008", "Banda Aceh / 2008-05-14"
 */
function pisahTTL($raw) {
    $raw = trim((string)$raw);
    $tempat = '';
    $tanggal = null;

    // Kamus bulan Bahasa Indonesia & Inggris ke angka
    $bulan_map = [
        'januari' => '01', 'jan' => '01', 'january' => '01',
        'februari' => '02', 'feb' => '02', 'pebruari' => '02', 'february' => '02',
        'maret' => '03', 'mar' => '03', 'march' => '03',
        'april' => '04', 'apr' => '04',
        'mei' => '05', 'may' => '05',
        'juni' => '06', 'jun' => '06', 'june' => '06',
        'juli' => '07', 'jul' => '07', 'july' => '07',
        'agustus' => '08', 'agu' => '08', 'agt' => '08', 'aug' => '08', 'august' => '08',
        'september' => '09', 'sep' => '09', 'sept' => '09',
        'oktober' => '10', 'okt' => '10', 'oct' => '10', 'october' => '10',
        'november' => '11', 'nov' => '11', 'nopember' => '11', 'nop' => '11',
        'desember' => '12', 'des' => '12', 'dec' => '12', 'december' => '12'
    ];

    // Pisahkan tempat dan bagian tanggal berdasarkan koma atau garis miring
    if (strpos($raw, ',') !== false) {
        list($tempat_part, $tgl_part) = explode(',', $raw, 2);
        $tempat = trim($tempat_part);
        $tgl_str = trim($tgl_part);
    } elseif (strpos($raw, '/') !== false && preg_match('/[a-zA-Z]{3,}\s*\//', $raw)) {
        list($tempat_part, $tgl_part) = explode('/', $raw, 2);
        $tempat = trim($tempat_part);
        $tgl_str = trim($tgl_part);
    } else {
        // Jika tidak ada koma, ekstrak nama kota di awal sebelum angka tanggal
        if (preg_match('/^([a-zA-Z\s\.]+?)\s+(\d{1,4}[\s\-\/\.].*)$/', $raw, $m)) {
            $tempat = trim($m[1]);
            $tgl_str = trim($m[2]);
        } else {
            $tgl_str = $raw;
        }
    }

    // Ubah nama bulan teks (misal: "14 Mei 2008") menjadi format angka
    $tgl_lower = strtolower($tgl_str);
    foreach ($bulan_map as $nama_bln => $num_bln) {
        if (preg_match('/\b' . $nama_bln . '\b/', $tgl_lower)) {
            $tgl_lower = preg_replace('/\b' . $nama_bln . '\b/', '-' . $num_bln . '-', $tgl_lower);
            $tgl_lower = preg_replace('/[\s\-]+/', '-', trim($tgl_lower, " -"));
            break;
        }
    }

    // Parsing format tanggal ke YYYY-MM-DD
    if (preg_match('/^(\d{4})[\-\/\.](\d{1,2})[\-\/\.](\d{1,2})$/', $tgl_lower, $d)) {
        // Format YYYY-MM-DD
        $tanggal = sprintf('%04d-%02d-%02d', $d[1], $d[2], $d[3]);
    } elseif (preg_match('/^(\d{1,2})[\-\/\.](\d{1,2})[\-\/\.](\d{4})$/', $tgl_lower, $d)) {
        // Format DD-MM-YYYY
        $tanggal = sprintf('%04d-%02d-%02d', $d[3], $d[2], $d[1]);
    } elseif (is_numeric($tgl_str) && $tgl_str > 20000 && $tgl_str < 60000) {
        // Format Serial Number Excel (misal: 39582)
        $unix_date = ($tgl_str - 25569) * 86400;
        $tanggal = gmdate("Y-m-d", $unix_date);
    } else {
        $ts = strtotime($tgl_lower);
        if ($ts !== false) {
            $tanggal = date('Y-m-d', $ts);
        }
    }

    return ['tempat_lahir' => ucwords(strtolower($tempat)), 'tanggal_lahir' => $tanggal];
}

/**
 * Pembaca File Excel (.xlsx) Native tanpa library eksternal & CSV
 */
function bacaSpreadsheet($file_path, $ext) {
    $rows = [];
    if ($ext === 'csv') {
        if (($handle = fopen($file_path, "r")) !== FALSE) {
            // Deteksi pemisah koma (,) atau titik koma (;)
            $first_line = fgets($handle);
            $delimiter = (substr_count($first_line, ';') > substr_count($first_line, ',')) ? ';' : ',';
            rewind($handle);
            while (($data = fgetcsv($handle, 2000, $delimiter)) !== FALSE) {
                $rows[] = $data;
            }
            fclose($handle);
        }
    } elseif ($ext === 'xlsx' && class_exists('ZipArchive')) {
        $zip = new ZipArchive;
        if ($zip->open($file_path) === TRUE) {
            // 1. Baca Shared Strings
            $shared_strings = [];
            if (($ss_xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                $xml = simplexml_load_string($ss_xml);
                foreach ($xml->si as $si) {
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string)$si->t;
                    } elseif (isset($si->r)) {
                        foreach ($si->r as $r) {
                            $text .= (string)$r->t;
                        }
                    }
                    $shared_strings[] = $text;
                }
            }

            // 2. Baca Sheet 1
            if (($sheet_xml = $zip->getFromName('xl/worksheets/sheet1.xml')) !== false) {
                $xml = simplexml_load_string($sheet_xml);
                foreach ($xml->sheetData->row as $row) {
                    $row_data = [];
                    $col_index = 0;
                    foreach ($row->c as $c) {
                        // Hitung indeks kolom dari koordinat sel (misal: "C2" -> indeks 2)
                        $cell_ref = (string)$c['r'];
                        $col_letters = preg_replace('/[0-9]/', '', $cell_ref);
                        $target_idx = 0;
                        for ($i = 0; $i < strlen($col_letters); $i++) {
                            $target_idx = $target_idx * 26 + (ord($col_letters[$i]) - 64);
                        }
                        $target_idx -= 1;

                        while ($col_index < $target_idx) {
                            $row_data[] = '';
                            $col_index++;
                        }

                        $val = (string)$c->v;
                        $type = (string)$c['t'];
                        if ($type === 's' && isset($shared_strings[intval($val)])) {
                            $val = $shared_strings[intval($val)];
                        } elseif ($type === 'inlineStr' && isset($c->is->t)) {
                            $val = (string)$c->is->t;
                        }
                        $row_data[] = $val;
                        $col_index++;
                    }
                    $rows[] = $row_data;
                }
            }
            $zip->close();
        }
    }
    return $rows;
}

// =========================================================================
// 2. PROSES UPLOAD & IMPORT EXCEL KE DATABASE
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_excel'])) {
    $ta_id = intval($_POST['tahun_ajaran_id']);
    $kelas_default = trim($_POST['kelas_default'] ?? '');

    if (isset($_FILES['file_excel']) && $_FILES['file_excel']['error'] === UPLOAD_ERR_OK) {
        $file_tmp  = $_FILES['file_excel']['tmp_name'];
        $file_name = $_FILES['file_excel']['name'];
        $ext       = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if (!in_array($ext, ['xlsx', 'csv'])) {
            $pesan = "Format file harus .xlsx (Excel) atau .csv!";
            $tipe_pesan = "error";
        } else {
            $data_rows = bacaSpreadsheet($file_tmp, $ext);

            if (count($data_rows) < 2) {
                $pesan = "File kosong atau hanya berisi baris judul (header).";
                $tipe_pesan = "error";
            } else {
                // Pemetaan Header Kolom Otomatis (Fleksibel terhadap urutan kolom Excel Anda)
                $header = array_map(function($h) {
                    return strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '_', (string)$h)));
                }, $data_rows[0]);

                $idx_nama     = false;
                $idx_nis_nisn = false;
                $idx_nis      = false;
                $idx_nisn     = false;
                $idx_ttl      = false;
                $idx_tempat   = false;
                $idx_tgl      = false;
                $idx_alamat   = false;
                $idx_kelas    = false;
                $idx_u_blj    = false;
                $idx_p_blj    = false;
                $idx_u_erp    = false;
                $idx_p_erp    = false;

                foreach ($header as $i => $col) {
                    if (strpos($col, 'nama') !== false && strpos($col, 'user') === false) $idx_nama = $i;
                    if (strpos($col, 'nis') !== false && strpos($col, 'nisn') !== false) $idx_nis_nisn = $i;
                    elseif ($col === 'nis') $idx_nis = $i;
                    elseif ($col === 'nisn') $idx_nisn = $i;
                    
                    if (strpos($col, 'ttl') !== false || (strpos($col, 'tempat') !== false && strpos($col, 'tanggal') !== false)) $idx_ttl = $i;
                    elseif (strpos($col, 'tempat') !== false) $idx_tempat = $i;
                    elseif (strpos($col, 'tanggal') !== false || strpos($col, 'tgl') !== false) $idx_tgl = $i;

                    if (strpos($col, 'alamat') !== false) $idx_alamat = $i;
                    if (strpos($col, 'kelas') !== false) $idx_kelas = $i;
                    if (strpos($col, 'user') !== false && strpos($col, 'belajar') !== false) $idx_u_blj = $i;
                    if (strpos($col, 'pass') !== false && strpos($col, 'belajar') !== false) $idx_p_blj = $i;
                    if (strpos($col, 'user') !== false && strpos($col, 'rapor') !== false) $idx_u_erp = $i;
                    if (strpos($col, 'pass') !== false && strpos($col, 'rapor') !== false) $idx_p_erp = $i;
                }

                // Fallback posisi standar jika header tidak terbaca jelas:
                // Kolom A: Nama, Kolom B: TTL, Kolom C: NIS/NISN, Kolom D: Alamat
                if ($idx_nama === false) $idx_nama = 0;
                if ($idx_ttl === false && $idx_tempat === false) $idx_ttl = 1;
                if ($idx_nis_nisn === false && $idx_nisn === false) $idx_nis_nisn = 2;
                if ($idx_alamat === false) $idx_alamat = 3;

                $sukses = 0;
                $gagal = 0;

                for ($r = 1; $r < count($data_rows); $r++) {
                    $row = $data_rows[$r];
                    $nama = trim((string)($row[$idx_nama] ?? ''));
                    if (empty($nama)) continue; // Lewati baris kosong

                    // 1. Proses Pemisahan NIS & NISN
                    if ($idx_nis_nisn !== false) {
                        $hasil_id = pisahNisNisn($row[$idx_nis_nisn] ?? '');
                        $nis  = $hasil_id['nis'];
                        $nisn = $hasil_id['nisn'];
                    } else {
                        $nis  = preg_replace('/[^0-9]/', '', (string)($row[$idx_nis] ?? ''));
                        $nisn = preg_replace('/[^0-9]/', '', (string)($row[$idx_nisn] ?? ''));
                        if (strlen($nisn) === 9) $nisn = '0' . $nisn;
                    }

                    // 2. Proses Pemisahan Tempat & Tanggal Lahir (TTL)
                    if ($idx_ttl !== false) {
                        $hasil_ttl = pisahTTL($row[$idx_ttl] ?? '');
                        $tempat_lahir  = $hasil_ttl['tempat_lahir'];
                        $tanggal_lahir = $hasil_ttl['tanggal_lahir'];
                    } else {
                        $tempat_lahir  = trim((string)($row[$idx_tempat] ?? ''));
                        $ttl_sub       = pisahTTL($row[$idx_tgl] ?? '');
                        $tanggal_lahir = $ttl_sub['tanggal_lahir'];
                    }

                    $alamat = trim((string)($row[$idx_alamat] ?? ''));
                    $kelas  = ($idx_kelas !== false && !empty(trim((string)($row[$idx_kelas] ?? '')))) 
                              ? trim((string)$row[$idx_kelas]) 
                              : $kelas_default;

                    $u_blj = ($idx_u_blj !== false) ? trim((string)($row[$idx_u_blj] ?? '')) : null;
                    $p_blj = ($idx_p_blj !== false) ? trim((string)($row[$idx_p_blj] ?? '')) : null;
                    $u_erp = ($idx_u_erp !== false) ? trim((string)($row[$idx_u_erp] ?? '')) : null;
                    $p_erp = ($idx_p_erp !== false) ? trim((string)($row[$idx_p_erp] ?? '')) : null;

                    if (empty($nisn)) {
                        $gagal++;
                        $log_import[] = [
                            'status' => 'err',
                            'nama'   => $nama,
                            'info'   => 'NISN tidak valid/kosong (Baris ' . ($r + 1) . ')'
                        ];
                        continue;
                    }

                    // 3. Simpan ke tabel kartu_siswa (Insert or Update jika NISN sudah ada)
                    $sql_ins = "
                        INSERT INTO kartu_siswa 
                        (nisn, nis, nama_lengkap, tempat_lahir, tanggal_lahir, alamat, username_belajar_id, password_belajar_id, username_erapor, password_erapor)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            nis = IF(VALUES(nis) != '', VALUES(nis), nis),
                            nama_lengkap = VALUES(nama_lengkap),
                            tempat_lahir = IF(VALUES(tempat_lahir) != '', VALUES(tempat_lahir), tempat_lahir),
                            tanggal_lahir = IF(VALUES(tanggal_lahir) IS NOT NULL, VALUES(tanggal_lahir), tanggal_lahir),
                            alamat = IF(VALUES(alamat) != '', VALUES(alamat), alamat),
                            username_belajar_id = IF(VALUES(username_belajar_id) IS NOT NULL AND VALUES(username_belajar_id) != '', VALUES(username_belajar_id), username_belajar_id),
                            password_belajar_id = IF(VALUES(password_belajar_id) IS NOT NULL AND VALUES(password_belajar_id) != '', VALUES(password_belajar_id), password_belajar_id),
                            username_erapor = IF(VALUES(username_erapor) IS NOT NULL AND VALUES(username_erapor) != '', VALUES(username_erapor), username_erapor),
                            password_erapor = IF(VALUES(password_erapor) IS NOT NULL AND VALUES(password_erapor) != '', VALUES(password_erapor), password_erapor)
                    ";
                    $stmt = mysqli_prepare($koneksi, $sql_ins);
                    mysqli_stmt_bind_param($stmt, "ssssssssss", 
                        $nisn, $nis, $nama, $tempat_lahir, $tanggal_lahir, $alamat, $u_blj, $p_blj, $u_erp, $p_erp
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        // Ambil ID kartu_siswa
                        $q_id = mysqli_query($koneksi, "SELECT id FROM kartu_siswa WHERE nisn = '" . mysqli_real_escape_string($koneksi, $nisn) . "' LIMIT 1");
                        $r_id = mysqli_fetch_assoc($q_id);
                        $ks_id = $r_id['id'];

                        // Hubungkan ke tabel siswa_tahun_ajaran jika belum terdaftar di tahun ajaran ini
                        $q_cek_pivot = mysqli_query($koneksi, "SELECT id FROM siswa_tahun_ajaran WHERE kartu_siswa_id = $ks_id AND tahun_ajaran_id = $ta_id");
                        if (mysqli_num_rows($q_cek_pivot) === 0) {
                            $stmt_pv = mysqli_prepare($koneksi, "INSERT INTO siswa_tahun_ajaran (kartu_siswa_id, tahun_ajaran_id, kelas, status_siswa) VALUES (?, ?, ?, 'Aktif')");
                            mysqli_stmt_bind_param($stmt_pv, "iis", $ks_id, $ta_id, $kelas);
                            mysqli_stmt_execute($stmt_pv);
                            mysqli_stmt_close($stmt_pv);
                        } elseif (!empty($kelas)) {
                            $stmt_pv = mysqli_prepare($koneksi, "UPDATE siswa_tahun_ajaran SET kelas = ? WHERE kartu_siswa_id = ? AND tahun_ajaran_id = ?");
                            mysqli_stmt_bind_param($stmt_pv, "sii", $kelas, $ks_id, $ta_id);
                            mysqli_stmt_execute($stmt_pv);
                            mysqli_stmt_close($stmt_pv);
                        }

                        $sukses++;
                        $log_import[] = [
                            'status' => 'ok',
                            'nama'   => $nama,
                            'info'   => "NIS: " . ($nis ?: '-') . " | NISN: $nisn | TTL: $tempat_lahir, " . ($tanggal_lahir ?: '-')
                        ];
                    } else {
                        $gagal++;
                        $log_import[] = [
                            'status' => 'err',
                            'nama'   => $nama,
                            'info'   => mysqli_error($koneksi)
                        ];
                    }
                    mysqli_stmt_close($stmt);
                }

                $pesan = "Import selesai! Berhasil diproses: <strong>$sukses siswa</strong>" . ($gagal > 0 ? ", Gagal: <strong>$gagal baris</strong>." : ".");
                $tipe_pesan = ($sukses > 0) ? "success" : "error";
            }
        }
    } else {
        $pesan = "Silakan pilih file Excel (.xlsx) atau CSV (.csv) terlebih dahulu.";
        $tipe_pesan = "error";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Data Excel Siswa - Admin</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        .container { max-width: 1100px; margin: 0 auto; }
        .header-bar { background: #fff; padding: 20px 28px; border-radius: 16px; box-shadow: 0 4px 12px rgba(0,0,0,0.04); margin-bottom: 24px; }
        .header-bar h1 { margin: 0 0 4px 0; font-size: 22px; color: #0f172a; }
        .card { background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.04); margin-bottom: 24px; }
        .grid-2 { display: grid; grid-template-columns: 1.1fr 0.9fr; gap: 24px; }
        @media (max-width: 900px) { .grid-2 { grid-template-columns: 1fr; } }

        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 13px; font-weight: 700; color: #334155; margin-bottom: 6px; }
        .form-control { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 14px; box-sizing: border-box; }
        .drop-zone { border: 2px dashed #38bdf8; background: #f0f9ff; border-radius: 14px; padding: 26px 20px; text-align: center; }
        .btn-primary { background: #0284c7; color: #fff; padding: 12px 20px; border-radius: 10px; border: none; font-weight: 600; cursor: pointer; width: 100%; display: flex; justify-content: center; align-items: center; gap: 8px; font-size: 14px; }
        .btn-primary:hover { background: #0369a1; }

        .sample-table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 10px; }
        .sample-table th, .sample-table td { border: 1px solid #cbd5e1; padding: 8px; text-align: left; }
        .sample-table th { background: #f1f5f9; color: #1e293b; }

        .log-box { max-height: 280px; overflow-y: auto; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; font-size: 13px; }
        .log-item { padding: 8px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; gap: 10px; }
        .log-item:last-child { border-bottom: none; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <h1>Import Data Excel Siswa (Auto-Split NIS/NISN & TTL)</h1>
        <small style="color: #64748b;">Unggah data siswa dari Excel (.xlsx / .csv). Sistem otomatis memecah kolom NIS/NISN dan Tempat, Tanggal Lahir ke database.</small>
    </div>

    <?php if (!empty($pesan)): ?>
        <div style="padding: 14px 20px; border-radius: 10px; margin-bottom: 20px; font-size: 14px; background: <?= $tipe_pesan === 'success' ? '#dcfce7' : '#fee2e2'; ?>; color: <?= $tipe_pesan === 'success' ? '#166534' : '#991b1b'; ?>;">
            <?= $pesan; ?>
        </div>
    <?php endif; ?>

    <div class="grid-2">
        <!-- FORM UPLOAD EXCEL -->
        <div class="card">
            <h3 style="margin-top: 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="file-spreadsheet" style="color: #16a34a;"></i> Unggah File Excel / CSV
            </h3>

            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label>Target Tahun Ajaran *</label>
                    <select name="tahun_ajaran_id" required class="form-control">
                        <?php foreach ($list_ta as $ta): ?>
                            <option value="<?= $ta['id']; ?>" <?= ($selected_ta_id == $ta['id']) ? 'selected' : ''; ?>>
                                <?= $ta['tahun']; ?> - <?= $ta['semester']; ?> <?= $ta['is_aktif'] ? '(Aktif)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Kelas Default (Opsional jika di Excel tidak ada kolom Kelas)</label>
                    <input type="text" name="kelas_default" placeholder="Contoh: X IPA 1" class="form-control">
                </div>

                <div class="form-group">
                    <div class="drop-zone">
                        <i data-lucide="upload-cloud" style="width: 36px; height: 36px; color: #0284c7; margin-bottom: 8px;"></i>
                        <div style="font-weight: 700; color: #0f172a; margin-bottom: 4px;">Pilih File Excel (.xlsx) atau CSV (.csv)</div>
                        <p style="font-size: 12px; color: #64748b; margin: 0 0 12px 0;">Mendukung pemisahan otomatis kolom gabungan seperti NIS/NISN dan Tempat Tanggal Lahir</p>
                        <input type="file" name="file_excel" accept=".xlsx,.csv" required style="background: #fff; padding: 8px; border-radius: 8px; border: 1px solid #bae6fd; max-width: 100%;">
                    </div>
                </div>

                <button type="submit" name="import_excel" class="btn-primary">
                    <i data-lucide="database"></i> Proses & Simpan ke Database
                </button>
            </form>
        </div>

        <!-- PANDUAN FORMAT KOLOM -->
        <div class="card">
            <h3 style="margin-top: 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                <i data-lucide="sparkles" style="color: #0284c7;"></i> Contoh Format Excel yang Didukung
            </h3>
            <p style="font-size: 13px; color: #475569; margin-top: 0;">
                Anda tidak perlu mengubah format Excel lama secara manual. Sistem otomatis mengenali kolom gabungan berikut:
            </p>

            <div style="overflow-x: auto;">
                <table class="sample-table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Tempat Tanggal Lahir</th>
                            <th>NIS/NISN</th>
                            <th>Alamat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Ahmad Rizky Pratama</td>
                            <td>Banda Aceh, 14 Mei 2008</td>
                            <td>2026001 / 0012345678</td>
                            <td>Jl. T. Nyak Arief</td>
                        </tr>
                        <tr>
                            <td>Siti Nur Halizah</td>
                            <td>Sabang, 20-11-2008</td>
                            <td>2026002 - 0087654321</td>
                            <td>Jl. Diponegoro</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div style="margin-top: 14px; font-size: 12.5px; color: #475569; background: #f8fafc; padding: 12px; border-radius: 10px; border: 1px solid #e2e8f0;">
                <strong>Hasil Pemisahan Otomatis ke Database:</strong>
                <ul style="margin: 6px 0 0 0; padding-left: 18px; line-height: 1.6;">
                    <li><code>2026001 / 0012345678</code> $\rightarrow$ Kolom <strong>nis</strong>: <code>2026001</code>, Kolom <strong>nisn</strong>: <code>0012345678</code></li>
                    <li><code>Banda Aceh, 14 Mei 2008</code> $\rightarrow$ Kolom <strong>tempat_lahir</strong>: <code>Banda Aceh</code>, Kolom <strong>tanggal_lahir</strong>: <code>2008-05-14</code></li>
                    <li>Jika ke depannya Anda menambahkan kolom <code>username_belajar_id</code>, <code>password_belajar_id</code>, <code>username_erapor</code>, dan <code>password_erapor</code> di Excel lalu mengunggahnya ulang, data akun siswa akan langsung ter-update tanpa menduplikasi data siswa.</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- HASIL LOG PEMISAHAN & IMPORT -->
    <?php if (!empty($log_import)): ?>
        <div class="card">
            <h3 style="margin-top: 0; margin-bottom: 12px;">Hasil Pemisahan Data & Penyimpanan Database:</h3>
            <div class="log-box">
                <?php foreach ($log_import as $item): ?>
                    <div class="log-item">
                        <strong><?= htmlspecialchars($item['nama']); ?></strong>
                        <span style="color: <?= $item['status'] === 'ok' ? '#16a34a' : '#dc2626'; ?>; font-family: monospace;">
                            <?= $item['status'] === 'ok' ? '✓ ' . htmlspecialchars($item['info']) : '✕ ' . htmlspecialchars($item['info']); ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    lucide.createIcons();
</script>
</body>
</html>