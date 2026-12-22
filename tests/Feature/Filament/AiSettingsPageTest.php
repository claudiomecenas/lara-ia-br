<?php

use App\Actions\Ai\CreateSuggestedKnowledge;
use App\Actions\Ai\SaveAiSettings;
use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiStopReason;
use App\Enums\AiTone;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Filament\Pages\AiSettings;
use App\Filament\Pages\AiSimulator;
use App\Jobs\HandOffOpenAiConversations;
use App\Models\AiKnowledge;
use App\Models\Conversation;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Stage;
use App\Models\Tenant;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\PromptBuilder;
use App\Support\Ai\SegmentCatalog;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

use function Pest\Laravel\get;

beforeEach(function () {
    $this->company = Tenant::query()->findOrFail('principal');
});

/**
 * Every row of the settings of the company, to prove nothing was written.
 *
 * @return array<string, mixed>
 */
function storedAiSettingRows(): array
{
    return Setting::query()->orderBy('key')->pluck('value', 'key')->all();
}

it('opens for the administrator, in the group Configurações', function () {
    loginAsAdministrator();

    $group = collect(Filament::getNavigation())->first(fn (NavigationGroup $group): bool => $group->getLabel() === 'Configurações');

    expect(collect($group?->getItems())->map->getLabel()->all())->toContain('IA')
        ->and(AiSettings::getSlug())->toBe('configuracoes/ia');

    get(AiSettings::getUrl())->assertOk();
});

it('refuses managers and attendants', function (UserRole $role) {
    loginAs($role);

    get(AiSettings::getUrl())->assertForbidden();
})->with([
    'gerente' => [UserRole::Manager],
    'atendente' => [UserRole::Attendant],
]);

it('opens for the Super Admin without the permission stored', function () {
    loginAsSuperAdmin();
    Role::findByName(UserRole::SuperAdmin->value)->revokePermissionTo(Permission::ConfigureAi->value);

    get(AiSettings::getUrl())->assertOk();
});

it('refuses every operation to whom lost the permission, changing nothing', function () {
    loginAsAdministrator();
    $before = storedAiSettingRows();

    $saving = Livewire::test(AiSettings::class)->fillForm(['name' => 'Lia Inventada']);
    $previewing = Livewire::test(AiSettings::class);
    $turningOff = Livewire::test(AiSettings::class)->mountAction('turnOff');

    loginAsManager();

    $saving->call('save')->assertForbidden();
    $previewing->call('previewPrompt')->assertForbidden();
    $turningOff->callMountedAction()->assertForbidden();

    expect(storedAiSettingRows())->toBe($before);
});

it('shows the sections with the stored values', function () {
    loginAsAdministrator();
    useAiConfiguration(['name' => 'Lia Inventada', 'companyText' => 'Pizzaria Inventada', 'silenceHours' => 48]);

    Livewire::test(AiSettings::class)
        ->assertSeeInOrder([
            'Situação', 'Identidade', 'Segmento', 'Estilo', 'Funções', 'Etapa de destino', 'Texto da empresa',
            'Atendimento humano', 'Avisos', 'Prévia do prompt',
        ])
        ->assertSee('Outro segmento')
        ->assertSeeHtml('<span x-data data-company-text-counter>')
        ->assertSee('de 6.000 caracteres')
        ->assertSchemaStateSet(['name' => 'Lia Inventada', 'companyText' => 'Pizzaria Inventada', 'silenceHours' => 48]);
});

it('offers only the active human stages as destination', function () {
    loginAsAdministrator();
    Stage::factory()->handledByAi()->create(['name' => 'Etapa da IA Inventada']);
    Stage::factory()->create(['name' => 'Etapa Parada Inventada', 'is_active' => false]);
    Stage::factory()->create(['name' => 'Etapa Humana Inventada']);

    $html = Livewire::test(AiSettings::class)->html(stripInitialData: true);

    expect($html)->toContain('Etapa Humana Inventada')
        ->not->toContain('Etapa da IA Inventada')
        ->not->toContain('Etapa Parada Inventada');
});

