<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RefusedWhatsappNumberMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $phoneNumberId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.config('app.name').'] Mensagens recusadas: número do WhatsApp não cadastrado');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.refused-whatsapp-number', with: [
            'appName' => (string) config('app.name'),
        ]);
    }
}
