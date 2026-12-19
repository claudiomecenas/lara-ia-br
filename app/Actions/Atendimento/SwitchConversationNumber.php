<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Services\Whatsapp\WhatsappCloudApi;
use Illuminate\Support\Facades\DB;

class SwitchConversationNumber
{
    use LocksConversation;

    public function __construct(
        private RecordConversationEvent $recordEvent,
        private WhatsappCloudApi $whatsapp,
    ) {}

    /**
     * The team picks the company number the conversation goes on by. The 24 hour window becomes
     * the one of that number: open when the contact wrote to it lately. Neither the assignee nor
     * the stage change. A later message of the client by another number moves it again.
     */
    public function handle(Conversation $conversation, User $user, WhatsappNumber $number): void
    {
        DB::transaction(function () use ($conversation, $user, $number): void {
            $locked = $this->lockConversation($conversation);
            $number->refresh();

            if (! $this->whatsapp->isConfigured()) {
                throw new ConversationActionNotAllowed('WhatsApp não configurado neste ambiente');
            }

            if (! $locked->isWritable()) {
                throw new ConversationActionNotAllowed('Esta conversa não aceita mensagens');
            }

            if ($locked->is_simulation) {
                throw new ConversationActionNotAllowed('Simulações não enviam mensagens pelo WhatsApp');
            }

            if (! $number->is_active) {
                throw new ConversationActionNotAllowed('Este número está desativado');
            }

            if ($number->id === $locked->sendingNumber()?->id) {
                throw new ConversationActionNotAllowed('A conversa já está neste número');
            }

            if (! self::canTalkBy($locked, $number)) {
                throw new ConversationActionNotAllowed('Este número não tem como falar com o cliente agora');
            }

            $locked->forceFill(['whatsapp_number_id' => $number->id, 'last_inbound_at' => $locked->lastInboundAtOn($number)])->save();
            $this->recordEvent->handle($locked, "{$user->name} passou a conversa para o número {$number->label} ({$number->formattedPhone()})");
        });

        $conversation->refresh();
    }

    /**
     * Whether a number can reach the contact now: by free text while its window is open, or by
     * one of its active re-engagement messages.
     */
    public static function canTalkBy(Conversation $conversation, WhatsappNumber $number): bool
    {
        $lastInbound = $conversation->lastInboundAtOn($number);

        if ($lastInbound !== null && $lastInbound->addHours(Conversation::WHATSAPP_WINDOW_HOURS)->isFuture()) {
            return true;
        }

        return WhatsappTemplate::query()->where('whatsapp_number_id', $number->id)->where('is_active', true)->exists();
    }
}
