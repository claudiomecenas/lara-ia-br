# Público de marketing e clientes do LaraTransfer — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Sync LaraTransfer clients into Lara Atende contacts daily (flag, type, transfer count, emails, missing contacts created) and replace "Contatos sem e-mail" with a filterable "Público" page whose CSV export follows the filters.

**Architecture:** A new read-only paginated route in LaraTransfer-V2 feeds `LaraTransferClient::clientsPage()`; the Action `SyncLaraTransferClients` reads every page first, then writes in batches (all or nothing on read failure). The Filament page `MarketingAudience` filters contacts by scopes on `Contact`; its export action hands the filtered query to `MarketingEmailExport`.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Pest, PostgreSQL (Sail); LaraTransfer-V2: Laravel + MySQL (Sail).

**Spec:** `docs/superpowers/specs/2026-11-27-publico-de-marketing-design.md`

## Global Constraints

- Absolute rules of `CLAUDE.md` (both repos): no destructive DB commands, no production access, no merge/push, never commit on `main`; Lara Atende commits on `feature/publico-de-marketing`, LaraTransfer-V2 commits on `feature/lara-atende-clients` created from its `dev`. Repeat these rules in every subagent prompt.
- Gates before each Lara Atende commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (level 7, zero errors), `vendor/bin/pint --dirty --format agent`. LaraTransfer-V2: its own suite via `vendor/bin/sail test --compact` and `vendor/bin/sail bin pint --dirty`.
- Code in English; labels, messages and docs in Portuguese. Example data invented (no real phone/email/name).
- LaraTransfer route never returns CPF, birth date, gender, `obs`, values or payments. `GET /api/clients` stays untouched.
- `transfers_count` excludes `TransferSituationEnum::Cancelled`.
- Types: `PF` "Pessoa Física", `PJ` "Pessoa Jurídica", `PARTNERS` "Parceiro B2B", `INTERNATIONAL` "Internacional". CSV `TIPO_CLIENTE`: `PF`, `PJ`, `PARCEIRO`, `INTERNACIONAL` or empty.
- CSV header exactly `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE;CLIENTE;TIPO_CLIENTE;TRANSFERS`; `CLIENTE` = `SIM`/`NAO`; `TRANSFERS` empty for non-clients. UTF-8 with BOM, `;`.
- Phones always through `PhoneNormalizer` (canonical E.164). Dates shown through `LocalTime`.
- Sync never raises the bell, never writes an alert, never touches conversations, never broadcasts realtime.
- Schedule: `laratransfer:sync-clients` daily 02:30 `config('app.display_timezone')`, `withoutOverlapping()`.

## Review Focus

1. LaraTransfer phone stored masked or foreign (`(11) 9...`, `+1 ...`) — must normalize like the rest; non-normalizable ones skipped, never crash the run. → test in Task 3.
2. A client's phone changes in LaraTransfer to one owned by another contact — the unique `laratransfer_client_id` must move without a constraint violation. → test in Task 3.
3. Export with search text typed (not only filters) — CSV must match the visible rows. → test in Task 5.
4. Contact created by sync then writes on WhatsApp — `ReceiveWhatsappMessage` must find it by phone (no duplicate contact). → test in Task 3.
5. A run where LaraTransfer returns zero clients on page 1 (misconfigured/empty) — would strip every flag. Treat `total = 0` with existing flagged contacts as suspicious: abort without writing, `report()`. → test in Task 3.

---

### Task 1: LaraTransfer-V2 route `GET /api/lara-atende/clients`

**Files (in `~/Projects/LaraTransfer-V2`):**
- Create: `app/Http/Controllers/Api/LaraAtendeClientsController.php`
- Modify: `routes/api.php` (next to the other `throttle:clients` routes)
- Test: `tests/Feature/Api/LaraAtendeClientsApiTest.php`

**Interfaces:**
- Produces: JSON `{data: [{id:int, name:string, phone_number:string, email:?string, city:?string, state:?string, client_type:?string, transfers_count:int}], current_page:int, last_page:int, total:int}`; 500 per page, `orderBy('id')`, `withCount(['transfers' => not cancelled])`.

