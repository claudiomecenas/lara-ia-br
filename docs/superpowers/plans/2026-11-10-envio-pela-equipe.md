# Envio pela equipe — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** a mensagem que a equipe escreve no Chat sai pelo WhatsApp (Cloud API da Meta), com situação de entrega, janela de 24 horas, mensagem de retomada por modelo e mais de um número.

**Architecture:** o Lara Atende envia direto à Meta por um job em fila (`whatsapp`); as Actions gravam a mensagem como `pending` e despacham o job depois do commit. Números e modelos são dados (duas tabelas, dois Resources). Os avisos de status chegam pelo mesmo `POST /whatsapp/inbound`, repassados pelo n8n. A Bela continua enviando pelo n8n, agora pelo número que a API informa.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Pest 4, Larastan nível 7, PostgreSQL (Sail), Reverb.

**Spec:** `docs/superpowers/specs/2026-11-10-envio-pela-equipe-design.md`. Leia inteira antes de qualquer tarefa; as decisões numeradas citadas aqui são as dela.

## Global Constraints

- Regras absolutas do `CLAUDE.md`, **repassadas a todo subagente**: nunca `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE/UPDATE/TRUNCATE/DROP` à mão; nunca acessar produção; nunca `git merge` nem `git push`; nunca commitar na `main`; n8n só o workflow `Lara-Atende-Bela`; segredos do `.env` nunca ecoados.
- **Nenhum teste e nenhum comando local envia mensagem de verdade.** A Meta é sempre o fake de `tests/Support/`; nos testes de HTTP do cliente real, `Http::fake()` com `Http::preventStrayRequests()`.
- **O workflow do n8n não é publicado pelo executor nesta fase**: a Bela está em produção. A publicação fica para depois do deploy, com o ok do dono.
- Branch `feature/envio-pela-equipe`, a partir da `dev`.
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, sem ignores), `vendor/bin/pint --dirty --format agent`; `npm run build` quando mudar Blade ou classe Tailwind.
- Regra de negócio só em Actions (`app/Actions/Atendimento/`), com `LocksConversation` dentro de `DB::transaction` e `ConversationActionNotAllowed`. Toda Action tem suíte com o efeito, o evento e cada pré-condição violada.
- Telefone sempre pelo `PhoneNormalizer`; datas exibidas por `App\Support\LocalTime`; um markup só com classes `lg:`; alvo de toque de 44px.
- Dados de exemplo inventados (telefones `+5511999990xxx`, ids `1000000000000xx`).
- Simulação e legado nunca enviam.

## Review Focus

1. **Mensagem enviada duas vezes:** o job repetido depois de a Meta aceitar (resposta perdida), ou "Tentar de novo" clicado duas vezes. Esperado: uma mensagem com `wamid` nunca é reenviada pelo mesmo job; o segundo clique não despacha de novo enquanto está `pending`. Testes nas tarefas 4.
2. **Status fora de ordem ou repetido** (`read` antes de `delivered`, `delivered` depois de `read`, o mesmo duas vezes, `failed` depois de `sent`). Esperado: a situação só avança; `failed` vindo da Meta vale mesmo depois de `sent`. Teste na tarefa 6.
3. **Deploy antes do cadastro do número:** nenhum `whatsapp_numbers`, token configurado, lead escreve. Esperado: mensagem aceita, Bela responde, equipe vê o aviso de que falta cadastrar o número. Testes nas tarefas 3 e 7.
4. **Cliente troca de número no meio da conversa** com resposta `pending` na fila. Esperado: o job envia pelo número da conversa no momento do envio; a janela conta do novo número. Teste na tarefa 4.
5. **Janela vence entre abrir a tela e clicar em enviar.** Esperado: a Action recusa com a mensagem da janela, a tela mostra a notificação e troca o campo pelo aviso. Teste na tarefa 7.

---

## Estrutura de arquivos

