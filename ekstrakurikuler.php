<?php 
    $page_title = "Ekstrakurikuler";
    $current_page = "ekstrakurikuler"; 

    // 1. Hubungkan Koneksi Database & Visitor Counter
    require_once __DIR__ . '/admin/config/koneksi.php';
    include 'includes/visitor_counter.php';

    // 2. Ambil Data Ekstrakurikuler Aktif dari Tabel MySQL
    $data_ekskul = [];
    $total_siswa_tercatat = 0;

    if (isset($koneksi) && $koneksi) {
        $query_ekskul = "SELECT id, nama, pembina, kategori, ikon, deskripsi, jumlah_siswa
                         FROM ekstrakurikuler
                         WHERE status = 'Aktif'
                         ORDER BY urutan ASC, id ASC";
        $result_ekskul = mysqli_query($koneksi, $query_ekskul);

        if ($result_ekskul && mysqli_num_rows($result_ekskul) > 0) {
            while ($row = mysqli_fetch_assoc($result_ekskul)) {
                $jml_siswa = (int) ($row['jumlah_siswa'] ?? 0);
                $total_siswa_tercatat += $jml_siswa;

                $data_ekskul[] = [
                    'id'           => (int) $row['id'],
                    'nama'         => $row['nama'],
                    'pembina'      => $row['pembina'],
                    'kategori'     => $row['kategori'],
                    'ikon'         => $row['ikon'] ?: 'award',
                    'deskripsi'    => $row['deskripsi'],
                    'jumlah_siswa' => $jml_siswa
                ];
            }
        }
    }

    // Hitung ringkasan otomatis dari data database
    $jumlah_ekskul   = count($data_ekskul);
    $daftar_pembina  = array_values(array_unique(array_filter(array_column($data_ekskul, 'pembina'))));
    $jumlah_pembina  = count($daftar_pembina);
    $daftar_kategori = array_values(array_unique(array_filter(array_column($data_ekskul, 'kategori'))));
    $jumlah_kategori = count($daftar_kategori);
    $siswa_terlibat  = $total_siswa_tercatat > 0 ? $total_siswa_tercatat : 840;

    // Helper inisial pembina untuk badge avatar kecil
    function get_inisial_pembina($nama) {
        $bersih = preg_replace('/\b(Br|Bin|Binti)\b/i', '', trim($nama));
        $bagian = preg_split('/\s+/', trim($bersih));
        $huruf = '';
        foreach (array_slice($bagian, 0, 2) as $kata) {
            if ($kata !== '') {
                $huruf .= mb_strtoupper(mb_substr($kata, 0, 1, 'UTF-8'), 'UTF-8');
            }
        }
        return $huruf ?: 'PB';
    }

    include 'includes/header.php';
?>

<!-- LINK CSS KHUSUS KESISWAAN -->
<link rel="stylesheet" href="assets/css/kesiswaan.css">

