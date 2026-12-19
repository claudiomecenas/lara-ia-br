# Responder mensagem, contato de agenda e preview de PDF — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** No Chat, a equipe responde citando uma mensagem (e vê a citação do cliente, inclusive sobre mensagens da Bela), o contato de agenda compartilhado vira cartão, e o PDF mostra a primeira página na fila de anexos e no balão.

**Architecture:** A citação é uma coluna (`messages.reply_to_message_id`) gravada só pelas Actions e entregue à Meta como `context.message_id` pelo job de entrega. O contato de agenda é um `MessageKind` novo com os dados em `meta`. A miniatura do PDF é desenhada no navegador por `pdfjs-dist` (entrada própria do Vite, carregada sob demanda), lendo o arquivo por uma rota do próprio Lara Atende.

**Tech Stack:** Laravel 13, Livewire 4, Filament 5, Alpine, Tailwind (tema do painel), Pest, PostgreSQL no Sail, `pdfjs-dist`, n8n (workflow `Lara-Atende-Bela`).

**Spec:** `docs/superpowers/specs/2026-12-15-responder-contatos-preview-pdf-design.md`. Leia a spec inteira antes de cada tarefa; este plano só fixa arquivos, nomes e testes.

## Global Constraints

- Regras absolutas do `CLAUDE.md` valem para todo executor (repasse-as no prompt de qualquer subagente): nunca `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed`, `DELETE/UPDATE/TRUNCATE/DROP` à mão, nem remoção de volume; só `sail artisan migrate` para frente. Nunca servidor de produção. Nunca `git merge`, `git push`, `reset --hard`, `commit --amend` de commit enviado. Commits só nesta branch (`feature/responder-contatos-preview-pdf`); conferir `git branch --show-current` antes de cada commit.
- n8n: só o workflow `Lara-Atende-Bela`; nunca ecoar `N8N_*`.
- Banco só pelo Sail: `vendor/bin/sail artisan ...`, `vendor/bin/sail test --compact`. Nunca duas suítes de teste ao mesmo tempo.
- Portões antes de **todo** commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignores), `vendor/bin/pint --dirty --format agent`.
- Mexeu em Blade ou classe Tailwind: `npm run build`.
- Código em inglês; rótulos, mensagens e docs em português. Commits em inglês (`feat:`, `fix:`, `docs:`), com o trailer `Co-Authored-By: Claude Fable 5.2 <noreply@anthropic.com>`.
- Models estritos e sem lazy loading: todo `create` lido na mesma requisição passa todas as colunas; toda consulta que desenha mensagem carrega `replyTo`.
- Regra de negócio só nas Actions; nenhum model em propriedade pública de Livewire.
- Dentro de `x-data` do campo e dos parciais dele, nunca aspas duplas, nem em comentário.
- Um corte só de tela, `lg`. Alvo de toque 44px abaixo dele. Nada de `sm:`/`md:`.
- Datas exibidas só por `App\Support\LocalTime`.
- Dados de exemplo sempre inventados (telefones, e-mails, nomes).
- Nenhuma biblioteca de CDN; tudo sai do nosso build.
- TDD: o teste falha antes da implementação. Uma tarefa = testes verdes + três portões + um commit.

## Review Focus

1. **Página que desenha balão sem carregar `replyTo`** (Simulador, Legado, histórico do contato, qualquer uso de `livewire.chat.message`): mensagem com citação não pode lançar por lazy loading; sem a relação carregada, o balão aparece sem o trecho. Teste na Tarefa 7.
2. **Contato de agenda malformado** (`contacts` que não é lista, `phones` como texto, `name` como string, itens nulos): vira "[Contato]" ou o que der para ler, nunca exceção nem "não suportada". Teste na Tarefa 8.
3. **Trecho citado com HTML, aspas, quebras de linha e emoji** (no balão e nos atributos `data-` lidos pelo botão): sai escapado, em uma linha, e não quebra o `x-data`. Teste nas Tarefas 1 e 7.
4. **Citação presa ao trocar de conversa ou depois de recusa**: `replyingToId` de uma conversa nunca vai junto do envio em outra; recusa da Action limpa a faixa. Teste na Tarefa 7.
5. **Citada apagada depois** (`nullOnDelete`) e citada que perdeu o `wamid` numa nova tentativa (`RetryMessageDelivery` zera o `wamid` da própria mensagem): a entrega sai sem citação, sem erro. Teste na Tarefa 5.

---

## Estrutura de arquivos

