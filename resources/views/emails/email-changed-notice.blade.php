<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perubahan Email Pemulihan LearnPoint</title>
</head>
<body style="margin:0;padding:24px;background-color:#f8fafc;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;margin:0 auto;background-color:#ffffff;border-radius:16px;border:1px solid #e2e8f0;overflow:hidden;">
        <tr>
            <td style="background-color:#1d4ed8;padding:22px 28px;text-align:center;">
                <h1 style="margin:0;font-size:20px;font-weight:800;color:#ffffff;">LearnPoint</h1>
                <p style="margin:6px 0 0;font-size:13px;color:#dbeafe;">Pemberitahuan Keamanan Akun</p>
            </td>
        </tr>
        <tr>
            <td style="padding:28px;">
                <p style="margin:0 0 14px;font-size:15px;line-height:1.6;">Halo <strong>{{ $recipientName }}</strong>,</p>
                <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#475569;">
                    Email Google pemulihan untuk akun LearnPoint Anda telah berhasil diubah menjadi <strong>{{ $maskedNewEmail }}</strong> pada <strong>{{ $changedAtFormatted }}</strong>.
                </p>
                <p style="margin:0;font-size:13px;line-height:1.6;color:#64748b;">
                    Jika Anda tidak merasa melakukan perubahan ini, segera hubungi Administrator Sekolah / Tata Usaha untuk mengamankan akun Anda.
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
