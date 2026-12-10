<?php 
    $page_title = "Layanan Akademik";
    $current_page = "akademik"; 

    // Data Pillar Utama Akademik
    $sub_menu = [
        [
            'title' => 'Kurikulum Pembelajaran',
            'desc'  => 'Informasi penerapan Kurikulum Merdeka, capaian pembelajaran, dan metode pengajaran interaktif.',
            'icon'  => 'book-open',
            'link'  => 'kurikulum.php'
        ],
        [
            'title' => 'Kalender Akademik',
            'desc'  => 'Jadwal KBM, ujian semester, agenda kegiatan sekolah, dan hari libur nasional.',
            'icon'  => 'calendar',
            'link'  => 'kalender.php'
        ],
        [
            'title' => 'Jadwal Pelajaran',
            'desc'  => 'Informasi alokasi waktu dan tautan unduhan dokumen jadwal KBM harian tiap kelas.',
            'icon'  => 'clock',
            'link'  => 'jadwal.php'
        ],
        [
            'title' => 'Guru & Staf Pendidik',
            'desc'  => 'Direktori tenaga pendidik profesional yang siap mendampingi proses belajar siswa.',
            'icon'  => 'users',
            'link'  => 'guru.php'
        ]
    ];

    // Data Pengumuman Terbaru
    $pengumuman = [
        [
            'tgl' => '25 Agu 2026',
            'judul' => 'Jadwal Penilaian Tengah Semester (PTS) Ganjil',
            'ringkasan' => 'Pelaksanaan PTS Ganjil akan dimulai pertengahan September. Silakan unduh jadwal resmi.'
        ],
        [
            'tgl' => '10 Agu 2026',
            'judul' => 'Panduan Akses Portal E-Learning Pembelajaran',
            'ringkasan' => 'Bagi siswa baru, silakan aktifkan akun E-Learning melalui panduan teknis berikut.'
        ]
    ];

    $kalender_pdf_url = 'assets/doc/Rev_Kalender Pendidikan SMAN 8 2026-2027.pdf';

    include 'includes/header.php'; 
?>

<!-- LINK CSS KHUSUS AKADEMIK -->
<link rel="stylesheet" href="assets/css/akademik.css">

