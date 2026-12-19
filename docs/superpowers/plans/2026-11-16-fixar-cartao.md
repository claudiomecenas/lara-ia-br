# Fixar cartão no quadro Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fixar cartões no topo das colunas do quadro, para o time todo, nas visões por etapas e por time; só quem fixou desafixa.

**Architecture:** Duas colunas novas em `conversations` (`pinned_at`, `pinned_by_user_id`), duas Actions (`PinConversation`, `UnpinConversation`) e a policy `unpin`. `Atendimento::sortConversations()` põe os fixados na frente, o que serve às duas visões. O cartão ganha um botão de ícone que chama `Atendimento::togglePin`.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4 (`wire:sort`), Tailwind 4, Pest.

**Spec:** `docs/superpowers/specs/2026-11-16-fixar-cartao-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md`: nada de `migrate:fresh`/`refresh`/`rollback`/`db:seed`/SQL de escrita; só `vendor/bin/sail artisan migrate` para frente; commits só na `feature/fixar-cartao`; sem `merge` nem `push` sem o dono.
- Testes e artisan pelo Sail; Pint, PHPStan e npm no host. Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress`, `vendor/bin/pint --dirty --format agent`.
- Regra de negócio só nas Actions (`LocksConversation` dentro de `DB::transaction`, `ConversationActionNotAllowed`); autorização só em policy; nenhum model em propriedade pública de Livewire.
- Models estritos: ao criar/ler na mesma requisição, colunas explícitas; `@property` para cada coluna nova.
- Mensagens exatas: "A conversa já está fechada", "A conversa já está fixada", "A conversa não está fixada", "Só quem fixou pode desafixar"; eventos "{nome} fixou a conversa" e "{nome} desafixou a conversa"; rótulos "Fixar", "Desafixar", "Fixada por {nome}".
- Um markup só com classes `lg:`; alvo de toque de 44px (`size-11`).
- Código em inglês, textos em português, dados de exemplo inventados. Commits em inglês com o trailer `Co-Authored-By`.

## Review Focus

- Dois usuários fixando o mesmo cartão ao mesmo tempo: o segundo recebe "A conversa já está fixada", o dono do fixado é o primeiro.
- Conversa fechada por qualquer caminho (equipe, Bela, `bela:close-silent`, simulador): sai do fixado; a aba Fechados do Chat não mostra alfinete.
- Clique no alfinete não inicia arrasto nem segue o link do cartão para o Chat (mesmo cuidado do ⋮: `wire:sort:ignore`, fora do `<a>`).
- Coluna Manual com fixados e filtro por pessoa ligado: arrastar não embaralha os cartões escondidos.
- Usuário que fixou excluído: qualquer pessoa desafixa; o cartão mostra "Fixada" sem nome.

---

### Task 1: Colunas, model, policy e Actions

**Files:**
- Create: `database/migrations/2026_11_16_100000_add_pin_to_conversations_table.php` (via `vendor/bin/sail artisan make:migration`, renomeando para esse nome)
- Modify: `app/Models/Conversation.php`, `app/Policies/ConversationPolicy.php`, `database/factories/ConversationFactory.php` (estado `pinnedBy(User $user)`)
- Create: `app/Actions/Atendimento/PinConversation.php`, `app/Actions/Atendimento/UnpinConversation.php`
- Test: `tests/Feature/Actions/Atendimento/PinConversationTest.php`, `tests/Feature/Actions/Atendimento/UnpinConversationTest.php` (conferir a pasta que as outras suítes de Action usam e seguir)

**Interfaces:**
- Produces:
  - colunas `conversations.pinned_at` (timestamp nulo), `conversations.pinned_by_user_id` (FK nula, `nullOnDelete`);
  - `Conversation::isPinned(): bool` (aberta e `pinned_at !== null`), `Conversation::pinnedBy(): BelongsTo<User, $this>`;
  - `PinConversation::handle(Conversation $conversation, User $actor): void`;
  - `UnpinConversation::handle(Conversation $conversation, User $actor): void`;
  - `ConversationPolicy::unpin(User $user, Conversation $conversation): bool`;
  - `ConversationFactory::pinnedBy(User $user): static` (`pinned_at = now()`).

- [ ] **Step 1: Testes das Actions (falhando).** Casos, um `it` cada:
  - fixa: `pinned_at` preenchido, `pinned_by_user_id` do ator, evento "{nome} fixou a conversa" (do jeito que as outras suítes conferem eventos), `awaiting_reply_since`, `last_message_at` e `unread_count` iguais aos de antes;
  - recusa fechada ("A conversa já está fechada") e já fixada ("A conversa já está fixada", mantendo o primeiro `pinned_by_user_id`);
  - desafixa quem fixou: colunas nulas, evento "{nome} desafixou a conversa";
  - outra pessoa: `ConversationActionNotAllowed` "Só quem fixou pode desafixar", continua fixada;
  - Super Admin (`loginAsSuperAdmin()`) desafixa o de outro; com `pinned_by_user_id` nulo qualquer pessoa desafixa;
  - não fixada: "A conversa não está fixada";
  - `CloseConversation` e `CloseConversationByAi` numa conversa fixada deixam `pinned_at` e `pinned_by_user_id` nulos.
- [ ] **Step 2:** `vendor/bin/sail test --compact tests/Feature/Actions/Atendimento/PinConversationTest.php tests/Feature/Actions/Atendimento/UnpinConversationTest.php` → FAIL (classes inexistentes).
- [ ] **Step 3: Migration** com as duas colunas depois de `awaiting_reply_since`; `down()` remove a FK e as colunas. Rodar `vendor/bin/sail artisan migrate`.
- [ ] **Step 4: Model.** `@property CarbonImmutable|null $pinned_at`, `@property int|null $pinned_by_user_id`, `@property-read User|null $pinnedBy`; cast `datetime`; `pinnedBy()`; `isPinned()`; no `static::saving` existente, limpar as duas colunas quando `closed_at` estiver sujo e não nulo. As colunas não entram no `#[Fillable]` (as Actions usam `forceFill`, como `CloseConversation`).
- [ ] **Step 5: Policy e Actions**, no molde de `CloseConversation` (transação, `lockConversation`, `RecordConversationEvent`, `$conversation->refresh()` no fim).
- [ ] **Step 6:** rodar os dois arquivos de teste → PASS. Portões. Commit `feat: pin and unpin a conversation for the whole team`.

