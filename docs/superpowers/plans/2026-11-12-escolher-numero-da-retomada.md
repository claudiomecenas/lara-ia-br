# Escolher o número da retomada — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Quem atende escolhe, na janela "Mensagem de retomada" do Chat, por qual número ativo sai o modelo; a conversa passa a acontecer por esse número.

**Architecture:** O número é o do modelo: `SendTemplateMessage` deixa de exigir que o modelo seja do número da conversa e, quando é de outro, troca o número da conversa, fecha a janela e grava um evento, tudo na transação que já trava a linha. A mensagem guarda o número em `meta.template.whatsapp_number_id` e o job de entrega envia por ele. O componente Livewire do Chat ganha o campo de número na janela de retomada e passa a listar modelos de todos os números ativos.

**Tech Stack:** Laravel 13, Livewire 4, Filament 5 (Actions/Schemas), Pest 4, PostgreSQL via Sail.

**Spec:** `docs/superpowers/specs/2026-11-12-escolher-numero-da-retomada-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md` (banco, servidores, git, n8n) valem em toda tarefa; repassar no prompt de qualquer subagente.
- Branch `feature/escolher-numero-da-retomada`, criada a partir da `dev`. Nunca commitar na `main`; nunca `merge` nem `push` sem autorização do dono no turno.
- Sem migration. Só `conversations.whatsapp_number_id`, `conversations.last_inbound_at` e o `meta` da mensagem.
- Regra de negócio só nas Actions; o componente Livewire não decide nada sobre troca de número.
- Código em inglês; rótulos, mensagens e eventos em português, com os textos exatos da spec:
  - evento: `{Nome} passou a conversa para o número {rótulo} ({telefone})`, com `WhatsappNumber::formattedPhone()`;
  - recusa: `O número deste modelo está desativado`;
  - campo: `Enviar pelo número`; opção: `{rótulo} · {telefone formatado}`;
  - aviso: `A conversa passa a acontecer pelo número {rótulo} ({telefone}). O cliente vai receber a mensagem de um número diferente do que ele usou.`;
  - faixa sem modelo algum: `Nenhum modelo de mensagem cadastrado`.
- Testes Feature com Pest, factories, `fakeWhatsapp()` e `loginAsAttendant()`; nada sai para a Meta.
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress`, `vendor/bin/pint --dirty --format agent`. Mudou Blade ou classe Tailwind: `npm run build`.
- Commits em inglês (`feat:`, `fix:`, `docs:`), com o trailer `Co-Authored-By` do modelo em uso.

## Review Focus

1. **Modelo antigo, sem número guardado, reenviado depois de a conversa trocar de número:** segue pelo número atual da conversa, como hoje (decisão 11) — teste na Tarefa 2.
2. **Conversa sem número próprio cujo modelo é do número padrão:** não é troca; nenhum evento, `whatsapp_number_id` continua `null` e a janela não é mexida — teste na Tarefa 1.
3. **Retomada por outro número com a janela aberta no número antigo:** a janela fecha (`last_inbound_at` nulo) e o campo de texto some da tela — teste na Tarefa 1 (Action) e na Tarefa 3 (tela).
4. **Número do modelo desativado entre a gravação e a entrega:** a mensagem falha com `Nenhum número do WhatsApp ativo`, sem tentar outro número — teste na Tarefa 2.
5. **Cliente responde pelo número anterior depois da troca:** a conversa volta a ele com o evento que já existe e a janela abre — teste na Tarefa 3.

---

### Task 1: `SendTemplateMessage` troca a conversa de número

**Files:**
- Modify: `app/Actions/Atendimento/SendTemplateMessage.php`
- Test: `tests/Feature/Actions/SendTemplateMessageTest.php`

**Interfaces:**
- Consumes: `Conversation::sendingNumber(): ?WhatsappNumber`, `WhatsappTemplate::$number` (relação `number`), `RecordConversationEvent::handle(Conversation, string): Message`, `WhatsappNumber::formattedPhone(): string`.
- Produces: `SendTemplateMessage::handle(Conversation $conversation, User $user, WhatsappTemplate $template): Message` (assinatura igual). A mensagem passa a ter `meta.template.whatsapp_number_id` (int). Constante pública `SendTemplateMessage::NUMBER_INACTIVE = 'O número deste modelo está desativado'`.

- [ ] **Step 1: Ajustar o teste existente e escrever os novos, falhando**

No `beforeEach` nada muda. No teste `records the re-engagement message…`, o `meta` esperado passa a ser `['template' => ['name' => 'retomada_atendimento', 'language' => 'pt_BR', 'parameters' => ['Marina'], 'whatsapp_number_id' => $this->number->id]]`.

No teste `refuses an inactive template and one of another number, changing nothing`, retire a parte "of another number" (renomeie para `refuses an inactive template, changing nothing`).

Novos:

```php
it('moves the conversation to the number of the template, closes the window and records who did it', function () {
    $campaigns = WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200']);
    $template = WhatsappTemplate::factory()->for($campaigns, 'number')->create(['body' => 'Olá! Podemos continuar?']);
    $this->conversation->update(['whatsapp_number_id' => $this->number->id, 'last_inbound_at' => now()->subHour()]);

    $message = app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $template);

    $this->conversation->refresh();

    expect($this->conversation->whatsapp_number_id)->toBe($campaigns->id)
        ->and($this->conversation->last_inbound_at)->toBeNull()
        ->and($this->conversation->whatsappWindowOpen())->toBeFalse()
        ->and($message->meta['template']['whatsapp_number_id'])->toBe($campaigns->id)
        ->and($this->conversation->messages()->where('type', MessageType::Event)->pluck('body')->all())
        ->toContain('Ingrid passou a conversa para o número Campanhas (+55 (11) 99999-0200)');
    Queue::assertPushed(DeliverWhatsappMessage::class);
});

