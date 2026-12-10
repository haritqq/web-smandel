<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jika file diakses langsung tanpa melalui admin/index.php, muat koneksi dengan path relatif dari admin/views
if (!isset($koneksi) || !$koneksi) {
    $koneksi_path = __DIR__ . '/../config/koneksi.php';
    if (file_exists($koneksi_path)) {
        require_once $koneksi_path;
    }
}

$pesan = '';
$tipe_pesan = 'success';

// Daftar ikon Lucide populer yang dikelompokkan berdasarkan bidang ekstrakurikuler
$daftar_ikon = [
    'Olahraga & Bela Diri' => [
        'basketball' => 'Basket',
        'trophy' => 'Piala / Futsal',
        'football' => 'Sepak Bola',
        'swords' => 'Silat / Bela Diri',
        'volleyball' => 'Voli / Atletik',
        'medal' => 'Medali / Kejuaraan',
        'bike' => 'Sepeda',
        'person-swimming' => 'Berenang',
        'shuttlecock' => 'Badminton',
        'dumbbell' => 'Kebugaran'
    ],
    'Akademik, Bahasa & Sains' => [
        'message-square' => 'Debat B. Indonesia',
        'globe' => 'Debat B. Inggris',
        'languages' => 'English Club',
        'microscope' => 'KIR / Riset',
        'flask-conical' => 'Eksperimen Sains',
        'award' => 'Olimpiade',
        'book-open' => 'Literasi / Kajian',
        'cpu' => 'IT / Robotik',
        'calculator' => 'Matematika'
    ],
    'Seni, Budaya & Keterampilan' => [
        'music' => 'Seni Musik',
        'sparkles' => 'Seni Tari',
        'palette' => 'Seni Rupa',
        'camera' => 'Fotografi / Jurnalistik',
        'film' => 'Sinematografi',
        'mic' => 'Paduan Suara / Vokal',
        'briefcase' => 'Kewirausahaan',
        'scissors' => 'Kriya / Kerajinan'
    ],
    'Kepemimpinan & Sosial' => [
        'users' => 'OSIS / Organisasi',
        'heart-pulse' => 'PMR / Kesehatan',
        'flag' => 'Paskibra',
        'compass' => 'Pramuka',
        'flame' => 'Semangat / Rohis',
        'hand-heart' => 'Relawan / Sosial',
        'megaphone' => 'Humas / Publikasi',
        'star' => 'Umum / Unggulan'
    ]
];

$kategori_rekomendasi = [
    'Olahraga',
    'Bela Diri',
    'Akademik & Bahasa',
    'Akademik & Sains',
    'Sains & Riset',
    'Seni & Budaya',
    'Kepemimpinan',
    'Kemanusiaan',
    'Kedisiplinan',
    'Kepanduan',
    'Keagamaan',
    'Keterampilan'
];

$base_url_ekskul = 'index.php?page=ekstrakurikuler';