| Arquivo | Papel |
|---|---|
| `database/migrations/2026_12_15_000000_add_reply_to_message_id_to_messages_table.php` (criar) | coluna da citação |
| `app/Models/Message.php` | `replyTo()`, `isQuotable()`, PHPDoc, fillable |
| `app/Support/MessageQuote.php` (criar) | autor e trecho de uma mensagem citada |
| `app/Support/InboundWhatsappMessage.php` | `replyToWamid`, tipo `contacts` |
| `app/Support/SharedContacts.php` (criar) | lê a lista `contacts` da Meta e monta `meta.contacts` e o `body` |
| `app/Enums/MessageKind.php` | `Contacts` |
| `app/Actions/Atendimento/RecordInboundMessage.php` | resolve a citada |
| `app/Actions/Atendimento/{SendAgentMessage,SendAgentMedia}.php`, `Concerns/RecordsTeamMessage.php`, `Concerns/ChecksReplyTarget.php` (criar) | citação no envio |
| `app/Services/Whatsapp/*`, `tests/Support/FakeWhatsappCloudApi.php` | `replyToWamid` |
| `app/Jobs/DeliverWhatsappMessage.php` | entrega com citação e nova tentativa sem ela |
| `app/Actions/Atendimento/RecordAiMessage.php`, `app/Http/Requests/Api/Integrations/AiMessageRequest.php`, `app/Http/Controllers/Api/Integrations/ConversationController.php`, `app/Http/Resources/Integrations/{MessageResource,ConversationStateResource}.php` | Bela |
| `app/Livewire/Chat/ConversationThread.php`, `resources/views/livewire/chat/{message,reply-quote,reply-button,media-body,contact-cards}.blade.php`, `resources/views/components/chat/composer.blade.php` | telas |
| `app/Http/Controllers/MediaPreviewController.php` (criar), `routes/web.php` | PDF pela aplicação |
| `resources/js/chat-pdf.js` (criar), `vite.config.js`, `app/Providers/Filament/AdminPanelProvider.php`, `package.json` | miniatura |
| `docs/bela/{workflow.json,workflow.md,prompt.md}` | Bela lê a citação, n8n devolve o `wamid` |

---

### Task 1: Coluna da citação, `Message` e `MessageQuote`

**Files:**
- Create: `database/migrations/2026_12_15_000000_add_reply_to_message_id_to_messages_table.php`, `app/Support/MessageQuote.php`
- Modify: `app/Models/Message.php`, `database/factories/MessageFactory.php` (só se a factory listar colunas)
- Test: `tests/Feature/Models/MessageReplyTest.php`, `tests/Unit/Support/MessageQuoteTest.php`

**Interfaces:**
- Produces:
  - coluna `messages.reply_to_message_id` (`foreignId`, nula, `constrained('messages')->nullOnDelete()`, com índice);
  - `Message::replyTo(): BelongsTo<Message, $this>`;
  - `Message::isQuotable(): bool` — tipo `Inbound`, `Outbound` ou `Ai` e `wamid !== null`;
  - `App\Support\MessageQuote::author(Message $quoted, string $contactName): string` — `Inbound` → `$contactName`; senão `sender_name ?? 'Equipe'`;
  - `MessageQuote::role(Message $quoted): string` — `'lead'`, `'team'` ou `'ai'`;
  - `MessageQuote::excerpt(Message $quoted): string` — uma linha (espaços e quebras colapsados com `Str::squish`), até `MessageQuote::MAX = 140` caracteres com `…`.

- [ ] **Step 1: testes que falham.** `MessageQuoteTest` (use `Message::factory()->make()` ou `new Message` com `forceFill`; sem banco):

```php
it('cuts a long text to one line of 140 characters', function () {
    $quote = MessageQuote::excerpt(textMessage("Primeira linha\n\nsegunda  linha ".str_repeat('a', 200)));
    expect($quote)->toStartWith('Primeira linha segunda linha a')->and(mb_strlen($quote))->toBe(141)->and($quote)->toEndWith('…');
});
it('labels each kind', function (MessageKind $kind, array $meta, string $body, string $expected) {
    expect(MessageQuote::excerpt(message($kind, $body, $meta)))->toBe($expected);
})->with([
    'image with caption' => [MessageKind::Image, ['caption' => 'Ponto de encontro'], 'Ponto de encontro', 'Imagem: Ponto de encontro'],
    'image alone' => [MessageKind::Image, ['caption' => null], '[Imagem]', 'Imagem'],
    'audio transcribed' => [MessageKind::Audio, ['transcription' => Message::TRANSCRIPTION_DONE], 'Chego às dez', 'Áudio: Chego às dez'],
    'audio pending' => [MessageKind::Audio, ['transcription' => Message::TRANSCRIPTION_PENDING], 'Transcrevendo…', 'Áudio'],
    'document' => [MessageKind::Document, ['filename' => 'voucher.pdf'], 'voucher.pdf', 'Documento: voucher.pdf'],
    'sticker' => [MessageKind::Sticker, [], '[Figurinha]', '[Figurinha]'],
]);
it('keeps html as plain text', fn () => expect(MessageQuote::excerpt(textMessage('<b>"oi"</b>')))->toBe('<b>"oi"</b>'));
it('names the author by type', ...); // inbound → contact name; outbound → sender_name; ai → sender_name; null sender → 'Equipe'
it('gives the role by type', ...);   // lead / team / ai
```

`MessageReplyTest` (com banco): `replyTo` devolve a citada; apagar a citada deixa a coluna nula; `isQuotable()` verdadeiro para inbound/outbound/ai com `wamid`, falso sem `wamid`, para nota e para evento.

