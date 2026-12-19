# Chat mais limpo — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reorganizar a conversa do Chat (cabeçalho, área das mensagens, histórico e barra de resposta) para que as mensagens ocupem ≥ 75% da altura do painel, sem mudar nenhuma função.

**Architecture:** Só tela. Uma classe pura nova (`App\Support\MessageGroups`) decide o agrupamento dos balões; o resto é Blade/Alpine/Tailwind em `conversation-thread`, `message`, `contact-history`, `thread-header-mobile` e `x-chat.composer`. Actions, policies, rotas e banco não mudam.

**Tech Stack:** Laravel 13, Livewire 4, Filament 5, Alpine, Tailwind 4 (tema `resources/css/filament/admin/theme.css`), Pest.

**Spec:** `docs/superpowers/specs/2026-11-23-chat-mais-limpo-design.md` (aprovada pelo dono em 2026-11-23). Prancha de referência: https://claude.ai/artifact/MtC8GVP7FYpGk2KCdFBzMM

## Global Constraints

- Regras absolutas do `CLAUDE.md` (banco, git, n8n) valem para todo subagente; **repassar no prompt**. Branch `feature/chat-mais-limpo`; nunca `main`; sem `merge`/`push`.
- Nenhuma Action, policy, migration, rota ou regra de servidor muda. `historyOpen`, `toggleHistory`, `noteMode`, `notesOnlyField`, `replyCarriedOver`, `wire:key` `composer-full`/`composer-notes-only` mantêm nomes e comportamento.
- Uma marcação só para celular e computador, corte `lg` (1024 px); o painel do histórico usa também `xl` (1280 px).
- Alvo de toque de 44 px abaixo de `lg` (`min-h-11`/`size-11`), campo de texto com 16 px no celular.
- Toda data mostrada passa por `App\Support\LocalTime`.
- Toda cor nova tem variante `dark:`; contraste de texto ≥ 4.5:1.
- **Dentro de `x-data` (atributo entre aspas duplas) nunca usar aspas duplas, nem em comentário.**
- Emoji só no computador (`hidden lg:flex`), nunca no Simulador.
- Textos fixados pela spec (exatos):
  - selo da janela: `Janela até {d/m H:i}` / `Fora da janela de 24 h`
  - colega: `Conversa de {nome} · ao responder, passa para você` (janela aberta ou WhatsApp desligado) / `Conversa de {nome}` (fora da janela)
  - fora da janela: `Só mensagem de retomada aprovada` + botão `Enviar retomada` (título/descrição do modal inalterados) ou `Nenhum modelo de mensagem cadastrado.`
  - sem número: `Cadastre um número do WhatsApp para responder.`
  - Bela: `Com a Bela` (nome por `config('services.n8n.ai_name')`), selo `Sem resposta desde {HHhMM ou d/m às HHhMM}` com `title` `A Bela não respondeu desde …`
  - abas: `Responder`, `Nota interna`, `Orientação para a Bela`; placeholders `Nota interna — só a equipe vê`, `Orientação para a Bela — só a equipe vê`
  - cadeado da aba Responder: `Fora da janela de 24 h: use Enviar retomada` / `Cadastre um número do WhatsApp para responder`
  - histórico: botão do cabeçalho com `aria-label` `Histórico com este contato (N conversas anteriores)` / `(1 conversa anterior)`; pílula `Ver N conversas anteriores` / `Ver 1 conversa anterior`; pílula `Conversa atual · aberta em d/m/Y às H:i`; título do painel `Histórico com este contato`
  - fechada: `Conversa fechada`
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress`, `vendor/bin/pint --dirty --format agent`; depois de mudar Blade/classes: `npm run build`.
- Commits em inglês (`feat:`/`fix:`/`docs:`), terminando com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Nome de contato, etapa ou atendente longo numa coluna estreita (1024 px com a lista aberta):** o cabeçalho continua com uma faixa só; cortes com `truncate` e `min-w-0`, nunca quebra nem empurra as ações para fora. Teste na Task 4.
2. **Texto sem espaços (link longo) num balão com a hora no canto:** quebra dentro do balão (`break-words`/`[overflow-wrap:anywhere]`), sem estourar a largura. Teste na Task 2.
3. **Histórico aberto no computador e chega mensagem nova:** a área das mensagens continua visível e rola para o fim se estava no fim (o `x-effect` de hoje esconde e re-rola só no celular). Teste na Task 5 (a área não leva `hidden` no computador com `historyOpen`).
4. **Modo escuro:** selos, notas claras, abas e caixa do campo legíveis. Coberto por classe `dark:` nos testes das Tasks 2–4.
5. **Mudança de estado enquanto digita (janela fecha, colega assume, Bela devolve):** o texto continua no campo certo e a recusa do primeiro envio (`replyCarriedOver`) continua. Os testes existentes do `ConversationNotesTest` precisam continuar verdes sem mudança de lógica (Task 3).

---

### Task 1: Agrupamento dos balões (`MessageGroups`)

**Files:**
- Create: `app/Support/MessageGroups.php`
- Test: `tests/Feature/Support/MessageGroupsTest.php`

**Interfaces:**
- Produces: `App\Support\MessageGroups::MAX_GAP_MINUTES = 10` e `public static function of(iterable $messages): array` → `array<int, array{first: bool, last: bool}>` indexado por `Message::id`, na ordem recebida (as mensagens chegam em ordem cronológica, como `ConversationThread::messages()`).

Regras (spec, item 2): mensagem participa de sequência só se for `Inbound`, `Outbound` ou `Ai` (`App\Enums\MessageType`). Duas seguidas ficam na mesma sequência quando: mesmo `type`, mesmo `sender_name`, mesmo dia local (`LocalTime::format($m->created_at, 'Y-m-d')`), e diferença ≤ `MAX_GAP_MINUTES`. `Event` e `Note` quebram a sequência e saem com `first = last = true`. `Inbound` com `Outbound`, ou `Ai` com `Outbound`, nunca se juntam (o `type` já separa).

- [ ] **Step 1: Write the failing test** — `MessageGroupsTest` com factories (`Message::factory()->for($conversation)->create([...])` com `type`, `sender_name`, `created_at` explícitos):
  - `it('joins consecutive messages of the same author within ten minutes')`: três Outbound "Felipe" às 14:00, 14:05, 14:15 → `[a => [first true, last false], b => [false,false], c => [false,true]]`.
  - `it('breaks on another author, side or the AI')`: Outbound Felipe, Outbound Aliah, Ai Bela, Inbound → todos `first` e `last` true.
  - `it('breaks on a gap longer than ten minutes')`: 14:00 e 14:11 → ambos `[true,true]`.
  - `it('breaks across days in São Paulo time')`: 02:50 UTC e 03:05 UTC de 2026-11-20 (23:50 e 00:05 em São Paulo) → ambos `[true,true]`.
  - `it('breaks on an event or a note in between and leaves them alone')`: Outbound, Event, Outbound (mesmo autor, 1 min) → três `[true,true]`; mesmo com Note no meio.
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter=MessageGroupsTest` → FAIL (classe não existe).
- [ ] **Step 3:** Implementar `MessageGroups::of` (uma passada guardando a anterior agrupável; `final class`, PHPDoc de tipos para o PHPStan nível 7).
- [ ] **Step 4:** Rodar de novo → PASS.
- [ ] **Step 5:** Portões e commit `feat: group consecutive chat messages by author`.