<!-- STYLE MODAL AKADEMIK (GRADASI ORANYE & UKURAN BESAR) -->
<style>
    .modal-akademik-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.72);
        backdrop-filter: blur(7px);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 24px;
        z-index: 9999;
        opacity: 0;
        transition: opacity 0.25s ease;
    }

    .modal-akademik-backdrop.is-open {
        display: flex;
        opacity: 1;
    }

    .modal-akademik-box {
        width: 100%;
        max-width: 960px;
        max-height: 92vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        background: #ffffff;
        border-radius: 24px;
        box-shadow: 0 30px 75px rgba(15, 23, 42, 0.35);
        transform: translateY(22px) scale(0.97);
        transition: transform 0.28s ease;
        position: relative;
    }

    .modal-akademik-box--pdf {
        max-width: 1120px;
        height: 88vh;
    }

    .modal-akademik-box--compact {
        max-width: 640px;
    }

    .modal-akademik-backdrop.is-open .modal-akademik-box {
        transform: translateY(0) scale(1);
    }

    .modal-akademik-header {
        background: linear-gradient(135deg, #ea580c 0%, #f97316 55%, #fb923c 100%);
        color: #ffffff;
        padding: 32px 36px;
        position: relative;
        flex-shrink: 0;
    }

    .modal-badge {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: rgba(255, 255, 255, 0.2);
        border: 1px solid rgba(255, 255, 255, 0.35);
        color: #ffffff;
        font-size: 13.5px;
        font-weight: 700;
        letter-spacing: 0.3px;
        padding: 7px 15px;
        border-radius: 999px;
        margin-bottom: 14px;
    }

    .modal-akademik-header h3 {
        margin: 0 0 10px 0;
        font-size: 29px;
        font-weight: 800;
        color: #ffffff;
        line-height: 1.25;
        padding-right: 48px;
    }

    .modal-akademik-header p {
        margin: 0;
        font-size: 16.5px;
        line-height: 1.65;
        color: rgba(255, 255, 255, 0.96);
        max-width: 760px;
    }

    .btn-close-modal {
        position: absolute;
        top: 24px;
        right: 24px;
        width: 46px;
        height: 46px;
        border-radius: 50%;
        border: 1px solid rgba(255, 255, 255, 0.35);
        background: rgba(255, 255, 255, 0.2);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: background 0.2s ease, transform 0.2s ease;
    }

    .btn-close-modal:hover {
        background: rgba(255, 255, 255, 0.32);
        transform: rotate(90deg);
    }

    .modal-akademik-body {
        padding: 32px 36px;
        color: #334155;
        overflow-y: auto;
        flex: 1 1 auto;
    }

    .modal-akademik-body--pdf {
        padding: 0;
        display: flex;
        flex-direction: column;
        background: #f1f5f9;
    }

    .elearning-status-card {
        background: #fffaf5;
        border: 1px solid #fed7aa;
        border-radius: 18px;
        padding: 22px;
        display: flex;
        align-items: flex-start;
        gap: 16px;
    }

    .elearning-status-icon {
        width: 52px;
        height: 52px;
        border-radius: 14px;
        background: #ffedd5;
        color: #ea580c;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .elearning-status-content h4 {
        margin: 0 0 8px 0;
        font-size: 18px;
        font-weight: 700;
        color: #0f172a;
    }

    .elearning-status-content p {
        margin: 0;
        font-size: 15.5px;
        line-height: 1.65;
        color: #475569;
    }

    .pdf-frame-wrapper {
        width: 100%;
        height: 100%;
        min-height: 460px;
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
    }

    .pdf-frame {
        width: 100%;
        height: 100%;
        min-height: 520px;
        border: none;
        flex: 1 1 auto;
        background: #ffffff;
    }

    .pdf-fallback-box {
        padding: 24px 32px;
        background: #fff7ed;
        border-top: 1px solid #fed7aa;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        font-size: 15px;
        color: #7c2d12;
    }

    .kurikulum-highlight-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 18px;
        margin-bottom: 28px;
    }

    .kurikulum-pill-card {
        background: #fffaf5;
        border: 1px solid #ffffff;
        border-radius: 18px;
        padding: 20px;
    }

    .kurikulum-pill-card .pill-title {
        font-size: 17px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 10px 0;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .kurikulum-pill-card p {
        margin: 0;
        font-size: 15px;
        line-height: 1.65;
        color: #475569;
    }

    .kurikulum-section-title {
        font-size: 18.5px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 14px 0;
    }

    .p5-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 28px;
    }

    .p5-tag {
        background: #fff7ed;
        color: #c2410c;
        border: 1px solid #fdba74;
        font-size: 14.5px;
        font-weight: 700;
        padding: 8px 16px;
        border-radius: 999px;
    }

    .kurikulum-keunggulan-list {
        list-style: none;
        padding: 0;
        margin: 0;
        display: grid;
        gap: 14px;
    }

    .kurikulum-keunggulan-list li {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        font-size: 16px;
        line-height: 1.65;
        color: #334155;
    }

    .modal-akademik-footer {
        padding: 20px 36px;
        background: #fffaf5;
        border-top: 1px solid #fed7aa;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 14px;
        flex-shrink: 0;
    }

    .modal-akademik-footer--space {
        justify-content: space-between;
    }

    .btn-modal-tutup {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 24px;
        border-radius: 12px;
        border: none;
        background: linear-gradient(135deg, #ea580c 0%, #f97316 100%);
        color: #ffffff;
        font-size: 15.5px;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 8px 20px rgba(234, 88, 12, 0.25);
        transition: transform 0.15s ease, box-shadow 0.2s ease, filter 0.2s ease;
    }

    .btn-modal-tutup:hover {
        filter: brightness(1.05);
        transform: translateY(-1px);
        box-shadow: 0 10px 24px rgba(234, 88, 12, 0.32);
    }

    .btn-modal-pdf-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 20px;
        border-radius: 12px;
        background: #ffffff;
        border: 1.5px solid #ea580c;
        color: #c2410c;
        font-size: 15px;
        font-weight: 700;
        text-decoration: none;
        transition: background 0.2s ease, color 0.2s ease;
    }

    .btn-modal-pdf-link:hover {
        background: #fff7ed;
        color: #9a3412;
    }

    @media (max-width: 768px) {
        .modal-akademik-backdrop {
            padding: 12px;
        }

        .modal-akademik-header,
        .modal-akademik-body,
        .modal-akademik-footer {
            padding-left: 20px;
            padding-right: 20px;
        }

        .modal-akademik-header h3 {
            font-size: 23px;
        }

        .modal-akademik-header p {
            font-size: 15px;
        }

        .elearning-status-card {
            flex-direction: column;
        }
    }
