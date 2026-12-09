<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/admin/config/koneksi.php';
require_once __DIR__ . '/admin/config/pengaduan_schema.php';
require_once __DIR__ . '/admin/config/wa_helper.php';

ensurePengaduanTables($koneksi);

// Ambil daftar Guru BK aktif
$daftarGuruBk = [];
$guruBkById = [];
$resBk = mysqli_query($koneksi, "SELECT * FROM guru_bk WHERE aktif = 1 ORDER BY id ASC");
if ($resBk) {
    while ($bk = mysqli_fetch_assoc($resBk)) {
        $daftarGuruBk[] = $bk;
        $guruBkById[(int)$bk['id']] = $bk;
    }
}

$error_msg = '';
$form_old = [
    'is_anonim'     => 0,
    'nama_pelapor'  => '',
    'email_pelapor' => '',
    'no_wa_pelapor' => '',
    'peran_pelapor' => 'Siswa',
    'kelas'         => '',
    'kategori'      => 'Konseling Pribadi / Sosial',
    'urgensi'       => 'Normal',
    'tujuan'        => 'Guru BK & Admin',
    'guru_bk_id'    => '',
    'judul'         => '',
    'isi_pengaduan' => ''
];

// Helper URL admin untuk dikirimkan ke WA Guru BK agar bisa langsung membuka web
if (!function_exists('getAdminPengaduanUrl')) {
    function getAdminPengaduanUrl($nomorTiket) {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $baseDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/layanan-pengaduan.php')), '/');
        return $protocol . '://' . $host . $baseDir . '/admin/index.php?page=layanan_pengaduan&tiket=' . urlencode($nomorTiket);
    }
}

// Proses Pengiriman Form Pengaduan Web (PRG Pattern)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_pengaduan'])) {
    $form_old['is_anonim']     = isset($_POST['is_anonim']) ? 1 : 0;
    $form_old['nama_pelapor']  = trim($_POST['nama_pelapor'] ?? '');
    $form_old['email_pelapor'] = trim($_POST['email_pelapor'] ?? '');
    $form_old['no_wa_pelapor'] = trim($_POST['no_wa_pelapor'] ?? '');
    $form_old['peran_pelapor'] = trim($_POST['peran_pelapor'] ?? 'Siswa');
    $form_old['kelas']         = trim($_POST['kelas'] ?? '');
    $form_old['kategori']      = trim($_POST['kategori'] ?? 'Konseling Pribadi / Sosial');
    $form_old['urgensi']       = trim($_POST['urgensi'] ?? 'Normal');
    $form_old['tujuan']        = trim($_POST['tujuan'] ?? 'Guru BK & Admin');
    $form_old['guru_bk_id']    = !empty($_POST['guru_bk_id']) ? (int)$_POST['guru_bk_id'] : null;
    $form_old['judul']         = trim($_POST['judul'] ?? '');
    $form_old['isi_pengaduan'] = trim($_POST['isi_pengaduan'] ?? '');

    if ($form_old['is_anonim'] === 1 && $form_old['nama_pelapor'] === '') {
        $form_old['nama_pelapor'] = 'Anonim';
    }

    $allowedPeran   = ['Siswa', 'Orang Tua / Wali', 'Guru / Tendik', 'Masyarakat Umum'];
    $allowedKat     = ['Bullying / Perundungan', 'Konseling Pribadi / Sosial', 'Masalah Belajar / Akademik', 'Kedisiplinan', 'Fasilitas & Keamanan', 'Pelayanan Sekolah', 'Lainnya'];
    $allowedUrgensi = ['Normal', 'Penting', 'Darurat'];
    $allowedTujuan  = ['Guru BK', 'Admin Sekolah', 'Guru BK & Admin'];

    if (!in_array($form_old['peran_pelapor'], $allowedPeran, true)) $form_old['peran_pelapor'] = 'Siswa';
    if (!in_array($form_old['kategori'], $allowedKat, true)) $form_old['kategori'] = 'Lainnya';
    if (!in_array($form_old['urgensi'], $allowedUrgensi, true)) $form_old['urgensi'] = 'Normal';
    if (!in_array($form_old['tujuan'], $allowedTujuan, true)) $form_old['tujuan'] = 'Guru BK & Admin';

    if ($form_old['is_anonim'] === 0 && empty($form_old['nama_pelapor'])) {
        $error_msg = 'Mohon isi Nama Pelapor atau centang opsi Kirim sebagai Anonim.';
    } elseif (!empty($form_old['email_pelapor']) && !filter_var($form_old['email_pelapor'], FILTER_VALIDATE_EMAIL)) {
        $error_msg = 'Format email tidak valid.';
    } elseif (empty($form_old['judul']) || empty($form_old['isi_pengaduan'])) {
        $error_msg = 'Judul dan Kronologi / Isi Pengaduan wajib diisi.';
    } else {
        // Upload lampiran opsional
        $lampiranName = null;
        if (isset($_FILES['lampiran']) && $_FILES['lampiran']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['lampiran']['error'] !== UPLOAD_ERR_OK) {
                $error_msg = 'Gagal mengunggah file lampiran.';
            } else {
                $ext = strtolower(pathinfo($_FILES['lampiran']['name'], PATHINFO_EXTENSION));
                $allowedExt = ['jpg', 'jpeg', 'png', 'pdf'];
                if (!in_array($ext, $allowedExt, true)) {
                    $error_msg = 'Format lampiran harus berupa JPG, JPEG, PNG, atau PDF.';
                } elseif ($_FILES['lampiran']['size'] > 5 * 1024 * 1024) {
                    $error_msg = 'Ukuran file lampiran maksimal 5 MB.';
                } else {
                    $targetDir = __DIR__ . '/uploads/pengaduan/';
                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }
                    $lampiranName = 'pgd_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (!move_uploaded_file($_FILES['lampiran']['tmp_name'], $targetDir . $lampiranName)) {
                        $error_msg = 'Gagal menyimpan file lampiran di server.';
                        $lampiranName = null;
                    }
                }
            }
        }

        if ($error_msg === '') {
            $nomor_tiket = generateTiketPengaduan($koneksi);
            $guruBkVal = $form_old['guru_bk_id'];

            $stmt = mysqli_prepare(
                $koneksi,
                "INSERT INTO pengaduan
                 (nomor_tiket, is_anonim, nama_pelapor, email_pelapor, no_wa_pelapor, peran_pelapor, kelas, kategori, urgensi, tujuan, guru_bk_id, judul, isi_pengaduan, lampiran, jalur, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Web', 'Baru')"
            );
            mysqli_stmt_bind_param(
                $stmt,
                "sissssssssisss",
                $nomor_tiket,
                $form_old['is_anonim'],
                $form_old['nama_pelapor'],
                $form_old['email_pelapor'],
                $form_old['no_wa_pelapor'],
                $form_old['peran_pelapor'],
                $form_old['kelas'],
                $form_old['kategori'],
                $form_old['urgensi'],
                $form_old['tujuan'],
                $guruBkVal,
                $form_old['judul'],
                $form_old['isi_pengaduan'],
                $lampiranName
            );

            if (mysqli_stmt_execute($stmt)) {
                $newId = mysqli_insert_id($koneksi);
                mysqli_stmt_close($stmt);

                // Jika WA Gateway otomatis aktif dan tujuan melibatkan Guru BK, kirim notifikasi ke WA Guru BK
                if ($form_old['tujuan'] !== 'Admin Sekolah') {
                    $targetWa = '';
                    if ($guruBkVal && isset($guruBkById[$guruBkVal])) {
                        $targetWa = $guruBkById[$guruBkVal]['no_wa'];
                    } elseif (!empty($daftarGuruBk)) {
                        $targetWa = $daftarGuruBk[0]['no_wa'];
                    }

                    $dataForWa = array_merge($form_old, ['nomor_tiket' => $nomor_tiket]);
                    $waMsg = buildWaNotifGuruBkMessage($dataForWa, getAdminPengaduanUrl($nomor_tiket));
                    $waRes = kirimNotifikasiWaGateway($koneksi, $targetWa, $waMsg);

                    $waFlag = $waRes['success'] ? 1 : 0;
                    $waLog  = $waRes['message'];
                    $stmtWa = mysqli_prepare($koneksi, "UPDATE pengaduan SET wa_notif_terkirim = ?, wa_notif_log = ? WHERE id = ?");
                    mysqli_stmt_bind_param($stmtWa, "isi", $waFlag, $waLog, $newId);
                    mysqli_stmt_execute($stmtWa);
                    mysqli_stmt_close($stmtWa);
                }

                header("Location: layanan-pengaduan.php?tab=cek&tiket=" . urlencode($nomor_tiket) . "&submitted=1");
                exit;
            } else {
                $error_msg = 'Gagal menyimpan pengaduan. Silakan coba lagi.';
                mysqli_stmt_close($stmt);
            }
        }
    }
}