---

### Task 2: Balões e notas compactos

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php` (novo `#[Computed] messageGroups()`)
- Modify: `resources/views/livewire/chat/message.blade.php`
- Modify: `resources/views/livewire/chat/conversation-thread.blade.php` (o `@include` do `message` passa `group`; espaço entre itens)
- Test: `tests/Feature/Livewire/Chat/ThreadLayoutTest.php` (novo)

**Interfaces:**
- Consumes: `MessageGroups::of` (Task 1).
- Produces: `ConversationThread::messageGroups(): array<int, array{first: bool, last: bool}>` (`#[Computed]`, sobre `$this->messages`). O parcial `message` aceita `$group` opcional (`['first' => true, 'last' => true]` por padrão: histórico, Legado e Simulador não passam e ficam como hoje). Atributos `data-group-start` no balão que começa sequência.

Visual (spec, item 2): só quando **não** `archived`.
- Nome do autor (lado da equipe) só com `$group['first']`; selo "IA" junto.
- Espaço: `mt-2` quando `first`, `mt-0.5` quando não (o contêiner `space-y-2` de hoje sai do `x-ref="messages"`); cantos internos menos arredondados (`rounded-tr-md`/`rounded-br-md` do lado da equipe no meio da sequência, espelhado para o cliente).
- Hora + `x-chat.delivery-status` num `span` flutuante à direita, na última linha (`float-right ml-3 mt-1 -mb-1 text-[11px]`), não numa `<p>` própria. Mídia/áudio mantêm a hora abaixo.
- Texto com `break-words [overflow-wrap:anywhere]`.
- Nota: cartão centralizado `mx-auto max-w-[75%]`, ícone de lápis, cabeçalho em linha ("Nota interna · Nome — texto  hora"); tons claros com `dark:`: equipe `bg-yellow-50 border-yellow-300 text-yellow-950`, transferência `bg-blue-50 border-blue-200 text-blue-950`, Bela `bg-amber-50 border-amber-200 text-amber-950` (dark: `*-950/40` de fundo, texto `*-100`). `data-note="{{ $look }}"` continua.
- Evento: texto `text-xs text-gray-500` centralizado, sem fundo.
- Ramo `archived`: inalterado.