- [ ] **Step 2:** `vendor/bin/sail test --compact --filter='MessageQuoteTest|MessageReplyTest'` → FAIL (classe e coluna não existem).
- [ ] **Step 3:** criar a migration com `vendor/bin/sail artisan make:migration add_reply_to_message_id_to_messages_table` (renomeie para o nome acima), `down()` solta a FK e a coluna; rodar `vendor/bin/sail artisan migrate`. Implementar `Message` (fillable, `@property int|null $reply_to_message_id`, `@property-read Message|null $replyTo`) e `MessageQuote` conforme as interfaces. Em todo `Message::create`/`messages()->create` que lista colunas e cuja mensagem é lida em seguida, acrescentar `'reply_to_message_id' => null` (grep por `'wamid' =>` em `app/`).
- [ ] **Step 4:** os dois testes → PASS; suíte inteira verde.
- [ ] **Step 5:** portões e commit `feat: reply reference on messages and quote excerpt`.

### Task 2: Cliente cita (recebimento)

**Files:**
- Modify: `app/Support/InboundWhatsappMessage.php`, `app/Actions/Atendimento/RecordInboundMessage.php`
- Test: `tests/Unit/Support/InboundWhatsappMessageTest.php`, `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: `InboundWhatsappMessage::$replyToWamid` (`?string`, último parâmetro do construtor, padrão `null`), lido de `$message['context']['id']`.

- [ ] **Step 1: testes que falham.**
  - Unit: `context: {from, id: 'wamid.QUOTED'}` → `replyToWamid === 'wamid.QUOTED'`; `context: {forwarded: true}` → `null`; sem `context` → `null`; `context` que não é array → `null`.
  - Feature (`ReceiveWhatsappMessageTest`), cada um conferindo `reply_to_message_id` da mensagem gravada:
    - citada é mensagem da equipe com `wamid` na conversa aberta → id dela;
    - citada está numa conversa **fechada do mesmo contato** → id dela;
    - `wamid` desconhecido → `null`, mensagem gravada normalmente (`status` recorded);
    - `wamid` de mensagem de **outro contato** → `null`;
    - resposta a botão de modelo (`type: button` com `context.id`) → id do modelo.
- [ ] **Step 2:** rodar os dois arquivos → FAIL.
- [ ] **Step 3:** implementar. Em `RecordInboundMessage`, com a conversa travada: `Message::query()->where('wamid', $inbound->replyToWamid)->whereHas('conversation', fn ($q) => $q->withLegacy()->where('contact_id', $locked->contact_id))->value('id')` (confira os escopos globais da `Conversation`; a consulta não pode esconder conversa fechada do contato). Grava a coluna; ausência nunca lança.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: store which message the client replied to`.

### Task 3: `context.message_id` no cliente da Meta

**Files:**
- Modify: `app/Services/Whatsapp/{WhatsappCloudApi,GraphWhatsappCloudApi,UnconfiguredWhatsappCloudApi}.php`, `tests/Support/FakeWhatsappCloudApi.php`
- Test: o teste existente do `GraphWhatsappCloudApi` em `tests/Feature/Services/` (acrescentar casos)

**Interfaces:**
- Produces:
  - `sendText(string $phoneNumberId, string $to, string $body, ?string $replyToWamid = null): string`
  - `sendMedia(string $phoneNumberId, string $to, MessageKind $kind, string $mediaId, ?string $caption, ?string $filename, ?string $replyToWamid = null): string`
  - no fake: cada envio registrado ganha a chave `reply_to` (o `wamid` ou `null`), no mesmo registro em que o fake já guarda os envios; e `failingSendOnce(bool $transient, ?int $code = null, string $message = 'erro', bool $unconfirmed = false): self`, que falha só o **próximo** `sendText`/`sendMedia` e deixa os seguintes passarem (a Tarefa 5 usa).

- [ ] **Step 1: testes que falham** (Http::fake): `sendText` com `replyToWamid` manda `context.message_id` igual ao valor; sem ele o corpo **não tem** a chave `context`; o mesmo para `sendMedia` com imagem, documento e áudio; `sendTemplate` nunca tem `context`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** implementar; em `GraphWhatsappCloudApi::send` o `context` entra no `$payload` só quando não é nulo nem vazio.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: quote a message when sending over the Cloud API`.

### Task 4: Equipe cita (Actions)

**Files:**
- Create: `app/Actions/Atendimento/Concerns/ChecksReplyTarget.php`
- Modify: `app/Actions/Atendimento/{SendAgentMessage,SendAgentMedia}.php`, `app/Actions/Atendimento/Concerns/RecordsTeamMessage.php`
- Test: `tests/Feature/Actions/{SendAgentMessageTest,SendAgentMediaTest}.php`

**Interfaces:**
- Consumes: `Message::isQuotable()`.
- Produces:
  - `ChecksReplyTarget::replyTarget(Conversation $locked, ?int $replyToMessageId): ?int` — `null` entra, `null` sai; senão exige mensagem com `conversation_id === $locked->id` e `isQuotable()`, e lança `ConversationActionNotAllowed('Não é possível responder a esta mensagem.')`;
  - `SendAgentMessage::handle(Conversation $conversation, User $user, string $body, ?int $replyToMessageId = null): Message`;
  - `SendAgentMedia::handle(Conversation $conversation, User $user, array $files, ?string $caption = null, ?int $replyToMessageId = null): Collection` (a citação vai só na primeira mensagem); `handleStored` não muda;
  - `recordTeamMessage(..., ?string $mediaMime = null, ?int $replyToMessageId = null)`.

- [ ] **Step 1: testes que falham.**
  - `SendAgentMessageTest`: grava `reply_to_message_id`; recusa, com a mensagem exata acima e **nenhuma** mensagem nova no banco, quando a citada é de outra conversa, é nota, é evento, não tem `wamid` ou não existe; sem o parâmetro tudo como hoje.
  - `SendAgentMediaTest`: três arquivos com citação → só a primeira mensagem tem a coluna; áudio com citação grava; recusa não deixa mensagem nem arquivo no disco; `handleStored` nunca grava citação.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** implementar; a validação roda dentro da transação, depois de `lockConversation`, antes de gravar qualquer coisa.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: team replies quoting a message`.

