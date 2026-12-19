# Micro cadastro do cliente e e-mails para o marketing — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** contatos com vários e-mails (com origem e alertas), micro cadastro editável num painel do Chat, varredura de e-mails a cada transferência, grupo Marketing com "Contatos sem e-mail" e exportação CSV para o Brevo.

**Architecture:** tabela `contact_emails` (fonte de verdade) com `contacts.email` mantido como principal por `App\Support\ContactEmails`; regras em Actions de `app/Actions/Contacts/`; varredura em `HarvestEmailsFromConversation`, chamada depois do commit pelas Actions de transferência e por um comando agendado; telas finas (Livewire de classe e páginas Filament) sobre as Actions.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Pest, PostgreSQL (Sail).

**Spec:** `docs/superpowers/specs/2026-11-27-micro-cadastro-do-cliente-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md` valem para todo subagente: nada de `migrate:fresh/refresh/rollback`, `db:wipe`, update/delete em massa fora da suíte; nunca `git push`/`merge`; commits só nesta branch (`feature/micro-cadastro-do-cliente`); nunca tocar produção nem o n8n.
- Banco só pelo Sail: `vendor/bin/sail artisan ...`, `vendor/bin/sail test --compact`. Pint, PHPStan, npm e git no host.
- Portões por tarefa: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignore/baseline), `vendor/bin/pint --dirty --format agent`. Mudou Blade/Tailwind: `npm run build`.
- Código em inglês; rótulos, mensagens e docs em português. Commits em inglês (`feat:`/`fix:`/`docs:`) com o trailer `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- E-mail sempre minúsculo e sem espaços nas pontas; até 255.
- Dados de exemplo inventados (`@exemplo.com`, telefones de teste), nada real.
- Datas exibidas por `App\Support\LocalTime`; `birthday` é coluna só de data.
- Nenhum model em propriedade pública Livewire; handlers recebem ids e usam `findOrFail`.
- Dentro de `x-data` (atributo entre aspas duplas) nunca usar aspas duplas.
- Contatos de simulação (`is_simulation`) e na lixeira (`deleted_at`) nunca recebem e-mail pela varredura, nunca aparecem em Marketing nem na exportação.
- Consulta nova de conversas não enxerga legado, exceto o comando de histórico (`Conversation::withLegacy()`).

## Review Focus

1. Duas transferências quase simultâneas da mesma conversa (ou a varredura da madrugada junto com uma transferência) → nenhum e-mail duplicado, nenhuma nota de alerta duplicada para o mesmo e-mail: o único `(contact_id, email)` segura; inserir com `insertOrIgnore`/checagem dentro da transação do contato travado. Teste em Task 5.
2. E-mail colado em texto com acento ou pontuação brasileira ("meu email: Maria@Exemplo.com.", "(joao@exemplo.com)", "email:ana@exemplo.com,obrigada") → extraído limpo e minúsculo. Teste em Task 4.
3. Contato cujo único e-mail é `suspected_typo` → não tem principal, aparece em "Contatos sem e-mail"? Esperado: **não aparece** (há algo a conferir, o sino cuida) — mas o ponto do ícone é vermelho. Teste em Task 9.
4. Trocar o telefone de um contato com UF manual → a UF não muda; com UF do DDD → muda. Teste em Task 1.
5. Exportação com contato sem nome completo (nome de uma palavra, emoji, nome vazio vindo do JetSales) → `NOME` preenchido, `SOBRENOME` vazio, CSV válido (separador `;`, aspas escapadas, UTF-8 com BOM para o Excel). Teste em Task 9.

---

### Task 1: Dados — enums, tabela `contact_emails`, colunas do contato, backfill e UF manual

**Files:**
- Create: `app/Enums/ContactEmailSource.php`, `app/Enums/ContactEmailAlert.php`, `app/Enums/ContactPersonType.php`, `app/Enums/MarketingConsent.php`
- Create: `database/migrations/2026_11_27_100000_create_contact_emails_table.php`, `database/migrations/2026_11_27_100100_add_profile_fields_to_contacts_table.php`
- Create: `app/Models/ContactEmail.php`, `database/factories/ContactEmailFactory.php`, `app/Support/ContactEmailBackfill.php`
- Modify: `app/Models/Contact.php` (PHPDoc, `#[Fillable]`, casts, relações, mutator do telefone), `database/factories/ContactFactory.php` (padrões das colunas novas)
- Test: `tests/Feature/Models/ContactEmailTest.php`, `tests/Feature/Support/ContactEmailBackfillTest.php`