- [ ] **Step 1: Write the failing test** em `ThreadLayoutTest` (`loginAsAttendant()`, conversa `assignedTo($me)`):
  - `it('shows the author name once per sequence')`: duas Outbound "Felipe" com 1 min → `substr_count($html, 'data-group-start')` igual a 1 entre as duas e o nome "Felipe" aparece uma vez dentro do contêiner `x-ref="messages"`.
  - `it('keeps long unbroken text inside the bubble')`: Outbound com `str_repeat('a', 300)` → html contém `[overflow-wrap:anywhere]`.
  - `it('draws the three note looks in light tones')`: notas de equipe, transferência e Bela → `data-note="team"`, `"transfer"`, `"ai"` presentes; html contém `bg-yellow-50` e não contém `bg-yellow-300`.
  - `it('leaves archived messages as they were')`: `ContactHistoryTest` existente com `data-archived-message` continua verde (não editar).
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter=ThreadLayoutTest` → FAIL.
- [ ] **Step 3:** Implementar `messageGroups()` e as mudanças de Blade acima.
- [ ] **Step 4:** Rodar `ThreadLayoutTest`, `ConversationNotesTest`, `ContactHistoryTest`, `SimulationThreadTest`, `LegacyThread*` → PASS.
- [ ] **Step 5:** `npm run build`, portões, commit `feat: compact grouped bubbles and light notes in the chat`.

---

### Task 3: Campo de mensagem com abas e caixa única

**Files:**
- Modify: `resources/views/components/chat/composer.blade.php`
- Modify: `resources/views/components/chat/emoji-picker.blade.php` (só a classe do botão, se o posicionamento dentro da caixa pedir; nada no `x-data` com aspas duplas)
- Modify: `tests/Feature/Livewire/Chat/ConversationNotesTest.php`, `tests/Feature/Livewire/Simulator/SimulationThreadTest.php`
- Test: os dois acima + `QuickMessagesViewTest`, `EmojiPickerViewTest`, `ChatEmojiScriptTest` (sem mudança, devem continuar verdes)

**Interfaces:**
- Produces (props novos de `x-chat.composer`): `replyLocked` (`?string`, padrão `null`): com `notesOnly`, desenha antes da aba de nota a aba "Responder" desabilitada (`disabled`, `aria-disabled="true"`, cadeado, `title` = o texto). Slot nomeado `context` (opcional): desenhado à direita das abas, na mesma linha (`flex flex-wrap items-center justify-between gap-x-3 gap-y-1 min-h-7`). `noteHint` passa a ser o **rótulo da aba** de nota (padrão `Nota interna`); o placeholder de nota vira `{{ $noteHint }} — só a equipe vê`.
- Atributos para teste: abas com `data-note-tab="reply"` e `data-note-tab="note"`, `role="tab"`, `aria-selected` (ligado a `noteMode` com Alpine quando `notes`); contêiner `role="tablist"`.

Comportamento:
- `notes` (campo completo do Chat e do Simulador): duas abas; clicar liga/desliga `noteMode` pelo mesmo `toggleNote()` de hoje. O botão `data-note-toggle` e a faixa `data-note-hint` saem.
- `notesOnly`: só a aba de nota, ativa e não clicável (ou `replyLocked` + aba de nota).
- Caixa única: `div` com `rounded-xl ring-1` contendo, nesta ordem: emoji, clipe (só `attachments`, some em nota como hoje), `textarea`, raio (como hoje), enviar/microfone. A cor da caixa muda com `noteMode` (padrão `bg-white ring-gray-950/10`; nota `bg-yellow-50 ring-yellow-300`, dark `bg-yellow-950/30 ring-yellow-700`); a `textarea` fica sem anel próprio, `bg-transparent`, `min-h-10` no computador (`lg:min-h-10`, hoje `lg:min-h-16`), `min-h-11` no celular, `max-h-36` mantido. Faixa de gravação ocupa o lugar da `textarea` dentro da caixa.
- Botão de nota no computador continua amarelo "Enviar nota" (`bg-yellow-400`); envio comum continua o `x-filament::button` "Enviar" (pode ser `size="sm"`).
- O `lg:min-h-[4.75rem]` da coluna do raio sai (raio e microfone ficam lado a lado, numa linha).
- Prévia de anexos, painel de mensagens rápidas e o resto do `x-data`: sem mudança de lógica.

- [ ] **Step 1: Ajustar os testes antes** (devem falhar):
  - `ConversationNotesTest`: trocar `assertSeeHtml('data-note-toggle')` por `assertSeeHtml('data-note-tab="note"')->assertSeeHtml('data-note-tab="reply"')`; trocar `assertDontSeeHtml('data-note-toggle')` nos campos só de nota por `assertDontSeeHtml('data-note-tab="reply"')` **exceto** fora da janela (linha ~99), que passa a `assertSeeHtml('data-note-tab="reply"')` + `assertSee('Fora da janela de 24 h: use Enviar retomada')`; `'Nota interna: só a equipe vê'` → `'Nota interna — só a equipe vê'`; `'Orientação para a … : só a equipe vê'` → `'Orientação para a '.config('services.n8n.ai_name')` (aba) e `'— só a equipe vê'`.
  - Novo: `it('marks the active tab for screen readers')`: campo completo → `role="tablist"` e `aria-selected="true"` na aba reply com `noteMode` falso.
  - `SimulationThreadTest` linhas ~207/~256: `data-note-toggle` → `data-note-tab="note"`.
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter='ConversationNotesTest|SimulationThreadTest'` → FAIL.
- [ ] **Step 3:** Implementar no componente. Em `conversation-thread.blade.php`, só o mínimo para os testes: o campo só de nota fora da janela recebe `:reply-locked="'Fora da janela de 24 h: use Enviar retomada'"` (e o de `no_number`, se houver campo, `'Cadastre um número do WhatsApp para responder'`); o da Bela recebe `:note-hint="'Orientação para a '.config('services.n8n.ai_name')"`.
- [ ] **Step 4:** Rodar `ConversationNotesTest`, `SimulationThreadTest`, `QuickMessagesViewTest`, `EmojiPickerViewTest`, `ChatEmojiScriptTest`, `ConversationThreadTest` → PASS.
- [ ] **Step 5:** `npm run build`, portões, commit `feat: reply and note tabs in a single chat field box`.

