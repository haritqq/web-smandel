<?php
require_once __DIR__ . '/masukan_schema.php';

/**
 * Mengambil konfigurasi email dari tabel pengaturan_email.
 */
function getEmailSettings($koneksi) {
    ensureMasukanSaranTables($koneksi);
    $res = mysqli_query($koneksi, "SELECT * FROM pengaturan_email WHERE id = 1 LIMIT 1");
    if ($res && $row = mysqli_fetch_assoc($res)) {
        return $row;
    }
    return [
        'metode'        => 'smtp',
        'smtp_host'     => 'smtp.gmail.com',
        'smtp_port'     => 587,
        'smtp_enkripsi' => 'tls',
        'smtp_username' => '',
        'smtp_password' => '',
        'from_email'    => 'sman8bandaaceh01@gmail.com',
        'from_name'     => 'SMA Negeri 8 Banda Aceh'
    ];
}

/**
 * Membersihkan nilai header email dari karakter newline untuk mencegah header injection.
 */
function sanitizeMailHeaderValue($value) {
    return trim(str_replace(["\r", "\n"], '', (string)$value));
}

/**
 * Membaca respons multi-baris dari server SMTP.
 */
function smtpReadResponse($socket) {
    $data = '';
    while (!feof($socket)) {
        $line = fgets($socket, 515);
        if ($line === false) {
            break;
        }
        $data .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $data;
}

/**
 * Mengirim perintah SMTP dan memvalidasi kode status yang diharapkan.
 */
function smtpSendCommand($socket, $command, $expectedCodes) {
    if ($command !== null) {
        fwrite($socket, $command . "\r\n");
    }
    $response = smtpReadResponse($socket);
    $code = (int)substr($response, 0, 3);
    if (!in_array($code, (array)$expectedCodes, true)) {
        return [false, "SMTP error ($code): " . trim($response)];
    }
    return [true, $response];
}

/**
 * Mengirim email menggunakan konfigurasi SMTP atau fungsi mail() PHP.
 */
function kirimEmailBalasan($koneksi, $toEmail, $toName, $subject, $htmlBody, $plainBody = '') {
    $toEmail = sanitizeMailHeaderValue($toEmail);
    $toName  = sanitizeMailHeaderValue($toName);
    $subject = sanitizeMailHeaderValue($subject);

    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Alamat email penerima tidak valid.'];
    }

    $settings = getEmailSettings($koneksi);
    $fromEmail = sanitizeMailHeaderValue($settings['from_email'] ?: 'sman8bandaaceh01@gmail.com');
    $fromName  = sanitizeMailHeaderValue($settings['from_name'] ?: 'SMA Negeri 8 Banda Aceh');

    if (empty($plainBody)) {
        $plainBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $htmlBody)));
    }

    $boundary = '=_Part_' . md5(uniqid((string)mt_rand(), true));
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $encodedToName = !empty($toName) ? '=?UTF-8?B?' . base64_encode($toName) . '?=' : '';
    $toHeader = !empty($encodedToName) ? "$encodedToName <$toEmail>" : "<$toEmail>";

    $headers = [
        "Date: " . date('r'),
        "From: $encodedFromName <$fromEmail>",
        "Reply-To: $encodedFromName <$fromEmail>",
        "MIME-Version: 1.0",
        "Content-Type: multipart/alternative; boundary=\"$boundary\""
    ];

    $body  = "--$boundary\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($plainBody)) . "\r\n";
    $body .= "--$boundary\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
    $body .= "--$boundary--\r\n";

    // Mode PHP mail()
    if (($settings['metode'] ?? 'smtp') === 'mail') {
        $mailHeaders = implode("\r\n", $headers);
        $sent = @mail($toEmail, $encodedSubject, $body, $mailHeaders);
        if ($sent) {
            return ['success' => true, 'message' => 'Email berhasil dikirim via PHP mail().'];
        }
        return [
            'success' => false,
            'message' => 'Pengiriman via PHP mail() gagal (pastikan sendmail/mail server lokal aktif atau gunakan metode SMTP).'
        ];
    }

    // Mode SMTP
    $host = trim($settings['smtp_host'] ?? '');
    $port = (int)($settings['smtp_port'] ?? 587);
    $enkripsi = $settings['smtp_enkripsi'] ?? 'tls';
    $username = trim($settings['smtp_username'] ?? '');
    $password = $settings['smtp_password'] ?? '';

    if (empty($host) || empty($username) || empty($password)) {
        return [
            'success' => false,
            'message' => 'Pengaturan SMTP belum lengkap (Host, Username, atau Password SMTP masih kosong). Silakan lengkapi di menu Pengaturan Email.'
        ];
    }

    $protocol = ($enkripsi === 'ssl') ? 'ssl://' : 'tcp://';
    $remote = $protocol . $host . ':' . $port;

    $context = stream_context_create([
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true
        ]
    ]);

    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        return [
            'success' => false,
            'message' => "Gagal terhubung ke server SMTP ($host:$port): $errstr ($errno)"
        ];
    }

    stream_set_timeout($socket, 15);
    $serverDomain = !empty($_SERVER['HTTP_HOST']) ? preg_replace('/:.*/', '', $_SERVER['HTTP_HOST']) : 'localhost';

    try {
        list($ok, $msg) = smtpSendCommand($socket, null, [220]);
        if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }

        list($ok, $msg) = smtpSendCommand($socket, "EHLO $serverDomain", [250]);
        if (!$ok) {
            list($ok, $msg) = smtpSendCommand($socket, "HELO $serverDomain", [250]);
            if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }
        }

        if ($enkripsi === 'tls') {
            list($ok, $msg) = smtpSendCommand($socket, "STARTTLS", [220]);
            if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }

            $cryptoMethod = defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')
                ? (STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)
                : STREAM_CRYPTO_METHOD_TLS_CLIENT;

            if (!@stream_socket_enable_crypto($socket, true, $cryptoMethod)) {
                fclose($socket);
                return ['success' => false, 'message' => 'Gagal mengaktifkan enkripsi TLS pada koneksi SMTP.'];
            }

            list($ok, $msg) = smtpSendCommand($socket, "EHLO $serverDomain", [250]);
            if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }
        }

        list($ok, $msg) = smtpSendCommand($socket, "AUTH LOGIN", [334]);
        if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }

        list($ok, $msg) = smtpSendCommand($socket, base64_encode($username), [334]);
        if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }

        list($ok, $msg) = smtpSendCommand($socket, base64_encode($password), [235]);
        if (!$ok) { fclose($socket); return ['success' => false, 'message' => 'Autentikasi SMTP gagal (periksa Username/App Password): ' . $msg]; }

        $envelopeFrom = filter_var($fromEmail, FILTER_VALIDATE_EMAIL) ? $fromEmail : $username;
        list($ok, $msg) = smtpSendCommand($socket, "MAIL FROM:<$envelopeFrom>", [250]);
        if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }

        list($ok, $msg) = smtpSendCommand($socket, "RCPT TO:<$toEmail>", [250, 251]);
        if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }

        list($ok, $msg) = smtpSendCommand($socket, "DATA", [354]);
        if (!$ok) { fclose($socket); return ['success' => false, 'message' => $msg]; }

        $rawMessage  = "Subject: $encodedSubject\r\n";
        $rawMessage .= "To: $toHeader\r\n";
        $rawMessage .= implode("\r\n", $headers) . "\r\n\r\n";
        $rawMessage .= $body;

        // Dot-stuffing sesuai RFC 5321
        $rawMessage = preg_replace('/^\./m', '..', $rawMessage);
        fwrite($socket, $rawMessage . "\r\n.\r\n");

        list($ok, $msg) = smtpSendCommand($socket, null, [250]);
        smtpSendCommand($socket, "QUIT", [221, 250]);
        fclose($socket);

        if (!$ok) {
            return ['success' => false, 'message' => $msg];
        }
        return ['success' => true, 'message' => 'Email balasan berhasil dikirim melalui SMTP.'];
    } catch (Throwable $e) {
        if (is_resource($socket)) {
            fclose($socket);
        }
        return ['success' => false, 'message' => 'Terjadi kesalahan SMTP: ' . $e->getMessage()];
    }
}