**Interfaces:**
- Produces:
  - `ContactEmailSource`: `Manual='manual'` ("Digitado"), `JetSales='jetsales'` ("JetSales"), `Conversation='conversation'` ("Achado na conversa"), `LaraTransfer='laratransfer'` ("LaraTransfer"); método `label(): string`.
  - `ContactEmailAlert`: `SuspectedTypo='suspected_typo'` ("Parece erro de digitação"), `OtherContact='other_contact'` ("Já está em outro contato"); `label()`.
  - `ContactPersonType`: `Person='person'` ("Pessoa física"), `Company='company'` ("Empresa"); `label()`.
  - `MarketingConsent`: `Unknown='unknown'` ("Não informado"), `Granted='granted'` ("Aceita"), `Refused='refused'` ("Não quer receber"); `label()`.
  - `ContactEmail` com colunas da spec (`contact_id, email, source, message_id, removed_at, removed_by_user_id, alert, alert_conversation_id, reviewed_at, reviewed_by_user_id`), relações `contact()`, `message()`, `alertConversation()`; escopos `#[Scope] active(Builder)` e `#[Scope] pendingAlert(Builder)` como na spec; `isActive(): bool`.
  - `Contact`: colunas `city, uf_is_manual, person_type, birthday, marketing_consent, marketing_consent_at`; `emails(): HasMany<ContactEmail>`; `activeEmails(): HasMany` (com `active()`); `hasActiveEmail(): bool` (via `activeEmails()->exists()`).
  - `ContactEmailBackfill::run(): int` (linhas criadas), chamado pela migration fora de testes (padrão do `ContactBackfill`).

- [ ] **Step 1: Testes que falham**
  - `ContactEmailTest`: `active` exclui removido e `suspected_typo` sem `reviewed_at`, inclui `suspected_typo` conferido e `other_contact`; `pendingAlert` só traz alerta não conferido, não removido e com `alert_conversation_id`; único `(contact_id, email)` lança `UniqueConstraintViolationException`; apagar o contato de verdade (`forceDelete`) apaga as linhas.
  - `ContactEmailTest` (UF): contato `+5511…` com `uf_is_manual=false` trocado para `+5521…` → `uf = 'RJ'`; com `uf_is_manual=true` e `uf='MG'` → continua `'MG'`.
  - `ContactEmailBackfillTest`: contato manual com `email='ana@exemplo.com'` → linha `manual`; contato `source=jetsales` → linha `jetsales`; simulação e sem e-mail → nada; rodar duas vezes → mesma contagem.
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter='ContactEmail'` → FAIL (classe inexistente).
- [ ] **Step 3: Implementar.** `marketing_consent` com padrão `'unknown'` no banco; `uf_is_manual` padrão `false`. FKs: `contact_id` `cascadeOnDelete`; `message_id`, `alert_conversation_id`, `removed_by_user_id`, `reviewed_by_user_id` `nullOnDelete`. Índice em `(alert, reviewed_at)`. Backfill por `DB::table` em lote (`chunkById`), `insertOrIgnore`. Migration chama o backfill com `if (app()->runningUnitTests()) return;`.
- [ ] **Step 4:** mesmo filtro → PASS; suíte inteira verde.
- [ ] **Step 5:** portões e commit `feat: contact emails table and profile fields`.

### Task 2: Regra do e-mail principal (`ContactEmails`)

**Files:**
- Create: `app/Support/ContactEmails.php`
- Modify: `app/Models/Contact.php` (evento `saved` chama `ContactEmails::syncPrimary`)
- Test: `tests/Feature/Support/ContactEmailsTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces (todos estáticos, chamados dentro de transação por quem grava):
  - `ContactEmails::normalize(string $email): string` (trim + minúsculo).
  - `ContactEmails::syncPrimary(Contact $contact): void` — no `saved`, quando `email` mudou: novo não nulo garante linha ativa (restaura removida; origem `jetsales` quando é a criação de um contato com `source=jetsales`, senão `manual`); valor antigo não nulo diferente → linha antiga marcada removida (substituição); novo nulo com antigo → remove a linha antiga e promove.
  - `ContactEmails::promote(Contact $contact): void` — grava em `contacts.email` o ativo mais antigo (por `id`) ou nulo, **sem** disparar `syncPrimary` de novo (`saveQuietly` ou flag).
  - `ContactEmails::adopt(ContactEmail $email): void` — se o contato não tem principal e a linha é ativa, vira principal.