| arquivo | responsabilidade |
|---|---|
| `database/migrations/2026_11_12_100000_create_whatsapp_sending_tables.php` | tabelas e colunas da spec, e `last_inbound_at` das conversas abertas |
| `app/Models/WhatsappNumber.php`, `WhatsappTemplate.php` (+ factories) | números e modelos |
| `app/Enums/DeliveryStatus.php` | `pending`, `sent`, `delivered`, `read`, `failed` |
| `app/Services/Whatsapp/WhatsappSendFailed.php` | falha de envio (passageira ou recusa, com código) |
| `app/Support/WhatsappErrors.php` | motivo da falha em português |
| `app/Jobs/DeliverWhatsappMessage.php` | o envio |
| `app/Actions/Atendimento/SendTemplateMessage.php`, `RetryMessageDelivery.php`, `RecordWhatsappStatuses.php` | regras novas |
| `app/Filament/Resources/WhatsappNumbers/`, `WhatsappTemplates/` | cadastros |
| `resources/views/livewire/chat/…`, `components/chat/…` | tiques, janela, retomada |
| `docs/envio-whatsapp.md` | passo a passo do dono |

---

### Task 1: Dados, models e janela

**Files:** a migration; `app/Models/WhatsappNumber.php`, `WhatsappTemplate.php`; `app/Enums/DeliveryStatus.php`; factories; `app/Models/Conversation.php`, `Message.php`, `Contact.php`; `tests/Feature/Models/WhatsappSendingModelsTest.php`.

**Interfaces — Produces:**
- Tabelas e colunas exatamente como em "Modelo de dados" da spec (`whatsapp_numbers`, `whatsapp_templates`, `conversations.whatsapp_number_id` com FK `nullOnDelete`, `conversations.last_inbound_at`, `contacts.wa_id`, `messages.delivery_status`, `messages.delivery_error`).
- `WhatsappNumber`: fillable `label, phone, phone_number_id, is_default, is_active`; `phone` normalizado pelo `PhoneNormalizer` no mutator (lança `InvalidArgumentException`); `static default(): ?self` (ativo e padrão); `static findByPhoneNumberId(string $id): ?self`; `formattedPhone(): string`; ao salvar um número como padrão, os outros deixam de ser (num `saved`); `templates(): HasMany`; `conversations(): HasMany`.
- `WhatsappTemplate`: fillable `whatsapp_number_id, name, language, body, uses_contact_name, is_active`; `number(): BelongsTo`; `renderFor(Contact $contact): string` (troca `{{1}}` pelo primeiro nome do contato quando `uses_contact_name`; nome provisório/vazio vira `cliente`); `bodyParametersFor(Contact $contact): list<string>`.
- `DeliveryStatus`: casos acima, `label(): string` (`Enviando`, `Enviada`, `Entregue`, `Lida`, `Falhou`), `rank(): int` (0..3; `failed` = 4), `canBecome(self $next): bool` — avança só para rank maior; `failed` é aceito a partir de qualquer situação menos `read`; nada sai de `failed` por status.
- `Conversation`: `whatsappNumber(): BelongsTo`; `sendingNumber(): ?WhatsappNumber`; `whatsappWindowOpen(): bool`; `whatsappWindowEndsAt(): ?CarbonImmutable`; const `WHATSAPP_WINDOW_HOURS = 24`; `@property` e casts novos.
- `Message`: cast `delivery_status => DeliveryStatus`; `isDeliveryFailed(): bool`.
- `App\Support\WhatsappBackfill::lastInboundAt(): int` — preenche `last_inbound_at` das conversas abertas (não simuladas, não de legado) com a data da última mensagem `inbound`; devolve quantas mudou. A migration chama fora da suíte (`runningUnitTests`), no molde das outras.
- Factories: `WhatsappNumberFactory` (`default()`, `inactive()`), `WhatsappTemplateFactory` (`withContactName()`); `ConversationFactory::withWindowOpen(?WhatsappNumber $number = null)` (`last_inbound_at = now()->subHour()`).

- [ ] **Step 1: testes que falham** — `sendingNumber`: número da conversa ativo; número da conversa inativo cai no padrão; sem número cai no padrão; sem padrão ativo é nulo. Janela: sem `last_inbound_at` fechada; 23h59 aberta; 24h01 fechada; `whatsappWindowEndsAt`. `WhatsappNumber`: telefone normalizado; inválido lança; marcar padrão desmarca o outro; `findByPhoneNumberId`. `WhatsappTemplate::renderFor` com e sem nome, nome provisório. `DeliveryStatus::canBecome` em tabela (dataset com todos os pares relevantes). `WhatsappBackfill`: conversa aberta com `inbound` ganha a data; fechada, simulada e de legado não mudam.
- [ ] **Step 2:** rodar o arquivo; esperado: classes inexistentes.
- [ ] **Step 3:** implementar; `vendor/bin/sail artisan migrate`.
- [ ] **Step 4:** suíte inteira verde.
- [ ] **Step 5:** portões e commit `feat: WhatsApp numbers, templates, delivery status and the 24h window`.

