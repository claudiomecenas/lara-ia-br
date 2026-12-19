# API para o n8n — Design (fase 3b: entrada do WhatsApp, mídia e transcrição)

Data: 2026-10-15
Stack: Laravel 13, Filament 5.10, Livewire 4.4, Tailwind 4, PostgreSQL, Pest 4, Larastan (nível 7), nunomaduro/essentials.
Base: fases 1 e 2 (`docs/superpowers/specs/2026-10-13-kanban-atendimento-design.md`, `docs/superpowers/specs/2026-10-14-chat-atendimento-design.md`). Depende da fase 3a (`docs/superpowers/specs/2026-10-15-historico-do-contato-design.md`): fechamento definitivo, conversa nova por contato, resumo e motivo. Padrões copiados do central (`2026-apptransfer-mobile`): middleware de segredo, normalização de telefone, cliente da Meta, download de mídia e transcrição.

> **Estado:** implementada e mergeada na `dev` e na `main` em 2026-10-16 (branch `feature/api-n8n`, plano em `docs/superpowers/plans/2026-10-16-api-n8n.md`). Inclui também o telefone canônico obrigatório em todo contato (mutator de `Contact::phone` e regra `CanonicalPhone`). Diferenças em relação ao texto: item `invalid` devolve `error` em vez de `message`; `returning` segue `Conversation::previousOf`; transcrição com Gemini principal e OpenAI de reserva (decisão do dono em 2026-10-16).

## Objetivo

Uma API que o workflow da Bela, no n8n, chama para registrar o que chega pelo WhatsApp e o que a Bela responde. O n8n repassa o webhook da Meta como vem; o Lara Atende identifica o contato pelo telefone, usa a conversa aberta ou abre uma nova, grava a mensagem, baixa áudio e imagem para o S3, transcreve o áudio para a equipe ler no Chat e responde ao n8n se a conversa está com a IA ou com um humano, com o histórico que a Bela precisa.

Tudo funciona e é testado sem o número novo. Quando o número existir, faltará só configurar a Meta, o `.env` e o workflow.

## Fora de escopo (fase 3)

- Envio pela equipe para a Meta, janela de 24 horas e modelos aprovados. Fase própria; `SendAgentMessage` continua só gravando.
- Avisos de entregue e lido (`statuses`): aceitos e ignorados, sem gravar.
- Tempo real com Reverb: spec posterior, troca o polling por eventos.
- Roteiro, prompt e modelo da Bela: spec própria. A Bela entende áudio diretamente (modelo multimodal no n8n, com o id da mídia que vem no payload) e responde em texto; ela não depende da transcrição feita aqui.
- Permissões por papel.
- Anexos enviados pela equipe.

## Decisões já tomadas

- O n8n manda o payload cru da Meta (o objeto `value` do webhook). Toda a interpretação fica em PHP testado.
- Áudio e imagem do lead vão para o S3 já configurado na CloudPrime. Documento também, limitado a PDF de até 10 MB. Localização, figurinha e tipos não suportados entram só como texto.
- Transcrição é assíncrona, só para a equipe. A Bela não espera por ela.
- Provedor de transcrição: Gemini, com OpenAI de reserva (decisão do dono em 2026-10-16; o central faz igual). Chaves no `.env`.
- Download da mídia acontece no Lara Atende, por job, com o token da Meta. Em teste e enquanto não há número, cliente falso.
- Telefone canônico continua E.164 com `+` (`+5511999990000`), como os dados atuais, com a regra do 9º dígito copiada do `PhoneNormalizer` do central. O `wa_id` da Meta pode vir sem o 9º dígito; a regra adiciona.
- Autenticação por segredo compartilhado no header `X-Integration-Secret` e rate limit por IP, como no central. Sem segredo configurado, as rotas respondem 404.
- Nome da IA em configuração (`services.n8n.ai_name`, padrão `Bela`). O n8n não manda o nome.
- As Actions de `app/Actions/Atendimento/` não mudam de contrato. A API é uma camada fina sobre elas.
- Histórico para a Bela **sem limite de mensagens**: a conversa atual inteira, mais a última conversa anterior na íntegra e o resumo das duas anteriores a ela, no mesmo recorte que o Chat mostra à equipe (fase 3a). Teto de segurança configurável (`services.n8n.history_max_messages`, padrão 500) só para payload anormal.

## Rotas

Arquivo `routes/api.php`, registrado em `bootstrap/app.php` (`api: __DIR__.'/../routes/api.php'`, prefixo `api`). Sem Sanctum: não há usuário logado nessas rotas. Grupo `integrations` com os middlewares `integration.secret` (alias em `bootstrap/app.php`) e `throttle:integrations` (300 por minuto por IP, registrado no `AppServiceProvider`).