- [ ] **Step 1: Testes que falham** (`ContactEmailsTest`): criar contato com e-mail → 1 linha `manual` ativa; editar de `a@exemplo.com` para `b@exemplo.com` → `a` com `removed_at`, `b` ativa e principal; limpar o e-mail com outra linha ativa → principal passa a ser a outra; limpar sem outra → `email` nulo; voltar a gravar `a` → a linha removida volta (`removed_at` nulo), sem duplicar; `adopt` só atua sem principal; `suspected_typo` não conferido nunca vira principal.
- [ ] **Step 2:** `--filter=ContactEmailsTest` → FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** PASS; suíte inteira (Contatos, "Nova conversa" e importação JetSales continuam verdes — a importação deve gerar linhas `jetsales`; ajustar `ImportJetSalesContactsTest` só se a asserção nova for necessária).
- [ ] **Step 5:** portões e commit `feat: keep the primary email in step with the email list`.

### Task 3: Actions do cadastro

**Files:**
- Create: `app/Actions/Contacts/ContactActionNotAllowed.php`, `UpdateContactProfile.php`, `AddContactEmail.php`, `RemoveContactEmail.php`, `MakeContactEmailPrimary.php`, `ReviewContactEmailAlert.php`
- Test: `tests/Feature/Actions/Contacts/{UpdateContactProfile,AddContactEmail,RemoveContactEmail,MakeContactEmailPrimary,ReviewContactEmailAlert}Test.php`

**Interfaces:**
- Consumes: Tasks 1–2.
- Produces:
  - `ContactActionNotAllowed extends RuntimeException` (mensagem em português, mostrada na notificação).
  - `UpdateContactProfile::handle(Contact $contact, User $actor, array{name: string, uf: ?string, city: ?string, person_type: ?string, birthday: ?string, marketing_consent: string} $data): void` — `uf` vazio → UF do DDD e `uf_is_manual=false`; UF preenchida (uma das 27 de `BrazilianStates::all()`) → `uf_is_manual=true`; `marketing_consent_at = now()` só quando o valor muda.
  - `AddContactEmail::handle(Contact $contact, User $actor, string $email): ContactEmail` — recusa inválido ("E-mail inválido."), repetido ativo ("Este e-mail já está no cadastro."); restaura removido; origem `manual`; chama `adopt`.
  - `RemoveContactEmail::handle(ContactEmail $email, User $actor): void` — marca removido; se era principal, `promote`.
  - `MakeContactEmailPrimary::handle(ContactEmail $email, User $actor): void` — recusa não ativo.
  - `ReviewContactEmailAlert::handle(ContactEmail $email, User $actor): void` — recusa sem alerta pendente; grava `reviewed_at/by`; chama `adopt`.
  - Todas: `Gate::forUser($actor)->authorize('update', $contact)`; recusam contato de simulação ou na lixeira; travam a linha do contato (`lockForUpdate`) dentro de `DB::transaction`; depois do commit, `Realtime::conversationChanged()` para a conversa mais recente do contato (o sino e o ícone se atualizam).

