<?php

namespace App\Filament\Pages;

use App\Filament\Resources\AiKnowledge\AiKnowledgeResource;
use App\Models\Setting;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Step by step of the AI of the company, from the choice of the segment to turning it on, each step with a link to
 * the place where it is done. Guarded by the same permission as the settings screen; a step whose screen the person
 * cannot open has no link.
 */
class AiTutorial extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Configurações';

    protected static ?string $navigationLabel = 'Tutorial da IA';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Tutorial da IA';

    protected static ?string $slug = 'configuracoes/ia/tutorial';

    protected string $view = 'filament.pages.ai-tutorial';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('configureAi', Setting::class) ?? false;
    }

    /**
     * The six steps, in order, each with its title and its text.
     *
     * @return list<array{title: string, text: string}>
     */
    public static function steps(): array
    {
        return [
            [
                'title' => 'Escolher o segmento',
                'text' => 'Escolha o ramo da empresa. Ele define o que a IA pergunta e os cuidados que ela toma, e já preenche o estilo, as funções e um rascunho do texto da empresa. Se nenhum ramo servir, use "Outro segmento". Os marcados como "rascunho" ainda não foram provados em conversas de verdade: teste com mais atenção.',
            ],
            [
                'title' => 'Ajustar o estilo',
                'text' => 'Confira o tom, o tratamento, o uso de emoji e o tamanho das respostas. O segmento sugere uma combinação; mude o que não parecer com o jeito de a empresa falar. Logo abaixo, confira as funções ligadas e a etapa para onde vai a conversa que a IA passa à equipe.',
            ],
            [
                'title' => 'Escrever o texto da empresa',
                'text' => 'Conte o que a empresa é, o que vende, onde atende e como funciona. Troque cada "[completar]" do rascunho pela informação certa ou apague a linha. Escreva só o que é verdade hoje: a IA usa este texto para responder. No fim, clique em Salvar.',
            ],
            [
                'title' => 'Cadastrar o Conhecimento',
                'text' => 'Cadastre um item para cada assunto que os clientes perguntam: preços, prazos, formas de pagamento, trocas. Para começar, use "Criar o Conhecimento sugerido", na seção Segmento de Configurações → IA. Os itens criados ficam em teste e só o Simulador os usa: complete cada um e mude a situação para Ativo.',
            ],
            [
                'title' => 'Testar no Simulador',
                'text' => 'Converse com a IA como se fosse um cliente. Pergunte um preço, peça algo que a empresa não faz, peça para falar com uma pessoa. O Simulador usa o que está salvo e funciona com a IA desligada. Se uma resposta sair errada, corrija o texto da empresa ou o Conhecimento e comece outra simulação.',
            ],
            [
                'title' => 'Ligar a IA',
                'text' => 'Quando as respostas estiverem boas, clique em "Ligar a IA". É preciso ter o segmento e o texto da empresa salvos, ao menos uma função ligada, as credenciais gravadas em Configurações → WhatsApp e uma etapa ativa atendida pela IA. Daí em diante, a IA responde às conversas novas. Para parar, use "Desligar a IA": as conversas abertas com ela passam à equipe.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'steps' => self::steps(),
            'links' => self::links(),
            'settingsUrl' => AiSettings::getUrl(),
        ];
    }

    /**
     * Where each step is done, by the number of the step.
     *
     * @return array<int, array{label: string, url: string}>
     */
    private static function links(): array
    {
        $settings = AiSettings::getUrl();

        return array_filter([
            1 => ['label' => 'Ir para o segmento', 'url' => $settings.'#'.AiSettings::SEGMENT_ANCHOR],
            2 => ['label' => 'Ir para o estilo', 'url' => $settings.'#'.AiSettings::STYLE_ANCHOR],
            3 => ['label' => 'Ir para o texto da empresa', 'url' => $settings.'#'.AiSettings::COMPANY_TEXT_ANCHOR],
            4 => AiKnowledgeResource::canAccess() ? ['label' => 'Abrir o Conhecimento da IA', 'url' => AiKnowledgeResource::getUrl()] : null,
            5 => AiSimulator::canAccess() ? ['label' => 'Abrir o Simulador', 'url' => AiSimulator::getUrl()] : null,
            6 => ['label' => 'Ir para ligar a IA', 'url' => $settings.'#'.AiSettings::SITUATION_ANCHOR],
        ]);
    }
}
