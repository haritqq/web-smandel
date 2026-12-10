<?php 
    $page_title = "Tata Tertib Peserta Didik";
    $current_page = "tata-tertib"; 

    // Data Bab A sampai I
    $bab_tata_tertib = [
        [
            'kode'  => 'A',
            'judul' => 'KETENTUAN UMUM',
            'icon'  => 'shield-check',
            'tipe'  => 'wajib',
            'poin'  => [
                'Setiap peserta didik wajib menaati seluruh tata tertib dan ketentuan yang berlaku di SMA Negeri 8 Banda Aceh.',
                'Setiap peserta didik wajib menjaga nama baik sekolah, baik di lingkungan sekolah maupun di luar sekolah.',
                'Setiap peserta didik wajib menunjukkan sikap disiplin, sopan santun, jujur, bertanggung jawab, dan menghormati seluruh warga sekolah.',
                'Setiap peserta didik wajib menjaga kebersihan, keamanan, ketertiban, dan kenyamanan lingkungan sekolah.',
                'Setiap peserta didik bertanggung jawab atas perilaku dan tindakan masing-masing.'
            ]
        ],
        [
            'kode'  => 'B',
            'judul' => 'KETENTUAN KEHADIRAN DAN WAKTU',
            'icon'  => 'clock',
            'tipe'  => 'wajib',
            'poin'  => [
                'Peserta didik wajib hadir di sekolah paling lambat pukul 07.15 WIB atau sesuai ketentuan waktu masuk sekolah.',
                'Peserta didik yang terlambat wajib melapor kepada guru piket atau petugas yang ditunjuk.',
                'Peserta didik wajib mengikuti kegiatan pembelajaran sesuai jadwal yang telah ditetapkan.',
                'Peserta didik tidak diperkenankan meninggalkan lingkungan sekolah selama jam pembelajaran tanpa izin.',
                'Peserta didik yang tidak hadir wajib memberikan keterangan melalui orang tua/wali.',
                'Peserta didik yang meninggalkan sekolah karena keperluan tertentu wajib mendapatkan izin dari pihak sekolah.',
                'Peserta didik wajib mengikuti kegiatan sekolah seperti upacara bendera, kegiatan keagamaan, literasi, dan kegiatan pembinaan karakter lainnya.'
            ]
        ],
        [
            'kode'  => 'C',
            'judul' => 'KETENTUAN PAKAIAN DAN PENAMPILAN',
            'icon'  => 'user-check',
            'tipe'  => 'wajib',
            'poin'  => [
                'Peserta didik wajib mengenakan seragam sekolah sesuai jadwal yang telah ditentukan.',
                'Seragam harus bersih, rapi, sopan, dan sesuai dengan ketentuan sekolah.',
                'Peserta didik wajib menggunakan atribut seragam secara lengkap.',
                'Peserta didik laki-laki wajib berpenampilan rapi dan menjaga kebersihan diri.',
                'Peserta didik perempuan wajib mengenakan pakaian yang sopan dan sesuai dengan ketentuan sekolah.',
                'Peserta didik tidak diperkenankan menggunakan aksesori atau atribut yang tidak sesuai dengan ketentuan sekolah.',
                'Sepatu dan kaus kaki harus sesuai dengan ketentuan seragam sekolah.'
            ]
        ],
        [
            'kode'  => 'D',
            'judul' => 'KETENTUAN KEGIATAN PEMBELAJARAN',
            'icon'  => 'book-open',
            'tipe'  => 'wajib',
            'poin'  => [
                'Peserta didik wajib mengikuti pembelajaran dengan tertib dan penuh tanggung jawab.',
                'Peserta didik wajib membawa perlengkapan belajar sesuai mata pelajaran.',
                'Peserta didik wajib mengerjakan tugas yang diberikan oleh guru.',
                'Peserta didik dilarang mengganggu proses pembelajaran.',
                'Peserta didik wajib meminta izin kepada guru apabila hendak meninggalkan ruang kelas.',
                'Peserta didik dilarang melakukan tindakan menyontek, plagiarisme, atau bentuk kecurangan akademik lainnya.',
                'Peserta didik wajib menghormati guru dan sesama peserta didik selama kegiatan pembelajaran berlangsung.'
            ]
        ],
        [
            'kode'  => 'E',
            'judul' => 'KETENTUAN SIKAP DAN PERILAKU',
            'icon'  => 'heart-handshake',
            'tipe'  => 'wajib',
            'poin'  => [
                'Peserta didik wajib menghormati kepala sekolah, guru, tenaga kependidikan, dan seluruh warga sekolah.',
                'Peserta didik wajib membiasakan salam, senyum, sapa, sopan, dan santun.',
                'Peserta didik dilarang melakukan perundungan (bullying) dalam bentuk verbal, fisik, sosial, maupun melalui media digital.',
                'Peserta didik dilarang melakukan kekerasan, perkelahian, intimidasi, dan tindakan diskriminatif.',
                'Peserta didik dilarang berkata kasar, menghina, mengancam, atau merendahkan orang lain.',
                'Peserta didik wajib menjaga kerukunan dan menghargai perbedaan.',
                'Peserta didik wajib menyelesaikan permasalahan dengan cara yang baik dan tidak menggunakan kekerasan.'
            ]
        ],
        [
            'kode'  => 'F',
            'judul' => 'KETENTUAN KEAGAMAAN DAN KARAKTER',
            'icon'  => 'sparkles',
            'tipe'  => 'wajib',
            'poin'  => [
                'Peserta didik wajib mengikuti kegiatan keagamaan yang diselenggarakan sekolah.',
                'Peserta didik wajib menjaga sikap dan perilaku sesuai nilai-nilai agama.',
                'Peserta didik muslim wajib mengikuti kegiatan pembiasaan keagamaan sesuai program sekolah.',
                'Peserta didik wajib menjaga ketertiban selama kegiatan doa, tadarus, kajian, dan kegiatan keagamaan lainnya.',
                'Peserta didik dianjurkan membiasakan perilaku jujur, peduli, saling membantu, dan menghormati sesama.',
                'Peserta didik wajib menghormati pelaksanaan ibadah sesuai agama dan kepercayaan masing-masing.'
            ]
        ],
        [
            'kode'  => 'G',
            'judul' => 'KETENTUAN KEBERSIHAN DAN LINGKUNGAN',
            'icon'  => 'leaf',
            'tipe'  => 'wajib',
            'poin'  => [
                'Peserta didik wajib menjaga kebersihan ruang kelas dan lingkungan sekolah.',
                'Peserta didik wajib membuang sampah pada tempat yang telah disediakan.',
                'Peserta didik wajib melaksanakan piket kelas sesuai jadwal.',
                'Peserta didik dilarang mencoret-coret meja, kursi, dinding, dan fasilitas sekolah.',
                'Peserta didik wajib menjaga dan menggunakan fasilitas sekolah dengan penuh tanggung jawab.',
                'Peserta didik wajib mendukung program sekolah dalam pengelolaan dan pemilahan sampah.',
                'Peserta didik dilarang merusak tanaman dan fasilitas lingkungan sekolah.'
            ]
        ],
        [
            'kode'  => 'H',
            'judul' => 'KETENTUAN PENGGUNAAN TEKNOLOGI DAN BARANG PRIBADI',
            'icon'  => 'smartphone',
            'tipe'  => 'wajib',
            'poin'  => [
                'Peserta didik wajib menggunakan telepon genggam secara bijak dan sesuai ketentuan sekolah.',
                'Penggunaan telepon genggam selama pembelajaran hanya diperbolehkan atas izin atau arahan guru.',
                'Peserta didik dilarang menggunakan perangkat elektronik untuk melakukan kecurangan akademik.',
                'Peserta didik dilarang menyebarkan informasi bohong, ujaran kebencian, penghinaan, atau konten yang merugikan orang lain.',
                'Peserta didik bertanggung jawab menjaga barang pribadi masing-masing.',
                'Peserta didik dilarang membawa barang yang dapat mengganggu keamanan dan ketertiban sekolah.'
            ]
        ],
        [
            'kode'  => 'I',
            'judul' => 'LARANGAN',
            'icon'  => 'ban',
            'tipe'  => 'larangan',
            'poin'  => [
                'Membawa, menggunakan, atau mengedarkan rokok, vape, minuman keras, narkotika, dan zat adiktif lainnya.',
                'Membawa benda berbahaya yang dapat mengancam keselamatan warga sekolah.',
                'Melakukan perjudian dalam bentuk apa pun.',
                'Melakukan pencurian, pemerasan, dan tindakan kriminal lainnya.',
                'Melakukan perkelahian atau tawuran.',
                'Melakukan tindakan asusila atau perilaku yang bertentangan dengan norma kesopanan.',
                'Membolos atau meninggalkan sekolah tanpa izin.',
                'Memalsukan tanda tangan, surat izin, maupun dokumen sekolah.',
                'Melakukan tindakan yang merusak nama baik sekolah.',
                'Mengajak atau melibatkan peserta didik lain dalam tindakan yang melanggar tata tertib sekolah.'
            ]
        ]
    ];

    // Data Tabel Pelanggaran Bab J
    $tingkat_pelanggaran = [
        [
            'tingkat' => 'Ringan',
            'badge'   => 'badge-ringan',
            'bentuk'  => 'Terlambat, atribut tidak lengkap, tidak melaksanakan piket.',
            'tindak'  => 'Teguran dan pembinaan.'
        ],
        [
            'tingkat' => 'Sedang',
            'badge'   => 'badge-sedang',
            'bentuk'  => 'Mengulangi pelanggaran ringan, mengganggu pembelajaran, membolos.',
            'tindak'  => 'Pembinaan oleh wali kelas/BK dan pemberitahuan kepada orang tua.'
        ],
        [
            'tingkat' => 'Berat',
            'badge'   => 'badge-berat',
            'bentuk'  => 'Perundungan, perkelahian, merusak fasilitas, dan pelanggaran serius lainnya.',
            'tindak'  => 'Pemanggilan orang tua dan penanganan sesuai prosedur sekolah.'
        ],
        [
            'tingkat' => 'Sangat berat',
            'badge'   => 'badge-sangat-berat',
            'bentuk'  => 'Kekerasan serius, narkotika, atau tindakan yang membahayakan keselamatan.',
            'tindak'  => 'Penanganan khusus sesuai ketentuan peraturan perundang-undangan.'
        ]
    ];

    // Ketentuan Pembinaan Bab J
    $ketentuan_pembinaan = [
        'Setiap pelanggaran harus dicatat dan didokumentasikan.',
        'Peserta didik diberikan kesempatan untuk menjelaskan kejadian dari sudut pandangnya.',
        'Pembinaan dilakukan dengan memperhatikan hak dan martabat peserta didik.',
        'Orang tua/wali dilibatkan dalam proses pembinaan sesuai kebutuhan.',
        'Penanganan kasus kekerasan dan pelanggaran serius dilakukan sesuai prosedur perlindungan peserta didik.',
        'Tidak diperkenankan memberikan hukuman fisik, penghinaan, atau tindakan yang merendahkan martabat peserta didik.'
    ];

    include 'includes/header.php'; 