- [ ] **Step 1: Testes que falham**, um arquivo por Action: efeito, autorização (usuário sem `update` → `AuthorizationException`; usar `loginAsAttendant()`), cada recusa acima, `marketing_consent_at` só muda quando o valor muda, UF vazia volta ao DDD.
- [ ] **Step 2:** `--filter=Contacts` → FAIL.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** portões e commit `feat: contact profile and email actions`.

### Task 4: Extração de e-mails

**Files:**
- Create: `app/Support/EmailExtractor.php`, `config/marketing.php`
- Modify: `.env.example` (`MARKETING_IGNORED_EMAIL_DOMAINS=`)
- Test: `tests/Feature/Support/EmailExtractorTest.php`

**Interfaces:**
- Produces:
  - `EmailExtractor::extract(string $text): list<string>` — únicos, minúsculos, na ordem em que aparecem, sem os ignorados.
  - `EmailExtractor::suspectedTypo(string $email): ?string` — correção provável ou nulo.
  - `config('marketing.ignored_email_domains')`: lista (padrão `seutransfer.com.br, laratransfer.com.br, apptransfer.com.br, example.com`), sobrescrita por `MARKETING_IGNORED_EMAIL_DOMAINS` (vírgulas); `config('marketing.ignored_local_parts')`: `noreply, no-reply, nao-responda, naoresponda, mailer-daemon`; `config('marketing.typo_domains')`: mapa errado → certo (Gmail, Hotmail, Outlook, Yahoo, UOL, BOL, Terra; nunca `hotmail.com.br`, `yahoo.com.br`, `outlook.com.br`, `bol.com.br`, `uol.com.br`, `terra.com.br`); terminações `.con`, `.cmo`, `.comm`, `.combr` corrigidas para `.com`/`.com.br`.

- [ ] **Step 1: Testes que falham:** `extract('meu email: Maria@Exemplo.com.')` → `['maria@exemplo.com']`; `'(joao@exemplo.com)'` → `['joao@exemplo.com']`; `'email:ana@exemplo.com,obrigada'` → `['ana@exemplo.com']`; dois e-mails e repetição → dois, sem repetir; `reservas@seutransfer.com.br` e `noreply@loja.com.br` → `[]`; texto sem e-mail → `[]`. `suspectedTypo('ana@gmial.com')` → `'ana@gmail.com'`; `'ana@gmail.con'` → `'ana@gmail.com'`; `'ana@hotmail.com.br'` → `null`; `'ana@exemplo.com.br'` → `null`.
- [ ] **Step 2:** FAIL. **Step 3:** implementar (regex `/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u`, depois apara `.,;:)!?` do fim e valida com `filter_var`). **Step 4:** PASS. **Step 5:** portões e commit `feat: extract emails from client messages`.

### Task 5: Varredura de uma conversa e nota de alerta

**Files:**
- Create: `app/Actions/Contacts/HarvestEmailsFromConversation.php`
- Modify: `app/Models/Message.php` (`NOTE_EMAIL_ALERT = 'email_alert'`, `isEmailAlertNote(): bool`, `noteLook()` devolve `'email_alert'`), `resources/views/livewire/chat/message.blade.php` (borda vermelha `border-l-red-400 dark:border-l-red-500` e título "Alerta de e-mail · Lara Atende" para `email_alert`)
- Test: `tests/Feature/Actions/Contacts/HarvestEmailsFromConversationTest.php`, ajuste em `tests/Feature/...` que conferem `noteLook` se existir

**Interfaces:**
- Consumes: Tasks 1–4.
- Produces: `HarvestEmailsFromConversation::handle(Conversation $conversation, bool $alerts = true): HarvestResult` com `App\Support\HarvestResult` (readonly: `int $added`, `int $firstEmail`, `int $suspectedTypos`, `int $otherContact`). Funciona com conversa legado (o comando de histórico passa uma). Nunca lança: captura `Throwable`, `report()` e devolve resultado vazio.