### Task 5: Entrega com citação

**Files:**
- Modify: `app/Jobs/DeliverWhatsappMessage.php`
- Test: o teste existente do job em `tests/Feature/Jobs/`, `tests/Feature/Actions/RetryMessageDeliveryTest.php`

**Interfaces:**
- Consumes: Tasks 3 e 4.
- Produces: `meta.delivery.reply_dropped` (`true` quando a mensagem saiu sem a citação pedida).

Regra (spec, "Citação que a Meta não aceita"): o `wamid` da citada é `replyTo?->wamid`, e é ignorado quando `meta.delivery.reply_dropped` já é verdadeiro. Envio com citação recusado com `WhatsappSendFailed` que **não** é `transient` nem `unconfirmed` → uma segunda chamada, na mesma execução, sem citação; sucesso grava `reply_dropped = true`; falha segue o caminho de falha de hoje com o motivo da segunda. Para mídia, a segunda chamada reaproveita o `upload_id` (não sobe o arquivo de novo). `transient` e `unconfirmed` não mudam em nada.

- [ ] **Step 1: testes que falham.**
  - texto, imagem, documento e áudio com citação: o fake recebe `reply_to` igual ao `wamid` da citada;
  - modelo com `reply_to_message_id` preenchido à força: `sendTemplate` é chamado, sem citação;
  - `failingSendOnce(transient: false)` com citação → dois envios registrados (o segundo com `reply_to` nulo), mensagem `Sent`, `meta.delivery.reply_dropped === true`;
  - recusa permanente nas duas → `Failed` com o motivo, dois envios;
  - `transient` com citação → uma chamada, exceção relançada, `sending` liberado (como hoje);
  - `unconfirmed` com citação → uma chamada, `Failed` com `DeliverWhatsappMessage::UNCONFIRMED`;
  - recusa permanente **sem** citação → uma chamada só;
  - citada apagada (coluna nula) e citada sem `wamid` → envio sem citação, uma chamada, `reply_dropped` ausente;
  - `RetryMessageDelivery` de mensagem com citação → nova entrega leva a citação; de mensagem com `reply_dropped` → não leva.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** implementar; `pendingMessage()` passa a carregar `replyTo`.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: deliver the quote and fall back to a plain send when Meta refuses it`.

### Task 6: Bela — `wamid` da resposta e `reply_to` na API

**Files:**
- Modify: `app/Actions/Atendimento/RecordAiMessage.php`, `app/Http/Requests/Api/Integrations/AiMessageRequest.php`, `app/Http/Controllers/Api/Integrations/ConversationController.php`, `app/Http/Resources/Integrations/{MessageResource,ConversationStateResource}.php`
- Test: os testes existentes da API em `tests/Feature/Api/` (ai-messages e estado da conversa), `tests/Feature/Actions/RecordWhatsappStatusesTest.php`, o teste da `RecordAiMessage`

**Interfaces:**
- Produces:
  - `AiMessageRequest`: regra `wamid` `['nullable', 'string', 'max:100']`; `wamid(): ?string` (aparado; vazio vira `null`);
  - `RecordAiMessage::handle(Conversation $conversation, string $body, string $aiName, ?string $wamid = null): Message` — com `wamid` já existente **nesta conversa** devolve a mensagem existente sem gravar nem chamar `recordActivity` (marque com `$message->wasRecentlyCreated === false`); `wamid` existente em **outra** conversa grava a mensagem com `wamid` nulo;
  - `storeAiMessage` responde 201 quando criou e 200 quando devolveu a existente, mesmo corpo;
  - `MessageResource`: chave `reply_to` → `null` ou `['id' => int, 'type' => string, 'author' => 'lead'|'team'|'ai', 'excerpt' => string]`, só quando a relação está carregada e a citada é `isQuotable()` ou do tipo inbound/outbound/ai (nota nunca).

- [ ] **Step 1: testes que falham.**
  - `POST ai-messages` com `wamid` → 201, mensagem com o `wamid`; repetir o mesmo corpo → 200, **uma** mensagem no banco, `ai_messages` igual ao da primeira resposta; sem `wamid` → 201 como hoje; `wamid` com 101 caracteres → 422; `wamid` de outra conversa → 201 com `wamid` nulo.
  - `RecordWhatsappStatuses` com o `wamid` de uma mensagem da Bela (`delivered`, `read`, `failed`) → nada muda (`delivery_status` continua nulo).
  - `GET conversations/{id}`: mensagem do lead que cita a da Bela traz `reply_to` com `author: 'ai'` e o trecho; o mesmo dentro de `previous[0].messages`; mensagem sem citação traz `reply_to: null`; contar consultas ou usar `Model::preventLazyLoading` já ativo para provar que não há lazy loading.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** implementar; `ConversationStateResource::history` acrescenta `->with('replyTo')`.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: the Bela's messages keep the Meta id and the API tells what the lead quoted`.

