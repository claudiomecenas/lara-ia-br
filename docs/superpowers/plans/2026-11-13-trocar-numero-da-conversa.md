# Trocar o número da conversa — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objetivo:** o atendente troca o número da conversa no Chat, e a janela de 24 horas passa a valer por número.

**Arquitetura:** cada mensagem recebida grava o número por onde chegou (`messages.whatsapp_number_id`). `Conversation::lastInboundAtOn()` calcula a janela de um número. A Action `SwitchConversationNumber` troca o número e recalcula `last_inbound_at`, e `SendTemplateMessage` passa a usar o mesmo cálculo. Um link na faixa do número, no `ConversationThread`, abre a janela de troca.

**Stack:** Laravel 13, Livewire, Filament 5 (Actions), Pest, PostgreSQL pelo Sail.

**Spec:** `docs/superpowers/specs/2026-11-13-trocar-numero-da-conversa-design.md`

## Restrições gerais

- Regras absolutas do `CLAUDE.md`: nada de `migrate:fresh`/`refresh`/`rollback` nem escrita em massa no banco local. Só `sail artisan migrate` para frente. Nunca `git push` nem `merge`. Commits só nesta branch (`feature/trocar-numero-da-conversa`).
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (zero erros) e `vendor/bin/pint --dirty --format agent`.
- Código em inglês; rótulos e mensagens em português, exatamente como na spec.
- Datas mostradas na tela passam por `App\Support\LocalTime::format(..., 'd/m H:i')`.
- Nenhum model em propriedade pública do Livewire; regra de negócio só na Action.

## Pontos para a revisão

1. Mensagem recebida em outra conversa do mesmo contato (inclusive fechada) conta para a janela do número. Teste na Tarefa 1.
2. Corrida: o cliente escreve pelo número de destino enquanto a janela de troca está aberta. A Action recalcula com a linha travada, então vale a mensagem mais nova. Coberto pelo cálculo dentro da transação (Tarefa 2).
3. Número desativado depois de a janela abrir: a Action recusa, e o link some se só sobrar o número atual. Testes nas Tarefas 2 e 3.
4. Conversa sem número próprio (`whatsapp_number_id` nulo, sai pelo padrão): o "número atual" é `sendingNumber()`, e o padrão não aparece na lista. Teste na Tarefa 3.
5. Mensagem recebida pela API do n8n ou pelo simulador, sem número: grava nulo e não abre janela nenhuma. Teste na Tarefa 1.

---

### Tarefa 1: a mensagem recebida guarda o número, e a janela é calculada por número

**Arquivos:**
- Criar: `database/migrations/2026_11_13_100000_add_whatsapp_number_id_to_messages_table.php`
- Alterar: `app/Models/Message.php` (Fillable, `@property int|null $whatsapp_number_id`, relação `whatsappNumber(): BelongsTo`)
- Alterar: `app/Actions/Atendimento/RecordInboundMessage.php`, `app/Actions/Atendimento/ReceiveWhatsappMessage.php`, `app/Models/Conversation.php`
- Testes: `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`, `tests/Feature/Models/ConversationWhatsappWindowTest.php` (novo, ou o arquivo de model da conversa que já testar `whatsappWindowOpen`)

**Interfaces:**
- Produz: `RecordInboundMessage::handle(Conversation $conversation, string $body, ?InboundWhatsappMessage $inbound = null, ?WhatsappNumber $number = null): Message`
- Produz: `Conversation::lastInboundAtOn(WhatsappNumber $number): ?CarbonImmutable` devolve o `max(messages.created_at)` de `type = inbound` e `whatsapp_number_id = $number->id`, em qualquer conversa com o mesmo `contact_id` (`Conversation::withLegacy()`; simulações não entram pelo escopo, nem precisam).

- [ ] **Passo 1: escrever os testes que falham**
  - `ReceiveWhatsappMessageTest`: `it('records the number the message arrived by')`. Recebe por um número cadastrado e espera `Message::firstOrFail()->whatsapp_number_id === $number->id`. E `it('records no number when the event has none')`, com `phoneNumberId` nulo, espera `null`.
  - `lastInboundAtOn`:
    - devolve o `created_at` da última recebida por aquele número;
    - ignora as recebidas por outro número e as enviadas pela equipe com o mesmo número;
    - conta uma recebida numa conversa **fechada** anterior do mesmo contato;
    - ignora outro contato;
    - devolve `null` sem registro.