### Task 2: Fixados no topo e arrasto

**Files:**
- Modify: `app/Filament/Pages/Atendimento.php` (`sortConversations` ~292, `moveConversation` ~338, `fullIndex` ~396)
- Test: `tests/Feature/Filament/AtendimentoSortTest.php`, `tests/Feature/Filament/AtendimentoTeamViewTest.php`, `tests/Feature/Filament/AtendimentoPersonFilterTest.php`

**Interfaces:**
- Consumes: `Conversation::isPinned()`, `ConversationFactory::pinnedBy()` (Task 1).
- Produces: `Atendimento::sortConversations(Collection $conversations, StageSort $sort): Collection` devolvendo os fixados primeiro, mantendo dentro de cada grupo a ordem de `$sort`.

- [ ] **Step 1: Testes (falhando)** no `AtendimentoSortTest` (cartões A, B, C do `beforeEach`; ordem manual C, A, B; espera B, C, A; recentes A, C, B):
  - A fixado: "Espera por resposta" mostra A, B, C; "Mais recentes" A, C, B; "Manual" A, C, B;
  - A e B fixados em "Espera por resposta": B, A, C (entre fixados vale a ordem da coluna);
  - outro usuário com outra ordem vê o mesmo fixado em cima;
  - Manual com A fixado, arrastar C para o índice 0 (`moveConversation(C, 0, stage)`): tela A, C, B e a coluna continua Manual; arrastar A para o índice 2: tela continua com A em cima;
  - Manual com A fixado na etapa de destino, cartão D vindo de outra etapa solto no índice 1: tela A, D, C, B;
  - coluna ordenada ("Espera por resposta") com fixado: arrastar dentro dela continua passando a etapa para Manual só para quem arrastou, e os fixados ficam em cima;
  - mover de etapa (`moveConversationToStage`) e `TransferConversation` mantêm `pinned_at`.
  No `AtendimentoTeamViewTest`: fixado no topo da coluna da pessoa e da coluna "Sem responsável". No `AtendimentoPersonFilterTest`: Manual com fixado e filtro ligado, arrastar um visível não muda a ordem relativa dos escondidos.
