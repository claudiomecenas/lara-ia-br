<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AiReplyFailedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  list<array{name: string, phone: string, since: string, url: string, after_request: bool}>  $items
     */
    public function __construct(public array $items) {}

    public function envelope(): Envelope
    {
        $count = count($this->items);
        $aiName = (string) config('services.n8n.ai_name');

        return new Envelope(subject: "A {$aiName} não respondeu a {$count} ".($count === 1 ? 'lead' : 'leads'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ai-reply-failed', with: [
            'aiName' => (string) config('services.n8n.ai_name'),
            'minutes' => max(1, (int) config('services.bela.reply_alert_minutes')),
        ]);
    }
}