- [ ] **Step 1: Testes que falham:**
  - mensagem `inbound` "meu e-mail é ana@exemplo.com" → linha `conversation` ativa com `message_id`, vira principal (contato sem e-mail);
  - mesmo texto em mensagem `outbound`, `ai`, `note`, `event` → nada;
  - e-mail removido antes → não volta;
  - `ana@gmial.com` → linha `suspected_typo`, não ativa, contato sem principal; uma nota `type=note`, `meta.note='email_alert'`, `user_id` nulo, `sender_name='Lara Atende'`, corpo citando `ana@gmial.com` e `ana@gmail.com`;
  - e-mail ativo em outro contato real (nome "Bruno Teste") → linha ativa `other_contact`, nota cita "Bruno Teste";
  - dois alertas → **uma** nota; rodar de novo → zero linhas novas e nenhuma nota nova (Review Focus 1);
  - `$alerts=false` → alertas gravados sem `alert_conversation_id` e sem nota;
  - a nota não altera `last_message_at`/`last_message_preview`/`awaiting_reply_since` da conversa e `isAiGuidance()` é falso;
  - contato de simulação ou na lixeira → nada;
  - `noteLook()` da nota → `'email_alert'`.
- [ ] **Step 2:** FAIL. **Step 3:** implementar: trava o contato, lê `messages` `inbound` da conversa por `chunkById`, monta o conjunto, grava com `insertOrIgnore`, monta a nota única ("⚠ E-mail a conferir: …" uma linha por alerta) criando `Message` direto (não pela `AddConversationNote`, que é só da equipe), `Realtime::conversationChanged()` depois do commit quando houve nota. **Step 4:** PASS. **Step 5:** portões, `npm run build`, commit `feat: harvest emails from a conversation with alerts`.

### Task 6: Gatilhos — transferências, comando e agendamento

**Files:**
- Modify: `app/Actions/Atendimento/TransferConversation.php`, `HandOffFromAi.php`, `TakeOverFromAi.php` (injetar `HarvestEmailsFromConversation`; `DB::afterCommit(fn () => $harvest->handle($conversation))` ao final da transação)
- Create: `app/Console/Commands/HarvestContactEmails.php` (`contacts:harvest-emails {--dry-run} {--open}`)
- Modify: `routes/console.php` (`Schedule::command('contacts:harvest-emails --open')->dailyAt('03:00')->timezone(config('app.display_timezone'))->withoutOverlapping();`)
- Test: `tests/Feature/Actions/HarvestOnTransferTest.php`, `tests/Feature/Console/HarvestContactEmailsTest.php`

**Interfaces:**
- Consumes: Task 5.
- Produces: comando com saída em português: "Conversas lidas: N", "E-mails gravados: N", "Contatos que ganharam o primeiro e-mail: N", "Com cara de erro de digitação: N", "Já em outro contato: N"; `--dry-run` roda tudo dentro de uma transação desfeita no fim (`DB::beginTransaction()`/`rollBack()`) e avisa "Simulação: nada foi gravado.". Sem `--open`: todas as conversas de contatos reais **com legado**, `$alerts=false`. Com `--open`: só abertas não legado, `$alerts=true`.

- [ ] **Step 1: Testes que falham:** cada uma das três Actions de transferência grava o e-mail da conversa; uma exceção dentro da varredura (fake que lança, via container) não impede a transferência; `RecordInboundMessage` sozinho não grava e-mail; comando `--dry-run` não grava; rodada de histórico inclui conversa legado e não cria nota; `--open` ignora fechada e legado e cria nota quando há alerta; segunda rodada → "E-mails gravados: 0"; o agendamento existe (`Schedule` contém o evento `contacts:harvest-emails --open`).
- [ ] **Step 2:** FAIL. **Step 3:** implementar. **Step 4:** PASS (suítes de `TransferConversationTest`, `HandOff`, `TakeOver` seguem verdes). **Step 5:** portões e commit `feat: harvest emails on every transfer and nightly`.

### Task 7: Sino "E-mails a conferir"

