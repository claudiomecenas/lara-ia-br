# Ordenação das etapas — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objetivo:** cada pessoa escolhe, em cada etapa do quadro, a ordem dos cartões: "Espera por resposta" (padrão), "Mais recentes" ou "Manual".

**Arquitetura:**
- **A espera:** `conversations.awaiting_reply_since` é mantida por `Conversation::recordActivity` e pelo `HandOffFromAi`. As conversas que já existem e as levadas do legado ao quadro são preenchidas por `AwaitingReplyBackfill`.
- **A escolha:** fica em `users.stage_sorts` (JSON) e é gravada pela Action `SetStageSort`.
- **A ordenação:** a página `Atendimento` ordena a coleção de cada etapa em PHP.
- **O arrasto:** dentro de uma coluna que não está em "Manual", a ordem vista é gravada por `ReorderStageConversations`.

**Stack:** Laravel 13, Livewire 4 (`wire:sort`), Filament 5, Pest, PostgreSQL pelo Sail.

**Spec:** `docs/superpowers/specs/2026-11-13-ordenacao-das-etapas-design.md`

## Restrições gerais

- Regras absolutas do `CLAUDE.md`:
  - só `sail artisan migrate` para frente;
  - nenhuma escrita em massa à mão;
  - nada de `push`/`merge` sem o dono;
  - commits só em `feature/ordenacao-das-etapas`.
- Portões antes de cada commit: suíte, PHPStan com zero erros, Pint. Mais `npm run build` quando houver Blade/Tailwind novo.
- Rótulos exatos: "Espera por resposta", "Mais recentes", "Manual".
- A espera nunca mexe em `unread_count`, `needsAttention` nem nos avisos. A marca amarela do transferido continua vindo de `handed_off_at`.

## Pontos para a revisão

1. A mesma mensagem recebida passa duas vezes por `recordActivity` (mídia processada). A espera não pode mudar. Teste na Tarefa 1.
2. Conversa reaberta (`ReopenConversation`) mantém a marca que tinha. É aceitável, então não há código.
3. `stage_sorts` com etapa apagada ou valor estranho no JSON: `stageSort` cai em "Espera por resposta". Teste na Tarefa 2.
4. Um arrasto dentro da coluna cuja lista mudou no meio (outra pessoa moveu um cartão): `ReorderStageConversations` ignora ids estranhos e põe no fim os que faltarem. Teste na Tarefa 3.
5. Etapa da Bela em "Espera por resposta": a resposta dela tira a marca. Teste na Tarefa 1.

---

### Tarefa 1: a espera por resposta na conversa

**Arquivos:**
- Criar: `database/migrations/2026_11_13_110000_add_awaiting_reply_since_to_conversations_table.php` e `app/Support/AwaitingReplyBackfill.php`
- Alterar:
  - `app/Models/Conversation.php`: `@property CarbonImmutable|null $awaiting_reply_since`, fillable, cast `immutable_datetime`, `recordActivity`;
  - `database/factories/ConversationFactory.php`: `'awaiting_reply_since' => null` e o estado `awaitingReplySince(CarbonImmutable $at)`;
  - `app/Actions/Atendimento/HandOffFromAi.php`;
  - `app/Actions/Legacy/PromoteLegacyConversations.php`;
  - `database/seeders/DemoSeeder.php`, se ele gravar conversa com mensagens sem passar por `recordActivity`.
- Testes: `tests/Feature/Models/AwaitingReplyTest.php` (novo), `tests/Feature/Actions/HandOffFromAiTest.php`, `tests/Feature/Actions/PromoteLegacyConversationsTest.php`

**Interfaces:**
- Produz `Conversation::recordActivity(Message $message)`: inbound põe `awaiting_reply_since = $message->created_at` se ela estiver nula; outbound e ai põem `null`. O resto como hoje.
- Produz `AwaitingReplyBackfill::run(?int $conversationId = null): int`, uma instrução SQL (`update … from (…)`).
  - Abrange as conversas abertas, não simuladas e não legado, e só uma quando recebe `$conversationId`.
  - Grava em `awaiting_reply_since`:
    - sem `handed_off_at`: o `min(created_at)` das inbound posteriores à última outbound/ai (ou de todas as inbound, quando não há resposta);
    - com `handed_off_at` e sem outbound depois dele: o `least(handed_off_at, aquela primeira inbound)`;
    - nos demais casos, `null`.
  - Devolve as linhas afetadas.
- A migration cria a coluna e chama `AwaitingReplyBackfill::run()`, exceto em `app()->runningUnitTests()`, como em `2026_11_12_100000`.

