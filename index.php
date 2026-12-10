<?php 
$page_title = "Beranda";
    $current_page = "home"; 

    // 1. Hubungkan Koneksi Database & Visitor Counter
    require_once __DIR__ . '/admin/config/koneksi.php';
    include 'includes/visitor_counter.php';

    // 2. Ambil Berita dari Database MySQL (Tetap DESC agar tahun terbaru paling atas)
    $data_berita_raw = [];
    $query_berita = "SELECT posts.*, users.nama_lengkap AS penulis 
                     FROM posts 
                     JOIN users ON posts.user_id = users.id 
                     WHERE posts.status = 'Diterbitkan' 
                     ORDER BY posts.created_at DESC LIMIT 6";
    $result_berita = mysqli_query($koneksi, $query_berita);

    if ($result_berita && mysqli_num_rows($result_berita) > 0) {
        while ($row = mysqli_fetch_assoc($result_berita)) {
            $postId = $row['id'];
            $query_media = "SELECT url_atau_file, tipe FROM post_media WHERE post_id = $postId AND jenis = 'gambar' LIMIT 1";
            $res_media = mysqli_query($koneksi, $query_media);
            
            $gambar_url = 'assets/img/noimage-v2.jpg';
            if ($res_media && mysqli_num_rows($res_media) > 0) {
                $m = mysqli_fetch_assoc($res_media);
                $gambar_url = ($m['tipe'] === 'file') ? 'admin/uploads/' . $m['url_atau_file'] : $m['url_atau_file'];
            }

            $data_berita_raw[] = [
                'id'        => $row['id'],
                'slug'      => $row['slug'],
                'judul'     => $row['judul'],
                'ringkasan' => substr(strip_tags($row['konten']), 0, 120) . '...',
                'kategori'  => $row['kategori'],
                'tanggal'   => date('d M Y', strtotime($row['created_at'])),
                'penulis'   => $row['penulis'],
                'gambar'    => $gambar_url
            ];
        }
    }

    // PROSES MEMBALIK URUTAN PER BARIS (PER 2 ITEM):
    // Membagi array menjadi pasangan baris (2 kolom) lalu membalik posisi kiri-kanannya
    $data_berita = [];
    $chunks = array_chunk($data_berita_raw, 2); // Pecah jadi 2 berita per baris

    foreach ($chunks as $chunk) {
        $data_berita = array_merge($data_berita, array_reverse($chunk));
    }

    include 'includes/header.php';