**Files:**
- Create: `app/Support/EmailAlertCounter.php`, `app/Livewire/EmailAlertsBell.php`, `resources/views/livewire/email-alerts-bell.blade.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php:86` (acrescentar `@livewire('email-alerts-bell')` antes dos outros sinos)
- Test: `tests/Feature/Livewire/EmailAlertsBellTest.php`

**Interfaces:**
- Consumes: `ContactEmail::pendingAlert()`.
- Produces: `EmailAlertCounter::count(): int` (alertas pendentes de contatos reais fora da lixeira). Componente no padrão do `AiReplyFailuresBell` (mesmos `#[On]`, limite de 50): item = nome do contato, e-mail, motivo (`ContactEmailAlert::label()`), link `Chat::getUrl(['conversa' => alert_conversation_id])`. Cor de alerta vermelha; some com zero.

- [ ] **Step 1: Testes que falham:** zero alertas → não renderiza o sino; dois alertas → contador 2 e os dois itens com link; conferido/removido não conta; alerta sem `alert_conversation_id` (histórico) não conta; contato na lixeira não conta.
- [ ] **Step 2:** FAIL. **Step 3:** implementar copiando a estrutura do `ai-reply-failures-bell` (Blade). **Step 4:** PASS. **Step 5:** portões, `npm run build`, commit `feat: email alerts bell`.

### Task 8: Painel do cadastro no Chat

**Files:**
- Create: `app/Livewire/Chat/ContactProfilePanel.php`, `resources/views/livewire/chat/contact-profile-panel.blade.php`
- Modify: `app/Livewire/Chat/ConversationThread.php` (`public bool $profileOpen = false;`, `toggleProfile(): void` fecha o histórico; `toggleHistory()` passa a fechar o cadastro; ambos fecham ao trocar de conversa como o histórico já faz), `resources/views/livewire/chat/conversation-thread.blade.php` (monta `<livewire:chat.contact-profile-panel :contact-id="…" :key="…" />` dentro de `<aside data-profile-panel …>`), `resources/views/livewire/chat/thread-header-desktop.blade.php` (botão do ícone na linha do telefone), cabeçalho do celular (mesmo botão nos detalhes do nome)
- Test: `tests/Feature/Livewire/Chat/ContactProfilePanelTest.php`, `tests/Feature/Livewire/Chat/ContactProfileToggleTest.php`

**Interfaces:**
- Consumes: Task 3 (Actions), Task 1 (enums), `ContactEmail::pendingAlert` + `EmailExtractor::suspectedTypo` (correção sugerida).
- Produces:
  - `ContactProfilePanel`: `public int $contactId`; `public array $form` (name, uf, city, person_type, birthday, marketing_consent); `public string $newEmail = ''`; métodos `save()`, `addEmail()`, `removeEmail(int $id)`, `makePrimary(int $id)`, `review(int $id)`, `fixTypo(int $id)` (remove + adiciona a correção); cada um chama a Action e converte `ContactActionNotAllowed`/`ValidationException` em notificação Filament; despacha `contact-profile-saved` (o cabeçalho atualiza o ponto).
  - Botão: `heroicon-o-identification`, `wire:click="toggleProfile"`, `aria-pressed`, `title="Cadastro do cliente"`, `data-profile-toggle`; ponto `data-profile-dot="missing"` (âmbar: sem e-mail ativo e consentimento ≠ `refused`) ou `"alert"` (vermelho: há alerta pendente; prevalece). Não aparece para contato de simulação.
  - Painel: `<aside data-profile-panel class="… lg:absolute lg:inset-y-0 lg:right-0 lg:z-20 lg:w-1/2 lg:border-l lg:shadow-xl …">` — sobreposto também de `xl` para cima; no celular no lugar das mensagens (mesmo esquema do histórico). Fecha pelo ✕ e Esc (`x-on:keydown.escape.window`). Seções conforme a spec ("E-mails" com selos de origem e data do achado em `LocalTime::format`, faixas vermelhas de alerta com "Corrigir para …", "Está certo", "Ciente", "Remover"; campos; botão "Salvar"). UF: select dos 27 estados com opção vazia "Pelo DDD (XX)".