</style>

<!-- PAGE BANNER (Sesuai gaya Banner Fasilitas) -->
<section class="page-banner">
    <div class="container">
        <div class="breadcrumb">
            <a href="index.php">Beranda</a>
            <i data-lucide="chevron-right" style="width: 14px; height: 14px;"></i>
            <span>Akademik</span>
        </div>
        <h1 class="page-title">Layanan Akademik</h1>
    </div>
</section>

<!-- MAIN CONTENT SECTION -->
<section class="academic-section">
    <div class="container">
        
        <!-- Header Section -->
        <div class="section-header" style="text-align: center; max-width: 700px; margin: 0 auto 50px auto;">
            <span class="section-tag">Pendidikan & Pembelajaran</span>
            <h2 class="section-title">Pilar Utama Akademik</h2>
            <p>Mewujudkan pendidikan berkualitas, inovatif, dan berkarakter melalui sistem pembelajaran terstruktur.</p>
        </div>

        <!-- 1. GRID PILAR UTAMA (Komposisi Pertama, Style Fasilitas) -->
        <div class="academic-grid">
            <?php foreach ($sub_menu as $item): 
                $isKurikulum = ($item['link'] === 'kurikulum.php');
                $isKalender  = ($item['link'] === 'kalender.php');
                $modalClass  = $isKurikulum ? 'js-open-modal' : ($isKalender ? 'js-open-modal' : '');
                $modalTarget = $isKurikulum ? '#modalKurikulumMerdeka' : ($isKalender ? '#modalKalenderPdf' : '');
            ?>
                <div class="academic-card">
                    <div class="academic-icon">
                        <i data-lucide="<?= $item['icon']; ?>"></i>
                    </div>
                    <h3><?= $item['title']; ?></h3>
                    <p><?= $item['desc']; ?></p>
                    <a 
                        href="<?= $isKalender ? htmlspecialchars($kalender_pdf_url) : $item['link']; ?>" 
                        class="btn-detail <?= $modalClass; ?>"
                        <?php if ($modalTarget !== ''): ?>
                            role="button"
                            aria-haspopup="dialog"
                            aria-controls="<?= ltrim($modalTarget, '#'); ?>"
                            data-modal-target="<?= $modalTarget; ?>"
                        <?php endif; ?>
                    >
                        Lihat Selengkapnya <i data-lucide="arrow-right" style="width: 16px; height: 16px;"></i>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- 2. LAYOUT 2 KOLOM (Pengumuman & Quick Download) -->
        <div class="two-column-layout">
            
            <!-- Kolom Kiri: Pengumuman Akademik -->
            <div class="kolom">
                <div class="column-header">
                    <span class="section-tag">Informasi Terkini</span>
                    <h3>Pengumuman Akademik</h3>
                </div>
                <div class="list-pengumuman">
                    <?php foreach ($pengumuman as $info): ?>
                        <article class="item-pengumuman">
                            <span class="tanggal-badge">
                                <i data-lucide="calendar" style="width: 14px; height: 14px;"></i> <?= $info['tgl']; ?>
                            </span>
                            <h4><a href="#"><?= $info['judul']; ?></a></h4>
                            <p><?= $info['ringkasan']; ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Kolom Kanan: Quick Download & Banner Portal -->
            <div class="kolom">
                <div class="column-header">
                    <span class="section-tag">Akses Cepat</span>
                    <h3>Unduh Dokumen & Portal</h3>
                </div>
                <div class="box-download">
                    <div class="download-item">
                        <div class="download-info">
                            <i data-lucide="file-text" class="icon-file"></i>
                            <span>Kalender Akademik 2026/2027 (PDF)</span>
                        </div>
                        <a href="<?= htmlspecialchars($kalender_pdf_url); ?>" target="_blank" class="btn-download">Unduh</a>
                    </div>
                    <div class="download-item">
                        <div class="download-info">
                            <i data-lucide="file-text" class="icon-file"></i>
                            <span>Jadwal KBM Semester Ganjil (PDF)</span>
                        </div>
                        <a href="#" class="btn-download">Unduh</a>
                    </div>

                    <!-- Banner E-Learning dengan Warna Tema -->
                    <div class="portal-banner">
                        <div class="portal-content">
                            <i data-lucide="laptop" class="portal-icon"></i>
                            <h4>Akses Portal E-Learning</h4>
                            <p>Masuk ke platform pembelajaran digital siswa dan guru.</p>
                            <a 
                                href="#" 
                                class="btn-portal js-open-modal"
                                role="button"
                                aria-haspopup="dialog"
                                aria-controls="modalElearningDev"
                                data-modal-target="#modalElearningDev"
                            >Buka E-Learning</a>
                        </div>
                    </div>
                </div>
            </div>

        </div>

    </div>