### Task 7: Telas da citação (balão, botão, campo)

**Files:**
- Create: `resources/views/livewire/chat/reply-quote.blade.php`, `resources/views/livewire/chat/reply-button.blade.php`
- Modify: `resources/views/livewire/chat/message.blade.php`, `resources/views/livewire/chat/conversation-thread.blade.php`, `resources/views/components/chat/composer.blade.php`, `app/Livewire/Chat/ConversationThread.php`, `resources/css/filament/admin/theme.css` (só se o piscar do balão precisar de keyframe)
- Test: `tests/Feature/Livewire/` (teste novo `ConversationThreadReplyTest.php`), `tests/Feature/View/QuickMessagesViewTest.php` (continua verde), teste de view do balão existente em `tests/Feature/View/`

**Interfaces:**
- Consumes: `MessageQuote`, `SendAgentMessage`/`SendAgentMedia` com `$replyToMessageId`.
- Produces:
  - `ConversationThread::$replyingToId` (`public ?int`, sem `#[Locked]`; atenção: já existe `replyCarriedOver`, que é outra coisa);
  - `send`, `sendAttachments` e `sendVoice` passam `$this->replyingToId` às Actions e fazem `reset('replyingToId')` no sucesso **e** na recusa da Action; trocar de conversa zera; `sendNote` e `sendQuickMessage` nunca passam;
  - parcial `reply-quote` (`$message`, `$archived`): desenha `data-reply-quote` com `data-reply-target="{id}"` só quando `$message->relationLoaded('replyTo') && $message->replyTo !== null`;
  - parcial `reply-button`: `<button data-reply-button data-reply-id data-reply-author data-reply-excerpt aria-label="Responder">`, incluído por `message.blade.php` só quando a variável `$canReply` (passada pelo thread: campo completo na tela) é verdadeira, a mensagem é `isQuotable()` e não é `$archived`;
  - cada balão não arquivado ganha `id="message-{{ $message->id }}"`;
  - evento do navegador `chat-reply` com `detail: { id, author, excerpt }`; o campo guarda em `reply` (Alpine), grava `$wire.replyingToId = id` e foca o texto;
  - faixa `data-reply-preview` no campo (só com `attachments`), "Respondendo a {autor}", trecho, botão X (`aria-label="Cancelar resposta"`).

Comportamento (spec, "Tela (Chat)"): seta visível no `hover`/`focus-within` do balão a partir de `lg`; abaixo de `lg`, tocar no balão alterna a seta daquele balão e tocar fora esconde. Clique no trecho rola até `#message-{id}` e pisca; alvo fora da tela → nada. Esc cancela a resposta só quando emoji e mensagens rápidas estão fechados. Modo nota esconde a faixa sem apagá-la. A consulta `messages()` e as de conversas anteriores do thread carregam `replyTo`.

- [ ] **Step 1: testes que falham.**

