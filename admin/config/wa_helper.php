<?php
require_once __DIR__ . '/pengaduan_schema.php';

/**
 * Menormalkan nomor telepon Indonesia menjadi format internasional tanpa tanda + (contoh: 62812xxxx).
 */
function normalizeWaNumber($phone) {
    $digits = preg_replace('/[^0-9]/', '', (string)$phone);
    if ($digits === '') {
        return '';
    }
    if (strpos($digits, '0') === 0) {
        $digits = '62' . substr($digits, 1);
    } elseif (strpos($digits, '8') === 0) {
        $digits = '62' . $digits;
    }
    return $digits;
}

/**
 * Membuat URL wa.me untuk membuka chat WhatsApp secara langsung.
 */
function buildWaChatUrl($phone, $message = '') {
    $norm = normalizeWaNumber($phone);
    if ($norm === '') {
        return '#';
    }
    $url = 'https://wa.me/' . $norm;
    if ($message !== '') {
        $url .= '?text=' . rawurlencode($message);
    }
    return $url;
}

/**
 * Mengambil pengaturan WhatsApp Gateway dari database.
 */
function getWaSettings($koneksi) {
    ensurePengaduanTables($koneksi);
    $res = mysqli_query($koneksi, "SELECT * FROM pengaturan_wa WHERE id = 1 LIMIT 1");
    if ($res && $row = mysqli_fetch_assoc($res)) {
        return $row;
    }
    return [
        'gateway_aktif'  => 0,
        'provider'       => 'fonnte',
        'api_url'        => 'https://api.fonnte.com/send',
        'api_token'      => '',
        'target_default' => '6287883891042'
    ];
}

/**
 * Mengirim notifikasi WhatsApp otomatis melalui WA Gateway HTTP API (mis. Fonnte atau API custom).
 */
function kirimNotifikasiWaGateway($koneksi, $targetPhone, $message) {
    $settings = getWaSettings($koneksi);
    if (empty($settings['gateway_aktif'])) {
        return ['success' => false, 'message' => 'WA Gateway otomatis belum diaktifkan (notifikasi manual via tombol wa.me tetap tersedia).'];
    }

    $apiUrl = trim($settings['api_url'] ?? '');
    $token  = trim($settings['api_token'] ?? '');
    $target = normalizeWaNumber($targetPhone ?: ($settings['target_default'] ?? ''));

    if ($apiUrl === '' || $token === '' || $target === '') {
        return ['success' => false, 'message' => 'URL API, Token WA Gateway, atau nomor tujuan belum lengkap.'];
    }

    $payload = [
        'target'  => $target,
        'message' => $message
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Authorization: ' . $token
            ],
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return ['success' => false, 'message' => 'Gagal menghubungi WA Gateway: ' . $curlErr];
        }

        $decoded = json_decode($response, true);
        if ($httpCode >= 200 && $httpCode < 300 && (!is_array($decoded) || !isset($decoded['status']) || $decoded['status'] == true)) {
            return ['success' => true, 'message' => 'Notifikasi WA berhasil dikirim ke ' . $target . '.'];
        }

        $reason = is_array($decoded) && !empty($decoded['reason']) ? $decoded['reason'] : $response;
        return ['success' => false, 'message' => 'WA Gateway merespons error (' . $httpCode . '): ' . $reason];
    }

    return ['success' => false, 'message' => 'Ekstensi cURL PHP tidak tersedia untuk WA Gateway.'];
}

/**
 * Membangun template pesan pengaduan terstruktur untuk dikirim ke WA Guru BK.
 */
