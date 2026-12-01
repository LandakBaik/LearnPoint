<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kode Verifikasi LearnPoint</title>
</head>
<body style="margin:0;padding:24px;background-color:#f8fafc;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;margin:0 auto;background-color:#ffffff;border-radius:16px;border:1px solid #e2e8f0;overflow:hidden;">
        <tr>
            <td style="background-color:#2563eb;padding:24px 28px;text-align:center;">
                <h1 style="margin:0;font-size:20px;font-weight:800;color:#ffffff;letter-spacing:-0.02em;">LearnPoint</h1>
                <p style="margin:6px 0 0;font-size:13px;color:#dbeafe;">Verifikasi Keamanan Akun Siswa</p>
            </td>
        </tr>
        <tr>
            <td style="padding:28px;">
                <p style="margin:0 0 14px;font-size:15px;line-height:1.6;">Halo <strong>{{ $recipientName }}</strong>,</p>
                <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#475569;">
                    Gunakan kode OTP berikut untuk <strong>{{ $purposeLabel }}</strong>:
                </p>

                <div style="margin:0 0 22px;padding:18px 20px;background-color:#eff6ff;border:1px dashed #93c5fd;border-radius:12px;text-align:center;">
                    <span style="font-size:32px;font-weight:800;letter-spacing:10px;color:#1d4ed8;font-family:monospace;">{{ $code }}</span>
                </div>

                <p style="margin:0 0 10px;font-size:13px;line-height:1.6;color:#475569;">
                    Kode ini berlaku selama <strong>{{ $expiresInMinutes }} menit</strong> dan hanya dapat digunakan satu kali.
                </p>
                <p style="margin:0;font-size:13px;line-height:1.6;color:#64748b;">
                    Demi keamanan akun, jangan bagikan kode ini kepada siapa pun. Jika Anda tidak merasa meminta kode ini, silakan abaikan email ini.
                </p>
            </td>
        </tr>
        <tr>
            <td style="padding:16px 28px;background-color:#f8fafc;border-top:1px solid #e2e8f0;text-align:center;font-size:12px;color:#94a3b8;">
                Email otomatis dari LearnPoint &bull; Mohon tidak membalas email ini.
            </td>
        </tr>
    </table>
</body>
</html>