---

### Task 4: Cabeçalho único e linha de contexto da barra de resposta

**Files:**
- Create: `resources/views/livewire/chat/thread-header-desktop.blade.php` (o `<header data-thread-header="desktop">` sai de `conversation-thread`)
- Create: `resources/views/livewire/chat/thread-dock.blade.php` (tudo depois da área das mensagens: contexto + campo / Bela / fechada)
- Modify: `resources/views/livewire/chat/conversation-thread.blade.php` (remove `data-whatsapp-bar`, inclui os dois parciais)
- Modify or delete: `resources/views/components/chat/window-notice.blade.php` (vira o conteúdo do slot `context`; se sobrar uso, mantém só o texto)
- Modify: `app/Livewire/Chat/ConversationThread.php` — `sendTemplateAction()` label `Enviar retomada` e `->size(Size::Small)`; novo `aiReplyFailedSince(): ?string` (`#[Computed]`, o texto `HHhMM` ou `d/m às HHhMM` que hoje é montado na view)
- Modify: `tests/Feature/Livewire/Chat/ConversationThreadTest.php`, `WhatsappSendingTest.php`, `ConversationThreadMobileHeaderTest.php`
- Test: `ThreadLayoutTest.php` (casos novos)

**Interfaces:**
- Consumes: slot `context` e prop `replyLocked` do composer (Task 3).
- Produces: atributos `data-number-chip` (selo do número; botão quando há ação no menu), `data-window-chip="open|closed"`, `data-dock-context` (linha de contexto), `data-whatsapp-notice="{{ state }}"` (agora na linha de contexto, sem `role="alert"` de faixa; o texto vermelho leva `role="status"`).

