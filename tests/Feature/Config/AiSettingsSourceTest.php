<?php

use App\Actions\Atendimento\SetBoardSettings;
use App\Actions\Atendimento\StartSimulation;
use App\Enums\BoardView;
use App\Enums\MessageType;
use App\Enums\SimulationMode;
use App\Filament\Pages\AiSimulator;
use App\Filament\Pages\Atendimento;
use App\Livewire\Simulator\SimulationThread;
use App\Models\Conversation;
use App\Models\Stage;
use App\Services\N8n\N8nClient;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\FakeN8nClient;

/**
 * The configuration of the AI belongs to each company: nothing of it is read from the environment any more.
 * Every searched term is put together by concatenation, so that this file never accuses itself.
 */

/**
 * The files of the application, relative to the root of the repository, that contain the term.
 *
 * @return list<string>
 */
function applicationFilesContaining(string $term): array
{
    $found = [];

    foreach (['app', 'config', 'resources', 'routes', 'database'] as $folder) {
        foreach (File::allFiles(base_path($folder)) as $file) {
            if (str_contains((string) file_get_contents($file->getPathname()), $term)) {
                $found[] = $folder.'/'.$file->getRelativePathname();
            }
        }
    }

    return $found;
}

it('reads the configuration of the AI from the environment nowhere', function (string $term) {
    expect(applicationFilesContaining($term))->toBe([]);
})->with([
    'the name' => ['services.n8n.'.'ai_name'],
    'the other values' => ['services.'.'ai.'],
]);

it('no longer brings the keys of the AI in the env example, not even commented', function (string $key) {
    expect((string) file_get_contents(base_path('.env.example')))->not->toContain($key);
})->with([
    'N8N_'.'AI_NAME',
    'AI_'.'BUSINESS_HOURS',
    'AI_'.'GOOGLE_REVIEWS_URL',
    'AI_'.'SILENCE_HOURS',
    'AI_'.'REPLY_ALERT_MINUTES',
    'AI_'.'REPLY_ALERT_EMAILS',
]);

describe('the name stored by the company', function () {
    beforeEach(function () {
        useAiConfiguration(['name' => 'Lia Inventada']);

        $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
        Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    });

    it('labels the group of the AI in the menu', function () {
        loginAsAttendant();

        $labels = collect(Filament::getNavigation())->map(fn (NavigationGroup $group): ?string => $group->getLabel());

        expect($labels->all())->toContain('Lia Inventada')->not->toContain('IA');
    });

    it('heads the column of the AI on the board', function () {
        $me = loginAsAttendant();
        app(SetBoardSettings::class)->handle($me, BoardView::Team);
        Conversation::factory()->for($this->sdr)->create();

        $columns = Livewire::test(Atendimento::class)->assertSee('Lia Inventada')->instance()->teamColumns;

        expect($columns->firstWhere('key', 'ai')['name'])->toBe('Lia Inventada');
    });

    it('is on the page of the Simulator', function () {
        loginAsAttendant();

        expect(AiSimulator::getNavigationGroup())->toBe('Lia Inventada');

        $this->get('/admin/simulador')->assertOk()->assertSee('Lia Inventada');
    });

    it('is who types in the simulation', function () {
        app()->instance(N8nClient::class, new FakeN8nClient);
        $simulation = app(StartSimulation::class)->handle(loginAsAttendant(), SimulationMode::New);

        Livewire::test(SimulationThread::class, ['simulationId' => $simulation->id])
            ->set('body', 'Oi')
            ->call('send')
            ->assertSee('Lia Inventada está digitando…');
    });

    it('signs the note of the handoff route', function () {
        useIntegrationSecret();
        $conversation = Conversation::factory()->for($this->sdr)->create();

        $this->postJson("/api/integrations/conversations/{$conversation->id}/handoff", ['summary' => 'Quer orçamento'], integrationHeaders())
            ->assertOk();

        expect($conversation->messages()->where('type', MessageType::Note)->value('sender_name'))->toBe('Lia Inventada');
    });
});
