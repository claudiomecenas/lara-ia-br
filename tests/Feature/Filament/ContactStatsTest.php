<?php

use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Resources\Contacts\Widgets\ContactStats;
use App\Models\Contact;
use Illuminate\Support\Number;
use Livewire\Livewire;

beforeEach(function () {
    loginAsAttendant();
    $this->travelTo(now()->setDate(2026, 11, 10)->setTime(12, 0));
});

function contactAt(string $phone, string $createdAt, ?string $email = null): Contact
{
    $contact = Contact::factory()->create(['phone' => $phone, 'email' => $email]);
    $contact->forceFill(['created_at' => $createdAt])->saveQuietly();

    return $contact;
}

it('shows the stats above the contacts list', function () {
    Livewire::test(ListContacts::class)
        ->assertOk()
        ->assertSeeLivewire(ContactStats::class);
});

it('counts total, states, month, year, top state and email', function () {
    contactAt('+5511987650001', '2026-11-09 10:00:00', 'ana@exemplo.test');   // SP, this week, this month
    contactAt('+5511987650002', '2026-11-02 10:00:00');                       // SP, this month
    contactAt('+5579987650003', '2026-10-05 10:00:00', 'bia@exemplo.test');   // SE, last month (same period)
    contactAt('+5521987650004', '2026-03-01 10:00:00');                       // RJ, this year
    contactAt('+5531987650005', '2025-06-01 10:00:00');                       // MG, last year (same period)
    contactAt('+14155550106', '2024-01-01 10:00:00');                         // abroad

    Livewire::test(ContactStats::class)
        ->assertSeeInOrder(['Total de contatos', '6', '+1 nos últimos 7 dias'])
        ->assertSeeInOrder(['Estados', '4 de 27', '+1 no exterior'])
        ->assertSeeInOrder(['Neste mês', '2', '↑ 100% sobre o mesmo período do mês passado'])
        ->assertSeeInOrder(['Neste ano', '4', '↑ 300% sobre o mesmo período de 2025'])
        ->assertSeeInOrder(['Estado com mais contatos', 'SP', '2 contatos · 33%'])
        ->assertSeeInOrder(['Com e-mail', '2', '33% da base']);
});

it('leaves trashed and simulation contacts out', function () {
    contactAt('+5511987650001', '2026-11-09 10:00:00');
    contactAt('+5579987650002', '2026-11-09 10:00:00')->delete();
    Contact::factory()->simulation()->create();

    Livewire::test(ContactStats::class)
        ->assertSeeInOrder(['Total de contatos', '1'])
        ->assertSeeInOrder(['Estados', '1 de 27']);
});

it('follows the table filters', function () {
    contactAt('+5511987650001', '2026-11-09 10:00:00');
    contactAt('+5579987650002', '2026-11-09 10:00:00', 'se@exemplo.test');
    contactAt('+5579987650003', '2026-01-09 10:00:00');

    Livewire::test(ContactStats::class, ['tableFilters' => ['uf' => ['values' => ['SE']]]])
        ->assertSeeInOrder(['Total de contatos', '2'])
        ->assertSeeInOrder(['Estados', '1 de 27'])
        ->assertSeeInOrder(['Neste mês', '1'])
        ->assertSeeInOrder(['Estado com mais contatos', 'SE', '2 contatos · 100%'])
        ->assertSeeInOrder(['Com e-mail', '1', '50% da base']);
});

it('follows the table search', function () {
    contactAt('+5511987650001', '2026-11-09 10:00:00');
    contactAt('+5579987650002', '2026-11-09 10:00:00');

    Livewire::test(ContactStats::class, ['tableSearch' => '79 98765'])
        ->assertSeeInOrder(['Total de contatos', '1'])
        ->assertSeeInOrder(['Estado com mais contatos', 'SE']);
});

it('shows a falling month and no comparison when the previous period is empty', function () {
    contactAt('+5511987650001', '2026-10-03 10:00:00');
    contactAt('+5511987650002', '2026-10-04 10:00:00');
    contactAt('+5511987650003', '2026-11-03 10:00:00');

    Livewire::test(ContactStats::class)
        ->assertSeeInOrder(['Neste mês', '1', '↓ 50% sobre o mesmo período do mês passado'])
        ->assertSeeInOrder(['Neste ano', '3', 'sem contatos no mesmo período de 2025']);
});

it('shows dashes on an empty base', function () {
    Livewire::test(ContactStats::class)
        ->assertSeeInOrder(['Total de contatos', '0'])
        ->assertSeeInOrder(['Estados', '0 de 27'])
        ->assertSeeInOrder(['Estado com mais contatos', '—'])
        ->assertSeeInOrder(['Com e-mail', '0', '—']);
});

it('formats numbers the Brazilian way', function () {
    expect(Number::format(12918))->toBe('12.918');
});

it('compares the 31st with the whole of a shorter previous month', function () {
    $this->travelTo(now()->setDate(2027, 3, 31)->setTime(18, 0));
    contactAt('+5511987650001', '2027-02-28 20:00:00');
    contactAt('+5511987650002', '2027-03-01 08:00:00');
    contactAt('+5511987650003', '2027-03-02 08:00:00');

    Livewire::test(ContactStats::class)
        ->assertSeeInOrder(['Neste mês', '2', '↑ 100% sobre o mesmo período do mês passado']);
});

it('counts only trashed contacts when the trash filter asks for them', function () {
    contactAt('+5511987650001', '2026-11-09 10:00:00');
    contactAt('+5579987650002', '2026-11-09 10:00:00')->delete();

    Livewire::test(ContactStats::class, ['tableFilters' => ['trashed' => ['value' => '0']]])
        ->assertSeeInOrder(['Total de contatos', '1', '+1 nos últimos 7 dias'])
        ->assertSeeInOrder(['Estado com mais contatos', 'SE']);
});

it('counts only contacts abroad with the Exterior filter', function () {
    contactAt('+5511987650001', '2026-11-09 10:00:00');
    contactAt('+14155550102', '2026-11-09 10:00:00');

    Livewire::test(ContactStats::class, ['tableFilters' => ['uf' => ['values' => ['exterior']]]])
        ->assertSeeInOrder(['Total de contatos', '1', '+1 nos últimos 7 dias'])
        ->assertSeeInOrder(['Estados', '0 de 27', '+1 no exterior'])
        ->assertSeeInOrder(['Estado com mais contatos', '—']);
});