Cabeçalho (spec, item 1): `h-15`/`py-2.5`, avatar `size-9`; linha 1 nome + selo da etapa; linha 2 `flex items-center gap-1.5 min-w-0 whitespace-nowrap text-xs`: telefone · atendente · selo do número · selo da janela (ou `closureLine`) · selo cinza do `contactContextLine` (`truncate`, `title`). O selo do número é um `x-filament::dropdown` cujo gatilho é o selo e cujos itens são `switchNumberAction` e `sendTemplateByOtherNumberAction` (só os visíveis); sem nenhum visível, `span` simples. À direita: botão do histórico (Task 5 liga o comportamento; aqui já entra com `wire:click="toggleHistory"`, contador e `aria-label`), divisória, `HEADER_ACTIONS` como hoje.

Linha de contexto (spec, item 4), passada no slot `context` do composer ou, sem composer, desenhada sozinha em `data-dock-context`. Ordem à direita: colega → aviso de janela/número → Bela. Bela: `Com a Bela`, selo `Sem resposta desde …` (com `title`), `requestAiReplyAction`, `takeOverAction`; os botões em `size="sm"`. Fechada: `Conversa fechada` centralizado, `py-2`.

- [ ] **Step 1: Ajustar e escrever os testes** (falham):
  - `ConversationThreadTest:263`: `'Esta conversa é de Aliah. Ao responder, ela passa para você.'` → `'Conversa de Aliah · ao responder, passa para você'`; novo caso fora da janela → `assertSee('Conversa de Aliah')->assertDontSee('ao responder, passa para você')`.
  - `ConversationThreadTest:134`, `WhatsappSendingTest:172`, `ConversationThreadMobileHeaderTest:68`: `'Esta conversa está com a IA'` → `'Com a '.config('services.n8n.ai_name')`.
  - `WhatsappSendingTest`: `'Janela aberta até 11/11 11:30'` → `'Janela até 11/11 11:30'` (só o cabeçalho; a descrição do modal de troca, linha ~548, fica); todo `'Enviar mensagem de retomada'` → `'Enviar retomada'`; teste da linha ~203 reescrito: o trecho a partir de `data-whatsapp-notice="window_closed"` contém `Só mensagem de retomada aprovada` e `text-danger-`; novo `it('puts the number actions in the number chip menu')`: com outro número ativo, html contém `data-number-chip` e, depois dele, `Trocar número`; sem outro número e sem modelos de outro número, o selo não tem `Trocar número`.
  - `ThreadLayoutTest`: `it('has no number bar any more')` → `assertDontSeeHtml('data-whatsapp-bar')`; `it('shows the window chip in the header')` → `data-window-chip="open"` com `Janela até`, e `closed` com `Fora da janela de 24 h`; `it('keeps the header on one line')` → o trecho de `data-thread-header="desktop"` contém `truncate` e `min-w-0` e `whitespace-nowrap`; `it('shows the AI failure as a short badge')` → `Sem resposta desde` e `title="A Bela não respondeu desde`; `it('uses dark variants for the new chips')` → `dark:bg-` no trecho do cabeçalho.
