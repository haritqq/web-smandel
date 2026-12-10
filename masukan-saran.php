<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/admin/config/koneksi.php';
require_once __DIR__ . '/admin/config/masukan_schema.php';

ensureMasukanSaranTables($koneksi);

$error_msg = '';
$form_old = [
    'nama'     => '',
    'email'    => '',
    'no_hp'    => '',
    'peran'    => 'Siswa',
    'kategori' => 'Saran',
    'subjek'   => '',
    'pesan'    => ''
];

// Proses pengiriman form Masukan & Saran (PRG Pattern)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_masukan'])) {
    $form_old['nama']     = trim($_POST['nama'] ?? '');
    $form_old['email']    = trim($_POST['email'] ?? '');
    $form_old['no_hp']    = trim($_POST['no_hp'] ?? '');
    $form_old['peran']    = trim($_POST['peran'] ?? 'Masyarakat Umum');
    $form_old['kategori'] = trim($_POST['kategori'] ?? 'Saran');
    $form_old['subjek']   = trim($_POST['subjek'] ?? '');
    $form_old['pesan']    = trim($_POST['pesan'] ?? '');

    $allowedPeran    = ['Siswa', 'Orang Tua / Wali', 'Guru / Tendik', 'Alumni', 'Masyarakat Umum'];
    $allowedKategori = ['Saran', 'Masukan', 'Pengaduan', 'Pertanyaan', 'Apresiasi'];

    if (!in_array($form_old['peran'], $allowedPeran, true)) {
        $form_old['peran'] = 'Masyarakat Umum';
    }
    if (!in_array($form_old['kategori'], $allowedKategori, true)) {
        $form_old['kategori'] = 'Saran';
    }

    if (empty($form_old['nama']) || empty($form_old['email']) || empty($form_old['subjek']) || empty($form_old['pesan'])) {
        $error_msg = 'Mohon lengkapi semua kolom yang wajib diisi (*).';
    } elseif (!filter_var($form_old['email'], FILTER_VALIDATE_EMAIL)) {
        $error_msg = 'Format alamat email tidak valid. Pastikan email aktif agar balasan admin dapat dikirimkan.';
    } else {
        $nomor_tiket = generateNomorTiket($koneksi);
        $stmt = mysqli_prepare(
            $koneksi,
            "INSERT INTO masukan_saran (nomor_tiket, nama, email, no_hp, peran, kategori, subjek, pesan, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Menunggu')"
        );
        mysqli_stmt_bind_param(
            $stmt,
            "ssssssss",
            $nomor_tiket,
            $form_old['nama'],
            $form_old['email'],
            $form_old['no_hp'],
            $form_old['peran'],
            $form_old['kategori'],
            $form_old['subjek'],
            $form_old['pesan']
        );

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            header("Location: masukan-saran.php?tab=cek&tiket=" . urlencode($nomor_tiket) . "&submitted=1");
            exit;
        } else {
            $error_msg = 'Terjadi kesalahan saat menyimpan masukan Anda. Silakan coba beberapa saat lagi.';
            mysqli_stmt_close($stmt);
        }
    }
}

// Cek Parameter Tab & Pencarian Tiket
$tiket_query = strtoupper(trim($_GET['tiket'] ?? ''));
$is_submitted = isset($_GET['submitted']) && $_GET['submitted'] === '1';
$active_tab = (($_GET['tab'] ?? '') === 'cek' || !empty($tiket_query)) ? 'cek' : 'kirim';

$tiket_data = null;
$tiket_not_found = false;