### Task 2: Cliente da Meta para envio

**Files:** `app/Services/Whatsapp/WhatsappCloudApi.php`, `GraphWhatsappCloudApi.php`, `UnconfiguredWhatsappCloudApi.php`, `WhatsappSendFailed.php`; `app/Support/WhatsappErrors.php`; `tests/Support/FakeWhatsappCloudApi.php`; `tests/Feature/Services/WhatsappCloudApiSendTest.php`, `tests/Feature/Support/WhatsappErrorsTest.php`.

**Interfaces — Produces:**

```php
interface WhatsappCloudApi {
    public function isConfigured(): bool;
    /** @return string wamid  @throws WhatsappSendFailed */
    public function sendText(string $phoneNumberId, string $to, string $body): string;
    /** @param list<string> $bodyParameters  @return string wamid  @throws WhatsappSendFailed */
    public function sendTemplate(string $phoneNumberId, string $to, string $name, string $language, array $bodyParameters = []): string;
}
final class WhatsappSendFailed extends RuntimeException {
    public function __construct(string $message, public readonly bool $transient, public readonly ?int $metaCode = null, ?Throwable $previous = null) {}
}
final class WhatsappErrors { public static function describe(?int $code, string $fallback): string {} }
```

- Graph: `POST {graph}/{phoneNumberId}/messages`; texto `{messaging_product: whatsapp, recipient_type: individual, to, type: text, text: {preview_url: true, body}}`; modelo `{…, type: template, template: {name, language: {code}, components: [{type: body, parameters: [{type: text, text}]}]}}` (sem `components` quando não há parâmetro). `wamid` = `messages.0.id`; resposta 2xx sem ele é falha passageira. Passageira: `ConnectionException`, 5xx, 408, 429. Recusa: os outros 4xx, com `error.code` e `error.message`. `to` vai só com dígitos.
- Unconfigured: `isConfigured()` falso; os dois envios lançam `WhatsappSendFailed('WhatsApp não configurado', transient: false)`.
- Fake: `FakeWhatsappCloudApi::sending()` (configurado, devolve `wamid.fake.N`), `->failingSend(bool $transient, ?int $code = null, string $message = 'erro')`, `->unconfigured()`; registra `sent` (`list<array{type, phone_number_id, to, body?, name?, language?, parameters?}>`). Os construtores existentes continuam (`isConfigured()` verdadeiro neles).
- `WhatsappErrors::describe`: 131047 → "Fora da janela de 24 horas: envie uma mensagem de retomada"; 131026 → "Este número não recebe mensagens pelo WhatsApp"; 132001 → "Modelo inexistente ou não aprovado na Meta"; 131048, 131056, 130429 → "Limite de envio da Meta atingido; tente de novo mais tarde"; 131042 → "Problema de pagamento na conta do WhatsApp"; outros → o texto recebido, cortado em 500.

- [ ] **Step 1: testes que falham** (com `Http::fake` e `Http::preventStrayRequests`): corpo e URL exatos de texto e de modelo (com e sem parâmetro); `wamid` devolvido; 500/408/429/conexão → `transient`; 400 com `error.code 131047` → recusa com o código; 200 sem `messages` → passageira; unconfigured; cada linha do `describe`.
- [ ] **Step 2–4:** falhar, implementar, passar.
- [ ] **Step 5:** portões e commit `feat: WhatsApp Cloud API client sends text and template messages`.

### Task 3: Entrada conhece o número

**Files:** `app/Actions/Atendimento/ReceiveWhatsappMessage.php`, `app/Http/Controllers/Api/Integrations/WhatsappInboundController.php`, `app/Http/Requests/…/WhatsappInboundRequest.php`; `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`, `tests/Feature/Api/Integrations/InboundTest.php`.

**Interfaces — Produces:** `ReceiveWhatsappMessage::handle(InboundWhatsappMessage $inbound, ?string $phoneNumberId = null): InboundResult`; `WhatsappInboundRequest::phoneNumberId(): ?string` (de `metadata.phone_number_id`).