it('previews the prompt of the form as it is, saving nothing', function () {
    loginAsAdministrator();
    useAiConfiguration(['name' => 'Nome Antigo']);
    $before = storedAiSettingRows();

    $page = Livewire::test(AiSettings::class)
        ->assertDontSeeHtml('data-prompt-preview')
        ->fillForm(['name' => 'Lia Inventada', 'companyText' => 'Vendemos <b>pizza</b> inventada.'])
        ->call('previewPrompt')
        ->assertHasNoFormErrors()
        ->assertSeeHtml('data-prompt-preview');

    preg_match('/<pre[^>]*data-prompt-preview.*?<\/pre>/s', $page->html(), $preview);

    expect($preview[0] ?? '')->toContain('Lia Inventada')
        ->toContain('Vendemos &lt;b&gt;pizza&lt;/b&gt; inventada.')
        ->not->toContain('Nome Antigo')
        ->and(storedAiSettingRows())->toBe($before);
});

it('saves the form', function () {
    loginAsAdministrator();
    turnAiOff();
    $stage = Stage::factory()->create();

    Livewire::test(AiSettings::class)
        ->fillForm([
            'name' => ' Lia Inventada ',
            'segment' => 'outro-segmento',
            'functions' => ['sdr', 'venda'],
            'handoffStageId' => $stage->id,
            'companyText' => 'Pizzaria Inventada',
            'businessHours' => 'das 9h às 18h',
            'googleReviewsUrl' => 'https://example.com/avaliar',
            'silenceHours' => '48',
            'replyAlertMinutes' => '10',
            'replyAlertEmails' => 'ana@example.com,bia@example.com',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Configurações da IA salvas')
        ->assertSchemaStateSet(['name' => 'Lia Inventada', 'replyAlertEmails' => 'ana@example.com, bia@example.com']);

    expect(TenantSettings::aiConfiguration())->toEqual(new AiConfiguration(
        enabled: false,
        name: 'Lia Inventada',
        segment: 'outro-segmento',
        functions: [AiFunction::Sdr, AiFunction::Sale],
        handoffStageId: $stage->id,
        companyText: 'Pizzaria Inventada',
        businessHours: 'das 9h às 18h',
        googleReviewsUrl: 'https://example.com/avaliar',
        silenceHours: 48,
        replyAlertMinutes: 10,
        replyAlertEmails: 'ana@example.com, bia@example.com',
    ));
});

it('shows an invalid value in its field and saves nothing', function (string $field, mixed $value) {
    loginAsAdministrator();
    $before = storedAiSettingRows();

    Livewire::test(AiSettings::class)
        ->fillForm(['businessHours' => 'das 9h às 18h', $field => $value])
        ->call('save')
        ->assertHasFormErrors([$field]);

    expect(storedAiSettingRows())->toBe($before);
})->with([
    'nome vazio' => ['name', ''],
    'nome longo' => ['name', str_repeat('a', 41)],
    'segmento inexistente' => ['segment', 'nao-existe'],
    'tom inexistente' => ['tone', 'gritado'],
    'etapa inexistente' => ['handoffStageId', 999999],
    'texto longo' => ['companyText', str_repeat('a', 6001)],
    'link sem https' => ['googleReviewsUrl', 'http://example.com'],
    'horas fora do limite' => ['silenceHours', '721'],
    'minutos quebrados' => ['replyAlertMinutes', '1,5'],
    'e-mail inválido' => ['replyAlertEmails', 'ana'],
]);

it('refuses a forged function that is not available yet', function () {
    loginAsAdministrator();
    $before = storedAiSettingRows();

    Livewire::test(AiSettings::class)
        ->set('data.functions', ['agendamento'])
        ->call('save')
        ->assertHasErrors();

    expect(storedAiSettingRows())->toBe($before);
});

it('announces the functions that do not exist yet, disabled', function (AiFunction $function) {
    loginAsAdministrator();

    $html = Livewire::test(AiSettings::class)->html(stripInitialData: true);

    preg_match('/<input\b[^>]*value="'.$function->value.'"[^>]*>/s', $html, $checkbox);

    expect($html)->toContain($function->label().' (em breve)')
        ->and($checkbox[0] ?? '')->toMatch('/\sdisabled(?=[\s=>])/');
})->with([
    'agendamento' => [AiFunction::Scheduling],
    'follow-up' => [AiFunction::FollowUp],
    'fechamento com gatilhos' => [AiFunction::ClosingTriggers],
    'pós-venda' => [AiFunction::AfterSale],
]);

it('keeps the functions that exist enabled and without the mark', function (AiFunction $function) {
    loginAsAdministrator();

    $html = Livewire::test(AiSettings::class)->html(stripInitialData: true);

    preg_match('/<input\b[^>]*value="'.$function->value.'"[^>]*>/s', $html, $checkbox);

    expect($html)->not->toContain($function->label().' (em breve)')
        ->and($checkbox[0] ?? '')->toContain('type="checkbox"')
        ->not->toMatch('/\sdisabled(?=[\s=>])/');
})->with([
    'sdr' => [AiFunction::Sdr],
    'venda' => [AiFunction::Sale],
]);

it('gives no prompt with a forged function and leaves the stored one as it was', function () {
    loginAsAdministrator();
    useAiConfiguration(['functions' => [AiFunction::Sdr]]);
    $before = PromptBuilder::build(TenantSettings::aiConfiguration());

    Livewire::test(AiSettings::class)
        ->set('data.functions', ['sdr', 'agendamento'])
        ->call('previewPrompt')
        ->assertHasErrors()
        ->assertDontSeeHtml('data-prompt-preview')
        ->call('save')
        ->assertHasErrors();

    expect(PromptBuilder::build(TenantSettings::aiConfiguration()))->toBe($before);
});

it('marks the segments that are drafts in the list, and only them', function () {
    loginAsAdministrator();

    $html = Livewire::test(AiSettings::class)->html(stripInitialData: true);

    expect($html)->toContain('Barbearia (rascunho)')
        ->toContain('Outro segmento (rascunho)')
        ->toContain('Delivery de comida')
        ->not->toContain('Delivery de comida (rascunho)');
});

it('asks to test in the simulator when the chosen segment is a draft', function () {
    loginAsAdministrator();
    useAiConfiguration(['segment' => 'barbearia']);

    Livewire::test(AiSettings::class)
        ->assertSee('Segmento em rascunho')
        ->assertSee('teste a IA no Simulador')
        ->set('data.segment', 'delivery-de-comida')
        ->assertDontSee('Segmento em rascunho')
        ->set('data.segment', null)
        ->assertDontSee('Segmento em rascunho');
});

it('changes the preview with the style, and saves it', function () {
    loginAsAdministrator();
    turnAiOff();

    Livewire::test(AiSettings::class)
        ->assertSchemaStateSet(['tone' => 'profissional_cordial', 'address' => 'voce', 'emoji' => 'pouco', 'length' => 'curtas'])
        ->call('previewPrompt')
        ->assertSee('Tom profissional e cordial')
        ->fillForm(['tone' => 'formal', 'address' => 'senhor_senhora', 'emoji' => 'nunca', 'length' => 'medias'])
        ->call('previewPrompt')
        ->assertSee('Tom formal')
        ->assertDontSee('Tom profissional e cordial')
        ->assertSee('Nunca use emoji')
        ->assertSee('Respostas médias')
        ->call('save')
        ->assertHasNoFormErrors();

    $saved = TenantSettings::aiConfiguration();

    expect([$saved->tone, $saved->address, $saved->emoji, $saved->length])
        ->toBe([AiTone::Formal, AiAddress::Formal, AiEmoji::Never, AiReplyLength::Medium]);
});

it('fills the style, the functions and the text with what the chosen segment suggests, saving nothing', function () {
    loginAsAdministrator();
    $before = storedAiSettingRows();

    $page = Livewire::test(AiSettings::class)
        ->fillForm(['tone' => 'formal', 'address' => 'senhor_senhora', 'emoji' => 'nunca', 'length' => 'medias'])
        ->set('data.segment', 'delivery-de-comida')
        ->assertActionNotMounted()
        ->assertSchemaStateSet([
            'tone' => 'profissional_cordial',
            'address' => 'voce',
            'emoji' => 'pouco',
            'length' => 'curtas',
            'functions' => ['venda'],
        ]);

    expect($page->get('data.companyText'))->toContain('Delivery de comida')->toContain('[completar]')
        ->and(storedAiSettingRows())->toBe($before);
});

it('saves the draft of the text of every segment', function () {
    loginAsAdministrator();
    turnAiOff();

    foreach (SegmentCatalog::all() as $segment) {
        app(SaveAiSettings::class)->handle(new AiConfiguration(segment: $segment->id, companyText: $segment->companyTextDraft()));

        expect(TenantSettings::aiConfiguration()->companyText)->toBe($segment->companyTextDraft());
    }

    expect(SegmentCatalog::find('outro-segmento')?->companyTextDraft())->not->toContain('Outro segmento');
});

it('asks before replacing a text already written, and keeps it when cancelled', function () {
    loginAsAdministrator();
    useAiConfiguration(['segment' => 'delivery-de-comida', 'companyText' => 'Texto escrito pela equipe.']);

    Livewire::test(AiSettings::class)
        ->set('data.segment', 'advocacia')
        ->assertActionMounted('replaceCompanyText')
        ->assertMountedActionModalSee('Advocacia')
        ->assertSchemaStateSet(['companyText' => 'Texto escrito pela equipe.', 'tone' => 'formal', 'functions' => ['sdr']], 'form')
        ->unmountAction()
        ->assertSchemaStateSet(['segment' => 'advocacia', 'companyText' => 'Texto escrito pela equipe.']);
});

it('replaces the text once confirmed, saving nothing', function () {
    loginAsAdministrator();
    useAiConfiguration(['segment' => 'delivery-de-comida', 'companyText' => 'Texto escrito pela equipe.']);
    $before = storedAiSettingRows();

    $page = Livewire::test(AiSettings::class)
        ->set('data.segment', 'advocacia')
        ->callMountedAction()
        ->assertActionNotMounted();

    expect($page->get('data.companyText'))->toBe(SegmentCatalog::find('advocacia')?->companyTextDraft())
        ->and(storedAiSettingRows())->toBe($before);
});

it('changes nothing when the segment is taken out or does not exist', function (?string $segment) {
    loginAsAdministrator();
    useAiConfiguration(['segment' => 'delivery-de-comida', 'tone' => AiTone::Relaxed]);

    Livewire::test(AiSettings::class)
        ->set('data.segment', $segment)
        ->assertActionNotMounted()
        ->assertSchemaStateSet(['tone' => 'descontraido', 'functions' => [], 'companyText' => '']);
})->with(['sem segmento' => [null], 'inexistente' => ['nao-existe']]);

it('creates the suggested knowledge of the segment in the form', function () {
    loginAsAdministrator();
    $suggested = SegmentCatalog::find('delivery-de-comida')->suggestedKnowledge ?? [];
    AiKnowledge::factory()->create(['title' => $suggested[0]['title']]);
    AiKnowledge::factory()->count(AiKnowledge::IN_USE_LIMIT - 2)->create();

    Livewire::test(AiSettings::class)
        ->set('data.segment', 'delivery-de-comida')
        ->callAction(TestAction::make('createSuggestedKnowledge')->schemaComponent('segment-section', 'form'))
        ->assertNotified(Notification::make()
            ->success()
            ->title('1 item criado em Conhecimento da IA')
            ->body('Os itens criados estão em teste: só o Simulador os usa. Complete os trechos com "[completar]" antes de ativar. 1 já existia com o mesmo título. 2 ficaram de fora: o limite é de 30 conhecimentos em uso.'));

    expect(AiKnowledge::query()->count())->toBe(AiKnowledge::IN_USE_LIMIT);
});

it('says when no suggested knowledge was created', function () {
    loginAsAdministrator();
    app(CreateSuggestedKnowledge::class)->handle('delivery-de-comida');

    Livewire::test(AiSettings::class)
        ->set('data.segment', 'delivery-de-comida')
        ->callAction(TestAction::make('createSuggestedKnowledge')->schemaComponent('segment-section', 'form'))
        ->assertNotified('Nenhum item criado em Conhecimento da IA');
});

it('offers the suggested knowledge only for a segment that has it', function () {
    loginAsAdministrator();
    $button = TestAction::make('createSuggestedKnowledge')->schemaComponent('segment-section', 'form');

    Livewire::test(AiSettings::class)
        ->assertActionDoesNotExist($button)
        ->set('data.segment', 'delivery-de-comida')
        ->assertActionVisible($button)
        ->set('data.segment', 'outro-segmento')
        ->assertActionDoesNotExist($button);
});

it('refuses the suggested knowledge to whom lost the permission', function () {
    loginAsAdministrator();
    $page = Livewire::test(AiSettings::class)->set('data.segment', 'delivery-de-comida');

    loginAsManager();

    $page->call('mountAction', 'createSuggestedKnowledge', [], ['schemaComponent' => 'form.segment-section'])->assertForbidden();

    expect(AiKnowledge::query()->count())->toBe(0);
});

it('neither offers nor creates the suggested knowledge to whom may not teach the AI', function () {
    loginAsAdministrator();
    Role::findByName(UserRole::Administrator->value)->revokePermissionTo(Permission::TeachAi->value);
    $button = TestAction::make('createSuggestedKnowledge')->schemaComponent('segment-section', 'form');

    Livewire::test(AiSettings::class)
        ->set('data.segment', 'delivery-de-comida')
        ->assertActionDoesNotExist($button);

    expect(AiKnowledge::query()->count())->toBe(0);
});

it('records who created the suggested knowledge', function () {
    $admin = loginAsAdministrator();

    Livewire::test(AiSettings::class)
        ->set('data.segment', 'delivery-de-comida')
        ->callAction(TestAction::make('createSuggestedKnowledge')->schemaComponent('segment-section', 'form'));

    expect(AiKnowledge::query()->count())->toBeGreaterThan(0)
        ->and(AiKnowledge::query()->pluck('created_by_user_id')->unique()->all())->toBe([$admin->id]);
});

it('opens a chosen stage that is no longer available as not chosen, and saves', function () {
    loginAsAdministrator();
    turnAiOff();
    $stage = Stage::factory()->create(['is_active' => false]);
    useAiConfiguration(['handoffStageId' => $stage->id]);

    Livewire::test(AiSettings::class)
        ->assertSchemaStateSet(['handoffStageId' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(TenantSettings::aiConfiguration()->handoffStageId)->toBeNull();
});

it('turns the AI on when nothing is missing', function () {
    loginAsAdministrator();
    turnAiOff();
    useAiConfiguration(['segment' => 'outro-segmento', 'companyText' => 'Pizzaria Inventada', 'functions' => [AiFunction::Sdr]]);
    useWhatsappToken();
    Stage::factory()->handledByAi()->create();

    Livewire::test(AiSettings::class)
        ->assertSee('Desligada')
        ->assertActionHidden('turnOff')
        ->callAction('turnOn')
        ->assertNotified('IA ligada')
        ->assertActionHidden('turnOn')
        ->assertActionVisible('turnOff');

    expect(TenantSettings::aiConfiguration()->enabled)->toBeTrue();
});

it('says in the field what is missing to turn the AI on', function () {
    loginAsAdministrator();
    turnAiOff();

    Livewire::test(AiSettings::class)
        ->callAction('turnOn')
        ->assertNotified('A IA continua desligada')
        ->assertHasErrors(['data.segment'])
        ->assertSee('Escolha o segmento da empresa antes de ligar a IA.');

    expect(TenantSettings::aiConfiguration()->enabled)->toBeFalse();
});

it('says in a notification what is missing outside of the form', function () {
    loginAsAdministrator();
    turnAiOff();
    useAiConfiguration(['segment' => 'outro-segmento', 'companyText' => 'Pizzaria Inventada', 'functions' => [AiFunction::Sdr]]);

    Livewire::test(AiSettings::class)
        ->callAction('turnOn')
        ->assertNotified('A IA continua desligada')
        ->assertHasNoErrors();

    expect(TenantSettings::aiConfiguration()->enabled)->toBeFalse();
});

it('says how many conversations go to the team before turning the AI off', function () {
    Queue::fake();
    loginAsAdministrator();
    $stage = Stage::factory()->handledByAi()->create();
    Conversation::factory()->for($stage)->count(3)->create();
    Conversation::factory()->for($stage)->simulation()->create();
    Conversation::factory()->for($stage)->closed()->create();

    $page = Livewire::test(AiSettings::class)
        ->mountAction('turnOff')
        ->assertMountedActionModalSee('3 conversas abertas com a IA serão transferidas à equipe.');

    $page->unmountAction();

    expect(TenantSettings::aiConfiguration()->enabled)->toBeTrue();
    Queue::assertNotPushed(HandOffOpenAiConversations::class);

    $page->callAction('turnOff')->assertNotified('IA desligada')->assertSee('Desligada');

    expect(TenantSettings::aiConfiguration()->enabled)->toBeFalse();
    Queue::assertPushed(HandOffOpenAiConversations::class, fn (HandOffOpenAiConversations $job): bool => $job->reason === AiStopReason::Disabled);
});

it('shows the usage of the month against the cap', function (int $messages, string $percent, bool $highlighted, bool $stopped) {
    loginAsAdministrator();
    setAiCap($this->company, 10);
    setAiUsage($this->company, $messages);

    $page = Livewire::test(AiSettings::class)->assertSee("{$messages} de 10 mensagens da IA ({$percent})");

    $highlighted ? $page->assertSeeHtml('data-ai-usage-warning') : $page->assertDontSeeHtml('data-ai-usage-warning');
    $stopped
        ? $page->assertSee('A IA está parada até o mês seguinte')->assertSee('A equipe continua atendendo')
        : $page->assertDontSee('A IA está parada');
})->with([
    'abaixo de 80%' => [7, '70%', false, false],
    'em 80%' => [8, '80%', true, false],
    'no teto' => [10, '100%', true, true],
]);

it('links to the simulator', function () {
    loginAsAdministrator();

    $html = Livewire::test(AiSettings::class)->html(stripInitialData: true);

    preg_match('/<a\b[^>]*data-simulator-link[^>]*>/s', $html, $link);

    expect($link[0] ?? '')->toContain('href="'.AiSimulator::getUrl().'"');
    get(AiSimulator::getUrl())->assertOk();
});

it('writes in the settings from no class of the panel', function () {
    $files = Finder::create()->files()->in(app_path('Filament'))->name('*.php');

    expect(iterator_count($files))->toBeGreaterThan(0);

    foreach ($files as $file) {
        expect($file->getContents())
            ->not->toMatch('/\bSetting::(?!class\b)|new Setting\b|TenantSettings::set|table\([\'"]settings/', $file->getRelativePathname());
    }
});

it('loads no script nor style sheet from another domain', function () {
    loginAsAdministrator();

    $html = (string) get(AiSettings::getUrl())->assertOk()->getContent();
    $host = (string) preg_replace('#^https?://#', '', TenantUrl::base());

    preg_match_all('/<(?:script|link)\b[^>]*\b(?:src|href)="(https?:)?\/\/([^\/"]+)/i', $html, $matches);

    expect($matches[2])->each->toBe($host);
});

it('never calls the company a tenant nor writes the name of the product', function () {
    loginAsAdministrator();

    $html = Livewire::test(AiSettings::class)->call('previewPrompt')->html(stripInitialData: true);
    $view = (string) file_get_contents(resource_path('views/filament/pages/ai-settings.blade.php'));

    foreach ([$html, $view] as $text) {
        expect(strtolower($text))->not->toContain('ten'.'ant')->not->toContain('inqui'.'lino');
    }

    expect($view.file_get_contents(app_path('Filament/Pages/AiSettings.php')))->not->toContain((string) config('app.name'));
});