<style>
    :root {
        --ekskul-orange: #ea580c;
        --ekskul-orange-dark: #c2410c;
        --ekskul-orange-deep: #9a3412;
        --ekskul-orange-soft: #ffedd5;
        --ekskul-orange-tint: #fff7ed;
        --ekskul-orange-border: #fdba74;
    }

    /* Ringkasan metrik beraksen oranye */
    .ekskul-metrics-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 36px;
    }

    .ekskul-metric-card {
        background: #ffffff;
        border: 1px solid #fed7aa;
        border-radius: 14px;
        padding: 18px 20px;
        display: flex;
        align-items: center;
        gap: 14px;
        box-shadow: 0 4px 14px rgba(234, 88, 12, 0.08);
        transition: transform 0.25s cubic-bezier(0.22, 1, 0.36, 1),
                    box-shadow 0.25s cubic-bezier(0.22, 1, 0.36, 1),
                    border-color 0.25s ease;
    }

    .ekskul-metric-card:hover {
        transform: translateY(-4px);
        border-color: var(--ekskul-orange);
        box-shadow: 0 16px 28px -10px rgba(234, 88, 12, 0.22);
    }

    .ekskul-metric-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: var(--ekskul-orange-soft);
        color: var(--ekskul-orange-dark);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .ekskul-metric-value {
        display: block;
        font-size: 1.45rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.15;
    }

    .ekskul-metric-label {
        display: block;
        font-size: 0.82rem;
        color: #64748b;
        margin-top: 3px;
    }

    /* Toolbar tombol filter & pencarian beraksen oranye */
    .ekskul-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 28px;
    }

    .ekskul-filter-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .filter-chip {
        padding: 8px 14px;
        border-radius: 999px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 0.84rem;
        font-weight: 500;
        cursor: pointer;
        transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
    }

    .filter-chip:hover {
        transform: translateY(-2px);
        border-color: var(--ekskul-orange);
        color: var(--ekskul-orange-dark);
        background: var(--ekskul-orange-tint);
        box-shadow: 0 6px 14px -6px rgba(234, 88, 12, 0.22);
    }

    .filter-chip.active {
        background: linear-gradient(135deg, #f97316 0%, var(--ekskul-orange-dark) 100%);
        border-color: var(--ekskul-orange-dark);
        color: #ffffff;
        box-shadow: 0 8px 18px -6px rgba(234, 88, 12, 0.38);
    }

    .ekskul-search-box {
        position: relative;
        min-width: 280px;
        flex: 0 1 340px;
    }

    .ekskul-search-box input {
        width: 100%;
        padding: 11px 16px 11px 42px;
        border-radius: 12px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        font-size: 0.9rem;
        color: #0f172a;
        outline: none;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .ekskul-search-box input:focus {
        border-color: var(--ekskul-orange);
        box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.16);
    }

    .ekskul-search-box svg {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        width: 17px;
        height: 17px;
        color: var(--ekskul-orange-dark);
        pointer-events: none;
    }

    /* Tampilan card ekstrakurikuler (warna tiap kategori dipertahankan, ditambah efek gerak & bayangan) */
    .ekskul-cards-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 22px;
    }

    .ekskul-card-v2 {
        position: relative;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        padding: 22px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 18px;
        overflow: hidden;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        will-change: transform, box-shadow;
        transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1),
                    box-shadow 0.28s cubic-bezier(0.22, 1, 0.36, 1),
                    border-color 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .ekskul-card-v2::before {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: var(--card-accent, #0284c7);
        transition: height 0.25s ease;
    }

    .ekskul-card-v2:hover {
        transform: translateY(-7px) scale(1.01);
        border-color: var(--card-accent, #cbd5e1);
        box-shadow: 0 20px 36px -12px rgba(15, 23, 42, 0.2);
    }

    .ekskul-card-v2:hover::before {
        height: 6px;
    }

    .ekskul-card-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 14px;
    }

    .ekskul-icon-badge {
        width: 46px;
        height: 46px;
        border-radius: 13px;
        background: var(--card-soft, #f0f9ff);
        color: var(--card-accent, #0284c7);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .ekskul-card-v2:hover .ekskul-icon-badge {
        transform: translateY(-2px) rotate(-4deg) scale(1.05);
    }

    .ekskul-cat-pill {
        padding: 5px 11px;
        border-radius: 999px;
        background: var(--card-soft, #f0f9ff);
        color: var(--card-accent, #0284c7);
        font-size: 0.76rem;
        font-weight: 600;
        letter-spacing: 0.01em;
    }

    .ekskul-card-title {
        margin: 0 0 8px;
        font-size: 1.12rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.35;
    }

    .ekskul-card-desc {
        margin: 0;
        font-size: 0.88rem;
        color: #64748b;
        line-height: 1.58;
    }

    .ekskul-advisor-box {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border-radius: 12px;
        background: #f8fafc;
        border: 1px solid #f1f5f9;
        transition: transform 0.25s ease, background-color 0.25s ease;
    }

    .ekskul-card-v2:hover .ekskul-advisor-box {
        transform: translateX(3px);
        background: #f1f5f9;
    }

    .ekskul-advisor-avatar {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        background: var(--card-accent, #0284c7);
        color: #ffffff;
        font-size: 0.78rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .ekskul-advisor-meta {
        min-width: 0;
    }

    .ekskul-advisor-role {
        display: block;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        font-weight: 600;
    }

    .ekskul-advisor-name {
        display: block;
        font-size: 0.9rem;
        font-weight: 600;
        color: #1e293b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Variasi warna aksen per bidang (tidak diubah) */
    .accent-olahraga { --card-accent: #0284c7; --card-soft: #e0f2fe; }
    .accent-bahasa   { --card-accent: #0f766e; --card-soft: #ccfbf1; }
    .accent-sains    { --card-accent: #4338ca; --card-soft: #e0e7ff; }
    .accent-seni     { --card-accent: #be185d; --card-soft: #fce7f3; }
    .accent-karakter { --card-accent: #b45309; --card-soft: #fef3c7; }

    @media (max-width: 1024px) {
        .ekskul-metrics-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .ekskul-cards-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 640px) {
        .ekskul-metrics-grid,
        .ekskul-cards-grid {
            grid-template-columns: 1fr;
        }
        .ekskul-search-box {
            min-width: 100%;
        }
    }
</style>

<!-- PAGE BANNER -->
<section class="page-banner">
    <div class="container">
        <div class="breadcrumb">
            <a href="index.php">Beranda</a>
            <i data-lucide="chevron-right" style="width: 14px; height: 14px;"></i>
            <a href="kesiswaan.php">Kesiswaan</a>
            <i data-lucide="chevron-right" style="width: 14px; height: 14px;"></i>
            <span>Ekstrakurikuler</span>
        </div>
        <h1 class="page-title">Ekstrakurikuler</h1>
    </div>
</section>

<!-- MAIN CONTENT SECTION -->
<section class="academic-section">
    <div class="container">

        <div class="section-header" style="text-align: center; max-width: 700px; margin: 0 auto 36px auto;">
            <span class="section-tag">Minat &amp; Bakat Siswa</span>
            <h2 class="section-title">Daftar Ekstrakurikuler &amp; Pembina</h2>
            <p>Wadah pengembangan bakat, minat, kepemimpinan, dan prestasi peserta didik SMA Negeri 8 Banda Aceh.</p>
        </div>

        <!-- Ringkasan Statistik Beraksen Oranye -->
        <div class="ekskul-metrics-grid">
            <div class="ekskul-metric-card">
                <div class="ekskul-metric-icon">
                    <i data-lucide="layers"></i>
                </div>
                <div>
                    <span class="ekskul-metric-value"><?php echo $jumlah_ekskul; ?></span>
                    <span class="ekskul-metric-label">Jumlah Ekstrakurikuler</span>
                </div>
            </div>

            <div class="ekskul-metric-card">
                <div class="ekskul-metric-icon">
                    <i data-lucide="users"></i>
                </div>
                <div>
                    <span class="ekskul-metric-value"><?php echo number_format($siswa_terlibat); ?></span>
                    <span class="ekskul-metric-label">Siswa yang Ikut</span>
                </div>
            </div>

            <div class="ekskul-metric-card">
                <div class="ekskul-metric-icon">
                    <i data-lucide="user-check"></i>
                </div>
                <div>
                    <span class="ekskul-metric-value"><?php echo $jumlah_pembina; ?></span>
                    <span class="ekskul-metric-label">Guru Pembina</span>
                </div>
            </div>

            <div class="ekskul-metric-card">
                <div class="ekskul-metric-icon">
                    <i data-lucide="award"></i>
                </div>
                <div>
                    <span class="ekskul-metric-value"><?php echo $jumlah_kategori; ?></span>
                    <span class="ekskul-metric-label">Bidang Peminatan</span>
                </div>
            </div>
        </div>

        <!-- Filter & Pencarian -->
        <div class="ekskul-toolbar">
            <div class="ekskul-filter-chips" id="filterChips">
                <button type="button" class="filter-chip active" data-kategori="semua">Semua (<?php echo $jumlah_ekskul; ?>)</button>
                <?php foreach ($daftar_kategori as $kat): ?>
                    <button type="button" class="filter-chip" data-kategori="<?php echo htmlspecialchars(strtolower($kat)); ?>">
                        <?php echo htmlspecialchars($kat); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="ekskul-search-box">
                <i data-lucide="search"></i>
                <input type="text" id="searchEkskul" placeholder="Cari ekstrakurikuler atau pembina...">
            </div>
        </div>

        <!-- Grid Card Ekstrakurikuler -->
        <div class="ekskul-cards-grid" id="ekskulGrid">
            <?php if (!empty($data_ekskul)): ?>
                <?php 
                    foreach ($data_ekskul as $ekskul): 
                        $kat_lower = strtolower($ekskul['kategori']);
                        $accent_class = 'accent-karakter';
                        if (strpos($kat_lower, 'olahraga') !== false || strpos($kat_lower, 'bela diri') !== false) {
                            $accent_class = 'accent-olahraga';
                        } elseif (strpos($kat_lower, 'bahasa') !== false) {
                            $accent_class = 'accent-bahasa';
                        } elseif (strpos($kat_lower, 'sains') !== false || strpos($kat_lower, 'riset') !== false) {
                            $accent_class = 'accent-sains';
                        } elseif (strpos($kat_lower, 'seni') !== false) {
                            $accent_class = 'accent-seni';
                        }
                ?>
                <article class="ekskul-card-v2 <?php echo $accent_class; ?>" data-kategori="<?php echo htmlspecialchars($kat_lower); ?>">
                    <div>
                        <div class="ekskul-card-top">
                            <div class="ekskul-icon-badge">
                                <i data-lucide="<?php echo htmlspecialchars($ekskul['ikon']); ?>"></i>
                            </div>
                            <span class="ekskul-cat-pill"><?php echo htmlspecialchars($ekskul['kategori']); ?></span>
                        </div>

                        <h3 class="ekskul-card-title ekskul-nama"><?php echo htmlspecialchars($ekskul['nama']); ?></h3>
                        <p class="ekskul-card-desc"><?php echo htmlspecialchars($ekskul['deskripsi']); ?></p>
                    </div>

                    <div class="ekskul-advisor-box">
                        <div class="ekskul-advisor-avatar" aria-hidden="true">
                            <?php echo htmlspecialchars(get_inisial_pembina($ekskul['pembina'])); ?>
                        </div>
                        <div class="ekskul-advisor-meta">
                            <span class="ekskul-advisor-role">Guru Pembina</span>
                            <span class="ekskul-advisor-name ekskul-pembina" title="<?php echo htmlspecialchars($ekskul['pembina']); ?>">
                                <?php echo htmlspecialchars($ekskul['pembina']); ?>
                            </span>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color: #64748b; grid-column: 1 / -1; padding: 24px; text-align: center;">
                    Belum ada data ekstrakurikuler aktif yang ditampilkan.
                </p>
            <?php endif; ?>
        </div>

        <div id="emptyEkskul" style="display: none; text-align: center; padding: 48px 20px; color: #64748b;">
            <i data-lucide="search-x" style="width: 40px; height: 40px; margin-bottom: 10px; opacity: 0.6;"></i>
            <p style="margin: 0;">Tidak ada ekstrakurikuler yang cocok dengan filter atau kata kunci Anda.</p>
        </div>

    </div>
</section>

<script>
(function() {
    const searchInput = document.getElementById('searchEkskul');
    const chips = document.querySelectorAll('#filterChips .filter-chip');
    const cards = document.querySelectorAll('#ekskulGrid .ekskul-card-v2');
    const emptyState = document.getElementById('emptyEkskul');
    let activeKategori = 'semua';

    function applyFilters() {
        const keyword = (searchInput?.value || '').toLowerCase().trim();
        let visible = 0;

        cards.forEach(card => {
            const nama = (card.querySelector('.ekskul-nama')?.textContent || '').toLowerCase();
            const pembina = (card.querySelector('.ekskul-pembina')?.textContent || '').toLowerCase();
            const kategori = (card.dataset.kategori || '').toLowerCase();

            const matchKategori = (activeKategori === 'semua') || (kategori === activeKategori);
            const matchKeyword = !keyword || nama.includes(keyword) || pembina.includes(keyword) || kategori.includes(keyword);

            if (matchKategori && matchKeyword) {
                card.style.display = 'flex';
                visible++;
            } else {
                card.style.display = 'none';
            }
        });

        if (emptyState) {
            emptyState.style.display = visible === 0 ? 'block' : 'none';
        }
    }

    chips.forEach(chip => {
        chip.addEventListener('click', function() {
            chips.forEach(c => c.classList.remove('active'));
            this.classList.add('active');
            activeKategori = (this.dataset.kategori || 'semua').toLowerCase();
            applyFilters();
        });
    });

    searchInput?.addEventListener('input', applyFilters);
})();
</script>

<?php include 'includes/footer.php'; ?>