Regras (spec, decisões 4, 15 e 16):
- existe algum `whatsapp_numbers` **e** `$phoneNumberId` não é nulo **e** não corresponde a um número ativo → `InboundResult::invalid($wamid, 'Número não cadastrado: '.$phoneNumberId)`, antes de criar contato; `Log::warning`.
- número ativo: conversa (nova ou aberta) fica com `whatsapp_number_id` dele; se a conversa aberta tinha outro número (não nulo), grava evento `Cliente passou a escrever pelo número {label} ({telefone formatado})` por `RecordConversationEvent`.
- sempre que a mensagem é gravada: `conversation.last_inbound_at = now()` e `contact.wa_id = $inbound->waId`.
- duplicata (`wamid` já gravado) não mexe em nada.

- [ ] **Step 1: testes que falham** — número ativo grava número, `last_inbound_at`, `wa_id`; troca de número com o evento exato; mesma conversa, mesmo número, sem evento; número desconhecido e número inativo → `invalid`, zero contatos e conversas criados; sem `phone_number_id` e sem nenhum número cadastrado → aceito, conversa sem número (Review Focus 3); duplicata não altera `last_inbound_at`; pela API: corpo com `metadata.phone_number_id` chega à Action.
- [ ] **Step 2–4.**
- [ ] **Step 5:** portões e commit `feat: inbound WhatsApp messages carry the receiving number and open the 24h window`.

### Task 4: Envio da resposta, job e nova tentativa

**Files:** `app/Actions/Atendimento/SendAgentMessage.php`, `RetryMessageDelivery.php`; `app/Jobs/DeliverWhatsappMessage.php`; `tests/Feature/Actions/SendAgentMessageTest.php`, `RetryMessageDeliveryTest.php`, `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`.

**Interfaces — Produces:**
- `SendAgentMessage::handle` (mesma assinatura). Com `WhatsappCloudApi::isConfigured()`: `sendingNumber()` nulo → `ConversationActionNotAllowed('Nenhum número do WhatsApp ativo: cadastre um em Números do WhatsApp')`; janela fechada → `ConversationActionNotAllowed('Fora da janela de 24 horas: envie uma mensagem de retomada')`; grava `delivery_status = pending`; `DeliverWhatsappMessage::dispatch($message->id)->afterCommit()`. Sem configuração: como hoje, `delivery_status` nulo, nada despachado. As duas pré-condições novas são checadas **antes** de aceitar/transferir a conversa.
- `DeliverWhatsappMessage(int $messageId)`: fila `whatsapp`, `$tries = 3`, `backoff()` = `[10, 60]`. Em `handle(WhatsappCloudApi $api)`: carrega a mensagem com conversa (sem os escopos de legado/simulação) e contato; não faz nada se a mensagem não existe, não está `pending`, já tem `wamid`, ou a conversa é simulação ou legado; `sendingNumber()` nulo → `failed` com "Nenhum número do WhatsApp ativo"; `to` = `contact.wa_id` ou os dígitos de `contact.phone`; texto por `sendText`, modelo (`meta.template`) por `sendTemplate` com `meta.template.parameters`; sucesso → `wamid`, `sent`, `meta.delivery.sent_at`; `WhatsappSendFailed` passageira → relança (a fila repete); recusa → `failed` + `delivery_error = WhatsappErrors::describe(...)`. `failed(Throwable $e)` (tentativas esgotadas) → `failed` com "A Meta não respondeu; tente de novo". Toda mudança chama `Realtime::conversationChanged($conversationId)`.
- `RetryMessageDelivery::handle(Message $message, User $user): Message` — pré-condições: mensagem `outbound` com `delivery_status = failed`; conversa aberta e fora da etapa da IA; `sendingNumber()` não nulo; se não for modelo, janela aberta (mesmas mensagens da `SendAgentMessage`). Efeito: `wamid` antigo (se houver) vai para `meta.delivery.previous_wamids[]`, `wamid = null`, `delivery_error = null`, `pending`, despacha o job.