?>

<!-- LINK CSS KHUSUS AKADEMIK (UNTUK BASE BANNER & CONTAINER) -->
<link rel="stylesheet" href="assets/css/akademik.css">

<style>
    .tatib-section {
        padding: 60px 0 80px 0;
        background: #f8fafc;
    }

    .tatib-intro-card {
        background: linear-gradient(135deg, #ea580c 0%, #f97316 55%, #fb923c 100%);
        color: #ffffff;
        border-radius: 20px;
        padding: 36px 40px;
        margin-bottom: 32px;
        box-shadow: 0 18px 40px rgba(234, 88, 12, 0.18);
        position: relative;
        overflow: hidden;
    }

    .tatib-intro-badge {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: rgba(255, 255, 255, 0.2);
        border: 1px solid rgba(255, 255, 255, 0.35);
        padding: 6px 14px;
        border-radius: 999px;
        font-size: 13px;
        font-weight: 700;
        letter-spacing: 0.4px;
        margin-bottom: 14px;
    }

    .tatib-intro-card h2 {
        margin: 0 0 8px 0;
        font-size: 28px;
        font-weight: 800;
        color: #ffffff;
        line-height: 1.3;
    }

    .tatib-intro-subtitle {
        margin: 0 0 14px 0;
        font-size: 14.5px;
        font-weight: 700;
        letter-spacing: 0.5px;
        color: #ffedd5;
        text-transform: uppercase;
    }

    .tatib-intro-card p {
        margin: 0;
        font-size: 16px;
        line-height: 1.7;
        color: rgba(255, 255, 255, 0.96);
        max-width: 820px;
    }

    /* Quick Jump Navigation */
    .tatib-nav-wrap {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 18px 22px;
        margin-bottom: 34px;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }

    .tatib-nav-label {
        font-size: 13px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .tatib-nav-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .tatib-nav-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 14px;
        border-radius: 999px;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #c2410c;
        font-size: 13.5px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .tatib-nav-pill:hover {
        background: #ea580c;
        border-color: #ea580c;
        color: #ffffff;
    }

    /* Daftar Kartu Bab */
    .tatib-list {
        display: grid;
        gap: 24px;
    }

    .tatib-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        padding: 28px 32px;
        box-shadow: 0 6px 22px rgba(15, 23, 42, 0.04);
        scroll-margin-top: 100px;
    }

    .tatib-card--larangan {
        border-color: #fecaca;
        background: #fffafa;
    }

    .tatib-card-header {
        display: flex;
        align-items: center;
        gap: 14px;
        padding-bottom: 18px;
        margin-bottom: 20px;
        border-bottom: 1px solid #f1f5f9;
    }

    .tatib-card--larangan .tatib-card-header {
        border-bottom-color: #fee2e2;
    }

    .tatib-kode-icon {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #ea580c;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .tatib-card--larangan .tatib-kode-icon {
        background: #fef2f2;
        border-color: #fecaca;
        color: #dc2626;
    }

    .tatib-card-header h3 {
        margin: 0;
        font-size: 19px;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.35;
    }

    .tatib-card--larangan .tatib-card-header h3 {
        color: #991b1b;
    }

    .tatib-ordered-list {
        list-style: none;
        padding: 0;
        margin: 0;
        display: grid;
        gap: 12px;
    }

    .tatib-ordered-list li {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        font-size: 15.5px;
        line-height: 1.65;
        color: #334155;
    }

    .tatib-num {
        min-width: 28px;
        height: 28px;
        border-radius: 8px;
        background: #f1f5f9;
        color: #0f172a;
        font-size: 13.5px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        margin-top: 1px;
    }

    .tatib-card--larangan .tatib-num {
        background: #fee2e2;
        color: #b91c1c;
    }

    /* Bab J: Tabel Tingkat Pelanggaran */
    .tatib-lead {
        margin: 0 0 22px 0;
        font-size: 15.5px;
        line-height: 1.65;
        color: #334155;
    }

    .tatib-table-responsive {
        width: 100%;
        overflow-x: auto;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        margin-bottom: 26px;
    }

    .tatib-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
        background: #ffffff;
    }

    .tatib-table thead th {
        background: #0f172a;
        color: #ffffff;
        font-size: 14px;
        font-weight: 700;
        letter-spacing: 0.4px;
        padding: 14px 18px;
        text-transform: uppercase;
    }

    .tatib-table tbody td {
        padding: 15px 18px;
        font-size: 15px;
        line-height: 1.6;
        color: #334155;
        border-top: 1px solid #e2e8f0;
        vertical-align: top;
    }

    .tatib-table tbody tr:nth-child(even) {
        background: #f8fafc;
    }

    .level-badge {
        display: inline-block;
        padding: 5px 12px;
        border-radius: 999px;
        font-size: 13px;
        font-weight: 700;
        white-space: nowrap;
    }

    .badge-ringan {
        background: #ecfdf5;
        color: #047857;
        border: 1px solid #a7f3d0;
    }

    .badge-sedang {
        background: #fffbeb;
        color: #b45309;
        border: 1px solid #fde68a;
    }

    .badge-berat {
        background: #fff7ed;
        color: #c2410c;
        border: 1px solid #fdba74;
    }

    .badge-sangat-berat {
        background: #fef2f2;
        color: #b91c1c;
        border: 1px solid #fecaca;
    }

    .tatib-sub-heading {
        font-size: 16.5px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 14px 0;
    }

    /* Bab K: Penutup */
    .tatib-penutup-card {
        background: #fffaf5;
        border: 1px solid #fed7aa;
        border-left: 5px solid #ea580c;
        border-radius: 18px;
        padding: 28px 32px;
        scroll-margin-top: 100px;
    }

    .tatib-penutup-card h3 {
        margin: 0 0 14px 0;
        font-size: 19px;
        font-weight: 800;
        color: #9a3412;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .tatib-penutup-card p {
        margin: 0 0 12px 0;
        font-size: 15.5px;
        line-height: 1.7;
        color: #334155;
    }

    .tatib-penutup-card p:last-child {
        margin-bottom: 0;
    }

    @media (max-width: 640px) {
        .tatib-intro-card,
        .tatib-card,
        .tatib-penutup-card {
            padding: 22px 20px;
        }

        .tatib-intro-card h2 {
            font-size: 22px;
        }

        .tatib-card-header h3 {
            font-size: 17px;
        }
    }