if (!empty($tiket_query)) {
    $stmtCari = mysqli_prepare($koneksi, "SELECT * FROM masukan_saran WHERE nomor_tiket = ? LIMIT 1");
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

$page_title = "Masukan & Saran";
$current_page = "masukan-saran";
include 'includes/header.php';
?>

<style>
    .feedback-section {
        padding: 56px 0 80px;
        background-color: #FAFCFF;
    }

    .feedback-tabs {
        display: flex;
        gap: 12px;
        margin-bottom: 28px;
        flex-wrap: wrap;
    }

    .feedback-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 22px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 0.95rem;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: var(--secondary);
        cursor: pointer;
        transition: var(--transition);
        text-decoration: none;
    }

    .feedback-tab-btn:hover {
        border-color: var(--primary);
        color: var(--primary);
    }

    .feedback-tab-btn.active {
        background: linear-gradient(135deg, #FF6B00, var(--primary));
        color: #ffffff;
        border-color: var(--primary);
        box-shadow: 0 6px 16px rgba(230, 81, 0, 0.25);
    }

    .feedback-layout {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 32px;
        align-items: start;
    }

    .feedback-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 32px;
        box-shadow: var(--shadow-md);
    }

    .feedback-card h2 {
        font-size: 1.4rem;
        font-weight: 800;
        color: var(--dark);
        margin-bottom: 6px;
    }

    .feedback-card .card-subtitle {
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
        font-size: 0.95rem;
        color: var(--dark);
        background: #ffffff;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(230, 81, 0, 0.12);
    }

    .form-hint {
        font-size: 0.8rem;
        color: var(--gray-600);
        margin-top: 5px;
        display: block;
    }

    .btn-feedback-submit {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        background: linear-gradient(135deg, #FF6B00, var(--primary));
        color: #ffffff;
        border: none;
        padding: 13px 28px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 0.98rem;
        cursor: pointer;
        transition: var(--transition);
        box-shadow: 0 4px 12px rgba(230, 81, 0, 0.25);
    }

    .btn-feedback-submit:hover {
        background: var(--primary-hover);
        transform: translateY(-1px);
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

    .btn-copy-ticket {
        background: #16a34a;
        color: #ffffff;
        border: none;
        padding: 6px 14px;
        border-radius: 6px;
        font-size: 0.82rem;
        font-weight: 600;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .btn-copy-ticket:hover {
        background: #15803d;
    }

    /* Cek Tiket Card */
    .ticket-search-bar {
        display: flex;
        gap: 10px;
        margin-bottom: 24px;
    }

    .ticket-search-bar .form-control {
        text-transform: uppercase;
        font-family: 'Courier New', monospace;
        font-weight: 700;
        letter-spacing: 1px;
    }

    .ticket-detail-box {
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        overflow: hidden;
        background: #ffffff;
    }

    .ticket-detail-header {
        background: #f8fafc;
        padding: 18px 22px;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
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

    .status-Menunggu { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
    .status-Diproses { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
    .status-Dibalas  { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
    .status-Selesai  { background: #ecfdf5; color: #047857; border: 1px solid #6ee7b7; }

    .ticket-detail-body {
        padding: 22px;
    }

    .ticket-meta-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 14px;
        margin-bottom: 20px;
        padding-bottom: 18px;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.9rem;
    }

    .ticket-meta-item span {
        display: block;
        font-size: 0.78rem;
        color: var(--gray-600);
        margin-bottom: 2px;
    }

    .ticket-meta-item strong {
        color: var(--dark);
    }

    .message-bubble {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 16px 18px;
        margin-bottom: 20px;
    }

    .reply-bubble {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        border-left: 5px solid #16a34a;
        border-radius: 12px;
        padding: 18px 20px;
    }

    .waiting-bubble {
        background: #fff7ed;
        border: 1px solid #fed7aa;
        border-left: 5px solid #e65100;
        border-radius: 12px;
        padding: 16px 20px;
        color: #9a3412;
        font-size: 0.92rem;
    }

    /* Info Sidebar */
    .info-sidebar-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 26px;
        box-shadow: var(--shadow-sm);
    }

    .info-sidebar-card h3 {
        font-size: 1.12rem;
        font-weight: 800;
        margin-bottom: 14px;
        color: var(--dark);
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .info-step-list {
        list-style: none;
        display: flex;
        flex-direction: column;
        gap: 14px;
        margin-bottom: 22px;
    }

    .info-step-list li {
        display: flex;
        gap: 12px;
        align-items: flex-start;
        font-size: 0.9rem;
        color: var(--gray-600);
    }

    .step-num {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background: var(--accent-subtle);
        color: var(--primary);
        font-weight: 800;
        font-size: 0.82rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        margin-top: 2px;
    }

    .contact-quick-box {
        background: var(--secondary);
        color: #ffffff;
        border-radius: 12px;
        padding: 18px;
        font-size: 0.88rem;
    }

    .contact-quick-box p {
        color: #cbd5e1;
        margin-top: 6px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    @media (max-width: 900px) {
        .feedback-layout {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 640px) {
        .form-grid-2,
        .ticket-meta-grid {
            grid-template-columns: 1fr;
        }
        .feedback-card {
            padding: 22px 18px;
        }
        .ticket-search-bar {
            flex-direction: column;
        }
    }
</style>

<!-- PAGE BANNER -->
<section class="page-banner">
    <div class="container">
        <div class="breadcrumb">
            <a href="index.php">Beranda</a>
            <i data-lucide="chevron-right" style="width: 14px; height: 14px;"></i>
            <span>Masukan &amp; Saran</span>
        </div>
        <h1 class="page-title">Layanan Masukan &amp; Saran</h1>
    </div>
</section>

<!-- MAIN CONTENT -->
<section class="feedback-section">
    <div class="container">
        <div class="feedback-tabs">
            <a href="masukan-saran.php" class="feedback-tab-btn <?= $active_tab === 'kirim' ? 'active' : ''; ?>">
                <i data-lucide="message-square-plus" style="width: 18px; height: 18px;"></i>
                <span>Kirim Masukan &amp; Saran</span>
            </a>
            <a href="masukan-saran.php?tab=cek" class="feedback-tab-btn <?= $active_tab === 'cek' ? 'active' : ''; ?>">
                <i data-lucide="ticket" style="width: 18px; height: 18px;"></i>
                <span>Cek Tiket &amp; Balasan Admin</span>
            </a>
        </div>

        <div class="feedback-layout">
            <!-- KOLOM KIRI: FORM ATAU CEK TIKET -->
            <div>
                <?php if ($active_tab === 'kirim'): ?>
                    <div class="feedback-card">
                        <h2>Formulir Masukan &amp; Saran</h2>
                        <p class="card-subtitle">
                            Sampaikan kritik membangun, saran, pertanyaan, maupun apresiasi Anda untuk kemajuan SMA Negeri 8 Banda Aceh. Setelah mengirim, Anda akan mendapatkan <strong>Nomor Tiket</strong> untuk memantau balasan admin.
                        </p>

                        <?php if (!empty($error_msg)): ?>
                            <div class="alert-box alert-error">
                                <i data-lucide="alert-circle" style="width: 20px; height: 20px; flex-shrink: 0;"></i>
                                <div><?= htmlspecialchars($error_msg); ?></div>
                            </div>
                        <?php endif; ?>

                        <form action="masukan-saran.php" method="POST">
                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="nama">Nama Lengkap <span class="req">*</span></label>
                                    <input type="text" id="nama" name="nama" class="form-control" required
                                           value="<?= htmlspecialchars($form_old['nama']); ?>"
                                           placeholder="Masukkan nama lengkap Anda">
                                </div>
                                <div class="form-group">
                                    <label for="email">Alamat Email <span class="req">*</span></label>
                                    <input type="email" id="email" name="email" class="form-control" required
                                           value="<?= htmlspecialchars($form_old['email']); ?>"
                                           placeholder="contoh@email.com">
                                    <span class="form-hint">Balasan admin juga dapat dikirimkan ke email ini.</span>
                                </div>
                            </div>

                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="no_hp">No. Telepon / WhatsApp</label>
                                    <input type="text" id="no_hp" name="no_hp" class="form-control"
                                           value="<?= htmlspecialchars($form_old['no_hp']); ?>"
                                           placeholder="Opsional (contoh: 0812xxxx)">
                                </div>
                                <div class="form-group">
                                    <label for="peran">Status Pengirim</label>
                                    <select id="peran" name="peran" class="form-control">
                                        <?php foreach (['Siswa', 'Orang Tua / Wali', 'Guru / Tendik', 'Alumni', 'Masyarakat Umum'] as $optPeran): ?>
                                            <option value="<?= $optPeran; ?>" <?= $form_old['peran'] === $optPeran ? 'selected' : ''; ?>>
                                                <?= $optPeran; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="kategori">Kategori <span class="req">*</span></label>
                                    <select id="kategori" name="kategori" class="form-control" required>
                                        <?php foreach (['Saran', 'Masukan', 'Pengaduan', 'Pertanyaan', 'Apresiasi'] as $optKat): ?>
                                            <option value="<?= $optKat; ?>" <?= $form_old['kategori'] === $optKat ? 'selected' : ''; ?>>
                                                <?= $optKat; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="subjek">Subjek / Judul <span class="req">*</span></label>
                                    <input type="text" id="subjek" name="subjek" class="form-control" required
                                           value="<?= htmlspecialchars($form_old['subjek']); ?>"
                                           placeholder="Ringkasan topik masukan Anda">
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="pesan">Isi Masukan &amp; Saran <span class="req">*</span></label>
                                <textarea id="pesan" name="pesan" rows="6" class="form-control" required
                                          placeholder="Tuliskan masukan, saran, atau pertanyaan Anda secara jelas dan sopan..."><?= htmlspecialchars($form_old['pesan']); ?></textarea>
                            </div>

                            <button type="submit" name="kirim_masukan" class="btn-feedback-submit">
                                <i data-lucide="send" style="width: 18px; height: 18px;"></i>
                                <span>Kirim Masukan &amp; Dapatkan Nomor Tiket</span>
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="feedback-card">
                        <h2>Cek Status Tiket &amp; Balasan Admin</h2>
                        <p class="card-subtitle">
                            Masukkan nomor tiket yang Anda peroleh setelah mengisi formulir untuk melihat status penanganan dan balasan resmi dari admin sekolah.
                        </p>

                        <?php if ($is_submitted && $tiket_data): ?>
                            <div class="alert-success-ticket">
                                <div style="display: flex; align-items: center; gap: 10px; color: #166534; font-weight: 800; font-size: 1.05rem;">
                                    <i data-lucide="check-circle-2" style="width: 22px; height: 22px;"></i>
                                    <span>Masukan &amp; Saran Berhasil Dikirim!</span>
                                </div>
                                <p style="margin-top: 8px; color: #14532d; font-size: 0.92rem;">
                                    Harap catat atau simpan <strong>Nomor Tiket</strong> di bawah ini untuk melihat balasan dari admin. Jika admin membalas melalui email, notifikasi juga akan dikirimkan ke <strong><?= htmlspecialchars($tiket_data['email']); ?></strong>.
                                </p>
                                <div class="ticket-code-box">
                                    <span class="ticket-code-text" id="ticketCodeVal"><?= htmlspecialchars($tiket_data['nomor_tiket']); ?></span>
                                    <button type="button" class="btn-copy-ticket" onclick="copyTicketNumber()">
                                        <i data-lucide="copy" style="width: 14px; height: 14px;"></i>
                                        <span id="copyBtnText">Salin Nomor Tiket</span>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form action="masukan-saran.php" method="GET" class="ticket-search-bar">
                            <input type="hidden" name="tab" value="cek">
                            <input type="text" name="tiket" class="form-control" required
                                   value="<?= htmlspecialchars($tiket_query); ?>"
                                   placeholder="Contoh: MSN-20261209-ABCD">
                            <button type="submit" class="btn-feedback-submit" style="white-space: nowrap;">
                                <i data-lucide="search" style="width: 18px; height: 18px;"></i>
                                <span>Cek Tiket</span>
                            </button>
                        </form>

                        <?php if ($tiket_not_found): ?>
                            <div class="alert-box alert-error">
                                <i data-lucide="search-x" style="width: 20px; height: 20px; flex-shrink: 0;"></i>
                                <div>
                                    Nomor tiket <strong><?= htmlspecialchars($tiket_query); ?></strong> tidak ditemukan. Periksa kembali penulisan kode tiket Anda.
                                </div>
                            </div>
                        <?php elseif ($tiket_data): ?>
                            <div class="ticket-detail-box">
                                <div class="ticket-detail-header">
                                    <div>
                                        <div style="font-size: 0.78rem; color: var(--gray-600);">Nomor Tiket</div>
                                        <div style="font-family: 'Courier New', monospace; font-size: 1.15rem; font-weight: 800; color: var(--dark);">
                                            <?= htmlspecialchars($tiket_data['nomor_tiket']); ?>
                                        </div>
                                    </div>
                                    <span class="status-pill status-<?= htmlspecialchars($tiket_data['status']); ?>">
                                        <i data-lucide="circle-dot" style="width: 14px; height: 14px;"></i>
                                        <?= htmlspecialchars($tiket_data['status']); ?>
                                    </span>
                                </div>

                                <div class="ticket-detail-body">
                                    <div class="ticket-meta-grid">
                                        <div class="ticket-meta-item">
                                            <span>Pengirim</span>
                                            <strong><?= htmlspecialchars($tiket_data['nama']); ?> (<?= htmlspecialchars($tiket_data['peran']); ?>)</strong>
                                        </div>
                                        <div class="ticket-meta-item">
                                            <span>Email</span>
                                            <strong><?= htmlspecialchars($tiket_data['email']); ?></strong>
                                        </div>
                                        <div class="ticket-meta-item">
                                            <span>Kategori</span>
                                            <strong><?= htmlspecialchars($tiket_data['kategori']); ?></strong>
                                        </div>
                                        <div class="ticket-meta-item">
                                            <span>Tanggal Dikirim</span>
                                            <strong><?= date('d M Y, H:i', strtotime($tiket_data['created_at'])); ?> WIB</strong>
                                        </div>
                                    </div>

                                    <div class="message-bubble">
                                        <div style="font-size: 0.82rem; font-weight: 700; color: var(--gray-600); margin-bottom: 6px; text-transform: uppercase;">
                                            Subjek: <?= htmlspecialchars($tiket_data['subjek']); ?>
                                        </div>
                                        <div style="color: var(--dark); line-height: 1.7; font-size: 0.96rem;">
                                            <?= nl2br(htmlspecialchars($tiket_data['pesan'])); ?>
                                        </div>
                                    </div>

                                    <?php if (!empty($tiket_data['balasan_admin'])): ?>
                                        <div class="reply-bubble">
                                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
                                                <div style="display: flex; align-items: center; gap: 8px; font-weight: 800; color: #166534; font-size: 0.95rem;">
                                                    <i data-lucide="shield-check" style="width: 18px; height: 18px;"></i>
                                                    <span>Balasan Resmi Admin Sekolah</span>
                                                </div>
                                                <?php if (!empty($tiket_data['dibalas_pada'])): ?>
                                                    <span style="font-size: 0.8rem; color: #15803d;">
                                                        <?= date('d M Y, H:i', strtotime($tiket_data['dibalas_pada'])); ?> WIB
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="color: #0f172a; line-height: 1.75; font-size: 0.96rem;">
                                                <?= nl2br(htmlspecialchars($tiket_data['balasan_admin'])); ?>
                                            </div>
                                            <?php if (!empty($tiket_data['nama_admin_pembalas'])): ?>
                                                <div style="margin-top: 12px; font-size: 0.82rem; color: #166534; font-weight: 600;">
                                                    Ditanggapi oleh: <?= htmlspecialchars($tiket_data['nama_admin_pembalas']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="waiting-bubble">
                                            <strong style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                                <i data-lucide="clock" style="width: 18px; height: 18px;"></i>
                                                Menunggu Tanggapan Admin
                                            </strong>
                                            Masukan Anda telah tercatat dengan status <strong><?= htmlspecialchars($tiket_data['status']); ?></strong>. Tim admin SMA Negeri 8 Banda Aceh akan segera meninjau dan memberikan tanggapan. Silakan cek kembali secara berkala dengan nomor tiket ini.
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- KOLOM KANAN: PANDUAN & KONTAK -->
            <aside class="info-sidebar-card">
                <h3>
                    <i data-lucide="info" style="width: 20px; height: 20px; color: var(--primary);"></i>
                    Alur Layanan Tiket
                </h3>
                <ul class="info-step-list">
                    <li>
                        <span class="step-num">1</span>
                        <div><strong>Isi Formulir</strong><br>Tuliskan identitas, email aktif, serta masukan atau saran Anda dengan jelas.</div>
                    </li>
                    <li>
                        <span class="step-num">2</span>
                        <div><strong>Simpan Nomor Tiket</strong><br>Sistem otomatis membuat kode tiket unik seperti <code>MSN-20261209-XXXX</code>.</div>
                    </li>
                    <li>
                        <span class="step-num">3</span>
                        <div><strong>Pantau Balasan</strong><br>Gunakan menu <em>Cek Tiket &amp; Balasan Admin</em> atau periksa kotak masuk email Anda untuk membaca tanggapan sekolah.</div>
                    </li>
                </ul>

                <div class="contact-quick-box">
                    <strong style="font-size: 0.96rem;">Kontak Resmi Sekolah</strong>
                    <p><i data-lucide="map-pin" style="width: 16px; height: 16px; color: var(--accent);"></i> Jl. Tgk. Chik Dipineung Raya, Kota Banda Aceh</p>
                    <p><i data-lucide="phone" style="width: 16px; height: 16px; color: var(--accent);"></i> (+62) 878-8389-1042</p>
                    <p><i data-lucide="mail" style="width: 16px; height: 16px; color: var(--accent);"></i> sman8bandaaceh01@gmail.com</p>
                </div>
            </aside>
        </div>
    </div>
</section>

<script>
function copyTicketNumber() {
    const codeEl = document.getElementById('ticketCodeVal');
    const btnText = document.getElementById('copyBtnText');
    if (!codeEl) return;

    navigator.clipboard.writeText(codeEl.textContent.trim()).then(() => {
        if (btnText) {
            btnText.textContent = 'Tersalin!';
            setTimeout(() => {
                btnText.textContent = 'Salin Nomor Tiket';
            }, 2000);
        }
    });
}
</script>

<?php include 'includes/footer.php'; ?>