?>

    <!-- 3. HERO SECTION WITH SLIDER -->
    <section class="hero-section">
        <div class="hero-slider">
            <div class="slide active" style="background-image: url('assets/img/hero1.jpg');"></div>
            <div class="slide" style="background-image: url('assets/img/slide1.jpeg');"></div>
            <div class="slide" style="background-image: url('assets/img/hero3.jpg');"></div>
        </div>
        <div class="hero-overlay"></div>

        <div class="container">
            <div class="hero-content">
                <span class="hero-badge"><i data-lucide="sparkles"></i> Official School Portal</span>
                <h2 class="hero-title">SMA Negeri 8 <br><span>Banda Aceh</span></h2>
                <p class="hero-subtitle">Mewujudkan Generasi Unggul, Berkarakter, Berprestasi, dan Berwawasan Global</p>
                <div class="hero-buttons">
                    <a href="#berita" class="btn btn-primary">Berita dan Pengumuman <i data-lucide="arrow-right"></i></a>
                    <a href="#profil" class="btn btn-secondary">Galeri Kegiatan</a>
                </div>
            </div>
        </div>
    </section>

    <!-- 4. FLOATING STATISTIK OVERLAY -->
    <div class="stats-section">
        <div class="container">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><i data-lucide="users"></i></div>
                    <div class="stat-info">
                        <span class="stat-number" data-target="840">0</span>
                        <span class="stat-label">Siswa Aktif</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i data-lucide="user-check"></i></div>
                    <div class="stat-info">
                        <span class="stat-number" data-target="81">0</span>
                        <span class="stat-label">Guru & Tendik</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i data-lucide="award"></i></div>
                    <div class="stat-info">
                        <span class="stat-number" data-target="128">0</span>
                        <span class="stat-label">Prestasi Diraih</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i data-lucide="graduation-cap"></i></div>
                    <div class="stat-info">
                        <span class="stat-number" data-target="4120">0</span>
                        <span class="stat-label">Alumni Tersebar</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 5. SECTION PROFIL SEKOLAH -->
    <section class="section-profile" id="profil">
        <div class="container">
            <div class="profile-grid">
                <div class="principal-card">
                    <img src="assets/img/kepsek.jpeg" alt="Kepala Sekolah" class="principal-img">
                    <div class="principal-details">
                        <h3>Dr. Erlawana, S.Pd., M.Pd</h3>
                        <p>Kepala SMA Negeri 8 Banda Aceh</p>
                    </div>
                </div>

                <div class="profile-content">
                    <span class="section-tag">Sambutan Kepala Sekolah</span>
                    <h2 class="section-title">Membentuk Generasi Cerdas, Unggul & Berkarakter</h2>
                    <p class="profile-description">
                        Selamat datang di portal resmi SMA Negeri 8 Banda Aceh. Kami berkomitmen menyelenggarakan pendidikan berkualitas tinggi yang memadukan keunggulan akademik, pengembangan potensi minat bakat, serta penguatan karakter berpijak pada nilai kebangsaan.
                    </p>

                    <div class="profile-meta">
                        <div class="meta-card">
                            <span class="meta-title">Akreditasi A</span>
                            <span class="meta-sub">Unggul Terverifikasi</span>
                        </div>
                        <div class="meta-card">
                            <span class="meta-title">NPSN 10105340</span>
                            <span class="meta-sub">Kemendikbudristek</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 6. QUICK ACCESS GRID (10 MENU KUNCI) -->
    <section class="section-quickaccess">
        <div class="container">
            <div class="section-header">
                <span class="section-tag">Akses Cepat</span>
                <h2 class="section-title">Layanan Digital Sekolah</h2>
                <p>Portofolio aplikasi & sistem informasi terpadu untuk siswa, guru, dan wali murid.</p>
            </div>

            <div class="quick-grid">
                <a href="https://daftarulang.sma8bna.sch.id/" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="user-plus"></i></div>
                    <h4>PPDB / SPMB</h4>
                    <span class="quick-badge">Pendaftaran</span>
                </a>
                <a href="http://id2.tunnel.my.id:4015/" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="file-text"></i></div>
                    <h4>E-Rapor</h4>
                    <span class="quick-badge">Siswa</span>
                </a>
                <a href="https://perpus.sma8bna.sch.id/" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="book-open"></i></div>
                    <h4>Perpustakaan Digital</h4>
                    <span class="quick-badge">E-Library</span>
                </a>
                <!-- <a href="#elearning" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="monitor"></i></div>
                    <h4>E-Learning</h4>
                    <span class="quick-badge">LMS</span>
                </a> -->
                <a href="#kalender" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="calendar"></i></div>
                    <h4>Kalender Akademik</h4>
                    <span class="quick-badge">Agenda</span>
                </a>
                <a href="https://cetakabsen.sma8bna.sch.id/" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="clock"></i></div>
                    <h4>Presensi</h4>
                    <span class="quick-badge">Absensi Sekolah</span>
                </a>
                <!-- <a href="#pengumuman" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="bell"></i></div>
                    <h4>Pengumuman</h4>
                    <span class="quick-badge">Informasi</span>
                </a> -->
                <a href="kts.php" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="id-card"></i></div>
                    <h4>Kartu Pelajar Digital</h4>
                    <span class="quick-badge">Tanda Pengenal</span>
                </a>
                <!-- <a href="#galeri" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="image"></i></div>
                    <h4>Galeri Kegiatan</h4>
                    <span class="quick-badge">Foto/Video</span>
                </a>
                <a href="#kontak" target="_blank" class="quick-card">
                    <div class="quick-icon"><i data-lucide="phone-call"></i></div>
                    <h4>Hubungi Kami</h4>
                    <span class="quick-badge">Kontak</span>
                </a> -->
            </div>
        </div>
    </section>

    <!-- 7. SECTION BERITA & ARTIKEL TERBARU DENGAN SIDEBAR -->
    <section class="section-berita" id="berita">
        <div class="container">
            <div class="home-layout">
                <!-- Kolom Kiri: Berita & Informasi -->
                <div class="home-main">
                    <div class="section-header-flex">
                        <div>
                            <span class="section-tag">Kabar Sekolah</span>
                            <h2 class="section-title">Berita & Informasi Terbaru</h2>
                        </div>
                        <a href="berita.php" class="btn-outline">Lihat Semua <i data-lucide="arrow-right"></i></a>
                    </div>

                    <!-- Container Kartu Berita -->
                    <div class="berita-grid-two-col" id="beritaContainer">
                        <?php if (!empty($data_berita)): ?>
                            <?php foreach($data_berita as $berita): ?>
                            <article class="berita-card">
                                <div class="berita-thumb">
                                    <img src="<?php echo htmlspecialchars($berita['gambar']); ?>" alt="<?php echo htmlspecialchars($berita['judul']); ?>">
                                    <span class="berita-category"><?php echo htmlspecialchars($berita['kategori']); ?></span>
                                </div>
                                <div class="berita-body">
                                    <div class="berita-meta">
                                        <span><i data-lucide="calendar"></i> <?php echo htmlspecialchars($berita['tanggal']); ?></span>
                                        <span><i data-lucide="user"></i> <?php echo htmlspecialchars($berita['penulis']); ?></span>
                                    </div>
                                    <h3 class="berita-title">
                                        <a href="berita-detail.php?id=<?php echo $berita['id']; ?>"><?php echo htmlspecialchars($berita['judul']); ?></a>
                                    </h3>
                                    <p class="berita-excerpt"><?php echo htmlspecialchars($berita['ringkasan']); ?></p>
                                    <a href="berita-detail.php?id=<?php echo $berita['id']; ?>" class="berita-link">
                                        Lihat Selengkapnya <i data-lucide="chevron-right"></i>
                                    </a>
                                </div>
                            </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p style="color: #64748b; grid-column: 1 / -1; padding: 20px; text-align: center;">Belum ada berita atau pengumuman yang diterbitkan.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Tombol Tampilkan Lainnya -->
                    <?php if (count($data_berita) >= 6): ?>
                    <div style="text-align: center; margin-top: 32px;">
                        <button id="btnLoadMore" class="btn-outline" style="padding: 12px 28px; cursor: pointer; font-size: 0.95rem; font-weight: 600;">
                            Tampilkan Lainnya <i data-lucide="chevron-down" style="width: 18px; height: 18px; vertical-align: middle;"></i>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Kolom Kanan: Sidebar Widgets -->
                <aside class="home-sidebar">
                    <!-- Widget 1: Tanggal & Waktu -->
                    <div class="sidebar-widget widget-datetime">
                        <div class="widget-header">
                            <i data-lucide="calendar-days"></i>
                            <h3>Tanggal & Waktu</h3>
                        </div>
                        <div class="calendar-card">
                            <div class="calendar-header" id="calendarDayName">Senin</div>
                            <div class="calendar-body">
                                <div class="calendar-date" id="calendarDate">17</div>
                                <div class="calendar-month-year" id="calendarMonthYear">Agustus 2026</div>
                            </div>
                        </div>
                        <div class="digital-clock">
                            <span class="clock-time" id="clockTime">00:00:00</span>
                            <span class="clock-label">WIB</span>
                        </div>
                    </div>

                    <!-- Widget 2: Cuaca Banda Aceh -->
                    <div class="sidebar-widget widget-weather">
                        <div class="widget-header">
                            <i data-lucide="cloud-sun"></i>
                            <h3>Cuaca Banda Aceh</h3>
                        </div>
                        <div class="weather-card" id="weatherCard">
                            <div class="weather-loading">
                                <div class="spinner"></div>
                                <span>Mengambil info cuaca...</span>
                            </div>
                        </div>
                    </div>

                    <!-- Widget 3: Statistik Pengunjung -->
                    <div class="sidebar-widget widget-visitor">
                        <div class="widget-header">
                            <i data-lucide="bar-chart-3"></i>
                            <h3>Statistik Pengunjung</h3>
                        </div>
                        <div class="visitor-stats">
                            <div class="visitor-item">
                                <div class="visitor-icon"><i data-lucide="users"></i></div>
                                <div class="visitor-info">
                                    <span class="visitor-count"><?php echo number_format($visitor_stats['daily']); ?></span>
                                    <span class="visitor-label">Hari Ini</span>
                                </div>
                            </div>
                            <div class="visitor-item">
                                <div class="visitor-icon"><i data-lucide="calendar"></i></div>
                                <div class="visitor-info">
                                    <span class="visitor-count"><?php echo number_format($visitor_stats['monthly']); ?></span>
                                    <span class="visitor-label">Bulan Ini</span>
                                </div>
                            </div>
                            <div class="visitor-item">
                                <div class="visitor-icon"><i data-lucide="trending-up"></i></div>
                                <div class="visitor-info">
                                    <span class="visitor-count"><?php echo number_format($visitor_stats['yearly']); ?></span>
                                    <span class="visitor-label">Tahun Ini</span>
                                </div>
                            </div>
                            <div class="visitor-item total">
                                <div class="visitor-icon"><i data-lucide="globe"></i></div>
                                <div class="visitor-info">
                                    <span class="visitor-count"><?php echo number_format($visitor_stats['all_time']); ?></span>
                                    <span class="visitor-label">Total Pengunjung</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Widget 4: Fitur / Agenda Sekolah -->
                    <div class="sidebar-widget widget-features">
                        <div class="widget-header">
                            <i data-lucide="bookmark"></i>
                            <h3>Agenda & Tautan</h3>
                        </div>
                        <div class="sidebar-agenda">
                            <div class="agenda-item">
                                <div class="agenda-date">
                                    <span class="agenda-day">03</span>
                                    <span class="agenda-month">Des</span>
                                </div>
                                <div class="agenda-detail">
                                    <h4>Asesmen Sumatif Akhir Semester Ganjil</h4>
                                    <p><i data-lucide="clock"></i> 07.45 - 12.30 WIB</p>
                                </div>
                            </div>
                            <div class="agenda-item">
                                <div class="agenda-date">
                                    <span class="agenda-day">19</span>
                                    <span class="agenda-month">Des</span>
                                </div>
                                <div class="agenda-detail">
                                    <h4>Pembagian Rapor</h4>
                                    <p><i data-lucide="clock"></i> 07:30 - Selesai</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="social-links">
                            <h4>Ikuti Media Sosial Kami</h4>
                            <div class="social-grid">
                                <a href="https://www.instagram.com/sman8bna" target="_blank" rel="noopener noreferrer" class="social-btn instagram" title="Instagram">
                                    <i class="bi bi-instagram"></i>
                                </a>
                                <a href="https://youtube.com/@smandelbandaaceh" target="_blank" rel="noopener noreferrer" class="social-btn youtube" title="YouTube">
                                    <i class="bi bi-youtube"></i>
                                </a>
                                <a href="https://www.facebook.com/share/1G8igAsAGM/" target="_blank" rel="noopener noreferrer" class="social-btn facebook" title="Facebook">
                                    <i class="bi bi-facebook"></i>
                                </a>
                                <a href="https://www.tiktok.com/@sma8bandaaceh" target="_blank" rel="noopener noreferrer" class="social-btn tiktok" title="Tiktok">
                                    <i class="bi bi-tiktok"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </section>

    <script>
    let offsetBerita = 6; // Dimulai dari offset 6 karena 6 berita pertama sudah tampil

    document.getElementById('btnLoadMore')?.addEventListener('click', function() {
        const btn = this;
        btn.innerHTML = 'Memuat...';
        btn.disabled = true;

        fetch('load-more-berita.php?offset=' + offsetBerita)
            .then(response => response.text())
            .then(data => {
                if (data.trim() !== '') {
                    // Tambahkan berita baru ke dalam container
                    document.getElementById('beritaContainer').insertAdjacentHTML('beforeend', data);
                    
                    // Re-initialize ikon Lucide pada elemen berita baru
                    if (typeof lucide !== 'undefined') {
                        lucide.createIcons();
                    }

                    offsetBerita += 6; // Tambah offset untuk klik berikutnya
                    btn.innerHTML = 'Tampilkan Lainnya <i data-lucide="chevron-down" style="width: 18px; height: 18px; vertical-align: middle;"></i>';
                    btn.disabled = false;
                } else {
                    // Jika sudah tidak ada berita lagi
                    btn.innerHTML = 'Semua Berita Telah Tampil';
                    btn.style.opacity = '0.6';
                    btn.style.cursor = 'default';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                btn.innerHTML = 'Gagal memuat berita';
                btn.disabled = false;
            });
        });
    </script>

<?php include 'includes/footer.php'; ?>