| Método e rota | O que faz | Action chamada |
|---|---|---|
| `POST /api/integrations/whatsapp/inbound` | Registra as mensagens de um evento da Meta | `ReceiveWhatsappMessage` (nova) → `OpenConversation` quando não há aberta → `RecordInboundMessage` |
| `POST /api/integrations/conversations/{conversation}/ai-messages` | Grava a resposta da Bela | `RecordAiMessage` |
| `POST /api/integrations/conversations/{conversation}/handoff` | Transfere para a etapa humana com o resumo | `HandOffFromAi` |
| `GET /api/integrations/conversations/{conversation}` | Estado e histórico da conversa | nenhuma (leitura) |

Erros, sempre em JSON com `message` em português:

- 401 segredo ausente ou errado; 404 segredo não configurado no servidor.
- 404 conversa inexistente.
- 409 `ConversationActionNotAllowed` (conversa fechada ou fora da etapa da IA).
- 422 validação.

### `POST /whatsapp/inbound`

Corpo: o objeto `value` do webhook da Meta. Validação mínima, como no central: `messages`, `contacts`, `statuses` e `metadata` são opcionais e, se vierem, listas ou objeto. Um evento sem `messages` responde 200 com lista vazia.

Cada item de `messages` é processado em ordem, em transação própria, e produz um item na resposta:

```json
{
  "results": [
    {
      "wamid": "wamid.HBgN...",
      "status": "recorded",
      "conversation": {
        "id": 42,
        "with_ai": true,
        "stage": "SDR",
        "returning": false,
        "contact": { "id": 7, "name": "Mariana", "phone": "+5511999990000" }
      },
      "message": { "id": 310, "kind": "audio", "body": "Transcrevendo…", "media_id": "1234567890" },
      "history": [
        { "id": 309, "type": "ai", "kind": "text", "body": "Oi! Sou a Bela...", "media_id": null, "created_at": "2026-10-15T14:02:11-03:00" },
        { "id": 310, "type": "inbound", "kind": "audio", "body": "Transcrevendo…", "media_id": "1234567890", "created_at": "2026-10-15T14:03:40-03:00" }
      ],
      "previous": [
        { "id": 31, "opened_at": "2026-08-02T09:10:00-03:00", "closed_at": "2026-08-03T18:00:00-03:00", "reason": "Contratou", "summary": "Transfer executivo...", "messages": [ { "id": 120, "type": "inbound", "kind": "text", "body": "...", "media_id": null, "created_at": "..." } ] },
        { "id": 18, "opened_at": "2026-05-10T11:00:00-03:00", "closed_at": "2026-05-10T16:30:00-03:00", "reason": "Preço", "summary": "Pediu valor para..." },
        { "id": 7, "opened_at": "2026-02-01T08:00:00-03:00", "closed_at": "2026-02-01T08:40:00-03:00", "reason": "Sem resposta", "summary": "Perguntou sobre..." }
      ],
      "has_more_previous": false
    }
  ]
}
```

- `status`: `recorded` (gravada agora), `duplicate` (mesmo `wamid` já gravado; devolve a conversa atual sem gravar de novo), `ignored` (tipo `reaction`, nada gravado; só `wamid` e `status`) ou `invalid` (telefone que não normaliza; só `wamid`, `status` e `message`). A resposta HTTP é 200 mesmo com itens `invalid`; 422 só quando o corpo inteiro é inválido.
- `with_ai`: a conversa está aberta e na etapa com `handled_by_ai`. Só então vêm `history`; com humano, `history` é omitido e o n8n só registra.
- `returning`: o contato já tinha pelo menos uma conversa antes desta mensagem.
- `history`: **todas** as mensagens da conversa atual dos tipos `inbound`, `outbound`, `ai` e `note`, em ordem cronológica, incluindo a mensagem recém-gravada. Eventos não entram. `body` de áudio é o texto transcrito quando já existe, senão o marcador; `media_id` permite ao n8n baixar a mídia da Meta para a Bela ouvir.
- `previous`: as conversas anteriores do contato, da mais recente para a mais antiga, pelo `Conversation::previousOf` da fase 3a: a primeira com `messages` na íntegra (mesmo formato de `history`), as duas seguintes só com `reason` e `summary`. `has_more_previous` indica se existem outras além dessas três; o n8n não precisa delas. Contato sem conversa anterior recebe lista vazia. Só vem junto com `history`, isto é, quando `with_ai`.
- Telefone: `messages[].from` (dígitos do `wa_id`) normalizado. Nome: `contacts[].profile.name` do contato com o mesmo `wa_id`; sem nome, o telefone formatado (`+55 (11) 99999-0000`). Contato que já existe não tem o nome sobrescrito.
- Telefone que não normaliza (fora do padrão brasileiro e sem prefixo de país reconhecível) produz um item `invalid`, sem interromper os demais.

