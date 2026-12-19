<?php

namespace App\Mail;

use App\Services\Ai\AiFallbackIncident;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AiFallbackAlertMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public AiFallbackIncident $incident) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "[Lara Atende] IA em reserva: {$this->incident->feature}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ai-fallback-alert');
    }
}
