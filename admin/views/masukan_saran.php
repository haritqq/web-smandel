<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/masukan_schema.php';
require_once __DIR__ . '/../config/mailer.php';

ensureMasukanSaranTables($koneksi);

$currentRole  = $_SESSION['admin_role'] ?? 'Administrator';
$isGuruBkRole = (strcasecmp($currentRole, 'Guru BK') === 0);

$success_msg = '';
$warning_msg = '';
$error_msg   = '';

// Helper URL publik untuk tautan tiket di email
function getPublicTicketUrl($nomorTiket) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'));
    $rootDir = preg_replace('#/admin/?$#', '', $scriptDir);
    return $protocol . '://' . $host . rtrim($rootDir, '/') . '/masukan-saran.php?tab=cek&tiket=' . urlencode($nomorTiket);
}

// --- PROSES POST ACTIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. SIMPAN BALASAN ADMIN (+ OPSIONAL KIRIM EMAIL)
    if (isset($_POST['simpan_balasan'])) {
        $idMasukan    = (int)($_POST['masukan_id'] ?? 0);
        $balasan      = trim($_POST['balasan_admin'] ?? '');
        $statusBaru   = trim($_POST['status'] ?? 'Dibalas');
        $kirimEmail   = isset($_POST['kirim_email']) && $_POST['kirim_email'] === '1';
        $subjekEmail  = trim($_POST['subjek_email'] ?? '');
        $adminId      = (int)($_SESSION['admin_id'] ?? 0);
        $adminNama    = trim($_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? 'Admin SMAN 8');

        $allowedStatus = ['Menunggu', 'Diproses', 'Dibalas', 'Selesai'];
        if (!in_array($statusBaru, $allowedStatus, true)) {
            $statusBaru = 'Dibalas';
        }

        if ($idMasukan <= 0 || empty($balasan)) {
            $error_msg = 'Isi balasan admin tidak boleh kosong.';
        } else {
            $stmtGet = mysqli_prepare($koneksi, "SELECT * FROM masukan_saran WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtGet, "i", $idMasukan);
            mysqli_stmt_execute($stmtGet);
            $resGet = mysqli_stmt_get_result($stmtGet);
            $rowTiket = $resGet ? mysqli_fetch_assoc($resGet) : null;
            mysqli_stmt_close($stmtGet);

            if (!$rowTiket) {
                $error_msg = 'Data masukan & saran tidak ditemukan.';
            } else {
                $stmtUp = mysqli_prepare(
                    $koneksi,
                    "UPDATE masukan_saran
                     SET balasan_admin = ?, status = ?, dibalas_oleh = ?, nama_admin_pembalas = ?, dibalas_pada = NOW()
                     WHERE id = ?"
                );
                mysqli_stmt_bind_param($stmtUp, "ssisi", $balasan, $statusBaru, $adminId, $adminNama, $idMasukan);
                $updated = mysqli_stmt_execute($stmtUp);
                mysqli_stmt_close($stmtUp);

                if (!$updated) {
                    $error_msg = 'Gagal menyimpan balasan ke database.';
                } else {
                    $rowTiket['status'] = $statusBaru;
                    $success_msg = 'Balasan berhasil disimpan dan kini dapat dilihat pengunjung menggunakan nomor tiket ' . $rowTiket['nomor_tiket'] . '.';

                    if ($kirimEmail) {
                        if (empty($subjekEmail)) {
                            $subjekEmail = 'Balasan Masukan & Saran [' . $rowTiket['nomor_tiket'] . '] - SMA Negeri 8 Banda Aceh';
                        }
                        $ticketUrl = getPublicTicketUrl($rowTiket['nomor_tiket']);
                        $htmlBody  = buildBalasanEmailTemplate($rowTiket, $balasan, $ticketUrl);
                        $mailRes   = kirimEmailBalasan($koneksi, $rowTiket['email'], $rowTiket['nama'], $subjekEmail, $htmlBody);

                        $emailSentFlag = $mailRes['success'] ? 1 : 0;
                        $emailLogMsg   = $mailRes['message'];
                        if ($mailRes['success']) {
                            $stmtMail = mysqli_prepare(
                                $koneksi,
                                "UPDATE masukan_saran SET email_terkirim = 1, email_terkirim_pada = NOW(), email_log = ? WHERE id = ?"
                            );
                            mysqli_stmt_bind_param($stmtMail, "si", $emailLogMsg, $idMasukan);
                            mysqli_stmt_execute($stmtMail);
                            mysqli_stmt_close($stmtMail);
                            $success_msg .= ' Email balasan juga berhasil dikirim ke ' . $rowTiket['email'] . '.';
                        } else {
                            $stmtMail = mysqli_prepare(
                                $koneksi,
                                "UPDATE masukan_saran SET email_log = ? WHERE id = ?"
                            );
                            mysqli_stmt_bind_param($stmtMail, "si", $emailLogMsg, $idMasukan);
                            mysqli_stmt_execute($stmtMail);
                            mysqli_stmt_close($stmtMail);
                            $warning_msg = 'Balasan tersimpan di sistem tiket, namun email belum terkirim: ' . $emailLogMsg;
                        }
                    }
                }
            }
        }
    }

    // 2. HAPUS MASUKAN (Khusus Administrator)
    if (isset($_POST['hapus_masukan']) && !$isGuruBkRole) {
        $idHapus = (int)($_POST['masukan_id'] ?? 0);
        if ($idHapus > 0) {
            $stmtDel = mysqli_prepare($koneksi, "DELETE FROM masukan_saran WHERE id = ?");
            mysqli_stmt_bind_param($stmtDel, "i", $idHapus);
            if (mysqli_stmt_execute($stmtDel)) {
                $success_msg = 'Data masukan & saran berhasil dihapus.';
            } else {
                $error_msg = 'Gagal menghapus data masukan & saran.';
            }
            mysqli_stmt_close($stmtDel);
        }
    }

    // 3. SIMPAN PENGATURAN EMAIL / SMTP (Khusus Administrator)
    if (isset($_POST['simpan_pengaturan_email']) && !$isGuruBkRole) {
        $metode       = ($_POST['metode'] ?? 'smtp') === 'mail' ? 'mail' : 'smtp';
        $smtpHost     = trim($_POST['smtp_host'] ?? '');
        $smtpPort     = (int)($_POST['smtp_port'] ?? 587);
        $smtpEnkripsi = in_array($_POST['smtp_enkripsi'] ?? 'tls', ['tls', 'ssl', 'none'], true) ? $_POST['smtp_enkripsi'] : 'tls';
        $smtpUser     = trim($_POST['smtp_username'] ?? '');
        $smtpPassBaru = $_POST['smtp_password'] ?? '';
        $fromEmail    = trim($_POST['from_email'] ?? '');
        $fromName     = trim($_POST['from_name'] ?? 'SMA Negeri 8 Banda Aceh');

        $currentSettings = getEmailSettings($koneksi);
        $smtpPassFinal = ($smtpPassBaru !== '') ? $smtpPassBaru : ($currentSettings['smtp_password'] ?? '');

        $stmtSet = mysqli_prepare(
            $koneksi,
            "UPDATE pengaturan_email
             SET metode = ?, smtp_host = ?, smtp_port = ?, smtp_enkripsi = ?, smtp_username = ?, smtp_password = ?, from_email = ?, from_name = ?
             WHERE id = 1"
        );
        mysqli_stmt_bind_param(
            $stmtSet,
            "ssisssss",
            $metode,
            $smtpHost,
            $smtpPort,
            $smtpEnkripsi,
            $smtpUser,
            $smtpPassFinal,
            $fromEmail,
            $fromName
        );
        if (mysqli_stmt_execute($stmtSet)) {
            $success_msg = 'Pengaturan email berhasil disimpan.';
        } else {
            $error_msg = 'Gagal menyimpan pengaturan email.';
        }
        mysqli_stmt_close($stmtSet);
    }

    // 4. KIRIM EMAIL UJI COBA (Khusus Administrator)
    if (isset($_POST['kirim_test_email']) && !$isGuruBkRole) {
        $testEmail = trim($_POST['test_email_tujuan'] ?? '');
        if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            $error_msg = 'Alamat email tujuan uji coba tidak valid.';
        } else {
            $htmlTest = "<p>Halo,</p><p>Ini adalah email uji coba dari <strong>Portal Admin SMA Negeri 8 Banda Aceh</strong>. Jika Anda menerima email ini, maka konfigurasi pengiriman email balasan telah berfungsi dengan baik.</p>";
            $resTest = kirimEmailBalasan($koneksi, $testEmail, 'Penguji Email', 'Uji Coba Email Portal SMAN 8 Banda Aceh', $htmlTest);
            if ($resTest['success']) {
                $success_msg = 'Email uji coba berhasil dikirim ke ' . $testEmail . '!';
            } else {
                $error_msg = 'Email uji coba gagal dikirim: ' . $resTest['message'];
            }
        }
    }
}