Mapeamento dos tipos da Meta para `messages.kind`, corpo e o que é baixado:

| tipo Meta | `kind` | `body` inicial | `meta` | download |
|---|---|---|---|---|
| `text` | `text` | `text.body` | — | não |
| `audio` (inclusive voz) | `audio` | `Transcrevendo…` | `media_id`, `mime` | sim, transcreve |
| `image` | `image` | `image.caption` ou `[Imagem]` | `media_id`, `mime`, `caption` | sim |
| `document` | `document` | `document.caption`, senão `document.filename`, senão `[Documento]` | `media_id`, `mime`, `filename` | sim, só PDF até 10 MB |
| `sticker` | `sticker` | `[Figurinha]` | `media_id` | não |
| `location` | `location` | `Localização: {name}, {address} ({lat}, {long})`, sem os campos vazios | `latitude`, `longitude` | não |
| `reaction` | — | não grava | — | — |
| `contacts`, `interactive`, `button`, `order`, `unsupported`, outros | `unsupported` | `[Mensagem não suportada: {tipo}]` | `type` | não |

### `POST /conversations/{id}/ai-messages`

Corpo: `{ "body": "texto" }` (obrigatório, até 4000 caracteres). Chama `RecordAiMessage` com o nome da IA da configuração. Responde 201 com `{ "message": { "id", "kind": "text", "body", "created_at" } }`.

### `POST /conversations/{id}/handoff`

Corpo: `{ "summary": "texto" }` (obrigatório, até 4000 caracteres). Chama `HandOffFromAi`. Responde 200 com `{ "conversation": { "id", "with_ai": false, "stage": "Atendimento", ... } }` no mesmo formato do inbound.

### `GET /conversations/{id}`

Responde `{ "conversation": {...}, "history": [...], "previous": [...], "has_more_previous": bool }` no mesmo formato do inbound, sempre com `history` e `previous`, mesmo com humano. Serve para o n8n reconsultar e para depuração.

## Modelo de dados

### `messages` — colunas novas

| coluna | tipo | uso |
|---|---|---|
| `wamid` | string 100, nula, única | id da mensagem na Meta; idempotência |
| `kind` | string 20, padrão `text` | `text`, `audio`, `image`, `document`, `sticker`, `location`, `unsupported` |
| `media_path` | string, nula | caminho no disco S3 depois do download |
| `media_mime` | string 100, nula | mime normalizado |
| `meta` | json, nulo | `media_id`, `mime`, `caption`, `filename`, `latitude`, `longitude`, `type`, `transcription` (`pending`, `done`, `failed`, `no_speech`), `error` |

Enum `App\Enums\MessageKind` com `label()`. Mensagens criadas pela equipe, pela Bela e pelo seeder continuam `kind = text` e `wamid = null`.

### `contacts`

Sem coluna nova. `phone` permanece único, E.164 com `+`. O `ContactFactory` e o `DemoSeeder` já geram nesse formato.

### Models

- `Message`: `@property` para as colunas novas, cast `kind` para `MessageKind`, `meta` para `array`. Helpers `hasMedia()` e `isTranscribing()`. `mediaUrl()` devolve URL temporária de 15 minutos do disco S3 (ou nula sem `media_path`).
- `Contact`: `Contact::findByPhone(string $canonical)`.
- `Stage::aiStage()`: a primeira etapa ativa com `handled_by_ai`, na ordem do quadro. Sem ela, conversa nova nasce em `firstHumanStage()`; sem nenhuma etapa ativa, `ConversationActionNotAllowed` (409).
- `Conversation::previousOf()` e as colunas `closing_reason_id` e `summary` vêm da fase 3a.

## Lógica de domínio

### `App\Support\PhoneNormalizer`

Cópia do central adaptada para devolver E.164 com `+`: `key(?string $raw): ?string` (chave canônica; `null` quando não dá para normalizar) e `format(?string $canonical): ?string` (exibição). Mantém a regra do 9º dígito (celular com 8 dígitos começando em 6 a 9 ganha o 9; fixo começando em 2 a 5 fica com 8) e aceita número de outro país com `+` ou `00`.

### `App\Support\InboundWhatsappMessage`

DTO imutável montado a partir de um item de `messages` e da lista `contacts`: `wamid`, `waId`, `profileName`, `type`, `kind`, `body`, `mediaId`, `mime`, `meta`. É onde vive a tabela de mapeamento acima. Sem lógica de banco.

