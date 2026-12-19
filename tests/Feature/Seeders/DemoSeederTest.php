<?php

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\AiKnowledge;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;

it('uses the initial users instead of creating its own', function () {
    $this->seed(DemoSeeder::class);

    $roles = fn (string $email): array => User::query()->where('email', $email)->firstOrFail()
        ->getRoleNames()->sort()->values()->all();

    expect(User::query()->count())->toBe(5)
        ->and($roles('aliah@seutransfer.com.br'))->toBe(['atendente'])
        ->and($roles('ingrid@seutransfer.com.br'))->toBe(['atendente'])
        ->and($roles('felipe@seutransfer.com.br'))->toBe(['gerente'])
        ->and($roles('mecenas@seutransfer.com.br'))->toBe(['administrador'])
        ->and($roles('claudio@penseon.com.br'))->toBe(['super_admin']);
});

it('spreads open conversations across the stages, with closed history behind some of them', function () {
    $this->seed(DemoSeeder::class);

    $openByStage = fn (string $stage): int => Conversation::query()->open()->whereHas('stage', fn ($q) => $q->where('name', $stage))->count();

    expect($openByStage('SDR'))->toBe(6)
        ->and($openByStage('ATENDIMENTO'))->toBe(8)
        ->and($openByStage('LOGISTICA'))->toBe(6)
        ->and($openByStage('POS-VENDA'))->toBe(5)
        ->and(Conversation::query()->closed()->count())->toBe(19)
        ->and(Conversation::query()->closed()->where(fn ($q) => $q->whereNull('closing_reason_id')->orWhereNull('summary'))->count())->toBe(0)
        ->and(Conversation::query()->pending()->count())->toBe(3)
        ->and(Contact::query()->count())->toBe(30);
});

it('marks some open conversations as returning contacts', function () {
    $this->seed(DemoSeeder::class);

    $returning = Conversation::query()->open()->withCount('contactConversations')->get()
        ->filter(fn (Conversation $conversation): bool => $conversation->isReturning());

    expect($returning)->toHaveCount(8)
        ->and($returning->pluck('stage.name')->unique()->sort()->values()->all())->toBe(['ATENDIMENTO', 'LOGISTICA', 'POS-VENDA', 'SDR']);
});

it('chains three closed conversations before the open one of the returning contact', function () {
    $this->seed(DemoSeeder::class);

    $contact = Contact::query()->where('phone', '+5511990000001')->firstOrFail();
    $open = $contact->conversations()->whereNull('closed_at')->firstOrFail();

    expect(Conversation::previousOf($open)->count())->toBe(3)
        ->and(Conversation::previousOf($open)->get()->every(fn (Conversation $c): bool => ! $c->isOpen() && $c->summary !== null))->toBeTrue();
});

it('builds a long history with ai, notes, events and agent messages', function () {
    $this->seed(DemoSeeder::class);

    $f1 = Contact::query()->where('phone', '+5511990000001')->firstOrFail()->conversations()->whereNull('closed_at')->firstOrFail();

    expect($f1->messages()->count())->toBeGreaterThan(50)
        ->and($f1->messages()->where('type', MessageType::Ai)->exists())->toBeTrue()
        ->and($f1->messages()->where('type', MessageType::Note)->exists())->toBeTrue()
        ->and($f1->messages()->where('type', MessageType::Event)->exists())->toBeTrue()
        ->and($f1->messages()->where('type', MessageType::Outbound)->exists())->toBeTrue()
        ->and($f1->messages()->min('created_at'))->not->toBe($f1->messages()->max('created_at'));
});

it('is idempotent', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Conversation::query()->count())->toBe(44)
        ->and(User::query()->where('email', 'like', '%@seutransfer.com.br')->count())->toBe(4);
});

it('does not run from the database seeder outside the local environment', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(0);
});

it('runs from the database seeder in the local environment', function () {
    app()->detectEnvironment(fn (): string => 'local');

    $this->seed(DatabaseSeeder::class);

    expect(Conversation::query()->count())->toBe(44);
});

it('keeps demo messages in chronological order within the last weeks', function () {
    $this->seed(DemoSeeder::class);

    foreach (Conversation::query()->get() as $conversation) {
        $dates = $conversation->messages()->orderBy('id')->pluck('created_at')->all();

        expect($dates)->toBe(collect($dates)->sort()->values()->all())
            ->and($conversation->last_message_at?->greaterThanOrEqualTo($conversation->opened_at))->toBeTrue()
            ->and($conversation->isOpen() ? $conversation->opened_at->greaterThanOrEqualTo(now()->subDays(15)) : true)->toBeTrue();
    }
});

it('seeds a transcribed audio and an image waiting for download in an sdr conversation', function () {
    $this->seed(DemoSeeder::class);

    $audio = Message::query()->where('kind', MessageKind::Audio)->firstOrFail();
    $image = Message::query()->where('kind', MessageKind::Image)->firstOrFail();

    expect($audio->conversation->stage->name)->toBe('SDR')
        ->and($audio->conversation->isOpen())->toBeTrue()
        ->and($audio->media_path)->toBeNull()
        ->and($audio->transcriptionStatus())->toBe(Message::TRANSCRIPTION_DONE)
        ->and($audio->body)->not->toBe('Transcrevendo…')
        ->and($image->conversation_id)->toBe($audio->conversation_id)
        ->and($image->media_path)->toBeNull()
        ->and($image->meta['caption'])->not->toBeNull()
        ->and(Message::query()->whereNotNull('wamid')->count())->toBe(2);
});

it('seeds three example quick messages once', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(QuickMessage::query()->orderBy('title')->pluck('title')->all())
        ->toBe(['Boas-vindas', 'Formas de pagamento', 'Pedido de dados da viagem'])
        ->and(QuickMessage::query()->where('is_active', true)->count())->toBe(3);
});

it('seeds two examples of what the team teaches the AI, once and in force', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(AiKnowledge::query()->orderBy('title')->pluck('title')->all())->toBe(['Primavera Sound', 'Temporada de cruzeiros'])
        ->and(AiKnowledge::inForce()->count())->toBe(2)
        ->and(AiKnowledge::query()->where('title', 'Temporada de cruzeiros')->firstOrFail()->content)->toContain('Porto de Santos');
});
