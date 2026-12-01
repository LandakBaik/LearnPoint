<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailChangedNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $maskedNewEmail,
        public readonly string $changedAtFormatted,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Pemberitahuan Perubahan Email Pemulihan LearnPoint',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.email-changed-notice',
            text: 'emails.email-changed-notice-text',
            with: [
                'recipientName' => $this->recipientName,
                'maskedNewEmail' => $this->maskedNewEmail,
                'changedAtFormatted' => $this->changedAtFormatted,
            ],
        );
    }
}