// Parameter Tab & Pencarian Tiket
$tiket_query = strtoupper(trim($_GET['tiket'] ?? ''));
$is_submitted = isset($_GET['submitted']) && $_GET['submitted'] === '1';
$tabParam = $_GET['tab'] ?? '';
if ($tabParam === 'wa') {
    $active_tab = 'wa';
} elseif ($tabParam === 'cek' || !empty($tiket_query)) {
    $active_tab = 'cek';
} else {
    $active_tab = 'web';
}

$tiket_data = null;
$tiket_not_found = false;
if (!empty($tiket_query)) {
    $stmtCari = mysqli_prepare(
        $koneksi,
        "SELECT p.*, gb.nama AS nama_guru_bk, gb.no_wa AS wa_guru_bk
         FROM pengaduan p
         LEFT JOIN guru_bk gb ON p.guru_bk_id = gb.id
         WHERE p.nomor_tiket = ?
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmtCari, "s", $tiket_query);
    mysqli_stmt_execute($stmtCari);
    $resCari = mysqli_stmt_get_result($stmtCari);
    if ($resCari && mysqli_num_rows($resCari) > 0) {
        $tiket_data = mysqli_fetch_assoc($resCari);
    } else {
        $tiket_not_found = true;
    }
    mysqli_stmt_close($stmtCari);
}

$defaultBkPhone = !empty($daftarGuruBk) ? $daftarGuruBk[0]['no_wa'] : '6287883891042';
$defaultBkName  = !empty($daftarGuruBk) ? $daftarGuruBk[0]['nama'] : 'Guru BK SMAN 8 Banda Aceh';

$page_title = "Layanan Pengaduan & BK";
$current_page = "layanan-pengaduan";
include 'includes/header.php';
?>

