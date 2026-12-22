<?php

namespace App\Mail;

use App\Support\Ai\AiUsageSnapshot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells an administrator of the company that its AI reached 80% or 100% of the monthly cap.
 */
class AiUsageThresholdMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  int  $threshold  the percentage reached: 80 or 100
     */
    public function __construct(public int $threshold, public int $messages, public int $cap) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.config('app.name').'] '.($this->atCap()
            ? 'A IA parou: teto mensal de mensagens atingido'
            : "A IA usou {$this->threshold}% do teto mensal de mensagens"));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ai-usage-threshold', with: [
            'atCap' => $this->atCap(),
            'percent' => (new AiUsageSnapshot($this->messages, $this->cap))->percent,
        ]);
    }

    private function atCap(): bool
    {
        return $this->threshold >= 100;
    }
}