it('changes nothing about the number when the template is of the number the conversation already goes out by', function (?string $own) {
    $inboundAt = now()->subHours(2)->startOfSecond();
    $this->conversation->update(['whatsapp_number_id' => $own === 'own' ? $this->number->id : null, 'last_inbound_at' => $inboundAt]);

    app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $this->template);

    $this->conversation->refresh();

    expect($this->conversation->whatsapp_number_id)->toBe($own === 'own' ? $this->number->id : null)
        ->and($this->conversation->last_inbound_at?->equalTo($inboundAt))->toBeTrue()
        ->and($this->conversation->messages()->where('type', MessageType::Event)->where('body', 'like', '%passou a conversa%')->exists())->toBeFalse();
})->with(['own number' => ['own'], 'no number, goes out by the default' => [null]]);

it('refuses a template whose number is inactive, changing nothing', function () {
    $off = WhatsappNumber::factory()->create(['is_active' => false]);
    $template = WhatsappTemplate::factory()->for($off, 'number')->create();

    expect(fn () => app(SendTemplateMessage::class)->handle($this->conversation, $this->user, $template))
        ->toThrow(ConversationActionNotAllowed::class, 'O número deste modelo está desativado');

    expect($this->conversation->messages()->count())->toBe(0)
        ->and($this->conversation->fresh()->whatsapp_number_id)->toBeNull();
    Queue::assertNothingPushed();
});
```

Confira no arquivo como os eventos são identificados (`MessageType::Event` ou o que `RecordConversationEvent` grava) e use o mesmo critério nos três testes.

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/SendTemplateMessageTest.php`
Expected: os três novos e o do `meta` falham; os demais passam.

- [ ] **Step 3: Implementar em `SendTemplateMessage::handle`**

Dentro da transação, depois de `ensureSendingNumber($locked)` e da checagem de modelo ativo, na ordem:

1. `$number = $template->number`; se `! $number->is_active`, lança `ConversationActionNotAllowed(self::NUMBER_INACTIVE)`. Sai a recusa "Este modelo não é do número desta conversa".
2. Se `$number->id !== $locked->sendingNumber()?->id`: `forceFill(['whatsapp_number_id' => $number->id, 'last_inbound_at' => null])->save()` e grava o evento pelo `RecordConversationEvent` (injetado no construtor), antes de gravar a mensagem.
3. Acrescenta `'whatsapp_number_id' => $number->id` ao array `template` do `meta`.

