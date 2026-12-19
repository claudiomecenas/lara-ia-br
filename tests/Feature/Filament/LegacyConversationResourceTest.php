<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Filament\Resources\LegacyConversations\LegacyConversationResource;
use App\Filament\Resources\LegacyConversations\Pages\ListLegacyConversations;
use App\Filament\Resources\LegacyConversations\Pages\ViewLegacyConversation;
use App\Livewire\Legacy\LegacyThread;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Role;
use App\Models\Stage;
use App\Models\User;
use App\Support\InitialContent;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

use function Pest\Laravel\get;

function legacyTicket(array $attributes = [], ?Contact $contact = null): Conversation
{
    return Conversation::factory()->legacy()->for($contact ?? Contact::factory())->create($attributes);
}

it('lets managers and administrators consult the legacy', function (UserRole $role) {
    loginAs($role);
    $legacy = legacyTicket();

    get(LegacyConversationResource::getUrl())->assertOk();
    get(LegacyConversationResource::getUrl('view', ['record' => $legacy]))->assertOk();

    expect(LegacyConversationResource::canAccess())->toBeTrue();
})->with([UserRole::Manager, UserRole::Administrator, UserRole::SuperAdmin]);

it('keeps the legacy menu away from attendants', function () {
    loginAsAttendant();
    $legacy = legacyTicket();

    get(LegacyConversationResource::getUrl())->assertForbidden();
    get(LegacyConversationResource::getUrl('view', ['record' => $legacy]))->assertForbidden();

    expect(LegacyConversationResource::canAccess())->toBeFalse();
});

it('is read only', function () {
    loginAsSuperAdmin();
    $legacy = legacyTicket();

    expect(LegacyConversationResource::canCreate())->toBeFalse()
        ->and(LegacyConversationResource::canEdit($legacy))->toBeFalse()
        ->and(LegacyConversationResource::canDelete($legacy))->toBeFalse()
        ->and(LegacyConversationResource::canDeleteAny())->toBeFalse()
        ->and(array_keys(LegacyConversationResource::getPages()))->toBe(['index', 'view']);
});

it('lists only the legacy, with stage, owner, status and message count', function () {
    loginAsManager();
    $stage = Stage::factory()->create(['name' => 'LOGISTICA']);
    $owner = User::factory()->create(['name' => 'Ingrid da Seu Transfer']);
    $legacy = legacyTicket(['stage_id' => $stage->id, 'assigned_user_id' => $owner->id, 'jetsales_status' => 'open'],
        Contact::factory()->create(['name' => 'Cliente Antigo', 'phone' => '+5511987650001']));
    Message::factory()->for($legacy)->count(3)->create();
    $pending = legacyTicket(['jetsales_status' => 'pending']);
    $closed = legacyTicket(['jetsales_status' => 'closed']);
    $regular = Conversation::factory()->closed()->create();

    Livewire::test(ListLegacyConversations::class)
        ->assertCanSeeTableRecords([$legacy, $pending, $closed])
        ->assertCanNotSeeTableRecords([$regular])
        ->assertSee('Cliente Antigo')
        ->assertSee('(11) 98765-0001')
        ->assertSee('LOGISTICA')
        ->assertSee('Ingrid da Seu Transfer')
        ->assertSee('Aberto')
        ->assertSee('Pendente')
        ->assertSee('Fechado')
        ->assertTableColumnStateSet('messages_count', 3, $legacy);
});

it('searches the legacy by contact name and phone', function () {
    loginAsManager();
    $marina = legacyTicket(contact: Contact::factory()->create(['name' => 'Marina Antiga', 'phone' => '+5511987650001']));
    $bruno = legacyTicket(contact: Contact::factory()->create(['name' => 'Bruno Antigo', 'phone' => '+5521912340002']));

    Livewire::test(ListLegacyConversations::class)
        ->searchTable('marina')
        ->assertCanSeeTableRecords([$marina])
        ->assertCanNotSeeTableRecords([$bruno])
        ->searchTable('(21) 91234-0002')
        ->assertCanSeeTableRecords([$bruno])
        ->assertCanNotSeeTableRecords([$marina]);
});

it('filters the legacy by stage, owner, status and period', function () {
    loginAsManager();
    $stage = Stage::factory()->create(['name' => 'FOLLOW UP']);
    $owner = User::factory()->create();
    $match = legacyTicket([
        'stage_id' => $stage->id,
        'assigned_user_id' => $owner->id,
        'jetsales_status' => 'open',
        'opened_at' => CarbonImmutable::parse('2025-06-10 02:00:00'),
    ]);
    $other = legacyTicket(['opened_at' => CarbonImmutable::parse('2025-06-10 04:00:00')]);

    Livewire::test(ListLegacyConversations::class)
        ->filterTable('stage_id', $stage->id)
        ->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$other])
        ->resetTableFilters()
        ->filterTable('assigned_user_id', $owner->id)
        ->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$other])
        ->resetTableFilters()
        ->filterTable('jetsales_status', 'open')
        ->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$other])
        ->resetTableFilters()
        ->filterTable('period', ['from' => '2025-06-09', 'until' => '2025-06-09'])
        ->assertCanSeeTableRecords([$match])->assertCanNotSeeTableRecords([$other]);
});