<style>
    .pengaduan-section {
        padding: 56px 0 80px;
        background-color: #FAFCFF;
    }
    .pgd-tabs {
        display: flex;
        gap: 12px;
        margin-bottom: 28px;
        flex-wrap: wrap;
    }
    .pgd-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 20px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 0.93rem;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: var(--secondary);
        text-decoration: none;
        transition: var(--transition);
    }
    .pgd-tab-btn:hover {
        border-color: var(--primary);
        color: var(--primary);
    }
    .pgd-tab-btn.active {
        background: linear-gradient(135deg, #FF6B00, var(--primary));
        color: #ffffff;
        border-color: var(--primary);
        box-shadow: 0 6px 16px rgba(230, 81, 0, 0.25);
    }
    .pgd-tab-btn.wa-tab.active {
        background: linear-gradient(135deg, #16a34a, #15803d);
        border-color: #15803d;
        box-shadow: 0 6px 16px rgba(22, 163, 74, 0.25);
    }
    .pgd-layout {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 32px;
        align-items: start;
    }
    .pgd-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 32px;
        box-shadow: var(--shadow-md);
    }
    .pgd-card h2 {
        font-size: 1.4rem;
        font-weight: 800;
        color: var(--dark);
        margin-bottom: 6px;
    }
    .pgd-subtitle {
        color: var(--gray-600);
        font-size: 0.92rem;
        margin-bottom: 24px;
    }
    .form-grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
    }
    .form-group {
        margin-bottom: 18px;
    }
    .form-group label {
        display: block;
        font-weight: 600;
        font-size: 0.9rem;
        color: var(--dark);
        margin-bottom: 6px;
    }
    .form-group label .req {
        color: #dc2626;
    }
    .form-control {
        width: 100%;
        padding: 11px 14px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        font-family: inherit;
        font-size: 0.94rem;
        color: var(--dark);
        background: #ffffff;
    }
    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(230, 81, 0, 0.12);
    }
    .anon-toggle {
        display: flex;
        align-items: center;
        gap: 10px;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        padding: 12px 16px;
        border-radius: 10px;
        margin-bottom: 18px;
        cursor: pointer;
        font-weight: 600;
        font-size: 0.9rem;
        color: #9a3412;
    }
    .btn-pgd-submit {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        background: linear-gradient(135deg, #FF6B00, var(--primary));
        color: #ffffff;
        border: none;
        padding: 13px 26px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 0.96rem;
        cursor: pointer;
        text-decoration: none;
        transition: var(--transition);
    }
    .btn-pgd-submit:hover {
        background: var(--primary-hover);
        transform: translateY(-1px);
    }
    .btn-wa-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        background: #16a34a;
        color: #ffffff;
        border: none;
        padding: 11px 20px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 0.92rem;
        cursor: pointer;
        text-decoration: none;
        transition: var(--transition);
    }
    .btn-wa-action:hover {
        background: #15803d;
        color: #ffffff;
    }
    .bk-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
        gap: 16px;
        margin-bottom: 28px;
    }
    .bk-card {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 18px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 12px;
    }
    .bk-card h4 {
        font-size: 1.02rem;
        font-weight: 800;
        color: var(--dark);
        margin-bottom: 3px;
    }
    .bk-card .bk-role {
        font-size: 0.84rem;
        color: var(--primary);
        font-weight: 600;
    }
    .bk-card .bk-schedule {
        font-size: 0.82rem;
        color: var(--gray-600);
        display: flex;
        align-items: center;
        gap: 6px;
        margin-top: 6px;
    }
    .alert-box {
        padding: 14px 18px;
        border-radius: 12px;
        margin-bottom: 22px;
        display: flex;
        align-items: flex-start;
        gap: 12px;
        font-size: 0.92rem;
    }
    .alert-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
    }
    .alert-success-ticket {
        background: #f0fdf4;
        border: 2px solid #86efac;
        border-radius: 14px;
        padding: 22px 24px;
        margin-bottom: 24px;
    }
    .ticket-code-box {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        background: #ffffff;
        border: 2px dashed #16a34a;
        padding: 10px 18px;
        border-radius: 10px;
        margin: 12px 0;
        flex-wrap: wrap;
    }
    .ticket-code-text {
        font-family: 'Courier New', monospace;
        font-size: 1.35rem;
        font-weight: 800;
        letter-spacing: 1.5px;
        color: #15803d;
    }
    .status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 14px;
        border-radius: 999px;
        font-size: 0.82rem;
        font-weight: 700;
    }
    .status-Baru { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
    .status-Ditangani { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
    .status-Dalam { background: #fefce8; color: #a16207; border: 1px solid #fde047; }
    .status-Selesai { background: #ecfdf5; color: #047857; border: 1px solid #6ee7b7; }
    .sidebar-panel {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 24px;
        box-shadow: var(--shadow-sm);
        display: flex;
        flex-direction: column;
        gap: 18px;
    }
    .bk-portal-box {
        background: var(--secondary);
        color: #ffffff;
        border-radius: 12px;
        padding: 18px;
    }
    .bk-portal-box p {
        color: #cbd5e1;
        font-size: 0.86rem;
        margin: 8px 0 14px;
        line-height: 1.55;
    }

    @media (max-width: 900px) {
        .pgd-layout { grid-template-columns: 1fr; }
    }
    @media (max-width: 640px) {
        .form-grid-2 { grid-template-columns: 1fr; }
        .pgd-card { padding: 22px 18px; }
    }
</style>

<!-- PAGE BANNER -->
<section class="page-banner">
    <div class="container">
        <div class="breadcrumb">
            <a href="index.php">Beranda</a>
            <i data-lucide="chevron-right" style="width: 14px; height: 14px;"></i>
            <span>Layanan Pengaduan</span>
        </div>
        <h1 class="page-title">Layanan Pengaduan &amp; Bimbingan Konseling</h1>
    </div>
</section>

<section class="pengaduan-section">
    <div class="container">
        <div class="pgd-tabs">
            <a href="layanan-pengaduan.php" class="pgd-tab-btn <?= $active_tab === 'web' ? 'active' : ''; ?>">
                <i data-lucide="file-warning" style="width: 18px; height: 18px;"></i>
                <span>Buat Pengaduan (Web)</span>
            </a>
            <a href="layanan-pengaduan.php?tab=wa" class="pgd-tab-btn wa-tab <?= $active_tab === 'wa' ? 'active' : ''; ?>">
                <i data-lucide="message-circle" style="width: 18px; height: 18px;"></i>
                <span>Pengaduan via WA Guru BK</span>
            </a>
            <a href="layanan-pengaduan.php?tab=cek" class="pgd-tab-btn <?= $active_tab === 'cek' ? 'active' : ''; ?>">
                <i data-lucide="ticket" style="width: 18px; height: 18px;"></i>
                <span>Cek Tiket &amp; Tanggapan</span>
            </a>
        </div>

        <div class="pgd-layout">
            <!-- KOLOM KIRI -->
            <div>
                <?php if ($active_tab === 'web'): ?>
                    <div class="pgd-card">
                        <h2>Formulir Pengaduan &amp; Konseling</h2>
                        <p class="pgd-subtitle">
                            Sampaikan laporan atau permasalahan Anda secara aman dan rahasia. Laporan dapat ditujukan langsung kepada <strong>Guru BK</strong> maupun <strong>Admin Sekolah</strong>.
                        </p>

                        <?php if (!empty($error_msg)): ?>
                            <div class="alert-box alert-error">
                                <i data-lucide="alert-circle" style="width: 20px; height: 20px; flex-shrink: 0;"></i>
                                <div><?= htmlspecialchars($error_msg); ?></div>
                            </div>
                        <?php endif; ?>

                        <form action="layanan-pengaduan.php" method="POST" enctype="multipart/form-data">
                            <label class="anon-toggle">
                                <input type="checkbox" id="isAnonimCheck" name="is_anonim" value="1" <?= $form_old['is_anonim'] ? 'checked' : ''; ?> onchange="toggleAnonimMode()">
                                <span>Rahasiakan identitas saya (Kirim sebagai Anonim)</span>
                            </label>

                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="nama_pelapor">Nama Pelapor <span class="req" id="namaReqStar">*</span></label>
                                    <input type="text" id="nama_pelapor" name="nama_pelapor" class="form-control"
                                           value="<?= htmlspecialchars($form_old['nama_pelapor']); ?>"
                                           placeholder="Nama lengkap Anda">
                                </div>
                                <div class="form-group">
                                    <label for="no_wa_pelapor">No. WhatsApp / HP</label>
                                    <input type="text" id="no_wa_pelapor" name="no_wa_pelapor" class="form-control"
                                           value="<?= htmlspecialchars($form_old['no_wa_pelapor']); ?>"
                                           placeholder="Contoh: 081234567890 (opsional)">
                                </div>
                            </div>

                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="email_pelapor">Email Pelapor</label>
                                    <input type="email" id="email_pelapor" name="email_pelapor" class="form-control"
                                           value="<?= htmlspecialchars($form_old['email_pelapor']); ?>"
                                           placeholder="Opsional (untuk notifikasi balasan)">
                                </div>
                                <div class="form-group">
                                    <label for="peran_pelapor">Status &amp; Kelas (jika siswa)</label>
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                                        <select id="peran_pelapor" name="peran_pelapor" class="form-control">
                                            <?php foreach (['Siswa', 'Orang Tua / Wali', 'Guru / Tendik', 'Masyarakat Umum'] as $pr): ?>
                                                <option value="<?= $pr; ?>" <?= $form_old['peran_pelapor'] === $pr ? 'selected' : ''; ?>><?= $pr; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="text" name="kelas" class="form-control" value="<?= htmlspecialchars($form_old['kelas']); ?>" placeholder="Kelas (mis. XI-1)">
                                    </div>
                                </div>
                            </div>

                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="kategori">Kategori Pengaduan <span class="req">*</span></label>
                                    <select id="kategori" name="kategori" class="form-control" required>
                                        <?php foreach (['Konseling Pribadi / Sosial', 'Bullying / Perundungan', 'Masalah Belajar / Akademik', 'Kedisiplinan', 'Fasilitas & Keamanan', 'Pelayanan Sekolah', 'Lainnya'] as $kat): ?>
                                            <option value="<?= $kat; ?>" <?= $form_old['kategori'] === $kat ? 'selected' : ''; ?>><?= $kat; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="urgensi">Tingkat Urgensi <span class="req">*</span></label>
                                    <select id="urgensi" name="urgensi" class="form-control" required>
                                        <option value="Normal" <?= $form_old['urgensi'] === 'Normal' ? 'selected' : ''; ?>>Normal</option>
                                        <option value="Penting" <?= $form_old['urgensi'] === 'Penting' ? 'selected' : ''; ?>>Penting (Perlu Perhatian)</option>
                                        <option value="Darurat" <?= $form_old['urgensi'] === 'Darurat' ? 'selected' : ''; ?>>Darurat (Segera Ditangani)</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="tujuan">Ditujukan Kepada <span class="req">*</span></label>
                                    <select id="tujuan" name="tujuan" class="form-control" required>
                                        <option value="Guru BK & Admin" <?= $form_old['tujuan'] === 'Guru BK & Admin' ? 'selected' : ''; ?>>Guru BK &amp; Admin Sekolah</option>
                                        <option value="Guru BK" <?= $form_old['tujuan'] === 'Guru BK' ? 'selected' : ''; ?>>Khusus Guru BK</option>
                                        <option value="Admin Sekolah" <?= $form_old['tujuan'] === 'Admin Sekolah' ? 'selected' : ''; ?>>Admin Sekolah</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="guru_bk_id">Pilih Guru BK (Opsional)</label>
                                    <select id="guru_bk_id" name="guru_bk_id" class="form-control">
                                        <option value="">-- Semua / Tim Guru BK --</option>
                                        <?php foreach ($daftarGuruBk as $bk): ?>
                                            <option value="<?= (int)$bk['id']; ?>" <?= ((int)$form_old['guru_bk_id'] === (int)$bk['id']) ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($bk['nama']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="judul">Judul / Pokok Pengaduan <span class="req">*</span></label>
                                <input type="text" id="judul" name="judul" class="form-control" required
                                       value="<?= htmlspecialchars($form_old['judul']); ?>"
                                       placeholder="Ringkasan singkat pengaduan Anda">
                            </div>

                            <div class="form-group">
                                <label for="isi_pengaduan">Kronologi / Isi Pengaduan <span class="req">*</span></label>
                                <textarea id="isi_pengaduan" name="isi_pengaduan" rows="5" class="form-control" required
                                          placeholder="Jelaskan kejadian, waktu, pihak terkait, atau hal yang ingin Anda konsultasikan dengan Guru BK / Sekolah..."><?= htmlspecialchars($form_old['isi_pengaduan']); ?></textarea>
                            </div>

                            <div class="form-group">
                                <label for="lampiran">Lampiran Bukti Pendukung (Opsional - JPG/PNG/PDF, maks. 5MB)</label>
                                <input type="file" id="lampiran" name="lampiran" accept=".jpg,.jpeg,.png,.pdf" class="form-control">
                            </div>

                            <button type="submit" name="kirim_pengaduan" class="btn-pgd-submit">
                                <i data-lucide="shield-alert" style="width: 18px; height: 18px;"></i>
                                <span>Kirim Pengaduan &amp; Dapatkan Nomor Tiket</span>
                            </button>
                        </form>
                    </div>

                <?php elseif ($active_tab === 'wa'): ?>
                    <div class="pgd-card">
                        <h2>Pengaduan &amp; Konsultasi via WhatsApp Guru BK</h2>
                        <p class="pgd-subtitle">
                            Anda dapat langsung menghubungi Guru BK SMA Negeri 8 Banda Aceh melalui WhatsApp untuk konsultasi cepat atau penyampaian pengaduan.
                        </p>

                        <h3 style="font-size: 1.05rem; font-weight: 800; margin-bottom: 14px; color: var(--dark);">Daftar Kontak WhatsApp Guru BK</h3>
                        <div class="bk-grid">
                            <?php foreach ($daftarGuruBk as $bk): ?>
                                <?php
                                    $waTemplate = "Assalamu'alaikum Bapak/Ibu " . $bk['nama'] . ",\nSaya ingin menyampaikan pengaduan/konsultasi melalui Layanan BK SMA Negeri 8 Banda Aceh.\n\nNama/Status: ...\nKategori: ...\nPesan: ...";
                                    $waLink = buildWaChatUrl($bk['no_wa'], $waTemplate);
                                ?>
                                <div class="bk-card">
                                    <div>
                                        <h4><?= htmlspecialchars($bk['nama']); ?></h4>
                                        <div class="bk-role"><?= htmlspecialchars($bk['jabatan']); ?></div>
                                        <div class="bk-schedule">
                                            <i data-lucide="clock" style="width: 14px; height: 14px;"></i>
                                            <span><?= htmlspecialchars($bk['jam_layanan']); ?></span>
                                        </div>
                                        <div class="bk-schedule">
                                            <i data-lucide="phone" style="width: 14px; height: 14px;"></i>
                                            <span>+<?= htmlspecialchars(normalizeWaNumber($bk['no_wa'])); ?></span>
                                        </div>
                                    </div>
                                    <a href="<?= htmlspecialchars($waLink); ?>" target="_blank" rel="noopener noreferrer" class="btn-wa-action" style="width: 100%;">
                                        <i data-lucide="message-circle" style="width: 17px; height: 17px;"></i>
                                        <span>Chat WhatsApp</span>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 24px 0;">

                        <h3 style="font-size: 1.05rem; font-weight: 800; margin-bottom: 6px; color: var(--dark);">Buat Format Pesan Pengaduan WA Cepat</h3>
                        <p style="font-size: 0.88rem; color: var(--gray-600); margin-bottom: 16px;">Isi ringkas di bawah ini, lalu klik tombol untuk langsung membuka WhatsApp Guru BK dengan pesan yang sudah tersusun rapi.</p>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label>Pilih Guru BK Tujuan</label>
                                <select id="waGuruTarget" class="form-control">
                                    <?php foreach ($daftarGuruBk as $bk): ?>
                                        <option value="<?= htmlspecialchars(normalizeWaNumber($bk['no_wa'])); ?>" data-nama="<?= htmlspecialchars($bk['nama']); ?>">
                                            <?= htmlspecialchars($bk['nama']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Kategori</label>
                                <select id="waKategori" class="form-control">
                                    <option value="Konseling Pribadi / Sosial">Konseling Pribadi / Sosial</option>
                                    <option value="Bullying / Perundungan">Bullying / Perundungan</option>
                                    <option value="Masalah Belajar / Akademik">Masalah Belajar / Akademik</option>
                                    <option value="Kedisiplinan">Kedisiplinan</option>
                                    <option value="Fasilitas & Keamanan">Fasilitas &amp; Keamanan</option>
                                    <option value="Lainnya">Lainnya</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label>Nama / Kelas (boleh tulis Anonim)</label>
                                <input type="text" id="waNama" class="form-control" placeholder="Contoh: Siswa XI-2 / Anonim">
                            </div>
                            <div class="form-group">
                                <label>Tingkat Urgensi</label>
                                <select id="waUrgensi" class="form-control">
                                    <option value="Normal">Normal</option>
                                    <option value="Penting">Penting</option>
                                    <option value="Darurat">Darurat (Segera)</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Ringkasan Pengaduan / Konsultasi</label>
                            <textarea id="waPesan" rows="4" class="form-control" placeholder="Tuliskan pengaduan atau hal yang ingin dikonsultasikan..."></textarea>
                        </div>
                        <button type="button" onclick="kirimKeWaGuruBk()" class="btn-wa-action">
                            <i data-lucide="send" style="width: 17px; height: 17px;"></i>
                            <span>Kirim Pengaduan via WhatsApp Guru BK</span>
                        </button>
                    </div>

                <?php else: ?>
                    <div class="pgd-card">
                        <h2>Cek Status Tiket &amp; Tanggapan Pengaduan</h2>
                        <p class="pgd-subtitle">
                            Masukkan nomor tiket pengaduan Anda (contoh: <code>PGD-20261209-XXXX</code>) untuk memantau penanganan dari Guru BK atau Admin Sekolah.
                        </p>

                        <?php if ($is_submitted && $tiket_data): ?>
                            <?php
                                $waTargetSubmit = !empty($tiket_data['wa_guru_bk']) ? $tiket_data['wa_guru_bk'] : $defaultBkPhone;
                                $waTextSubmit = buildWaNotifGuruBkMessage($tiket_data, getAdminPengaduanUrl($tiket_data['nomor_tiket']));
                                $waConfirmUrl = buildWaChatUrl($waTargetSubmit, $waTextSubmit);
                            ?>
                            <div class="alert-success-ticket">
                                <div style="display: flex; align-items: center; gap: 10px; color: #166534; font-weight: 800; font-size: 1.05rem;">
                                    <i data-lucide="check-circle-2" style="width: 22px; height: 22px;"></i>
                                    <span>Pengaduan Anda Berhasil Dicatat!</span>
                                </div>
                                <p style="margin-top: 8px; color: #14532d; font-size: 0.92rem;">
                                    Simpan <strong>Nomor Tiket</strong> di bawah ini untuk memantau tanggapan dari Guru BK atau Admin Sekolah.
                                </p>
                                <div class="ticket-code-box">
                                    <span class="ticket-code-text" id="ticketCodePgd"><?= htmlspecialchars($tiket_data['nomor_tiket']); ?></span>
                                    <button type="button" onclick="copyPgdTicket()" style="background: #16a34a; color: #fff; border: none; padding: 6px 14px; border-radius: 6px; font-size: 0.82rem; font-weight: 600; cursor: pointer;">
                                        <span id="copyPgdText">Salin Tiket</span>
                                    </button>
                                </div>
                                <?php if ($tiket_data['tujuan'] !== 'Admin Sekolah'): ?>
                                    <div style="margin-top: 10px;">
                                        <a href="<?= htmlspecialchars($waConfirmUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn-wa-action">
                                            <i data-lucide="message-circle" style="width: 17px; height: 17px;"></i>
                                            <span>Kirim / Konfirmasi Juga ke WA Guru BK</span>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <form action="layanan-pengaduan.php" method="GET" style="display: flex; gap: 10px; margin-bottom: 24px; flex-wrap: wrap;">
                            <input type="hidden" name="tab" value="cek">
                            <input type="text" name="tiket" class="form-control" required
                                   value="<?= htmlspecialchars($tiket_query); ?>"
                                   placeholder="Masukkan Nomor Tiket (contoh: PGD-20261209-ABCD)"
                                   style="flex: 1; min-width: 220px; text-transform: uppercase; font-family: 'Courier New', monospace; font-weight: 700;">
                            <button type="submit" class="btn-pgd-submit">
                                <i data-lucide="search" style="width: 18px; height: 18px;"></i>
                                <span>Cek Tiket</span>
                            </button>
                        </form>

                        <?php if ($tiket_not_found): ?>
                            <div class="alert-box alert-error">
                                <i data-lucide="search-x" style="width: 20px; height: 20px; flex-shrink: 0;"></i>
                                <div>Nomor tiket <strong><?= htmlspecialchars($tiket_query); ?></strong> tidak ditemukan.</div>
                            </div>
                        <?php elseif ($tiket_data): ?>
                            <?php $statusClass = explode(' ', $tiket_data['status'])[0]; ?>
                            <div style="border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden;">
                                <div style="background: #f8fafc; padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                                    <div>
                                        <div style="font-size: 0.78rem; color: var(--gray-600);">Nomor Tiket Pengaduan</div>
                                        <div style="font-family: 'Courier New', monospace; font-size: 1.15rem; font-weight: 800; color: var(--dark);">
                                            <?= htmlspecialchars($tiket_data['nomor_tiket']); ?>
                                        </div>
                                    </div>
                                    <span class="status-pill status-<?= htmlspecialchars($statusClass); ?>">
                                        <?= htmlspecialchars($tiket_data['status']); ?>
                                    </span>
                                </div>

                                <div style="padding: 20px;">
                                    <div class="form-grid-2" style="margin-bottom: 16px; font-size: 0.88rem; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
                                        <div>
                                            <span style="color: var(--gray-600); display: block; font-size: 0.78rem;">Pelapor</span>
                                            <strong><?= !empty($tiket_data['is_anonim']) ? 'Anonim (Dirahasiakan)' : htmlspecialchars($tiket_data['nama_pelapor']); ?></strong>
                                            (<?= htmlspecialchars($tiket_data['peran_pelapor']); ?><?= !empty($tiket_data['kelas']) ? ' - ' . htmlspecialchars($tiket_data['kelas']) : ''; ?>)
                                        </div>
                                        <div>
                                            <span style="color: var(--gray-600); display: block; font-size: 0.78rem;">Kategori &amp; Urgensi</span>
                                            <strong><?= htmlspecialchars($tiket_data['kategori']); ?></strong> &bull; <?= htmlspecialchars($tiket_data['urgensi']); ?>
                                        </div>
                                        <div>
                                            <span style="color: var(--gray-600); display: block; font-size: 0.78rem;">Tujuan Penanganan</span>
                                            <strong><?= htmlspecialchars($tiket_data['tujuan']); ?></strong>
                                            <?= !empty($tiket_data['nama_guru_bk']) ? '(' . htmlspecialchars($tiket_data['nama_guru_bk']) . ')' : ''; ?>
                                        </div>
                                        <div>
                                            <span style="color: var(--gray-600); display: block; font-size: 0.78rem;">Tanggal Laporan</span>
                                            <strong><?= date('d M Y, H:i', strtotime($tiket_data['created_at'])); ?> WIB</strong>
                                        </div>
                                    </div>

                                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin-bottom: 18px;">
                                        <div style="font-size: 0.82rem; font-weight: 700; color: var(--gray-600); text-transform: uppercase; margin-bottom: 6px;">
                                            <?= htmlspecialchars($tiket_data['judul']); ?>
                                        </div>
                                        <div style="line-height: 1.7; color: var(--dark);">
                                            <?= nl2br(htmlspecialchars($tiket_data['isi_pengaduan'])); ?>
                                        </div>
                                        <?php if (!empty($tiket_data['lampiran'])): ?>
                                            <div style="margin-top: 12px;">
                                                <a href="uploads/pengaduan/<?= htmlspecialchars($tiket_data['lampiran']); ?>" target="_blank" style="color: var(--primary); font-weight: 600; font-size: 0.86rem; text-decoration: underline;">
                                                    Lihat Lampiran Bukti
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <?php if (!empty($tiket_data['tanggapan'])): ?>
                                        <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-left: 5px solid #16a34a; border-radius: 10px; padding: 16px 18px;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                                                <strong style="color: #166534;">Tanggapan Resmi (<?= htmlspecialchars($tiket_data['ditanggapi_oleh_role'] ?? 'Guru BK / Admin'); ?>)</strong>
                                                <?php if (!empty($tiket_data['ditanggapi_pada'])): ?>
                                                    <span style="font-size: 0.8rem; color: #15803d;">
                                                        <?= date('d M Y, H:i', strtotime($tiket_data['ditanggapi_pada'])); ?> WIB
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="color: #0f172a; line-height: 1.7;">
                                                <?= nl2br(htmlspecialchars($tiket_data['tanggapan'])); ?>
                                            </div>
                                            <?php if (!empty($tiket_data['ditanggapi_oleh_nama'])): ?>
                                                <div style="margin-top: 10px; font-size: 0.82rem; color: #166534; font-weight: 600;">
                                                    Ditanggapi oleh: <?= htmlspecialchars($tiket_data['ditanggapi_oleh_nama']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div style="background: #fff7ed; border: 1px solid #fed7aa; border-left: 5px solid #e65100; border-radius: 10px; padding: 14px 18px; color: #9a3412; font-size: 0.92rem;">
                                            <strong>Status: <?= htmlspecialchars($tiket_data['status']); ?>.</strong> Laporan Anda sedang dalam antrean peninjauan oleh Guru BK / Admin Sekolah.
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- KOLOM KANAN: INFO & PORTAL GURU BK -->
            <aside class="sidebar-panel">
                <div>
                    <h3 style="font-size: 1.1rem; font-weight: 800; color: var(--dark); margin-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="shield-check" style="width: 20px; height: 20px; color: var(--primary);"></i>
                        Jaminan Kerahasiaan
                    </h3>
                    <p style="font-size: 0.9rem; color: var(--gray-600); line-height: 1.6;">
                        Seluruh pengaduan dan sesi konseling ditangani secara profesional oleh Guru Bimbingan Konseling (BK) dan Tim Sekolah dengan menjaga kerahasiaan pelapor.
                    </p>
                </div>

                <div style="border-top: 1px solid #e2e8f0; padding-top: 16px;">
                    <h4 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 8px;">Konsultasi Cepat WhatsApp</h4>
                    <p style="font-size: 0.86rem; color: var(--gray-600); margin-bottom: 12px;">
                        Butuh respons cepat dari Guru BK? Hubungi langsung via WhatsApp:
                    </p>
                    <a href="<?= htmlspecialchars(buildWaChatUrl($defaultBkPhone, "Assalamu'alaikum " . $defaultBkName . ", saya ingin berkonsultasi / menyampaikan pengaduan.")); ?>"
                       target="_blank" rel="noopener noreferrer" class="btn-wa-action" style="width: 100%;">
                        <i data-lucide="message-circle" style="width: 17px; height: 17px;"></i>
                        <span>Hubungi WA Guru BK</span>
                    </a>
                </div>

                <div class="bk-portal-box">
                    <strong style="font-size: 0.96rem; display: flex; align-items: center; gap: 8px;">
                        <i data-lucide="log-in" style="width: 18px; height: 18px; color: var(--accent);"></i>
                        Akses Guru BK &amp; Admin (Web)
                    </strong>
                    <p>
                        Guru BK dapat masuk ke Portal Web menggunakan akun Guru BK untuk melihat, menindaklanjuti, dan mencatat hasil konseling pengaduan.
                    </p>
                    <a href="admin/login.php" style="display: inline-flex; align-items: center; gap: 6px; background: var(--primary); color: #fff; padding: 9px 16px; border-radius: 8px; font-weight: 600; font-size: 0.86rem; text-decoration: none;">
                        <span>Login Portal Guru BK / Admin</span>
                        <i data-lucide="arrow-right" style="width: 15px; height: 15px;"></i>
                    </a>
                </div>
            </aside>
        </div>
    </div>
</section>

<script>
function toggleAnonimMode() {
    const cb = document.getElementById('isAnonimCheck');
    const namaInput = document.getElementById('nama_pelapor');
    const star = document.getElementById('namaReqStar');
    if (!cb || !namaInput) return;

    if (cb.checked) {
        if (!namaInput.value.trim()) {
            namaInput.value = 'Anonim';
        }
        namaInput.readOnly = true;
        namaInput.style.background = '#f1f5f9';
        if (star) star.style.display = 'none';
    } else {
        if (namaInput.value.trim() === 'Anonim') {
            namaInput.value = '';
        }
        namaInput.readOnly = false;
        namaInput.style.background = '#ffffff';
        if (star) star.style.display = 'inline';
    }
}

function copyPgdTicket() {
    const codeEl = document.getElementById('ticketCodePgd');
    const txtEl  = document.getElementById('copyPgdText');
    if (!codeEl) return;
    navigator.clipboard.writeText(codeEl.textContent.trim()).then(() => {
        if (txtEl) {
            txtEl.textContent = 'Tersalin!';
            setTimeout(() => { txtEl.textContent = 'Salin Tiket'; }, 2000);
        }
    });
}

function kirimKeWaGuruBk() {
    const targetSelect = document.getElementById('waGuruTarget');
    const phone = targetSelect ? targetSelect.value : '';
    const guruNama = targetSelect && targetSelect.selectedOptions[0] ? targetSelect.selectedOptions[0].dataset.nama : 'Guru BK';
    const kategori = document.getElementById('waKategori')?.value || 'Pengaduan';
    const nama = document.getElementById('waNama')?.value.trim() || 'Anonim';
    const urgensi = document.getElementById('waUrgensi')?.value || 'Normal';
    const pesan = document.getElementById('waPesan')?.value.trim() || '';

    if (!pesan) {
        alert('Mohon tulis ringkasan pengaduan atau konsultasi terlebih dahulu.');
        return;
    }
    if (!phone) {
        alert('Nomor WhatsApp Guru BK belum tersedia.');
        return;
    }

    const text = "Assalamu'alaikum Bapak/Ibu " + guruNama + ",\n"
        + "*[LAYANAN PENGADUAN / BK SMAN 8 BANDA ACEH]*\n"
        + "Pelapor: " + nama + "\n"
        + "Kategori: " + kategori + "\n"
        + "Urgensi: " + urgensi + "\n"
        + "Isi Pengaduan:\n" + pesan;

    window.open('https://wa.me/' + phone + '?text=' + encodeURIComponent(text), '_blank', 'noopener,noreferrer');
}

document.addEventListener('DOMContentLoaded', toggleAnonimMode);
</script>

<?php include 'includes/footer.php'; ?>
