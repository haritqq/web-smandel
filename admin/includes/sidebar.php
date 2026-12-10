<?php
$isGuruBkSidebar = (strcasecmp($_SESSION['admin_role'] ?? '', 'Guru BK') === 0);
$currentPage = $page ?? ($_GET['page'] ?? ($isGuruBkSidebar ? 'layanan_pengaduan' : 'dashboard'));

// Daftar halaman yang termasuk dalam sub-menu Kelola KTS
$ktsPages = ['kelola-kts', 'buat-kts', 'upload-kts', 'import-siswa', 'kts-tahun-ajaran'];
$isKtsActive = in_array($currentPage, $ktsPages);

$pendingMasukanCount = 0;
$pendingPengaduanCount = 0;
if (isset($koneksi)) {
    $cekTabelMasukan = @mysqli_query($koneksi, "SHOW TABLES LIKE 'masukan_saran'");
    if ($cekTabelMasukan && mysqli_num_rows($cekTabelMasukan) > 0) {
        $resPendingMasukan = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM masukan_saran WHERE status IN ('Menunggu', 'Diproses')");
        if ($resPendingMasukan && $rowPending = mysqli_fetch_assoc($resPendingMasukan)) {
            $pendingMasukanCount = (int) $rowPending['jml'];
        }
    }

    $cekTabelPengaduan = @mysqli_query($koneksi, "SHOW TABLES LIKE 'pengaduan'");
    if ($cekTabelPengaduan && mysqli_num_rows($cekTabelPengaduan) > 0) {
        $wherePgd = $isGuruBkSidebar ? "WHERE status IN ('Baru', 'Ditangani BK') AND tujuan IN ('Guru BK', 'Guru BK & Admin')" : "WHERE status = 'Baru'";
        $resPendingPgd = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM pengaduan $wherePgd");
        if ($resPendingPgd && $rowPendingPgd = mysqli_fetch_assoc($resPendingPgd)) {
            $pendingPengaduanCount = (int) $rowPendingPgd['jml'];
        }
    }
}
?>