- [ ] **Passo 1: testes que falham.**
  - `AwaitingReplyTest`:
    - `it('marks the wait on a message of the client and keeps the first one')`;
    - `it('clears the wait on a reply of the team, of the ai and on a template')`, usando `RecordsTeamMessage` pela `SendAgentMessage` e `RecordAiMessage`;
    - `it('ignores notes and events')`;
    - `it('keeps the time when the media of the same message is processed')`, chamando `recordActivity` duas vezes com a mesma mensagem.
  - Backfill:
    - `it('fills the wait from the first message of the client after the last reply')`;
    - `it('leaves answered conversations without a wait')`;
    - `it('counts every message of the client when nobody answered')`;
    - `it('marks a conversation handed off by the ai and not answered since')`;
    - `it('leaves closed, simulated and legacy conversations alone')`.
  - `HandOffFromAiTest`: `it('leaves the conversation waiting for the team, even after the last message of the ai')`, com `awaiting_reply_since` igual à hora do handoff (`setTestNow`).
  - `PromoteLegacyConversationsTest`: a conversa promovida com a última mensagem do cliente ganha `awaiting_reply_since`; a respondida fica nula.
- [ ] **Passo 2:** `vendor/bin/sail test --compact --filter='AwaitingReply|leaves the conversation waiting|Promote'` deve FALHAR.
- [ ] **Passo 3:** implementar. Rodar `vendor/bin/sail artisan migrate` (só para frente). No `HandOffFromAi`, incluir `'awaiting_reply_since' => $locked->awaiting_reply_since ?? now()` no `forceFill` que já existe. No `PromoteLegacyConversations`, chamar `AwaitingReplyBackfill::run($conversation->id)` depois do `update`.
- [ ] **Passo 4:** rodar o filtro (deve passar) e os três portões.
- [ ] **Passo 5:** commit `feat: keep when the client started waiting for a reply`.

### Tarefa 2: a escolha da ordem por pessoa e por etapa

**Arquivos:**
- Criar:
  - `app/Enums/StageSort.php`;
  - `database/migrations/2026_11_13_110100_add_stage_sorts_to_users_table.php` (`json('stage_sorts')->nullable()`);
  - `app/Actions/Atendimento/SetStageSort.php`.
- Alterar: `app/Models/User.php` (`@property array<string, string>|null $stage_sorts`, cast `array`, fillable, `stageSort()`) e `database/factories/UserFactory.php`, se ela listar as colunas.
- Testes: `tests/Feature/Actions/SetStageSortTest.php` (novo)

**Interfaces:**
- Produz `enum StageSort: string { Awaiting = 'awaiting'; Recent = 'recent'; Manual = 'manual'; }`, com `label(): string` e `static options(): array<string, string>` na ordem Awaiting, Recent, Manual.
- Produz `User::stageSort(Stage|int $stage): StageSort`, com `StageSort::tryFrom(...) ?? StageSort::Awaiting`.
- Produz `SetStageSort::handle(User $user, Stage $stage, StageSort $sort): void`. Awaiting remove a chave; as outras gravam `(string) $stage->id => $sort->value`. O gravado é `forceFill(['stage_sorts' => $sorts === [] ? null : $sorts])->save()`.

- [ ] **Passo 1: testes que falham.**
  - `it('starts every stage waiting for a reply')`;
  - `it('stores the choice per stage')`;
  - `it('goes back to the default by removing the key')`;
  - `it('leaves other users and other stages alone')`;
  - `it('falls back to the default on an unknown value')`, com `stage_sorts = ['5' => 'bogus']`.
- [ ] **Passo 2:** o filtro `SetStageSort` deve FALHAR.
- [ ] **Passo 3:** implementar e rodar o `migrate`.
- [ ] **Passo 4:** rodar o filtro (deve passar) e os portões.
- [ ] **Passo 5:** commit `feat: store the order each user picks for each stage`.

### Tarefa 3: o quadro ordenado, o seletor e o arrasto

**Arquivos:**
- Criar: `app/Actions/Atendimento/ReorderStageConversations.php`
- Alterar: `app/Filament/Pages/Atendimento.php` e `resources/views/filament/pages/atendimento.blade.php`
- Testes: `tests/Feature/Filament/AtendimentoSortTest.php` (novo), `tests/Feature/Actions/ReorderStageConversationsTest.php` (novo) e, se quebrarem por depender da ordem manual, os testes existentes do quadro (põem `StageSort::Manual` com `SetStageSort`)

**Interfaces:**
- Consome: `User::stageSort`, `SetStageSort` (Tarefa 2) e `awaiting_reply_since` (Tarefa 1).
- Produz `ReorderStageConversations::handle(Stage $stage, array<int> $conversationIds): void`, com `DB::transaction`.
  - Trava as conversas abertas da etapa com `lockForUpdate`, ordenadas por `ordered()`.
  - A sequência final é a dos ids pedidos que pertencem a essas conversas, seguida das restantes na ordem atual.
  - Grava `position` 0..n só onde muda. O tempo real sai pelo observer, sem nada à mão.