// --- FILTER, PENCARIAN & PAGINATION ---
$filterStatus   = trim($_GET['status'] ?? '');
$filterKategori = trim($_GET['kategori'] ?? '');
$searchQuery    = trim($_GET['q'] ?? '');

$whereClauses = [];
$bindTypes    = '';
$bindParams   = [];

if (!empty($filterStatus) && in_array($filterStatus, ['Menunggu', 'Diproses', 'Dibalas', 'Selesai'], true)) {
    $whereClauses[] = "status = ?";
    $bindTypes .= 's';
    $bindParams[] = $filterStatus;
}

if (!empty($filterKategori) && in_array($filterKategori, ['Saran', 'Masukan', 'Pengaduan', 'Pertanyaan', 'Apresiasi'], true)) {
    $whereClauses[] = "kategori = ?";
    $bindTypes .= 's';
    $bindParams[] = $filterKategori;
}

if (!empty($searchQuery)) {
    $whereClauses[] = "(nomor_tiket LIKE ? OR nama LIKE ? OR email LIKE ? OR subjek LIKE ?)";
    $like = '%' . $searchQuery . '%';
    $bindTypes .= 'ssss';
    $bindParams[] = $like;
    $bindParams[] = $like;
    $bindParams[] = $like;
    $bindParams[] = $like;
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$limit  = 10;
$p_page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($p_page - 1) * $limit;

// Hitung total hasil filter
$sqlCount = "SELECT COUNT(*) AS total FROM masukan_saran $whereSql";
$stmtCount = mysqli_prepare($koneksi, $sqlCount);
if (!empty($bindParams)) {
    mysqli_stmt_bind_param($stmtCount, $bindTypes, ...$bindParams);
}
mysqli_stmt_execute($stmtCount);
$resCount = mysqli_stmt_get_result($stmtCount);
$totalData = $resCount ? (int)mysqli_fetch_assoc($resCount)['total'] : 0;
mysqli_stmt_close($stmtCount);

$totalPages = max(1, (int)ceil($totalData / $limit));
if ($p_page > $totalPages) {
    $p_page = $totalPages;
    $offset = ($p_page - 1) * $limit;
}

// Ambil data paginated
$sqlList = "SELECT * FROM masukan_saran $whereSql ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmtList = mysqli_prepare($koneksi, $sqlList);
$listTypes = $bindTypes . 'ii';
$listParams = array_merge($bindParams, [$limit, $offset]);
mysqli_stmt_bind_param($stmtList, $listTypes, ...$listParams);
mysqli_stmt_execute($stmtList);
$resList = mysqli_stmt_get_result($stmtList);

$daftarMasukan = [];
$rowsById = [];
if ($resList) {
    while ($r = mysqli_fetch_assoc($resList)) {
        $daftarMasukan[] = $r;
        $rowsById[$r['id']] = $r;
    }
}
mysqli_stmt_close($stmtList);

// Statistik ringkasan keseluruhan
$statTotal = 0;
$statMenunggu = 0;
$statDibalas = 0;
$statEmailTerkirim = 0;
$resStat = mysqli_query(
    $koneksi,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status IN ('Menunggu', 'Diproses') THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status IN ('Dibalas', 'Selesai') THEN 1 ELSE 0 END) AS dibalas,
        SUM(CASE WHEN email_terkirim = 1 THEN 1 ELSE 0 END) AS email_sent
     FROM masukan_saran"
);
if ($resStat && $st = mysqli_fetch_assoc($resStat)) {
    $statTotal = (int)($st['total'] ?? 0);
    $statMenunggu = (int)($st['menunggu'] ?? 0);
    $statDibalas = (int)($st['dibalas'] ?? 0);
    $statEmailTerkirim = (int)($st['email_sent'] ?? 0);
}

