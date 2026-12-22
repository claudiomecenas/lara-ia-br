<?php

use App\Enums\UserRole;
use App\Filament\Pages\Atendimento;
use App\Livewire\AiUsageBell;
use App\Models\Setting;
use App\Models\Tenant;
use Livewire\Livewire;

beforeEach(function () {
    $this->company = Tenant::query()->findOrFail('principal');
    setAiCap($this->company, 10);
});

it('shows the usage from 80% of the cap to who is Administrador or above', function (UserRole $role, bool $sees) {
    setAiUsage($this->company, 8);

    expect(loginAs($role)->can('viewAiUsage', Setting::class))->toBe($sees);

    $bell = Livewire::test(AiUsageBell::class);

    $sees
        ? $bell->assertSeeHtml('data-ai-usage')->assertSee('8 de 10')->assertSee('80%')->assertDontSee('A IA está parada')
        : $bell->assertDontSeeHtml('data-ai-usage')->assertDontSee('8 de 10');
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, false],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('shows nothing below 80%', function () {
    setAiUsage($this->company, 7);
    loginAsAdministrator();

    Livewire::test(AiUsageBell::class)->assertDontSeeHtml('data-ai-usage');
});

it('says at the cap that the AI is stopped and the team goes on', function () {
    setAiUsage($this->company, 10);
    loginAsAdministrator();

    Livewire::test(AiUsageBell::class)
        ->assertSee('10 de 10')
        ->assertSee('100%')
        ->assertSee('A IA está parada até o mês seguinte ou até o teto subir')
        ->assertSee('A equipe continua atendendo');
});

it('looks again on a conversation change', function () {
    loginAsAdministrator();
    $bell = Livewire::test(AiUsageBell::class)->assertDontSeeHtml('data-ai-usage');

    setAiUsage($this->company, 9);

    $bell->dispatch('echo-private:atendimento.principal,.conversation.changed')->assertSee('9 de 10')->assertSee('90%');
});

it('is mounted on the panel pages', function () {
    loginAsAdministrator();

    $this->get(Atendimento::getUrl())->assertSeeLivewire(AiUsageBell::class);
});

it('opens across the screen on the phone and under the icon on the computer', function () {
    setAiUsage($this->company, 8);
    loginAsAdministrator();

    Livewire::test(AiUsageBell::class)
        ->assertSeeHtml('fixed inset-x-4')
        ->assertSeeHtml('lg:absolute lg:inset-x-auto lg:end-0');
});