</section>

<!-- MODAL 1: KURIKULUM MERDEKA -->
<div id="modalKurikulumMerdeka" class="modal-akademik-backdrop" role="dialog" aria-modal="true" aria-labelledby="modalKurikulumTitle" aria-hidden="true">
    <div class="modal-akademik-box">
        <div class="modal-akademik-header">
            <button type="button" class="btn-close-modal js-close-modal" aria-label="Tutup pop-up">
                <i data-lucide="x" style="width: 22px; height: 22px;"></i>
            </button>
            <div class="modal-badge">
                <i data-lucide="sparkles" style="width: 17px; height: 17px;"></i>
                Kurikulum Aktif Tahun Ajaran 2026/2027
            </div>
            <h3 id="modalKurikulumTitle">Kurikulum Merdeka</h3>
            <p>Kurikulum yang digunakan saat ini dengan pendekatan pembelajaran yang berpusat pada peserta didik, fleksibel, serta menekankan penguasaan kompetensi esensial dan pembentukan karakter.</p>
        </div>

        <div class="modal-akademik-body">
            <div class="kurikulum-highlight-grid">
                <div class="kurikulum-pill-card">
                    <div class="pill-title">
                        <i data-lucide="target" style="width: 22px; height: 22px; color: #b45309; flex-shrink: 0;"></i>
                        Capaian Pembelajaran (CP)
                    </div>
                    <p>Berfokus pada materi esensial agar peserta didik memiliki ruang yang cukup untuk memahami konsep secara mendalam.</p>
                </div>
                <div class="kurikulum-pill-card kurikulum-pill-card--kontras">
                    <div class="pill-title">
                        <i data-lucide="layers" style="width: 22px; height: 22px; color: #1d4ed8; flex-shrink: 0;"></i>
                        Pembelajaran Berdiferensiasi
                    </div>
                    <p>Menyesuaikan proses belajar dengan kesiapan, minat, dan gaya belajar tiap peserta didik.</p>
                </div>
                <div class="kurikulum-pill-card">
                    <div class="pill-title">
                        <i data-lucide="award" style="width: 22px; height: 22px; color: #b45309; flex-shrink: 0;"></i>
                        Asesmen Formatif & Sumatif
                    </div>
                    <p>Memantau perkembangan belajar secara berkala untuk memberikan umpan balik yang terarah.</p>
                </div>
            </div>

            <h4 class="kurikulum-section-title">
                <i data-lucide="compass" style="width: 20px; height: 20px; color: #1d4ed8;"></i>
                Projek Penguatan Profil Pelajar Pancasila (P5)
            </h4>
            <div class="p5-tags">
                <span class="p5-tag">Beriman & Bertakwa</span>
                <span class="p5-tag">Berkebinekaan Global</span>
                <span class="p5-tag">Bergotong Royong</span>
                <span class="p5-tag">Mandiri</span>
                <span class="p5-tag">Bernalar Kritis</span>
                <span class="p5-tag">Kreatif</span>
            </div>

            <h4 class="kurikulum-section-title">
                <i data-lucide="list-checks" style="width: 20px; height: 20px; color: #0f766e;"></i>
                Keunggulan Penerapan Kurikulum Merdeka
            </h4>
            <ul class="kurikulum-keunggulan-list">
                <li>
                    <i data-lucide="check-circle-2" style="width: 22px; height: 22px; color: #0f766e; flex-shrink: 0; margin-top: 2px;"></i>
                    <span><strong>Lebih Relevan & Interaktif:</strong> Mengaitkan materi pembelajaran dengan konteks nyata, proyek kolaboratif, dan pemanfaatan teknologi digital.</span>
                </li>
                <li>
                    <i data-lucide="check-circle-2" style="width: 22px; height: 22px; color: #0f766e; flex-shrink: 0; margin-top: 2px;"></i>
                    <span><strong>Ruang Eksplorasi Bakat & Minat:</strong> Memberikan keleluasaan bagi siswa mengembangkan potensi dan arah studi lanjut sesuai minat.</span>
                </li>
                <li>
                    <i data-lucide="check-circle-2" style="width: 22px; height: 22px; color: #0f766e; flex-shrink: 0; margin-top: 2px;"></i>
                    <span><strong>Penguatan Karakter Nyata:</strong> Menumbuhkan kemandirian, kepedulian sosial, dan kerja sama tim melalui kegiatan proyek tematik.</span>
                </li>
            </ul>
        </div>

        <div class="modal-akademik-footer">
            <button type="button" class="btn-modal-tutup js-close-modal">
                Tutup
            </button>
        </div>
    </div>
