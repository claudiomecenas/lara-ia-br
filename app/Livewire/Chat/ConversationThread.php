<?php

namespace App\Livewire\Chat;

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\AddConversationNote;
use App\Actions\Atendimento\CloseConversation;
use App\Actions\Atendimento\MarkAiClosureReviewed;
use App\Actions\Atendimento\MarkConversationAsRead;
use App\Actions\Atendimento\MoveConversation;
use App\Actions\Atendimento\RecordEmojiUse;
use App\Actions\Atendimento\ReopenConversation;
use App\Actions\Atendimento\RequestAiReply;
use App\Actions\Atendimento\RetryMessageDelivery;
use App\Actions\Atendimento\ReturnConversation;
use App\Actions\Atendimento\SendAgentMedia;
use App\Actions\Atendimento\SendAgentMessage;
use App\Actions\Atendimento\SendTemplateMessage;
use App\Actions\Atendimento\SuggestConversationSummary;
use App\Actions\Atendimento\SwitchConversationNumber;
use App\Actions\Atendimento\TakeOverFromAi;
use App\Actions\Atendimento\TransferConversation;
use App\Enums\MarketingConsent;
use App\Enums\WhatsappTemplateCategory;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\ContactEmail;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Services\N8n\N8nClient;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\ContactDuplicates;
use App\Support\LocalTime;
use App\Support\MessageGroups;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * @property-read string|false|null $profileDot
 * @property-read Conversation|null $conversation
 * @property-read string|null $closureLine
 * @property-read string|null $contactContextLine
 * @property-read Collection<int, Message> $messages
 * @property-read bool $hasOlderMessages
 * @property-read Collection<int, Conversation> $previousConversations
 * @property-read bool $hasMorePrevious
 * @property-read int $previousCount
 * @property-read array<int, Collection<int, Message>> $previousMessages
 * @property-read string $whatsappState
 * @property-read Collection<int, WhatsappTemplate> $templates
 * @property-read array<int, array{label: string, description: string, enabled: bool, window_open: bool}> $switchableNumbers
 * @property-read bool $hasOtherNumber
 * @property-read bool $canNote
 * @property-read bool $canAttach
 */