- [ ] **Step 2:** Rodar os quatro arquivos → FAIL.
- [ ] **Step 3:** Implementar parciais, `aiReplyFailedSince()`, label do botão de retomada.
- [ ] **Step 4:** `vendor/bin/sail test --compact --filter='ConversationThreadTest|WhatsappSendingTest|ConversationThreadMobileHeaderTest|ThreadLayoutTest|ConversationNotesTest|AiReplyFailure'` → PASS.
- [ ] **Step 5:** `npm run build`, portões, commit `feat: single-line chat header and inline reply notices`.

---

### Task 5: Histórico em painel lateral e no fluxo das mensagens; celular

**Files:**
- Modify: `resources/views/livewire/chat/conversation-thread.blade.php` (corpo vira `flex` linha: área das mensagens + `aside`; remove `data-current-conversation-divider` fixo)
- Modify: `resources/views/livewire/chat/contact-history.blade.php` (sem o botão-faixa; vira o conteúdo do painel com título e fechar)
- Modify: `resources/views/livewire/chat/thread-header-mobile.blade.php` (botão do histórico; número, janela e as duas ações nos detalhes)
- Modify: `tests/Feature/Livewire/Chat/ContactHistoryTest.php`, `ConversationThreadMobileHeaderTest.php`

**Interfaces:**
- Consumes: botão do histórico do cabeçalho (Task 4), `previousCount`, `historyOpen`, `toggleHistory`, `hasOlderMessages`.
- Produces: `data-history-panel` no `aside`; `data-history-pill` (botão "Ver N conversas anteriores") e `data-current-conversation-divider` (agora pílula no início da rolagem, mesmo atributo para os testes).

Layout (spec, item 3):
- Área das mensagens (`data-message-area`): com `historyOpen`, `max-lg:hidden` (celular: o histórico toma o lugar); no computador nunca escondida.
- `aside` (`historyOpen`): celular `flex-1` no lugar da área; `lg:absolute lg:inset-y-0 lg:right-0 lg:w-[22rem] lg:shadow-xl lg:z-20` (cobre) e `xl:static xl:shadow-none` (ao lado); o pai da linha é `relative`. Título `Histórico com este contato`, botão fechar `wire:click="toggleHistory"` (`aria-label="Fechar histórico"`, `size-11 lg:size-8`), conteúdo rolável com os cartões de hoje.
- No início da rolagem, quando `! hasOlderMessages && previousCount > 0`: pílula-botão `Ver N conversas anteriores` (`wire:click="toggleHistory"`, `min-h-11 lg:min-h-0`) e pílula `Conversa atual · aberta em …`.
- Celular: botão do histórico (ícone + contador, `size-11`) em `lara-touch-actions`, antes de "Mais ações", só com `previousCount > 0`. Detalhes (`data-thread-details`): selo da janela, número `label · formattedPhone()`, `switchNumberAction` e `sendTemplateByOtherNumberAction` quando visíveis.