- [ ] **Passo 2:** `vendor/bin/sail test --compact --filter='records the number|lastInboundAtOn'` deve FALHAR (coluna inexistente).
- [ ] **Passo 3:** criar a migration (`foreignId('whatsapp_number_id')->nullable()->constrained('whatsapp_numbers')->nullOnDelete()`, sem backfill, com `down` usando `dropConstrainedForeignId`) e rodar `vendor/bin/sail artisan migrate`. Depois, alterar o model `Message`. `RecordInboundMessage` grava `'whatsapp_number_id' => $number?->id`. `ReceiveWhatsappMessage` passa `$number` na linha 99. Por fim, criar `lastInboundAtOn` no model `Conversation`.
- [ ] **Passo 4:** rodar o filtro de novo, que deve passar. Depois, os três portões.
- [ ] **Passo 5:** commit `feat: record the number each inbound message arrived by`.

### Tarefa 2: Action `SwitchConversationNumber` e a retomada com a janela por número

**Arquivos:**
- Criar: `app/Actions/Atendimento/SwitchConversationNumber.php`
- Alterar: `app/Actions/Atendimento/SendTemplateMessage.php:72`
- Testes: `tests/Feature/Actions/SwitchConversationNumberTest.php` (novo), `tests/Feature/Actions/SendTemplateMessageTest.php`

**Interfaces:**
- Consome: `Conversation::lastInboundAtOn()` (Tarefa 1).
- Produz: `SwitchConversationNumber::handle(Conversation $conversation, User $user, WhatsappNumber $number): void`. Usa `LocksConversation`, `DB::transaction` e `RecordConversationEvent`, e chama `$conversation->refresh()` no fim.
- Produz: `SwitchConversationNumber::canTalkBy(Conversation $conversation, WhatsappNumber $number): bool`, estático e público. É verdadeiro quando `lastInboundAtOn($number)` está a menos de `Conversation::WHATSAPP_WINDOW_HOURS` ou quando o número tem `WhatsappTemplate` ativo. A tela usa o mesmo método.

Recusas (`ConversationActionNotAllowed`), na ordem, com o texto exato:
1. `'WhatsApp não configurado neste ambiente'` (`WhatsappCloudApi::isConfigured()`)
2. `'Esta conversa não aceita mensagens'` (`! isWritable()`)
3. `'Simulações não enviam mensagens pelo WhatsApp'`
4. `'Este número está desativado'`
5. `'A conversa já está neste número'` (`$number->id === sendingNumber()?->id`)
6. `'Este número não tem como falar com o cliente agora'` (`! canTalkBy`)

Efeito: `forceFill(['whatsapp_number_id' => $number->id, 'last_inbound_at' => $locked->lastInboundAtOn($number)])->save()` e o evento `"{$user->name} passou a conversa para o número {$number->label} ({$number->formattedPhone()})"`.

- [ ] **Passo 1: escrever os testes que falham** em `SwitchConversationNumberTest`. A base é a conversa no Principal; o Campanhas tem um modelo ativo; `fakeWhatsapp()`.
  - `it('moves the conversation and opens the window when the client wrote to that number lately')`: recebida pelo Campanhas há 2 h; espera `whatsapp_number_id` do Campanhas, `whatsappWindowOpen()` verdadeiro e o evento com o texto exato.
  - `it('leaves the window closed when the client wrote to that number long ago or never')`, com dataset de 30 h e de nenhuma mensagem; espera a janela fechada (`last_inbound_at` igual à de 30 h ou nulo).
  - `it('keeps the assignee and the stage')`.
  - Uma recusa por pré-condição, cada uma sem mudar número, janela nem eventos. A 6ª: Campanhas sem modelo e sem recebida recente.
  - `SendTemplateMessageTest:133`: renomear para `'moves the conversation to the number of the template and takes the window of that number'`. Esperar `last_inbound_at` nulo sem registro, e acrescentar o caso com recebida pelo número do modelo há 2 h (janela aberta).
- [ ] **Passo 2:** `vendor/bin/sail test --compact --filter='SwitchConversationNumber|SendTemplateMessage'` deve FALHAR.
- [ ] **Passo 3:** implementar a Action. Em `SendTemplateMessage`, trocar `'last_inbound_at' => null` por `$locked->lastInboundAtOn($number)` e atualizar o PHPDoc da classe, que hoje diz que a janela fecha.
- [ ] **Passo 4:** rodar o filtro (deve passar) e os três portões.
- [ ] **Passo 5:** commit `feat: switch the number of a conversation, with the window counted per number`.

### Tarefa 3: link "Trocar número" no Chat