- [ ] **Step 1: Testes que falham:** `toggleProfile` abre e fecha o histórico; `toggleHistory` fecha o cadastro; HTML tem `data-profile-panel` e `lg:w-1/2`; simulação não tem `data-profile-toggle`; ponto `missing`/`alert`/ausente nos três casos; `save()` grava pelo `UpdateContactProfile` (cidade, UF manual, consentimento); `addEmail` com inválido mostra o erro e não grava; `removeEmail`, `makePrimary`, `review`, `fixTypo('ana@gmial.com')` → `ana@gmail.com` ativo e o errado removido; o `x-data` do Blade não contém aspas duplas (mesma checagem do `QuickMessagesViewTest`).
- [ ] **Step 2:** FAIL. **Step 3:** implementar. **Step 4:** PASS (suítes do Chat verdes). **Step 5:** portões, `npm run build`, commit `feat: customer profile panel in the Chat`.

### Task 9: Grupo Marketing — "Contatos sem e-mail" e exportação CSV

**Files:**
- Modify: `app/Enums/Permission.php` (`ExportContacts = 'exportar_contatos'`, rótulo "Exportar a lista de e-mails dos contatos"), `app/Enums/UserRole.php` (Gerente e Administrador), `app/Support/InitialContent.php` (`installExportContactsPermission(): void`)
- Create: `database/migrations/2026_11_27_100200_grant_export_contacts_permission.php` (padrão do `grant_teach_ai_permission`)
- Create: `app/Filament/Pages/ContactsWithoutEmail.php` (+ Blade se a página precisar), `app/Support/MarketingEmailExport.php`, `app/Http/Controllers/MarketingEmailExportController.php`, rota `GET /admin/marketing/exportar-emails` (nome `marketing.export-emails`, `auth` + `can:exportContacts,App\Models\Contact`)
- Modify: `app/Policies/ContactPolicy.php` (`exportContacts(User $user): bool` → `Permission::ExportContacts`)
- Test: `tests/Feature/Filament/ContactsWithoutEmailTest.php`, `tests/Feature/Support/MarketingEmailExportTest.php`

**Interfaces:**
- Produces:
  - Página: `$navigationGroup = 'Marketing'`, título/rótulo "Contatos sem e-mail", slug `marketing/contatos-sem-email`, `canAccess()` = `ContactPolicy::viewAny`. Tabela (`HasTable`) sobre `Contact` real, fora da lixeira, sem e-mail ativo, sem alerta pendente (Review Focus 3), `marketing_consent != refused`, com ao menos uma conversa não legado; coluna "Última conversa" = máx. de `coalesce(last_message_at, opened_at)` das conversas não legado (subselect), ordenação padrão desc; filtro "Conversou nos últimos" 30/90/365 dias (dia local por `LocalTime::dayStart(...)->utc()`); ação de linha "Abrir conversa" → `Chat::getUrl(['conversa' => id da conversa não legado mais recente])`. Cabeçalho: dois `Stat` "Com e-mail" / "Sem e-mail" (contatos reais fora da lixeira). Ação de cabeçalho "Exportar e-mails (CSV)" visível só com `exportContacts`, abrindo a rota.
  - Grupo "Marketing" registrado no `AdminPanelProvider` depois de "Cadastros" (`navigationGroups`).
  - `MarketingEmailExport::rows(): Generator<array{EMAIL: string, NOME: string, SOBRENOME: string, SMS: string, UF: string, CIDADE: string}>` — e-mails ativos, sem repetir e-mail (primeiro contato por `contact_id` vence), fora simulação, lixeira e `refused`; `NOME` = primeira palavra do nome, `SOBRENOME` = resto. Controller devolve `response()->streamDownload`, `;` como separador, BOM UTF-8, nome `emails-lara-atende-AAAA-MM-DD.csv` (data local).