- [ ] **Step 1: testes que falham** — `SendAgentMessage`: dentro da janela grava `pending` e `Queue::assertPushed`; fora recusa e não muda o responsável; sem número ativo recusa; conversa sem número sai pelo padrão; não configurado grava nulo e `Queue::assertNothingPushed`; os testes antigos da Action seguem verdes (ajustar o preparo deles para "não configurado" ou janela aberta, sem afrouxar asserção). Job: texto para `wa_id`; sem `wa_id` usa os dígitos do telefone; modelo com parâmetros; sucesso grava `wamid`/`sent`; passageira relança e a mensagem segue `pending`; recusa 131047 vira `failed` com o texto em português; `failed()` marca; Review Focus 1: mensagem com `wamid` ou não `pending` não chama a API; Review Focus 4: conversa troca de número antes do job → envia pelo novo; simulação e legado não enviam; evento de tempo real emitido. `RetryMessageDelivery`: efeito e cada pré-condição; segundo retry seguido é recusado (não está mais `failed`).
- [ ] **Step 2–4.**
- [ ] **Step 5:** portões e commit `feat: team replies are delivered over WhatsApp by a queued job`.

### Task 5: Mensagem de retomada

**Files:** `app/Actions/Atendimento/SendTemplateMessage.php`; `tests/Feature/Actions/SendTemplateMessageTest.php`.

**Interfaces — Produces:** `SendTemplateMessage::handle(Conversation $conversation, User $user, WhatsappTemplate $template): Message`.
- Pré-condições, nesta ordem, com `ConversationActionNotAllowed`: WhatsApp configurado ("WhatsApp não configurado neste ambiente"); conversa `isWritable()` ("Esta conversa não aceita mensagens"); `sendingNumber()` não nulo; modelo ativo e do mesmo número ("Este modelo não é do número desta conversa").
- Efeito: aceita/transfere como `SendAgentMessage` (reaproveitar, sem duplicar a regra: extrair para um trait/colaborador usado pelas duas); mensagem `outbound`, `kind text`, `body = $template->renderFor($contact)`, `meta.template = {name, language, parameters}`, `delivery_status = pending`, `recordActivity`, `unread_count = 0`; despacha o job depois do commit.

- [ ] **Step 1: testes que falham** — efeito completo com e sem nome; aceita conversa pendente; transfere a de um colega; cada pré-condição; funciona dentro e fora da janela; nada despachado quando recusa.
- [ ] **Step 2–4.**
- [ ] **Step 5:** portões e commit `feat: re-engagement template message outside the 24h window`.

### Task 6: Status da Meta e número na API

**Files:** `app/Actions/Atendimento/RecordWhatsappStatuses.php`; `WhatsappInboundController.php`, `WhatsappInboundRequest.php`; `app/Http/Resources/Integrations/ConversationStateResource.php`; `docs/api-n8n.md`; `tests/Feature/Actions/RecordWhatsappStatusesTest.php`, `tests/Feature/Api/Integrations/InboundTest.php`, `ConversationShowTest.php`.

**Interfaces — Produces:**
- `RecordWhatsappStatuses::handle(array $statuses): int` — `$statuses` = `value.statuses` (cada item: `id`, `status` em `sent|delivered|read|failed`, `timestamp`, `errors[0].code/title/message`). Para cada um: mensagem pelo `wamid`; situação desconhecida ou `wamid` desconhecido → ignora; `DeliveryStatus::canBecome` falso → ignora; grava a situação, `meta.delivery.{status}_at` (do `timestamp` em UTC) e, em `failed`, `delivery_error = WhatsappErrors::describe(code, message ?? title)`; chama `Realtime::conversationChanged`. Devolve quantas mensagens mudaram.
- Controller: processa `statuses` e devolve `{"results": [...], "statuses_applied": N}` (sempre presente).
- `ConversationStateResource::summary`: chave `whatsapp` = `['phone_number_id' => …, 'label' => …]` de `sendingNumber()`, ou `null` em simulação ou sem número.
- `docs/api-n8n.md`: `metadata`, `statuses`, `statuses_applied`, `conversation.whatsapp`, o erro "Número não cadastrado".

- [ ] **Step 1: testes que falham** — avanço `pending→sent→delivered→read`; Review Focus 2 (dataset de ordens e repetições; `failed` depois de `sent` vale, depois de `read` não); `failed` com código 131047 grava o texto em português; `wamid` desconhecido; evento só de status pela API devolve `results: []` e `statuses_applied: 1`; bloco `whatsapp` com número da conversa, com o padrão, `null` em simulação.
- [ ] **Step 2–4.**
- [ ] **Step 5:** portões e commit `feat: Meta delivery statuses reach the messages; the API tells the number of the conversation`.