</div>

<!-- MODAL 2: PDF KALENDER AKADEMIK -->
<div id="modalKalenderPdf" class="modal-akademik-backdrop" role="dialog" aria-modal="true" aria-labelledby="modalKalenderTitle" aria-hidden="true">
    <div class="modal-akademik-box modal-akademik-box--pdf">
        <div class="modal-akademik-header">
            <button type="button" class="btn-close-modal js-close-modal" aria-label="Tutup pop-up kalender akademik">
                <i data-lucide="x" style="width: 24px; height: 24px;"></i>
            </button>
            <div class="modal-badge">
                <i data-lucide="calendar-days" style="width: 18px; height: 18px;"></i>
                Dokumen Resmi Tahun Ajaran 2026/2027
            </div>
            <h3 id="modalKalenderTitle">Kalender Akademik SMAN 8 (2026/2027)</h3>
            <p>Pratinjau dokumen resmi Kalender Pendidikan SMAN 8 Tahun Ajaran 2026/2027.</p>
        </div>

        <div class="modal-akademik-body modal-akademik-body--pdf">
            <div class="pdf-frame-wrapper">
                <iframe 
                    id="kalenderPdfFrame"
                    class="pdf-frame"
                    data-src="<?= htmlspecialchars($kalender_pdf_url); ?>"
                    src=""
                    title="Kalender Akademik SMAN 8 2026/2027"
                ></iframe>
            </div>
            <div class="pdf-fallback-box">
                <span style="display: inline-flex; align-items: center; gap: 10px;">
                    <i data-lucide="file-text" style="width: 22px; height: 22px; color: #ea580c; flex-shrink: 0;"></i>
                    Jika dokumen PDF tidak tampil sempurna di browser Anda, buka langsung melalui tautan di samping.
                </span>
                <a href="<?= htmlspecialchars($kalender_pdf_url); ?>" target="_blank" rel="noopener noreferrer" class="btn-modal-pdf-link">
                    <i data-lucide="external-link" style="width: 18px; height: 18px;"></i>
                    Buka PDF di Tab Baru
                </a>
            </div>
        </div>

        <div class="modal-akademik-footer modal-akademik-footer--space">
            <a href="<?= htmlspecialchars($kalender_pdf_url); ?>" download class="btn-modal-pdf-link">
                <i data-lucide="download" style="width: 18px; height: 18px;"></i>
                Unduh PDF
            </a>
            <button type="button" class="btn-modal-tutup js-close-modal">
                Tutup
            </button>
        </div>
    </div>
