<?php

namespace Database\Seeders;

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\CloseConversation;
use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\MoveConversation;
use App\Actions\Atendimento\OpenConversation;
use App\Actions\Atendimento\RecordAiMessage;
use App\Actions\Atendimento\RecordInboundMessage;
use App\Actions\Atendimento\SendAgentMessage;
use App\Actions\Atendimento\TransferConversation;
use App\Actions\Tenants\CreateTenant;
use App\Enums\AiKnowledgeStatus;
use App\Enums\MessageKind;
use App\Enums\UserRole;
use App\Models\AiKnowledge;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\AiSettings;
use App\Support\InboundWhatsappMessage;
use App\Support\TenantSettings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local-only sample data: two example companies, each with its own database. The first one is a fictional
 * made-to-measure furniture shop, with an example administrator, invented attendants and conversations in
 * every stage; the second one is a small fictional framing workshop. Nothing here is real: names, phones,
 * e-mails and links are made up.
 *
 * Each company is created by `CreateTenant`, as a real one is. The seeder never removes nor changes a
 * database: when the database of one of the two companies is already there it stops before creating
 * anything and says what to do.
 */
class DemoSeeder extends Seeder
{
    public const string FIRST_COMPANY = 'exemplo';

    public const string SECOND_COMPANY = 'exemplo2';

    public const string ADMIN_EMAIL = 'admin@example.com';

    private const string ADMIN_NAME = 'Administrador de Exemplo';

    private const string DEFAULT_PASSWORD = 'password';

    /**
     * The example companies, by subdomain.
     *
     * @var array<string, string>
     */
    private const array COMPANIES = [
        self::FIRST_COMPANY => 'Móveis de Exemplo',
        self::SECOND_COMPANY => 'Molduras de Exemplo',
    ];

    /**
     * The segment of the AI of each company, by subdomain. The AI stays off: the owner tries it in the Simulator.
     *
     * @var array<string, string>
     */
    private const array SEGMENTS = [
        self::FIRST_COMPANY => 'outro-segmento',
        self::SECOND_COMPANY => 'delivery-de-comida',
    ];

    /**
     * The attendants of the first company, by the key the scripts use. Only they own conversations.
     *
     * @var array<string, array{name: string, email: string}>
     */
    private const array FIRST_ATTENDANTS = [
        'marina' => ['name' => 'Marina Duarte', 'email' => 'marina@example.com'],
        'sara' => ['name' => 'Sara Queiroz', 'email' => 'sara@example.com'],
        'lucas' => ['name' => 'Lucas Farias', 'email' => 'lucas@example.com'],
    ];

    /**
     * The only attendant of the second company.
     *
     * @var array<string, array{name: string, email: string}>
     */
    private const array SECOND_ATTENDANTS = [
        'bruna' => ['name' => 'Bruna Salles', 'email' => 'bruna@example.com'],
    ];

    /**
     * The users of the company being seeded, by the key the scripts use.
     *
     * @var array<string, User>
     */
    private array $users = [];

    /**
     * The name the AI signs with; it comes from the configuration of the company being seeded, never written in the scripts.
     */
    private string $aiName;

    /**
     * Real "today", captured before any time travel so day offsets do not compound.
     */
    private CarbonImmutable $baseDay;

    /**
     * @throws RuntimeException when one of the example companies, or its database, already exists
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $this->refuseWhatAlreadyExists();

        $this->baseDay = CarbonImmutable::today();

        $this->seedCompany(self::FIRST_COMPANY, self::FIRST_ATTENDANTS, function (): array {
            $this->quickMessages();
            $this->aiKnowledge();

            return $this->scripts();
        });

        $this->seedCompany(self::SECOND_COMPANY, self::SECOND_ATTENDANTS, fn (): array => $this->secondCompanyScripts());
    }

    /**
     * Checked for the two companies before anything is created: a database that is already there is never
     * removed nor changed by the seeder, and a company that already exists is not seeded twice.
     *
     * @throws RuntimeException
     */
    private function refuseWhatAlreadyExists(): void
    {
        $databases = [];

        foreach (array_keys(self::COMPANIES) as $subdomain) {
            $candidate = new Tenant(['id' => $subdomain]);
            $databases[$subdomain] = (string) $candidate->database()->getName();
        }

        $all = implode(' e ', array_map(fn (string $database): string => "\"{$database}\"", $databases));

        foreach ($databases as $subdomain => $database) {
            $candidate = new Tenant(['id' => $subdomain]);

            if ($candidate->database()->manager()->databaseExists($database)) {
                throw new RuntimeException(
                    "O banco \"{$database}\" já existe. O DemoSeeder não apaga nem altera banco que já existe, e nada foi criado. "
                    ."Se ele sobrou de uma rodada anterior das empresas de exemplo, apague à mão os bancos de exemplo ({$all}) "
                    .'pelo prompt do `vendor/bin/sail psql`, recrie o banco central e rode o seeder de novo.'
                );
            }
        }

        foreach (array_keys(self::COMPANIES) as $subdomain) {
            if (Tenant::query()->whereKey($subdomain)->exists()) {
                throw new RuntimeException(
                    "A empresa de exemplo \"{$subdomain}\" já está registrada no banco central, sem o banco dela. Nada foi criado. "
                    .'Recrie o banco central e rode o seeder de novo.'
                );
            }
        }
    }

