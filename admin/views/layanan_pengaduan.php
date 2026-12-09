<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/pengaduan_schema.php';
require_once __DIR__ . '/../config/wa_helper.php';
require_once __DIR__ . '/../config/mailer.php';

ensurePengaduanTables($koneksi);

$currentRole = $_SESSION['admin_role'] ?? 'Administrator';
$isGuruBkRole = (strcasecmp($currentRole, 'Guru BK') === 0);
$currentUserId = (int)($_SESSION['admin_id'] ?? 0);
$currentUserName = trim($_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? 'Admin');

$success_msg = '';
$warning_msg = '';
$error_msg   = '';

function getPublicPengaduanTicketUrl($nomorTiket) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'));
    $rootDir = preg_replace('#/admin/?$#', '', $scriptDir);
    return $protocol . '://' . $host . rtrim($rootDir, '/') . '/layanan-pengaduan.php?tab=cek&tiket=' . urlencode($nomorTiket);
}

function getAdminDirectPengaduanUrl($nomorTiket) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'));
    return $protocol . '://' . $host . rtrim($scriptDir, '/') . '/index.php?page=layanan_pengaduan&tiket=' . urlencode($nomorTiket);
}

// --- PROSES POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. TANGGAPI / UPDATE PENGADUAN (Bisa oleh Guru BK & Administrator)
    if (isset($_POST['simpan_tanggapan'])) {
        $idPgd          = (int)($_POST['pengaduan_id'] ?? 0);
        $statusBaru     = trim($_POST['status'] ?? 'Ditangani BK');
        $tanggapan      = trim($_POST['tanggapan'] ?? '');
        $catatanInternal = trim($_POST['catatan_internal_bk'] ?? '');
        $guruBkIdAssign = !empty($_POST['guru_bk_id']) ? (int)$_POST['guru_bk_id'] : null;
        $kirimEmail     = isset($_POST['kirim_email']) && $_POST['kirim_email'] === '1';

        $allowedStatus = ['Baru', 'Ditangani BK', 'Dalam Proses', 'Selesai'];
        if (!in_array($statusBaru, $allowedStatus, true)) {
            $statusBaru = 'Ditangani BK';
        }

        if ($idPgd <= 0 || ($tanggapan === '' && $catatanInternal === '')) {
            $error_msg = 'Mohon isi tanggapan resmi atau catatan tindak lanjut.';
        } else {
            $stmtGet = mysqli_prepare($koneksi, "SELECT * FROM pengaduan WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtGet, "i", $idPgd);
            mysqli_stmt_execute($stmtGet);
            $resGet = mysqli_stmt_get_result($stmtGet);
            $rowPgd = $resGet ? mysqli_fetch_assoc($resGet) : null;
            mysqli_stmt_close($stmtGet);

            if (!$rowPgd) {
                $error_msg = 'Data pengaduan tidak ditemukan.';
            } else {
                $stmtUp = mysqli_prepare(
                    $koneksi,
                    "UPDATE pengaduan
                     SET status = ?, tanggapan = ?, catatan_internal_bk = ?, guru_bk_id = ?,
                         ditanggapi_oleh_id = ?, ditanggapi_oleh_nama = ?, ditanggapi_oleh_role = ?, ditanggapi_pada = NOW()
                     WHERE id = ?"
                );
                mysqli_stmt_bind_param(
                    $stmtUp,
                    "sssiissi",
                    $statusBaru,
                    $tanggapan,
                    $catatanInternal,
                    $guruBkIdAssign,
                    $currentUserId,
                    $currentUserName,
                    $currentRole,
                    $idPgd
                );

                if (mysqli_stmt_execute($stmtUp)) {
                    mysqli_stmt_close($stmtUp);
                    $success_msg = 'Tanggapan pengaduan [' . $rowPgd['nomor_tiket'] . '] berhasil disimpan.';

                    if ($kirimEmail && $tanggapan !== '' && !empty($rowPgd['email_pelapor']) && filter_var($rowPgd['email_pelapor'], FILTER_VALIDATE_EMAIL)) {
                        $rowPgd['status'] = $statusBaru;
                        $rowPgd['ditanggapi_oleh_nama'] = $currentUserName;
                        $rowPgd['ditanggapi_oleh_role'] = $currentRole;

                        $ticketUrl = getPublicPengaduanTicketUrl($rowPgd['nomor_tiket']);
                        $htmlBody  = buildPengaduanEmailTemplate($rowPgd, $tanggapan, $ticketUrl);
                        $subject   = 'Tanggapan Pengaduan [' . $rowPgd['nomor_tiket'] . '] - SMA Negeri 8 Banda Aceh';
                        $mailRes   = kirimEmailBalasan($koneksi, $rowPgd['email_pelapor'], $rowPgd['nama_pelapor'], $subject, $htmlBody);

                        $emailFlag = $mailRes['success'] ? 1 : 0;
                        $emailLog  = $mailRes['message'];
                        $stmtMail = mysqli_prepare($koneksi, "UPDATE pengaduan SET email_terkirim = ?, email_log = ? WHERE id = ?");
                        mysqli_stmt_bind_param($stmtMail, "isi", $emailFlag, $emailLog, $idPgd);
                        mysqli_stmt_execute($stmtMail);
                        mysqli_stmt_close($stmtMail);

                        if ($mailRes['success']) {
                            $success_msg .= ' Notifikasi email juga terkirim ke ' . $rowPgd['email_pelapor'] . '.';
                        } else {
                            $warning_msg = 'Tanggapan tersimpan di tiket, namun email gagal terkirim: ' . $mailRes['message'];
                        }
                    }
                } else {
                    mysqli_stmt_close($stmtUp);
                    $error_msg = 'Gagal memperbarui pengaduan.';
                }
            }
        }
    }

    // 2. HAPUS PENGADUAN (Khusus Administrator)
    if (isset($_POST['hapus_pengaduan']) && !$isGuruBkRole) {
        $idHapus = (int)($_POST['pengaduan_id'] ?? 0);
        if ($idHapus > 0) {
            $stmtF = mysqli_prepare($koneksi, "SELECT lampiran FROM pengaduan WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtF, "i", $idHapus);
            mysqli_stmt_execute($stmtF);
            $resF = mysqli_stmt_get_result($stmtF);
            if ($resF && ($rf = mysqli_fetch_assoc($resF)) && !empty($rf['lampiran'])) {
                $filePath = __DIR__ . '/../../uploads/pengaduan/' . $rf['lampiran'];
                if (file_exists($filePath)) {
                    @unlink($filePath);
                }
            }
            mysqli_stmt_close($stmtF);

            $stmtDel = mysqli_prepare($koneksi, "DELETE FROM pengaduan WHERE id = ?");
            mysqli_stmt_bind_param($stmtDel, "i", $idHapus);
            if (mysqli_stmt_execute($stmtDel)) {
                $success_msg = 'Data pengaduan berhasil dihapus.';
            }
            mysqli_stmt_close($stmtDel);
        }
    }

    // 3. TAMBAH GURU BK + AKUN LOGIN WEB (Khusus Administrator)
    if (isset($_POST['tambah_guru_bk']) && !$isGuruBkRole) {
        $namaBk     = trim($_POST['bk_nama'] ?? '');
        $nipBk      = trim($_POST['bk_nip'] ?? '');
        $jabatanBk  = trim($_POST['bk_jabatan'] ?? 'Guru Bimbingan Konseling (BK)');
        $waBk       = normalizeWaNumber($_POST['bk_wa'] ?? '');
        $jadwalBk   = trim($_POST['bk_jam_layanan'] ?? 'Senin - Jumat, 07.30 - 15.00 WIB');
        $buatAkun   = isset($_POST['buat_akun_web']) && $_POST['buat_akun_web'] === '1';
        $usernameBk = trim($_POST['bk_username'] ?? '');
        $passwordBk = trim($_POST['bk_password'] ?? '');
        $emailBk    = trim($_POST['bk_email'] ?? '');

        if ($namaBk === '' || $waBk === '') {
            $error_msg = 'Nama Guru BK dan Nomor WhatsApp wajib diisi.';
        } else {
            $createdUserId = null;
            if ($buatAkun) {
                if ($usernameBk === '' || $passwordBk === '') {
                    $error_msg = 'Username dan Password wajib diisi jika membuat akun login web Guru BK.';
                } else {
                    $stmtCekU = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
                    mysqli_stmt_bind_param($stmtCekU, "s", $usernameBk);
                    mysqli_stmt_execute($stmtCekU);
                    $resCekU = mysqli_stmt_get_result($stmtCekU);
                    $unameExists = ($resCekU && mysqli_num_rows($resCekU) > 0);
                    mysqli_stmt_close($stmtCekU);

                    if ($unameExists) {
                        $error_msg = 'Username "' . $usernameBk . '" sudah digunakan. Pilih username lain.';
                    } else {
                        $hashPass = password_hash($passwordBk, PASSWORD_DEFAULT);
                        $roleBk = 'Guru BK';
                        $stmtUser = mysqli_prepare(
                            $koneksi,
                            "INSERT INTO users (username, password, nama_lengkap, email, role, no_wa) VALUES (?, ?, ?, ?, ?, ?)"
                        );
                        mysqli_stmt_bind_param($stmtUser, "ssssss", $usernameBk, $hashPass, $namaBk, $emailBk, $roleBk, $waBk);
                        if (mysqli_stmt_execute($stmtUser)) {
                            $createdUserId = mysqli_insert_id($koneksi);
                        } else {
                            $error_msg = 'Gagal membuat akun login web Guru BK.';
                        }
                        mysqli_stmt_close($stmtUser);
                    }
                }
            }

            if ($error_msg === '') {
                $stmtBk = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO guru_bk (user_id, nama, nip, jabatan, no_wa, jam_layanan, aktif) VALUES (?, ?, ?, ?, ?, ?, 1)"
                );
                mysqli_stmt_bind_param($stmtBk, "isssss", $createdUserId, $namaBk, $nipBk, $jabatanBk, $waBk, $jadwalBk);
                if (mysqli_stmt_execute($stmtBk)) {
                    $success_msg = 'Data Guru BK "' . $namaBk . '" berhasil ditambahkan' . ($createdUserId ? ' beserta akun login Web (username: ' . $usernameBk . ').' : '.');
                } else {
                    $error_msg = 'Gagal menyimpan data Guru BK.';
                }
                mysqli_stmt_close($stmtBk);
            }
        }
    }

    // 4. UPDATE STATUS AKTIF / HAPUS GURU BK (Khusus Administrator)
    if (isset($_POST['toggle_guru_bk']) && !$isGuruBkRole) {
        $bkId = (int)($_POST['bk_id'] ?? 0);
        $aktifBaru = (int)($_POST['aktif_baru'] ?? 1);
        $stmtT = mysqli_prepare($koneksi, "UPDATE guru_bk SET aktif = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmtT, "ii", $aktifBaru, $bkId);
        mysqli_stmt_execute($stmtT);
        mysqli_stmt_close($stmtT);
        $success_msg = 'Status keaktifan Guru BK berhasil diperbarui.';
    }

    if (isset($_POST['hapus_guru_bk']) && !$isGuruBkRole) {
        $bkId = (int)($_POST['bk_id'] ?? 0);
        $stmtD = mysqli_prepare($koneksi, "DELETE FROM guru_bk WHERE id = ?");
        mysqli_stmt_bind_param($stmtD, "i", $bkId);
        mysqli_stmt_execute($stmtD);
        mysqli_stmt_close($stmtD);
        $success_msg = 'Data kontak Guru BK dihapus.';
    }

    // 5. SIMPAN PENGATURAN WA GATEWAY
    if (isset($_POST['simpan_wa_gateway'])) {
        $gwAktif = isset($_POST['gateway_aktif']) && $_POST['gateway_aktif'] === '1' ? 1 : 0;
        $provider = trim($_POST['provider'] ?? 'fonnte');
        $apiUrl = trim($_POST['api_url'] ?? 'https://api.fonnte.com/send');
        $apiTokenBaru = trim($_POST['api_token'] ?? '');
        $targetDef = normalizeWaNumber($_POST['target_default'] ?? '');

        $curWa = getWaSettings($koneksi);
        $tokenFinal = ($apiTokenBaru !== '') ? $apiTokenBaru : ($curWa['api_token'] ?? '');

        $stmtWaSet = mysqli_prepare(
            $koneksi,
            "UPDATE pengaturan_wa SET gateway_aktif = ?, provider = ?, api_url = ?, api_token = ?, target_default = ? WHERE id = 1"
        );
        mysqli_stmt_bind_param($stmtWaSet, "issss", $gwAktif, $provider, $apiUrl, $tokenFinal, $targetDef);
        if (mysqli_stmt_execute($stmtWaSet)) {
            $success_msg = 'Pengaturan WA Gateway berhasil disimpan.';
        } else {
            $error_msg = 'Gagal menyimpan pengaturan WA Gateway.';
        }
        mysqli_stmt_close($stmtWaSet);
    }

    // 6. TES WA GATEWAY
    if (isset($_POST['tes_wa_gateway'])) {
        $tesNomor = normalizeWaNumber($_POST['tes_nomor_wa'] ?? '');
        if ($tesNomor === '') {
            $error_msg = 'Masukkan nomor WA tujuan untuk tes pengiriman.';
        } else {
            $resTesWa = kirimNotifikasiWaGateway($koneksi, $tesNomor, "*[TES WA GATEWAY SMAN 8 BANDA ACEH]*\nPengaturan notifikasi pengaduan ke WhatsApp Guru BK berhasil terhubung.");
            if ($resTesWa['success']) {
                $success_msg = $resTesWa['message'];
            } else {
                $error_msg = $resTesWa['message'];
            }
        }
    }
}

// --- FILTER & QUERY LIST PENGADUAN ---
$filterStatus  = trim($_GET['status'] ?? '');
$filterUrgensi = trim($_GET['urgensi'] ?? '');
$filterTujuan  = trim($_GET['tujuan'] ?? '');
$tiketFocus    = strtoupper(trim($_GET['tiket'] ?? ''));
$searchQ       = trim($_GET['q'] ?? ($tiketFocus !== '' ? $tiketFocus : ''));

$whereClauses = [];
$bindTypes = '';
$bindParams = [];

// Jika login sebagai Guru BK, tampilkan pengaduan untuk Guru BK atau semua (tujuan Guru BK / Guru BK & Admin)
if ($isGuruBkRole) {
    $whereClauses[] = "p.tujuan IN ('Guru BK', 'Guru BK & Admin')";
}

if (!empty($filterStatus) && in_array($filterStatus, ['Baru', 'Ditangani BK', 'Dalam Proses', 'Selesai'], true)) {
    $whereClauses[] = "p.status = ?";
    $bindTypes .= 's';
    $bindParams[] = $filterStatus;
}
if (!empty($filterUrgensi) && in_array($filterUrgensi, ['Normal', 'Penting', 'Darurat'], true)) {
    $whereClauses[] = "p.urgensi = ?";
    $bindTypes .= 's';
    $bindParams[] = $filterUrgensi;
}
if (!$isGuruBkRole && !empty($filterTujuan) && in_array($filterTujuan, ['Guru BK', 'Admin Sekolah', 'Guru BK & Admin'], true)) {
    $whereClauses[] = "p.tujuan = ?";
    $bindTypes .= 's';
    $bindParams[] = $filterTujuan;
}
if (!empty($searchQ)) {
    $whereClauses[] = "(p.nomor_tiket LIKE ? OR p.nama_pelapor LIKE ? OR p.judul LIKE ? OR p.kategori LIKE ?)";
    $like = '%' . $searchQ . '%';
    $bindTypes .= 'ssss';
    $bindParams[] = $like;
    $bindParams[] = $like;
    $bindParams[] = $like;
    $bindParams[] = $like;
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$limit = 10;
$p_page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($p_page - 1) * $limit;

$sqlCount = "SELECT COUNT(*) AS total FROM pengaduan p $whereSql";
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

$sqlList = "SELECT p.*, gb.nama AS nama_guru_bk, gb.no_wa AS wa_guru_bk
            FROM pengaduan p
            LEFT JOIN guru_bk gb ON p.guru_bk_id = gb.id
            $whereSql
            ORDER BY FIELD(p.urgensi, 'Darurat', 'Penting', 'Normal'), p.created_at DESC
            LIMIT ? OFFSET ?";
$stmtList = mysqli_prepare($koneksi, $sqlList);
$listTypes = $bindTypes . 'ii';
$listParams = array_merge($bindParams, [$limit, $offset]);
mysqli_stmt_bind_param($stmtList, $listTypes, ...$listParams);
mysqli_stmt_execute($stmtList);
$resList = mysqli_stmt_get_result($stmtList);

$daftarPengaduan = [];
$rowsById = [];
$focusId = 0;
if ($resList) {
    while ($r = mysqli_fetch_assoc($resList)) {
        $r['admin_web_url'] = getAdminDirectPengaduanUrl($r['nomor_tiket']);
        $daftarPengaduan[] = $r;
        $rowsById[$r['id']] = $r;
        if ($tiketFocus !== '' && strtoupper($r['nomor_tiket']) === $tiketFocus) {
            $focusId = (int)$r['id'];
        }
    }
}
mysqli_stmt_close($stmtList);

// Daftar Guru BK (termasuk username jika terhubung ke akun web)
$daftarGuruBk = [];
$resBkAll = mysqli_query(
    $koneksi,
    "SELECT gb.*, u.username, u.email AS user_email
     FROM guru_bk gb
     LEFT JOIN users u ON gb.user_id = u.id
     ORDER BY gb.aktif DESC, gb.id ASC"
);
if ($resBkAll) {
    while ($bk = mysqli_fetch_assoc($resBkAll)) {
        $daftarGuruBk[] = $bk;
    }
}

$defaultBkWa = !empty($daftarGuruBk) ? $daftarGuruBk[0]['no_wa'] : '6287883891042';
$waSettings = getWaSettings($koneksi);

// Statistik
$roleFilterStat = $isGuruBkRole ? "WHERE tujuan IN ('Guru BK', 'Guru BK & Admin')" : "";
$statRes = mysqli_query(
    $koneksi,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Baru' THEN 1 ELSE 0 END) AS baru,
        SUM(CASE WHEN status IN ('Ditangani BK', 'Dalam Proses') THEN 1 ELSE 0 END) AS proses,
        SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) AS selesai,
        SUM(CASE WHEN urgensi = 'Darurat' AND status <> 'Selesai' THEN 1 ELSE 0 END) AS darurat
     FROM pengaduan $roleFilterStat"
);
$stat = $statRes ? mysqli_fetch_assoc($statRes) : ['total' => 0, 'baru' => 0, 'proses' => 0, 'selesai' => 0, 'darurat' => 0];
?>

<style>
    .app-modal {
        display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(2px); z-index: 999; align-items: center; justify-content: center; padding: 20px;
    }
    .app-modal.active { display: flex; }
    .app-modal-content {
        background: #fff; width: 100%; max-width: 780px; border-radius: 12px;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15); overflow: hidden; max-height: 92vh;
        display: flex; flex-direction: column;
    }
    .app-modal-header {
        padding: 18px 24px; border-bottom: 1px solid var(--border-color);
        display: flex; justify-content: space-between; align-items: center; background: #f8fafc;
    }
    .app-modal-body { padding: 24px; overflow-y: auto; flex: 1; }
    .badge-ticket {
        display: inline-block; font-family: 'Courier New', monospace; font-weight: 700; font-size: 0.78rem;
        background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; padding: 3px 8px; border-radius: 6px;
    }
    .urg-Darurat { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 2px 8px; border-radius: 6px; font-size: 0.72rem; font-weight: 700; }
    .urg-Penting { background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; padding: 2px 8px; border-radius: 6px; font-size: 0.72rem; font-weight: 700; }
    .urg-Normal  { background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; padding: 2px 8px; border-radius: 6px; font-size: 0.72rem; font-weight: 600; }
    .st-pill { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; }
    .st-Baru { background: #fff7ed; color: #c2410c; }
    .st-Ditangani { background: #eff6ff; color: #1d4ed8; }
    .st-Dalam { background: #fefce8; color: #a16207; }
    .st-Selesai { background: #ecfdf5; color: #047857; }
    .filter-bar {
        display: flex; flex-wrap: wrap; gap: 10px; align-items: center;
        padding: 16px 24px; background: #f8fafc; border-bottom: 1px solid var(--border-color);
    }
    .filter-input {
        padding: 8px 12px; border: 1px solid var(--border-color); border-radius: 8px; background: #fff; font-size: 0.85rem;
    }
    .pagination-container {
        display: flex; justify-content: space-between; align-items: center; padding: 16px 24px;
        border-top: 1px solid var(--border-color); background: #fff;
    }
    .page-link {
        display: inline-flex; align-items: center; justify-content: center; padding: 6px 12px;
        border: 1px solid var(--border-color); border-radius: 6px; color: var(--text-main);
        text-decoration: none; font-size: 0.85rem; font-weight: 500; background: #fff;
    }
    .page-link.active { background: var(--primary); color: #fff; border-color: var(--primary); }
    .page-link.disabled { opacity: 0.5; pointer-events: none; background: #f1f5f9; }
</style>

<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
    <div>
        <h1>Layanan Pengaduan &amp; Konseling BK</h1>
        <p>
            Akses aktif sebagai <strong><?= htmlspecialchars($currentRole); ?></strong>.
            Kelola pengaduan siswa/masyarakat, tanggapi via Web/Email, dan koordinasi langsung via WhatsApp Guru BK.
        </p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <button type="button" onclick="openGuruBkModal()" style="display: inline-flex; align-items: center; gap: 8px; background: #0f172a; color: #fff; border: none; padding: 10px 16px; border-radius: 8px; font-weight: 500; cursor: pointer;">
            <i data-lucide="user-plus" style="width: 17px; height: 17px;"></i>
            <span><?= $isGuruBkRole ? 'Daftar Kontak Guru BK' : 'Kelola Guru BK &amp; Akun Web/WA'; ?></span>
        </button>
        <button type="button" onclick="openWaGatewayModal()" style="display: inline-flex; align-items: center; gap: 8px; background: #16a34a; color: #fff; border: none; padding: 10px 16px; border-radius: 8px; font-weight: 500; cursor: pointer;">
            <i data-lucide="message-circle" style="width: 17px; height: 17px;"></i>
            <span>Pengaturan WA Gateway</span>
        </button>
    </div>
</div>

<?php if (!empty($success_msg)): ?>
    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;"><?= htmlspecialchars($success_msg); ?></div>
<?php endif; ?>
<?php if (!empty($warning_msg)): ?>
    <div style="background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;"><?= htmlspecialchars($warning_msg); ?></div>
<?php endif; ?>
<?php if (!empty($error_msg)): ?>
    <div style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px;"><?= htmlspecialchars($error_msg); ?></div>
<?php endif; ?>

<!-- STATISTIK -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));">
    <div class="stat-card">
        <div><p>Total Pengaduan</p><h3><?= (int)($stat['total'] ?? 0); ?></h3></div>
        <div class="stat-icon blue"><i data-lucide="shield-alert"></i></div>
    </div>
    <div class="stat-card">
        <div><p>Pengaduan Baru</p><h3><?= (int)($stat['baru'] ?? 0); ?></h3></div>
        <div class="stat-icon orange"><i data-lucide="bell-ring"></i></div>
    </div>
    <div class="stat-card">
        <div><p>Ditangani BK / Proses</p><h3><?= (int)($stat['proses'] ?? 0); ?></h3></div>
        <div class="stat-icon blue"><i data-lucide="user-check"></i></div>
    </div>
    <div class="stat-card">
        <div><p>Selesai</p><h3><?= (int)($stat['selesai'] ?? 0); ?></h3></div>
        <div class="stat-icon green"><i data-lucide="check-circle-2"></i></div>
    </div>
</div>

<!-- TABEL PENGADUAN -->
<div class="welcome-card" style="padding: 0; overflow: hidden;">
    <div style="padding: 18px 24px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <h3 style="font-size: 1rem; font-weight: 600;">Daftar Pengaduan Masuk</h3>
        <span style="font-size: 0.82rem; color: var(--text-muted);">
            Darurat Aktif: <strong style="color: #dc2626;"><?= (int)($stat['darurat'] ?? 0); ?></strong> &bull; Menampilkan <?= count($daftarPengaduan); ?> dari <?= $totalData; ?> data
        </span>
    </div>

    <form action="index.php" method="GET" class="filter-bar">
        <input type="hidden" name="page" value="layanan_pengaduan">
        <input type="text" name="q" value="<?= htmlspecialchars($searchQ); ?>" placeholder="Cari tiket, nama pelapor, judul..." class="filter-input" style="flex: 1; min-width: 210px;">
        <select name="status" class="filter-input">
            <option value="">Semua Status</option>
            <?php foreach (['Baru', 'Ditangani BK', 'Dalam Proses', 'Selesai'] as $stOpt): ?>
                <option value="<?= $stOpt; ?>" <?= $filterStatus === $stOpt ? 'selected' : ''; ?>><?= $stOpt; ?></option>
            <?php endforeach; ?>
        </select>
        <select name="urgensi" class="filter-input">
            <option value="">Semua Urgensi</option>
            <?php foreach (['Darurat', 'Penting', 'Normal'] as $uOpt): ?>
                <option value="<?= $uOpt; ?>" <?= $filterUrgensi === $uOpt ? 'selected' : ''; ?>><?= $uOpt; ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (!$isGuruBkRole): ?>
            <select name="tujuan" class="filter-input">
                <option value="">Semua Tujuan</option>
                <?php foreach (['Guru BK & Admin', 'Guru BK', 'Admin Sekolah'] as $tOpt): ?>
                    <option value="<?= $tOpt; ?>" <?= $filterTujuan === $tOpt ? 'selected' : ''; ?>><?= $tOpt; ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <button type="submit" style="background: var(--primary); color: #fff; border: none; padding: 8px 16px; border-radius: 8px; font-weight: 500; cursor: pointer;">Filter</button>
        <?php if ($searchQ !== '' || $filterStatus !== '' || $filterUrgensi !== '' || $filterTujuan !== ''): ?>
            <a href="index.php?page=layanan_pengaduan" style="color: var(--text-muted); text-decoration: none; font-size: 0.85rem;">Reset</a>
        <?php endif; ?>
    </form>

    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.87rem;">
            <thead>
                <tr style="background: #f8fafc; border-bottom: 1px solid var(--border-color); color: var(--text-muted); font-size: 0.77rem; text-transform: uppercase;">
                    <th style="padding: 14px 20px;">Tiket &amp; Urgensi</th>
                    <th style="padding: 14px 16px;">Pelapor</th>
                    <th style="padding: 14px 16px;">Kategori &amp; Pokok Pengaduan</th>
                    <th style="padding: 14px 16px;">Tujuan &amp; Status</th>
                    <th style="padding: 14px 20px; text-align: center;">Aksi (Web &amp; WA)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($daftarPengaduan)): ?>
                    <?php foreach ($daftarPengaduan as $row): ?>
                        <?php
                            $stKey = explode(' ', $row['status'])[0];
                            $waBkTarget = !empty($row['wa_guru_bk']) ? $row['wa_guru_bk'] : $defaultBkWa;
                            $waForwardUrl = buildWaChatUrl($waBkTarget, buildWaNotifGuruBkMessage($row, $row['admin_web_url']));
                        ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 14px 20px; white-space: nowrap;">
                                <span class="badge-ticket"><?= htmlspecialchars($row['nomor_tiket']); ?></span>
                                <div style="margin-top: 6px;">
                                    <span class="urg-<?= htmlspecialchars($row['urgensi']); ?>"><?= htmlspecialchars($row['urgensi']); ?></span>
                                </div>
                                <div style="font-size: 0.76rem; color: var(--text-muted); margin-top: 5px;">
                                    <?= date('d M Y H:i', strtotime($row['created_at'])); ?>
                                </div>
                            </td>
                            <td style="padding: 14px 16px;">
                                <div style="font-weight: 600; color: var(--text-main);">
                                    <?= !empty($row['is_anonim']) ? 'Anonim (Dirahasiakan)' : htmlspecialchars($row['nama_pelapor']); ?>
                                </div>
                                <div style="font-size: 0.78rem; color: var(--text-muted);">
                                    <?= htmlspecialchars($row['peran_pelapor']); ?>
                                    <?= !empty($row['kelas']) ? ' &bull; ' . htmlspecialchars($row['kelas']) : ''; ?>
                                </div>
                                <?php if (!empty($row['no_wa_pelapor']) && empty($row['is_anonim'])): ?>
                                    <div style="font-size: 0.77rem; color: #15803d; margin-top: 2px;">WA: <?= htmlspecialchars($row['no_wa_pelapor']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($row['email_pelapor'])): ?>
                                    <div style="font-size: 0.76rem; color: #64748b;"><?= htmlspecialchars($row['email_pelapor']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 14px 16px; max-width: 320px;">
                                <span style="background: #f1f5f9; color: #334155; padding: 2px 8px; border-radius: 5px; font-size: 0.74rem; font-weight: 600;">
                                    <?= htmlspecialchars($row['kategori']); ?>
                                </span>
                                <div style="font-weight: 600; color: var(--text-main); margin-top: 5px;">
                                    <?= htmlspecialchars($row['judul']); ?>
                                </div>
                                <div style="font-size: 0.81rem; color: var(--text-muted); margin-top: 3px;">
                                    <?= htmlspecialchars(mb_strimwidth($row['isi_pengaduan'], 0, 90, '...')); ?>
                                </div>
                            </td>
                            <td style="padding: 14px 16px; white-space: nowrap;">
                                <span class="st-pill st-<?= htmlspecialchars($stKey); ?>"><?= htmlspecialchars($row['status']); ?></span>
                                <div style="font-size: 0.76rem; color: var(--text-muted); margin-top: 5px;">
                                    <?= htmlspecialchars($row['tujuan']); ?>
                                    <?= !empty($row['nama_guru_bk']) ? '<br>' . htmlspecialchars($row['nama_guru_bk']) : ''; ?>
                                </div>
                            </td>
                            <td style="padding: 14px 20px; text-align: center; white-space: nowrap;">
                                <div style="display: inline-flex; gap: 6px; align-items: center;">
                                    <button type="button" onclick="openPengaduanModal(<?= (int)$row['id']; ?>)" style="background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; padding: 6px 11px; border-radius: 6px; cursor: pointer; font-weight: 600; font-size: 0.78rem; display: inline-flex; align-items: center; gap: 5px;">
                                        <i data-lucide="eye" style="width: 14px; height: 14px;"></i>
                                        <span>Tangani</span>
                                    </button>
                                    <a href="<?= htmlspecialchars($waForwardUrl); ?>" target="_blank" rel="noopener noreferrer" title="Teruskan ke WA Guru BK" style="background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 0.78rem; display: inline-flex; align-items: center; gap: 4px;">
                                        <i data-lucide="message-circle" style="width: 14px; height: 14px;"></i>
                                        <span>WA BK</span>
                                    </a>
                                    <?php if (!$isGuruBkRole): ?>
                                        <form action="index.php?page=layanan_pengaduan&p=<?= $p_page; ?>" method="POST" onsubmit="return confirm('Hapus pengaduan ini?');" style="display: inline;">
                                            <input type="hidden" name="pengaduan_id" value="<?= (int)$row['id']; ?>">
                                            <button type="submit" name="hapus_pengaduan" style="background: #fef2f2; color: #ef4444; border: 1px solid #fecaca; padding: 6px 9px; border-radius: 6px; cursor: pointer;" title="Hapus">
                                                <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="padding: 36px; text-align: center; color: var(--text-muted);">Belum ada data pengaduan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <?php
            $baseQ = 'index.php?page=layanan_pengaduan'
                . ($filterStatus !== '' ? '&status=' . urlencode($filterStatus) : '')
                . ($filterUrgensi !== '' ? '&urgensi=' . urlencode($filterUrgensi) : '')
                . ($filterTujuan !== '' ? '&tujuan=' . urlencode($filterTujuan) : '')
                . ($searchQ !== '' ? '&q=' . urlencode($searchQ) : '');
        ?>
        <div class="pagination-container">
            <span style="font-size: 0.85rem; color: var(--text-muted);">Menampilkan <?= ($offset + 1); ?> - <?= min($offset + $limit, $totalData); ?> dari <?= $totalData; ?> data</span>
            <div style="display: flex; gap: 6px;">
                <a href="<?= $baseQ . '&p=' . ($p_page - 1); ?>" class="page-link <?= $p_page <= 1 ? 'disabled' : ''; ?>">Prev</a>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?= $baseQ . '&p=' . $i; ?>" class="page-link <?= $p_page === $i ? 'active' : ''; ?>"><?= $i; ?></a>
                <?php endfor; ?>
                <a href="<?= $baseQ . '&p=' . ($p_page + 1); ?>" class="page-link <?= $p_page >= $totalPages ? 'disabled' : ''; ?>">Next</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- MODAL DETAIL & TANGGAPAN PENGADUAN -->
<div id="pengaduanModal" class="app-modal" onclick="closePengaduanModal(event)">
    <div class="app-modal-content" onclick="event.stopPropagation()">
        <div class="app-modal-header">
            <div>
                <h3 style="font-size: 1.08rem; font-weight: 700;">Penanganan Pengaduan &amp; Konseling BK</h3>
                <span id="pgdModalTiket" class="badge-ticket" style="margin-top: 4px;"></span>
            </div>
            <button type="button" onclick="closePengaduanModal()" style="background: transparent; border: none; color: var(--text-muted); cursor: pointer;">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="app-modal-body">
            <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 10px; padding: 16px; margin-bottom: 18px;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 0.85rem; margin-bottom: 12px;">
                    <div><span style="color: var(--text-muted);">Pelapor:</span><br><strong id="pgdModalPelapor"></strong></div>
                    <div><span style="color: var(--text-muted);">Kontak (Email / WA):</span><br><strong id="pgdModalKontak"></strong></div>
                    <div><span style="color: var(--text-muted);">Kategori &amp; Urgensi:</span><br><strong id="pgdModalKatUrg"></strong></div>
                    <div><span style="color: var(--text-muted);">Tujuan &amp; Waktu:</span><br><strong id="pgdModalTujuanWaktu"></strong></div>
                </div>
                <div style="border-top: 1px solid #e2e8f0; padding-top: 12px;">
                    <div style="font-weight: 700; color: var(--text-main);" id="pgdModalJudul"></div>
                    <div id="pgdModalIsi" style="margin-top: 6px; line-height: 1.65; color: var(--text-main); white-space: pre-wrap;"></div>
                    <div id="pgdModalLampiranBox" style="margin-top: 10px; display: none;">
                        <a id="pgdModalLampiranLink" href="#" target="_blank" style="color: var(--primary); font-weight: 600; font-size: 0.85rem; text-decoration: underline;">Lihat Lampiran Bukti</a>
                    </div>
                </div>
            </div>

            <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px;">
                <a id="btnHubungiPelaporWa" href="#" target="_blank" rel="noopener noreferrer" style="display: none; align-items: center; gap: 6px; background: #16a34a; color: #fff; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 0.84rem; font-weight: 600;">
                    <i data-lucide="message-circle" style="width: 15px; height: 15px;"></i>
                    <span>Hubungi Pelapor via WA</span>
                </a>
                <a id="btnTeruskanBkWa" href="#" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 6px; background: #0f172a; color: #fff; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 0.84rem; font-weight: 600;">
                    <i data-lucide="share-2" style="width: 15px; height: 15px;"></i>
                    <span>Teruskan ke WA Guru BK</span>
                </a>
            </div>

            <form action="index.php?page=layanan_pengaduan&p=<?= $p_page; ?>" method="POST" style="display: flex; flex-direction: column; gap: 14px;">
                <input type="hidden" name="pengaduan_id" id="pgdModalId">

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.85rem;">Status Penanganan</label>
                        <select name="status" id="pgdModalStatus" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px; background: #fff;">
                            <option value="Ditangani BK">Ditangani BK</option>
                            <option value="Dalam Proses">Dalam Proses</option>
                            <option value="Selesai">Selesai</option>
                            <option value="Baru">Baru</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.85rem;">Guru BK Penanggung Jawab</label>
                        <select name="guru_bk_id" id="pgdModalBkSelect" style="width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px; background: #fff;">
                            <option value="">-- Tim Guru BK --</option>
                            <?php foreach ($daftarGuruBk as $bk): ?>
                                <option value="<?= (int)$bk['id']; ?>"><?= htmlspecialchars($bk['nama']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.85rem;">Tanggapan Resmi (Dapat Dilihat Pelapor di Tiket &amp; Email)</label>
                    <textarea name="tanggapan" id="pgdModalTanggapan" rows="4" placeholder="Tulis tanggapan atau arahan tindak lanjut untuk pelapor..." style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 8px; font-family: inherit;"></textarea>
                </div>

                <div>
                    <label style="display: block; font-weight: 600; margin-bottom: 5px; font-size: 0.85rem;">Catatan Internal BK / Konseling (Privat - Tidak Ditampilkan ke Publik)</label>
                    <textarea name="catatan_internal_bk" id="pgdModalInternal" rows="2" placeholder="Catatan sesi konseling atau koordinasi internal Guru BK &amp; Admin..." style="width: 100%; padding: 10px 12px; border: 1px solid #fde68a; background: #fffbeb; border-radius: 8px; font-family: inherit;"></textarea>
                </div>

                <label id="pgdEmailCheckBoxWrap" style="display: none; align-items: center; gap: 8px; font-size: 0.86rem; cursor: pointer; background: #f0fdf4; border: 1px solid #bbf7d0; padding: 10px 14px; border-radius: 8px;">
                    <input type="checkbox" name="kirim_email" value="1" checked>
                    <span>Kirim notifikasi tanggapan ke email pelapor (<strong id="pgdModalEmailTarget"></strong>)</span>
                </label>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" onclick="closePengaduanModal()" style="background: #f1f5f9; color: var(--text-main); border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600;">Tutup</button>
                    <button type="submit" name="simpan_tanggapan" style="background: var(--primary); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 600;">Simpan Tanggapan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL KELOLA GURU BK & AKUN WEB/WA -->
<div id="guruBkModal" class="app-modal" onclick="closeGuruBkModal(event)">
    <div class="app-modal-content" onclick="event.stopPropagation()" style="max-width: 780px;">
        <div class="app-modal-header">
            <h3 style="font-size: 1.08rem; font-weight: 700;">Daftar Guru BK &amp; Akses Web / WhatsApp</h3>
            <button type="button" onclick="closeGuruBkModal()" style="background: transparent; border: none; color: var(--text-muted); cursor: pointer;">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="app-modal-body">
            <?php if (!$isGuruBkRole): ?>
                <form action="index.php?page=layanan_pengaduan&p=<?= $p_page; ?>" method="POST" style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 10px; padding: 16px; margin-bottom: 20px;">
                    <h4 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 12px;">Tambah Guru BK (Web &amp; WhatsApp)</h4>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px;">
                        <input type="text" name="bk_nama" required placeholder="Nama Lengkap Guru BK *" style="padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                        <input type="text" name="bk_wa" required placeholder="No. WhatsApp (contoh: 0812xxxx) *" style="padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                        <input type="text" name="bk_jabatan" value="Guru Bimbingan Konseling (BK)" placeholder="Jabatan" style="padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                        <input type="text" name="bk_jam_layanan" value="Senin - Jumat, 07.30 - 15.00 WIB" placeholder="Jadwal Layanan" style="padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; font-weight: 600; margin: 10px 0; cursor: pointer;">
                        <input type="checkbox" name="buat_akun_web" value="1" checked onchange="document.getElementById('akunWebBkFields').style.display = this.checked ? 'grid' : 'none';">
                        <span>Sekaligus buatkan akun login Web Portal untuk Guru BK ini</span>
                    </label>
                    <div id="akunWebBkFields" style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-bottom: 12px;">
                        <input type="text" name="bk_username" placeholder="Username login BK" style="padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                        <input type="password" name="bk_password" placeholder="Password login BK" style="padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                        <input type="email" name="bk_email" placeholder="Email Guru BK (opsional)" style="padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                    <button type="submit" name="tambah_guru_bk" style="background: var(--primary); color: #fff; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 600; cursor: pointer;">Simpan Guru BK</button>
                </form>
            <?php endif; ?>

            <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                <thead>
                    <tr style="background: #f1f5f9; text-align: left;">
                        <th style="padding: 10px;">Nama &amp; Jabatan</th>
                        <th style="padding: 10px;">No. WhatsApp</th>
                        <th style="padding: 10px;">Akun Web</th>
                        <th style="padding: 10px;">Status</th>
                        <?php if (!$isGuruBkRole): ?><th style="padding: 10px;">Aksi</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftarGuruBk as $bk): ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 10px;">
                                <strong><?= htmlspecialchars($bk['nama']); ?></strong><br>
                                <span style="font-size: 0.78rem; color: var(--text-muted);"><?= htmlspecialchars($bk['jabatan']); ?> &bull; <?= htmlspecialchars($bk['jam_layanan']); ?></span>
                            </td>
                            <td style="padding: 10px;">
                                <a href="<?= htmlspecialchars(buildWaChatUrl($bk['no_wa'], 'Halo ' . $bk['nama'])); ?>" target="_blank" style="color: #16a34a; font-weight: 600; text-decoration: none;">
                                    +<?= htmlspecialchars(normalizeWaNumber($bk['no_wa'])); ?>
                                </a>
                            </td>
                            <td style="padding: 10px;">
                                <?= !empty($bk['username']) ? ('<code>' . htmlspecialchars($bk['username']) . '</code>') : '<span style="color: var(--text-muted);">-</span>'; ?>
                            </td>
                            <td style="padding: 10px;">
                                <span style="color: <?= !empty($bk['aktif']) ? '#16a34a' : '#dc2626'; ?>; font-weight: 600;">
                                    <?= !empty($bk['aktif']) ? 'Aktif' : 'Nonaktif'; ?>
                                </span>
                            </td>
                            <?php if (!$isGuruBkRole): ?>
                                <td style="padding: 10px; white-space: nowrap;">
                                    <form action="index.php?page=layanan_pengaduan&p=<?= $p_page; ?>" method="POST" style="display: inline;">
                                        <input type="hidden" name="bk_id" value="<?= (int)$bk['id']; ?>">
                                        <input type="hidden" name="aktif_baru" value="<?= !empty($bk['aktif']) ? 0 : 1; ?>">
                                        <button type="submit" name="toggle_guru_bk" style="background: #eff6ff; color: #2563eb; border: none; padding: 5px 9px; border-radius: 5px; cursor: pointer; font-size: 0.78rem;">
                                            <?= !empty($bk['aktif']) ? 'Nonaktifkan' : 'Aktifkan'; ?>
                                        </button>
                                    </form>
                                    <form action="index.php?page=layanan_pengaduan&p=<?= $p_page; ?>" method="POST" onsubmit="return confirm('Hapus kontak Guru BK ini?');" style="display: inline;">
                                        <input type="hidden" name="bk_id" value="<?= (int)$bk['id']; ?>">
                                        <button type="submit" name="hapus_guru_bk" style="background: #fef2f2; color: #ef4444; border: none; padding: 5px 9px; border-radius: 5px; cursor: pointer; font-size: 0.78rem;">Hapus</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL PENGATURAN WA GATEWAY -->
<div id="waGatewayModal" class="app-modal" onclick="closeWaGatewayModal(event)">
    <div class="app-modal-content" onclick="event.stopPropagation()" style="max-width: 600px;">
        <div class="app-modal-header">
            <h3 style="font-size: 1.08rem; font-weight: 700;">Pengaturan WhatsApp Gateway (Notifikasi Otomatis Guru BK)</h3>
            <button type="button" onclick="closeWaGatewayModal()" style="background: transparent; border: none; color: var(--text-muted); cursor: pointer;">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="app-modal-body">
            <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 14px;">
                Jika diaktifkan (misalnya menggunakan Fonnte atau API WhatsApp Gateway serupa), setiap pengaduan baru dari web akan otomatis mengirim notifikasi ke nomor WhatsApp Guru BK tujuan. Jika tidak diaktifkan, tombol langsung <code>wa.me</code> tetap dapat digunakan tanpa token.
            </p>
            <form action="index.php?page=layanan_pengaduan&p=<?= $p_page; ?>" method="POST" style="display: flex; flex-direction: column; gap: 12px;">
                <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 0.88rem; cursor: pointer;">
                    <input type="checkbox" name="gateway_aktif" value="1" <?= !empty($waSettings['gateway_aktif']) ? 'checked' : ''; ?>>
                    <span>Aktifkan Notifikasi WA Gateway Otomatis</span>
                </label>
                <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 10px;">
                    <div>
                        <label style="display: block; font-weight: 600; font-size: 0.82rem; margin-bottom: 4px;">Provider</label>
                        <select name="provider" style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 8px;">
                            <option value="fonnte" <?= ($waSettings['provider'] ?? 'fonnte') === 'fonnte' ? 'selected' : ''; ?>>Fonnte</option>
                            <option value="custom" <?= ($waSettings['provider'] ?? '') === 'custom' ? 'selected' : ''; ?>>Custom POST API</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-weight: 600; font-size: 0.82rem; margin-bottom: 4px;">URL Endpoint API</label>
                        <input type="text" name="api_url" value="<?= htmlspecialchars($waSettings['api_url'] ?? 'https://api.fonnte.com/send'); ?>" style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 8px;">
                    </div>
                </div>
                <div>
                    <label style="display: block; font-weight: 600; font-size: 0.82rem; margin-bottom: 4px;">API Token</label>
                    <input type="password" name="api_token" value="" placeholder="<?= !empty($waSettings['api_token']) ? '•••••••• (kosongkan jika tidak diubah)' : 'Masukkan API Token Gateway'; ?>" style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 8px;">
                </div>
                <div>
                    <label style="display: block; font-weight: 600; font-size: 0.82rem; margin-bottom: 4px;">Nomor WA Default Guru BK</label>
                    <input type="text" name="target_default" value="<?= htmlspecialchars($waSettings['target_default'] ?? $defaultBkWa); ?>" placeholder="628xxxx" style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 8px;">
                </div>
                <div style="display: flex; justify-content: flex-end;">
                    <button type="submit" name="simpan_wa_gateway" style="background: var(--primary); color: #fff; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 600; cursor: pointer;">Simpan Pengaturan WA</button>
                </div>
            </form>

            <hr style="border: 0; border-top: 1px solid var(--border-color); margin: 18px 0;">

            <form action="index.php?page=layanan_pengaduan&p=<?= $p_page; ?>" method="POST" style="display: flex; gap: 10px; align-items: flex-end;">
                <div style="flex: 1;">
                    <label style="display: block; font-weight: 600; font-size: 0.82rem; margin-bottom: 4px;">Tes Kirim WA Gateway</label>
                    <input type="text" name="tes_nomor_wa" required placeholder="Nomor WA tujuan tes (mis. 0812xxxx)" style="width: 100%; padding: 9px; border: 1px solid var(--border-color); border-radius: 8px;">
                </div>
                <button type="submit" name="tes_wa_gateway" style="background: #16a34a; color: #fff; border: none; padding: 10px 16px; border-radius: 8px; font-weight: 600; cursor: pointer;">Kirim Tes WA</button>
            </form>
        </div>
    </div>
</div>

<script>
const pengaduanDataMap = <?= json_encode($rowsById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
const defaultBkWa = <?= json_encode(normalizeWaNumber($defaultBkWa)); ?>;
const autoFocusId = <?= (int)$focusId; ?>;

function normalizeWaJs(phone) {
    let digits = (phone || '').replace(/[^0-9]/g, '');
    if (!digits) return '';
    if (digits.startsWith('0')) digits = '62' + digits.slice(1);
    else if (digits.startsWith('8')) digits = '62' + digits;
    return digits;
}

function openPengaduanModal(id) {
    const item = pengaduanDataMap[id];
    if (!item) return;

    document.getElementById('pgdModalId').value = item.id;
    document.getElementById('pgdModalTiket').textContent = item.nomor_tiket;
    document.getElementById('pgdModalPelapor').textContent = (item.is_anonim == 1 ? 'Anonim (Dirahasiakan)' : item.nama_pelapor)
        + ' (' + item.peran_pelapor + (item.kelas ? ' - ' + item.kelas : '') + ')';
    document.getElementById('pgdModalKontak').textContent = (item.email_pelapor || '-') + ' | WA: ' + (item.is_anonim == 1 ? '-' : (item.no_wa_pelapor || '-'));
    document.getElementById('pgdModalKatUrg').textContent = item.kategori + ' (' + item.urgensi + ')';
    document.getElementById('pgdModalTujuanWaktu').textContent = item.tujuan + ' | ' + item.created_at;
    document.getElementById('pgdModalJudul').textContent = item.judul;
    document.getElementById('pgdModalIsi').textContent = item.isi_pengaduan;

    const lampBox = document.getElementById('pgdModalLampiranBox');
    if (item.lampiran) {
        lampBox.style.display = 'block';
        document.getElementById('pgdModalLampiranLink').href = '../uploads/pengaduan/' + item.lampiran;
    } else {
        lampBox.style.display = 'none';
    }

    document.getElementById('pgdModalStatus').value = item.status === 'Baru' ? 'Ditangani BK' : item.status;
    document.getElementById('pgdModalBkSelect').value = item.guru_bk_id || '';
    document.getElementById('pgdModalTanggapan').value = item.tanggapan || '';
    document.getElementById('pgdModalInternal').value = item.catatan_internal_bk || '';

    const emailWrap = document.getElementById('pgdEmailCheckBoxWrap');
    if (item.email_pelapor) {
        emailWrap.style.display = 'flex';
        document.getElementById('pgdModalEmailTarget').textContent = item.email_pelapor;
    } else {
        emailWrap.style.display = 'none';
    }

    // Tombol WA ke Pelapor
    const btnPelaporWa = document.getElementById('btnHubungiPelaporWa');
    const waPelaporNorm = (item.is_anonim == 1) ? '' : normalizeWaJs(item.no_wa_pelapor);
    if (waPelaporNorm) {
        const msgPelapor = "Assalamu'alaikum " + item.nama_pelapor + ",\nKami dari Layanan BK SMA Negeri 8 Banda Aceh menindaklanjuti pengaduan Anda dengan nomor tiket *" + item.nomor_tiket + "* (" + item.judul + ").";
        btnPelaporWa.href = 'https://wa.me/' + waPelaporNorm + '?text=' + encodeURIComponent(msgPelapor);
        btnPelaporWa.style.display = 'inline-flex';
    } else {
        btnPelaporWa.style.display = 'none';
    }

    // Tombol Teruskan ke WA Guru BK
    const bkWaNorm = normalizeWaJs(item.wa_guru_bk) || defaultBkWa;
    const msgBk = "*[PENGADUAN MASUK SMAN 8 BANDA ACEH]*\n"
        + "Tiket: *" + item.nomor_tiket + "*\n"
        + "Urgensi: *" + item.urgensi + "*\n"
        + "Kategori: " + item.kategori + "\n"
        + "Judul: " + item.judul + "\n\n"
        + "Buka di Web Portal:\n" + item.admin_web_url;
    document.getElementById('btnTeruskanBkWa').href = 'https://wa.me/' + bkWaNorm + '?text=' + encodeURIComponent(msgBk);

    document.getElementById('pengaduanModal').classList.add('active');
    if (typeof lucide !== 'undefined') lucide.createIcons();
}

function closePengaduanModal(e) {
    if (!e || e.target.id === 'pengaduanModal') {
        document.getElementById('pengaduanModal').classList.remove('active');
    }
}
function openGuruBkModal() {
    document.getElementById('guruBkModal').classList.add('active');
    if (typeof lucide !== 'undefined') lucide.createIcons();
}
function closeGuruBkModal(e) {
    if (!e || e.target.id === 'guruBkModal') {
        document.getElementById('guruBkModal').classList.remove('active');
    }
}
function openWaGatewayModal() {
    document.getElementById('waGatewayModal').classList.add('active');
    if (typeof lucide !== 'undefined') lucide.createIcons();
}
function closeWaGatewayModal(e) {
    if (!e || e.target.id === 'waGatewayModal') {
        document.getElementById('waGatewayModal').classList.remove('active');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    if (autoFocusId > 0) {
        openPengaduanModal(autoFocusId);
    }
});
</script>
