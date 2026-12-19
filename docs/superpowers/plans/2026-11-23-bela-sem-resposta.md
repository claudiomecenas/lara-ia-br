# A Bela sem responder — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** avisar o time (e-mail, sino) quando a Bela deixa um lead sem resposta por mais de 5 minutos e dar ao Chat o botão "Fazer a Bela responder".

**Architecture:** comando agendado `bela:watch-replies` marca as conversas pela Action `MarkAiReplyFailed` e envia um e-mail por execução; a marca (`conversations.ai_reply_failed_at`) some no `saving` do model; o botão passa pela Action `RequestAiReply`, que chama o n8n pela entrada do simulador (`N8nClient::triggerReply`).

**Tech Stack:** Laravel 13, Filament 5, Livewire, Pest, PostgreSQL (Sail).

**Spec:** `docs/superpowers/specs/2026-11-23-bela-sem-resposta-design.md`

## Global Constraints

- Limite `config('services.bela.reply_alert_minutes')` = `env('BELA_REPLY_ALERT_MINUTES', 5)`; janela de 24 h fixa.
- Destinatários `config('services.bela.reply_alert_emails')` de `BELA_REPLY_ALERT_EMAILS`, separados por vírgula; nenhum e-mail real no repositório (testes usam `@exemplo.invalido`).
- Agendado `->everyMinute()->withoutOverlapping()`.
- Trava de pedido repetido: 2 minutos. Re-marcação depois de pedido: `reply_alert_minutes` depois de `ai_reply_requested_at`.
- Datas mostradas por `App\Support\LocalTime`. Código em inglês, textos em português.
- Rótulos fixos: botão "Fazer a Bela responder" (nome da IA de `config('services.n8n.ai_name')`); evento da marca "A Bela não respondeu ao lead há mais de 5 minutos" (número do config); evento do pedido "{nome} pediu que a Bela respondesse"; recusa por pedido recente "A Bela já foi chamada; aguarde um pouco"; n8n fora "Não foi possível chamar a Bela agora"; assunto "A Bela não respondeu a N lead(s)".
- Regras absolutas do `CLAUDE.md` (nada destrutivo no banco, nada de push/merge sem o dono).

## Review Focus

- Conversa marcada que muda de etapa para uma etapa humana pelo Kanban (`MoveConversation`), sem passar por "Iniciar atendimento": a marca tem de sumir (teste no Task 1).
- Pedido pelo botão quando a última mensagem do lead é áudio ainda transcrevendo: o pedido vai com o id dela, o n8n espera a transcrição (sem teste novo; comportamento do workflow).
- Duas execuções da vigia sobrepostas: `withoutOverlapping` e a nova conferência dentro da transação impedem marca dupla e e-mail duplo (teste no Task 2: segunda execução não reenvia).
- `BELA_REPLY_ALERT_EMAILS` com espaços, vírgula sobrando e endereço inválido (teste no Task 2).
- Conversa na Bela sem número de WhatsApp (janela nunca aberta): botão não aparece (teste no Task 4).

---

### Task 1: colunas, escopo e marca que some

**Files:**
- Create: `database/migrations/2026_11_23_120000_add_ai_reply_failure_to_conversations.php`
- Modify: `app/Models/Conversation.php` (PHPDoc, casts, `saving`, escopo), `config/services.php` (bloco `bela`), `database/factories/ConversationFactory.php`, `.env.example`
- Test: `tests/Feature/Models/ConversationAiReplyFailureTest.php`

**Interfaces — Produces:**
- colunas `ai_reply_failed_at`, `ai_reply_requested_at` (`timestamp` nulo, índice na primeira), casts `immutable_datetime`;
- `#[Scope] awaitingAiReplyTooLong(Builder $query)`: aberta, `stage.handled_by_ai`, `awaiting_reply_since` entre `now()-24h` e `now()-minutes`, `ai_reply_failed_at` nulo, `ai_reply_requested_at` nulo ou anterior a `now()-minutes`;
- `#[Scope] aiReplyFailed(Builder $query)`: `ai_reply_failed_at` não nulo;
- `Conversation::hasAiReplyFailure(): bool`;
- factory `aiReplyFailed(?CarbonImmutable $at = null)` e `withAi()` (etapa `handled_by_ai`).

- [ ] Teste: o escopo pega a conversa na Bela esperando há 6 min e não pega: esperando há 4 min, há 25 h, fechada, etapa humana, simulação, legado, já marcada, pedido há 3 min; pega pedido há 6 min.
- [ ] Teste: a marca some ao gravar quando `awaiting_reply_since` vira nulo, quando fecha, quando muda para etapa sem IA (`MoveConversation`) e quando ganha atendente (`TakeOverFromAi`); fica quando o lead manda outra mensagem (`RecordInboundMessage`).
- [ ] Rodar e ver falhar; migration (`sail artisan make:migration`), model, config, factory; `sail artisan migrate`; rodar e ver passar.
- [ ] Commit `feat: conversation marks when the Bela left a lead without a reply`.