it('opens a legacy ticket to read, with no way to reply', function () {
    loginAsManager();
    $legacy = legacyTicket(['jetsales_status' => 'open'], Contact::factory()->create(['name' => 'Cliente Antigo']));
    Message::factory()->for($legacy)->create(['body' => 'Quero um transfer para o aeroporto']);
    Message::factory()->for($legacy)->create(['type' => 'outbound', 'sender_name' => 'Vitória', 'body' => 'Claro, para qual data?']);

    get(LegacyConversationResource::getUrl('view', ['record' => $legacy]))
        ->assertOk()
        ->assertSee('Cliente Antigo')
        ->assertSeeLivewire(LegacyThread::class);

    Livewire::test(LegacyThread::class, ['conversationId' => $legacy->id])
        ->assertSee('Quero um transfer para o aeroporto')
        ->assertSee('Claro, para qual data?')
        ->assertSee('Vitória')
        ->assertDontSeeHtml('<textarea')
        ->assertDontSeeHtml('wire:submit');

    Livewire::test(ViewLegacyConversation::class, ['record' => $legacy->id])->assertOk();
});

it('shows the day once for the messages of the same day', function () {
    loginAsManager();
    $legacy = legacyTicket();
    Message::factory()->for($legacy)->create(['created_at' => CarbonImmutable::parse('2025-01-02 02:30:00')]);
    Message::factory()->for($legacy)->create(['created_at' => CarbonImmutable::parse('2025-01-02 02:45:00')]);
    Message::factory()->for($legacy)->create(['created_at' => CarbonImmutable::parse('2025-01-03 15:00:00')]);

    $html = Livewire::test(LegacyThread::class, ['conversationId' => $legacy->id])->html();

    expect(substr_count($html, '01/01/2025'))->toBe(1)
        ->and(substr_count($html, '03/01/2025'))->toBe(1);
});

it('opens a long legacy ticket on its last page', function () {
    loginAsManager();
    $legacy = legacyTicket();
    foreach (range(1, 250) as $number) {
        Message::factory()->for($legacy)->create([
            'body' => sprintf('Mensagem antiga %03d.', $number),
            'created_at' => CarbonImmutable::parse('2025-01-01 10:00:00')->addMinutes($number),
        ]);
    }

    Livewire::test(LegacyThread::class, ['conversationId' => $legacy->id])
        ->assertSee('Mensagem antiga 250.')
        ->assertSee('Mensagem antiga 201.')
        ->assertDontSee('Mensagem antiga 200.')
        ->call('setPage', 1)
        ->assertSee('Mensagem antiga 001.')
        ->assertSee('Mensagem antiga 100.')
        ->assertDontSee('Mensagem antiga 101.');
});

it('refuses a regular conversation in the legacy thread', function () {
    loginAsManager();
    $regular = Conversation::factory()->closed()->create();

    Livewire::test(LegacyThread::class, ['conversationId' => $regular->id])->assertNotFound();
});

it('refuses the legacy thread to who cannot consult the legacy', function () {
    loginAsAttendant();
    $legacy = legacyTicket();

    Livewire::test(LegacyThread::class, ['conversationId' => $legacy->id])->assertForbidden();
});

it('grants the legacy permission to managers and administrators, once', function () {
    $content = app(InitialContent::class);
    $content->installPermissionsAndRoles();

    foreach ([UserRole::Manager, UserRole::Administrator] as $case) {
        Role::query()->where('name', $case->value)->firstOrFail()->revokePermissionTo(Permission::ViewLegacy->value);
    }

    $content->installLegacyPermission();
    $content->installLegacyPermission();

    $holds = fn (UserRole $case): bool => Role::query()->where('name', $case->value)->firstOrFail()
        ->permissions()->where('name', Permission::ViewLegacy->value)->count() === 1;

    expect($holds(UserRole::Manager))->toBeTrue()
        ->and($holds(UserRole::Administrator))->toBeTrue()
        ->and(Role::query()->where('name', UserRole::Attendant->value)->firstOrFail()->hasPermissionTo(Permission::ViewLegacy->value))->toBeFalse()
        ->and(Permission::ViewLegacy->label())->toBe('Consultar o legado do JetSales');
});