```php
it('sends the reply reference and clears it', function () {
    // conversa aberta com a equipe, janela aberta, fakeWhatsapp(); $quoted = inbound com wamid
    Livewire::test(ConversationThread::class, [...])
        ->set('replyingToId', $quoted->id)->set('body', 'Fazemos sim')->call('send')
        ->assertSet('replyingToId', null);
    expect(Message::latest('id')->first()->reply_to_message_id)->toBe($quoted->id);
});
```

  Mais: `sendAttachments` e `sendVoice` com `replyingToId`; id de mensagem de **outra conversa** → notificação com "Não é possível responder a esta mensagem.", nada gravado, `replyingToId` nulo; `sendNote` com `replyingToId` setado grava nota sem citação; abrir outra conversa zera; balão cuja mensagem tem citação mostra `data-reply-quote`, o autor e o trecho; citada com `<script>` no texto aparece escapada e os atributos `data-reply-excerpt` também; `data-reply-button` aparece em inbound/outbound/ai com `wamid` e **não** em nota, evento, mensagem sem `wamid`, conversa com a Bela, fora da janela e conversa fechada; **Review Focus 1:** renderizar `livewire.chat.message` com uma mensagem que tem `reply_to_message_id` mas sem a relação carregada → renderiza sem exceção e sem `data-reply-quote`, e as páginas do Simulador e do Legado abrem com uma conversa contendo tal mensagem; o `QuickMessagesViewTest` (aspas duplas no `x-data`) continua verde.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** implementar; `npm run build`.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: reply to a message in the Chat`.

### Task 8: Contato de agenda (recebimento)

**Files:**
- Create: `app/Support/SharedContacts.php`
- Modify: `app/Enums/MessageKind.php`, `app/Support/InboundWhatsappMessage.php`, `app/Support/MessageQuote.php` (contato → primeira linha do `body`)
- Test: `tests/Unit/Support/SharedContactsTest.php`, `tests/Unit/Support/InboundWhatsappMessageTest.php`, `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`, o teste da `HarvestEmailsFromConversation`

**Interfaces:**
- Produces:
  - `MessageKind::Contacts = 'contacts'`, `label()` "Contato", `downloadsMedia()` falso;
  - `SharedContacts::fromMeta(mixed $contacts): array` → `list<array{name: string, organization: ?string, phones: list<array{phone: string, label: ?string}>, emails: list<string>}>`; constantes `MAX_CONTACTS = 10`, `MAX_PHONES = 10`, `MAX_EMAILS = 5`, `MAX_NAME = 150`;
  - `SharedContacts::body(array $contacts): string`;
  - `SharedContacts::displayPhone(string $phone): string` (`PhoneNormalizer::format` quando normaliza, senão o texto como veio) e `SharedContacts::copyValue(string $phone): string` (canônico com `+` quando normaliza, senão como veio).

Valores (spec, Parte 2): nome = `name.formatted_name`, senão `first_name` + `last_name`, senão "Contato sem nome"; telefone = `phones[].phone`, senão `'+'.wa_id`; rótulos `CELL`/`MOBILE`/`IPHONE` → "Celular", `WORK` → "Trabalho", `HOME` → "Casa", `MAIN` → "Principal", outro → `null`; `body` = uma linha por contato, `Contato: {nome}, {telefone formatado}, …`, sem telefone `Contato: {nome}`, **nunca e-mail**; lista vazia ou ilegível → `body` `[Contato]` e `meta.contacts` `[]`.

- [ ] **Step 1: testes que falham.**

```php
it('reads a shared contact', function () {
    $contacts = SharedContacts::fromMeta([[
        'name' => ['formatted_name' => 'Fulano de Tal', 'first_name' => 'Fulano'],
        'org' => ['company' => 'Empresa Exemplo'],
        'phones' => [['phone' => '+55 11 98888-0000', 'type' => 'CELL', 'wa_id' => '5511988880000'], ['phone' => '(11) 3333-0000', 'type' => 'WORK']],
        'emails' => [['email' => 'fulano@exemplo.com.br', 'type' => 'WORK']],
    ]]);
    expect($contacts)->toHaveCount(1)
        ->and($contacts[0]['name'])->toBe('Fulano de Tal')
        ->and($contacts[0]['organization'])->toBe('Empresa Exemplo')
        ->and($contacts[0]['phones'][0])->toBe(['phone' => '+55 11 98888-0000', 'label' => 'Celular'])
        ->and($contacts[0]['emails'])->toBe(['fulano@exemplo.com.br']);
    expect(SharedContacts::body($contacts))->toBe('Contato: Fulano de Tal, +55 (11) 98888-0000, (11) 3333-0000')
        ->not->toContain('@');
});
```

  (ajuste o texto esperado do segundo telefone ao que `PhoneNormalizer::format` devolve de fato para um fixo sem DDI; confira antes de fixar.) Mais: só `wa_id`; sem nome; dois contatos → duas linhas; tetos (12 contatos → 10, 12 telefones → 10, 7 e-mails → 5, nome de 300 → 150); **Review Focus 2:** `fromMeta('texto')`, `fromMeta(null)`, `fromMeta([null, 'x', ['name' => 'Só texto', 'phones' => 'nada', 'emails' => [null, ['email' => 5]]]])` não lançam e devolvem o que der para ler.
  - `InboundWhatsappMessageTest`: `type: contacts` → `kind` `Contacts`, `meta.contacts`, `body`, `downloadsMedia()` falso; os casos que usavam `contacts` como exemplo de não suportada passam a usar `interactive`.
  - `ReceiveWhatsappMessageTest`: grava `kind = contacts`; `Queue`/`Bus` sem `ProcessInboundMedia`; a contagem de `Contact` não muda por causa do número compartilhado.
  - colheita: conversa cuja única mensagem do cliente é um contato com e-mail em `meta` → nenhum `ContactEmail` criado.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** implementar. Em `fromMeta` do inbound, `contacts` lê `$message['contacts']` direto (o `$payload` genérico é para tipos cujo conteúdo é objeto).
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: receive shared address book contacts`.

### Task 9: Cartão do contato de agenda

**Files:**
- Create: `resources/views/livewire/chat/contact-cards.blade.php`
- Modify: `resources/views/livewire/chat/media-body.blade.php`, `resources/views/livewire/chat/message.blade.php` (o tipo `Contacts` entra no caminho que inclui `media-body` quando não arquivado)
- Test: teste de view novo `tests/Feature/View/ContactCardsViewTest.php`