### Task 2: a vigia e o e-mail

**Files:**
- Create: `app/Actions/Atendimento/MarkAiReplyFailed.php`, `app/Console/Commands/WatchAiReplies.php`, `app/Mail/AiReplyFailedMail.php`, `resources/views/mail/ai-reply-failed.blade.php`, `app/Support/BelaReplyAlertRecipients.php`
- Modify: `routes/console.php`
- Test: `tests/Feature/Actions/MarkAiReplyFailedTest.php`, `tests/Feature/Console/WatchAiRepliesTest.php`

**Interfaces — Produces:**
- `MarkAiReplyFailed::handle(Conversation $conversation): bool` (verdadeiro quando marcou; confere o escopo de novo com a linha travada; falso quando não se aplica, sem exceção, para a vigia pular);
- `AiReplyFailedMail(list<array{name: string, phone: string, since: string, url: string, after_request: bool}> $items)`, `ShouldQueue`;
- `BelaReplyAlertRecipients::all(): list<string>`;
- comando `bela:watch-replies`.

- [ ] Teste da Action: marca, grava evento; devolve falso para fechada, fora da Bela, sem espera, já marcada.
- [ ] Teste do comando: marca e manda um só e-mail com duas conversas; sem destinatários, marca e não manda; segunda execução não reenvia; item depois de pedido traz "(depois de um pedido de resposta)"; agendado a cada minuto (`Schedule::events()`).
- [ ] Teste dos destinatários: `" a@exemplo.invalido , ,nao-e-email, b@exemplo.invalido"` vira os dois válidos.
- [ ] Implementar; rodar.
- [ ] Commit `feat: bela:watch-replies marks and emails leads the Bela left waiting`.

### Task 3: pedir resposta à Bela

**Files:**
- Create: `app/Actions/Atendimento/RequestAiReply.php`
- Modify: `app/Services/N8n/N8nClient.php`, `HttpN8nClient.php`, `UnconfiguredN8nClient.php`, `tests/Support/FakeN8nClient.php`, `app/Policies/ConversationPolicy.php`
- Test: `tests/Feature/Actions/RequestAiReplyTest.php`, `tests/Feature/Services/HttpN8nClientTest.php` (se existir, acrescentar)

**Interfaces — Produces:**
- `N8nClient::triggerReply(int $conversationId, int $messageId): void` (mesmo POST da simulação; `@throws N8nUnavailable`);
- `RequestAiReply::handle(Conversation $conversation, User $actor): void`;
- `ConversationPolicy::requestAiReply(User $user, Conversation $conversation): bool` → `true`.

- [ ] Teste: chama o n8n com a última mensagem inbound depois do commit, grava `ai_reply_requested_at`, limpa a marca, grava evento; recusa fechada, fora da Bela, sem espera, janela fechada, pedido há 1 min; n8n falhando lança `ConversationActionNotAllowed('Não foi possível chamar a Bela agora')` e grava evento.
- [ ] Implementar; rodar.
- [ ] Commit `feat: the team can ask the Bela to answer again`.

### Task 4: botão e faixa no Chat

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php` (`requestAiReplyAction()`), `resources/views/livewire/chat/conversation-thread.blade.php` (barra "Esta conversa está com a IA")
- Test: `tests/Feature/Livewire/Chat/RequestAiReplyButtonTest.php`

- [ ] Teste: botão visível com conversa na Bela, esperando e janela aberta; escondido sem espera, sem janela, com n8n não configurado; clicar chama o fake; faixa "A Bela não respondeu desde HHhMM" com a marca, ausente sem ela.
- [ ] Implementar; `npm run build`; rodar.
- [ ] Commit `feat: Chat button to make the Bela answer and failure banner`.

### Task 5: o sino das falhas

**Files:**
- Create: `app/Livewire/AiReplyFailuresBell.php`, `resources/views/livewire/ai-reply-failures-bell.blade.php`, `app/Support/AiReplyFailureCounter.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (mesmo render hook do sino atual, antes dele)
- Test: `tests/Feature/Livewire/AiReplyFailuresBellTest.php`, `tests/Feature/Filament/AdminPanelLayoutTest.php`

- [ ] Teste: some sem falha; mostra a contagem; lista até 10, mais antiga primeiro, com link `Chat::getUrl(['conversa' => id])`; recontagem no evento `.conversation.changed`; presente no layout.
- [ ] Implementar; `npm run build`; rodar.
- [ ] Commit `feat: bell for conversations the Bela left unanswered`.

### Task 6: documentação e portões

- [ ] `CLAUDE.md`: parágrafo "A Bela sem responder" nos padrões; linha na tabela de estado.
- [ ] `docs/bela/workflow.md` (seção 11): o webhook do simulador também recebe o pedido do botão.
- [ ] `config/services.php` e `.env.example`: comentários.
- [ ] Os três portões; revisão fresca; commit `docs: Bela reply alerts`.
