# Tempo real com Reverb — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** trocar o polling por eventos do Reverb e avisar a equipe (som, destaque, notificação do navegador, contador no título) quando um lead escreve ou a Bela transfere, conforme a preferência de cada usuário.

**Architecture:** um único ponto de disparo (`App\Support\Realtime`) junta as mudanças por transação e envia os eventos depois do commit, engolindo falhas do Reverb. Observers em `Conversation` e `Stage` cobrem toda gravação; `MessageReceived` e `ConversationHandedOff` saem explícitos das Actions. No navegador, o Echo que o Filament já cria assina o canal privado `atendimento`; os componentes Livewire escutam os eventos, e um componente global aplica o filtro de avisos e mantém o contador.

**Tech Stack:** Laravel 13, Filament 5.10, Livewire 4, Pest 4, Larastan 7, `laravel/reverb`.

**Spec:** `docs/superpowers/specs/2026-10-17-tempo-real-design.md`

## Global Constraints

- Branch `feature/tempo-real` criada a partir da `dev`. Nunca commitar na `main`. Nunca `git merge` nem `git push`; parar no último commit e perguntar ao dono.
- Nunca rodar comando que apague, recrie ou altere dados em massa (`migrate:fresh`, `migrate:refresh`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE` via tinker ou SQL, `docker compose down -v`). Permitido: `vendor/bin/sail artisan migrate` para frente, leitura e a suíte de testes. Nunca acessar o servidor de produção.
- Tudo que toca o banco roda com `vendor/bin/sail`. Pint, PHPStan, npm e git rodam no host.
- Portões ao fim de cada tarefa, todos verdes antes do commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignores nem baseline), `vendor/bin/pint --dirty --format agent`. Mudou Blade ou classe Tailwind: `npm run build`.
- Código em inglês; rótulos, mensagens e documentação em português. Commits em inglês (`feat:`, `fix:`, `docs:`, `chore:`) terminando com o trailer `Co-Authored-By` do modelo em uso.
- Models estritos (`nunomaduro/essentials`): toda coluna nova ganha `@property`, entra nas factories e em todo `create` de produção com valor explícito.
- Nenhum model em propriedade pública de componente Livewire; handlers recebem ids.
- Canal privado: `atendimento`. Nomes de broadcast: `conversation.changed`, `message.received`, `conversation.handed-off`, `stages.changed`. Porta do Reverb em produção: `8182`.
- Polling de reserva: 15 s, só enquanto o Echo não estiver conectado.

## Review Focus

1. **Reverb fora do ar durante a API do n8n:** a mensagem do lead tem de ser gravada e a resposta HTTP sair normal. Teste na Tarefa 2.
2. **Transação que falha depois de mudar a conversa:** nenhum evento pode sair (a tela buscaria um estado que não existe). Teste na Tarefa 2.
3. **Conversa com a Bela recebendo mensagens:** nada de som, notificação, contador ou destaque de não lida, mesmo para quem escolheu "todas". Testes nas Tarefas 3 e 6.
4. **Arraste no Kanban enquanto chega um evento:** a tela não pode recarregar no meio do arraste. Roteiro manual na Tarefa 9.
5. **Responder conversa pendente ou própria:** a transferência automática só acontece em conversa de outro atendente; pendente continua sendo aceita, própria não muda. Teste na Tarefa 4.

---

### Task 1: Reverb instalado e canal `atendimento`

Esta tarefa só muda o código: acrescenta o pacote `laravel/reverb` (sem ele não existe o comando `reverb:start`) e define o canal. Em produção, o daemon do Reverb é criado e gerenciado pelo dono no painel da CloudPrime; nenhum passo deste plano toca o servidor.

**Files:**
- Modify: `composer.json`, `composer.lock` (`laravel/reverb`)
- Create: `config/broadcasting.php`, `config/reverb.php`, `routes/channels.php` (pelo instalador)
- Modify: `bootstrap/app.php` (rota de canais, pelo instalador), `config/filament.php` (`broadcasting.echo`), `.env.example`, `compose.yaml` (porta do Reverb local)
- Test: `tests/Feature/Broadcasting/AtendimentoChannelTest.php`

**Interfaces:**
- Produces: canal privado `atendimento`; `config('filament.broadcasting.echo')` preenchido quando `REVERB_APP_KEY` existe.

- [ ] **Step 1: Instalar**

Run: `vendor/bin/sail composer require laravel/reverb` e `vendor/bin/sail artisan install:broadcasting --reverb --without-node --no-interaction`.
Se o instalador criar `resources/js/echo.js` ou importar Echo em `resources/js/app.js`, desfazer essas duas mudanças: o painel usa o Echo do Filament. Conferir que `phpunit.xml` continua com `BROADCAST_CONNECTION=null`.

- [ ] **Step 2: Escrever o teste do canal**

```php
test('the atendimento channel is registered and admits panel users', function () {
    $user = User::factory()->create();

    expect(Broadcast::driver()->getChannels()->has('atendimento'))->toBeTrue()
        ->and(app(AtendimentoChannel::class)->join($user))->toBeTrue();
});
```

O canal é uma classe para a regra ser testável sem um driver compatível com Pusher.

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Broadcasting/AtendimentoChannelTest.php`
Expected: FAIL, classe `AtendimentoChannel` inexistente.

- [ ] **Step 4: Implementar**

- `app/Broadcasting/AtendimentoChannel.php`: `join(User $user): bool` devolve `$user->canAccessPanel(Filament::getPanel('admin'))`.
- `routes/channels.php`: `Broadcast::channel('atendimento', AtendimentoChannel::class);` e mais nada além do canal padrão do usuário, se o instalador o criou.
- `config/filament.php`, `broadcasting.echo`: preenchido só quando `env('REVERB_APP_KEY')` não é vazio, senão `null` (assim o painel sem Reverb não tenta conectar):

```php
'echo' => env('REVERB_APP_KEY') ? [
    'broadcaster' => 'reverb',
    'key' => env('REVERB_APP_KEY'),
    'wsHost' => env('REVERB_HOST'),
    'wsPort' => (int) env('REVERB_PORT', 80),
    'wssPort' => (int) env('REVERB_PORT', 443),
    'forceTLS' => env('REVERB_SCHEME', 'https') === 'https',
    'enabledTransports' => ['ws', 'wss'],
    'authEndpoint' => '/broadcasting/auth',
] : null,
```

- `.env.example`: `BROADCAST_CONNECTION=log` e o bloco `REVERB_*` da spec com valores vazios, e `REVERB_SERVER_PORT=8080` para o Sail. Sem `VITE_REVERB_*`.
- `compose.yaml`, serviço `laravel.test`, `ports`: acrescentar `- '${REVERB_SERVER_PORT:-8080}:${REVERB_SERVER_PORT:-8080}'`.

- [ ] **Step 5: Rodar o teste e os portões**

Expected: PASS; os três portões verdes.

- [ ] **Step 6: Commit**

`git commit -m "feat: install Reverb and authorize the atendimento channel"`

---

### Task 2: Disparo único depois do commit, à prova de falha

**Files:**
- Create: `app/Support/Realtime.php`, `app/Events/ConversationChanged.php`, `app/Events/StagesChanged.php`, `app/Observers/ConversationObserver.php`, `app/Observers/StageObserver.php`
- Modify: `app/Models/Conversation.php`, `app/Models/Stage.php` (atributo `#[ObservedBy]`), `app/Actions/Atendimento/ReorderStages.php`, `app/Jobs/ProcessInboundMedia.php`
- Test: `tests/Feature/Support/RealtimeTest.php`, `tests/Feature/Jobs/ProcessInboundMediaTest.php`

**Interfaces:**
- Produces:
  - `Realtime::conversationChanged(Conversation|int $conversation): void` — junta o id; um único `afterCommit` por transação envia um `ConversationChanged` por id.
  - `Realtime::stagesChanged(): void` — idem, no máximo um `StagesChanged` por transação.
  - `Realtime::send(object $event): void` — para os eventos de aviso; envia depois do commit, cada um uma vez.
  - Toda falha ao enviar vai para `report()` e não sobe.
  - `ConversationChanged(int $conversationId, int $stageId, ?int $assignedUserId, bool $closed)`, `broadcastAs(): 'conversation.changed'`, `broadcastOn(): [new PrivateChannel('atendimento')]`, implementa `ShouldBroadcastNow`. O construtor estático `ConversationChanged::for(Conversation $conversation)` lê o estado já gravado.
  - `StagesChanged`, `broadcastAs(): 'stages.changed'`, sem payload.

- [ ] **Step 1: Escrever os testes**

Em `RealtimeTest.php`, com `Event::fake([ConversationChanged::class, StagesChanged::class])`:

- `it sends one conversation change per conversation per transaction`: dentro de um `DB::transaction`, salvar a mesma conversa três vezes e outra uma vez → `Event::assertDispatchedTimes(ConversationChanged::class, 2)`.
- `it sends nothing when the transaction rolls back`: `DB::transaction` que salva a conversa e lança `RuntimeException`; capturar a exceção; `Event::assertNotDispatched(ConversationChanged::class)`.
- `it never lets a broadcast failure escape`: sem fake; `Event::listen(ConversationChanged::class, fn () => throw new RuntimeException('reverb down'))`; `app(RecordInboundMessage::class)->handle($conversation, 'oi')` não lança e a mensagem existe no banco.
- `it reports conversation changes made by Filament forms`: `Livewire::test(EditConversation::class, ['record' => $conversation->id])->fillForm(['unread_count' => 0])->call('save')` → `ConversationChanged` despachado com o id.
- `it reports stage reordering and stage creation`: `ReorderStages` e `Stage::factory()->create()` → `StagesChanged` despachado.
- `ConversationChanged::for($conversation)->broadcastWith()` devolve exatamente `['conversation_id', 'stage_id', 'assigned_user_id', 'closed']`.

Em `ProcessInboundMediaTest.php`, acrescentar: ao gravar mídia, `ConversationChanged` despachado para a conversa da mensagem; idem quando o job desiste.

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Support/RealtimeTest.php tests/Feature/Jobs/ProcessInboundMediaTest.php`
Expected: FAIL, classes inexistentes.

- [ ] **Step 3: Implementar**

- `Realtime`: os métodos são estáticos por conveniência, mas o estado (ids pendentes, flag de etapas, fila de eventos de aviso) mora numa instância registrada como `scoped` no container (`AppServiceProvider`), para não vazar entre requisições, jobs nem testes. Um `DB::afterCommit` é registrado só na primeira chamada de cada lote; o callback esvazia o estado e envia cada evento dentro de `rescue(fn () => event($e), report: true)`. Fora de transação, `afterCommit` roda na hora. Limpar o estado também no rollback (`DB::afterRollBack` ou equivalente da versão) para não vazar ids de um lote para o próximo.
- Observers: `saved` e `deleted` chamam `Realtime::conversationChanged($model)` / `Realtime::stagesChanged()`.
- `ReorderStages`: chamar `Realtime::stagesChanged()` (o `update` em massa não dispara observer).
- `ProcessInboundMedia`: chamar `Realtime::conversationChanged($message->conversation_id)` depois de gravar a mensagem, nos caminhos de sucesso e de desistência.

- [ ] **Step 4: Rodar o teste e os portões**

Expected: PASS; suíte inteira verde (eventos com `BROADCAST_CONNECTION=null` não quebram os testes antigos).

- [ ] **Step 5: Commit**

`git commit -m "feat: broadcast conversation and stage changes after commit"`

---

### Task 3: Avisos de mensagem do lead e transferência da Bela

**Files:**
- Create: migration `add_handed_off_at_to_conversations_table`, `app/Events/MessageReceived.php`, `app/Events/ConversationHandedOff.php`
- Modify: `app/Models/Conversation.php`, `database/factories/ConversationFactory.php`, `app/Actions/Atendimento/OpenConversation.php`, `app/Actions/Atendimento/RecordInboundMessage.php`, `app/Actions/Atendimento/HandOffFromAi.php`
- Test: `tests/Feature/Actions/RecordMessagesTest.php`, `tests/Feature/Actions/HandOffFromAiTest.php` (usar os arquivos de teste existentes dessas Actions; criar se não houver)

**Interfaces:**
- Consumes: `Realtime::send(object $event)` (Tarefa 2).
- Produces:
  - Coluna `conversations.handed_off_at` (timestamp nulo), `@property CarbonImmutable|null $handed_off_at`, cast `immutable_datetime`.
  - `Conversation::needsAttention(): bool` — aberta, fora da etapa da IA e (`unread_count > 0` ou `handed_off_at !== null`).
  - `Conversation::wasHandedOff(): bool` — `handed_off_at !== null`.
  - `MessageReceived(int $conversationId, ?int $assignedUserId, bool $pending, string $contactName, string $preview)`, `broadcastAs(): 'message.received'`.
  - `ConversationHandedOff(int $conversationId, string $contactName, string $stageName, string $aiName)`, `broadcastAs(): 'conversation.handed-off'`.
  - Ambos `ShouldBroadcastNow` no canal `atendimento`; `preview` cortado em 120 caracteres.

- [ ] **Step 1: Escrever os testes**

- `RecordInboundMessage` em conversa humana → `MessageReceived` com `assignedUserId`, `pending`, nome do contato e prévia.
- `RecordInboundMessage` em conversa na etapa da IA → `Event::assertNotDispatched(MessageReceived::class)` e `ConversationChanged` despachado.
- `HandOffFromAi` → `handed_off_at` preenchido, `unread_count` igual a 0 (partindo de 3), `ConversationHandedOff` com nome do contato, nome da etapa e nome da IA.
- `handed_off_at` volta a nulo quando a conversa ganha atendente por `AcceptConversation`, `TransferConversation`, `SendAgentMessage`, pela edição no Resource, e quando é fechada por `CloseConversation` (um `test` com dataset de closures).
- `needsAttention()`: verdadeiro com não lidas fora da IA; falso com não lidas na IA; verdadeiro com `handed_off_at`; falso fechada.

- [ ] **Step 2: Rodar e ver falhar**

Expected: FAIL, coluna e eventos inexistentes.

- [ ] **Step 3: Implementar**

- Migration para frente; rodar `vendor/bin/sail artisan migrate`.
- `Conversation`: evento de model `saving` zera `handed_off_at` quando `assigned_user_id` passa a não nulo ou `closed_at` passa a não nulo. Esta é a única regra que mora no model: é invariante do dado, vale para Action e para formulário.
- `ConversationFactory` e `OpenConversation`: `'handed_off_at' => null` explícito.
- `RecordInboundMessage`: depois de gravar, `Realtime::send(new MessageReceived(...))` só se `! $locked->isHandledByAi()`.
- `HandOffFromAi`: grava `handed_off_at = now()` e `unread_count = 0` junto com `assigned_user_id = null`; `Realtime::send(new ConversationHandedOff(...))`.

- [ ] **Step 4: Rodar o teste e os portões**

- [ ] **Step 5: Commit**

`git commit -m "feat: alert events for lead messages and AI hand-off"`

---

### Task 4: Responder conversa alheia transfere para quem respondeu

**Files:**
- Modify: `app/Actions/Atendimento/SendAgentMessage.php`
- Test: o arquivo de teste existente de `SendAgentMessage` em `tests/Feature/Actions/`

**Interfaces:**
- Consumes: `TransferConversation::handle(Conversation $conversation, User $target): void` (existente).

- [ ] **Step 1: Escrever os testes**

- `replying to a colleague's conversation transfers it to the sender`: conversa de Aliah, Ingrid responde → `assigned_user_id` = Ingrid; existe mensagem de evento "Atendimento transferido de {Aliah} para {Ingrid}"; a mensagem de Ingrid foi gravada depois do evento.
- `replying to a higher-level user's conversation also transfers it`: conversa de um Gerente, Atendente responde → transfere (decisão 13 do dono).
- `replying to a pending conversation accepts it` (já existe; manter).
- `replying to one's own conversation keeps the assignee and records no transfer event`.

- [ ] **Step 2: Rodar e ver falhar**

- [ ] **Step 3: Implementar**

Em `SendAgentMessage`, depois do bloco de pendente: se `assigned_user_id` não é nulo e difere de `$user->id`, chamar `TransferConversation` com a linha travada. A chamada aninhada abre transação dentro da transação: aceitável (savepoint), como já acontece com `AcceptConversation`.

- [ ] **Step 4: Rodar o teste e os portões**

- [ ] **Step 5: Commit**

`git commit -m "feat: replying to a colleague's conversation transfers it to the sender"`

---

### Task 5: Preferências de aviso e página de perfil

**Files:**
- Create: migration `add_notification_preferences_to_users_table`, `app/Enums/NotifyScope.php`, `app/Filament/Auth/EditProfile.php`
- Modify: `app/Models/User.php`, `database/factories/UserFactory.php`, `app/Support/InitialContent.php` (usuários iniciais com os três valores explícitos), `app/Providers/Filament/AdminPanelProvider.php` (`->profile(EditProfile::class, isSimple: false)`)
- Test: `tests/Feature/Filament/EditProfileTest.php`

**Interfaces:**
- Produces:
  - `NotifyScope: string` com `All = 'all'` (rótulo "Todas as novas mensagens") e `Mine = 'mine'` (rótulo "Só os meus atendimentos"), `label(): string`.
  - `User`: `notify_scope` (cast `NotifyScope`, padrão `mine`), `sound_enabled` (bool, padrão true), `browser_notifications_enabled` (bool, padrão true), com `@property` e no `#[Fillable]`.

- [ ] **Step 1: Escrever os testes**

- Salva as três preferências pela página (`Livewire::test(EditProfile::class)->fillForm([...])->call('save')`).
- Troca a senha informando a senha atual certa; recusa com a senha atual errada (erro no campo da senha atual).
- O e-mail não muda mesmo se o formulário enviar outro valor.
- Usuário novo pela factory: `mine`, som e notificações ligados.
- O menu do usuário tem o link do perfil (`/admin/profile` responde 200 logado).

- [ ] **Step 2: Rodar e ver falhar**

- [ ] **Step 3: Implementar**

- Migration para frente com os padrões da spec; `vendor/bin/sail artisan migrate`.
- `EditProfile` estende `Filament\Auth\Pages\EditProfile`: nome; e-mail `disabled()` e `dehydrated(false)`; senha, confirmação e senha atual pelos componentes do próprio Filament; seção "Avisos" com `Radio` de `notify_scope`, `Toggle` "Tocar som" e `Toggle` "Notificações do navegador", e uma `View` com o botão "Permitir notificações do navegador" que chama `Notification.requestPermission()` e mostra o estado (permitidas, bloqueadas, ainda não pedidas) em Alpine.

- [ ] **Step 4: Rodar o teste e os portões** (`npm run build` por causa da view nova)

- [ ] **Step 5: Commit**

`git commit -m "feat: profile page with notification preferences and password change"`

---

### Task 6: Componente global de avisos e contador do título

**Files:**
- Create: `app/Support/AttentionCounter.php`, `app/Livewire/RealtimeAlerts.php`, `resources/views/livewire/realtime-alerts.blade.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (render hook `PanelsRenderHook::BODY_END` que renderiza `@livewire('realtime-alerts')` para usuário logado)
- Test: `tests/Feature/Support/AttentionCounterTest.php`, `tests/Feature/Livewire/RealtimeAlertsTest.php`

**Interfaces:**
- Consumes: `Conversation::needsAttention` (regra), `NotifyScope`, eventos `message.received` e `conversation.handed-off`.
- Produces:
  - `AttentionCounter::count(User $user): int` — conversas abertas, fora da etapa da IA, com `unread_count > 0` ou `handed_off_at` não nulo; com `Mine`, só as do usuário ou pendentes. Cada conversa conta uma vez.
  - Componente `RealtimeAlerts` expõe à view: `count` (do contador), `userId`, `scope`, `sound`, `browserNotifications`, `chatUrl` (`Chat::getUrl()`).
  - Objeto JS global `window.laraRealtime = { connected: boolean }` e o evento de janela `lara-realtime-reconnected`, usados pelas Tarefas 7 a 9.

- [ ] **Step 1: Escrever os testes**

- `AttentionCounter`: com `Mine` conta a própria com não lidas, a pendente com não lidas e a transferida pela Bela; não conta a de colega, a da etapa da IA, a fechada; com `All` conta a de colega; uma conversa com não lidas e `handed_off_at` conta 1.
- `RealtimeAlerts`: renderiza com o `count` certo e os dados de preferência; recarregar o componente depois de uma mensagem nova muda o `count`.

- [ ] **Step 2: Rodar e ver falhar**

- [ ] **Step 3: Implementar**

- O componente escuta `#[On('echo-private:atendimento,.message.received')]`, `.conversation.handed-off` e `.conversation.changed` só para recalcular o `count`.
- Alpine na view, com os dados acima:
  - filtro: `scope === 'all'` ou `assignedUserId === userId` ou `pending`; transferência sempre passa;
  - som (Web Audio API): mensagem, um toque curto; transferência, dois tons mais longos; só se `sound`;
  - aviso fixo discreto "Clique em qualquer lugar para ativar o som dos avisos" enquanto o `AudioContext` estiver `suspended`; some no primeiro clique;
  - notificação do navegador só com `browserNotifications`, permissão concedida e `document.hidden`; título = nome do contato; corpo = prévia, ou "Transferida pela {aiName} para {stageName}"; `onclick` foca a janela e abre `chatUrl + '?conversa=' + id`;
  - título da aba: `({count}) ` antes do título original quando `count > 0`, em qualquer página;
  - conexão: `window.Echo.connector.pusher.connection.bind('state_change', ...)` mantém `window.laraRealtime.connected`; ao voltar a `connected` depois de cair, dispara `lara-realtime-reconnected`. Sem `window.Echo` (Reverb não configurado), `connected` fica `false`.

- [ ] **Step 4: Rodar o teste e os portões** (`npm run build`)

- [ ] **Step 5: Commit**

`git commit -m "feat: global alerts with sound, browser notification and tab counter"`

---

### Task 7: Lista do Chat em tempo real, aba "Todas" e destaques

**Files:**
- Modify: `app/Livewire/Chat/ConversationList.php`, `resources/views/livewire/chat/conversation-list.blade.php`, `resources/views/filament/pages/atendimento/conversation-card.blade.php`
- Test: o arquivo de teste existente de `ConversationList` em `tests/Feature/Livewire/Chat/`

**Interfaces:**
- Consumes: `Conversation::needsAttention()`, `Conversation::wasHandedOff()`, `window.laraRealtime`, `lara-realtime-reconnected`.
- Produces: o cartão compartilhado (Chat e Kanban) com os dois destaques; a lista carrega `stage` junto (models estritos).

- [ ] **Step 1: Escrever os testes**

- Aba `todas` lista abertas de qualquer atendente, pendentes e da etapa da IA; não lista fechadas; o contador da aba bate.
- `TABS` passa a ser `['ativos', 'pendentes', 'todas', 'fechados']`; aba desconhecida continua caindo em `ativos`.
- O cartão com não lidas fora da IA tem o marcador de destaque de mensagem (por exemplo `data-attention="message"`); o transferido pela Bela tem `data-attention="handoff"` e o selo "Transferida pela Bela"; o da IA com não lidas não tem destaque.
- `refreshList` responde ao evento `echo-private:atendimento,.conversation.changed` (o atributo `#[On]` está presente: `Livewire::test(...)->dispatch('echo-private:atendimento,.conversation.changed', [...])` recarrega).

- [ ] **Step 2: Rodar e ver falhar**

- [ ] **Step 3: Implementar**

- `#[On('echo-private:atendimento,.conversation.changed')]` e `#[On('lara-realtime-reconnected')]` em `refreshList`.
- Trocar `wire:poll.15s` por Alpine: `setInterval` de 15 s que chama `$wire.$refresh()` só quando `! window.laraRealtime?.connected`.
- Aba "Todas" depois de "Pendentes", com contador.
- Destaques no cartão: anel e fundo suaves de mensagem para `needsAttention()` sem `wasHandedOff()`; anel de outra cor (warning) e selo "Transferida pela Bela" (usar o nome da IA de `config('services.n8n.ai_name')`) para `wasHandedOff()`.

- [ ] **Step 4: Rodar o teste e os portões** (`npm run build`)

- [ ] **Step 5: Commit**

`git commit -m "feat: real-time chat list with All tab and attention highlights"`

---

### Task 8: Conversa aberta em tempo real e aviso de conversa alheia

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php`, `resources/views/livewire/chat/conversation-thread.blade.php`
- Test: o arquivo de teste existente de `ConversationThread` em `tests/Feature/Livewire/Chat/`

**Interfaces:**
- Consumes: evento `.conversation.changed` com `conversation_id`.

- [ ] **Step 1: Escrever os testes**

- Evento `.conversation.changed` com o id da conversa aberta recarrega as mensagens e marca como lida; com outro id não recarrega (contar consultas ou verificar que a nova mensagem não aparece).
- Conversa de outro atendente mostra "Esta conversa é de {nome}. Ao responder, ela passa para você."; a própria e a pendente não mostram.

- [ ] **Step 2: Rodar e ver falhar**

- [ ] **Step 3: Implementar**

- Método `onConversationChanged(array $payload)` com `#[On('echo-private:atendimento,.conversation.changed')]`: se `$payload['conversation_id']` é a conversa aberta, faz o que `refreshThread()` faz hoje. `#[On('lara-realtime-reconnected')]` chama `refreshThread()`.
- Trocar `wire:poll.5s="refreshThread"` pela mesma reserva de 15 s da Tarefa 7.
- Aviso acima do campo de mensagem quando `assigned_user_id` não é nulo e difere do usuário logado.

- [ ] **Step 4: Rodar o teste e os portões** (`npm run build`)

- [ ] **Step 5: Commit**

`git commit -m "feat: real-time open conversation and warning on a colleague's conversation"`

---

### Task 9: Kanban em tempo real

**Files:**
- Modify: `app/Filament/Pages/Atendimento.php`, `resources/views/filament/pages/atendimento.blade.php`
- Test: o arquivo de teste existente da página `Atendimento`

- [ ] **Step 1: Escrever os testes**

- `refreshBoard` recarrega as etapas: mover uma conversa por Action depois de montar a página e chamar `refreshBoard` mostra o cartão na nova coluna.
- Os cartões mostram os mesmos destaques da Tarefa 7 (o cartão é o mesmo partial).

- [ ] **Step 2: Rodar e ver falhar**

- [ ] **Step 3: Implementar**

- Método público `refreshBoard(): void` sem `#[On]`; esvazia o computed `stages`. Os testes chamam `->call('refreshBoard')`.
- Quem chama é o Alpine da página: escuta `window.Echo.private('atendimento')` para `.conversation.changed` e `.stages.changed`, e a janela para `lara-realtime-reconnected`. O Alpine que hoje remove `wire:poll.15s` em `start` passa a ligar uma flag `dragging`; evento que chega com `dragging` ligado só marca pendência, e o `end` dispara um único `$wire.refreshBoard()`. Fora do arraste, cada evento chama `$wire.refreshBoard()` na hora.
- Reserva de 15 s igual às outras telas, também suspensa no arraste.

- [ ] **Step 4: Rodar o teste e os portões** (`npm run build`)

- [ ] **Step 5: Roteiro manual no navegador** (Sail com `vendor/bin/sail artisan reverb:start` e `.env` local com `BROADCAST_CONNECTION=reverb`)

1. Duas janelas, usuários diferentes. Gravar mensagem de lead pela API (`curl` com o segredo do n8n, payload de `docs/api-n8n.md`): aparece nas duas em menos de 1 s, com som conforme a preferência.
2. Transferir pela API de handoff: som de transferência, destaque próprio, coluna nova no Kanban.
3. Aba em segundo plano: notificação; o clique abre a conversa.
4. Arrastar um cartão enquanto chega uma mensagem: o arraste não é interrompido; a tela atualiza ao soltar.
5. Parar o Reverb: a API continua gravando; as telas atualizam a cada 15 s; ao subir de novo, atualizam na hora.
6. Mensagem para conversa com a Bela com preferência "todas": nada de som, notificação, contador ou destaque.

- [ ] **Step 6: Commit**

`git commit -m "feat: real-time Kanban that waits for drag to finish"`

---

### Task 10: Documentação e estado

**Files:**
- Modify: `README.md` (seção Deploy: variáveis `REVERB_*`, daemon `php artisan reverb:start --host=127.0.0.1 --port=8182`, bloco do Nginx abaixo, `php artisan reverb:restart` depois do deploy), `CLAUDE.md` (tempo real deixa de estar fora de escopo; padrão "mudança de conversa avisa as telas pelo observer; avisos à equipe por `Realtime::send` nas Actions"; contagem da suíte; tabela de estado), `docs/ecossistema.md` (Retomada), estado da spec.

Bloco do Nginx para o README:

```nginx
location ~ ^/(app|apps)/ {
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_pass http://127.0.0.1:8182;
}
```

- [ ] **Step 1: Atualizar os documentos**
- [ ] **Step 2: Portões**
- [ ] **Step 3: Commit** `git commit -m "docs: real-time with Reverb"`

---

## Depois das tarefas

Revisão fresca do branch inteiro (subagente sem o contexto da implementação), correções, portões verdes, e parar no último commit local perguntando ao dono sobre merge e push.