- [ ] **Step 1:** `git switch -c feature/lara-atende-clients dev` in LaraTransfer-V2 (check `git branch --show-current` first).
- [ ] **Step 2: Write failing tests** (reuse the `makeLtClient` pattern from `ClientsApiTest.php`, renamed locally to avoid redeclaration):
  - `it('exige token')` → `getJson('/api/lara-atende/clients')->assertUnauthorized()`.
  - `it('lista os clientes por id com tipo, cidade, UF e transfers sem cancelados')`: client with 2 transfers + 1 cancelled → `data.0.transfers_count` = 2, `client_type` 'PF', `city`, `state` present, `total` = 1.
  - `it('não devolve campos internos')`: `data.0` has no keys `cpf_cnpj`, `birth_date`, `gender`, `obs`, `status`.
  - `it('pagina de 500')`: 501 clients → `last_page` 2, page 2 has 1 item.
- [ ] **Step 3:** Run `vendor/bin/sail test --compact --filter=LaraAtendeClientsApiTest` → FAIL (404).
- [ ] **Step 4:** Implement invokable controller `__invoke(Request $request): JsonResponse`; route `Route::middleware(['auth:sanctum', 'throttle:clients'])->withoutMiddleware(ThrottleRequests::class.':api')->get('/lara-atende/clients', LaraAtendeClientsController::class);`.
- [ ] **Step 5:** Tests pass; `vendor/bin/sail test --compact` and `vendor/bin/sail bin pint --dirty` green.
- [ ] **Step 6:** Commit `feat: clients list for the Lara Atende marketing sync` (with the trailer).

### Task 2: Lara Atende columns, enums, scopes and HTTP client page

**Files:**
- Create: migration `add_laratransfer_client_to_contacts_table`, `app/Enums/LaraTransferClientType.php`, `app/Services/LaraTransfer/ClientsPage.php`, `app/Services/LaraTransfer/LaraTransferClientRow.php`
- Modify: `app/Enums/ContactSource.php`, `app/Models/Contact.php`, `app/Services/LaraTransfer/{LaraTransferClient,HttpLaraTransferClient,UnconfiguredLaraTransferClient}.php`, `tests/Support/FakeLaraTransferClient.php`, `config/services.php` (`laratransfer.sync_timeout` from `LARATRANSFER_SYNC_TIMEOUT`, default 30), `database/factories/ContactFactory.php` (state `laraTransferClient(int $transfers = 1, LaraTransferClientType $type = PF)`), `app/Support/ContactEmails.php` (created hook: `ContactSource::LaraTransfer` → `ContactEmailSource::LaraTransfer`)
- Test: `tests/Feature/Services/HttpLaraTransferClientTest.php` (extend if exists), `tests/Feature/Models/ContactLaraTransferScopesTest.php`

**Interfaces:**
- Produces:
  - Columns `contacts.laratransfer_client_id` (unsignedBigInteger nullable unique), `laratransfer_transfers` (unsignedInteger nullable), `laratransfer_client_type` (string nullable), `laratransfer_synced_at` (timestamp nullable). Not in `#[Fillable]` (written with `forceFill` by the sync only); cast `laratransfer_client_type` → `LaraTransferClientType`, `laratransfer_synced_at` → `immutable_datetime`; `@property` for each.
  - `enum LaraTransferClientType: string { PF='PF'; PJ='PJ'; Partners='PARTNERS'; International='INTERNATIONAL'; label(): string; csv(): string /* PF, PJ, PARCEIRO, INTERNACIONAL */ }`
  - `ContactSource::LaraTransfer = 'laratransfer'`, label "LaraTransfer".
  - Scopes on `Contact`: `client()`, `notClient()`, `traveled()` (`laratransfer_transfers >= 1`), `notTraveled()` (client and `laratransfer_transfers = 0`).
  - `final readonly class LaraTransferClientRow { int $id; string $name; ?string $phone /* canonical or null */; string $rawPhone; ?string $email; ?string $city; ?string $state; ?LaraTransferClientType $type /* unknown → null via tryFrom */; int $transfers; }`
  - `final readonly class ClientsPage { /** @param list<LaraTransferClientRow> $rows */ __construct(public array $rows, public int $lastPage, public int $total) }`
  - `LaraTransferClient::clientsPage(int $page): ClientsPage` — `@throws LaraTransferUnavailable`. Unconfigured: throws `LaraTransferUnavailable('LaraTransfer não configurado.')` (it is never called when `isConfigured()` is false). Http: `GET /lara-atende/clients?page=N` with the sync timeout; phone via `PhoneNormalizer::key`.
  - Fake: `withClientRows(list<LaraTransferClientRow> $rows, int $perPage = 500): self`, `failingOnPage(int $page): self`.