/**
 * Membuat template HTML email balasan resmi sekolah.
 */
function buildBalasanEmailTemplate($dataTiket, $balasan, $ticketUrl) {
    $nama    = htmlspecialchars($dataTiket['nama']);
    $tiket   = htmlspecialchars($dataTiket['nomor_tiket']);
    $subjek  = htmlspecialchars($dataTiket['subjek']);
    $pesan   = nl2br(htmlspecialchars($dataTiket['pesan']));
    $reply   = nl2br(htmlspecialchars($balasan));
    $status  = htmlspecialchars($dataTiket['status']);
    $urlSafe = htmlspecialchars($ticketUrl);

    return "
    <div style=\"font-family: 'Segoe UI', Arial, sans-serif; background-color: #f8fafc; padding: 28px 16px; color: #0f172a;\">
        <div style=\"max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0;\">
            <div style=\"background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); padding: 24px 28px; border-bottom: 4px solid #e65100;\">
                <h2 style=\"margin: 0; color: #ffffff; font-size: 20px;\">SMA Negeri 8 Banda Aceh</h2>
                <p style=\"margin: 4px 0 0; color: #cbd5e1; font-size: 13px;\">Tanggapan Resmi Masukan &amp; Saran</p>
            </div>
            <div style=\"padding: 28px;\">
                <p style=\"margin: 0 0 14px; font-size: 15px;\">Yth. <strong>{$nama}</strong>,</p>
                <p style=\"margin: 0 0 18px; font-size: 14px; line-height: 1.6; color: #334155;\">
                    Terima kasih telah menyampaikan masukan/saran kepada SMA Negeri 8 Banda Aceh. Berikut adalah tanggapan dari tim admin sekolah untuk tiket Anda:
                </p>
                <div style=\"background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; padding: 14px 18px; margin-bottom: 18px;\">
                    <div style=\"font-size: 12px; color: #9a3412; text-transform: uppercase; font-weight: 700;\">Nomor Tiket Anda</div>
                    <div style=\"font-size: 18px; font-weight: 800; color: #c2410c; letter-spacing: 1px; margin-top: 2px;\">{$tiket}</div>
                    <div style=\"font-size: 12px; color: #64748b; margin-top: 4px;\">Status: <strong>{$status}</strong></div>
                </div>
                <div style=\"background: #f8fafc; border-left: 4px solid #94a3b8; padding: 12px 16px; border-radius: 6px; margin-bottom: 18px;\">
                    <div style=\"font-size: 12px; font-weight: 700; color: #475569; margin-bottom: 4px;\">Pesan Anda ({$subjek}):</div>
                    <div style=\"font-size: 13px; color: #334155; line-height: 1.6;\">{$pesan}</div>
                </div>
                <div style=\"background: #f0fdf4; border-left: 4px solid #16a34a; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;\">
                    <div style=\"font-size: 12px; font-weight: 700; color: #166534; margin-bottom: 6px;\">Balasan Admin SMA Negeri 8 Banda Aceh:</div>
                    <div style=\"font-size: 14px; color: #0f172a; line-height: 1.7;\">{$reply}</div>
                </div>
                <div style=\"text-align: center; margin: 24px 0 10px;\">
                    <a href=\"{$urlSafe}\" style=\"display: inline-block; background: #e65100; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 14px;\">
                        Lihat Status Tiket di Portal
                    </a>
                </div>
            </div>
            <div style=\"background: #f1f5f9; padding: 16px 28px; font-size: 12px; color: #64748b; text-align: center;\">
                SMA Negeri 8 Banda Aceh &bull; Jl. Keutapang, Banda Aceh<br>
                Email ini dikirim secara otomatis melalui Portal Resmi SMA Negeri 8 Banda Aceh.
            </div>
        </div>
    </div>";
}
?>