### Task 7: Chat

**Files:** `app/Livewire/Chat/ConversationThread.php`; `resources/views/livewire/chat/conversation-thread.blade.php`, `message.blade.php`, `thread-header-mobile.blade.php`; `resources/views/components/chat/delivery-status.blade.php` (novo), `window-notice.blade.php` (novo); `resources/views/filament/pages/atendimento/conversation-card.blade.php`; `tests/Feature/Livewire/Chat/WhatsappSendingTest.php`.

**Interfaces — Produces (no componente):** `retryDelivery(int $messageId): void` (mensagem tem de ser da conversa aberta na tela; usa `perform`); `sendTemplateAction(): Action` (modal com `Select` dos modelos ativos de `sendingNumber()`, mostrando o texto renderizado para o contato; confirma por `SendTemplateMessage`); computeds `whatsappState(): string` — `off` (não configurado), `no_number`, `window_open`, `window_closed` — e `templates()`.

Tela (spec, "Telas"):
- `x-chat.delivery-status :message` ao lado do horário das mensagens `outbound`: `data-delivery="pending|sent|delivered|read|failed"`, ícone com `aria-label` do rótulo; em `failed`, abaixo da bolha o motivo e o botão "Tentar de novo" (`wire:click="retryDelivery(id)"`, 44px no celular). Mensagem `outbound` com `delivery_status` nulo criada com o estado `off`: marca `Não enviada: WhatsApp desligado neste ambiente` (`data-delivery="off"`); só quando o estado atual é `off` (mensagens antigas em produção não ganham a marca).
- Cabeçalho: `{label} · {telefone}` e `Janela aberta até HH:MM` (`LocalTime`) ou `Fora da janela de 24 h`; some no estado `off`.
- Rodapé, quando `isWritable()`: `window_open` e `off` → `x-chat.composer`; `window_closed` → `x-chat.window-notice` com o texto "Fora da janela de 24 horas. O WhatsApp só permite uma mensagem de retomada aprovada." e o botão "Enviar mensagem de retomada" (ou "Nenhuma mensagem de retomada cadastrada para este número" sem modelos); `no_number` → "Cadastre um número do WhatsApp para responder".
- Cartão (`conversation-card`): `data-delivery-failed` e um ícone de alerta quando a última mensagem `outbound` da conversa está `failed` — por uma subconsulta carregada nas listas (`withExists` ou coluna calculada), sem N+1.

- [ ] **Step 1: testes que falham** — cada situação renderiza o `data-delivery` certo; falha mostra motivo e "Tentar de novo", e o clique chama a Action (fila com o job); `retryDelivery` com mensagem de outra conversa não faz nada; cabeçalho com número e janela no horário de São Paulo; `window_closed` troca o campo pelo aviso e `send` é recusado com notificação (Review Focus 5: abrir com janela aberta, viajar no tempo 25h, `send` → notificação e aviso); retomada pelo modal grava a mensagem e despacha; sem modelos; `no_number` (Review Focus 3); estado `off` mantém o campo e marca a mensagem; cartão com alerta de falha no quadro e na lista do Chat, sem alerta quando a falha não é a última.
- [ ] **Step 2–4;** `npm run build`.
- [ ] **Step 5:** portões e commit `feat: delivery status, 24h window and re-engagement message in the Chat`.

### Task 8: Cadastros de números e modelos

**Files:** `app/Enums/Permission.php`, `UserRole.php`, `app/Support/InitialContent.php`; migration `2026_11_12_100100_grant_manage_whatsapp_permission.php`; `app/Filament/Resources/WhatsappNumbers/` e `WhatsappTemplates/` (Resource, `Schemas/`, `Tables/`, `Pages/`); `app/Policies/WhatsappNumberPolicy.php`, `WhatsappTemplatePolicy.php`; `tests/Feature/Filament/WhatsappNumberResourceTest.php`, `WhatsappTemplateResourceTest.php`; testes de `UserRole` e `InitialContent`.