- [ ] **Step 1: Failing tests:** Http client with `Http::fake` → masked phone `(11) 98802-9000` becomes `+5511988029000`; `+1 415...` foreign stays canonical; `'abc'` → `phone` null; unknown `client_type` `'XYZ'` → `type` null; HTTP 500 → `LaraTransferUnavailable`. Scopes: factory contacts with 0/2 transfers and non-client → `client()`, `notClient()`, `traveled()`, `notTraveled()` counts. Contact created with `source = laratransfer` and `email` → its `contact_emails` row has source `laratransfer`.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement; `vendor/bin/sail artisan migrate` (forward only).
- [ ] **Step 4:** Gates green.
- [ ] **Step 5:** Commit `feat: LaraTransfer client columns and clients page`.

### Task 3: `SyncLaraTransferClients` Action and `laratransfer:sync-clients` command

**Files:**
- Create: `app/Actions/Contacts/SyncLaraTransferClients.php`, `app/Support/LaraTransferSyncReport.php`, `app/Console/Commands/SyncLaraTransferClients.php`
- Modify: `routes/console.php`, `app/Support/BrazilianStates.php` (add `fromText(?string $text): ?string`)
- Test: `tests/Feature/Actions/Contacts/SyncLaraTransferClientsTest.php`, `tests/Feature/Console/SyncLaraTransferClientsCommandTest.php`, `tests/Feature/Support/BrazilianStatesTest.php` (extend if exists)

**Interfaces:**
- Consumes: Task 2 (`clientsPage`, `LaraTransferClientRow`, columns, `ContactSource::LaraTransfer`).
- Produces:
  - `SyncLaraTransferClients::handle(bool $dryRun = false): LaraTransferSyncReport` — `@throws LaraTransferUnavailable` (read failure or suspicious empty list: nothing written).
  - `final class LaraTransferSyncReport { int $read; int $marked; int $created; int $emailsAdded; int $emailsOnOtherContact; int $invalidPhone; int $duplicatePhone; int $unmarked; toArray(): array<string,int> }`
  - `BrazilianStates::fromText(?string $text): ?string` — `SP`/`sp` → `SP`; `São Paulo`/`sao paulo` → `SP` (accent- and case-insensitive via `Str::ascii`+lower); anything else → null.
  - Command `laratransfer:sync-clients {--dry-run}`: unconfigured → warns "LaraTransfer não configurado." and exits 0 without writing; prints a Portuguese table of the report; logs it (`Log::info`); failure → `report()`, error line, exit 1.