// 1. Aksi Hapus Data
if (isset($_GET['hapus'])) {
    $id_hapus = (int) $_GET['hapus'];
    if ($id_hapus > 0) {
        $stmt = mysqli_prepare($koneksi, "DELETE FROM ekstrakurikuler WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $id_hapus);
        if (mysqli_stmt_execute($stmt)) {
            $pesan = 'Ekstrakurikuler berhasil dihapus dari database.';
        } else {
            $pesan = 'Gagal menghapus data ekstrakurikuler.';
            $tipe_pesan = 'error';
        }
        mysqli_stmt_close($stmt);
    }
}

// 2. Aksi Ubah Status Cepat (Aktif <-> Nonaktif)
if (isset($_GET['toggle_status'])) {
    $id_toggle = (int) $_GET['toggle_status'];
    if ($id_toggle > 0) {
        $stmt = mysqli_prepare(
            $koneksi,
            "UPDATE ekstrakurikuler 
                 SET status = IF(status = 'Aktif', 'Nonaktif', 'Aktif') 
                 WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "i", $id_toggle);
        if (mysqli_stmt_execute($stmt)) {
            $pesan = 'Status tampilan ekstrakurikuler berhasil diperbarui.';
        } else {
            $pesan = 'Gagal mengubah status ekstrakurikuler.';
            $tipe_pesan = 'error';
        }
        mysqli_stmt_close($stmt);
    }
}

// 3. Aksi Simpan (Tambah Baru / Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_ekskul'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $nama = trim($_POST['nama'] ?? '');
    $pembina = trim($_POST['pembina'] ?? '');
    $kategori = trim($_POST['kategori'] ?? '');
    $ikon = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($_POST['ikon'] ?? 'award')));
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $jumlah_siswa = max(0, (int) ($_POST['jumlah_siswa'] ?? 0));
    $urutan = (int) ($_POST['urutan'] ?? 0);
    $status = ($_POST['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';

    if ($ikon === '') {
        $ikon = 'award';
    }

    if ($nama === '' || $pembina === '' || $kategori === '' || $deskripsi === '') {
        $pesan = 'Nama ekstrakurikuler, guru pembina, kategori, dan deskripsi wajib diisi.';
        $tipe_pesan = 'error';
    } elseif ($id > 0) {
        $stmt = mysqli_prepare(
            $koneksi,
            "UPDATE ekstrakurikuler
                 SET nama = ?, pembina = ?, kategori = ?, ikon = ?, deskripsi = ?, jumlah_siswa = ?, urutan = ?, status = ?
                 WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmt, "sssssiisi", $nama, $pembina, $kategori, $ikon, $deskripsi, $jumlah_siswa, $urutan, $status, $id);
        if (mysqli_stmt_execute($stmt)) {
            $pesan = 'Perubahan data ekstrakurikuler "' . $nama . '" berhasil disimpan.';
        } else {
            $pesan = 'Gagal menyimpan perubahan: ' . mysqli_error($koneksi);
            $tipe_pesan = 'error';
        }
        mysqli_stmt_close($stmt);
    } else {
        $stmt = mysqli_prepare(
            $koneksi,
            "INSERT INTO ekstrakurikuler (nama, pembina, kategori, ikon, deskripsi, jumlah_siswa, urutan, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "sssssiis", $nama, $pembina, $kategori, $ikon, $deskripsi, $jumlah_siswa, $urutan, $status);
        if (mysqli_stmt_execute($stmt)) {
            $pesan = 'Ekstrakurikuler baru "' . $nama . '" berhasil ditambahkan.';
        } else {
            $pesan = 'Gagal menambahkan data: ' . mysqli_error($koneksi);
            $tipe_pesan = 'error';
        }
        mysqli_stmt_close($stmt);
    }
}

// 4. Ambil Data untuk Mode Edit
$edit_mode = false;
$form_data = [
    'id' => 0,
    'nama' => '',
    'pembina' => '',
    'kategori' => '',
    'ikon' => 'award',
    'deskripsi' => '',
    'jumlah_siswa' => 0,
    'urutan' => 0,
    'status' => 'Aktif'
];

if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];
    if ($id_edit > 0) {
        $stmt = mysqli_prepare($koneksi, "SELECT * FROM ekstrakurikuler WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "i", $id_edit);
        mysqli_stmt_execute($stmt);
        $res_edit = mysqli_stmt_get_result($stmt);
        if ($row_edit = mysqli_fetch_assoc($res_edit)) {
            $form_data = $row_edit;
            $edit_mode = true;
        }
        mysqli_stmt_close($stmt);
    }
}

// 5. Query untuk mengambil seluruh data ekstrakurikuler dari database
$query_all = "SELECT * FROM ekstrakurikuler ORDER BY urutan ASC, id ASC";
$result_all = mysqli_query($koneksi, $query_all);

$list_ekskul = [];
$total_aktif = 0;
$total_siswa = 0;

if ($result_all) {
    while ($r = mysqli_fetch_assoc($result_all)) {
        $list_ekskul[] = $r;
        if ($r['status'] === 'Aktif') {
            $total_aktif++;
        }
        $total_siswa += (int) $r['jumlah_siswa'];
    }
}
?>

<style>
    .ekskul-admin-wrap {
        --orange: #ea580c;
        --orange-dark: #c2410c;
        --orange-soft: #ffedd5;
        --orange-tint: #fff7ed;
        --orange-border: #fdba74;
        color: #0f172a;
    }

    .ekskul-admin-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 20px;
    }

    .ekskul-admin-head h2 {
        margin: 0;
        font-size: 1.35rem;
        font-weight: 700;
    }

    .ekskul-admin-head p {
        margin: 2px 0 0;
        font-size: 0.86rem;
        color: #64748b;
    }

    .summary-row {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 22px;
    }

    .summary-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 16px 18px;
        display: flex;
        align-items: center;
        gap: 14px;
    }

    .summary-icon {
        width: 42px;
        height: 42px;
        border-radius: 11px;
        background: var(--orange-soft);
        color: var(--orange-dark);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .summary-card strong {
        display: block;
        font-size: 1.3rem;
        line-height: 1.2;
    }

    .summary-card span {
        font-size: 0.82rem;
        color: #64748b;
    }

    .alert-box {
        padding: 13px 16px;
        border-radius: 12px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 0.9rem;
        font-weight: 500;
    }

    .alert-box.success {
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #065f46;
    }

    .alert-box.error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
    }

    .admin-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 22px;
        margin-bottom: 24px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
    }

    .admin-card-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 18px;
        padding-bottom: 12px;
        border-bottom: 1px solid #f1f5f9;
    }

    .admin-card-header h3 {
        margin: 0;
        font-size: 1.08rem;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
    }

    .col-span-3 {
        grid-column: 1 / -1;
    }

    .form-group label {
        display: block;
        font-size: 0.84rem;
        font-weight: 600;
        color: #334155;
        margin-bottom: 6px;
    }

    .form-control {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        font-size: 0.9rem;
        color: #0f172a;
        background: #ffffff;
        outline: none;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .form-control:focus {
        border-color: var(--orange);
        box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.14);
    }

    textarea.form-control {
        min-height: 82px;
        resize: vertical;
    }

    .icon-selector-wrapper {
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        padding: 16px;
        background: #f8fafc;
    }

    .icon-input-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px;
        margin-bottom: 14px;
    }

    .icon-preview-box {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 8px 14px;
        border-radius: 10px;
        background: var(--orange-soft);
        border: 1px solid var(--orange-border);
        color: var(--orange-dark);
        font-weight: 600;
        font-size: 0.88rem;
    }

    .icon-preview-circle {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        background: var(--orange);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .icon-group-title {
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        margin: 12px 0 8px;
    }

    .icon-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));
        gap: 8px;
    }

    .icon-option-btn {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 8px 10px;
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        background: #ffffff;
        color: #334155;
        font-size: 0.82rem;
        font-weight: 500;
        cursor: pointer;
        text-align: left;
        transition: all 0.18s ease;
    }

    .icon-option-btn:hover {
        border-color: var(--orange);
        background: var(--orange-tint);
        color: var(--orange-dark);
    }

    .icon-option-btn.selected {
        border-color: var(--orange-dark);
        background: var(--orange-soft);
        color: var(--orange-dark);
        font-weight: 700;
    }

    .icon-option-btn svg {
        width: 17px;
        height: 17px;
        flex-shrink: 0;
    }

    .btn-ekskul {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 9px 15px;
        border-radius: 10px;
        border: 1px solid transparent;
        font-size: 0.86rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .btn-ekskul-primary {
        background: linear-gradient(135deg, #f97316 0%, var(--orange-dark) 100%);
        color: #ffffff;
    }

    .btn-ekskul-outline {
        background: #ffffff;
        border-color: #cbd5e1;
        color: #334155;
    }

    .btn-ekskul-outline:hover {
        border-color: var(--orange);
        color: var(--orange-dark);
        background: var(--orange-tint);
    }

    .btn-ekskul-sm {
        padding: 6px 10px;
        font-size: 0.8rem;
        border-radius: 8px;
    }

    .btn-ekskul-danger {
        background: #fef2f2;
        border-color: #fecaca;
        color: #b91c1c;
    }

    .table-responsive {
        overflow-x: auto;
    }

    .ekskul-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.88rem;
    }

    .ekskul-table th,
    .ekskul-table td {
        padding: 11px 13px;
        border-bottom: 1px solid #e2e8f0;
        text-align: left;
        vertical-align: middle;
    }

    .ekskul-table th {
        background: var(--orange-tint);
        color: #9a3412;
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }

    .table-icon-cell {
        width: 36px;
        height: 36px;
        border-radius: 9px;
        background: var(--orange-soft);
        color: var(--orange-dark);
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .badge-status {
        display: inline-flex;
        align-items: center;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.78rem;
        font-weight: 600;
        text-decoration: none;
    }

    .badge-aktif {
        background: #dcfce7;
        color: #166534;
    }

    .badge-nonaktif {
        background: #f1f5f9;
        color: #475569;
    }

    @media (max-width: 900px) {
        .summary-row,
        .form-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="ekskul-admin-wrap">
    <div class="ekskul-admin-head">
        <div>
            <h2>Kelola Ekstrakurikuler</h2>
            <p>Tambah, ubah pembina, atur ikon, dan kelola status ekstrakurikuler SMA Negeri 8 Banda Aceh.</p>
        </div>
        <a href="../ekstrakurikuler.php" target="_blank" class="btn-ekskul btn-ekskul-outline">
            <i data-lucide="external-link" style="width: 15px; height: 15px;"></i>
            Lihat Halaman Publik
        </a>
    </div>

    <?php if ($pesan !== ''): ?>
            <div class="alert-box <?php echo $tipe_pesan; ?>">
                <i data-lucide="<?php echo $tipe_pesan === 'error' ? 'alert-circle' : 'check-circle-2'; ?>" style="width: 18px; height: 18px; flex-shrink: 0;"></i>
                <span><?php echo htmlspecialchars($pesan); ?></span>
            </div>
    <?php endif; ?>

    <div class="summary-row">
        <div class="summary-card">
            <div class="summary-icon"><i data-lucide="layers"></i></div>
            <div>
                <strong><?php echo count($list_ekskul); ?></strong>
                <span>Total Unit Ekstrakurikuler</span>
            </div>
        </div>
        <div class="summary-card">
            <div class="summary-icon"><i data-lucide="check-circle"></i></div>
            <div>
                <strong><?php echo $total_aktif; ?></strong>
                <span>Ekstrakurikuler Aktif</span>
            </div>
        </div>
        <div class="summary-card">
            <div class="summary-icon"><i data-lucide="users"></i></div>
            <div>
                <strong><?php echo number_format($total_siswa); ?></strong>
                <span>Total Siswa Tercatat</span>
            </div>
        </div>
    </div>

    <!-- Form Tambah / Edit -->
    <div class="admin-card" id="formEkskulCard">
        <div class="admin-card-header">
            <h3>
                <i data-lucide="<?php echo $edit_mode ? 'pencil' : 'plus-circle'; ?>" style="width: 19px; height: 19px; color: var(--orange);"></i>
                <?php echo $edit_mode ? 'Edit Ekstrakurikuler: ' . htmlspecialchars($form_data['nama']) : 'Tambah Ekstrakurikuler Baru'; ?>
            </h3>
            <?php if ($edit_mode): ?>
                    <a href="<?php echo htmlspecialchars($base_url_ekskul); ?>" class="btn-ekskul btn-ekskul-outline btn-ekskul-sm">
                        <i data-lucide="x" style="width: 14px; height: 14px;"></i> Batal Edit
                    </a>
            <?php endif; ?>
        </div>

        <form method="post" action="<?php echo htmlspecialchars($base_url_ekskul); ?>">
            <input type="hidden" name="simpan_ekskul" value="1">
            <input type="hidden" name="id" value="<?php echo (int) $form_data['id']; ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="nama">Nama Ekstrakurikuler *</label>
                    <input type="text" id="nama" name="nama" class="form-control" required
                           placeholder="Contoh: Basket, Paskibra, KIR"
                           value="<?php echo htmlspecialchars($form_data['nama']); ?>">
                </div>

                <div class="form-group">
                    <label for="pembina">Nama Guru Pembina *</label>
                    <input type="text" id="pembina" name="pembina" class="form-control" required
                           placeholder="Contoh: Muhammad Ali"
                           value="<?php echo htmlspecialchars($form_data['pembina']); ?>">
                </div>

                <div class="form-group">
                    <label for="kategori">Kategori / Bidang *</label>
                    <input type="text" id="kategori" name="kategori" list="listKategori" class="form-control" required
                           placeholder="Pilih atau ketik kategori"
                           value="<?php echo htmlspecialchars($form_data['kategori']); ?>">
                    <datalist id="listKategori">
                        <?php foreach ($kategori_rekomendasi as $kat_item): ?>
                                <option value="<?php echo htmlspecialchars($kat_item); ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div class="form-group">
                    <label for="jumlah_siswa">Jumlah Siswa Anggota</label>
                    <input type="number" id="jumlah_siswa" name="jumlah_siswa" min="0" class="form-control"
                           value="<?php echo (int) $form_data['jumlah_siswa']; ?>">
                </div>

                <div class="form-group">
                    <label for="urutan">Urutan Tampil</label>
                    <input type="number" id="urutan" name="urutan" class="form-control"
                           value="<?php echo (int) $form_data['urutan']; ?>">
                </div>

                <div class="form-group">
                    <label for="status">Status Tampilan</label>
                    <select id="status" name="status" class="form-control">
                        <option value="Aktif" <?php echo $form_data['status'] === 'Aktif' ? 'selected' : ''; ?>>Aktif (Tampil di Web)</option>
                        <option value="Nonaktif" <?php echo $form_data['status'] === 'Nonaktif' ? 'selected' : ''; ?>>Nonaktif (Disembunyikan)</option>
                    </select>
                </div>

                <div class="form-group col-span-3">
                    <label for="ikonInput">Pilih Ikon Ekstrakurikuler (Lucide Icon)</label>
                    <div class="icon-selector-wrapper">
                        <div class="icon-input-row">
                            <div class="icon-preview-box">
                                <div class="icon-preview-circle" id="iconPreviewCircle">
                                    <i data-lucide="<?php echo htmlspecialchars($form_data['ikon'] ?: 'award'); ?>"></i>
                                </div>
                                <div>
                                    <div style="font-size: 0.7rem; text-transform: uppercase; color: #7c2d12;">Pratinjau Ikon</div>
                                    <span id="iconPreviewName"><?php echo htmlspecialchars($form_data['ikon'] ?: 'award'); ?></span>
                                </div>
                            </div>

                            <div style="flex: 1; min-width: 220px;">
                                <input type="text" id="ikonInput" name="ikon" class="form-control"
                                       placeholder="Klik ikon di bawah atau ketik nama ikon Lucide..."
                                       value="<?php echo htmlspecialchars($form_data['ikon'] ?: 'award'); ?>">
                            </div>
                        </div>

                        <?php foreach ($daftar_ikon as $grup => $ikon_items): ?>
                                <div class="icon-group-title"><?php echo htmlspecialchars($grup); ?></div>
                                <div class="icon-grid">
                                    <?php foreach ($ikon_items as $slug_ikon => $label_ikon): ?>
                                            <button type="button"
                                                    class="icon-option-btn <?php echo ($form_data['ikon'] === $slug_ikon) ? 'selected' : ''; ?>"
                                                    data-icon="<?php echo htmlspecialchars($slug_ikon); ?>">
                                                <i data-lucide="<?php echo htmlspecialchars($slug_ikon); ?>"></i>
                                                <span><?php echo htmlspecialchars($label_ikon); ?></span>
                                            </button>
                                    <?php endforeach; ?>
                                </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group col-span-3">
                    <label for="deskripsi">Deskripsi Singkat Kegiatan *</label>
                    <textarea id="deskripsi" name="deskripsi" class="form-control" required
                              placeholder="Jelaskan kegiatan utama dan tujuan ekstrakurikuler ini..."><?php echo htmlspecialchars($form_data['deskripsi']); ?></textarea>
                </div>

                <div class="col-span-3" style="display: flex; gap: 10px;">
                    <button type="submit" class="btn-ekskul btn-ekskul-primary">
                        <i data-lucide="save" style="width: 16px; height: 16px;"></i>
                        <?php echo $edit_mode ? 'Simpan Perubahan' : 'Tambah Ekstrakurikuler'; ?>
                    </button>
                    <?php if ($edit_mode): ?>
                            <a href="<?php echo htmlspecialchars($base_url_ekskul); ?>" class="btn-ekskul btn-ekskul-outline">Batal</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Tabel Daftar Ekstrakurikuler -->
    <div class="admin-card">
        <div class="admin-card-header">
            <h3>
                <i data-lucide="list" style="width: 19px; height: 19px; color: var(--orange);"></i>
                Daftar Ekstrakurikuler Terdaftar
            </h3>
            <div style="min-width: 240px;">
                <input type="text" id="filterTableInput" class="form-control" placeholder="Cari nama ekskul / pembina...">
            </div>
        </div>

        <div class="table-responsive">
            <table class="ekskul-table" id="tabelEkskul">
                <thead>
                    <tr>
                        <th style="width: 65px;">Urutan</th>
                        <th style="width: 60px;">Ikon</th>
                        <th>Nama Ekstrakurikuler</th>
                        <th>Guru Pembina</th>
                        <th>Kategori</th>
                        <th>Siswa</th>
                        <th>Status</th>
                        <th style="width: 150px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($list_ekskul)): ?>
                            <?php foreach ($list_ekskul as $row): ?>
                                <tr>
                                    <td><strong>#<?php echo (int) $row['urutan']; ?></strong></td>
                                    <td>
                                        <span class="table-icon-cell" title="Ikon: <?php echo htmlspecialchars($row['ikon']); ?>">
                                            <i data-lucide="<?php echo htmlspecialchars($row['ikon'] ?: 'award'); ?>" style="width: 18px; height: 18px;"></i>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($row['nama']); ?></strong>
                                        <div style="font-size: 0.8rem; color: #64748b; max-width: 300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                            <?php echo htmlspecialchars($row['deskripsi']); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['pembina']); ?></td>
                                    <td><?php echo htmlspecialchars($row['kategori']); ?></td>
                                    <td><?php echo number_format((int) $row['jumlah_siswa']); ?></td>
                                    <td>
                                        <a href="<?php echo htmlspecialchars($base_url_ekskul); ?>&toggle_status=<?php echo (int) $row['id']; ?>"
                                           class="badge-status <?php echo $row['status'] === 'Aktif' ? 'badge-aktif' : 'badge-nonaktif'; ?>"
                                           title="Klik untuk ubah status">
                                            <?php echo htmlspecialchars($row['status']); ?>
                                        </a>
                                    </td>
                                    <td style="white-space: nowrap;">
                                        <a href="<?php echo htmlspecialchars($base_url_ekskul); ?>&edit=<?php echo (int) $row['id']; ?>#formEkskulCard"
                                           class="btn-ekskul btn-ekskul-outline btn-ekskul-sm">
                                            <i data-lucide="edit-3" style="width: 14px; height: 14px;"></i> Edit
                                        </a>
                                        <a href="<?php echo htmlspecialchars($base_url_ekskul); ?>&hapus=<?php echo (int) $row['id']; ?>"
                                           class="btn-ekskul btn-ekskul-danger btn-ekskul-sm"
                                           onclick="return confirm('Yakin ingin menghapus ekstrakurikuler <?php echo htmlspecialchars(addslashes($row['nama'])); ?>?');">
                                            <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                    <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 28px; color: #64748b;">
                                    Belum ada data ekstrakurikuler di database.
                                </td>
                            </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function() {
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }

    const ikonInput = document.getElementById('ikonInput');
    const previewCircle = document.getElementById('iconPreviewCircle');
    const previewName = document.getElementById('iconPreviewName');
    const optionButtons = document.querySelectorAll('.icon-option-btn');

    function updateIconPreview(iconSlug) {
        const cleanSlug = (iconSlug || 'award').toLowerCase().trim().replace(/[^a-z0-9\-]/g, '') || 'award';
        if (previewName) {
            previewName.textContent = cleanSlug;
        }
        if (previewCircle) {
            previewCircle.innerHTML = '<i data-lucide="' + cleanSlug + '"></i>';
            if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            }
        }
        optionButtons.forEach(btn => {
            btn.classList.toggle('selected', btn.dataset.icon === cleanSlug);
        });
    }

    optionButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            const chosen = this.dataset.icon;
            if (ikonInput) {
                ikonInput.value = chosen;
            }
            updateIconPreview(chosen);
        });
    });

    ikonInput?.addEventListener('input', function() {
        updateIconPreview(this.value);
    });

    const filterTableInput = document.getElementById('filterTableInput');
    const tableRows = document.querySelectorAll('#tabelEkskul tbody tr');

    filterTableInput?.addEventListener('input', function() {
        const keyword = this.value.toLowerCase().trim();
        tableRows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(keyword) ? '' : 'none';
        });
    });
})();
</script>