O evento vem antes da mensagem para a ordem na conversa ser "passou a conversa… → modelo".

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/SendTemplateMessageTest.php`
Expected: PASS.

- [ ] **Step 5: Portões e commit**

Run: os três portões. Depois:

```bash
git add app/Actions/Atendimento/SendTemplateMessage.php tests/Feature/Actions/SendTemplateMessageTest.php
git commit -m "feat: a re-engagement template moves the conversation to its own number"
```

---

### Task 2: A entrega sai pelo número guardado no modelo

**Files:**
- Modify: `app/Jobs/DeliverWhatsappMessage.php`
- Test: `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`, `tests/Feature/Actions/RetryMessageDeliveryTest.php`

**Interfaces:**
- Consumes: `meta.template.whatsapp_number_id` (Tarefa 1).
- Produces: nenhuma interface nova. Regra: mensagem de modelo com número guardado sai por ele, se ativo; se inativo ou inexistente, falha com `DeliverWhatsappMessage::NO_ACTIVE_NUMBER`. Sem número guardado, ou texto livre: `Conversation::sendingNumber()`.

- [ ] **Step 1: Escrever os testes, falhando**

Em `DeliverWhatsappMessageTest.php`, seguindo os helpers `($this->pending)()` e `($this->deliver)($message)` do arquivo (confira como o teste `sends a template with its parameters` monta a mensagem de modelo e reutilize):

```php
it('sends a template by the number stored in it, even if the conversation is on another number by then', function () {
    $campaigns = WhatsappNumber::factory()->create(['phone_number_id' => '100000000000002']);
    $message = /* mensagem de modelo pendente com meta.template.whatsapp_number_id = $campaigns->id */;
    // a conversa segue no número do beforeEach

    ($this->deliver)($message);

    expect($this->api->sent[0]['phone_number_id'])->toBe('100000000000002');
});

it('fails a template whose stored number was deactivated, without trying another number', function () {
    $campaigns = WhatsappNumber::factory()->create(['is_active' => false]);
    $message = /* idem, com o número inativo */;

    ($this->deliver)($message);

    expect($this->api->attempts)->toBe(0)
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe('Nenhum número do WhatsApp ativo');
});