- [ ] **Step 1: Ajustar e escrever os testes** (falham):
  - `ContactHistoryTest`: `assertSee('Histórico com este contato (4 conversas anteriores)')` → `assertSeeHtml('aria-label="Histórico com este contato (4 conversas anteriores)"')` (idem 1 e 3); novo `it('opens the history beside the messages on desktop')`: após `toggleHistory`, html contém `data-history-panel` e `xl:static`, e a área das mensagens (marcar com `data-message-area`) leva `max-lg:hidden` e não leva a classe `hidden` sem prefixo (celular escondida, computador visível); `it('starts the stream with the history pill and the current conversation divider')`: `data-history-pill` + `Ver 4 conversas anteriores` + `data-current-conversation-divider` + `Conversa atual · aberta em 15/10/2026 às 09:00`; com mensagens mais antigas por carregar (> `MESSAGES_PER_PAGE`), a pílula não aparece; sem conversas anteriores, nenhuma das duas.
  - `ConversationThreadMobileHeaderTest:114`: `wire:click="toggleHistory"[^>]*min-h-11` → casar com o botão do histórico do celular (`size-11`) ou da pílula (`min-h-11`); novo `it('moves the number and the window into the phone details')`: trecho de `data-thread-details` contém o `formattedPhone()` do número e `Janela até`.
- [ ] **Step 2:** Rodar os dois arquivos → FAIL.
- [ ] **Step 3:** Implementar. O `x-effect` de rolar ao fechar o histórico continua (só faz diferença no celular).
- [ ] **Step 4:** `vendor/bin/sail test --compact` (suíte inteira) → PASS.
- [ ] **Step 5:** `npm run build`, portões, commit `feat: contact history in a side panel and in the message stream`.

---

### Task 6: Conferência no navegador, documentação e revisão

**Files:**
- Modify: `CLAUDE.md` (seção "Padrões adotados": um item curto "Conversa do Chat" com cabeçalho único, selo do número com menu, histórico em painel lateral `lg` sobreposto/`xl` ao lado, linha de contexto no slot `context` do composer, abas `data-note-tab`, `MessageGroups`; ajustar o item "Notas internas" — "O modo nota do campo… abas Responder/Nota" — e o item "Mensagens rápidas" se citar o lápis)
- Modify: `docs/estado.md` (linha da fase "Chat mais limpo", branch, sem merge)
- Create (scratchpad, não versionado): script puppeteer de medição

- [ ] **Step 1:** Conferência headless (memória `reference-headless-browser-check`: `puppeteer-core` + `/usr/bin/google-chrome`, `http://localhost`, contexto anônimo; login `mecenas@seutransfer.com.br`/`password`). **Nunca clicar em ação de conversa** (muda o banco local). Abrir `/admin/chat`, selecionar conversas do `DemoSeeder` nos estados janela aberta, fora da janela e com a Bela; medir `clientHeight` da área das mensagens ÷ altura do painel do Chat em 1440×900 e 1280×800; abrir o histórico (só `toggleHistory`, não muda banco) em 1100×800 e 1440×900; celular 390×844 sem rolagem horizontal (`document.documentElement.scrollWidth <= 390`). Esperado: ≥ 0,75 em 1440×900 nos três estados. Guardar as capturas no scratchpad.
- [ ] **Step 2:** Atualizar `CLAUDE.md` e `docs/estado.md`.
- [ ] **Step 3:** Portões, `npm run build`, commit `docs: cleaner chat conversation layout`.
- [ ] **Step 4:** Revisão fresca do branch (subagente sem o contexto da implementação, com as regras absolutas no prompt), corrigir o que for real, portões, commit.
- [ ] **Step 5:** Parar no último commit local e perguntar ao dono sobre merge e push.