### `App\Actions\Atendimento\ReceiveWhatsappMessage` (nova)

`handle(InboundWhatsappMessage $inbound): InboundResult`.

1. Se `type` é `reaction`, devolve `ignored`.
2. Normaliza o telefone; sem resultado, devolve `invalid`.
3. Dentro de `DB::transaction`:
   - Se já existe `messages.wamid` igual, devolve `duplicate` com a conversa daquela mensagem.
   - `Contact` por telefone, criando com o nome do perfil ou o telefone formatado. `returning` é verdadeiro se o contato já tinha conversa.
   - Conversa aberta do contato (`closed_at` nulo); senão `OpenConversation::handle($contact, Stage::aiStage())`. Conversa fechada nunca é reaberta (fase 3a).
   - `RecordInboundMessage::handle($conversation, $body, $inbound)`: a Action ganha um parâmetro opcional com o DTO para preencher `wamid`, `kind`, `meta`.
4. Fora da transação, se `kind` baixa mídia, despacha `ProcessInboundMedia::dispatch($message->id)`.
5. Devolve `InboundResult` com `status`, `message`, `conversation` e `returning`.

A resposta HTTP é montada por um Resource (`ConversationStateResource`) que serializa `conversation`, `history` e `previous`; o mesmo Resource serve o GET e o handoff.

### `App\Jobs\ProcessInboundMedia`

Fila `media`, 3 tentativas, backoff 10 s e 60 s. Idempotente: sai se a mensagem não existe, não tem `media_id` ou já tem `media_path`.

1. `WhatsappCloudApi::downloadMedia($mediaId, $maxBytes)`. Falha permanente (mídia expirada, grande demais) grava `meta.transcription = failed` ou `meta.error` e, se áudio, `body = "Não foi possível transcrever o áudio"`; falha temporária relança para a fila tentar de novo.
2. Documento que não é PDF ou passa de 10 MB: `meta.error`, `body = "[Documento não suportado]"`, sem gravar.
3. Grava em `Storage::disk('s3')` em `whatsapp/{conversation_id}/{uuid}.{ext}`; atualiza `media_path` e `media_mime`.
4. Áudio: `SpeechToText::transcribe($bytes, $mime)`. Texto vazio: `body = "Áudio sem fala reconhecível"`, `meta.transcription = no_speech`. Falha: `body = "Não foi possível transcrever o áudio"`, `failed`. Sucesso: `body` = texto (até 4000 caracteres), `done`. O `last_message_preview` da conversa é atualizado quando a mensagem ainda é a última.

### Integrações (`app/Services/`)

- `WhatsappCloudApi`: `downloadMedia(string $mediaId, ?int $maxBytes): array{bytes, mime}`, em duas chamadas à Graph API (metadados, depois o binário) com o token de `services.whatsapp.token`. Só o download nesta fase; o envio entra na fase de envio. Exceção `WhatsappMediaUnavailable` com `permanent: bool`.
- `SpeechToText` (interface), `OpenAiSpeechToText`, `GeminiSpeechToText`, `FallbackSpeechToText`, `EmptyTranscriptException`, `AssistantUnavailableException`: copiados do central. Ligação no `AppServiceProvider` conforme as chaves presentes; sem nenhuma chave, uma implementação que lança `AssistantUnavailableException` (o job marca falha em vez de quebrar).
- Em testes: `FakeWhatsappCloudApi` e `FakeSpeechToText` ligados pelo container, `Storage::fake('s3')`.

### Middleware e limites

- `App\Http\Middleware\EnsureIntegrationSecret`: cópia do central, lê `services.n8n.secret`.
- `RateLimiter::for('integrations')`: 300 por minuto por IP.

## Chat (equipe)

`resources/views/livewire/chat/message.blade.php` passa a renderizar por `kind`:

- `text`, `location`, `sticker`, `unsupported`: como hoje, texto.
- `audio`: `<audio controls>` com `mediaUrl()` quando há `media_path`, e o `body` abaixo (transcrição, "Transcrevendo…" ou a mensagem de falha, em itálico enquanto não é texto final).
- `image`: `<img>` com `mediaUrl()`, legenda abaixo. Antes do download, "[Imagem] recebendo…".
- `document`: link para `mediaUrl()` com o nome do arquivo; antes do download, o `body`.

O polling de 5 s já existente atualiza a transcrição quando chega. A lista de conversas mostra o preview como hoje (`last_message_preview`), que o job atualiza depois de transcrever.

## Configuração e pacotes