**Rules the tests pin (from the spec):**
- Read all pages before any write. Dedupe by canonical phone: keep most transfers, tie lowest id; others → `duplicatePhone`. `phone` null → `invalidPhone`.
- Abort (throw, nothing written) when `total === 0` and some contact has `laratransfer_client_id`.
- Match real contact (`is_simulation = false`) by canonical phone, `withTrashed()`.
- Found: `forceFill` the four columns; name unchanged; `uf` set from `fromText(state)` only when `uf` is null; `city` (≤120, `Str::limit` without ellipsis) only when null. Trashed: only the four columns.
- Not found: create `Contact` with `source = laratransfer`, `name` (empty → `PhoneNormalizer::format($phone)`), `phone`, `city`, the four columns; after create, if `uf` still null, set from `fromText(state)`.
- Email (non-trashed only): normalize with `ContactEmails::normalize`; skip if `filter_var` fails or domain/local part ignored (same config as `EmailExtractor`; extract a shared `EmailExtractor::isIgnored(string $email): bool` and use it in both). Already on this contact (any state, including removed) → nothing. Active on another contact → `emailsOnOtherContact`, nothing written. Else create `ContactEmail` source `laratransfer`; if `contacts.email` is null, set it (via `ContactEmails::promote` or `forceFill` + `saveQuietly` so the created hook does not duplicate — builder checks which path `ContactEmails` already offers).
- Client id moving: before writing `laratransfer_client_id = X` on contact B, null the four columns of any other contact holding X.
- After all rows: contacts with `laratransfer_client_id` not in the run's id set → four columns null (`unmarked`).
- Writes in chunks of 200 rows, each in `DB::transaction`. Dry run computes the same report and writes nothing (wrap in a transaction rolled back, or branch before each write — builder's choice; the test compares the two reports).

- [ ] **Step 1: Failing tests** (fake client bound with `app()->instance(LaraTransferClient::class, $fake)`), one `it` per rule above, plus:
  - `it('a contact created by the sync is found when the client writes on WhatsApp')`: run sync, then `Contact::findByPhone('+5511988029000')` returns the created contact and `Contact::count()` unchanged after `ReceiveWhatsappMessage` with that phone (use the existing helper of the receive tests).
  - `it('never creates an alert nor a note')`: `ContactEmail::whereNotNull('alert')->count()` 0 and `Message::count()` 0 after a run with an email active on another contact.
  - `it('dry run writes nothing and reports the same numbers')`.
  - Command: unconfigured exit 0 with "LaraTransfer não configurado."; failing page exit 1; schedule entry exists (`Schedule` events contain `laratransfer:sync-clients` at `30 2 * * *`).
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Gates green.
- [ ] **Step 5:** Commit `feat: daily sync of LaraTransfer clients into contacts`.

### Task 4: Página "Público" (filtros, colunas, contadores, redirect)

**Files:**
- Create: `app/Filament/Pages/MarketingAudience.php` (replaces `ContactsWithoutEmail.php`, deleted), `resources/views/filament/pages/marketing-audience.blade.php` (rename of the old view), `app/Filament/Pages/Widgets/MarketingAudienceStats.php` (or under `app/Filament/Widgets/`; builder)
- Modify: `routes/web.php` (redirect), `app/Filament/Resources/Contacts/Tables/ContactsTable.php` (filters Cliente + Tipo de cliente; source options already come from the enum), references to `ContactsWithoutEmail` (grep: Chat links, tests, docs)
- Delete: `app/Filament/Resources/Contacts/Widgets/ContactEmailCoverage.php` if no other page uses it (grep first)
- Test: `tests/Feature/Filament/MarketingAudienceTest.php` (port the cases of `ContactsWithoutEmailTest.php`, then delete that file), `tests/Feature/Filament/ContactsTableTest.php` (extend)

**Interfaces:**
- Consumes: scopes of Task 2.
- Produces: `MarketingAudience` page, slug `marketing/publico`, nav group "Marketing", label and title "Público", `canAccess` = `viewAny` Contact; table filter names (used by Task 5 and tests): `email` (ternary: true "Com e-mail", false "Sem e-mail"), `client` (ternary: "Clientes"/"Não clientes"), `client_type` (select multiple, enum options + `none` "Sem tipo"), `traveled` (ternary), `uf` (select multiple), `talked` (select: `30`,`90`,`365`,`ever` "Já conversou", `never` "Nunca conversou"), `source` (select). Widget `MarketingAudienceStats` uses `InteractsWithPageTable` with stats "Contatos", "Com e-mail", "Clientes", "Clientes com e-mail".
- Redirect: `Route::redirect('/admin/marketing/contatos-sem-email', '/admin/marketing/publico?filters[email][value]=0')` (verify the exact Filament 5 query-string shape for a persisted ternary filter with search-docs; test asserts the filter is applied after following the redirect).

**Rules the tests pin:**
- Base: `real()`, not trashed, `marketing_consent != refused`; no conversation required.
- "Sem e-mail" = no active email and no `pendingAlert` email (old rule); "Com e-mail" = has active email.
- Columns: Nome, Telefone (formatted), E-mail (`contacts.email`, `+N` suffix when more active emails), Cliente (type label, "Cliente" when type null, "—" for non-clients), Transfers, UF, Última conversa (null for never; legacy/simulation do not count). Default sort `last_activity_at desc nulls last`.
- "Abrir conversa" visible only when the contact has a conversation.
- Empty state: "Nenhum contato neste filtro".

- [ ] **Step 1: Failing tests:** each filter alone; `client=true` + `email=true` combination; contact with no conversation listed; refused/simulation/trashed not listed; pending alert out of "Sem e-mail"; stats follow the filters (`client=true` → "Contatos" equals clients count); redirect lands with "Sem e-mail" applied; attendant can view (`loginAsAttendant()`); ContactsTable filters `client` and `client_type` work.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement; `npm run build` (new Blade/Tailwind).
- [ ] **Step 4:** Gates green.
- [ ] **Step 5:** Commit `feat: marketing audience page with client filters`.

### Task 5: Exportação que segue o filtro

**Files:**
- Modify: `app/Support/MarketingEmailExport.php`, `app/Http/Controllers/MarketingEmailExportController.php`, `app/Filament/Pages/MarketingAudience.php`
- Test: `tests/Feature/Support/MarketingEmailExportTest.php`, `tests/Feature/Http/MarketingEmailExportControllerTest.php`, `tests/Feature/Filament/MarketingAudienceTest.php`

**Interfaces:**
- Consumes: `MarketingAudience` filtered table query (`$this->getFilteredTableQuery()` — includes search; check the Filament 5 method name with search-docs).
- Produces:
  - `MarketingEmailExport::rows(?Builder $contacts = null): Generator` — `$contacts` is a `Builder<Contact>`; null = whole base (route behaviour today). Implementation restricts `contact_emails.contact_id` to `$contacts->select('contacts.id')` subquery (`whereIn`) — keeps lazy streaming. Dedupe of repeated address stays inside the exported set.
  - `MarketingEmailExport::HEADER` = the 9 columns of Global Constraints.
  - `MarketingEmailExport::fileName(?bool $clients): string` → `emails-lara-atende-YYYY-MM-DD.csv`, `emails-lara-atende-clientes-…`, `emails-lara-atende-nao-clientes-…` (local date).
  - Shared CSV writer (`MarketingEmailExport::stream(?Builder $contacts): Closure` or similar) used by both the controller and the page action, so BOM/separator stay in one place.
  - Page header action "Exportar CSV" (`exportContacts` permission) returns `response()->streamDownload(...)` with the filtered query; file name from the `client` filter state.

- [ ] **Step 1: Failing tests:** header exact; client row `CLIENTE` `SIM`, `TIPO_CLIENTE` `PARCEIRO` for partners, `TRANSFERS` `3`; non-client `NAO`, empty, empty; `rows($onlyClients)` excludes non-clients; repeated address on a client (higher id) and a non-client (lower id) appears in the clients-only export; old rules still pass (SMS only first row, formula guard, refused/trashed/simulation out); page action with `client=true` downloads only clients and file name `emails-lara-atende-clientes-<date>.csv`; with table search "Ana" only matching rows (Review Focus 3); attendant without `exportar_contatos` does not see the action; route without filters still returns the whole base.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Gates green.
- [ ] **Step 5:** Commit `feat: marketing export follows the audience filters`.

### Task 6: Docs

**Files:**
- Modify: `docs/marketing-brevo.md` (first run: deploy LaraTransfer-V2 first, then Lara Atende `migrate`; `laratransfer:sync-clients --dry-run`, read the numbers, run for real; how to export clients and non-clients; `TIPO_CLIENTE` to leave partners out), `CLAUDE.md` (pattern "Cadastro do cliente e e-mails": `laratransfer` source now used by the sync, Público replaces Contatos sem e-mail, sync rules in one paragraph), `docs/estado.md`, spec "Estado" line, `.env.example` (`LARATRANSFER_SYNC_TIMEOUT=30`).
- Test: the existing docs test (`tests/Feature/Docs/*`) stays green.

- [ ] **Step 1:** Write the docs.
- [ ] **Step 2:** Gates green.
- [ ] **Step 3:** Commit `docs: marketing audience and LaraTransfer sync`.

### Final

- [ ] Fresh code review of both branches (subagent without implementation context, with the absolute rules in the prompt); fix what is real.
- [ ] Stop at the last local commit in both repos; report and ask the owner about merge, push and deploy (LaraTransfer-V2 to production first).