- [ ] **Step 1: Testes que falham:** lista só quem atende ao filtro (casos: com e-mail ativo ✗, só `suspected_typo` ✗, `refused` ✗, só legado ✗, sem conversa ✗, simulação ✗, lixeira ✗, conversa real sem e-mail ✓); ordem pela atividade mais recente; filtro de 30 dias; "Abrir conversa" aponta para a conversa não legado mais recente; atendente sem a permissão não vê a ação e recebe 403 na rota; gerente baixa o CSV com cabeçalho `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE`, sem e-mail repetido, sem `refused`/lixeira/simulação/removido/`suspected_typo`; nome "Ana" → `NOME=Ana`, `SOBRENOME=` vazio; nome com `;` e aspas sai escapado (Review Focus 5); `InitialContent` dá `exportar_contatos` a Gerente e Administrador.
- [ ] **Step 2:** FAIL. **Step 3:** implementar. **Step 4:** PASS. **Step 5:** portões, `npm run build`, commit `feat: Marketing group with contacts without email and CSV export`.

### Task 10: Contatos (Cadastros)

**Files:**
- Modify: `app/Filament/Resources/Contacts/Widgets/ContactStats.php` (`emailStat` conta contatos com `activeEmails`), `app/Filament/Resources/Contacts/Tables/ContactsTable.php` (filtro `TernaryFilter` "E-mail" com/sem; coluna e-mail com "+N" pelo `withCount` dos ativos), `app/Filament/Resources/Contacts/Schemas/ContactForm.php` (cidade, tipo, aniversário, consentimento; UF `Select` com a regra de `uf_is_manual` — o salvar da página de edição passa os campos novos pelo `UpdateContactProfile`; seção "E-mails" só na edição, lista dos ativos e em alerta, com o selo de origem e uma ação "Remover" que chama `RemoveContactEmail`)
- Modify: `app/Filament/Resources/Contacts/Pages/EditContact.php` (`handleRecordUpdate` pelas Actions)
- Test: `tests/Feature/Filament/ContactsResourceTest.php` (ou o arquivo de testes de Contatos que já existe; acrescentar)

- [ ] **Step 1: Testes que falham:** cartão "Com e-mail" conta contato cujo e-mail está só na tabela; filtro "Sem e-mail" esconde quem tem ativo; coluna mostra "ana@exemplo.com +1"; editar contato grava cidade, UF manual e consentimento; "Remover" na seção E-mails marca removido e promove.
- [ ] **Step 2:** FAIL. **Step 3:** implementar. **Step 4:** PASS. **Step 5:** portões, `npm run build`, commit `feat: contacts list and form with the email list and profile`.

### Task 11: Documentação e entrega

**Files:**
- Modify: `CLAUDE.md` (novo item em "Padrões adotados": "Cadastro do cliente e e-mails" — tabela `contact_emails` como fonte, `contacts.email` principal mantido só por `ContactEmails`, e-mail só pelas Actions de `app/Actions/Contacts/`, varredura só pela `HarvestEmailsFromConversation` nos gatilhos de transferência e no comando, alertas por nota `email_alert` e sino, Marketing e `exportar_contatos`), `docs/estado.md` (linha da branch), `docs/dominio.md` se descreve o contato
- Create: `docs/marketing-brevo.md` (passo a passo: deploy — `migrate --force`, `npm run build`, `queue:restart`, `contacts:harvest-emails --dry-run` e depois sem; scheduler já roda; exportar o CSV em Marketing; importar no Brevo em Contatos → Importar → arquivo, separador `;`, mapear `EMAIL`, `NOME`→FIRSTNAME, `SOBRENOME`→LASTNAME, `SMS`, `UF` e `CIDADE` como atributos novos, lista "Clientes Lara Atende")

- [ ] **Step 1:** escrever; `vendor/bin/sail test --compact` (o teste de docs segue verde).
- [ ] **Step 2:** commit `docs: customer profile, email harvest and Brevo export`.

### Depois da última tarefa

- Revisão fresca do branch inteiro por subagente sem o contexto da implementação (regras absolutas repassadas no prompt); corrigir o que for real com `fix:`.
- Parar no último commit local, relatar e perguntar ao dono sobre merge e push.
