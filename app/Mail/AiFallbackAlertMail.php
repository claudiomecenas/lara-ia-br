<?php

namespace App\Mail;

use App\Services\Ai\AiFallbackIncident;
use App\Support\Ai\AiSettings;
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
        return new Envelope(subject: '['.config('app.name')."] IA de Fallback acionada: {$this->incident->feature}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ai-fallback-alert', with: [
            'appName' => (string) config('app.name'),
            'aiName' => AiSettings::name(),
        ]);
    }
}