**Interfaces — Produces:** `Permission::ManageWhatsapp = 'gerenciar_whatsapp'` ("Cadastrar números e modelos do WhatsApp"), inicial só em `UserRole::Administrator` (Super Admin tem todas); `InitialContent::installWhatsappPermission()` no molde de `installLegacyPermission()`; policies checando só essa permissão (`viewAny`, `view`, `create`, `update`, `delete`).
- **Números do WhatsApp** (slug `numeros-whatsapp`, grupo Cadastros, sort 36): campos `label`, `phone` (texto; regra que valida pelo `PhoneNormalizer` e unicidade pelo canônico), `phone_number_id` (só dígitos, único), `is_active`, `is_default`. Lista: nome, telefone formatado, id, ativo, padrão, conversas (`conversations_count`). Excluir: recusado com notificação "Número possui conversas; desative-o" quando há conversa (qualquer, legado incluso); padrão inativo não pode ("O número padrão precisa estar ativo").
- **Mensagens de retomada** (slug `mensagens-retomada`, sort 37): `whatsapp_number_id` (select), `name` (minúsculas, dígitos e `_`), `language` (default `pt_BR`), `body` (textarea, até 1024), `uses_contact_name`, `is_active`; ajuda do formulário: "O modelo precisa estar aprovado no Gerenciador do WhatsApp com o mesmo nome e idioma. Use {{1}} no texto onde entra o nome do contato." Regra: `uses_contact_name` exige `{{1}}` no texto, e `{{2}}` em diante é recusado.

- [ ] **Step 1: testes que falham** — acesso (Administrador e Super Admin sim; Gerente e Atendente 403); criar/editar/validar; um só padrão; exclusão bloqueada; validações do modelo; permissão instalada e idempotente; contagens de `Permission` nos testes existentes atualizadas.
- [ ] **Step 2–4;** `vendor/bin/sail artisan migrate`; `npm run build`.
- [ ] **Step 5:** portões e commit `feat: WhatsApp numbers and re-engagement templates registries`.

### Task 9: Workflow da Bela (sem publicar)

**Files:** `docs/bela/workflow.json`, `docs/bela/workflow.md`; `tests/Feature/Docs/BelaWorkflowJsonTest.php`.

- "Extrair value": deixa passar todo `value` de `field = messages` que tenha `messages` **ou** `statuses`; sem filtro por `phone_number_id`.
- "Filtro": inalterado na regra; resultados sem `message` já são descartados (evento só de status devolve `results: []`).
- "Enviar WhatsApp": na URL, `{{ $('Consultar conversa').first().json.conversation.whatsapp?.phone_number_id || $('Configuração').first().json.whatsapp_phone_number_id }}`.
- `workflow.md`: os três pontos acima e a nota de que quem recusa número desconhecido é o Lara Atende.

- [ ] **Step 1: testes que falham** em `BelaWorkflowJsonTest`: o código de "Extrair value" não contém `whatsapp_phone_number_id` e contém `statuses`; a URL de "Enviar WhatsApp" contém `conversation.whatsapp?.phone_number_id` e o fallback do nó "Configuração".
- [ ] **Step 2–4.**
- [ ] **Step 5:** portões e commit `feat: Bela workflow sends by the number of the conversation and forwards delivery statuses`. **Não rodar `bela:publish-workflow`.**

### Task 10: Docs, revisão e entrega

**Files:** `docs/envio-whatsapp.md` (novo), `docs/dominio.md`, `docs/ecossistema.md`, `CLAUDE.md`, `.env.example`, a nota "Estado" da spec.

- [ ] **Step 1:** `docs/envio-whatsapp.md` com o passo a passo da spec (token e permissões, `.env`, fila `whatsapp` no worker, cadastro do número, modelo de retomada com texto sugerido e a nota de custo, publicação do workflow, roteiro de teste com celular). Comandos de produção escritos, nunca executados.
- [ ] **Step 2:** `dominio.md` (número, janela, situação de entrega, retomada), `CLAUDE.md` (Estado atual, padrões: envio só pelas Actions e pelo job; `sendingNumber()`; fila local `--queue=media,whatsapp,default`; "Fora de escopo" atualizado), `ecossistema.md`, `.env.example`.
- [ ] **Step 3:** revisão fresca do código da branch por um subagente sem o contexto da implementação (regras absolutas no prompt), com o Review Focus; corrigir Critical e Important com teste que falha antes.
- [ ] **Step 4:** portões, `npm run build`, commit `docs: team sending over WhatsApp, owner steps and phase state`.
- [ ] **Step 5:** parar no último commit local, relatar e perguntar ao dono sobre merge, push e a publicação do workflow.
