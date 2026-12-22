<?php

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Enums\SegmentStatus;
use App\Support\Ai\Segment;

/*
| The catalog of segments (CT-02). The id is what a company stores, so it never changes; changing a text here
| changes the prompt of every company of that segment on the next call.
*/

return [
    new Segment(
        id: 'outro-segmento',
        name: 'Outro segmento',
        prompt: <<<'MARKDOWN'
            A empresa não se encaixa num ramo pronto: o que ela faz está na seção "A empresa" e no Conhecimento. Não suponha o ramo nem as regras dele.

            Antes de passar a conversa para a equipe, procure saber:

            - o que a pessoa procura e para que vai usar;
            - se é para ela ou para outra pessoa ou empresa;
            - para quando precisa;
            - a cidade ou o bairro, quando isso fizer diferença para o atendimento.
            MARKDOWN,
        suggestedStyle: [
            'tone' => AiTone::ProfessionalFriendly,
            'address' => AiAddress::Informal,
            'emoji' => AiEmoji::Few,
            'length' => AiReplyLength::Short,
        ],
        suggestedFunctions: [AiFunction::Sdr],
        qualifyingQuestions: [
            'O que você procura e para que vai usar?',
            'É para você ou para outra pessoa ou empresa?',
            'Para quando você precisa?',
            'Em qual cidade ou bairro você está?',
        ],
        suggestedKnowledge: [],
        status: SegmentStatus::Draft,
    ),
];