- [ ] **Step 2:** rodar os três arquivos → FAIL nos testes novos.
- [ ] **Step 3: `sortConversations`**: depois do `match`, partição estável (`isPinned()` primeiro), `->values()`.
- [ ] **Step 4: `moveConversation`**: (a) mesma etapa: o atalho `move(..., (int) $position)` só vale quando a coluna é Manual, sem filtro **e sem fixado na etapa**; senão segue o caminho da ordem vista (que já devolve sem trocar a ordem quando `$sort` é Manual); (b) outra etapa, coluna Manual: usar o índice convertido sempre que houver filtro **ou fixado** na etapa de destino. `fullIndex` passa a procurar o cartão visto no índice sobre a lista de `sortConversations(..., $sort)` (filtrada quando há filtro) e devolve a posição dele na ordem manual crua.
- [ ] **Step 5:** rodar os três arquivos → PASS. Portões. Commit `feat: pinned cards stay on top of every board column`.

### Task 3: Ícone no cartão

**Files:**
- Create: `resources/views/components/icons/pin.blade.php` (SVG próprio de alfinete, 20×20, `currentColor`; prop `filled` troca contorno por cheio)
- Modify: `resources/views/filament/pages/atendimento/conversation-card.blade.php`, `resources/views/filament/pages/atendimento.blade.php` (~186-200), `resources/views/filament/pages/atendimento/team-board.blade.php` (~60-85), `app/Filament/Pages/Atendimento.php`
- Test: `tests/Feature/Filament/AtendimentoPageTest.php`, `tests/Feature/Filament/AtendimentoTeamViewTest.php`, `tests/Feature/Livewire/Chat/ConversationListTest.php`

**Interfaces:**
- Consumes: Actions e policy da Task 1.
- Produces: `Atendimento::togglePin(int|string $conversationId): void`.

- [ ] **Step 1: Testes (falhando):**
  - `togglePin` numa conversa solta fixa para o usuário logado; de novo, desafixa; numa fixada por outra pessoa, continua fixada e sai notificação "Só quem fixou pode desafixar";
  - o quadro renderiza, por cartão, `data-pin="off"`, `data-pin="mine"` ou `data-pin="other"`; o `other` traz "Fixada por {nome}" e não tem `wire:click`; vale nas duas visões, inclusive na coluna da Bela;
  - o consulta do quadro não ganha N+1 por causa de `pinnedBy` (carregar com `with`; `nunomaduro/essentials` lança em lazy loading, então o teste de render com cartão fixado por outro já prova);
  - na lista do Chat, conversa fixada mostra `data-pinned` e nenhum `data-pin` (sem botão); conversa fechada que foi fixada não mostra.
- [ ] **Step 2:** rodar os três arquivos → FAIL.
- [ ] **Step 3: `togglePin`**: `Conversation::query()->findOrFail`, escolhe `PinConversation` ou `UnpinConversation` por `isPinned()`, `try/catch ConversationActionNotAllowed` → `$this->refuse(...)`, `forgetBoard()`.
- [ ] **Step 4: Views.** No cartão: ícone cheio pequeno com `data-pinned` ao lado do horário quando `isPinned()`; `ring-2 ring-amber-400` quando fixado e `$attention === null`. Nos dois quadros: na faixa da direita (a do ⋮, `wire:sort:ignore`, fora do `<a>`), acima do ⋮, o botão `size-11` com `data-pin`, `aria-label`/`title` "Fixar {nome}" / "Desafixar {nome}" / "Fixada por {nome}", `wire:click="togglePin({{ id }})"` nos estados `off` e `mine`, `aria-pressed`. A faixa vira coluna (`flex-col justify-center`). Na coluna da Bela da visão por time (hoje sem ⋮) a faixa aparece só com o alfinete e o cartão passa a reservar o espaço (`reserveMenu`). Acrescentar `pinnedBy` aos `with([...])` de `stages()` e `teamColumns()`.
- [ ] **Step 5:** rodar os três arquivos → PASS. `npm run build`. Portões. Commit `feat: pin icon on the board cards`.

### Task 4: Documentação

**Files:** `CLAUDE.md` (parágrafo "Fixar cartão" em "Padrões adotados", linha na tabela de estado, contagem da suíte), spec (nota "Estado").

- [ ] **Step 1:** escrever; commit `docs: state of the pinned cards`.