class ConversationThread extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use WithFileUploads;

    public const int MESSAGES_PER_PAGE = 50;

    public const int HISTORY_FULL = 1;

    public const int HISTORY_PAGE = 2;

    /** Messages of a previous conversation loaded at a time: a JetSales ticket may hold thousands. */
    public const int HISTORY_MESSAGES_PAGE = 50;

    /**
     * The header actions, in the order the desktop shows them.
     *
     * @var list<string>
     */
    public const array HEADER_ACTIONS = ['takeOverAction', 'acceptAction', 'returnToPendingAction', 'transferAction', 'moveStageAction', 'closeAction', 'reopenAction'];

    /**
     * Candidates for the single labelled button of the phone header, by priority.
     *
     * @var list<string>
     */
    private const array PRIMARY_ACTIONS = ['takeOverAction', 'acceptAction', 'closeAction', 'reopenAction'];

    #[Locked]
    public ?int $conversationId = null;

    #[Locked]
    public int $messageLimit = self::MESSAGES_PER_PAGE;

    public string $body = '';

    /** The field writes an internal note instead of a message to the client; off again after each note. */
    public bool $noteMode = false;

    /**
     * Whether the last render showed the notes-only field. Server state: what was typed there is
     * recorded as a note even if the conversation started accepting messages before the send.
     */
    #[Locked]
    public bool $notesOnlyField = false;

    /**
     * The text in the notes-only field was typed as a reply in the full field, which gave way to the
     * notes-only one before the send: the first send is refused, so it never becomes a note by accident.
     */
    #[Locked]
    public bool $replyCarriedOver = false;

    /** @var list<TemporaryUploadedFile> files waiting in the preview, sent with the caption in `body` */
    public array $attachments = [];

    public ?TemporaryUploadedFile $voice = null;

    /**
     * The message the next send quotes, picked by the reply arrow of a bubble. Not locked: the
     * browser sets it, and the Actions refuse what is not a quotable message of this conversation.
     */
    public ?int $replyingToId = null;

    public bool $summarySuggestionFailed = false;

    #[Locked]
    public int $previousLimit = self::HISTORY_FULL + self::HISTORY_PAGE;

    /** @var list<int> */
    public array $expandedPreviousIds = [];

    /** @var array<int, int> previous conversation id => how many of its latest messages are loaded */
    #[Locked]
    public array $previousMessageLimits = [];

    public bool $historyOpen = false;

    /** The customer profile panel; one panel at a time, so opening it closes the history and vice versa. */
    public bool $profileOpen = false;

    public function mount(): void
    {
        $this->markAsRead();
    }

    #[On('lara-realtime-reconnected')]
    public function refreshThread(): void
    {
        $this->forgetComputed();
        $this->markAsRead();
    }

    /**
     * @param  array{conversation_id?: int}  $payload
     */
    #[On('echo-private:atendimento,.conversation.changed')]
    public function onConversationChanged(array $payload): void
    {
        if ($this->conversationId === null || (int) ($payload['conversation_id'] ?? 0) !== $this->conversationId) {
            $this->skipRender();

            return;
        }

        $this->refreshThread();
    }

    /**
     * The attendant who owns the conversation, when it is not the current user.
     */
    public function colleagueName(): ?string
    {
        $conversation = $this->conversation;

        if ($conversation === null || $conversation->assigned_user_id === null || $conversation->assigned_user_id === $this->currentUser()->id) {
            return null;
        }

        return $conversation->assignee?->name;
    }

    public function loadOlderMessages(): void
    {
        if (! $this->hasOlderMessages) {
            return;
        }

        $this->messageLimit += self::MESSAGES_PER_PAGE;
        unset($this->messages, $this->hasOlderMessages);
    }

    public function send(): void
    {
        // Never from the browser alone: the notes-only field remembered by the server also makes a note.
        if ($this->noteMode || $this->notesOnlyField) {
            $this->sendNote();

            return;
        }

        $this->validate(
            ['body' => ['required', 'string', 'max:4000']],
            [
                'body.required' => 'Digite uma mensagem.',
                'body.max' => 'A mensagem pode ter no máximo 4000 caracteres.',
            ],
        );

        $body = trim($this->body);
        $replyTo = $this->replyingToId;

        $sent = $this->perform(
            fn (Conversation $conversation, User $user) => app(SendAgentMessage::class)->handle($conversation, $user, $body, $replyTo),
        );

        // Sent or refused, the quote is used once: a refused one would be refused again.
        $this->reset('replyingToId');

        if ($sent) {
            $this->reset('body');
        }
    }

    /**
     * The emojis the logged person picked last in the emoji panel, newest first. The panel asks for
     * them each time it opens, so a pick made in another tab or computer shows up.
     *
     * @return list<string>
     */
    #[Renderless]
    public function recentEmojis(): array
    {
        return $this->currentUser()->recent_emojis ?? [];
    }

    /**
     * Remember the emoji just picked in the panel. The emoji is already in the field: nothing here
     * may fail in front of the person, so what is not an emoji is left out in silence.
     *
     * @return list<string> the recents after the pick
     */
    #[Renderless]
    public function recordEmojiUse(string $emoji): array
    {
        try {
            return app(RecordEmojiUse::class)->handle($this->currentUser(), $emoji);
        } catch (InvalidArgumentException) {
            return $this->recentEmojis();
        }
    }

    /**
     * The quick messages the bolt of the message field offers: the active ones, by title. The
     * field asks for them each time the list opens, so what the person reads is what is registered
     * now; nothing of the thread is rendered again.
     *
     * @return list<array{id: int, title: string, body: string, images: list<string>}>
     */
    #[Renderless]
    public function loadQuickMessages(): array
    {
        return array_values(QuickMessage::query()
            ->active()
            ->orderByRaw('lower(title)')
            ->orderBy('id')
            ->get(['id', 'title', 'body', 'images'])
            ->map(fn (QuickMessage $quick): array => [
                'id' => $quick->id,
                'title' => $quick->title,
                'body' => $quick->body ?? '',
                'images' => array_map(
                    fn (int $index): string => route('quick-messages.image', [$quick, $index]),
                    array_keys($quick->images ?? []),
                ),
            ])
            ->all());
    }

    /**
     * Send a quick message at once, as if it had been typed and sent: the same Action, queue and
     * delivery status. With images, they go as team pictures (the text as the caption of the
     * first), all or nothing. What is typed in the field and the files waiting stay as they are.
     */
    public function sendQuickMessage(int $id): void
    {
        // The same guard of send(): a field that writes notes never sends to the client.
        if ($this->noteMode || $this->notesOnlyField) {
            Notification::make()->warning()->title('Saia da nota interna para enviar uma mensagem rápida.')->send();

            return;
        }

        $quick = QuickMessage::query()->active()->find($id);

        if ($quick === null) {
            Notification::make()->danger()->title('Esta mensagem rápida não está mais disponível')->send();

            return;
        }

        $body = $quick->body;

        if (! $quick->hasImages()) {
            $this->perform(
                fn (Conversation $conversation, User $user) => app(SendAgentMessage::class)->handle($conversation, $user, (string) $body),
            );

            return;
        }

        $files = $this->readQuickMessageImages($quick);

        if ($files === null) {
            Notification::make()->danger()->title('Uma imagem desta mensagem rápida não foi encontrada. Confira o cadastro.')->send();

            return;
        }

        $this->perform(
            fn (Conversation $conversation, User $user) => app(SendAgentMedia::class)->handleStored($conversation, $user, $files, $body),
        );
    }

    /**
     * The images of a quick message read from the disk, in order. Null when any of them is not
     * there (or is not a quick message path): then nothing of it is sent.
     *
     * @return list<array{name: string, binary: string}>|null
     */
    private function readQuickMessageImages(QuickMessage $quick): ?array
    {
        $disk = Storage::disk(Message::MEDIA_DISK);
        $files = [];

        foreach ($quick->images ?? [] as $path) {
            $binary = QuickMessage::isImagePath($path) ? $disk->get($path) : null;

            if ($binary === null) {
                return null;
            }

            $files[] = ['name' => basename($path), 'binary' => $binary];
        }

        return $files;
    }

    /**
     * Record what is in the field as an internal note: only the team sees it, nothing goes to WhatsApp.
     */
    public function sendNote(): void
    {
        if ($this->replyCarriedOver) {
            $this->replyCarriedOver = false;
            Notification::make()->warning()->title('Este texto foi escrito como resposta ao cliente. Envie de novo para gravar como nota interna.')->send();

            return;
        }

        $body = $this->body;

        $sent = $this->perform(
            fn (Conversation $conversation, User $user) => app(AddConversationNote::class)->handle($conversation, $user, $body),
        );

        if ($sent) {
            $this->reset('body', 'noteMode');
        }
    }

    /**
     * Whether the team can write a note here: an open conversation that is not legacy.
     */
    #[Computed]
    public function canNote(): bool
    {
        $conversation = $this->conversation;

        return $conversation !== null && $conversation->isOpen() && ! $conversation->is_legacy;
    }

    /**
     * Whether the field accepts only notes: no message to the client can go now (with the AI, or
     * WhatsApp only takes a re-engagement template), but a note can.
     */
    private function notesOnly(): bool
    {
        $conversation = $this->conversation;

        return $conversation !== null
            && $this->canNote
            && (! $conversation->isWritable() || ! in_array($this->whatsappState, ['off', 'window_open'], true));
    }

    public function rendering(): void
    {
        $notesOnly = $this->notesOnly();
        $hasText = trim($this->body) !== '';

        // The notes-only field gives way to the full one (someone took the conversation, the client
        // wrote) with text in it: that text was written as a note and stays one until turned off.
        // A reply carried into the notes-only field comes back as the reply it was.
        if ($this->notesOnlyField && ! $notesOnly && $hasText) {
            $this->noteMode = ! $this->replyCarriedOver;
        }

        // The other way round (the window closed, the conversation went back to the AI) a reply to
        // the client lands in the notes-only field: say so, and refuse its first send.
        if (! $this->notesOnlyField && $notesOnly && $hasText && ! $this->noteMode) {
            $this->replyCarriedOver = true;
            Notification::make()->danger()
                ->title('Sua resposta não foi enviada ao cliente')
                ->body('A conversa mudou enquanto você digitava. O campo agora grava só nota interna.')
                ->send();
        }

        if (! $notesOnly || ! $hasText) {
            $this->replyCarriedOver = false;
        }

        $this->notesOnlyField = $notesOnly;

        // The reply strip lives in the full field only: when it leaves the screen, no hidden quote stays behind.
        if (! $this->canAttach) {
            $this->replyingToId = null;
        }
    }

    public function removeAttachment(int $index): void
    {
        if ($index >= 0) {
            array_splice($this->attachments, $index, 1);
        }
    }

    public function sendAttachments(): void
    {
        // Note mode leaves no room for files: the field refuses them before it gets here.
        if ($this->noteMode) {
            return;
        }

        $this->validate(
            [
                'attachments' => ['required', 'array', 'min:1', 'max:'.SendAgentMedia::MAX_FILES],
                'attachments.*' => ['file', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:'.(SendAgentMedia::MAX_DOCUMENT_BYTES / 1024)],
                'body' => ['nullable', 'string', 'max:'.SendAgentMedia::MAX_CAPTION],
            ],
            ['body.max' => 'O texto junto do arquivo pode ter no máximo '.SendAgentMedia::MAX_CAPTION.' caracteres.'],
        );

        $caption = trim($this->body);
        $files = $this->attachments;
        $replyTo = $this->replyingToId;

        $sent = $this->perform(
            fn (Conversation $conversation, User $user) => app(SendAgentMedia::class)->handle($conversation, $user, $files, $caption === '' ? null : $caption, $replyTo),
        );

        $this->reset('replyingToId');

        if ($sent) {
            $this->reset('attachments', 'body');
        }
    }

    public function sendVoice(): void
    {
        // A recording is used once: sent, refused or failed, the next one starts from an empty slot,
        // and so is the reply it carried.
        try {
            if ($this->noteMode) {
                return;
            }

            $this->validate(['voice' => ['required', 'file', 'mimetypes:audio/ogg,audio/opus,application/ogg', 'max:'.(SendAgentMedia::MAX_AUDIO_BYTES / 1024)]]);

            $voice = $this->voice;
            $replyTo = $this->replyingToId;
            $this->perform(
                fn (Conversation $conversation, User $user) => app(SendAgentMedia::class)->handle($conversation, $user, [$voice], null, $replyTo),
            );
        } finally {
            $this->reset('voice', 'replyingToId');
        }
    }

    /**
     * Whether the composer may offer attachments and voice: a writable conversation where WhatsApp
     * accepts free media (window open) or nothing is sent over WhatsApp at all (`off`).
     */
    #[Computed]
    public function canAttach(): bool
    {
        $conversation = $this->conversation;

        return $conversation !== null
            && $conversation->isWritable()
            && in_array($this->whatsappState, ['window_open', 'off'], true);
    }

    /**
     * Try again a message of this conversation whose delivery failed.
     */
    public function retryDelivery(int $messageId): void
    {
        $message = $this->conversationId === null
            ? null
            : Message::query()->where('conversation_id', $this->conversationId)->find($messageId);

        if ($message === null) {
            return;
        }

        $this->perform(fn (Conversation $conversation, User $user) => app(RetryMessageDelivery::class)->handle($message, $user));
    }

    /**
     * What the attendant can send over WhatsApp right now: `off` (no token here: messages are only
     * recorded), `no_number` (no active number registered), `window_open` (free text) or
     * `window_closed` (only a re-engagement template).
     */
    #[Computed]
    public function whatsappState(): string
    {
        $conversation = $this->conversation;

        if ($conversation === null || $conversation->is_simulation || ! app(WhatsappCloudApi::class)->isConfigured()) {
            return 'off';
        }

        if ($conversation->sendingNumber() === null) {
            return 'no_number';
        }

        return $conversation->whatsappWindowOpen() ? 'window_open' : 'window_closed';
    }

    /**
     * Active re-engagement messages of every active number: the attendant picks the number the
     * message goes out by. None while the conversation itself has no number to send by.
     *
     * @return Collection<int, WhatsappTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        if ($this->conversation?->sendingNumber() === null) {
            return new Collection;
        }

        return WhatsappTemplate::query()
            ->with('number')
            ->where('is_active', true)
            ->whereRelation('number', 'is_active', true)
            ->orderBy('name')
            ->get()
            ->sortBy(fn (WhatsappTemplate $template): string => $template->number->label, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * The numbers a re-engagement message can go out by: the active ones with an active template.
     *
     * With `$others`, only the ones that are not the number of the conversation.
     *
     * @return array<int, string> number id => label and phone
     */
    public function templateNumbers(bool $others = false): array
    {
        $own = $others ? $this->conversation?->sendingNumber()?->id : null;
        $numbers = [];

        foreach ($this->templates as $template) {
            if ($template->whatsapp_number_id !== $own) {
                $numbers[$template->whatsapp_number_id] ??= "{$template->number->label} · {$template->number->formattedPhone()}";
            }
        }

        return $numbers;
    }

    /**
     * The number the modal opens on: the one of the conversation while it has a template,
     * otherwise the first with one.
     */
    public function defaultTemplateNumberId(bool $others = false): ?int
    {
        $numbers = $this->templateNumbers($others);
        $own = $this->conversation?->sendingNumber()?->id;

        return $own !== null && isset($numbers[$own]) ? $own : array_key_first($numbers);
    }

    /**
     * What the attendant reads before sending by a number that is not the one of the conversation.
     */
    public function numberSwitchWarning(?int $numberId = null): ?string
    {
        $numberId ??= $this->defaultTemplateNumberId();
        $number = $this->templates->firstWhere('whatsapp_number_id', $numberId)?->number;

        if ($number === null || $number->id === $this->conversation?->sendingNumber()?->id) {
            return null;
        }

        return "A conversa passa a acontecer pelo número {$number->label} ({$number->formattedPhone()}). O cliente vai receber a mensagem de um número diferente do que ele usou.";
    }

    public function sendTemplateAction(): Action
    {
        return $this->templateAction('sendTemplate', others: false)
            ->label('Enviar retomada')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->size(Size::Small)
            ->modalHeading('Mensagem de retomada')
            ->modalDescription('O cliente recebe o texto escolhido. Quando ele responder, a conversa volta ao texto livre.');
    }

    /**
     * With the window open the field of free text is all the conversation shows; this is the way
     * to answer by another number anyway (the one of the conversation may be unable to send): a
     * template of one of the other numbers, which moves the conversation to it.
     */
    public function sendTemplateByOtherNumberAction(): Action
    {
        return $this->templateAction('sendTemplateByOtherNumber', others: true)
            ->label('Responder por outro número')
            ->link()
            ->size(Size::ExtraSmall)
            ->visible(fn (): bool => $this->whatsappState === 'window_open' && $this->templateNumbers(others: true) !== [])
            ->modalHeading('Responder por outro número')
            ->modalDescription('O cliente recebe o texto escolhido pelo outro número, e a conversa passa a acontecer por ele.');
    }

    /**
     * The active numbers the conversation can move to, all but the one it goes out by, with the
     * 24 hour window of each. One that can reach the contact neither by free text nor by a
     * re-engagement message is listed but cannot be picked (the rule of `SwitchConversationNumber::canTalkBy`).
     * Two queries whatever the number count; only built when the switch modal needs it.
     *
     * @return array<int, array{label: string, description: string, enabled: bool, window_open: bool}>
     */
    #[Computed]
    public function switchableNumbers(): array
    {
        $conversation = $this->conversation;
        $own = $conversation?->sendingNumber()?->id;

        if ($conversation === null || $own === null) {
            return [];
        }

        $active = WhatsappNumber::query()->where('is_active', true)->whereKeyNot($own)->get()
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE);

        if ($active->isEmpty()) {
            return [];
        }

        $lastInbound = $conversation->lastInboundAtByNumber();
        $withTemplate = WhatsappTemplate::query()->where('is_active', true)->whereIn('whatsapp_number_id', $active->modelKeys())
            ->distinct()->pluck('whatsapp_number_id')->all();
        $numbers = [];

        foreach ($active as $number) {
            $windowEndsAt = ($lastInbound[$number->id] ?? null)?->addHours(Conversation::WHATSAPP_WINDOW_HOURS);
            $windowOpen = $windowEndsAt !== null && $windowEndsAt->isFuture();
            $enabled = $windowOpen || in_array($number->id, $withTemplate, true);

            $numbers[$number->id] = [
                'label' => "{$number->label} · {$number->formattedPhone()}",
                'description' => match (true) {
                    $windowOpen => 'Janela aberta até '.LocalTime::format($windowEndsAt, 'd/m H:i'),
                    $enabled => 'Fora da janela: envie uma mensagem de retomada depois de trocar',
                    default => 'Fora da janela e sem mensagem de retomada cadastrada',
                },
                'enabled' => $enabled,
                'window_open' => $windowOpen,
            ];
        }

        return $numbers;
    }

    /**
     * Whether the conversation has another active number to move to; one cheap query, for the
     * link shown on every render.
     */
    #[Computed]
    public function hasOtherNumber(): bool
    {
        $own = $this->conversation?->sendingNumber()?->id;

        return $own !== null && WhatsappNumber::query()->where('is_active', true)->whereKeyNot($own)->exists();
    }

    /**
     * The team moves the conversation to another of the company numbers, for instance back to
     * the one that can send after the client wrote by one that cannot.
     */
    public function switchNumberAction(): Action
    {
        return Action::make('switchNumber')
            ->label('Trocar número')
            ->link()
            ->size(Size::ExtraSmall)
            ->visible(fn (): bool => in_array($this->whatsappState, ['window_open', 'window_closed'], true) && $this->hasOtherNumber)
            ->modalHeading('Trocar o número da conversa')
            ->modalDescription('As próximas mensagens da equipe saem pelo número escolhido. Se o cliente escrever por outro número, a conversa passa para ele.')
            ->modalSubmitActionLabel('Trocar')
            ->schema([
                Radio::make('whatsapp_number_id')
                    ->label('Número')
                    ->options(fn (): array => array_map(fn (array $number): string => $number['label'], $this->switchableNumbers))
                    ->descriptions(fn (): array => array_map(fn (array $number): string => $number['description'], $this->switchableNumbers))
                    ->disableOptionWhen(fn (string $value): bool => ! ($this->switchableNumbers[(int) $value]['enabled'] ?? false))
                    ->default(fn (): ?int => $this->defaultSwitchNumberId())
                    ->required(),
            ])
            ->action(function (array $data): void {
                // Not filtered by `is_active`: a number deactivated meanwhile is refused by the Action, with its notice.
                $number = WhatsappNumber::query()->findOrFail((int) ($data['whatsapp_number_id'] ?? 0));

                $this->perform(
                    fn (Conversation $conversation, User $user) => app(SwitchConversationNumber::class)->handle($conversation, $user, $number),
                    "Conversa passada para o número {$number->label}",
                );
            });
    }

    /**
     * The number the switch opens on: the first with its window open, otherwise the first that can be picked.
     */
    private function defaultSwitchNumberId(): ?int
    {
        $numbers = $this->switchableNumbers;

        foreach ($numbers as $id => $number) {
            if ($number['window_open']) {
                return $id;
            }
        }

        foreach ($numbers as $id => $number) {
            if ($number['enabled']) {
                return $id;
            }
        }

        return null;
    }

    /**
     * The modal that sends a template. `$others` leaves the number of the conversation out of
     * the choice and sends even with the window open.
     */
    private function templateAction(string $name, bool $others): Action
    {
        return Action::make($name)
            ->modalSubmitActionLabel('Enviar')
            ->schema([
                // Only with a choice to make: with a single number the modal is the one it always was.
                ToggleButtons::make('whatsapp_number_id')
                    ->label('Enviar pelo número')
                    ->options(fn (): array => $this->templateNumbers($others))
                    ->inline()
                    ->default(fn (): ?int => $this->defaultTemplateNumberId($others))
                    ->visible(fn (): bool => count($this->templateNumbers($others)) > 1)
                    ->live()
                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                        $category = $this->defaultTemplateCategory((int) $state);
                        $set('category', $category);
                        $set('template_id', array_key_first($this->templateTexts($category, (int) $state)));
                    })
                    ->required(),
                Callout::make('A conversa muda de número')
                    ->key('number_switch_warning')
                    ->description(fn (Get $get): ?string => $this->numberSwitchWarning($this->pickedTemplateNumberId($get('whatsapp_number_id'), $others)))
                    ->warning()
                    ->visible(fn (Get $get): bool => $this->numberSwitchWarning($this->pickedTemplateNumberId($get('whatsapp_number_id'), $others)) !== null),
                // Two tabs by price: utility opens first, marketing carries the cost warning.
                ToggleButtons::make('category')
                    ->hiddenLabel()
                    ->options(WhatsappTemplateCategory::options())
                    ->colors([WhatsappTemplateCategory::Marketing->value => 'warning'])
                    ->inline()
                    ->grouped()
                    ->default(fn (): string => $this->defaultTemplateCategory($this->defaultTemplateNumberId($others)))
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set, ?string $state) => $set('template_id', array_key_first($this->templateTexts((string) $state, $this->pickedTemplateNumberId($get('whatsapp_number_id'), $others)))))
                    ->required(),
                Callout::make('Marketing custa mais')
                    ->description(fn (): string => self::marketingCostWarning())
                    ->warning()
                    ->visible(fn (Get $get): bool => $get('category') === WhatsappTemplateCategory::Marketing->value),
                Radio::make('template_id')
                    ->label('Mensagem')
                    ->options(fn (Get $get): array => $this->templateTexts((string) $get('category'), $this->pickedTemplateNumberId($get('whatsapp_number_id'), $others)))
                    ->default(fn (): ?int => array_key_first($this->templateTexts($this->defaultTemplateCategory($this->defaultTemplateNumberId($others)), $this->defaultTemplateNumberId($others))))
                    ->visible(fn (Get $get): bool => $this->templateTexts((string) $get('category'), $this->pickedTemplateNumberId($get('whatsapp_number_id'), $others)) !== [])
                    ->required(),
                Text::make(fn (Get $get): string => 'Nenhum modelo de '.(WhatsappTemplateCategory::tryFrom((string) $get('category'))?->label() ?? 'mensagem').' cadastrado para este número.')
                    ->visible(fn (Get $get): bool => $this->templateTexts((string) $get('category'), $this->pickedTemplateNumberId($get('whatsapp_number_id'), $others)) === []),
            ])
            ->action(function (array $data) use ($others): void {
                // The modal may have been open for a while: a client who wrote meanwhile is answered
                // in free text, and sending by another number now would close the window he just opened.
                if (! $others && $this->whatsappState === 'window_open') {
                    Notification::make()->warning()->title('O cliente acabou de escrever: responda em texto livre')->send();

                    return;
                }

                $numberId = $this->pickedTemplateNumberId($data['whatsapp_number_id'] ?? null, $others);
                $template = $this->templates->first(fn (WhatsappTemplate $template): bool => $template->id === (int) ($data['template_id'] ?? 0)
                    && $template->whatsapp_number_id === $numberId);

                if ($template === null) {
                    Notification::make()->danger()->title('Escolha uma mensagem de retomada')->send();

                    return;
                }

                $this->perform(fn (Conversation $conversation, User $user) => app(SendTemplateMessage::class)->handle($conversation, $user, $template));
            });
    }

    /**
     * The number picked in the modal; the field is hidden with a single number, and then it is
     * the one the modal opens on.
     */
    private function pickedTemplateNumberId(mixed $state, bool $others = false): ?int
    {
        return is_numeric($state) ? (int) $state : $this->defaultTemplateNumberId($others);
    }

    /**
     * The tab the modal opens on: utility, the cheap one, unless the number only has marketing templates.
     */
    public function defaultTemplateCategory(?int $numberId = null): string
    {
        $numberId ??= $this->defaultTemplateNumberId();
        $ofNumber = $this->templates->where('whatsapp_number_id', $numberId);
        $hasUtility = $ofNumber->contains(fn (WhatsappTemplate $template): bool => $template->category === WhatsappTemplateCategory::Utility);

        return ($hasUtility || $ofNumber->isEmpty() ? WhatsappTemplateCategory::Utility : WhatsappTemplateCategory::Marketing)->value;
    }

    /**
     * Templates of one category and number, as the text this contact would receive from who is
     * sending. Without a number, the one the modal opens on.
     *
     * @return array<int, string> template id => text
     */
    public function templateTexts(string $category, ?int $numberId = null): array
    {
        $numberId ??= $this->defaultTemplateNumberId();
        $contact = $this->conversation?->contact;
        $texts = [];

        foreach ($this->templates as $template) {
            if ($template->category->value === $category && $template->whatsapp_number_id === $numberId) {
                $texts[$template->id] = $contact === null ? $template->body : $template->renderFor($contact, $this->currentUser());
            }
        }

        return $texts;
    }

    public static function marketingCostWarning(): string
    {
        $factor = (int) config('services.whatsapp.marketing_cost_factor');
        $cost = $factor > 1 ? "cerca de {$factor} vezes mais" : 'bem mais';

        return "Mensagens de Marketing costumam custar {$cost} que as de Utilidade. Use só quando for mesmo um primeiro contato ou uma oferta.";
    }

    #[Computed]
    public function conversation(): ?Conversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        return Conversation::query()->with(['contact', 'stage', 'assignee', 'closingReason', 'closedBy', 'whatsappNumber'])->find($this->conversationId);
    }

    /**
     * Who closed the conversation, why and when, for closed conversations.
     */
    /**
     * Since when the lead waits for the Bela that did not answer: the time today, the day and time before.
     */
    #[Computed]
    public function aiReplyFailedSince(): ?string
    {
        $conversation = $this->conversation;

        if ($conversation === null || ! $conversation->hasAiReplyFailure()) {
            return null;
        }

        $since = LocalTime::of($conversation->awaiting_reply_since ?? $conversation->ai_reply_failed_at);

        return $since->format($since->isSameDay(LocalTime::now()) ? 'H\\hi' : 'd/m \\à\\s H\\hi');
    }

    #[Computed]
    public function closureLine(): ?string
    {
        $conversation = $this->conversation;

        if ($conversation === null || $conversation->closed_at === null) {
            return null;
        }

        $closer = $conversation->wasClosedByAi()
            ? 'Fechada pela '.config('services.n8n.ai_name')
            : 'Fechada por '.($conversation->closedBy->name ?? 'usuário removido');

        return collect([$closer, $conversation->closingReason?->name, LocalTime::of($conversation->closed_at)->format('d/m H:i')])
            ->filter()
            ->implode(' · ');
    }

    /**
     * What the AI knew about the contact when the conversation opened.
     */
    #[Computed]
    public function contactContextLine(): ?string
    {
        $context = $this->conversation?->contact_context;

        if (! is_array($context) || ($context['lookup'] ?? null) === 'unconfigured') {
            return null;
        }

        if (($context['lookup'] ?? null) === 'unavailable') {
            return 'LaraTransfer indisponível';
        }

        $client = $context['client'] ?? null;

        if (($context['kind'] ?? null) === 'client' && is_array($client)) {
            $line = 'Cliente do LaraTransfer · '.(int) ($client['transfers_count'] ?? 0).' transfers';
            $latest = is_array($client['transfers'] ?? null) ? ($client['transfers'][0] ?? null) : null;

            if (is_array($latest)) {
                $line .= ' · último em '.CarbonImmutable::parse((string) $latest['date'])->format('d/m')
                    .': '.$latest['origin'].' → '.$latest['destination'];
            }

            return $line;
        }

        if (($context['kind'] ?? null) === 'returning') {
            $previous = (int) ($context['previous_conversations'] ?? 0);

            return $previous === 1 ? 'Já conversou 1 vez' : "Já conversou {$previous} vezes";
        }

        return 'Lead novo';
    }

    /**
     * @return Collection<int, Message>
     */
    #[Computed]
    public function messages(): Collection
    {
        $conversation = $this->conversation;

        if ($conversation === null) {
            return new Collection;
        }

        return $conversation->messages()
            ->with('replyTo')
            ->latest('id')
            ->limit($this->messageLimit)
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * Which bubbles start and end a run of the same author, so the name shows once per run.
     *
     * @return array<int, array{first: bool, last: bool}>
     */
    #[Computed]
    public function messageGroups(): array
    {
        return MessageGroups::of($this->messages);
    }

    #[Computed]
    public function hasOlderMessages(): bool
    {
        return ($this->conversation?->messages()->count() ?? 0) > $this->messageLimit;
    }

    public function toggleHistory(): void
    {
        $this->historyOpen = ! $this->historyOpen;

        if ($this->historyOpen) {
            $this->profileOpen = false;
        }
    }

    public function toggleProfile(): void
    {
        $this->profileOpen = ! $this->profileOpen && $this->profileDot !== false;

        if ($this->profileOpen) {
            $this->historyOpen = false;
        }
    }

    /** Closing never reopens: Esc and the close button may both arrive. */
    public function closeProfile(): void
    {
        $this->profileOpen = false;
    }

    /** The panel saved something: the header redraws its name and the profile dot. */
    #[On('contact-profile-saved')]
    public function onContactProfileSaved(): void
    {
        $this->forgetComputed();
    }

    /**
     * The dot of the profile button: `alert` (an email alert still waiting or a possible duplicate by phone, wins), `missing` (no usable email
     * and the client did not refuse offers) or null. False when the contact has no profile here at all
     * (simulation or trashed contact), which also hides the button.
     */
    #[Computed]
    public function profileDot(): string|false|null
    {
        $contact = $this->conversation?->contact;

        if ($contact === null || $contact->is_simulation || $contact->trashed()) {
            return false;
        }

        $alert = ContactEmail::query()
            ->where('contact_id', $contact->id)
            ->whereNotNull('alert')
            ->whereNull('reviewed_at')
            ->whereNull('removed_at')
            ->exists();

        if ($alert || ContactDuplicates::existsByPhone($contact)) {
            return 'alert';
        }

        return $contact->marketing_consent !== MarketingConsent::Refused && ! $contact->hasActiveEmail() ? 'missing' : null;
    }

    public function expandPrevious(int $conversationId): void
    {
        $allowed = $this->previousConversations->pluck('id')->all();

        if (! in_array($conversationId, $allowed, true) || in_array($conversationId, $this->expandedPreviousIds, true)) {
            return;
        }

        $this->expandedPreviousIds[] = $conversationId;
        unset($this->previousMessages);
    }

    public function loadOlderPrevious(int $conversationId): void
    {
        if (! in_array($conversationId, $this->shownPreviousIds(), true)) {
            return;
        }

        $this->previousMessageLimits[$conversationId] = $this->previousMessageLimit($conversationId) + self::HISTORY_MESSAGES_PAGE;
        unset($this->previousMessages);
    }

    public function previousHasOlder(int $conversationId): bool
    {
        return in_array($conversationId, $this->shownPreviousIds(), true)
            && Message::query()->where('conversation_id', $conversationId)->count() > $this->previousMessageLimit($conversationId);
    }

    public function loadMorePrevious(): void
    {
        if (! $this->hasMorePrevious) {
            return;
        }

        $this->previousLimit += self::HISTORY_PAGE;
        unset($this->previousConversations, $this->hasMorePrevious, $this->previousMessages);
    }

    #[Computed]
    public function previousCount(): int
    {
        $conversation = $this->conversation;

        return $conversation === null ? 0 : Conversation::previousOf($conversation)->count();
    }

    /**
     * @return Collection<int, Conversation>
     */
    #[Computed]
    public function previousConversations(): Collection
    {
        $conversation = $this->conversation;

        if ($conversation === null) {
            return new Collection;
        }

        return Conversation::previousOf($conversation)
            ->with(['closingReason', 'closedBy', 'stage', 'assignee'])
            ->limit($this->previousLimit)
            ->get();
    }

    #[Computed]
    public function hasMorePrevious(): bool
    {
        return $this->previousCount > $this->previousLimit;
    }

    /**
     * Messages of the previous conversations shown in full (the most recent one and the expanded
     * ones): the latest of each, oldest first. Older ones come with `loadOlderPrevious`.
     *
     * @return array<int, Collection<int, Message>>
     */
    #[Computed]
    public function previousMessages(): array
    {
        $messages = [];

        foreach ($this->shownPreviousIds() as $conversationId) {
            $messages[$conversationId] = Message::query()
                ->where('conversation_id', $conversationId)
                ->with('replyTo')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($this->previousMessageLimit($conversationId))
                ->get()
                ->reverse()
                ->values();
        }

        return $messages;
    }

    /**
     * @return list<int>
     */
    private function shownPreviousIds(): array
    {
        $shown = [];

        foreach ($this->previousConversations as $position => $previous) {
            if ($position < self::HISTORY_FULL || in_array($previous->id, $this->expandedPreviousIds, true)) {
                $shown[] = $previous->id;
            }
        }

        return $shown;
    }

    private function previousMessageLimit(int $conversationId): int
    {
        return $this->previousMessageLimits[$conversationId] ?? self::HISTORY_MESSAGES_PAGE;
    }

    public function takeOverAction(): Action
    {
        return Action::make('takeOver')
            ->label('Iniciar atendimento')
            ->icon(Heroicon::OutlinedUserPlus)
            ->visible(fn (): bool => $this->conversation !== null && $this->conversation->isOpen() && $this->conversation->isHandledByAi())
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(TakeOverFromAi::class)->handle($conversation, $user),
                'Atendimento iniciado',
            ));
    }

    /**
     * "Fazer a Bela responder": asks the n8n for a new reply while the lead waits for the Bela inside the window.
     */
    public function requestAiReplyAction(): Action
    {
        $aiName = (string) config('services.n8n.ai_name');

        return Action::make('requestAiReply')
            ->label("Fazer a {$aiName} responder")
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (): bool => $this->canRequestAiReply())
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(RequestAiReply::class)->handle($conversation, $user),
                "A {$aiName} foi chamada",
            ));
    }

    private function canRequestAiReply(): bool
    {
        $conversation = $this->conversation;

        return $conversation !== null
            && $conversation->isOpen()
            && $conversation->isHandledByAi()
            && $conversation->awaiting_reply_since !== null
            && $conversation->whatsappWindowOpen()
            && app(N8nClient::class)->isConfigured()
            && $this->currentUser()->can('requestAiReply', $conversation);
    }

    public function acceptAction(): Action
    {
        return Action::make('accept')
            ->label('Aceitar')
            ->icon(Heroicon::OutlinedCheck)
            ->visible(fn (): bool => $this->conversation?->isPending() ?? false)
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(AcceptConversation::class)->handle($conversation, $user),
                'Conversa aceita',
            ));
    }

    public function returnToPendingAction(): Action
    {
        return Action::make('returnToPending')
            ->label('Retornar')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (): bool => $this->isActiveWithAttendant())
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(ReturnConversation::class)->handle($conversation, $user),
                'Conversa devolvida para Pendentes',
            ));
    }

    public function transferAction(): Action
    {
        return Action::make('transfer')
            ->label('Transferir')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(fn (): bool => $this->conversation?->isWritable() ?? false)
            ->modalHeading('Transferir conversa')
            ->modalSubmitActionLabel('Transferir')
            ->schema([
                Select::make('stage_id')
                    ->label('Etapa')
                    ->placeholder('Manter a etapa')
                    ->options(fn (): array => $this->transferStageOptions())
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('user_id', null)),
                Select::make('user_id')
                    ->label('Atendente')
                    ->placeholder(fn (Get $get): string => $this->transferUserPlaceholder(filled($get('stage_id')) ? (int) $get('stage_id') : null))
                    ->options(fn (Get $get): array => $this->transferUserOptions(filled($get('stage_id')) ? (int) $get('stage_id') : null))
                    ->searchable(),
                Textarea::make('note')
                    ->label('Nota (opcional)')
                    ->rows(3)
                    ->maxLength(2000)
                    ->helperText('Aparece na conversa, em azul, só para a equipe.'),
            ])
            ->action(function (array $data): void {
                $stage = filled($data['stage_id'] ?? null) ? Stage::query()->find((int) $data['stage_id']) : null;
                $target = filled($data['user_id'] ?? null) ? User::query()->find((int) $data['user_id']) : null;
                $note = filled($data['note'] ?? null) ? (string) $data['note'] : null;

                $this->perform(
                    fn (Conversation $conversation) => app(TransferConversation::class)->handle($conversation, $this->currentUser(), $target, $stage, $note),
                    'Conversa transferida',
                );
            });
    }

    /**
     * Active stages a person can hand the conversation to (never the AI's, never the current one).
     *
     * @return array<int, string>
     */
    public function transferStageOptions(): array
    {
        return Stage::query()
            ->active()
            ->humanHandled()
            ->ordered()
            ->when($this->conversation?->stage_id, fn ($query, int $currentId) => $query->whereKeyNot($currentId))
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * With a stage chosen and no attendant, the conversation ends with nobody (Pendentes of the new stage).
     */
    public function transferUserPlaceholder(?int $stageId): string
    {
        return $stageId === null ? 'Manter o atendente' : 'Sem responsável (vai para Pendentes)';
    }

    /**
     * People the conversation can go to: the chosen stage's team (the current assignee included, since
     * moving the stage and staying with them is valid), everybody when that stage has nobody linked,
     * and everybody but the current assignee when no stage is chosen.
     *
     * @return array<int, string>
     */
    public function transferUserOptions(?int $stageId): array
    {
        $linked = $stageId !== null
            ? Stage::query()->find($stageId)?->users()->orderBy('name')->pluck('users.name', 'users.id')->all()
            : null;

        if ($linked !== null && $linked !== []) {
            return $linked;
        }

        return User::query()
            ->when($stageId === null && $this->conversation?->assigned_user_id !== null, fn ($query) => $query->whereKeyNot($this->conversation?->assigned_user_id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * The one action the phone header shows as a labelled button: what the conversation most likely needs now.
     */
    public function primaryActionName(): ?string
    {
        if ($this->conversation === null) {
            return null;
        }

        foreach (self::PRIMARY_ACTIONS as $name) {
            if ($this->headerAction($name)?->isVisible()) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Every other visible header action, for the phone header's "more" menu.
     *
     * @return list<Action>
     */
    public function secondaryActions(): array
    {
        $primary = $this->primaryActionName();
        $actions = [];

        foreach (self::HEADER_ACTIONS as $name) {
            $action = $name === $primary ? null : $this->headerAction($name);

            if ($action?->isVisible()) {
                $actions[] = $action;
            }
        }

        return $actions;
    }

    /**
     * The mounted Filament action behind a "fooAction" method name.
     */
    private function headerAction(string $methodName): ?Action
    {
        return $this->getAction(substr($methodName, 0, -strlen('Action')));
    }

    public function moveStageAction(): Action
    {
        return Action::make('moveStage')
            ->label('Mover de etapa')
            ->icon(Heroicon::OutlinedArrowsUpDown)
            ->color('gray')
            ->visible(fn (): bool => $this->conversation?->isOpen() ?? false)
            ->modalHeading('Mover de etapa')
            ->modalSubmitActionLabel('Mover')
            ->schema([
                Select::make('stage_id')
                    ->label('Etapa')
                    ->placeholder('Escolha a etapa')
                    ->options(fn (): array => $this->moveStageOptions())
                    ->required(),
            ])
            ->action(function (array $data): void {
                $stage = Stage::query()->active()->findOrFail((int) $data['stage_id']);

                if (! ($this->conversation?->isOpen() ?? false)) {
                    Notification::make()->danger()->title('Esta conversa já foi fechada')->send();
                    $this->forgetComputed();

                    return;
                }

                $this->perform(
                    fn (Conversation $conversation) => app(MoveConversation::class)->handle($conversation, $stage, 0),
                    "Conversa movida para {$stage->name}",
                );
            });
    }

    /**
     * Active stages the conversation can go to, in board order, without the one it is in.
     *
     * @return array<int, string>
     */
    public function moveStageOptions(): array
    {
        return Stage::query()
            ->active()
            ->ordered()
            ->when($this->conversation?->stage_id, fn ($query, int $currentId) => $query->whereKeyNot($currentId))
            ->pluck('name', 'id')
            ->all();
    }

    public function closeAction(): Action
    {
        return Action::make('close')
            ->label('Fechar')
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->modalHeading('Fechar conversa')
            ->modalSubmitActionLabel('Fechar conversa')
            ->visible(fn (): bool => $this->isActiveWithAttendant())
            ->fillForm(function (): array {
                $conversation = $this->conversation;
                $suggestion = $conversation === null ? null : app(SuggestConversationSummary::class)->handle($conversation);
                $this->summarySuggestionFailed = $suggestion === null;

                return ['summary' => $suggestion ?? ''];
            })
            ->schema([
                Select::make('closing_reason_id')
                    ->label('Motivo')
                    ->options(fn (): array => ClosingReason::query()->active()->ordered()->pluck('name', 'id')->all())
                    ->required(),
                Textarea::make('summary')
                    ->label('Resumo do atendimento')
                    ->rows(6)
                    ->required()
                    ->maxLength(CloseConversation::SUMMARY_MAX)
                    ->helperText(fn (): string => $this->summarySuggestionFailed
                        ? 'Não foi possível gerar a sugestão; escreva o resumo.'
                        : 'Sugestão gerada pela IA. Revise e edite antes de fechar.'),
            ])
            ->action(function (array $data): void {
                $reason = ClosingReason::query()->findOrFail((int) $data['closing_reason_id']);
                $summary = (string) $data['summary'];

                $this->perform(
                    fn (Conversation $conversation, User $user) => app(CloseConversation::class)->handle($conversation, $user, $reason, $summary),
                    'Conversa fechada',
                );
            });
    }

    public function reopenAction(): Action
    {
        return Action::make('reopen')
            ->label('Reabrir')
            ->icon(Heroicon::OutlinedLockOpen)
            ->visible(fn (): bool => $this->conversation !== null && ! $this->conversation->isOpen())
            ->action(function (): void {
                $conversation = $this->conversation;

                if ($conversation === null) {
                    return;
                }

                try {
                    $new = app(ReopenConversation::class)->handle($conversation, $this->currentUser());
                } catch (ConversationActionNotAllowed $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    $open = Conversation::query()->open()->where('contact_id', $conversation->contact_id)->first();

                    if ($open !== null) {
                        $this->dispatch('conversation-selected', conversationId: $open->id);
                    }

                    return;
                }

                Notification::make()->success()->title('Novo atendimento aberto')->send();
                $this->dispatch('conversation-updated');
                $this->dispatch('conversation-selected', conversationId: $new->id);
            });
    }

    public function render(): View
    {
        return view('livewire.chat.conversation-thread');
    }

    /**
     * Run a domain operation on the open conversation, turning domain errors into notifications.
     *
     * @param  Closure(Conversation, User): mixed  $operation
     */
    private function perform(Closure $operation, ?string $successTitle = null): bool
    {
        $conversation = $this->conversation;

        if ($conversation === null) {
            return false;
        }

        try {
            $operation($conversation, $this->currentUser());
        } catch (ConversationActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $this->forgetComputed();

            return false;
        }

        $this->forgetComputed();
        $this->dispatch('conversation-updated');

        if ($successTitle !== null) {
            Notification::make()->success()->title($successTitle)->send();
        }

        return true;
    }

    private function isActiveWithAttendant(): bool
    {
        $conversation = $this->conversation;

        return $conversation !== null
            && $conversation->isWritable()
            && $conversation->assigned_user_id !== null;
    }

    private function markAsRead(): void
    {
        $conversation = $this->conversation;

        if ($conversation !== null) {
            app(MarkConversationAsRead::class)->handle($conversation);
            app(MarkAiClosureReviewed::class)->handle($conversation);
        }
    }

    private function forgetComputed(): void
    {
        unset($this->conversation, $this->whatsappState, $this->switchableNumbers, $this->hasOtherNumber, $this->canAttach, $this->canNote, $this->templates, $this->closureLine, $this->contactContextLine, $this->messages, $this->hasOlderMessages, $this->previousConversations, $this->hasMorePrevious, $this->previousCount, $this->previousMessages, $this->profileDot);
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