</style>

<!-- PAGE BANNER -->
<section class="page-banner">
    <div class="container">
        <div class="breadcrumb">
            <a href="index.php">Beranda</a>
            <i data-lucide="chevron-right" style="width: 14px; height: 14px;"></i>
            <span>Tata Tertib</span>
        </div>
        <h1 class="page-title">Tata Tertib dan Kedisiplinan</h1>
    </div>
</section>

<!-- MAIN CONTENT SECTION -->
<section class="tatib-section">
    <div class="container">

        <!-- HEADER DOKUMEN -->
        <div class="tatib-intro-card">
            <div class="tatib-intro-badge">
                <i data-lucide="scroll-text" style="width: 16px; height: 16px;"></i>
                SMA NEGERI 8 BANDA ACEH
            </div>
            <h2>TATA TERTIB DAN KEDISIPLINAN PESERTA DIDIK</h2>
            <div class="tatib-intro-subtitle">PEDOMAN KETERTIBAN, PEMBINAAN KARAKTER, DAN BUDAYA POSITIF SEKOLAH</div>
            <p>Tata tertib ini menjadi pedoman bagi seluruh peserta didik dalam membangun lingkungan pendidikan yang aman, tertib, nyaman, religius, berkarakter, dan berprestasi.</p>
        </div>

        <!-- NAVIGASI CEPAT PER BAB -->
        <div class="tatib-nav-wrap">
            <div class="tatib-nav-label">
                <i data-lucide="list" style="width: 15px; height: 15px;"></i>
                Navigasi Bagian
            </div>
            <div class="tatib-nav-pills">
                <?php foreach ($bab_tata_tertib as $bab): ?>
                    <a href="#bab-<?= $bab['kode']; ?>" class="tatib-nav-pill">
                        <?= $bab['kode']; ?>. <?= ucwords(strtolower($bab['judul'])); ?>
                    </a>
                <?php endforeach; ?>
                <a href="#bab-J" class="tatib-nav-pill">J. Pembinaan & Konsekuensi</a>
                <a href="#bab-K" class="tatib-nav-pill">K. Penutup</a>
            </div>
        </div>

        <!-- DAFTAR BAB A SAMPAI K -->
        <div class="tatib-list">

            <!-- BAB A - I -->
            <?php foreach ($bab_tata_tertib as $bab): 
                $isLarangan = ($bab['tipe'] === 'larangan');
            ?>
                <article id="bab-<?= $bab['kode']; ?>" class="tatib-card <?= $isLarangan ? 'tatib-card--larangan' : ''; ?>">
                    <div class="tatib-card-header">
                        <div class="tatib-kode-icon">
                            <i data-lucide="<?= $bab['icon']; ?>" style="width: 22px; height: 22px;"></i>
                        </div>
                        <h3><?= $bab['kode']; ?>. <?= $bab['judul']; ?></h3>
                    </div>

                    <ol class="tatib-ordered-list">
                        <?php foreach ($bab['poin'] as $idx => $isi_poin): ?>
                            <li>
                                <span class="tatib-num"><?= $idx + 1; ?></span>
                                <span><?= htmlspecialchars($isi_poin); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </article>
            <?php endforeach; ?>

            <!-- BAB J. KETENTUAN PEMBINAAN DAN KONSEKUENSI PELANGGARAN -->
            <article id="bab-J" class="tatib-card">
                <div class="tatib-card-header">
                    <div class="tatib-kode-icon">
                        <i data-lucide="scale" style="width: 22px; height: 22px;"></i>
                    </div>
                    <h3>J. KETENTUAN PEMBINAAN DAN KONSEKUENSI PELANGGARAN</h3>
                </div>

                <p class="tatib-lead">
                    Setiap pelanggaran tata tertib akan ditindaklanjuti melalui pendekatan pembinaan yang edukatif, objektif, proporsional, dan berorientasi pada perubahan perilaku peserta didik.
                </p>

                <div class="tatib-table-responsive">
                    <table class="tatib-table">
                        <thead>
                            <tr>
                                <th style="width: 170px;">TINGKAT</th>
                                <th>BENTUK PELANGGARAN</th>
                                <th>TINDAK LANJUT</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tingkat_pelanggaran as $row): ?>
                                <tr>
                                    <td>
                                        <span class="level-badge <?= $row['badge']; ?>">
                                            <?= htmlspecialchars($row['tingkat']); ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($row['bentuk']); ?></td>
                                    <td><?= htmlspecialchars($row['tindak']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <h4 class="tatib-sub-heading">Ketentuan pembinaan:</h4>
                <ol class="tatib-ordered-list">
                    <?php foreach ($ketentuan_pembinaan as $idx => $poin_pembinaan): ?>
                        <li>
                            <span class="tatib-num"><?= $idx + 1; ?></span>
                            <span><?= htmlspecialchars($poin_pembinaan); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </article>

            <!-- BAB K. PENUTUP -->
            <article id="bab-K" class="tatib-penutup-card">
                <h3>
                    <i data-lucide="bookmark-check" style="width: 22px; height: 22px; color: #ea580c;"></i>
                    K. PENUTUP
                </h3>
                <p>
                    Tata tertib ini dibuat sebagai pedoman bagi seluruh peserta didik SMA Negeri 8 Banda Aceh dalam mewujudkan lingkungan pendidikan yang aman, tertib, nyaman, religius, berkarakter, dan berprestasi.
                </p>
                <p>
                    Setiap peserta didik diharapkan mampu menjadikan kedisiplinan bukan sekadar kewajiban karena adanya aturan, melainkan sebagai kesadaran dan budaya positif dalam kehidupan sehari-hari.
                </p>
            </article>

        </div>

    </div>
</section>

<?php include 'includes/footer.php'; ?>