</div>

<!-- MODAL 3: PEMBERITAHUAN PORTAL E-LEARNING DALAM PENGEMBANGAN -->
<div id="modalElearningDev" class="modal-akademik-backdrop" role="dialog" aria-modal="true" aria-labelledby="modalElearningTitle" aria-hidden="true">
    <div class="modal-akademik-box modal-akademik-box--compact">
        <div class="modal-akademik-header">
            <button type="button" class="btn-close-modal js-close-modal" aria-label="Tutup pop-up portal e-learning">
                <i data-lucide="x" style="width: 24px; height: 24px;"></i>
            </button>
            <div class="modal-badge">
                <i data-lucide="wrench" style="width: 18px; height: 18px;"></i>
                Informasi Layanan Digital
            </div>
            <h3 id="modalElearningTitle">Portal E-Learning</h3>
            <p>Akses platform pembelajaran digital siswa dan guru.</p>
        </div>

        <div class="modal-akademik-body">
            <div class="elearning-status-card">
                <div class="elearning-status-icon">
                    <i data-lucide="construction" style="width: 28px; height: 28px;"></i>
                </div>
                <div class="elearning-status-content">
                    <h4>Sedang dalam Pengembangan</h4>
                    <p>Layanan Portal E-Learning saat ini sedang dalam tahap pengembangan dan peningkatan sistem. Silakan cek kembali secara berkala atau hubungi pihak akademik sekolah apabila membutuhkan informasi pembelajaran lebih lanjut.</p>
                </div>
            </div>
        </div>

        <div class="modal-akademik-footer">
            <button type="button" class="btn-modal-tutup js-close-modal">
                Tutup
            </button>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const openTriggers = document.querySelectorAll('.js-open-modal');
        const allModals = document.querySelectorAll('.modal-akademik-backdrop');
        const pdfFrame = document.getElementById('kalenderPdfFrame');
        let activeModal = null;
        let lastFocusedElement = null;

        function openModal(modal, triggerEl) {
            if (!modal) return;
            lastFocusedElement = triggerEl || document.activeElement;
            activeModal = modal;

            if (modal.id === 'modalKalenderPdf' && pdfFrame && pdfFrame.dataset.src) {
                pdfFrame.setAttribute('src', pdfFrame.dataset.src);
            }

            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';

            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons();
            }

            const closeBtn = modal.querySelector('.btn-close-modal');
            if (closeBtn) {
                closeBtn.focus();
            }
        }

        function closeModal(modal) {
            const target = modal || activeModal;
            if (!target) return;

            target.classList.remove('is-open');
            target.setAttribute('aria-hidden', 'true');

            if (target.id === 'modalKalenderPdf' && pdfFrame) {
                pdfFrame.setAttribute('src', '');
            }

            if (activeModal === target) {
                activeModal = null;
            }

            const anyStillOpen = Array.from(allModals).some(function (m) {
                return m.classList.contains('is-open');
            });

            if (!anyStillOpen) {
                document.body.style.overflow = '';
            }

            if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
                lastFocusedElement.focus();
            }
        }

        openTriggers.forEach(function (trigger) {
            trigger.addEventListener('click', function (e) {
                e.preventDefault();
                const targetSelector = trigger.getAttribute('data-modal-target');
                const modal = document.querySelector(targetSelector);
                openModal(modal, trigger);
            });
        });

        allModals.forEach(function (modal) {
            modal.querySelectorAll('.js-close-modal').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    closeModal(modal);
                });
            });

            modal.addEventListener('click', function (e) {
                if (e.target === modal) {
                    closeModal(modal);
                }
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && activeModal) {
                closeModal(activeModal);
            }
        });
    });
</script>

<?php include 'includes/footer.php'; ?>