it('sends a template without a stored number by the number of the conversation, as before', function () {
    $other = WhatsappNumber::factory()->create(['phone_number_id' => '100000000000002']);
    $message = /* mensagem de modelo pendente sem whatsapp_number_id no meta */;
    $this->conversation->update(['whatsapp_number_id' => $other->id]);

    ($this->deliver)($message);

    expect($this->api->sent[0]['phone_number_id'])->toBe('100000000000002');
});
```

Em `RetryMessageDeliveryTest.php`:

```php
it('retries a template without moving the conversation or recording an event', function () {
    // mensagem de modelo falha, com meta.template.whatsapp_number_id de um segundo número ativo;
    // a conversa está no número do beforeEach
    // app(RetryMessageDelivery::class)->handle($message, $this->user)

    // expect: conversa com o mesmo whatsapp_number_id; nenhum evento "passou a conversa";
    // job despachado para a mensagem
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Jobs/DeliverWhatsappMessageTest.php tests/Feature/Actions/RetryMessageDeliveryTest.php`
Expected: os dois primeiros testes do job falham (saem pelo número da conversa); o terceiro e o do retry já passam e ficam como trava.

- [ ] **Step 3: Implementar em `DeliverWhatsappMessage::handle`**

Método privado `sendingNumberFor(Message $message): ?WhatsappNumber`: se `meta.template.whatsapp_number_id` é inteiro, devolve `WhatsappNumber::query()->whereKey($id)->where('is_active', true)->first()` (sem cair no padrão); senão, `$message->conversation->sendingNumber()`. O `handle` passa a usar esse método no lugar de `$conversation->sendingNumber()`.

- [ ] **Step 4: Rodar e ver passar**

Run: o mesmo comando do Step 2.
Expected: PASS.

- [ ] **Step 5: Portões e commit**

```bash
git add app/Jobs/DeliverWhatsappMessage.php tests/Feature/Jobs/DeliverWhatsappMessageTest.php tests/Feature/Actions/RetryMessageDeliveryTest.php
git commit -m "feat: a template is delivered by the number stored with it"
```

---

### Task 3: Campo "Enviar pelo número" na janela de retomada

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php` (computed `templates`, `sendTemplateAction`, `defaultTemplateCategory`, `templateTexts`)
- Modify: `resources/views/components/chat/window-notice.blade.php` (texto sem modelo)
- Test: `tests/Feature/Livewire/Chat/WhatsappSendingTest.php`, `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`

**Interfaces:**
- Consumes: `SendTemplateMessage::handle` (Tarefa 1).
- Produces (no componente, públicos como os atuais):
  - `templates(): Collection<int, WhatsappTemplate>` — modelos ativos de **todos os números ativos**, com `number` carregado, ordenados por rótulo do número e nome. Vazia quando `whatsappState` é `no_number` (decisão 10).
  - `templateNumbers(): array<int, string>` — id do número => `{rótulo} · {telefone formatado}`, só números com modelo, em ordem de rótulo.
  - `defaultTemplateNumberId(): ?int` — o `sendingNumber()` da conversa se ele tiver modelo; senão o primeiro de `templateNumbers()`.
  - `defaultTemplateCategory(?int $numberId = null): string` e `templateTexts(string $category, ?int $numberId = null): array` — passam a filtrar pelo número; `null` usa `defaultTemplateNumberId()`.
  - `numberSwitchWarning(?int $numberId): ?string` — o texto do aviso quando o número é diferente do `sendingNumber()` da conversa; `null` quando é o mesmo.

- [ ] **Step 1: Escrever os testes, falhando**

Em `WhatsappSendingTest.php` (o `beforeEach` já cria o número "Principal" `+55 (11) 99999-0100`, a conversa e o helper `($this->thread)()`; confira os nomes). Atualize `says so when the number has no re-engagement message registered` para o texto `Nenhum modelo de mensagem cadastrado` (sem "para este número"). Novos, todos com a conversa fora da janela:

```php
it('lets the attendant pick the number when more than one has templates, starting on the conversation\'s', function () {
    // Principal com modelo "Olá do Principal"; Campanhas (+5511999990200) com "Olá do Campanhas"
    ($this->thread)()
        ->mountAction('sendTemplate')
        ->assertSee('Enviar pelo número')
        ->assertSee('Principal · +55 (11) 99999-0100')
        ->assertSee('Campanhas · +55 (11) 99999-0200')
        ->assertSee('Olá do Principal')
        ->assertDontSee('Olá do Campanhas')
        ->assertDontSee('A conversa passa a acontecer pelo número');
});

it('lists the templates of the picked number and warns that the conversation moves', function () {
    ($this->thread)()
        ->mountAction('sendTemplate')
        ->setActionData(['whatsapp_number_id' => $campaigns->id])
        ->assertSee('Olá do Campanhas')
        ->assertDontSee('Olá do Principal')
        ->assertSee('A conversa passa a acontecer pelo número Campanhas (+55 (11) 99999-0200). O cliente vai receber a mensagem de um número diferente do que ele usou.');
});

it('hides the number field with a single number, as before', function () {
    // só o Principal tem modelo
    ($this->thread)()->mountAction('sendTemplate')->assertDontSee('Enviar pelo número');
});

it('offers the only number with templates and warns, when it is not the conversation\'s', function () {
    // Principal sem modelo; Campanhas com modelo
    ($this->thread)()
        ->assertSee('Enviar mensagem de retomada')
        ->mountAction('sendTemplate')
        ->assertDontSee('Enviar pelo número')
        ->assertSee('Olá do Campanhas')
        ->assertSee('A conversa passa a acontecer pelo número Campanhas (+55 (11) 99999-0200)');
});

it('starts on the first number by name when the conversation\'s has no template and two others have', function () {
    // Principal sem modelo; "Campanhas" e "Vendas" com modelo → vem "Campanhas" e o aviso
});

it('sends by the picked number and shows it in the bar of the conversation', function () {
    ($this->thread)()
        ->callAction('sendTemplate', ['whatsapp_number_id' => $campaigns->id, 'category' => 'utility', 'template_id' => $campaignsTemplate->id])
        ->assertHasNoActionErrors()
        ->assertSee('passou a conversa para o número Campanhas (+55 (11) 99999-0200)')
        ->assertSeeHtml('data-whatsapp-bar');

    expect($this->conversation->fresh()->whatsapp_number_id)->toBe($campaigns->id);
});

it('refuses a template that is not of the picked number', function () {
    // callAction com whatsapp_number_id do Campanhas e template_id do Principal →
    // notificação "Escolha uma mensagem de retomada", nada enviado
});

it('swaps the message field for the notice when a template by another number closes an open window', function () {
    // conversa DENTRO da janela, no Principal; SendTemplateMessage por Campanhas chamado direto (a tela
    // só oferece o botão fora da janela); depois ($this->thread)() mostra 'Fora da janela de 24 h'
    // e não mostra data-chat-composer
});

it('keeps asking for a number when the conversation has none to send by, even with templates elsewhere', function () {
    // número da conversa inativo, nenhum padrão ativo, outro número ativo com modelo
    ($this->thread)()->assertSee('Cadastre um número do WhatsApp para responder')->assertDontSee('Enviar mensagem de retomada');
});
```

Em `ReceiveWhatsappMessageTest.php` (use o helper de entrada do arquivo):

```php
it('opens the window without a switch event when the client answers by the number a template moved the conversation to', function () { /* … */ });

it('takes the conversation back to the previous number, with the existing event, when the client writes there after a template by another number', function () {
    // evento esperado: "Cliente passou a escrever pelo número Principal (…)"
});
```

Esses dois devem passar sem mudança de código (travam o comportamento que a spec diz que não muda).

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/WhatsappSendingTest.php tests/Feature/Actions/ReceiveWhatsappMessageTest.php`
Expected: os novos de `WhatsappSendingTest` falham, exceto os dois que só travam comportamento (janela fechada pela Action e "Cadastre um número"); os de `ReceiveWhatsappMessageTest` passam.

- [ ] **Step 3: Implementar no componente e na view**

- `templates`, `templateNumbers`, `defaultTemplateNumberId`, `defaultTemplateCategory`, `templateTexts`, `numberSwitchWarning` conforme o bloco Interfaces.
- No `schema` de `sendTemplateAction`, antes da categoria:
  - `ToggleButtons::make('whatsapp_number_id')`, rótulo `Enviar pelo número`, opções `templateNumbers()`, `default` `defaultTemplateNumberId()`, `live()`, visível só com mais de um número; ao mudar, redefine `category` para `defaultTemplateCategory($id)` e `template_id` para o primeiro de `templateTexts(...)`. Quando o campo está escondido, o estado ainda precisa valer `defaultTemplateNumberId()` (use `dehydratedWhenHidden()` ou leia o padrão no lugar de `$get`).
  - `Callout` de aviso (warning) com `numberSwitchWarning(...)`, visível quando não é `null`.
- Categoria, aviso de Marketing, lista de modelos e o texto "Nenhum modelo de … cadastrado para este número" passam a usar o número marcado.
- Na `action`: o modelo é procurado em `templates` por `id` **e** pelo número marcado; não achou, a notificação `Escolha uma mensagem de retomada` de hoje.
- `window-notice.blade.php`: `Nenhum modelo de mensagem cadastrado.`
- Nenhuma classe Tailwind nova é esperada; se entrar alguma, `npm run build`.

- [ ] **Step 4: Rodar e ver passar**

Run: o comando do Step 2, depois a suíte inteira do Chat: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat`
Expected: PASS.

- [ ] **Step 5: Portões e commit**

```bash
git add app/Livewire/Chat/ConversationThread.php resources/views/components/chat/window-notice.blade.php tests/Feature/Livewire/Chat/WhatsappSendingTest.php tests/Feature/Actions/ReceiveWhatsappMessageTest.php
git commit -m "feat: pick the number a re-engagement template goes out by"
```

---

### Task 4: Documentação

**Files:**
- Modify: `docs/envio-whatsapp.md` (na parte que explica a retomada: a escolha do número e o que acontece com a conversa)
- Modify: `CLAUDE.md` (padrão "Envio pelo WhatsApp": o modelo sai pelo número a que pertence e move a conversa; linha nova na tabela "Estado atual"; contagem da suíte; tirar "escolher o número ao iniciar uma conversa" de "Fora de escopo")
- Modify: `docs/superpowers/specs/2026-11-12-escolher-numero-da-retomada-design.md` (nota "Estado")

- [ ] **Step 1: Atualizar os três arquivos** com o que foi implementado, sem prometer o que não existe (merge e deploy são do dono).
- [ ] **Step 2: Portões e commit**

```bash
git add docs/envio-whatsapp.md CLAUDE.md docs/superpowers/specs/2026-11-12-escolher-numero-da-retomada-design.md
git commit -m "docs: picking the number of a re-engagement template"
```

---

## Depois do plano

Revisão fresca do branch por um subagente sem o contexto da implementação (com as regras absolutas no prompt), correções, e parar no último commit local para o dono decidir merge, push e deploy.