<style>
    /* Style tambahan untuk Sub-Menu Sidebar */
    .sidebar-menu .has-submenu>a {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .sidebar-menu .menu-label {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .sidebar-menu .arrow-icon {
        width: 16px;
        height: 16px;
        transition: transform 0.25s ease;
    }

    .sidebar-menu .has-submenu.open .arrow-icon {
        transform: rotate(180deg);
    }

    .sidebar-submenu {
        list-style: none;
        padding-left: 28px;
        margin: 4px 0;
        display: none;
    }

    .sidebar-menu .has-submenu.open .sidebar-submenu {
        display: block;
    }

    .sidebar-submenu li a {
        font-size: 0.88rem;
        padding: 8px 12px;
        display: flex;
        align-items: center;
        gap: 8px;
        border-radius: 6px;
        opacity: 0.85;
    }

    .sidebar-submenu li a:hover,
    .sidebar-submenu li a.active {
        opacity: 1;
        font-weight: 600;
    }
</style>

<aside class="sidebar">
    <div class="sidebar-brand">
        <i data-lucide="shield"></i>
        <span><?= $isGuruBkSidebar ? 'Portal Guru BK' : 'Portal Admin'; ?></span>
    </div>

    <ul class="sidebar-menu">
        <?php if ($isGuruBkSidebar): ?>
            <li>
                <a href="index.php?page=layanan_pengaduan"
                    class="<?= $currentPage === 'layanan_pengaduan' ? 'active' : ''; ?>"
                    style="justify-content: space-between;">
                    <div class="menu-label">
                        <i data-lucide="shield-alert"></i>
                        <span>Layanan Pengaduan</span>
                    </div>
                    <?php if ($pendingPengaduanCount > 0): ?>
                        <span
                            style="background: #ef4444; color: #fff; font-size: 0.72rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; line-height: 1.2;">
                            <?= $pendingPengaduanCount; ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>
            <li>
                <a href="index.php?page=masukan_saran" class="<?= $currentPage === 'masukan_saran' ? 'active' : ''; ?>"
                    style="justify-content: space-between;">
                    <div class="menu-label">
                        <i data-lucide="inbox"></i>
                        <span>Masukan &amp; Saran</span>
                    </div>
                    <?php if ($pendingMasukanCount > 0): ?>
                        <span
                            style="background: #ef4444; color: #fff; font-size: 0.72rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; line-height: 1.2;">
                            <?= $pendingMasukanCount; ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>
            <li>
                <a href="index.php?page=profil" class="<?= $currentPage === 'profil' ? 'active' : ''; ?>">
                    <i data-lucide="user"></i>
                    <span>Detail Akun</span>
                </a>
            </li>
            <li>
                <a href="index.php?page=ubah_password" class="<?= $currentPage === 'ubah_password' ? 'active' : ''; ?>">
                    <i data-lucide="key-round"></i>
                    <span>Ubah Password</span>
                </a>
            </li>
        <?php else: ?>
            <li>
                <a href="index.php?page=dashboard" class="<?= $currentPage === 'dashboard' ? 'active' : ''; ?>">
                    <i data-lucide="layout-dashboard"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a href="index.php?page=posts" class="<?= $currentPage === 'posts' ? 'active' : ''; ?>">
                    <i data-lucide="newspaper"></i>
                    <span>Postingan</span>
                </a>
            </li>
            <li>
                <a href="index.php?page=ekstrakurikuler" class="<?= $currentPage === 'ekstrakurikuler' ? 'active' : ''; ?>">
                    <i data-lucide="sport-shoe"></i>
                    <span>Ekstrakurikuler</span>
                </a>
            </li>
            <li>
                <a href="index.php?page=siswa" class="<?= $currentPage === 'siswa' ? 'active' : ''; ?>">
                    <i data-lucide="tags"></i>
                    <span>Tags & Mentions</span>
                </a>
            </li>
            <li>
                <a href="index.php?page=cetak_absen" class="<?= $currentPage === 'cetak_absen' ? 'active' : ''; ?>">
                    <i data-lucide="images"></i>
                    <span>Media</span>
                </a>
            </li>
            <li>
                <a href="index.php?page=data_gtk" class="<?= $currentPage === 'data_gtk' ? 'active' : ''; ?>">
                    <i data-lucide="users"></i>
                    <span>Guru & Tendik</span>
                </a>
            </li>
            <li>
                <a href="index.php?page=komentar" class="<?= $currentPage === 'komentar' ? 'active' : ''; ?>">
                    <i data-lucide="messages-square"></i>
                    <span>Komentar</span>
                </a>
            </li>
            <li>
                <a href="index.php?page=masukan_saran" class="<?= $currentPage === 'masukan_saran' ? 'active' : ''; ?>"
                    style="justify-content: space-between;">
                    <div class="menu-label">
                        <i data-lucide="inbox"></i>
                        <span>Masukan &amp; Saran</span>
                    </div>
                    <?php if ($pendingMasukanCount > 0): ?>
                        <span
                            style="background: #ef4444; color: #fff; font-size: 0.72rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; line-height: 1.2;">
                            <?= $pendingMasukanCount; ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>
            <li>
                <a href="index.php?page=layanan_pengaduan"
                    class="<?= $currentPage === 'layanan_pengaduan' ? 'active' : ''; ?>"
                    style="justify-content: space-between;">
                    <div class="menu-label">
                        <i data-lucide="shield-alert"></i>
                        <span>Layanan Pengaduan</span>
                    </div>
                    <?php if ($pendingPengaduanCount > 0): ?>
                        <span
                            style="background: #ef4444; color: #fff; font-size: 0.72rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; line-height: 1.2;">
                            <?= $pendingPengaduanCount; ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>

            <!-- MENU KELOLA KTS DENGAN SUB-MENU -->
            <li class="has-submenu <?= $isKtsActive ? 'open' : ''; ?>">
                <a href="javascript:void(0)" onclick="toggleSubmenu(this)" class="<?= $isKtsActive ? 'active' : ''; ?>">
                    <div class="menu-label">
                        <i data-lucide="id-card"></i>
                        <span>Kartu Pelajar</span>
                    </div>
                    <i data-lucide="chevron-down" class="arrow-icon"></i>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="index.php?page=kelola-kts" class="<?= $currentPage === 'kelola-kts' ? 'active' : ''; ?>">
                            <i data-lucide="layout-template" style="width: 15px; height: 15px;"></i>
                            <span>Upload Template</span>
                        </a>
                    </li>
                    <li>
                        <a href="index.php?page=buat-kts" class="<?= $currentPage === 'buat-kts' ? 'active' : ''; ?>">
                            <i data-lucide="layout-template" style="width: 15px; height: 15px;"></i>
                            <span>Buat Template</span>
                        </a>
                    </li>
                    <li>
                        <a href="index.php?page=import-siswa"
                            class="<?= $currentPage === 'import-siswa' ? 'active' : ''; ?>">
                            <i data-lucide="user-check" style="width: 15px; height: 15px;"></i>
                            <span>Import Data</span>
                        </a>
                    </li>
                    <li>
                        <a href="index.php?page=kts-tahun-ajaran"
                            class="<?= $currentPage === 'kts-tahun-ajaran' ? 'active' : ''; ?>">
                            <i data-lucide="calendar" style="width: 15px; height: 15px;"></i>
                            <span>Tahun Ajaran</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- <li>
            <a href="index.php?page=pengaturan" class="<?= $currentPage === 'pengaturan' ? 'active' : ''; ?>">
                <i data-lucide="settings"></i>
                <span>Pengaturan</span>
            </a>
        </li> -->
        <?php endif; ?>
    </ul>
</aside>

<script>
    function toggleSubmenu(el) {
        const parentLi = el.parentElement;
        parentLi.classList.toggle('open');
    }
</script>