- `composer require league/flysystem-aws-s3-v3`. Disco `s3` já definido em `config/filesystems.php`; `visibility` privada; `FILESYSTEM_DISK` continua `local` (o disco `s3` é chamado pelo nome).
- `config/services.php` ganha `n8n` (`secret`, `ai_name`), `whatsapp` (`token`, `phone_number_id`, `graph_version`), `openai` (`key`, `transcription_model`), `gemini` (`key`, `transcription_model`).
- `.env.example` ganha as chaves vazias: `N8N_INTEGRATION_SECRET`, `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`, `OPENAI_API_KEY`, `GEMINI_API_KEY`, `AWS_*` já existentes.
- `QUEUE_CONNECTION` local continua como está; o job roda com `sail artisan queue:work` ou síncrono em teste.
- Nenhum segredo entra no repositório.

## Dados de exemplo

`DemoSeeder` ganha, numa conversa da etapa SDR, uma mensagem de áudio já transcrita (`kind = audio`, `body` com o texto, `media_path` nulo, `meta.transcription = done`) e uma imagem sem arquivo, para a equipe ver a renderização sem S3 configurado. Dados inventados, como sempre.

## Fluxo esperado do n8n com o histórico

A cada mensagem com `with_ai`, o workflow monta o prompt da Bela com `previous` (resumos e a última íntegra) e `history` (a conversa atual inteira), baixa da Meta o `media_id` dos áudios que o modelo precisa ouvir e responde por `ai-messages`. Não há memória no n8n.

## Documentação para o n8n

`docs/api-n8n.md`: as quatro rotas com exemplos de requisição e resposta, os códigos de erro, o header de segredo e o fluxo esperado do workflow (inbound → se `with_ai`, rodar a Bela com `history` e, para áudio, baixar `media_id` da Meta → `ai-messages` → quando qualificado, `handoff`). `docs/ecossistema.md` e `CLAUDE.md` atualizados ao fim da fase.

## Testes (Pest, Feature)

- `tests/Feature/Api/Integrations/SecretTest`: sem header 401; header errado 401; segredo não configurado 404; segredo certo passa.
- `tests/Feature/Api/Integrations/InboundTest`: texto cria contato e conversa na etapa da IA e responde `with_ai`, `returning: false`, `history` com a mensagem e `previous` vazio; segunda mensagem do mesmo número reaproveita a conversa aberta; contato com conversa fechada ganha conversa nova, `returning: true` e `previous` com a última na íntegra e duas com resumo e `has_more_previous` certo; `history` traz a conversa inteira inclusive notas; conversa com humano responde `with_ai: false` sem `history`; `wamid` repetido responde `duplicate` sem gravar; `reaction` responde `ignored`; nome do perfil usado na criação e não sobrescrito; sem perfil usa o telefone formatado; telefone inválido responde `invalid` sem travar os outros itens; evento só com `statuses` responde lista vazia; cada tipo de mídia grava `kind`, `body` e `meta` certos e despacha (ou não) o job (`Queue::fake`); sem etapa da IA cai na humana; sem etapa ativa 409.
- `tests/Unit/Support/PhoneNormalizerTest`: com e sem 9º dígito, fixo, com `+`, com `00`, outro país, inválidos.
- `tests/Feature/Api/Integrations/AiMessagesTest` e `HandoffTest`: sucesso, 404, 409 em conversa fechada e em conversa com humano, 422.
- `tests/Feature/Api/Integrations/ConversationShowTest`: formato, `history` com humano.
- `tests/Feature/Jobs/ProcessInboundMediaTest`: áudio baixa, grava no disco falso, transcreve e troca o corpo e o preview; imagem grava sem transcrever; PDF grava; documento não PDF marca erro; mídia expirada marca falha; transcrição sem fala; transcrição indisponível; job idempotente.
- `tests/Feature/Livewire/Chat/...`: renderização de áudio com e sem arquivo, imagem, documento.
- As suítes das Actions existentes continuam passando; `RecordInboundMessage` ganha casos com o DTO.

## Critérios de conclusão

- As quatro rotas respondem como descrito, com os três portões verdes (`sail test --compact`, PHPStan nível 7 sem erros, Pint).
- Um payload real da Meta (anonimizado, em `tests/Fixtures/meta/`) com texto, áudio, imagem, documento, localização e reaction passa pelo inbound e produz os registros esperados.
- Job de mídia roda contra fakes e deixa o Chat mostrando áudio com transcrição e imagem.
- `docs/api-n8n.md` escrito; `docs/ecossistema.md` e `CLAUDE.md` atualizados.
- Branch `feature/api-n8n` parada no último commit local, aguardando o dono para merge e push.