- Produz `Atendimento::sortConversations(Collection<int, Conversation> $conversations, StageSort $sort): Collection`, estático e público, testável direto:
  - **Awaiting:** primeiro as que têm `awaiting_reply_since`, crescente; depois as outras por `lastActivityAt()` (`last_message_at ?? opened_at`, linha 444 do model, conferir o nome) decrescente. Desempate pelo `id` crescente.
  - **Recent:** `lastActivityAt` decrescente, desempate pelo `id`.
  - **Manual:** sem mudança.
- Produz `Atendimento::setStageSort(int|string $stageId, string $sort): void`. Usa `Stage::query()->active()->findOrFail`; com `StageSort::tryFrom($sort)` nulo, não faz nada. Chama a Action e dá `unset($this->stages)`.
- Produz `Atendimento::stageSorts(): array<int, StageSort>`, `#[Computed]`, com a escolha do usuário logado para cada etapa ativa, usada pela Blade.
- `moveConversation($conversationId, $position, $stageId)` passa a ser:
  - **Mesma etapa, não Manual:** os ids da coluna na ordem vista (`sortConversations` sobre as abertas da etapa), sem o arrastado, com ele inserido em `$position`. Depois `ReorderStageConversations`, `SetStageSort(Manual)` e `unset($this->stages)`, sem notificação.
  - **Mesma etapa, Manual:** como hoje.
  - **Outra etapa:** `move(..., position: destino é Manual ? $position : 0, announce: true)`.
- Blade: dentro de cada `<section>`, um `<select>` nativo com `wire:sort:ignore`, `aria-label="Ordem de {{ $stage->name }}"`, `data-stage-sort="{{ $stage->id }}"`, as opções de `StageSort::options()`, o valor atual marcado e `wire:change="setStageSort({{ $stage->id }}, $event.target.value)"`.
  - No computador fica no `<header>` (ao lado do badge), sem iniciar arrasto da etapa (`x-on:pointerdown.stop` se o handle capturar).
  - No celular fica numa linha `lg:hidden`, acima do `<ul>`, com `min-h-11`.
  - O mesmo markup, mostrado por classes, segue a regra "um markup só" o quanto der: se houver duas instâncias do select, o teste filtra por `data-stage-sort`.

- [ ] **Passo 1: testes que falham.**
  - `ReorderStageConversationsTest`:
    - `it('stores the order given')`;
    - `it('ignores ids of another stage and closed conversations, keeping the missing ones at the end')`.
  - `AtendimentoSortTest`, com `loginAsAttendant()` e uma etapa com três conversas (A respondida e recente; B esperando há 3 h; C esperando há 1 h):
    - `it('shows a stage waiting for a reply by default')`: `assertSeeInOrder([B, C, A])`;
    - `it('orders by the latest message when picked')`;
    - `it('follows the dragged order when manual')`;
    - `it('keeps the order of each user')`: dois usuários, um em Recent e o outro no padrão;
    - `it('shows the current order in the picker')`: `assertSeeHtml('data-stage-sort')` e a opção marcada;
    - `it('ignores an unknown order')`;
    - `it('turns the stage manual for who drags inside it, keeping what he saw')`: em Awaiting, arrastar A para 0 deixa as posições A, B, C e põe o usuário em Manual, sem mudar o outro;
    - `it('drops a card dragged from another stage at the top of the manual order when the target is sorted')`;
    - `it('puts a card handed off by the ai on top with its yellow mark')`: `data-attention="handoff"` no primeiro cartão.
- [ ] **Passo 2:** os filtros `AtendimentoSort|ReorderStageConversations` devem FALHAR.
- [ ] **Passo 3:** implementar. Rodar `npm run build`.
- [ ] **Passo 4:** rodar a suíte inteira; ajustar os testes antigos do quadro que dependem da ordem manual, pondo a etapa em Manual. Depois, os portões.
- [ ] **Passo 5:** commit `feat: order each stage of the board by wait, latest or manual`.

### Tarefa 4: documentação

- [ ] **`CLAUDE.md`:** a linha em "Padrões adotados" (texto nos critérios da spec) e a linha de `feature/ordenacao-das-etapas` na tabela "Estado atual".
- [ ] **Spec:** a nota "Estado" vira "aprovada pelo dono em 2026-11-13; implementada em `feature/ordenacao-das-etapas`".
- [ ] **Commit** `docs: stage ordering`.