**Interfaces:**
- Consumes: `SharedContacts::displayPhone`, `copyValue`.
- Produces: um `data-contact-card` por contato; cada telefone e e-mail com `<button data-copy="{valor}" aria-label="Copiar {valor}">`, que usa `navigator.clipboard.writeText` e mostra "Copiado" por 1,5 s (Alpine local, sem servidor).

- [ ] **Step 1: testes que falham.** Mensagem `Contacts` com dois contatos → dois `data-contact-card`, nome, empresa, telefones formatados, rótulo, e-mail, `data-copy="+5511988880000"`; nome com `<b>` escapado; `meta.contacts` vazio → mostra o `body` (`[Contato]`); renderização arquivada (`$archived = true`) → só o `body`, sem `data-contact-card`; nenhum `<img>` novo.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** implementar conforme o desenho da spec; `npm run build`.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: shared contact card in the Chat`.

### Task 10: Rota da prévia do PDF

**Files:**
- Create: `app/Http/Controllers/MediaPreviewController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Http/MediaPreviewControllerTest.php`

**Interfaces:**
- Produces: rota `media.preview`, `GET /media/{message}/preview`, middleware `auth`, `whereNumber('message')`; entrega o arquivo do disco `Message::MEDIA_DISK` por `Storage::disk(...)->response()`, com `Content-Type: application/pdf` e `Cache-Control: private, max-age=86400`.

- [ ] **Step 1: testes que falham** (`Storage::fake` do disco de mídia): PDF existente → 200, `content-type` `application/pdf`, o cabeçalho de cache, corpo igual aos bytes; mensagem de imagem → 404; áudio → 404; documento com `media_mime` diferente de PDF → 404; documento sem arquivo (`media_path` nulo) → 404; arquivo ausente do disco → 404; id inexistente → 404; visitante → redirecionado ao login.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** implementar no molde do `QuickMessageImageController`.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: serve a message's PDF through the app for the preview`.

### Task 11: Miniatura do PDF (script, fila de anexos, balão)

**Files:**
- Create: `resources/js/chat-pdf.js`
- Modify: `package.json`/`package-lock.json` (`pdfjs-dist`, versão exata), `vite.config.js`, `app/Providers/Filament/AdminPanelProvider.php` (acrescenta a entrada ao `@vite` do gravador e do emoji), `resources/views/components/chat/composer.blade.php`, `resources/views/livewire/chat/media-body.blade.php`
- Test: `tests/Feature/View/ChatPdfScriptTest.php` (molde do `ChatEmojiScriptTest`), `tests/Feature/Filament/AdminPanelLayoutTest.php`, teste de view do balão, `QuickMessagesViewTest` (continua verde)

**Interfaces:**
- Consumes: rota `media.preview`.
- Produces: `window.laraPdf.thumbnail(source, { width })` → `Promise<{ url: string, pages: number }>`; `source` é `File`/`Blob` ou endereço (string). Cache em `Map` por endereço para strings; para `File` quem chama libera o `blob:` (`URL.revokeObjectURL`).

- [ ] **Step 1:** antes de escrever, conferir a API atual da `pdfjs-dist` pelo Context7 (`getDocument`, `GlobalWorkerOptions.workerSrc`, `page.render`, liberação do documento) e como importar o worker pelo Vite (`?url`). Instalar com `npm install --save-exact pdfjs-dist`.
- [ ] **Step 2: testes que falham.**
  - `ChatPdfScriptTest` (lê `resources/js/chat-pdf.js` como texto): contém `import(` dinâmico de `pdfjs-dist`; o worker vem de import com `?url`; não contém `cdn`, `jsdelivr`, `unpkg` nem `http`; contém `new Map`; define `window.laraPdf`.
  - `vite.config.js` lista `resources/js/chat-pdf.js`; o painel logado carrega a entrada (mesmo teste que confere a do emoji).
  - View do balão: documento PDF com arquivo → um `data-pdf-preview` com `wire:ignore` e o endereço de `route('media.preview', $message)`, dentro do link para `route('media.show', $message)`; documento com outro mime → sem a área; PDF ainda "recebendo…" → sem a área; arquivado → sem a área; nenhum `<img>` novo.
- [ ] **Step 3:** FAIL.
- [ ] **Step 4:** implementar.
  - Script: desenha a página 1 num `canvas` fora do DOM, escala `min(devicePixelRatio, 2)`, exporta `toBlob` JPEG (qualidade 0.8), chama `destroy()` no documento, devolve `{ url, pages: pdf.numPages }`. Erro rejeita.
  - Fila de anexos: ao aceitar um PDF em `addFiles`, pedir `thumbnail(file, { width: 80 })` sem esperar; no sucesso gravar `item.url` e `item.pages` (o `div` de fundo das imagens passa a valer para o PDF; o ícone fica em `x-if="item.pdf && ! item.url"`); linha de baixo `item.pages ? (item.pages === 1 ? '1 página' : item.pages + ' páginas') + ' · ' + size(item.size) : size(item.size)`; `remove` e `clear` liberam o `blob:` do PDF. Se `window.laraPdf` não existe, nada acontece.
  - Balão: área `w-56 aspect-[4/3]`, fundo cinza com o ícone, `bg-cover bg-top`; `x-intersect.once` pede `thumbnail(url, { width: 448 })` e aplica como `background-image`; falha deixa o ícone.
  - `npm run build`.