function buildWaNotifGuruBkMessage($dataPengaduan, $adminWebUrl = '') {
    $pelapor = !empty($dataPengaduan['is_anonim']) ? 'Anonim (Dirahasiakan)' : $dataPengaduan['nama_pelapor'];
    $kelasInfo = !empty($dataPengaduan['kelas']) ? ' (' . $dataPengaduan['kelas'] . ')' : '';
    $msg  = "*[LAYANAN PENGADUAN SMAN 8 BANDA ACEH]*\n";
    $msg .= "No. Tiket: *" . $dataPengaduan['nomor_tiket'] . "*\n";
    $msg .= "Urgensi: *" . $dataPengaduan['urgensi'] . "*\n";
    $msg .= "Kategori: " . $dataPengaduan['kategori'] . "\n";
    $msg .= "Pelapor: " . $pelapor . " - " . $dataPengaduan['peran_pelapor'] . $kelasInfo . "\n";
    if (!empty($dataPengaduan['no_wa_pelapor']) && empty($dataPengaduan['is_anonim'])) {
        $msg .= "WA Pelapor: " . $dataPengaduan['no_wa_pelapor'] . "\n";
    }
    $msg .= "Judul: *" . $dataPengaduan['judul'] . "*\n";
    $msg .= "Isi Pengaduan:\n" . mb_strimwidth($dataPengaduan['isi_pengaduan'], 0, 450, '...') . "\n";
    if ($adminWebUrl !== '') {
        $msg .= "\nTindak lanjuti melalui Web Portal:\n" . $adminWebUrl;
    }
    return $msg;
}

/**
 * Membangun template HTML email balasan untuk pengaduan.
 */
function buildPengaduanEmailTemplate($dataPengaduan, $tanggapan, $ticketUrl) {
    $nama    = !empty($dataPengaduan['is_anonim']) ? 'Pelapor' : htmlspecialchars($dataPengaduan['nama_pelapor']);
    $tiket   = htmlspecialchars($dataPengaduan['nomor_tiket']);
    $judul   = htmlspecialchars($dataPengaduan['judul']);
    $status  = htmlspecialchars($dataPengaduan['status']);
    $reply   = nl2br(htmlspecialchars($tanggapan));
    $penanggap = htmlspecialchars(($dataPengaduan['ditanggapi_oleh_nama'] ?? 'Tim BK / Admin') . ' (' . ($dataPengaduan['ditanggapi_oleh_role'] ?? 'Guru BK') . ')');
    $urlSafe = htmlspecialchars($ticketUrl);

    return "
    <div style=\"font-family: 'Segoe UI', Arial, sans-serif; background-color: #f8fafc; padding: 28px 16px; color: #0f172a;\">
        <div style=\"max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0;\">
            <div style=\"background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); padding: 24px 28px; border-bottom: 4px solid #e65100;\">
                <h2 style=\"margin: 0; color: #ffffff; font-size: 20px;\">Layanan Pengaduan &amp; BK</h2>
                <p style=\"margin: 4px 0 0; color: #cbd5e1; font-size: 13px;\">SMA Negeri 8 Banda Aceh</p>
            </div>
            <div style=\"padding: 28px;\">
                <p style=\"margin: 0 0 14px; font-size: 15px;\">Yth. <strong>{$nama}</strong>,</p>
                <p style=\"margin: 0 0 18px; font-size: 14px; line-height: 1.6; color: #334155;\">
                    Pengaduan Anda dengan judul <strong>&ldquo;{$judul}&rdquo;</strong> telah ditanggapi oleh {$penanggap}.
                </p>
                <div style=\"background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; padding: 14px 18px; margin-bottom: 18px;\">
                    <div style=\"font-size: 12px; color: #9a3412; text-transform: uppercase; font-weight: 700;\">Nomor Tiket Pengaduan</div>
                    <div style=\"font-size: 18px; font-weight: 800; color: #c2410c; letter-spacing: 1px; margin-top: 2px;\">{$tiket}</div>
                    <div style=\"font-size: 12px; color: #64748b; margin-top: 4px;\">Status Terbaru: <strong>{$status}</strong></div>
                </div>
                <div style=\"background: #f0fdf4; border-left: 4px solid #16a34a; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;\">
                    <div style=\"font-size: 12px; font-weight: 700; color: #166534; margin-bottom: 6px;\">Tanggapan Resmi:</div>
                    <div style=\"font-size: 14px; color: #0f172a; line-height: 1.7;\">{$reply}</div>
                </div>
                <div style=\"text-align: center; margin: 24px 0 10px;\">
                    <a href=\"{$urlSafe}\" style=\"display: inline-block; background: #e65100; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 14px;\">
                        Pantau Status Tiket Pengaduan
                    </a>
                </div>
            </div>
            <div style=\"background: #f1f5f9; padding: 16px 28px; font-size: 12px; color: #64748b; text-align: center;\">
                SMA Negeri 8 Banda Aceh &bull; Layanan Pengaduan &amp; Bimbingan Konseling
            </div>
        </div>
    </div>";
}
?>
