<?php

namespace App\Console\Commands;

use App\Actions\Atendimento\MarkAiReplyFailed;
use App\Filament\Pages\Chat;
use App\Mail\AiReplyFailedMail;
use App\Models\Conversation;
use App\Support\BelaReplyAlertRecipients;
use App\Support\LocalTime;
use App\Support\PhoneNormalizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Signature('bela:watch-replies')]
#[Description('Marca e avisa por e-mail as conversas em que a Bela deixou o lead sem resposta')]
class WatchAiReplies extends Command
{
    public function handle(MarkAiReplyFailed $mark): int
    {
        /** @var list<array{name: string, phone: string, since: string, url: string, after_request: bool}> $items */
        $items = [];

        Conversation::query()
            ->awaitingAiReplyTooLong()
            ->with('contact')
            ->orderBy('awaiting_reply_since')
            ->get()
            ->each(function (Conversation $conversation) use ($mark, &$items): void {
                if (! $mark->handle($conversation)) {
                    return;
                }

                $items[] = [
                    'name' => $conversation->contact->name,
                    'phone' => PhoneNormalizer::format($conversation->contact->phone) ?? $conversation->contact->phone,
                    'since' => (string) LocalTime::format($conversation->awaiting_reply_since, 'd/m H:i'),
                    'url' => Chat::getUrl(['conversa' => $conversation->id], panel: 'admin'),
                    'after_request' => $conversation->ai_reply_requested_at !== null
                        && $conversation->awaiting_reply_since !== null
                        && $conversation->ai_reply_requested_at->isAfter($conversation->awaiting_reply_since),
                ];
            });

        $this->line('Marcadas: '.count($items));

        if ($items === []) {
            return self::SUCCESS;
        }

        Log::warning('Bela: leads sem resposta', ['conversations' => array_column($items, 'url')]);

        $recipients = BelaReplyAlertRecipients::all();

        if ($recipients !== []) {
            try {
                Mail::to($recipients)->queue(new AiReplyFailedMail($items));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return self::SUCCESS;
    }
}