- [ ] **Step 5:** PASS. Conferir no navegador sem interface (receita `reference-headless-browser-check` da memória: `puppeteer-core` + `/usr/bin/google-chrome`, contexto anônimo, `http://localhost`), **sem clicar em nenhum botão de ação de conversa**: (a) escolher um PDF inventado no clipe e ver a miniatura e "N páginas" na fila, depois remover com o X; (b) abrir uma conversa do banco local que já tenha PDF e ver a miniatura no balão; (c) nenhum erro no console e nenhum pedido a domínio externo. Se o banco local não tiver conversa com PDF, registrar isso em `docs/estado.md` como pendência de conferência do dono, sem criar dados à mão.
- [ ] **Step 6:** portões e commit `feat: first page preview for PDFs in the Chat`.

### Task 12: Workflow e prompt da Bela

**Files:**
- Modify: `docs/bela/workflow.json`, `docs/bela/workflow.md`, `docs/bela/prompt.md`
- Test: `tests/Feature/Docs/BelaWorkflowJsonTest.php` (e o teste de docs do prompt, se for outro arquivo)

**Interfaces:**
- Consumes: Task 6 (`wamid` em `ai-messages`, `reply_to` no histórico).

- [ ] **Step 1: testes que falham.** O corpo do nó "Gravar resposta" referencia `messages[0].id` do nó "Enviar WhatsApp" na chave `wamid`; o código do nó "Montar pedido" contém `reply_to` e o texto `respondendo a`; o prompt contém a frase nova e os títulos `## Conhecimento ensinado pela equipe` e `## Dados desta conversa` aparecem uma vez cada (teste já existente continua verde).
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** editar.
  - "Gravar resposta": `wamid` com expressão que dá vazio quando "Enviar WhatsApp" não devolveu id (nunca quebra a gravação).
  - "Montar pedido": na função que formata cada linha de `history` e de `previous[].messages`, com `m.reply_to` presente o autor vira `Lead (respondendo a "<excerpt>" de <Bela|Equipe|Lead>)`, usando `reply_to.author` (`ai` → nome da Bela, `team` → `Equipe`, `lead` → `Lead`); aspas duplas do trecho trocadas por aspas simples; sem `reply_to`, a linha é a de hoje.
  - `prompt.md`: uma frase na parte que explica o histórico: quando a linha do lead traz `respondendo a "…"`, ele usou a função de responder do WhatsApp e está falando daquela mensagem.
  - `workflow.md`: atualizar as seções 5/6 e 8.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: the Bela reads what the lead quoted and the n8n returns the Meta id`.
- [ ] **Step 6 (depois da revisão final, Tarefa 13):** publicar com `vendor/bin/sail artisan bela:publish-workflow` (só o workflow `Lara-Atende-Bela`; o comando confere o nome e preserva credenciais e os nós "Configuração"). Conferir a saída, sem ecoar chaves. A API antiga em produção ignora o `wamid` e o "Montar pedido" tolera a falta de `reply_to`, então a ordem com o deploy é livre. Registrar a publicação em `docs/estado.md`.

### Task 13: Documentação, revisão e parada

**Files:**
- Modify: `CLAUDE.md`, `docs/envio-whatsapp.md`, `docs/estado.md`, a nota "Estado" da spec

- [ ] **Step 1:** `CLAUDE.md`: três itens em "Padrões adotados" (citação: coluna, Actions, `isQuotable`, `MessageQuote`, entrega com nova tentativa sem citação, `wamid` da Bela, `replyingToId`, parciais; contato de agenda: `MessageKind::Contacts`, `SharedContacts`, e-mail fora do `body`; preview de PDF: `chat-pdf.js`, `media.preview`, `x-intersect`, sem `<img>`). `docs/envio-whatsapp.md`: `context.message_id`. `docs/estado.md`: a fase, o deploy (`migrate`, `npm run build`, reinício das filas) e o que o dono confere (responder citando texto, imagem, áudio e mensagem nova da Bela; cliente citando; contato de agenda; PDF na fila e no balão; PDF com senha).
- [ ] **Step 2:** portões e commit `docs: replying, shared contacts and PDF preview`.
- [ ] **Step 3:** revisão fresca do código da branch inteira (`git diff dev...HEAD`) por um subagente sem o contexto da implementação, com as regras absolutas no prompt e a seção "Review Focus" deste plano; corrigir o que for real (commit `fix: review findings on replying, shared contacts and PDF preview`).
- [ ] **Step 4:** publicar o workflow (Tarefa 12, Step 6).
- [ ] **Step 5:** parar no último commit local, relatar o estado e perguntar ao dono sobre merge em `dev`/`main` e push. Nada de merge nem push sem a autorização escrita dele no turno.
