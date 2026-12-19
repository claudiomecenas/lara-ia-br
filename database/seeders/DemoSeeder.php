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
use App\Enums\AiKnowledgeStatus;
use App\Enums\MessageKind;
use App\Models\AiKnowledge;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\Stage;
use App\Models\User;
use App\Support\InboundWhatsappMessage;
use App\Support\InitialContent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Local-only sample data: Seu Transfer attendants and fictional transfer conversations.
 */
class DemoSeeder extends Seeder
{
    private const string AI_NAME = 'Bela';

    /** @var array<string, User> */
    private array $users = [];

    /**
     * Real "today", captured before any time travel so day offsets do not compound.
     */
    private CarbonImmutable $baseDay;

    public function run(): void
    {
        app(InitialContent::class)->install();

        $this->loadUsers();
        $this->quickMessages();
        $this->aiKnowledge();

        if (Contact::query()->where('phone', '+5511990000001')->exists()) {
            return;
        }

        $this->baseDay = CarbonImmutable::today();

        try {
            foreach ($this->scripts() as $script) {
                $this->play($script);
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    /**
     * Example quick messages for the bolt of the Chat; invented texts, created once by title.
     */
    private function quickMessages(): void
    {
        $examples = [
            'Boas-vindas' => "Olá! Aqui é da Seu Transfer.\nComo podemos ajudar na sua viagem?",
            'Formas de pagamento' => 'Aceitamos Pix e cartão de crédito. O pagamento é feito na confirmação da reserva.',
            'Pedido de dados da viagem' => "Para montar o seu orçamento, preciso de:\n- data e horário\n- endereço de origem e de destino\n- número de passageiros e de malas",
        ];

        foreach ($examples as $title => $body) {
            QuickMessage::query()->firstOrCreate(['title' => $title], ['body' => $body, 'is_active' => true, 'created_by_user_id' => null]);
        }
    }

    /**
     * Example knowledge the team taught the AI: a festival and the cruise season; created once by title.
     */
    private function aiKnowledge(): void
    {
        $examples = [
            'Primavera Sound' => [
                'keywords' => 'primavera sound, primavera, PS, festival primavera',
                'content' => "Festival de música no Autódromo de Interlagos, em São Paulo. Não pergunte onde é.\nÉ ida e volta: a volta costuma ser de madrugada, depois do último show, com horário a combinar.\nSem malas.",
            ],
            'Temporada de cruzeiros' => [
                'keywords' => 'cruzeiro, navio, porto de santos, embarque no navio',
                'content' => "Os cruzeiros da temporada saem do Porto de Santos (Terminal de Passageiros Concais), no litoral de São Paulo. Não pergunte de onde sai o navio.\nOs passageiros levam muitas malas: pergunte sempre quantas e de que tamanho.\nPergunte o nome do navio e o horário de embarque marcado no voucher.",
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
     * The attendants the scripts refer to, created by the initial content migration.
     */
    private function loadUsers(): void
    {
        $emails = [
            'aliah' => 'aliah@seutransfer.com.br',
            'ingrid' => 'ingrid@seutransfer.com.br',
            'felipe' => 'felipe@seutransfer.com.br',
            'claudio' => 'mecenas@seutransfer.com.br',
        ];

        foreach ($emails as $key => $email) {
            $this->users[$key] = User::query()->where('email', $email)->firstOrFail();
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
                'ai' => app(RecordAiMessage::class)->handle($conversation, (string) $step[3], self::AI_NAME),
                'handoff' => app(HandOffFromAi::class)->handle($conversation, (string) $step[3], self::AI_NAME),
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
        return [
            $this->formulaOneScript(),
            ...$this->extraScripts(),
            [
                'contact' => ['Rafael Moura', '+5511990000002'],
                'steps' => [
                    [-1, '21:40', 'inbound', 'Olá! Preciso de um transfer do aeroporto de Guarulhos para um hotel em Moema na próxima sexta.'],
                    [-1, '21:40', 'ai', 'Olá! Sou a Bela, assistente de atendimento da Seu Transfer. Vou te ajudar com isso!'],
                    [-1, '21:41', 'ai', 'Pode me informar o número do voo, o horário de chegada e quantas pessoas e malas serão?'],
                    [-1, '21:45', 'inbound', 'O voo chega às 6h40. Somos 3 pessoas com 4 malas grandes.'],
                    [-1, '21:46', 'ai', 'Perfeito! Para 3 pessoas e 4 malas grandes, o ideal é uma SUV ou minivan. O motorista acompanha o voo em tempo real, então não se preocupe com atrasos.'],
                    [-1, '21:50', 'audio', 'Ah, e uma das malas é um equipamento de golfe, bem comprido. Cabe na SUV?'],
                    [-1, '21:51', 'image', 'Foto das malas para vocês avaliarem o espaço'],
                    [-1, '21:52', 'ai', 'Cabe sim! A SUV leva até 4 malas grandes e o equipamento vai deitado no porta-malas. Vou te passar para a equipe fechar o valor.'],
                    [-1, '21:53', 'inbound', 'Ótimo. Qual o valor?'],
                ],
            ],
            [
                'contact' => ['Camila Rocha', '+5521990000003'],
                'steps' => [
                    [-1, '19:05', 'inbound', 'Oi! Vou me casar em dezembro e queria orçar carros para levar a noiva e os padrinhos.'],
                    [-1, '19:05', 'ai', 'Que alegria, parabéns pelo casamento! 💍 Sou a Bela, da Seu Transfer.'],
                    [-1, '19:06', 'ai', 'Pode me contar a data, os endereços de saída, da cerimônia e da festa, e quantos veículos imagina?'],
                    [-1, '19:12', 'inbound', "Dia 12/12.\nSaída de um salão em Botafogo, cerimônia numa igreja no Centro e festa em Santa Teresa.\nSeria 1 carro para a noiva e 2 para os padrinhos."],
                    [-1, '19:13', 'ai', 'Anotado! Vou passar para o nosso time preparar uma proposta especial para o seu dia. 😊'],
                    [-1, '19:13', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Camila Rocha\n💬 Contexto: casamento em 12/12 no Rio de Janeiro.\n📊 3 veículos: 1 para a noiva e 2 para os padrinhos. Salão em Botafogo → igreja no Centro → festa em Santa Teresa.\n🎯 Motivo da transferência: proposta personalizada\n⚡ Urgência: baixa"],
                ],
            ],
            [
                'contact' => ['Patrícia Lemos', '+5511990000004'],
                'steps' => [
                    [-2, '14:20', 'inbound', 'Boa tarde! Vocês fazem transfer para show no estádio?'],
                    [-2, '14:20', 'ai', 'Olá! Sou a Bela, da Seu Transfer. Fazemos sim! Qual a data do show e de onde vocês sairiam?'],
                    [-2, '14:25', 'inbound', 'Sábado que vem, saindo de Alphaville. Somos 4 amigas.'],
                    [-2, '14:26', 'ai', 'Perfeito! Vou te passar para uma especialista finalizar o orçamento. 😊'],
                    [-2, '14:26', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Patrícia Lemos\n💬 Contexto: show no estádio no próximo sábado.\n📊 4 passageiras, saída de Alphaville, ida e volta.\n🎯 Motivo da transferência: orçamento\n⚡ Urgência: alta"],
                    [-2, '15:02', 'accept', 'ingrid'],
                    [-2, '15:03', 'agent', 'ingrid', 'Oi, Patrícia! Aqui é a Ingrid. Para 4 pessoas, indico uma SUV executiva. O valor ida e volta fica R$ 680,00.'],
                    [-2, '15:04', 'agent', 'ingrid', 'O motorista aguarda vocês na saída do show, num ponto combinado com antecedência.'],
                    [-1, '09:30', 'inbound', 'Fechado! Como faço o pagamento?'],
                    [-1, '09:31', 'inbound', 'Pode ser PIX?'],
                ],
            ],
            [
                'contact' => ['Eduardo Pires', '+5511990000005'],
                'steps' => [
                    [-6, '10:00', 'inbound', 'Bom dia! Preciso de um carro à disposição por um dia inteiro para reuniões na cidade.'],
                    [-6, '10:01', 'ai', 'Bom dia! Sou a Bela, da Seu Transfer. Temos o serviço à disposição, com motorista exclusivo pelo período contratado. Qual a data e o horário?'],
                    [-6, '10:05', 'inbound', 'Quinta, das 8h às 18h, saindo do Itaim.'],
                    [-6, '10:06', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Eduardo Pires\n💬 Contexto: carro à disposição por 10 horas para reuniões.\n📊 Quinta-feira, 8h às 18h, saída do Itaim Bibi.\n🎯 Motivo da transferência: orçamento corporativo\n⚡ Urgência: média"],
                    [-6, '10:30', 'accept', 'felipe'],
                    [-6, '10:31', 'agent', 'felipe', 'Bom dia, Eduardo! Felipe aqui. O pacote de 10 horas com sedan executivo fica R$ 1.150,00.'],
                    [-6, '10:40', 'inbound', 'Perfeito, pode reservar.'],
                    [-6, '10:41', 'agent', 'felipe', 'Reservado! O motorista estará no Itaim às 7h50.'],
                    [-2, '19:10', 'move', 'POS-VENDA'],
                    [-2, '19:12', 'agent', 'felipe', 'Eduardo, tudo certo com o serviço de hoje? Pode avaliar nosso atendimento de 1 a 5?'],
                    [-2, '19:40', 'inbound', 'Nota 5! Motorista excelente.'],
                    [-2, '19:41', 'agent', 'felipe', 'Muito obrigado! 💙'],
                ],
            ],
            [
                'contact' => ['Juliana Castro', '+5531990000006'],
                'steps' => [
                    [-10, '08:00', 'inbound', 'Olá! Preciso de um transfer de Belo Horizonte para Ouro Preto no feriado.'],
                    [-10, '08:01', 'ai', 'Olá! Sou a Bela, da Seu Transfer. Claro! Quantas pessoas e qual a data?'],
                    [-10, '08:10', 'inbound', 'Duas pessoas, sábado de manhã, com retorno no domingo à tarde.'],
                    [-10, '08:11', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Juliana Castro\n💬 Contexto: viagem intermunicipal BH → Ouro Preto.\n📊 2 passageiras, ida no sábado de manhã e volta no domingo à tarde.\n🎯 Motivo da transferência: orçamento\n⚡ Urgência: baixa"],
                    [-10, '09:15', 'accept', 'aliah'],
                    [-10, '09:16', 'agent', 'aliah', 'Oi, Juliana! A viagem ida e volta fica R$ 890,00, com sedan executivo.'],
                    [-10, '09:40', 'inbound', 'Achei um pouco acima do que eu esperava. Vou pensar, obrigada.'],
                    [-10, '09:41', 'agent', 'aliah', 'Imagina! Se precisar, é só chamar. 😊'],
                    [-8, '18:00', 'close', 'aliah', 'Preço', 'Pediu orçamento BH → Ouro Preto para duas pessoas, ida sábado e volta domingo. Achou R$ 890 acima do esperado e disse que ia pensar. Sem retorno.'],
                ],
            ],
        ];
    }

    /**
     * More leads spread across the stages; some of them with closed conversations behind.
     *
     * @return list<array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}>
     */
    private function extraScripts(): array
    {
        return [
            // SDR: cinco leads com a Bela, dois deles retornando
            ['contact' => ['Beatriz Nunes', '+5511990000007'], 'steps' => [
                ...$this->oldQuoted(-90, 'Preciso de um transfer para Campos do Jordão no feriado, 4 pessoas.', 'ingrid', 'Para 4 pessoas até Campos do Jordão, SUV executiva: R$ 1.380,00 ida e volta.', 'Contratou', 'Transfer SP → Campos do Jordão no feriado, 4 passageiros, SUV por R$ 1.380. Contratou e o serviço foi executado.'),
                ...$this->sdrOpen(-1, 'Oi, Bela! Sou eu de novo. Dessa vez preciso de um carro para o aeroporto de Congonhas na sexta às 5h.', 'Que bom te ver de novo, Beatriz! Congonhas na sexta às 5h, anotado. Quantas pessoas e malas?'),
            ]],
            ['contact' => ['Thiago Barros', '+5511990000008'], 'steps' => [
                ...$this->oldUnanswered(-45, 'Quanto custa um transfer de Guarulhos para o centro?', 'Sem resposta', 'Perguntou o valor de Guarulhos → centro. A Bela pediu data e número de pessoas; não respondeu.'),
                ...$this->sdrOpen(-2, 'Voltei! Agora é certo: chego em Guarulhos dia 22 às 23h, sozinho, uma mala.', 'Perfeito, Thiago! Guarulhos → centro no dia 22 às 23h, 1 passageiro e 1 mala. Qual o endereço de destino?'),
            ]],
            ['contact' => ['Larissa Campos', '+5521990000009'], 'steps' => [
                ...$this->sdrOpen(-1, 'Boa tarde! Vocês fazem transfer do Galeão para Búzios?', 'Boa tarde, Larissa! Sou a Bela, da Seu Transfer. Fazemos sim. Qual a data e quantas pessoas?'),
                [-1, '14:12', 'inbound', 'Dia 30, somos 3 adultos e 1 criança.'],
            ]],
            ['contact' => ['Marcelo Dias', '+5511990000010'], 'steps' => [
                ...$this->sdrOpen(0, 'Preciso de carro executivo para buscar um cliente estrangeiro em Guarulhos amanhã.', 'Olá, Marcelo! Sou a Bela, da Seu Transfer. Atendemos recepção de executivos com motorista bilíngue. Qual o voo e o horário de chegada?'),
            ]],
            ['contact' => ['Fernanda Lopes', '+5531990000011'], 'steps' => [
                ...$this->sdrOpen(-3, 'Oi! Quero um orçamento para levar minha mãe ao hospital toda terça por um mês.', 'Oi, Fernanda! Sou a Bela, da Seu Transfer. Temos pacote recorrente. Qual o trajeto e o horário das consultas?'),
                [-3, '09:20', 'inbound', 'De Savassi até o Hospital Mater Dei, às 8h.'],
                [-3, '09:21', 'ai', 'Anotado: Savassi → Mater Dei, terças às 8h, por um mês. Nosso serviço é premium, com motorista fixo e carro executivo; os valores ficam acima de aplicativo e táxi. Tudo bem seguirmos?'],
            ]],

            // ATENDIMENTO: seis leads entregues pela Bela; três retornos
            ['contact' => ['Gustavo Reis', '+5511990000012'], 'steps' => [
                ...$this->oldQuoted(-150, 'Transfer para o show no Allianz Parque, 2 pessoas.', 'aliah', 'Ida e volta para o Allianz, sedan executivo: R$ 420,00.', 'Contratou', 'Show no Allianz Parque, 2 passageiros, sedan ida e volta por R$ 420. Contratou.'),
                ...$this->oldQuoted(-75, 'Preciso de carro para um casamento em Itu.', 'ingrid', 'Sedan de luxo à disposição por 8 horas: R$ 1.650,00.', 'Preço', 'Casamento em Itu, 8 h à disposição, R$ 1.650. Achou caro.'),
                ...$this->pendingAtend(-1, 'Oi! Vocês fazem transfer de Guarulhos para Santos no sábado? Somos 5.', 'Transfer Guarulhos → Santos no sábado, 5 passageiros. Lead recorrente, já contratou antes.'),
            ]],
            ['contact' => ['Renata Souza', '+5511990000013'], 'steps' => [
                ...$this->oldUnanswered(-200, 'Qual o valor para o aeroporto de Viracopos?', 'Sem resposta', 'Perguntou valor para Viracopos; não respondeu às perguntas da Bela.'),
                ...$this->activeAtend(-2, 'Preciso ir para Viracopos quinta às 6h, 2 pessoas e 3 malas.', 'Transfer SP → Viracopos quinta às 6h, 2 passageiros, 3 malas.', 'aliah', 'Oi, Renata! Para Viracopos às 6h com 3 malas, indico SUV executiva: R$ 590,00.'),
            ]],
            ['contact' => ['Paulo Henrique', '+5521990000014'], 'steps' => [
                ...$this->oldQuoted(-60, 'Transfer do Santos Dumont para a Barra.', 'felipe', 'Santos Dumont → Barra, sedan executivo: R$ 280,00.', 'Duplicado', 'Pedido repetido de outro contato da mesma empresa. Fechado como duplicado.'),
                ...$this->activeAtend(-3, 'Oi, preciso de 3 carros para uma convenção no Rio, dia 15, saindo do Copacabana Palace.', 'Convenção no Rio dia 15: 3 carros saindo do Copacabana Palace. Cliente corporativo.', 'felipe', 'Paulo, boa tarde! Felipe aqui. Para 3 sedans executivos à disposição por 6 h, o pacote fica R$ 3.900,00.'),
                [-3, '16:40', 'inbound', 'Pode enviar a proposta formal por e-mail?'],
            ]],
            ['contact' => ['Carla Mendes', '+5511990000015'], 'steps' => [
                ...$this->pendingAtend(-1, 'Boa noite! Preciso de um transfer de Guarulhos para Alphaville amanhã às 22h.', 'Transfer Guarulhos → Alphaville amanhã às 22h. Urgente.'),
            ]],
            ['contact' => ['André Luiz', '+5511990000016'], 'steps' => [
                ...$this->activeAtend(-4, 'Quero contratar um carro à disposição para um dia de reuniões em São Paulo.', 'Carro à disposição por 10 h para reuniões em SP.', 'ingrid', 'Oi, André! O pacote de 10 horas com sedan executivo fica R$ 1.150,00.'),
                [-4, '11:30', 'inbound', 'Tem desconto se eu fechar dois dias?'],
            ]],
            ['contact' => ['Sofia Martins', '+5511990000017'], 'steps' => [
                ...$this->activeAtend(-2, 'Preciso de uma van para 10 pessoas do hotel até a Expo Center Norte.', 'Van para 10 passageiros, hotel → Expo Center Norte.', 'aliah', 'Oi, Sofia! Van executiva com motorista: R$ 780,00 o trecho.'),
            ]],

            // LOGÍSTICA: cinco contratados; um retorno
            ['contact' => ['Diego Fonseca', '+5511990000018'], 'steps' => [
                ...$this->oldQuoted(-110, 'Transfer para o aeroporto de Congonhas.', 'aliah', 'Sedan executivo até Congonhas: R$ 190,00.', 'Contratou', 'Transfer até Congonhas, sedan por R$ 190. Contratou e executado.'),
                ...$this->logistica(-6, 'Oi! Preciso de novo do transfer para Congonhas, sexta às 7h.', 'Transfer para Congonhas sexta às 7h. Cliente recorrente.', 'aliah', 'Oi, Diego! Mesmo valor de antes, R$ 190,00. Confirmo?', 'Confirmado, pode reservar!'),
            ]],
            ['contact' => ['Helena Castro', '+5511990000019'], 'steps' => [
                ...$this->logistica(-5, 'Preciso de transfer de Guarulhos para Moema domingo, 2 pessoas.', 'Guarulhos → Moema domingo, 2 passageiros.', 'ingrid', 'Oi, Helena! Sedan executivo: R$ 260,00.', 'Fechado! Já paguei pelo link.'),
            ]],
            ['contact' => ['Rodrigo Alves', '+5511990000020'], 'steps' => [
                ...$this->logistica(-7, 'Quero um carro para levar meus pais ao aeroporto na quarta.', 'Transfer residência → Guarulhos na quarta, 2 idosos.', 'felipe', 'Rodrigo, sedan executivo com motorista para auxiliar com as malas: R$ 240,00.', 'Perfeito, pode confirmar.'),
            ]],
            ['contact' => ['Vanessa Lima', '+5521990000021'], 'steps' => [
                ...$this->logistica(-4, 'Transfer do Galeão para Ipanema na segunda, 3 pessoas.', 'Galeão → Ipanema segunda, 3 passageiros.', 'aliah', 'Oi, Vanessa! SUV executiva: R$ 320,00.', 'Ótimo, fechado.'),
            ]],
            ['contact' => ['Bruno Teixeira', '+5511990000022'], 'steps' => [
                ...$this->logistica(-3, 'Preciso de 2 carros para um evento corporativo no WTC na quinta.', 'Dois sedans para evento no WTC na quinta.', 'felipe', 'Bruno, dois sedans executivos à disposição por 4 h: R$ 1.280,00.', 'Aprovado pela diretoria, pode seguir.'),
            ]],

            // PÓS-VENDA: quatro atendimentos concluídos; um retorno
            ['contact' => ['Aline Ribeiro', '+5511990000023'], 'steps' => [
                ...$this->oldQuoted(-130, 'Transfer para o Rock in Rio.', 'ingrid', 'Ida e volta para o Rock in Rio: R$ 520,00.', 'Contratou', 'Rock in Rio, ida e volta, R$ 520. Contratou.'),
                ...$this->posVenda(-9, 'Quero o transfer para Guarulhos de novo, terça às 15h.', 'Transfer para Guarulhos terça às 15h. Cliente recorrente.', 'ingrid', 'Oi, Aline! Sedan executivo: R$ 260,00.', 'Fechado!', 'Aline, tudo certo com o transfer de hoje? Pode avaliar de 1 a 5?', 'Nota 5, motorista super atencioso!'),
            ]],
            ['contact' => ['Caio Monteiro', '+5511990000024'], 'steps' => [
                ...$this->posVenda(-8, 'Preciso de transfer do hotel para o estádio do Morumbi.', 'Hotel → Morumbi, jogo de sábado.', 'aliah', 'Oi, Caio! Sedan executivo ida e volta: R$ 380,00.', 'Pode reservar.', 'Caio, como foi o transfer para o jogo? Avalia de 1 a 5?', 'Nota 4. Trânsito pesado, mas o motorista deu conta.'),
            ]],
            ['contact' => ['Priscila Andrade', '+5531990000025'], 'steps' => [
                ...$this->posVenda(-10, 'Transfer de Confins para Savassi, 2 pessoas.', 'Confins → Savassi, 2 passageiros.', 'felipe', 'Priscila, sedan executivo: R$ 230,00.', 'Fechado, obrigada!', 'Priscila, tudo certo com o transfer? Nota de 1 a 5?', 'Nota 5!'),
            ]],
            ['contact' => ['Leandro Costa', '+5511990000026'], 'steps' => [
                ...$this->posVenda(-7, 'Carro à disposição para um dia de visitas a clientes.', 'Carro à disposição por 8 h.', 'ingrid', 'Oi, Leandro! Pacote de 8 h com sedan executivo: R$ 980,00.', 'Aprovado.', 'Leandro, como foi o dia com o motorista?', 'Excelente, vamos repetir mês que vem.'),
            ]],

            // Só histórico fechado: quatro contatos sem conversa aberta
            ['contact' => ['Tatiana Moraes', '+5511990000027'], 'steps' => [
                ...$this->oldQuoted(-20, 'Transfer para Guarulhos na madrugada.', 'aliah', 'Sedan executivo com adicional noturno: R$ 300,00.', 'Contratou', 'Transfer noturno para Guarulhos, R$ 300. Contratou e executado.'),
            ]],
            ['contact' => ['Igor Pereira', '+5511990000028'], 'steps' => [
                ...$this->oldUnanswered(-35, 'Vcs atendem em Sorocaba?', 'Fora da área', 'Perguntou por atendimento em Sorocaba. Fora da área atendida.'),
            ]],
            ['contact' => ['Natália Freitas', '+5521990000029'], 'steps' => [
                ...$this->oldQuoted(-180, 'Transfer do Galeão para Copacabana.', 'felipe', 'Sedan executivo: R$ 260,00.', 'Contratou', 'Galeão → Copacabana, R$ 260. Contratou.'),
                ...$this->oldQuoted(-40, 'Carro para um casamento em Petrópolis.', 'ingrid', 'Sedan de luxo à disposição por 8 h: R$ 1.900,00.', 'Preço', 'Casamento em Petrópolis, 8 h, R$ 1.900. Achou caro.'),
            ]],
            ['contact' => ['Otávio Ramos', '+5511990000030'], 'steps' => [
                ...$this->oldQuoted(-250, 'Transfer para Congonhas.', 'aliah', 'Sedan executivo: R$ 190,00.', 'Contratou', 'Transfer para Congonhas, R$ 190. Contratou.'),
                ...$this->oldQuoted(-160, 'Transfer para Guarulhos, 3 pessoas.', 'ingrid', 'SUV executiva: R$ 320,00.', 'Contratou', 'Transfer para Guarulhos, 3 passageiros, R$ 320. Contratou.'),
                ...$this->oldUnanswered(-25, 'Tem carro disponível hoje à noite?', 'Sem resposta', 'Pediu carro para a mesma noite; a Bela pediu trajeto e horário e não houve resposta.'),
            ]],
        ];
    }

    /**
     * A closed conversation that went through the team: lead, Bela, handoff, quote and closing.
     *
     * @return list<list<mixed>>
     */
    private function oldQuoted(int $day, string $ask, string $attendant, string $reply, string $reason, string $summary): array
    {
        return [
            [$day, '10:00', 'inbound', $ask],
            [$day, '10:01', 'ai', 'Olá! Sou a Bela, da Seu Transfer. Me conta a data, o horário e quantas pessoas, que eu encaminho para a equipe.'],
            [$day, '10:02', 'handoff', "RESUMO DO ATENDIMENTO\n💬 Contexto: {$ask}\n🎯 Motivo da transferência: orçamento"],
            [$day, '10:30', 'accept', $attendant],
            [$day, '10:31', 'agent', $attendant, $reply],
            [$day + 1, '09:00', 'close', $attendant, $reason, $summary],
        ];
    }

    /**
     * A closed conversation that never got past the Bela.
     *
     * @return list<list<mixed>>
     */
    private function oldUnanswered(int $day, string $ask, string $reason, string $summary): array
    {
        return [
            [$day, '18:00', 'inbound', $ask],
            [$day, '18:00', 'ai', 'Olá! Sou a Bela, da Seu Transfer. Para eu te ajudar, me conta a data, o trajeto e quantas pessoas?'],
            [$day + 2, '09:00', 'close', 'aliah', $reason, $summary],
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
            ...$this->sdrOpen($day, $ask, 'Olá! Sou a Bela, da Seu Transfer. Anotado! Nosso serviço é premium, com carro executivo e motorista dedicado; os valores ficam acima de aplicativo e táxi. Vou passar para a equipe preparar o orçamento.'),
            [$day, '09:02', 'handoff', "RESUMO DO ATENDIMENTO\n💬 Contexto: {$note}\n🎯 Motivo da transferência: orçamento"],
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
            [$day, '10:20', 'agent', $attendant, 'Reservado! Vou te passar para a logística combinar os detalhes do motorista.'],
            [$day + 1, '08:00', 'move', 'LOGISTICA'],
            [$day + 1, '08:05', 'agent', $attendant, 'Bom dia! O motorista confirmado é o Carlos; ele manda mensagem 30 minutos antes.'],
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
     * @return array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}
     */
    private function formulaOneScript(): array
    {
        return [
            'contact' => ['Mariana Teixeira', '+5511990000001'],
            'steps' => [
                // 1ª conversa: transfer de aeroporto, contratou
                [-200, '09:10', 'inbound', 'Oi! Preciso de um transfer de Guarulhos para o Itaim na próxima terça, chegada às 14h. Duas pessoas, duas malas.'],
                [-200, '09:10', 'ai', 'Olá! Sou a Bela, da Seu Transfer. Anotado: Guarulhos → Itaim, terça, 14h, 2 pessoas e 2 malas. Vou passar para a equipe fechar o valor.'],
                [-200, '09:11', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: transfer aeroporto → Itaim na terça, 14h.\n📊 2 passageiros, 2 malas.\n🎯 Motivo da transferência: orçamento\n⚡ Urgência: média"],
                [-200, '09:40', 'accept', 'aliah'],
                [-200, '09:41', 'agent', 'aliah', 'Oi, Mariana! Sedan executivo fica R$ 260,00. Posso reservar?'],
                [-200, '10:02', 'inbound', 'Pode sim! Pago no PIX.'],
                [-200, '10:05', 'agent', 'aliah', 'Reservado! O motorista acompanha o voo e te espera no desembarque.'],
                [-198, '18:00', 'close', 'aliah', 'Contratou', 'Transfer Guarulhos → Itaim na terça às 14h, 2 passageiros e 2 malas, sedan executivo por R$ 260. Pagou no PIX e o serviço foi executado.'],
                // 2ª conversa: pediu valor para casamento, achou caro
                [-120, '15:20', 'inbound', 'Oi, Bela! Quanto fica um carro para levar a noiva num casamento em Campinas?'],
                [-120, '15:20', 'ai', 'Oi, Mariana! Que legal! Me conta a data, de onde sai e para onde vai?'],
                [-120, '15:25', 'inbound', 'Dia 20 do mês que vem, de um hotel no centro de Campinas até uma fazenda a 30 km.'],
                [-120, '15:26', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: carro para a noiva em casamento em Campinas.\n📊 Hotel no centro → fazenda a 30 km, dia 20.\n🎯 Motivo da transferência: orçamento\n⚡ Urgência: baixa"],
                [-120, '16:00', 'accept', 'ingrid'],
                [-120, '16:02', 'agent', 'ingrid', 'Oi, Mariana! Sedan de luxo decorado, à disposição por 6 horas: R$ 1.900,00.'],
                [-120, '16:30', 'inbound', 'Nossa, é mais do que eu imaginava. Vou ver outras opções, obrigada!'],
                [-119, '10:00', 'close', 'ingrid', 'Preço', 'Pediu valor de carro para a noiva em casamento em Campinas (hotel → fazenda, 6 h à disposição). Orçado R$ 1.900 em sedan de luxo; achou caro e foi procurar outras opções.'],
                // 3ª conversa: só uma pergunta, sem retorno
                [-60, '20:10', 'inbound', 'Vocês atendem em Santos?'],
                [-60, '20:10', 'ai', 'Oi, Mariana! Atendemos sim, na Baixada Santista. Qual seria o trajeto e a data?'],
                [-58, '09:00', 'close', 'aliah', 'Sem resposta', 'Perguntou se atendemos em Santos. A Bela confirmou e pediu trajeto e data; não respondeu mais.'],
                // 4ª conversa (aberta): GP de Fórmula 1
                [-14, '22:58', 'inbound', "Boa noite! Tudo bem?\n\nGostaria de solicitar um orçamento de transporte executivo para o GP de Fórmula 1 em Interlagos, em novembro.\n\nSeremos duas pessoas, saindo de um hotel na região da Av. Paulista até o autódromo, com retorno ao mesmo endereço, nos três dias do evento."],
                [-14, '22:59', 'inbound', 'Tenho duas dúvidas: vocês já fizeram transporte para o GP em anos anteriores? E qual o ponto mais próximo onde conseguem nos deixar?'],
                [-14, '22:59', 'ai', 'Olá! Sou a Bela, assistente de atendimento da Seu Transfer. Obrigada por compartilhar os detalhes do seu transporte para o GP de Fórmula 1.'],
                [-14, '22:59', 'ai', 'Temos bastante experiência com transfers para eventos em Interlagos, incluindo o GP, sempre com pontualidade e conforto.'],
                [-14, '22:59', 'ai', 'Sobre o ponto de desembarque: o motorista deixa vocês no local seguro mais próximo do portão de acesso, respeitando as regras de trânsito do evento.'],
                [-14, '23:00', 'ai', "Para preparar o orçamento, preciso confirmar algumas informações:\n- As datas exatas dos três dias\n- O horário desejado de chegada ao autódromo\n- O horário aproximado de retorno\n- Se haverá malas ou volumes"],
                [-14, '23:01', 'inbound', "6, 7 e 8 de novembro.\nQueremos chegar por volta das 7h.\nO retorno deve ser entre 18h e 18h30.\nSem malas."],
                [-14, '23:01', 'ai', 'Perfeito! Vou recapitular para garantir que está tudo certo:'],
                [-14, '23:01', 'ai', "📋 Resumo da sua necessidade:\n- Serviço: transporte privativo para o GP de Fórmula 1\n- Datas: 6, 7 e 8 de novembro\n- Ida: chegada por volta das 7h\n- Retorno: entre 18h e 18h30\n- Trajeto: hotel na Av. Paulista ↔ Autódromo de Interlagos\n- Passageiros: 2, sem bagagem\n\nEstá correto?"],
                [-14, '23:01', 'inbound', 'Correto'],
                [-14, '23:02', 'ai', 'Ótimo! Vou te direcionar para o nosso time humano, que vai preparar o orçamento detalhado. Pode haver um pequeno tempo de espera devido à alta demanda. 😊'],
                [-14, '23:02', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: orçamento de transfer privativo para o GP de Fórmula 1, de 6 a 8 de novembro.\n📊 Ida às 7h, retorno entre 18h e 18h30, 2 passageiros, sem bagagem.\n🎯 Motivo da transferência: orçamento e condições de pagamento\n⚡ Urgência: média"],
                [-13, '08:10', 'accept', 'aliah'],
                [-13, '08:10', 'agent', 'aliah', 'Olá, Mariana! Tudo bem? Me chamo Aliah e vou dar continuidade ao seu atendimento.'],
                [-13, '08:10', 'agent', 'aliah', 'Vi aqui que você tem interesse em um orçamento para o GP.'],
                [-13, '08:11', 'agent', 'aliah', "Como funciona:\n\nNosso serviço é 100% privativo: o veículo fica reservado só para vocês, com motorista dedicado.\n\nTrabalhamos com sedans, sedans de luxo e SUVs, sempre modernos e bem cuidados."],
                [-13, '08:18', 'agent', 'aliah', "ORÇAMENTO\n\nHotel (Av. Paulista) ↔ Autódromo de Interlagos\nDatas: 6, 7 e 8/11 — 7h às 18h30\nVeículo: sedan executivo, até 4 lugares\n\nR$ 520,00 por dia (ida e volta)\nTOTAL DOS TRÊS DIAS: R$ 1.560,00\n\nPagamento via PIX ou cartão de crédito."],
                [-13, '08:18', 'agent', 'aliah', 'Comprando agora você garante o valor do primeiro lote. 😉'],
                [-13, '08:19', 'agent', 'aliah', 'Após o pagamento, enviamos o contrato digital para assinatura e o setor de logística assume a organização.'],
                [-13, '09:02', 'inbound', 'Obrigada! Vou conversar com meu namorado e retorno.'],
                [-13, '09:03', 'agent', 'aliah', 'Combinado, Mariana! Fico à disposição.'],
                [-7, '15:53', 'inbound', 'Boa tarde! O orçamento ainda está válido? Quais as condições no cartão?'],
                [-7, '15:55', 'inbound', 'E consigo definir o horário de saída mais perto do dia?'],
                [-7, '16:40', 'transfer', 'ingrid'],
                [-7, '16:44', 'agent', 'ingrid', 'Olá, Mariana! Boa tarde, aqui é a Ingrid.'],
                [-7, '16:44', 'agent', 'ingrid', 'Desculpe a demora, hoje a procura está bem alta.'],
                [-7, '16:50', 'inbound', 'Sem problemas'],
                [-7, '16:53', 'agent', 'ingrid', 'Sim, o orçamento continua válido.'],
                [-7, '16:53', 'agent', 'ingrid', 'No cartão de crédito é possível parcelar em até 5x sem juros.'],
                [-7, '16:54', 'agent', 'ingrid', 'E sim, o horário pode ser definido mais perto da data, no grupo de logística.'],
                [-7, '16:55', 'agent', 'ingrid', '⏳ Pedimos apenas um prazo mínimo de 2h para alterações de horário, para o motorista se planejar.'],
                [-7, '17:01', 'inbound', 'Perfeito, muito obrigada! Vou decidir e retorno.'],
                [-7, '17:04', 'agent', 'ingrid', 'Só fique atenta: o lote deve mudar em breve e a disponibilidade para o evento está baixa.'],
                [-7, '17:08', 'inbound', 'Ok!'],
                [-7, '17:12', 'agent', 'ingrid', '💙'],
                [-2, '11:17', 'inbound', 'Oi, bom dia!'],
                [-2, '11:17', 'inbound', 'Quero fechar o transfer do orçamento da semana passada.'],
                [-2, '12:11', 'agent', 'ingrid', 'Bom dia, Mariana! Que ótimo!'],
                [-2, '12:11', 'agent', 'ingrid', 'Qual será a forma de pagamento?'],
                [-2, '12:38', 'inbound', 'Cartão em 3x é sem juros?'],
                [-2, '12:45', 'agent', 'ingrid', 'Isso, até 5x sem juros no cartão.'],
                [-2, '12:45', 'agent', 'ingrid', 'Me passa seu e-mail para eu gerar o link de pagamento?'],
                [-2, '12:47', 'inbound', 'mariana.teixeira@exemplo.com'],
                [-2, '12:57', 'agent', 'ingrid', "Aqui está o link de pagamento: https://pagamento.exemplo.com/seu-transfer/f1-demo\n\nDepois do pagamento, nos envie o comprovante para seguirmos com o contrato."],
                [-2, '13:16', 'inbound', 'Pagamento feito! Segue o comprovante.'],
                [-2, '13:22', 'agent', 'ingrid', 'Muito obrigada pela confiança! Faremos o possível para que tenham uma experiência incrível. 😁'],
                [-2, '13:22', 'agent', 'ingrid', 'Para a nota fiscal, preciso do nome completo, documento, e-mail e endereço do contratante.'],
                [-2, '13:29', 'inbound', 'Enviei os dados por e-mail, tudo bem?'],
                [-2, '13:34', 'agent', 'ingrid', 'Tudo certo, recebi! Agora vou te transferir para o setor responsável pelo contrato e pela logística.'],
                [-2, '13:35', 'agent', 'ingrid', 'Pedimos um prazo de até 48h para o retorno do setor, combinado?'],
                [-2, '13:35', 'inbound', 'Ok!'],
                [-2, '13:38', 'agent', 'ingrid', 'Obrigada, Mariana! Um ótimo evento em Interlagos! 💙'],
                [-1, '00:47', 'transfer', 'felipe'],
                [-1, '00:47', 'move', 'LOGISTICA'],
                [-1, '10:46', 'agent', 'felipe', 'Bom dia, Mariana! Seja bem-vinda à família Seu Transfer 😃'],
                [-1, '10:48', 'agent', 'felipe', 'Enviei o contrato digital por e-mail. Em seguida vamos criar o grupo de logística, onde combinaremos os detalhes.'],
                [-1, '11:14', 'agent', 'felipe', 'https://chat.whatsapp.com/EXEMPLO-GRUPO-F1'],
                [-1, '11:50', 'inbound', 'Maravilha, obrigada!'],
                [-1, '11:56', 'inbound', 'Os horários eu defino no grupo ou por aqui?'],
                [-1, '16:16', 'agent', 'felipe', 'Oi, Mariana! Os detalhes de horário vamos tratar no grupo, combinado?'],
                [-1, '16:21', 'inbound', 'Ok, obrigada!'],
            ],
        ];
    }
}
