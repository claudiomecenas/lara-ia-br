<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\ChecksWhatsappDelivery;
use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Actions\Atendimento\Concerns\RecordsTeamMessage;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsappTemplate;
use App\Services\Whatsapp\WhatsappCloudApi;
use Illuminate\Support\Facades\DB;

class SendTemplateMessage
{
    use ChecksWhatsappDelivery;
    use LocksConversation;
    use RecordsTeamMessage;

    public const string NUMBER_INACTIVE = 'O número deste modelo está desativado';

    public function __construct(
        private AcceptConversation $acceptConversation,
        private TransferConversation $transferConversation,
        private RecordConversationEvent $recordEvent,
        private WhatsappCloudApi $whatsapp,
    ) {}

    /**
     * Send a re-engagement message: a template approved at Meta, the only thing WhatsApp accepts
     * outside the 24 hour window. It takes the conversation like a reply does; when the contact
     * answers, the window opens and the conversation goes on in free text.
     *
     * The template goes out by the number it belongs to. When that is not the number the
     * conversation goes out by, the conversation moves to it: the next messages of the team
     * follow, and the window becomes the one of that number (Meta counts it per number): open
     * only when the contact wrote to it lately.
     */
    public function handle(Conversation $conversation, User $user, WhatsappTemplate $template): Message
    {
        $message = DB::transaction(function () use ($conversation, $user, $template): Message {
            $locked = $this->lockConversation($conversation);

            if (! $this->whatsapp->isConfigured()) {
                throw new ConversationActionNotAllowed('WhatsApp não configurado neste ambiente');
            }

            if (! $locked->isWritable()) {
                throw new ConversationActionNotAllowed('Esta conversa não aceita mensagens');
            }

            if ($locked->is_simulation) {
                throw new ConversationActionNotAllowed('Simulações não enviam mensagens pelo WhatsApp');
            }

            $this->ensureSendingNumber($locked);

            if (! $template->is_active) {
                throw new ConversationActionNotAllowed('Esta mensagem de retomada está desativada');
            }

            $number = $template->number;

            if (! $number->is_active) {
                throw new ConversationActionNotAllowed(self::NUMBER_INACTIVE);
            }

            if ($number->id !== $locked->sendingNumber()?->id) {
                $locked->forceFill(['whatsapp_number_id' => $number->id, 'last_inbound_at' => $locked->lastInboundAtOn($number)])->save();
                $this->recordEvent->handle($locked, "{$user->name} passou a conversa para o número {$number->label} ({$number->formattedPhone()})");
            }

            $contact = $locked->contact;

            return $this->recordTeamMessage($locked, $user, $template->renderFor($contact, $user), [
                'template' => [
                    'name' => $template->name,
                    'language' => $template->language,
                    'parameters' => $template->bodyParametersFor($contact, $user),
                    'whatsapp_number_id' => $number->id,
                ],
            ], delivers: true);
        });

        DeliverWhatsappMessage::dispatch($message->id)->afterCommit();

        $conversation->refresh();

        return $message;
    }
}