**Arquivos:**
- Alterar: `app/Livewire/Chat/ConversationThread.php` e `resources/views/livewire/chat/conversation-thread.blade.php` (faixa `data-whatsapp-bar`, linhas 65-80)
- Teste: `tests/Feature/Livewire/Chat/WhatsappSendingTest.php`, num `describe('switching the number')`

**Interfaces:**
- Consome: `SwitchConversationNumber::handle` e `::canTalkBy` (Tarefa 2).
- Produz: `ConversationThread::switchNumberAction(): Action` (nome `switchNumber`) e `ConversationThread::switchableNumbers(): array<int, array{label: string, description: string, enabled: bool}>`, indexado por id, com os números ativos exceto `sendingNumber()`, em ordem de rótulo.

Textos exatos (da spec):
- Link: `Trocar número` (`->link()`, `Size::ExtraSmall`).
- Título: `Trocar o número da conversa`.
- Descrição: `As próximas mensagens da equipe saem pelo número escolhido. Se o cliente escrever por outro número, a conversa passa para ele.`
- Campo `Radio::make('whatsapp_number_id')`, rótulo `Número`. As opções são `"{label} · {formattedPhone}"` e as descrições:
  - `Janela aberta até {d/m H:i}`;
  - `Fora da janela: envie uma mensagem de retomada depois de trocar`;
  - `Fora da janela e sem mensagem de retomada cadastrada`, com o item desabilitado (`disableOptionWhen`).
- Valor inicial: o primeiro com a janela aberta; senão, o primeiro habilitado.
- Botão: `Trocar`. Sucesso: notificação `Conversa passada para o número {label}`.

Visibilidade: `whatsappState` em `window_open` ou `window_closed`, e `switchableNumbers()` não vazio. O link fica na faixa, junto do rótulo do número, nos dois estados da janela. A ação busca o número com `WhatsappNumber::query()->where('is_active', true)->findOrFail($id)` e chama a Action por `perform()`.

- [ ] **Passo 1: escrever os testes que falham.** A base é o `beforeEach` do arquivo, mais o número Campanhas com modelo.
  - `it('offers the switch only with another active number')`: com um número só, `assertActionHidden('switchNumber')`; com dois, visível. Também oculto em simulação e com `whatsappState` `off`.
  - `it('lists the other numbers with the window of each')`: Campanhas com recebida há 2 h mostra `Janela aberta até` e o horário de São Paulo. Um terceiro número, sem modelo e sem recebida, aparece com `enabled` falso.
  - `it('lists no default number when the conversation goes out by it without a number of its own')`.
  - Cenário do print, `it('switches back to the number the client wrote to lately and answers in free text')`:
    - recebida pelo Campanhas há 2 h;
    - a conversa está no Principal;
    - `callAction('switchNumber', ['whatsapp_number_id' => campanhas])`;
    - `assertSee('passou a conversa para o número Campanhas')` e `assertSeeHtml('data-chat-composer')`;
    - `SendAgentMessage` grava uma mensagem pendente, e `DeliverWhatsappMessage` é enfileirado.
  - `it('switches to a number with the window closed and shows the re-engagement bar')`: `assertSee('Fora da janela de 24 h')` e `assertSee('Enviar mensagem de retomada')`.
- [ ] **Passo 2:** `vendor/bin/sail test --compact --filter='switching the number'` deve FALHAR.
- [ ] **Passo 3:** implementar a ação e a faixa. Rodar `npm run build`, porque a faixa ganha markup novo.
- [ ] **Passo 4:** rodar o filtro (deve passar) e os três portões.
- [ ] **Passo 5:** commit `feat: switch the conversation number from the chat`.

### Tarefa 4: documentação

**Arquivos:** `docs/envio-whatsapp.md`, `CLAUDE.md`, `docs/superpowers/specs/2026-11-13-trocar-numero-da-conversa-design.md`

- [ ] **`docs/envio-whatsapp.md`:** passo "Trocar o número da conversa" no roteiro do dono. Abrir uma conversa que o cliente usou pelos dois números, clicar em "Trocar número" na faixa, conferir a janela de cada número, trocar e responder em texto livre. Deploy: `php artisan migrate --force`.
- [ ] **`CLAUDE.md`, item "Envio pelo WhatsApp":** acrescentar "a conversa troca de número à mão por `SwitchConversationNumber`; a janela é por número: a mensagem recebida guarda `whatsapp_number_id` e `Conversation::lastInboundAtOn()` dá a janela de cada número". Na tabela "Estado atual", acrescentar a linha da branch.
- [ ] **Spec:** a nota "Estado" vira "aprovada pelo dono em 2026-11-13; implementada em `feature/trocar-numero-da-conversa`".
- [ ] **Commit:** `docs: switching the conversation number`.