    /**
     * Creates one example company as a real one is created, gives its first person the example password and
     * plays the scripts inside it.
     *
     * @param  array<string, array{name: string, email: string}>  $attendants
     * @param  Closure(): list<array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}>  $content  runs inside the company and returns its scripts
     */
    private function seedCompany(string $subdomain, array $attendants, Closure $content): void
    {
        $created = app(CreateTenant::class)->handle(self::COMPANIES[$subdomain], $subdomain, self::ADMIN_NAME, self::ADMIN_EMAIL);

        $tenant = Tenant::query()->findOrFail($created->subdomain);

        try {
            tenancy()->initialize($tenant);

            $this->chooseSegment(self::SEGMENTS[$subdomain]);
            $this->aiName = AiSettings::name();
            $this->createUsers($attendants);

            foreach ($content() as $script) {
                $this->play($script);
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();

            tenancy()->end();
        }
    }

    /**
     * Changes only the segment of the AI: everything else, the AI being off included, is as the company was born.
     */
    private function chooseSegment(string $segment): void
    {
        TenantSettings::setAiConfiguration(new AiConfiguration(
            ...[...get_object_vars(TenantSettings::aiConfiguration()), 'segment' => $segment],
        ));
    }

    /**
     * The first person of the company (created with a generated password) gets the example password, and
     * the attendants are created with it and the attendant role.
     *
     * @param  array<string, array{name: string, email: string}>  $attendants
     */
    private function createUsers(array $attendants): void
    {
        $admin = User::query()->where('email', self::ADMIN_EMAIL)->firstOrFail();
        $admin->password = self::DEFAULT_PASSWORD;
        $admin->save();

        $this->users = ['admin' => $admin];

        foreach ($attendants as $key => $definition) {
            $user = User::query()->create([...$definition, 'password' => self::DEFAULT_PASSWORD]);
            $user->assignRole(UserRole::Attendant->value);

            // Read again: the scripts need every column of the user, not only the ones just written.
            $this->users[$key] = $user->refresh();
        }
    }

    /**
     * Example quick messages for the bolt of the Chat; invented texts, created once by title.
     */
    private function quickMessages(): void
    {
        $examples = [
            'Boas-vindas' => "Olá! Que bom ter você por aqui.\nComo podemos ajudar no seu projeto?",
            'Formas de pagamento' => 'Aceitamos Pix e cartão de crédito. O pagamento é feito na aprovação do projeto.',
            'Pedido de medidas do ambiente' => "Para montar o seu orçamento, preciso de:\n- o ambiente e o móvel desejado\n- as medidas da parede (largura e altura)\n- a cidade da entrega e o prazo",
        ];

        foreach ($examples as $title => $body) {
            QuickMessage::query()->firstOrCreate(['title' => $title], ['body' => $body, 'is_active' => true, 'created_by_user_id' => null]);
        }
    }

    /**
     * Example knowledge the team taught the AI: a trade fair and a seasonal campaign; created once by title.
     */
    private function aiKnowledge(): void
    {
        $examples = [
            'Feira de decoração' => [
                'keywords' => 'feira, feira de decoração, estande, evento',
                'content' => "Estamos na feira de decoração da cidade, no pavilhão de exposições, durante todo o mês. Não pergunte onde é.\nQuem visita o estande pode ver os acabamentos de perto e marcar a medição na hora.\nA entrada é gratuita.",
            ],
            'Campanha de cozinhas' => [
                'keywords' => 'cozinha, campanha, promoção, cozinha planejada',
                'content' => "A campanha de cozinhas vale para projetos aprovados até o fim do mês, com montagem em até 45 dias.\nPergunte sempre as medidas das paredes e se já existem pontos de água e de gás.\nPergunte quais eletrodomésticos vão embutidos no projeto.",
            ],
        ];

        foreach ($examples as $title => $example) {
            // The title is unique whatever the case: an example renamed only in case is still there.
            if (AiKnowledge::query()->whereRaw('lower(title) = ?', [Str::lower($title)])->exists()) {
                continue;
            }

            AiKnowledge::query()->create([
                'title' => $title,
                ...$example,
                'status' => AiKnowledgeStatus::Active,
                'expires_on' => null,
                'created_by_user_id' => null,
                'updated_by_user_id' => null,
            ]);
        }
    }

    /**
     * @param  array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}  $script
     */
    private function play(array $script): void
    {
        [$name, $phone] = $script['contact'];
        $contact = Contact::query()->create(['name' => $name, 'phone' => $phone]);
        /** @var Conversation|null $conversation */
        $conversation = null;

        foreach ($script['steps'] as $step) {
            [$day, $time, $kind] = $step;
            $this->travelTo((int) $day, (string) $time);

            if ($conversation === null || ! $conversation->isOpen()) {
                $conversation = app(OpenConversation::class)->handle($contact, $this->stage('SDR'));
            }

            match ($kind) {
                'inbound' => app(RecordInboundMessage::class)->handle($conversation, (string) $step[3]),
                'audio' => app(RecordInboundMessage::class)->handle($conversation, (string) $step[3], $this->demoMedia(MessageKind::Audio, 'audio/ogg', (string) $step[3], ['transcription' => Message::TRANSCRIPTION_DONE])),
                'image' => app(RecordInboundMessage::class)->handle($conversation, (string) $step[3], $this->demoMedia(MessageKind::Image, 'image/jpeg', (string) $step[3], ['caption' => (string) $step[3]])),
                'ai' => app(RecordAiMessage::class)->handle($conversation, (string) $step[3], $this->aiName),
                'handoff' => app(HandOffFromAi::class)->handle($conversation, (string) $step[3], $this->aiName),
                'accept' => app(AcceptConversation::class)->handle($conversation, $this->users[(string) $step[3]]),
                'agent' => app(SendAgentMessage::class)->handle($conversation, $this->users[(string) $step[3]], (string) $step[4]),
                'transfer' => app(TransferConversation::class)->handle($conversation, $this->users[(string) $step[3]], $this->users[(string) $step[3]]),
                'move' => app(MoveConversation::class)->handle($conversation, $this->stage((string) $step[3]), PHP_INT_MAX),
                'close' => app(CloseConversation::class)->handle(
                    $conversation,
                    $this->users[(string) $step[3]],
                    ClosingReason::query()->where('name', (string) $step[4])->firstOrFail(),
                    (string) $step[5],
                ),
                default => throw new \InvalidArgumentException("Unknown demo step [{$kind}]"),
            };

            $conversation->refresh();
        }
    }

    private function travelTo(int $dayOffset, string $time): void
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $time));
        $moment = $this->baseDay->addDays($dayOffset)->setTime($hour, $minute);

        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function stage(string $name): Stage
    {
        return Stage::query()->where('name', $name)->firstOrFail();
    }

    /**
     * A WhatsApp media message as the API would record it, without a file on S3 (the panel
     * shows the transcript or the "recebendo…" notice).
     *
     * @param  array<string, mixed>  $meta
     */
    private function demoMedia(MessageKind $kind, string $mime, string $body, array $meta): InboundWhatsappMessage
    {
        return new InboundWhatsappMessage(
            wamid: 'wamid.demo.'.Str::uuid(),
            waId: '',
            profileName: null,
            type: $kind->value,
            kind: $kind,
            body: $body,
            mediaId: null,
            mime: $mime,
            meta: ['mime' => $mime, ...$meta],
        );
    }

    /**
     * Each step: [day offset from today, 'H:i', kind, ...arguments].
     *
     * @return list<array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}>
     */
    private function scripts(): array
    {
        $ai = $this->aiName;

        return [
            $this->longScript(),
            ...$this->extraScripts(),
            [
                'contact' => ['Rafael Moura', '+5511990000002'],
                'steps' => [
                    [-1, '21:40', 'inbound', 'Olá! Preciso de um armário planejado para o quarto do casal. Vocês fazem?'],
                    [-1, '21:40', 'ai', "Olá! Aqui é {$ai}, assistente virtual da loja. Vou te ajudar com isso!"],
                    [-1, '21:41', 'ai', 'Pode me informar as medidas da parede, a cidade da entrega e para quando você precisa?'],
                    [-1, '21:45', 'inbound', 'A parede tem 3,20 m de largura por 2,60 m de altura. É em Vila Aurora, para o mês que vem.'],
                    [-1, '21:46', 'ai', 'Perfeito! Para essa parede, o mais comum é um armário de três módulos com portas de correr. A montagem é feita pela nossa equipe.'],
                    [-1, '21:50', 'audio', 'Ah, e tem uma viga no canto esquerdo da parede, uns vinte centímetros abaixo do teto. Dá para contornar?'],
                    [-1, '21:51', 'image', 'Foto da parede para vocês avaliarem o espaço'],
                    [-1, '21:52', 'ai', 'Dá sim! O projeto contorna a viga com um módulo mais baixo naquele canto. Vou te passar para a equipe fechar o valor.'],
                    [-1, '21:53', 'inbound', 'Ótimo. Qual o valor?'],
                ],
            ],
            [
                'contact' => ['Camila Rocha', '+5521990000003'],
                'steps' => [
                    [-1, '19:05', 'inbound', 'Oi! Vou me mudar em dezembro e queria orçar a cozinha planejada do apartamento novo.'],
                    [-1, '19:05', 'ai', "Que alegria, parabéns pelo apartamento! 🏡 Aqui é {$ai}, assistente virtual da loja."],
                    [-1, '19:06', 'ai', 'Pode me contar as medidas da cozinha, a cidade da entrega e quais eletrodomésticos vão embutidos?'],
                    [-1, '19:12', 'inbound', "Entrego as chaves dia 12/12.\nA cozinha é em L: uma parede de 2,80 m e outra de 1,90 m.\nForno e micro-ondas embutidos, e um cooktop."],
                    [-1, '19:13', 'ai', 'Anotado! Vou passar para o nosso time preparar uma proposta especial para a sua cozinha. 😊'],
                    [-1, '19:13', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Camila Rocha\n💬 Contexto: cozinha planejada para apartamento novo, mudança em 12/12.\n📊 Cozinha em L (2,80 m × 1,90 m), forno e micro-ondas embutidos, cooktop.\n🎯 Motivo da passagem: proposta personalizada\n⚡ Urgência: baixa"],
                ],
            ],
            [
                'contact' => ['Patrícia Lemos', '+5511990000004'],
                'steps' => [
                    [-2, '14:20', 'inbound', 'Boa tarde! Vocês fazem mesa de escritório sob medida?'],
                    [-2, '14:20', 'ai', "Olá! Aqui é {$ai}, assistente virtual da loja. Fazemos sim! Qual o tamanho do espaço e para quando você precisa?"],
                    [-2, '14:25', 'inbound', 'É um canto de 1,60 m no quarto. Queria para a semana que vem, com duas gavetas.'],
                    [-2, '14:26', 'ai', 'Perfeito! Vou te passar para uma especialista finalizar o orçamento. 😊'],
                    [-2, '14:26', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Patrícia Lemos\n💬 Contexto: mesa de escritório sob medida para um canto do quarto.\n📊 Vão de 1,60 m, duas gavetas, prazo de uma semana.\n🎯 Motivo da passagem: orçamento\n⚡ Urgência: alta"],
                    [-2, '15:02', 'accept', 'sara'],
                    [-2, '15:03', 'agent', 'sara', 'Oi, Patrícia! Aqui é a Sara. Para 1,60 m com duas gavetas, indico a linha compacta. O valor com montagem fica R$ 680,00.'],
                    [-2, '15:04', 'agent', 'sara', 'A montagem leva cerca de duas horas, num horário combinado com antecedência.'],
                    [-1, '09:30', 'inbound', 'Fechado! Como faço o pagamento?'],
                    [-1, '09:31', 'inbound', 'Pode ser PIX?'],
                ],
            ],
            [
                'contact' => ['Eduardo Pires', '+5511990000005'],
                'steps' => [
                    [-6, '10:00', 'inbound', 'Bom dia! Preciso de uma estante grande para a sala de reuniões da empresa.'],
                    [-6, '10:01', 'ai', "Bom dia! Aqui é {$ai}, assistente virtual da loja. Fazemos estantes sob medida, com entrega e montagem. Quais as medidas da parede?"],
                    [-6, '10:05', 'inbound', 'A parede tem 4 m de largura por 2,70 m de altura. Queremos nichos abertos e duas portas embaixo.'],
                    [-6, '10:06', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Eduardo Pires\n💬 Contexto: estante sob medida para sala de reuniões.\n📊 Parede de 4 m × 2,70 m, nichos abertos e duas portas embaixo.\n🎯 Motivo da passagem: orçamento corporativo\n⚡ Urgência: média"],
                    [-6, '10:30', 'accept', 'lucas'],
                    [-6, '10:31', 'agent', 'lucas', 'Bom dia, Eduardo! Lucas aqui. A estante de 4 m com nichos e duas portas fica R$ 1.150,00, já com a montagem.'],
                    [-6, '10:40', 'inbound', 'Perfeito, pode fechar o pedido.'],
                    [-6, '10:41', 'agent', 'lucas', 'Pedido fechado! A equipe de montagem chega às 7h50 no dia combinado.'],
                    [-2, '19:10', 'move', 'POS-VENDA'],
                    [-2, '19:12', 'agent', 'lucas', 'Eduardo, tudo certo com a montagem de hoje? Pode avaliar nosso atendimento de 1 a 5?'],
                    [-2, '19:40', 'inbound', 'Nota 5! Montadores excelentes.'],
                    [-2, '19:41', 'agent', 'lucas', 'Muito obrigado! 💙'],
                ],
            ],
            [
                'contact' => ['Juliana Castro', '+5531990000006'],
                'steps' => [
                    [-10, '08:00', 'inbound', 'Olá! Preciso de um guarda-roupa para o quarto das crianças antes do feriado.'],
                    [-10, '08:01', 'ai', "Olá! Aqui é {$ai}, assistente virtual da loja. Claro! Qual o tamanho da parede e quantas portas você imagina?"],
                    [-10, '08:10', 'inbound', 'Parede de 2,40 m, quatro portas e um gaveteiro no meio.'],
                    [-10, '08:11', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Juliana Castro\n💬 Contexto: guarda-roupa para quarto infantil.\n📊 Parede de 2,40 m, quatro portas e gaveteiro central, entrega antes do feriado.\n🎯 Motivo da passagem: orçamento\n⚡ Urgência: baixa"],
                    [-10, '09:15', 'accept', 'marina'],
                    [-10, '09:16', 'agent', 'marina', 'Oi, Juliana! O guarda-roupa com montagem fica R$ 890,00, na linha infantil.'],
                    [-10, '09:40', 'inbound', 'Achei um pouco acima do que eu esperava. Vou pensar, obrigada.'],
                    [-10, '09:41', 'agent', 'marina', 'Imagina! Se precisar, é só chamar. 😊'],
                    [-8, '18:00', 'close', 'marina', 'Preço', 'Pediu orçamento de guarda-roupa infantil de 2,40 m, quatro portas e gaveteiro. Achou R$ 890 acima do esperado e disse que ia pensar. Sem retorno.'],
                ],
            ],
        ];
    }

    /**
     * The second company: a small framing workshop, with its own contacts and one attendant.
     *
     * @return list<array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}>
     */
    private function secondCompanyScripts(): array
    {
        $ai = $this->aiName;

        return [
            ['contact' => ['Olívia Prado', '+5541990000101'], 'steps' => [
                [-1, '10:15', 'inbound', 'Bom dia! Vocês emolduram quadro bordado em ponto-cruz?'],
                [-1, '10:15', 'ai', "Bom dia, Olívia! Aqui é {$ai}, assistente virtual do ateliê. Emolduramos sim. Qual o tamanho do bordado?"],
            ]],
            ['contact' => ['Henrique Sá', '+5541990000102'], 'steps' => [
                [-1, '15:30', 'inbound', 'Tenho três gravuras de 40 × 60 cm e queria molduras iguais, com vidro antirreflexo.'],
                [-1, '15:31', 'ai', "Olá, Henrique! Aqui é {$ai}, assistente virtual do ateliê. Anotado: vou passar para a equipe montar o orçamento das três."],
                [-1, '15:32', 'handoff', "RESUMO DO ATENDIMENTO\n💬 Contexto: três gravuras de 40 × 60 cm, molduras iguais com vidro antirreflexo.\n🎯 Motivo da passagem: orçamento"],
            ]],
            ['contact' => ['Lívia Antunes', '+5541990000103'], 'steps' => [
                [-2, '11:00', 'inbound', 'Oi! Preciso emoldurar um diploma até sexta, dá tempo?'],
                [-2, '11:01', 'ai', "Oi, Lívia! Aqui é {$ai}, assistente virtual do ateliê. Vou chamar a equipe para confirmar o prazo."],
                [-2, '11:02', 'handoff', "RESUMO DO ATENDIMENTO\n💬 Contexto: moldura de diploma com entrega até sexta.\n🎯 Motivo da passagem: prazo\n⚡ Urgência: alta"],
                [-2, '11:20', 'accept', 'bruna'],
                [-2, '11:21', 'agent', 'bruna', 'Oi, Lívia! Aqui é a Bruna. Dá tempo sim: a moldura de diploma fica R$ 140,00 e sai na quinta.'],
                [-2, '11:40', 'inbound', 'Que bom! Posso levar o diploma amanhã cedo?'],
            ]],
            ['contact' => ['Samuel Brito', '+5541990000104'], 'steps' => [
                [-30, '09:00', 'inbound', 'Quanto custa emoldurar uma camisa de time autografada?'],
                [-30, '09:01', 'ai', "Olá, Samuel! Aqui é {$ai}, assistente virtual do ateliê. Fazemos caixa de acrílico para camisas. Vou passar para a equipe."],
                [-30, '09:02', 'handoff', "RESUMO DO ATENDIMENTO\n💬 Contexto: moldura para camisa de time autografada.\n🎯 Motivo da passagem: orçamento"],
                [-30, '09:30', 'accept', 'bruna'],
                [-30, '09:31', 'agent', 'bruna', 'Samuel, a caixa de acrílico com fundo de veludo fica R$ 390,00.'],
                [-29, '17:00', 'close', 'bruna', 'Contratou', 'Caixa de acrílico para camisa autografada, R$ 390. Contratou e retirou no ateliê.'],
                [-1, '18:20', 'inbound', 'Voltei! Agora quero emoldurar a foto do dia da final.'],
                [-1, '18:20', 'ai', 'Que bom te ver de novo, Samuel! Qual o tamanho da foto?'],
            ]],
            ['contact' => ['Débora Luz', '+5541990000105'], 'steps' => [
                [-4, '14:00', 'inbound', 'Boa tarde! Quero um espelho redondo de 80 cm com moldura dourada.'],
                [-4, '14:01', 'ai', "Boa tarde, Débora! Aqui é {$ai}, assistente virtual do ateliê. Vou passar o seu pedido para a equipe."],
                [-4, '14:02', 'handoff', "RESUMO DO ATENDIMENTO\n💬 Contexto: espelho redondo de 80 cm com moldura dourada.\n🎯 Motivo da passagem: orçamento"],
                [-4, '14:30', 'accept', 'bruna'],
                [-4, '14:31', 'agent', 'bruna', 'Oi, Débora! O espelho de 80 cm com moldura dourada fica R$ 520,00, com entrega.'],
                [-4, '15:00', 'inbound', 'Fechado, pode fazer!'],
                [-3, '08:30', 'move', 'LOGISTICA'],
                [-3, '08:35', 'agent', 'bruna', 'Bom dia, Débora! A entrega do espelho está marcada para sábado de manhã.'],
            ]],
        ];
    }

    /**
     * More leads spread across the stages; some of them with closed conversations behind.
     *
     * @return list<array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}>
     */
    private function extraScripts(): array
    {
        $ai = $this->aiName;

        return [
            // SDR: cinco leads com a IA, dois deles retornando
            ['contact' => ['Beatriz Nunes', '+5511990000007'], 'steps' => [
                ...$this->oldQuoted(-90, 'Preciso de um painel para a TV da sala, com rack embaixo.', 'sara', 'Painel de 2,20 m com rack suspenso: R$ 1.380,00 com montagem.', 'Contratou', 'Painel de TV de 2,20 m com rack suspenso por R$ 1.380. Contratou e a montagem foi feita.'),
                ...$this->sdrOpen(-1, "Oi, {$ai}! Sou eu de novo. Dessa vez preciso de uma sapateira para o corredor de entrada.", 'Que bom te ver de novo, Beatriz! Sapateira para o corredor, anotado. Quais as medidas do espaço?'),
            ]],
            ['contact' => ['Thiago Barros', '+5511990000008'], 'steps' => [
                ...$this->oldUnanswered(-45, 'Quanto custa uma bancada de escritório?', 'Sem resposta', 'Perguntou o valor de uma bancada de escritório. A assistente virtual pediu medidas e prazo; não respondeu.'),
                ...$this->sdrOpen(-2, 'Voltei! Agora é certo: bancada de 1,80 m, entrega até o dia 22, em Monte Claro.', 'Perfeito, Thiago! Bancada de 1,80 m até o dia 22, em Monte Claro. Vai ter gavetas ou só o tampo?'),
            ]],
            ['contact' => ['Larissa Campos', '+5521990000009'], 'steps' => [
                ...$this->sdrOpen(-1, 'Boa tarde! Vocês entregam e montam em Porto Sereno?', "Boa tarde, Larissa! Aqui é {$ai}, assistente virtual da loja. Entregamos sim. Qual móvel você procura e para quando?"),
                [-1, '14:12', 'inbound', 'Um beliche com escrivaninha, para o dia 30.'],
            ]],
            ['contact' => ['Marcelo Dias', '+5511990000010'], 'steps' => [
                ...$this->sdrOpen(0, 'Preciso de um balcão de recepção para a clínica, com urgência.', "Olá, Marcelo! Aqui é {$ai}, assistente virtual da loja. Fazemos balcões sob medida. Qual a largura do espaço e a data de inauguração?"),
            ]],
            ['contact' => ['Fernanda Lopes', '+5531990000011'], 'steps' => [
                ...$this->sdrOpen(-3, 'Oi! Quero um orçamento para adaptar o quarto da minha mãe, com móveis mais baixos.', "Oi, Fernanda! Aqui é {$ai}, assistente virtual da loja. Fazemos projetos adaptados. Quais móveis e quais as medidas do quarto?"),
                [-3, '09:20', 'inbound', 'Cama, criado-mudo e um armário de 2 m, tudo com puxadores grandes.'],
                [-3, '09:21', 'ai', 'Anotado: cama, criado-mudo e armário de 2 m, com puxadores grandes. Nosso trabalho é sob medida, com projeto e montagem; os valores ficam acima dos de móveis prontos. Tudo bem seguirmos?'],
            ]],

            // ATENDIMENTO: seis leads entregues pela IA; três retornos
            ['contact' => ['Gustavo Reis', '+5511990000012'], 'steps' => [
                ...$this->oldQuoted(-150, 'Uma estante para livros, 2 m de largura.', 'marina', 'Estante de 2 m com cinco prateleiras: R$ 420,00.', 'Contratou', 'Estante de 2 m com cinco prateleiras por R$ 420. Contratou.'),
                ...$this->oldQuoted(-75, 'Preciso de um closet completo para o quarto.', 'sara', 'Closet em U com portas de vidro: R$ 1.650,00.', 'Preço', 'Closet em U com portas de vidro, R$ 1.650. Achou caro.'),
                ...$this->pendingAtend(-1, 'Oi! Vocês fazem armário para área de serviço? Preciso até sábado.', 'Armário para área de serviço até sábado. Lead recorrente, já contratou antes.'),
            ]],
            ['contact' => ['Renata Souza', '+5511990000013'], 'steps' => [
                ...$this->oldUnanswered(-200, 'Qual o valor de uma cômoda?', 'Sem resposta', 'Perguntou valor de cômoda; não respondeu às perguntas da assistente virtual.'),
                ...$this->activeAtend(-2, 'Preciso de uma cômoda de 1,20 m com seis gavetas, para quinta.', 'Cômoda de 1,20 m com seis gavetas, entrega na quinta.', 'marina', 'Oi, Renata! A cômoda de 1,20 m com seis gavetas fica R$ 590,00, entregue montada.'),
            ]],
            ['contact' => ['Paulo Henrique', '+5521990000014'], 'steps' => [
                ...$this->oldQuoted(-60, 'Uma mesa de reunião para oito lugares.', 'lucas', 'Mesa de reunião de 2,40 m: R$ 280,00 por lugar.', 'Duplicado', 'Pedido repetido de outro contato da mesma empresa. Fechado como duplicado.'),
                ...$this->activeAtend(-3, 'Oi, preciso mobiliar três salas do escritório novo até o dia 15.', 'Três salas de escritório para mobiliar até o dia 15. Cliente corporativo.', 'lucas', 'Paulo, boa tarde! Lucas aqui. Para as três salas, com mesas, armários e montagem, o pacote fica R$ 3.900,00.'),
                [-3, '16:40', 'inbound', 'Pode enviar a proposta formal por e-mail?'],
            ]],
            ['contact' => ['Carla Mendes', '+5511990000015'], 'steps' => [
                ...$this->pendingAtend(-1, 'Boa noite! Preciso trocar a porta de um armário que quebrou, amanhã se possível.', 'Troca de porta de armário para amanhã. Urgente.'),
            ]],
            ['contact' => ['André Luiz', '+5511990000016'], 'steps' => [
                ...$this->activeAtend(-4, 'Quero um móvel para a lavanderia, com espaço para a máquina.', 'Móvel de lavanderia com nicho para a máquina.', 'sara', 'Oi, André! O móvel com nicho e dois armários superiores fica R$ 1.150,00.'),
                [-4, '11:30', 'inbound', 'Tem desconto se eu fechar a lavanderia e o banheiro?'],
            ]],
            ['contact' => ['Sofia Martins', '+5511990000017'], 'steps' => [
                ...$this->activeAtend(-2, 'Preciso de dez bancadas iguais para uma sala de aula.', 'Dez bancadas iguais para sala de aula.', 'marina', 'Oi, Sofia! Cada bancada de 1,20 m fica R$ 78,00 no lote de dez.'),
            ]],

            // LOGÍSTICA: cinco contratados; um retorno
            ['contact' => ['Diego Fonseca', '+5511990000018'], 'steps' => [
                ...$this->oldQuoted(-110, 'Uma prateleira para a garagem.', 'marina', 'Prateleira reforçada de 1,50 m: R$ 190,00.', 'Contratou', 'Prateleira reforçada de 1,50 m por R$ 190. Contratou e instalada.'),
                ...$this->logistica(-6, 'Oi! Preciso de mais uma prateleira igual à da outra vez, para sexta.', 'Mais uma prateleira de garagem para sexta. Cliente recorrente.', 'marina', 'Oi, Diego! Mesmo valor de antes, R$ 190,00. Confirmo?', 'Confirmado, pode fechar!'),
            ]],
            ['contact' => ['Helena Castro', '+5511990000019'], 'steps' => [
                ...$this->logistica(-5, 'Preciso de um gabinete para o banheiro, entrega no domingo.', 'Gabinete de banheiro, entrega no domingo.', 'sara', 'Oi, Helena! Gabinete de 80 cm com espelheira: R$ 260,00.', 'Fechado! Já paguei pelo link.'),
            ]],
            ['contact' => ['Rodrigo Alves', '+5511990000020'], 'steps' => [
                ...$this->logistica(-7, 'Quero uma poltrona-baú para o quarto dos meus pais, para quarta.', 'Poltrona-baú para quarta, casal de idosos.', 'lucas', 'Rodrigo, a poltrona-baú com assento mais alto fica R$ 240,00, e a equipe posiciona no quarto.', 'Perfeito, pode confirmar.'),
            ]],
            ['contact' => ['Vanessa Lima', '+5521990000021'], 'steps' => [
                ...$this->logistica(-4, 'Um aparador para o corredor, entrega na segunda.', 'Aparador para corredor, entrega na segunda.', 'marina', 'Oi, Vanessa! Aparador de 1,10 m: R$ 320,00.', 'Ótimo, fechado.'),
            ]],
            ['contact' => ['Bruno Teixeira', '+5511990000022'], 'steps' => [
                ...$this->logistica(-3, 'Preciso de dois balcões para um estande de feira na quinta.', 'Dois balcões para estande de feira na quinta.', 'lucas', 'Bruno, dois balcões de 1,50 m com portas: R$ 1.280,00.', 'Aprovado pela diretoria, pode seguir.'),
            ]],

            // PÓS-VENDA: quatro atendimentos concluídos; um retorno
            ['contact' => ['Aline Ribeiro', '+5511990000023'], 'steps' => [
                ...$this->oldQuoted(-130, 'Uma cabeceira estofada para cama de casal.', 'sara', 'Cabeceira estofada de 1,60 m: R$ 520,00.', 'Contratou', 'Cabeceira estofada de 1,60 m, R$ 520. Contratou.'),
                ...$this->posVenda(-9, 'Quero dois criados-mudos combinando com a cabeceira, para terça.', 'Dois criados-mudos para terça. Cliente recorrente.', 'sara', 'Oi, Aline! O par de criados-mudos fica R$ 260,00.', 'Fechado!', 'Aline, tudo certo com a entrega de hoje? Pode avaliar de 1 a 5?', 'Nota 5, equipe super atenciosa!'),
            ]],
            ['contact' => ['Caio Monteiro', '+5511990000024'], 'steps' => [
                ...$this->posVenda(-8, 'Preciso de um rack para a sala antes do jogo de sábado.', 'Rack para sala, entrega até sábado.', 'marina', 'Oi, Caio! Rack de 1,80 m com duas portas: R$ 380,00.', 'Pode fechar.', 'Caio, como ficou o rack na sala? Avalia de 1 a 5?', 'Nota 4. A entrega atrasou um pouco, mas a montagem ficou ótima.'),
            ]],
            ['contact' => ['Priscila Andrade', '+5531990000025'], 'steps' => [
                ...$this->posVenda(-10, 'Uma penteadeira com espelho, para presente.', 'Penteadeira com espelho, para presente.', 'lucas', 'Priscila, penteadeira de 90 cm com espelho: R$ 230,00.', 'Fechado, obrigada!', 'Priscila, tudo certo com a penteadeira? Nota de 1 a 5?', 'Nota 5!'),
            ]],
            ['contact' => ['Leandro Costa', '+5511990000026'], 'steps' => [
                ...$this->posVenda(-7, 'Armários para a copa do escritório.', 'Armários para copa de escritório.', 'sara', 'Oi, Leandro! Conjunto de armários para a copa: R$ 980,00.', 'Aprovado.', 'Leandro, como ficou a copa depois da montagem?', 'Excelente, vamos fazer a recepção mês que vem.'),
            ]],

            // Só histórico fechado: quatro contatos sem conversa aberta
            ['contact' => ['Tatiana Moraes', '+5511990000027'], 'steps' => [
                ...$this->oldQuoted(-20, 'Um nicho para o quarto do bebê.', 'marina', 'Trio de nichos com instalação: R$ 300,00.', 'Contratou', 'Trio de nichos para quarto de bebê, R$ 300. Contratou e instalado.'),
            ]],
            ['contact' => ['Igor Pereira', '+5511990000028'], 'steps' => [
                ...$this->oldUnanswered(-35, 'Vcs entregam em Serra Azul?', 'Fora da área', 'Perguntou por entrega em Serra Azul. Fora da área atendida.'),
            ]],
            ['contact' => ['Natália Freitas', '+5521990000029'], 'steps' => [
                ...$this->oldQuoted(-180, 'Uma mesa de cabeceira.', 'lucas', 'Mesa de cabeceira com gaveta: R$ 260,00.', 'Contratou', 'Mesa de cabeceira com gaveta, R$ 260. Contratou.'),
                ...$this->oldQuoted(-40, 'Uma cristaleira para a sala de jantar.', 'sara', 'Cristaleira de 1,20 m com portas de vidro: R$ 1.900,00.', 'Preço', 'Cristaleira de 1,20 m, R$ 1.900. Achou caro.'),
            ]],
            ['contact' => ['Otávio Ramos', '+5511990000030'], 'steps' => [
                ...$this->oldQuoted(-250, 'Uma prateleira para a cozinha.', 'marina', 'Prateleira de 1 m: R$ 190,00.', 'Contratou', 'Prateleira de cozinha, R$ 190. Contratou.'),
                ...$this->oldQuoted(-160, 'Um banco-baú para a varanda.', 'sara', 'Banco-baú de 1,40 m: R$ 320,00.', 'Contratou', 'Banco-baú para varanda, R$ 320. Contratou.'),
                ...$this->oldUnanswered(-25, 'Tem como montar um móvel hoje à noite?', 'Sem resposta', 'Pediu montagem para a mesma noite; a assistente virtual pediu o móvel e o endereço e não houve resposta.'),
            ]],
        ];
    }

    /**
     * A closed conversation that went through the team: lead, AI, handoff, quote and closing.
     *
     * @return list<list<mixed>>
     */
    private function oldQuoted(int $day, string $ask, string $attendant, string $reply, string $reason, string $summary): array
    {
        return [
            [$day, '10:00', 'inbound', $ask],
            [$day, '10:01', 'ai', "Olá! Aqui é {$this->aiName}, assistente virtual da loja. Me conta as medidas, a cidade e o prazo, que eu encaminho para a equipe."],
            [$day, '10:02', 'handoff', "RESUMO DO ATENDIMENTO\n💬 Contexto: {$ask}\n🎯 Motivo da passagem: orçamento"],
            [$day, '10:30', 'accept', $attendant],
            [$day, '10:31', 'agent', $attendant, $reply],
            [$day + 1, '09:00', 'close', $attendant, $reason, $summary],
        ];
    }

    /**
     * A closed conversation that never got past the AI.
     *
     * @return list<list<mixed>>
     */
    private function oldUnanswered(int $day, string $ask, string $reason, string $summary): array
    {
        return [
            [$day, '18:00', 'inbound', $ask],
            [$day, '18:00', 'ai', "Olá! Aqui é {$this->aiName}, assistente virtual da loja. Para eu te ajudar, me conta o móvel, as medidas e o prazo?"],
            [$day + 2, '09:00', 'close', 'marina', $reason, $summary],
        ];
    }

    /** @return list<list<mixed>> */
    private function sdrOpen(int $day, string $ask, string $aiReply): array
    {
        return [
            [$day, '09:00', 'inbound', $ask],
            [$day, '09:00', 'ai', $aiReply],
        ];
    }

    /** @return list<list<mixed>> */
    private function pendingAtend(int $day, string $ask, string $note): array
    {
        return [
            ...$this->sdrOpen($day, $ask, "Olá! Aqui é {$this->aiName}, assistente virtual da loja. Anotado! Nosso trabalho é sob medida, com projeto e montagem; os valores ficam acima dos de móveis prontos. Vou passar para a equipe preparar o orçamento."),
            [$day, '09:02', 'handoff', "RESUMO DO ATENDIMENTO\n💬 Contexto: {$note}\n🎯 Motivo da passagem: orçamento"],
        ];
    }

    /** @return list<list<mixed>> */
    private function activeAtend(int $day, string $ask, string $note, string $attendant, string $reply): array
    {
        return [
            ...$this->pendingAtend($day, $ask, $note),
            [$day, '09:40', 'accept', $attendant],
            [$day, '09:41', 'agent', $attendant, $reply],
        ];
    }

    /** @return list<list<mixed>> */
    private function logistica(int $day, string $ask, string $note, string $attendant, string $reply, string $confirmation): array
    {
        return [
            ...$this->activeAtend($day, $ask, $note, $attendant, $reply),
            [$day, '10:15', 'inbound', $confirmation],
            [$day, '10:20', 'agent', $attendant, 'Pedido fechado! Vou te passar para a logística combinar a entrega e a montagem.'],
            [$day + 1, '08:00', 'move', 'LOGISTICA'],
            [$day + 1, '08:05', 'agent', $attendant, 'Bom dia! A equipe de montagem está confirmada e manda mensagem 30 minutos antes de chegar.'],
        ];
    }

    /** @return list<list<mixed>> */
    private function posVenda(int $day, string $ask, string $note, string $attendant, string $reply, string $confirmation, string $followUp, string $feedback): array
    {
        return [
            ...$this->logistica($day, $ask, $note, $attendant, $reply, $confirmation),
            [$day + 3, '19:00', 'move', 'POS-VENDA'],
            [$day + 3, '19:05', 'agent', $attendant, $followUp],
            [$day + 3, '19:30', 'inbound', $feedback],
        ];
    }

    /**
     * The returning contact: three closed conversations and a long open one, handed between attendants.
     *
     * @return array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}
     */
    private function longScript(): array
    {
        $ai = $this->aiName;

        return [
            'contact' => ['Mariana Teixeira', '+5511990000001'],
            'steps' => [
                // 1ª conversa: mesa de escritório, contratou
                [-200, '09:10', 'inbound', 'Oi! Preciso de uma mesa de escritório de 1,40 m com duas gavetas, para entregar na próxima terça.'],
                [-200, '09:10', 'ai', "Olá! Aqui é {$ai}, assistente virtual da loja. Anotado: mesa de 1,40 m, duas gavetas, entrega na terça. Vou passar para a equipe fechar o valor."],
                [-200, '09:11', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: mesa de escritório de 1,40 m, entrega na terça.\n📊 Duas gavetas, montagem no local.\n🎯 Motivo da passagem: orçamento\n⚡ Urgência: média"],
                [-200, '09:40', 'accept', 'marina'],
                [-200, '09:41', 'agent', 'marina', 'Oi, Mariana! A mesa de 1,40 m com duas gavetas fica R$ 260,00. Posso fechar o pedido?'],
                [-200, '10:02', 'inbound', 'Pode sim! Pago no PIX.'],
                [-200, '10:05', 'agent', 'marina', 'Pedido fechado! A equipe leva a mesa na terça e monta na hora.'],
                [-198, '18:00', 'close', 'marina', 'Contratou', 'Mesa de escritório de 1,40 m com duas gavetas por R$ 260, entrega e montagem na terça. Pagou no PIX e o serviço foi executado.'],
                // 2ª conversa: pediu valor de closet, achou caro
                [-120, '15:20', 'inbound', "Oi, {$ai}! Quanto fica um closet para o quarto de casal?"],
                [-120, '15:20', 'ai', 'Oi, Mariana! Que legal! Me conta as medidas do espaço e o acabamento que você imagina?'],
                [-120, '15:25', 'inbound', 'É um vão de 3 m por 2 m, queria portas de vidro e iluminação interna.'],
                [-120, '15:26', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: closet para quarto de casal.\n📊 Vão de 3 m × 2 m, portas de vidro e iluminação interna.\n🎯 Motivo da passagem: orçamento\n⚡ Urgência: baixa"],
                [-120, '16:00', 'accept', 'sara'],
                [-120, '16:02', 'agent', 'sara', 'Oi, Mariana! O closet com portas de vidro e iluminação interna fica R$ 1.900,00, com montagem.'],
                [-120, '16:30', 'inbound', 'Nossa, é mais do que eu imaginava. Vou ver outras opções, obrigada!'],
                [-119, '10:00', 'close', 'sara', 'Preço', 'Pediu valor de closet para quarto de casal (vão de 3 m × 2 m, portas de vidro, iluminação interna). Orçado em R$ 1.900; achou caro e foi procurar outras opções.'],
                // 3ª conversa: só uma pergunta, sem retorno
                [-60, '20:10', 'inbound', 'Vocês entregam em Porto Sereno?'],
                [-60, '20:10', 'ai', 'Oi, Mariana! Entregamos sim, em toda a região. Qual seria o móvel e para quando?'],
                [-58, '09:00', 'close', 'marina', 'Sem resposta', 'Perguntou se entregamos em Porto Sereno. A assistente virtual confirmou e pediu o móvel e o prazo; não respondeu mais.'],
                // 4ª conversa (aberta): apartamento inteiro
                [-14, '22:58', 'inbound', "Boa noite! Tudo bem?\n\nGostaria de solicitar um orçamento de móveis planejados para o meu apartamento novo.\n\nSão três ambientes: cozinha, quarto de casal e sala. As chaves saem no começo do mês que vem."],
                [-14, '22:59', 'inbound', 'Tenho duas dúvidas: vocês já fizeram apartamentos inteiros? E quanto tempo leva entre o projeto e a montagem?'],
                [-14, '22:59', 'ai', "Olá! Aqui é {$ai}, assistente virtual da loja. Obrigada por compartilhar os detalhes do seu apartamento."],
                [-14, '22:59', 'ai', 'Temos bastante experiência com projetos de apartamentos completos, sempre com um projeto único para todos os ambientes.'],
                [-14, '22:59', 'ai', 'Sobre o prazo: depois do projeto aprovado, a produção leva cerca de 30 dias e a montagem é marcada em seguida.'],
                [-14, '23:00', 'ai', "Para preparar o orçamento, preciso confirmar algumas informações:\n- As medidas aproximadas de cada ambiente\n- A data em que você recebe as chaves\n- O acabamento que você prefere\n- Se já existe algum móvel que vai ficar"],
                [-14, '23:01', 'inbound', "Cozinha de 2,60 m, quarto com parede de 3 m e sala com parede de 3,40 m.\nRecebo as chaves no dia 6.\nAcabamento amadeirado claro.\nNenhum móvel antigo."],
                [-14, '23:01', 'ai', 'Perfeito! Vou recapitular para garantir que está tudo certo:'],
                [-14, '23:01', 'ai', "📋 Resumo da sua necessidade:\n- Serviço: móveis planejados para o apartamento inteiro\n- Ambientes: cozinha, quarto de casal e sala\n- Medidas: 2,60 m, 3 m e 3,40 m de parede\n- Chaves: dia 6\n- Acabamento: amadeirado claro\n- Móveis antigos: nenhum\n\nEstá correto?"],
                [-14, '23:01', 'inbound', 'Correto'],
                [-14, '23:02', 'ai', 'Ótimo! Vou te direcionar para o nosso time humano, que vai preparar o orçamento detalhado. Pode haver um pequeno tempo de espera devido à alta demanda. 😊'],
                [-14, '23:02', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: orçamento de móveis planejados para apartamento novo, três ambientes.\n📊 Cozinha de 2,60 m, quarto de 3 m e sala de 3,40 m; chaves no dia 6; acabamento amadeirado claro.\n🎯 Motivo da passagem: orçamento e condições de pagamento\n⚡ Urgência: média"],
                [-13, '08:10', 'accept', 'marina'],
                [-13, '08:10', 'agent', 'marina', 'Olá, Mariana! Tudo bem? Me chamo Marina e vou dar continuidade ao seu atendimento.'],
                [-13, '08:10', 'agent', 'marina', 'Vi aqui que você tem interesse em um orçamento para o apartamento inteiro.'],
                [-13, '08:11', 'agent', 'marina', "Como funciona:\n\nNosso trabalho é 100% sob medida: um projetista desenha cada ambiente e você aprova antes da produção.\n\nTrabalhamos com três linhas de acabamento, todas com garantia."],
                [-13, '08:18', 'agent', 'marina', "ORÇAMENTO\n\nApartamento completo: cozinha, quarto de casal e sala\nAcabamento: amadeirado claro\nInclui projeto, entrega e montagem\n\nR$ 520,00 por metro linear\nTOTAL DOS TRÊS AMBIENTES: R$ 4.680,00\n\nPagamento via PIX ou cartão de crédito."],
                [-13, '08:18', 'agent', 'marina', 'Fechando agora você garante o valor da tabela deste mês. 😉'],
                [-13, '08:19', 'agent', 'marina', 'Após o pagamento, enviamos o contrato digital para assinatura e o setor de logística assume a organização.'],
                [-13, '09:02', 'inbound', 'Obrigada! Vou conversar com meu namorado e retorno.'],
                [-13, '09:03', 'agent', 'marina', 'Combinado, Mariana! Fico à disposição.'],
                [-7, '15:53', 'inbound', 'Boa tarde! O orçamento ainda está válido? Quais as condições no cartão?'],
                [-7, '15:55', 'inbound', 'E consigo definir o dia da montagem mais perto da entrega das chaves?'],
                [-7, '16:40', 'transfer', 'sara'],
                [-7, '16:44', 'agent', 'sara', 'Olá, Mariana! Boa tarde, aqui é a Sara.'],
                [-7, '16:44', 'agent', 'sara', 'Desculpe a demora, hoje a procura está bem alta.'],
                [-7, '16:50', 'inbound', 'Sem problemas'],
                [-7, '16:53', 'agent', 'sara', 'Sim, o orçamento continua válido.'],
                [-7, '16:53', 'agent', 'sara', 'No cartão de crédito é possível parcelar em até 5x sem juros.'],
                [-7, '16:54', 'agent', 'sara', 'E sim, o dia da montagem pode ser definido mais perto da data, com a logística.'],
                [-7, '16:55', 'agent', 'sara', '⏳ Pedimos apenas um prazo mínimo de 48h para mudanças de data, para a equipe se planejar.'],
                [-7, '17:01', 'inbound', 'Perfeito, muito obrigada! Vou decidir e retorno.'],
                [-7, '17:04', 'agent', 'sara', 'Só fique atenta: a tabela deve mudar em breve e a agenda de montagem do mês está quase cheia.'],
                [-7, '17:08', 'inbound', 'Ok!'],
                [-7, '17:12', 'agent', 'sara', '💙'],
                [-2, '11:17', 'inbound', 'Oi, bom dia!'],
                [-2, '11:17', 'inbound', 'Quero fechar o orçamento da semana passada.'],
                [-2, '12:11', 'agent', 'sara', 'Bom dia, Mariana! Que ótimo!'],
                [-2, '12:11', 'agent', 'sara', 'Qual será a forma de pagamento?'],
                [-2, '12:38', 'inbound', 'Cartão em 3x é sem juros?'],
                [-2, '12:45', 'agent', 'sara', 'Isso, até 5x sem juros no cartão.'],
                [-2, '12:45', 'agent', 'sara', 'Me passa seu e-mail para eu gerar o link de pagamento?'],
                [-2, '12:47', 'inbound', 'mariana.teixeira@example.com'],
                [-2, '12:57', 'agent', 'sara', "Aqui está o link de pagamento: https://pagamento.example.com/loja/pedido-demo\n\nDepois do pagamento, nos envie o comprovante para seguirmos com o contrato."],
                [-2, '13:16', 'inbound', 'Pagamento feito! Segue o comprovante.'],
                [-2, '13:22', 'agent', 'sara', 'Muito obrigada pela confiança! Faremos o possível para que o apartamento fique incrível. 😁'],
                [-2, '13:22', 'agent', 'sara', 'Para a nota fiscal, preciso do nome completo, documento, e-mail e endereço do contratante.'],
                [-2, '13:29', 'inbound', 'Enviei os dados por e-mail, tudo bem?'],
                [-2, '13:34', 'agent', 'sara', 'Tudo certo, recebi! Agora vou te passar para o setor responsável pelo contrato e pela logística.'],
                [-2, '13:35', 'agent', 'sara', 'Pedimos um prazo de até 48h para o retorno do setor, combinado?'],
                [-2, '13:35', 'inbound', 'Ok!'],
                [-2, '13:38', 'agent', 'sara', 'Obrigada, Mariana! Uma ótima mudança! 💙'],
                [-1, '00:47', 'transfer', 'lucas'],
                [-1, '00:47', 'move', 'LOGISTICA'],
                [-1, '10:46', 'agent', 'lucas', 'Bom dia, Mariana! Seja bem-vinda 😃'],
                [-1, '10:48', 'agent', 'lucas', 'Enviei o contrato digital por e-mail. Em seguida mando a agenda de medição, onde combinaremos os detalhes.'],
                [-1, '11:14', 'agent', 'lucas', 'https://agenda.example.com/medicao-demo'],
                [-1, '11:50', 'inbound', 'Maravilha, obrigada!'],
                [-1, '11:56', 'inbound', 'O dia da medição eu escolho na agenda ou por aqui?'],
                [-1, '16:16', 'agent', 'lucas', 'Oi, Mariana! O dia e o horário você escolhe na agenda, combinado?'],
                [-1, '16:21', 'inbound', 'Ok, obrigada!'],
            ],
        ];
    }
}