$emailSettings = getEmailSettings($koneksi);
$smtpConfigured = (($emailSettings['metode'] ?? 'smtp') === 'mail') || (!empty($emailSettings['smtp_username']) && !empty($emailSettings['smtp_password']));
?>

<style>
    .app-modal {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(2px);
        z-index: 999;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }
    .app-modal.active {
        display: flex;
    }
    .app-modal-content {
        background: #ffffff;
        width: 100%;
        max-width: 720px;
        border-radius: 12px;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15);
        overflow: hidden;
        max-height: 92vh;
        display: flex;
        flex-direction: column;
    }
    .app-modal-header {
        padding: 18px 24px;
        border-bottom: 1px solid var(--border-color);
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #f8fafc;
    }
    .app-modal-body {
        padding: 24px;
        overflow-y: auto;
        flex: 1;
    }
    .badge-ticket {
        display: inline-block;
        font-family: 'Courier New', monospace;
        font-weight: 700;
        font-size: 0.78rem;
        background: #fff7ed;
        color: #c2410c;
        border: 1px solid #fed7aa;
        padding: 3px 8px;
        border-radius: 6px;
    }
    .badge-status {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 600;
    }
    .badge-Menunggu { background: #fff7ed; color: #c2410c; }
    .badge-Diproses { background: #eff6ff; color: #1d4ed8; }
    .badge-Dibalas  { background: #f0fdf4; color: #15803d; }
    .badge-Selesai  { background: #ecfdf5; color: #047857; }
    .badge-kat {
        display: inline-block;
        background: #f1f5f9;
        color: #334155;
        padding: 3px 8px;
        border-radius: 6px;
        font-size: 0.73rem;
        font-weight: 600;
    }
    .filter-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        align-items: center;
        padding: 16px 24px;
        background: #f8fafc;
        border-bottom: 1px solid var(--border-color);
    }
    .filter-input {
        padding: 8px 12px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        background: #fff;
        font-size: 0.85rem;
    }
    .pagination-container {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 16px 24px;
        border-top: 1px solid var(--border-color);
        background: #fff;
    }
    .pagination-btns {
        display: flex;
        gap: 6px;
    }
    .page-link {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 12px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        color: var(--text-main);
        text-decoration: none;
        font-size: 0.85rem;
        font-weight: 500;
        background: #fff;
    }
    .page-link.active {
        background: var(--primary);
        color: #fff;
        border-color: var(--primary);
    }
    .page-link.disabled {
        opacity: 0.5;
        pointer-events: none;
        background: #f1f5f9;
    }
</style>

<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
    <div>
        <h1>Masukan &amp; Saran Pengunjung</h1>
        <p>Pantau aspirasi pengunjung, berikan tanggapan pada tiket, dan kirim balasan langsung ke email pengirim.</p>
    </div>
    <?php if (!$isGuruBkRole): ?>
        <button type="button" onclick="openEmailSettingsModal()" style="display: inline-flex; align-items: center; gap: 8px; background: #0f172a; color: #fff; border: none; padding: 10px 18px; border-radius: 8px; font-weight: 500; cursor: pointer;">
            <i data-lucide="mail-plus" style="width: 18px; height: 18px;"></i>
            <span>Pengaturan Email (SMTP)</span>
        </button>
    <?php endif; ?>
</div>

<?php if (!$smtpConfigured): ?>
    <div style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <span><strong>Info Email:</strong> Konfigurasi SMTP belum diisi. Anda tetap dapat menyimpan balasan ke tiket pengunjung atau membuka email client (<code>mailto:</code>)<?= !$isGuruBkRole ? ', atau klik tombol <strong>Pengaturan Email (SMTP)</strong> untuk mengaktifkan kirim email otomatis' : ''; ?>.</span>
        <?php if (!$isGuruBkRole): ?>
            <button type="button" onclick="openEmailSettingsModal()" style="background: #d97706; color: #fff; border: none; padding: 6px 12px; border-radius: 6px; font-size: 0.8rem; font-weight: 600; cursor: pointer;">Atur SMTP Sekarang</button>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (!empty($success_msg)): ?>
    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
        <?= htmlspecialchars($success_msg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($warning_msg)): ?>
    <div style="background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
        <?= htmlspecialchars($warning_msg); ?>
    </div>
<?php endif; ?>

<?php if (!empty($error_msg)): ?>
    <div style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;">
        <?= htmlspecialchars($error_msg); ?>
    </div>
<?php endif; ?>

<!-- STATISTIK RINGKASAN -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
    <div class="stat-card">
        <div>
            <p>Total Masukan</p>
            <h3><?= $statTotal; ?></h3>
        </div>
        <div class="stat-icon blue">
            <i data-lucide="inbox"></i>
        </div>
    </div>
    <div class="stat-card">
        <div>
            <p>Perlu Ditanggapi</p>
            <h3><?= $statMenunggu; ?></h3>
        </div>
        <div class="stat-icon orange">
            <i data-lucide="clock"></i>
        </div>
    </div>
    <div class="stat-card">
        <div>
            <p>Sudah Dibalas</p>
            <h3><?= $statDibalas; ?></h3>
        </div>
        <div class="stat-icon green">
            <i data-lucide="check-circle-2"></i>
        </div>
    </div>
    <div class="stat-card">
        <div>
            <p>Terkirim via Email</p>
            <h3><?= $statEmailTerkirim; ?></h3>
        </div>
        <div class="stat-icon blue">
            <i data-lucide="send"></i>
        </div>
    </div>
</div>

<!-- TABEL DAFTAR MASUKAN & SARAN -->
<div class="welcome-card" style="padding: 0; overflow: hidden;">
    <div style="padding: 18px 24px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <h3 style="font-size: 1rem; font-weight: 600;">Daftar Masukan &amp; Saran Masuk</h3>
        <span style="font-size: 0.82rem; color: var(--text-muted);">Menampilkan <?= count($daftarMasukan); ?> dari <?= $totalData; ?> data</span>
    </div>

    <form action="index.php" method="GET" class="filter-bar">
        <input type="hidden" name="page" value="masukan_saran">
        <input type="text" name="q" value="<?= htmlspecialchars($searchQuery); ?>" placeholder="Cari nomor tiket, nama, email, subjek..." class="filter-input" style="flex: 1; min-width: 220px;">
        <select name="status" class="filter-input">
            <option value="">Semua Status</option>
            <?php foreach (['Menunggu', 'Diproses', 'Dibalas', 'Selesai'] as $stOpt): ?>
                <option value="<?= $stOpt; ?>" <?= $filterStatus === $stOpt ? 'selected' : ''; ?>><?= $stOpt; ?></option>
            <?php endforeach; ?>
        </select>
        <select name="kategori" class="filter-input">
            <option value="">Semua Kategori</option>
            <?php foreach (['Saran', 'Masukan', 'Pengaduan', 'Pertanyaan', 'Apresiasi'] as $katOpt): ?>
                <option value="<?= $katOpt; ?>" <?= $filterKategori === $katOpt ? 'selected' : ''; ?>><?= $katOpt; ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" style="background: var(--primary); color: #fff; border: none; padding: 8px 16px; border-radius: 8px; font-weight: 500; cursor: pointer;">Filter</button>
        <?php if (!empty($searchQuery) || !empty($filterStatus) || !empty($filterKategori)): ?>
            <a href="index.php?page=masukan_saran" style="color: var(--text-muted); text-decoration: none; font-size: 0.85rem;">Reset</a>
        <?php endif; ?>
    </form>

    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.88rem;">
            <thead>
                <tr style="background: #f8fafc; border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase;">
                    <th style="padding: 14px 20px;">No. Tiket &amp; Waktu</th>
                    <th style="padding: 14px 16px;">Pengirim</th>
                    <th style="padding: 14px 16px;">Kategori &amp; Isi</th>
                    <th style="padding: 14px 16px;">Status &amp; Email</th>
                    <th style="padding: 14px 20px; text-align: center;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($daftarMasukan)): ?>
                    <?php foreach ($daftarMasukan as $row): ?>
                        <?php
                            $snippet = mb_strimwidth(trim($row['pesan']), 0, 95, '...');
                        ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 14px 20px; white-space: nowrap;">
                                <span class="badge-ticket"><?= htmlspecialchars($row['nomor_tiket']); ?></span>
                                <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 6px;">
                                    <?= date('d M Y, H:i', strtotime($row['created_at'])); ?> WIB
                                </div>
                            </td>
                            <td style="padding: 14px 16px;">
                                <div style="font-weight: 600; color: var(--text-main);"><?= htmlspecialchars($row['nama']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= htmlspecialchars($row['email']); ?></div>
                                <div style="font-size: 0.76rem; color: #64748b; margin-top: 2px;">
                                    <?= htmlspecialchars($row['peran']); ?>
                                    <?= !empty($row['no_hp']) ? ' &bull; ' . htmlspecialchars($row['no_hp']) : ''; ?>
                                </div>
                            </td>
                            <td style="padding: 14px 16px; max-width: 320px;">
                                <span class="badge-kat"><?= htmlspecialchars($row['kategori']); ?></span>
                                <div style="font-weight: 600; color: var(--text-main); margin-top: 6px;">
                                    <?= htmlspecialchars($row['subjek']); ?>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 3px;">
                                    <?= htmlspecialchars($snippet); ?>
                                </div>
                            </td>
                            <td style="padding: 14px 16px; white-space: nowrap;">
                                <span class="badge-status badge-<?= htmlspecialchars($row['status']); ?>">
                                    <?= htmlspecialchars($row['status']); ?>
                                </span>
                                <div style="font-size: 0.76rem; margin-top: 6px; color: <?= !empty($row['email_terkirim']) ? '#15803d' : '#64748b'; ?>;">
                                    <?php if (!empty($row['email_terkirim'])): ?>
                                        &#10003; Email terkirim
                                    <?php elseif (!empty($row['balasan_admin'])): ?>
                                        &#9679; Dibalas di tiket
                                    <?php else: ?>
                                        &#9675; Belum dibalas
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="padding: 14px 20px; text-align: center; white-space: nowrap;">
                                <div style="display: inline-flex; gap: 8px; align-items: center;">
                                    <button type="button" onclick="openReplyModal(<?= (int)$row['id']; ?>)" style="background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-weight: 600; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 5px;">
                                        <i data-lucide="reply" style="width: 14px; height: 14px;"></i>
                                        <span><?= !empty($row['balasan_admin']) ? 'Lihat / Edit Balasan' : 'Balas'; ?></span>
                                    </button>
                                    <?php if (!$isGuruBkRole): ?>
                                        <form action="index.php?page=masukan_saran&p=<?= $p_page; ?>" method="POST" onsubmit="return confirm('Yakin ingin menghapus masukan ini?');" style="display: inline;">
                                            <input type="hidden" name="masukan_id" value="<?= (int)$row['id']; ?>">
                                            <button type="submit" name="hapus_masukan" style="background: #fef2f2; color: #ef4444; border: 1px solid #fecaca; padding: 6px 10px; border-radius: 6px; cursor: pointer;" title="Hapus">
                                                <i data-lucide="trash-2" style="width: 15px; height: 15px;"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="padding: 36px; text-align: center; color: var(--text-muted);">
                            Belum ada data masukan &amp; saran yang sesuai.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <?php
            $baseQuery = 'index.php?page=masukan_saran'
                . (!empty($filterStatus) ? '&status=' . urlencode($filterStatus) : '')
                . (!empty($filterKategori) ? '&kategori=' . urlencode($filterKategori) : '')
                . (!empty($searchQuery) ? '&q=' . urlencode($searchQuery) : '');
        ?>
        <div class="pagination-container">
            <span style="font-size: 0.85rem; color: var(--text-muted);">
                Menampilkan <?= ($offset + 1); ?> - <?= min($offset + $limit, $totalData); ?> dari <?= $totalData; ?> data
            </span>
            <div class="pagination-btns">
                <a href="<?= $baseQuery . '&p=' . ($p_page - 1); ?>" class="page-link <?= $p_page <= 1 ? 'disabled' : ''; ?>">Prev</a>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?= $baseQuery . '&p=' . $i; ?>" class="page-link <?= $p_page === $i ? 'active' : ''; ?>"><?= $i; ?></a>
                <?php endfor; ?>
                <a href="<?= $baseQuery . '&p=' . ($p_page + 1); ?>" class="page-link <?= $p_page >= $totalPages ? 'disabled' : ''; ?>">Next</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- MODAL DETAIL & BALAS MASUKAN -->
<div id="replyModal" class="app-modal" onclick="closeReplyModal(event)">
    <div class="app-modal-content" onclick="event.stopPropagation()">
        <div class="app-modal-header">
            <div>
                <h3 style="font-size: 1.08rem; font-weight: 700;">Detail &amp; Balasan Masukan</h3>
                <span id="modalTicketBadge" class="badge-ticket" style="margin-top: 4px;"></span>
            </div>
            <button type="button" onclick="closeReplyModal()" style="background: transparent; border: none; color: var(--text-muted); cursor: pointer;">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="app-modal-body">
            <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 10px; padding: 16px; margin-bottom: 18px;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 0.85rem; margin-bottom: 12px;">
                    <div><span style="color: var(--text-muted);">Pengirim:</span><br><strong id="modalNama"></strong> (<span id="modalPeran"></span>)</div>
                    <div><span style="color: var(--text-muted);">Email &amp; No. HP:</span><br><strong id="modalEmail"></strong> <span id="modalHp"></span></div>
                    <div><span style="color: var(--text-muted);">Kategori:</span><br><strong id="modalKategori"></strong></div>
                    <div><span style="color: var(--text-muted);">Waktu Masuk:</span><br><strong id="modalWaktu"></strong></div>
                </div>
                <div style="border-top: 1px solid #e2e8f0; padding-top: 12px;">
                    <div style="font-size: 0.8rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Subjek: <span id="modalSubjek" style="color: var(--text-main);"></span></div>
                    <div id="modalPesan" style="margin-top: 8px; line-height: 1.65; color: var(--text-main); white-space: pre-wrap;"></div>
                </div>
            </div>

            <div id="modalEmailLogBox" style="display: none; background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; padding: 10px 14px; border-radius: 8px; font-size: 0.82rem; margin-bottom: 16px;"></div>

            <form action="index.php?page=masukan_saran&p=<?= $p_page; ?>" method="POST" style="display: flex; flex-direction: column; gap: 14px;">
                <input type="hidden" name="masukan_id" id="modalMasukanId">

                <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 14px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Status Tiket</label>
                        <select name="status" id="modalStatus" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px; background: #fff;">
                            <option value="Dibalas">Dibalas</option>
                            <option value="Selesai">Selesai</option>
                            <option value="Diproses">Diproses</option>
                            <option value="Menunggu">Menunggu</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Subjek Email Balasan</label>
                        <input type="text" name="subjek_email" id="modalSubjekEmail" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Balasan Admin (Tampil di Tiket &amp; Email)</label>
                    <textarea name="balasan_admin" id="modalBalasan" rows="5" required placeholder="Tulis tanggapan resmi sekolah untuk pengirim..." style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 8px; font-family: inherit;"></textarea>
                </div>

                <label style="display: flex; align-items: center; gap: 8px; font-size: 0.88rem; cursor: pointer; background: #f0fdf4; border: 1px solid #bbf7d0; padding: 10px 14px; border-radius: 8px;">
                    <input type="checkbox" name="kirim_email" value="1" checked>
                    <span>Kirim juga balasan ini ke email pengirim (<strong id="modalEmailTarget"></strong>)</span>
                </label>

                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-top: 6px;">
                    <a id="mailtoFallbackBtn" href="#" target="_blank" style="display: inline-flex; align-items: center; gap: 6px; color: #0284c7; font-size: 0.85rem; font-weight: 600; text-decoration: none;">
                        <i data-lucide="external-link" style="width: 15px; height: 15px;"></i>
                        <span>Atau balas via Aplikasi Email (mailto)</span>
                    </a>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" onclick="closeReplyModal()" style="background: #f1f5f9; color: var(--text-main); border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600;">Tutup</button>
                        <button type="submit" name="simpan_balasan" style="background: var(--primary); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px;">
                            <i data-lucide="send" style="width: 16px; height: 16px;"></i>
                            <span>Simpan &amp; Kirim Balasan</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL PENGATURAN EMAIL (SMTP) -->
<div id="emailSettingsModal" class="app-modal" onclick="closeEmailSettingsModal(event)">
    <div class="app-modal-content" onclick="event.stopPropagation()" style="max-width: 640px;">
        <div class="app-modal-header">
            <h3 style="font-size: 1.08rem; font-weight: 700;">Pengaturan Email Pengirim (SMTP)</h3>
            <button type="button" onclick="closeEmailSettingsModal()" style="background: transparent; border: none; color: var(--text-muted); cursor: pointer;">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="app-modal-body">
            <form action="index.php?page=masukan_saran&p=<?= $p_page; ?>" method="POST" style="display: flex; flex-direction: column; gap: 14px;">
                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Metode Pengiriman</label>
                    <select name="metode" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px; background: #fff;">
                        <option value="smtp" <?= ($emailSettings['metode'] ?? 'smtp') === 'smtp' ? 'selected' : ''; ?>>SMTP Server (Disarankan - Gmail App Password / SMTP Hosting)</option>
                        <option value="mail" <?= ($emailSettings['metode'] ?? '') === 'mail' ? 'selected' : ''; ?>>PHP mail() (Server Hosting)</option>
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 12px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">SMTP Host</label>
                        <input type="text" name="smtp_host" value="<?= htmlspecialchars($emailSettings['smtp_host'] ?? 'smtp.gmail.com'); ?>" placeholder="smtp.gmail.com" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Port</label>
                        <input type="number" name="smtp_port" value="<?= (int)($emailSettings['smtp_port'] ?? 587); ?>" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Enkripsi</label>
                        <select name="smtp_enkripsi" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px; background: #fff;">
                            <option value="tls" <?= ($emailSettings['smtp_enkripsi'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS (587)</option>
                            <option value="ssl" <?= ($emailSettings['smtp_enkripsi'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL (465)</option>
                            <option value="none" <?= ($emailSettings['smtp_enkripsi'] ?? '') === 'none' ? 'selected' : ''; ?>>None</option>
                        </select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">SMTP Username / Email</label>
                        <input type="text" name="smtp_username" value="<?= htmlspecialchars($emailSettings['smtp_username'] ?? ''); ?>" placeholder="sman8bandaaceh01@gmail.com" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">SMTP Password / App Password</label>
                        <input type="password" name="smtp_password" value="" placeholder="<?= !empty($emailSettings['smtp_password']) ? '•••••••• (kosongkan jika tidak diubah)' : 'Masukkan App Password'; ?>" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Nama Pengirim (From Name)</label>
                        <input type="text" name="from_name" value="<?= htmlspecialchars($emailSettings['from_name'] ?? 'SMA Negeri 8 Banda Aceh'); ?>" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Email Pengirim (From Email)</label>
                        <input type="email" name="from_email" value="<?= htmlspecialchars($emailSettings['from_email'] ?? 'sman8bandaaceh01@gmail.com'); ?>" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="submit" name="simpan_pengaturan_email" style="background: var(--primary); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600;">Simpan Pengaturan</button>
                </div>
            </form>

            <hr style="border: 0; border-top: 1px solid var(--border-color); margin: 20px 0;">

            <form action="index.php?page=masukan_saran&p=<?= $p_page; ?>" method="POST" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
                <div style="flex: 1; min-width: 220px;">
                    <label style="display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.85rem;">Uji Coba Kirim Email</label>
                    <input type="email" name="test_email_tujuan" required placeholder="Masukkan email tujuan tes..." style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                </div>
                <button type="submit" name="kirim_test_email" style="background: #16a34a; color: #fff; border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600;">Kirim Email Tes</button>
            </form>
        </div>
    </div>
</div>

<script>
const masukanDataMap = <?= json_encode($rowsById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

function openReplyModal(id) {
    const item = masukanDataMap[id];
    if (!item) return;

    document.getElementById('modalMasukanId').value = item.id;
    document.getElementById('modalTicketBadge').textContent = item.nomor_tiket;
    document.getElementById('modalNama').textContent = item.nama;
    document.getElementById('modalPeran').textContent = item.peran || 'Masyarakat Umum';
    document.getElementById('modalEmail').textContent = item.email;
    document.getElementById('modalHp').textContent = item.no_hp ? ('(' + item.no_hp + ')') : '';
    document.getElementById('modalKategori').textContent = item.kategori;
    document.getElementById('modalWaktu').textContent = item.created_at;
    document.getElementById('modalSubjek').textContent = item.subjek;
    document.getElementById('modalPesan').textContent = item.pesan;
    document.getElementById('modalEmailTarget').textContent = item.email;

    const statusSelect = document.getElementById('modalStatus');
    statusSelect.value = (item.status === 'Menunggu' || item.status === 'Diproses') ? 'Dibalas' : item.status;

    const balasanEl = document.getElementById('modalBalasan');
    balasanEl.value = item.balasan_admin || '';

    const subjekEmail = 'Balasan Masukan & Saran [' + item.nomor_tiket + '] - SMA Negeri 8 Banda Aceh';
    document.getElementById('modalSubjekEmail').value = subjekEmail;

    const logBox = document.getElementById('modalEmailLogBox');
    if (item.email_log) {
        logBox.style.display = 'block';
        logBox.textContent = 'Catatan Email Terakhir: ' + item.email_log;
    } else {
        logBox.style.display = 'none';
        logBox.textContent = '';
    }

    const updateMailtoLink = () => {
        const bodyText = 'Yth. ' + item.nama + ',\n\n'
            + 'Menanggapi masukan/saran Anda dengan nomor tiket ' + item.nomor_tiket + ' ("' + item.subjek + '"):\n\n'
            + (balasanEl.value || '[Tulis balasan Anda]') + '\n\n'
            + 'Hormat kami,\nAdmin SMA Negeri 8 Banda Aceh';
        const mailtoUrl = 'mailto:' + encodeURIComponent(item.email)
            + '?subject=' + encodeURIComponent(document.getElementById('modalSubjekEmail').value || subjekEmail)
            + '&body=' + encodeURIComponent(bodyText);
        document.getElementById('mailtoFallbackBtn').href = mailtoUrl;
    };

    balasanEl.oninput = updateMailtoLink;
    document.getElementById('modalSubjekEmail').oninput = updateMailtoLink;
    updateMailtoLink();

    document.getElementById('replyModal').classList.add('active');
    if (typeof lucide !== 'undefined') lucide.createIcons();
}

function closeReplyModal(e) {
    if (!e || e.target.id === 'replyModal') {
        document.getElementById('replyModal').classList.remove('active');
    }
}

function openEmailSettingsModal() {
    document.getElementById('emailSettingsModal').classList.add('active');
    if (typeof lucide !== 'undefined') lucide.createIcons();
}

function closeEmailSettingsModal(e) {
    if (!e || e.target.id === 'emailSettingsModal') {
        document.getElementById('emailSettingsModal').classList.remove('active');
    }
}
</script>
