<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly string $purpose = 'email_link',
        public readonly string $recipientName = 'Siswa',
        public readonly int $expiresInMinutes = 10,
    ) {}

    public function envelope(): Envelope
    {
        $subject = match ($this->purpose) {
            'password_reset' => 'Kode Reset Kata Sandi LearnPoint',
            'email_change' => 'Kode Verifikasi Ganti Email LearnPoint',
            default => 'Kode Verifikasi Tautkan Email LearnPoint',
        };

        return new Envelope(
            subject: $subject,
        );
    }

    public function content(): Content
    {
        $purposeLabel = match ($this->purpose) {
            'password_reset' => 'reset kata sandi akun LearnPoint',
            'email_change' => 'mengganti email Google pemulihan pada akun LearnPoint',
            default => 'menautkan email Google pada akun LearnPoint',
        };

        return new Content(
            view: 'emails.otp-verification',
            text: 'emails.otp-verification-text',
            with: [
                'code' => $this->code,
                'purpose' => $this->purpose,
                'recipientName' => $this->recipientName,
                'expiresInMinutes' => $this->expiresInMinutes,
                'purposeLabel' => $purposeLabel,
            ],
        );
    }
}
