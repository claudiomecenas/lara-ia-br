<?php

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Filament\Pages\Atendimento;
use App\Filament\Pages\Chat;
use App\Models\AiKnowledge;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;

it('creates the example administrator and the example attendants with the system roles', function () {
    $this->seed(DemoSeeder::class);

    $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
    $attendants = User::role(UserRole::Attendant->value)->get();

    expect(User::query()->count())->toBe(4)
        ->and($admin->getRoleNames()->all())->toBe([UserRole::SuperAdmin->value])
        ->and(Hash::check('password', $admin->password))->toBeTrue()
        ->and(User::role(UserRole::SuperAdmin->value)->count())->toBe(1)
        ->and($attendants->count())->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(3)
        ->and($attendants->every(fn (User $user): bool => $user->getRoleNames()->all() === [UserRole::Attendant->value]))->toBeTrue()
        ->and(User::query()->get()->every(fn (User $user): bool => str_ends_with($user->email, '@example.com')))->toBeTrue()
        ->and(User::query()->get()->every(fn (User $user): bool => Hash::check('password', $user->password)))->toBeTrue();
});

it('spreads the conversations that have an owner across at least two attendants', function () {
    $this->seed(DemoSeeder::class);

    $attendantIds = User::role(UserRole::Attendant->value)->pluck('id')->all();
    $owners = Conversation::query()->whereNotNull('assigned_user_id')->distinct()->pluck('assigned_user_id')->all();
    $openOwners = Conversation::query()->open()->whereNotNull('assigned_user_id')->distinct()->pluck('assigned_user_id')->all();

    expect(count($owners))->toBeGreaterThanOrEqual(2)
        ->and(count($openOwners))->toBeGreaterThanOrEqual(2)
        ->and(array_diff($owners, $attendantIds))->toBe([]);
});

it('lets the example administrator open the panel, the board, the chat and the marketing audience', function () {
    $this->seed(DemoSeeder::class);

    $this->actingAs(User::query()->where('email', 'admin@example.com')->firstOrFail());

    $this->followingRedirects()->get('/admin')->assertOk();
    $this->get(Atendimento::getUrl())->assertOk();
    $this->get(Chat::getUrl())->assertOk();
    $this->get('/admin/marketing/publico')->assertOk();
});

it('writes the name of the AI from the configuration, never a fixed one', function () {
    config(['services.n8n.ai_name' => 'Assistente Zeta']);

    $this->seed(DemoSeeder::class);

    expect(Message::query()->where('type', MessageType::Ai)->where('body', 'like', '%Aqui é Assistente Zeta,%')->exists())->toBeTrue()
        ->and(Message::query()->where('type', MessageType::Ai)->where('sender_name', '!=', 'Assistente Zeta')->exists())->toBeFalse();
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

    $long = Contact::query()->where('phone', '+5511990000001')->firstOrFail()->conversations()->whereNull('closed_at')->firstOrFail();

    expect($long->messages()->count())->toBeGreaterThan(50)
        ->and($long->messages()->where('type', MessageType::Ai)->exists())->toBeTrue()
        ->and($long->messages()->where('type', MessageType::Note)->exists())->toBeTrue()
        ->and($long->messages()->where('type', MessageType::Event)->exists())->toBeTrue()
        ->and($long->messages()->where('type', MessageType::Outbound)->exists())->toBeTrue()
        ->and($long->messages()->min('created_at'))->not->toBe($long->messages()->max('created_at'));
});

it('is idempotent', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Conversation::query()->count())->toBe(44)
        ->and(User::query()->count())->toBe(4)
        ->and(User::query()->where('email', 'admin@example.com')->count())->toBe(1)
        ->and(User::query()->where('email', 'admin@example.com')->firstOrFail()->getRoleNames()->all())->toBe([UserRole::SuperAdmin->value]);
});

it('does not run from the database seeder outside the local environment', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(0);
});

it('runs from the database seeder in the local environment', function () {
    app()->detectEnvironment(fn (): string => 'local');

    $this->seed(DatabaseSeeder::class);

    expect(Conversation::query()->count())->toBe(44)
        ->and(User::query()->where('email', 'admin@example.com')->exists())->toBeTrue();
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
        ->toBe(['Boas-vindas', 'Formas de pagamento', 'Pedido de medidas do ambiente'])
        ->and(QuickMessage::query()->where('is_active', true)->count())->toBe(3);
});

it('seeds two examples of what the team teaches the AI, once and in force', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(AiKnowledge::query()->orderBy('title')->pluck('title')->all())->toBe(['Campanha de cozinhas', 'Feira de decoração'])
        ->and(AiKnowledge::inForce()->count())->toBe(2)
        ->and(AiKnowledge::query()->where('title', 'Feira de decoração')->firstOrFail()->content)->toContain('pavilhão de exposições');
});
