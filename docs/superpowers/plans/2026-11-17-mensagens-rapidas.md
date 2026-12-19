# Mensagens rápidas Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The team registers titled canned texts and, in the Chat, a bolt icon above the microphone opens a searchable list where each one is sent at once or dropped into the field for editing.

**Architecture:** A plain data register (`QuickMessage` model, `RecordPolicy`, Filament Resource in "Cadastros"). The Chat's Livewire component exposes the active ones as a computed list and gains one method, `sendQuickMessage(int $id)`, that goes through the existing `SendAgentMessage` Action. The picker lives in the shared `x-chat.composer` Blade component behind a new prop; search and "put in the field" are Alpine only.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Alpine, Tailwind (custom Filament theme), Pest, PostgreSQL through Sail.

**Spec:** `docs/superpowers/specs/2026-11-17-mensagens-rapidas-design.md`

## Global Constraints

- **Absolute rules of `CLAUDE.md` apply to every task and must be repeated to any subagent:** no `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed`, no `DELETE/UPDATE/TRUNCATE/DROP` by tinker or SQL, no volume removal; only `sail artisan migrate` forward. Never touch production or n8n. Commits only on `feature/mensagens-rapidas` (check `git branch --show-current` first); never `merge`, never `push`, no destructive git.
- Everything that touches the database runs with `vendor/bin/sail`. Pint, PHPStan, npm and git run on the host.
- Gates before every commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (level 7, zero errors, no ignores), `vendor/bin/pint --dirty --format agent`.
- Code in English; labels, messages and docs in Portuguese. Commits in English (`feat:`, `docs:`), ending with `Co-Authored-By: Claude Fable 5.2 <noreply@anthropic.com>`.
- Models: `#[Fillable([...])]`, `#[Scope]`, `@property` for each column; strict models (pass every column when the record is read in the same request). No model in a public Livewire property; handlers take ids.
- No business rule in Livewire or Blade: sending is `SendAgentMessage::handle($conversation, $user, $body)`, unchanged.
- One markup for phone and desktop, cut at `lg`; touch targets 44px and text fields 16px below `lg`.
- Example data is invented. No new permission, no new `.env` variable.
- Exact copy: menu and title "Mensagens rápidas"; slug `mensagens-rapidas`; buttons "Editar" and "Enviar"; search placeholder "Buscar por título ou texto"; "Nenhuma mensagem encontrada"; "Nenhuma mensagem rápida cadastrada" + link "Cadastrar"; notification "Esta mensagem rápida não está mais disponível".
- Limits: title 80, unique ignoring case; body 4000.

## Review Focus

1. **Double click on "Enviar"**: one message must go, not two (button disabled while the call runs).
2. **Body with quotes, line breaks, emoji, `</script>` or `{{ }}`**: must reach the list, the field and WhatsApp exactly as registered and never break the page.
3. **Quick message deactivated or deleted between opening the list and clicking**: nothing is sent, the person is told.
4. **Editing a quick message without changing its title**: the uniqueness rule must not refuse the record's own title; a title differing only by case from another record is refused.
5. **"Editar" over a field that already has text, then the total passes 4000**: the text is appended, nothing typed is lost, and the normal send validation reports the limit.

---

### Task 1: `QuickMessage` model, table, factory and policy

**Files:**
- Create: `database/migrations/2026_11_17_000001_create_quick_messages_table.php`
- Create: `app/Models/QuickMessage.php`, `database/factories/QuickMessageFactory.php`, `app/Policies/QuickMessagePolicy.php`
- Test: `tests/Feature/Models/QuickMessageTest.php`, `tests/Feature/Policies/QuickMessagePolicyTest.php`

**Interfaces:**
- Produces: `App\Models\QuickMessage` with `title` (string), `body` (string), `is_active` (bool), `created_by_user_id` (?int), relation `creator(): BelongsTo<User>`, scope `QuickMessage::active()`; factory with state `inactive()`; `QuickMessagePolicy extends RecordPolicy` (empty body, as `ClosingReasonPolicy`).

- [ ] **Step 1: Write the failing tests**

```php
// tests/Feature/Models/QuickMessageTest.php
it('keeps only active quick messages in the active scope', function () {
    $active = QuickMessage::factory()->create();
    QuickMessage::factory()->inactive()->create();

    expect(QuickMessage::active()->pluck('id')->all())->toBe([$active->id]);
});

it('casts is_active and keeps the creator when set', function () {
    $user = User::factory()->create();
    $message = QuickMessage::factory()->create(['created_by_user_id' => $user->id]);

    expect($message->is_active)->toBeTrue()->and($message->creator->is($user))->toBeTrue();
});

it('keeps the quick message when its creator is deleted', function () {
    $user = User::factory()->create();
    $message = QuickMessage::factory()->create(['created_by_user_id' => $user->id]);
    $user->delete();

    expect($message->fresh()->created_by_user_id)->toBeNull();
});
```

```php
// tests/Feature/Policies/QuickMessagePolicyTest.php
it('lets an attendant view, create and edit but not delete', function () {
    $user = loginAsAttendant();
    $message = QuickMessage::factory()->create();

    expect($user->can('viewAny', QuickMessage::class))->toBeTrue()
        ->and($user->can('create', QuickMessage::class))->toBeTrue()
        ->and($user->can('update', $message))->toBeTrue()
        ->and($user->can('delete', $message))->toBeFalse();
});

it('lets someone with excluir_registros delete', function () {
    $user = loginAsAdministrator();

    expect($user->can('delete', QuickMessage::factory()->create()))->toBeTrue();
});
```

(If the Administrator role does not carry `excluir_registros` in `UserRole`, use the role that does; check `app/Enums/UserRole.php`.)

- [ ] **Step 2: Run them and see them fail**

Run: `vendor/bin/sail test --compact tests/Feature/Models/QuickMessageTest.php tests/Feature/Policies/QuickMessagePolicyTest.php` — FAIL, class `QuickMessage` not found.

- [ ] **Step 3: Implement**

Create the files with `vendor/bin/sail artisan make:model QuickMessage -mf` and `make:policy`, then rename the migration to the path above. Table `quick_messages`: `id`, `title` string(80) with a unique index, `body` text, `is_active` boolean default true, `created_by_user_id` nullable `foreignId` → `users` with `nullOnDelete()`, timestamps. Model in the style of `app/Models/WhatsappTemplate.php`. Factory: invented title (`fake()->unique()->sentence(3)` cut to 80) and body, `is_active` true, `created_by_user_id` null. Policy discovery follows the naming convention already used for the other policies; confirm how `ClosingReasonPolicy` is registered and do the same.

- [ ] **Step 4: Migrate forward and run the tests**

Run: `vendor/bin/sail artisan migrate` then the two test files — PASS.

- [ ] **Step 5: Gates and commit**

`git add` the six files; `git commit -m "feat: quick message model, table and policy"`.

---

### Task 2: Register "Mensagens rápidas" in Cadastros

**Files:**
- Create: `app/Filament/Resources/QuickMessages/QuickMessageResource.php`, `.../Schemas/QuickMessageForm.php`, `.../Tables/QuickMessagesTable.php`, `.../Pages/ListQuickMessages.php`, `CreateQuickMessage.php`, `EditQuickMessage.php`
- Test: `tests/Feature/Filament/QuickMessageResourceTest.php`

**Interfaces:**
- Consumes: `QuickMessage`, `QuickMessagePolicy` (Task 1).
- Produces: `QuickMessageResource::getUrl('index'|'create'|'edit')` at `/admin/mensagens-rapidas`.

Mirror `app/Filament/Resources/WhatsappTemplates/` and its test `tests/Feature/Filament/WhatsappTemplateResourceTest.php` for structure and test style.

- [ ] **Step 1: Write the failing tests** (Livewire page tests, as in the template resource test)

Test names and what each asserts:
- `lists quick messages for an attendant` — `ListQuickMessages` shows a factory record; the index URL answers 200.
- `shows the item in the Cadastros menu right after Modelos de mensagens` — navigation label "Mensagens rápidas", group "Cadastros", `navigationSort` 38.
- `creates a quick message and records who created it` — fill `title`, `body`; `assertHasNoFormErrors`; row exists with `is_active` true and `created_by_user_id` = logged user.
- `keeps line breaks in the body` — body `"Linha 1\nLinha 2"` is stored identical.
- `refuses a title that differs only by case from another one` — existing "Boas-vindas", create "BOAS-VINDAS" → `assertHasFormErrors(['title'])`.
- `accepts saving a quick message with its own title` — edit only the body → no errors (Review Focus 4).
- `refuses a title longer than 80 and a body longer than 4000` — `str_repeat('a', 81)` / `str_repeat('a', 4001)` → errors on each; 80 and 4000 pass.
- `refuses an empty or blank body` — `'   '` → error on `body`.
- `stores a body with quotes, emoji and markup untouched` — body `"Olá \"amigo\" 😀 </script> {{ x }}"` stored identical (Review Focus 2).
- `hides delete from an attendant and allows it with excluir_registros` — bulk delete not available / record removed.
- `filters by Ativa and searches by title and body` — `searchTable('pagamento')` finds a record whose only match is in the body.

- [ ] **Step 2: Run** `vendor/bin/sail test --compact tests/Feature/Filament/QuickMessageResourceTest.php` — FAIL, class not found.

- [ ] **Step 3: Implement the Resource**

- Resource: model `QuickMessage`, `navigationIcon` `Heroicon::OutlinedBolt`, group `'Cadastros'`, `navigationSort = 38`, slug `mensagens-rapidas`, `modelLabel` 'mensagem rápida', `pluralModelLabel`/`navigationLabel` 'Mensagens rápidas', `hasTitleCaseModelLabel = false`, `recordTitleAttribute = 'title'`. If another Resource already uses sort 38, pick the value that puts this one right after "Modelos de mensagens" and fix the test.
- Form: `TextInput title` label "Título", required, `maxLength(80)`, uniqueness ignoring case and the record itself (a closure rule comparing `lower(title)`, since the column index is case sensitive); `Textarea body` label "Mensagem", required, `maxLength(4000)`, `rows(6)`, trimmed, blank refused; `Toggle is_active` label "Ativa", default true. Portuguese validation messages in the style of the other forms.
- `CreateQuickMessage::mutateFormDataBeforeCreate` sets `created_by_user_id` to the logged user.
- Table: default sort `title`; columns `title` "Título" searchable, `body` "Mensagem" `limit(60)` searchable `visibleFrom('lg')`, `is_active` "Ativa" boolean icon, `updated_at` "Atualizada em" `dateTime('d/m/Y H:i')` `visibleFrom('lg')` (the panel timezone already applies to `dateTime`); `TernaryFilter is_active` "Ativa"; `EditAction`; `DeleteBulkAction` with `authorizeIndividualRecords()`; `DeleteAction` on the edit page as the other registers do.

- [ ] **Step 4: Run the test file** — PASS.

- [ ] **Step 5: Gates and commit** — `git commit -m "feat: quick messages register in the panel"`.

---

### Task 3: The Chat lists and sends quick messages

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php` (next to `send()` at ~199 and the computed `templates()` at ~414)
- Test: `tests/Feature/Livewire/ConversationThreadQuickMessagesTest.php` (follow the setup of the existing thread tests in `tests/Feature/Livewire/`)

**Interfaces:**
- Consumes: `QuickMessage::active()`, `SendAgentMessage::handle(Conversation, User, string): Message`, the component's private `perform(Closure $operation, ?string $successTitle = null): bool`.
- Produces:
  - `#[Computed] public function quickMessages(): array` — `list<array{id: int, title: string, body: string}>`, active only, ordered by title ignoring case.
  - `public function sendQuickMessage(int $id): void`.

- [ ] **Step 1: Write the failing tests**

All with `fakeWhatsapp()`, `Queue::fake()`, a writable conversation with the window open assigned to the logged attendant, unless said otherwise.

- `lists only active quick messages ordered by title` — records "b ativa", "A ativa", one inactive → `quickMessages` titles are `['A ativa', 'b ativa']` and each item has exactly the keys `id`, `title`, `body`.
- `sends a quick message as a team message through the delivery queue` — `call('sendQuickMessage', $id)`; one `Message` on the conversation with `body` equal to the register, `user_id` the attendant, `delivery_status` Pending; `DeliverWhatsappMessage` pushed once; `conversation-updated` dispatched.
- `leaves what was typed in the field` — `set('body', 'rascunho')` then send → `assertSet('body', 'rascunho')`.
- `accepts a pending conversation and takes a colleague's conversation, as typing does` — two cases; `assigned_user_id` ends as the sender.
- `does not send an inactive quick message` and `does not send a deleted quick message` — no message created, nothing queued, `assertNotified('Esta mensagem rápida não está mais disponível')` (Review Focus 3).
- `does not send in note mode` — `set('noteMode', true)` → no message of any kind (no note either), nothing queued, a warning notification.
- `does not send from the notes-only field` — conversation outside the window (`whatsappState` not `window_open`), component rendered so `notesOnlyField` is true → nothing created.
- `turns the Action refusal into a notification` — closed conversation → nothing created, danger notification with the Action's message.
- `sends the body exactly, with line breaks, quotes and emoji` — body `"Olá \"amigo\" 😀\nSegunda linha </script>"` stored identical (Review Focus 2).
- `sends twice only when called twice` — two calls create two messages (documents that the double-click guard is the button's; see Task 4).

- [ ] **Step 2: Run the file** — FAIL, method `sendQuickMessage` does not exist.

- [ ] **Step 3: Implement**

`quickMessages()`: `QuickMessage::active()` selecting `id, title, body`, `orderByRaw('lower(title)')`, mapped to arrays. `sendQuickMessage`: first the same guard as `send()` (`$this->noteMode || $this->notesOnlyField` → `Notification::make()->warning()->title('Saia da nota interna para enviar uma mensagem rápida.')` and return); then `QuickMessage::active()->find($id)`, null → danger notification with the exact copy and `unset($this->quickMessages)`; then `$this->perform(fn (Conversation $c, User $u) => app(SendAgentMessage::class)->handle($c, $u, $quick->body))`. Do not touch `body` or `attachments`. Make sure `forgetComputed()` also drops `quickMessages` (check how it clears the others).

- [ ] **Step 4: Run the file** — PASS.

- [ ] **Step 5: Gates and commit** — `git commit -m "feat: send quick messages from the Chat thread"`.

---

### Task 4: The bolt and the list in the message field

**Files:**
- Modify: `resources/views/components/chat/composer.blade.php`
- Modify: `resources/views/livewire/chat/conversation-thread.blade.php` (the `composer-full` call at ~194)
- Test: `tests/Feature/View/` or the existing Chat render test file — add `tests/Feature/Livewire/ConversationThreadQuickMessagesViewTest.php`

**Interfaces:**
- Consumes: `$this->quickMessages` and `sendQuickMessage(int $id)` (Task 3); `QuickMessageResource::getUrl('index')` (Task 2).
- Produces: composer prop `quickMessages` (`?array`, default `null`) and `quickMessagesUrl` (`?string`); markup hooks `data-quick-toggle`, `data-quick-panel`, `data-quick-item`, `data-quick-insert`, `data-quick-send`, `data-quick-empty`.

- [ ] **Step 1: Write the failing render tests**

- `shows the bolt in the full field` — writable conversation, window open → `assertSeeHtml('data-quick-toggle')` and the titles of the active quick messages; an inactive title is not in the HTML.
- `shows the empty state with the link to the register` — no quick messages → "Nenhuma mensagem rápida cadastrada" and the index URL.
- `has no bolt in the notes-only field` — conversation with the AI, and conversation outside the window → `assertDontSeeHtml('data-quick-toggle')`.
- `has no bolt in a closed conversation` and `has no bolt in the Simulator` (`SimulationThread`).
- `renders a body with quotes and markup without breaking the page` — body `"</script><b>x</b> \"aspas\""` → the raw string `<b>x</b>` does not appear unescaped in the HTML (Review Focus 2).

- [ ] **Step 2: Run** — FAIL, hook not found.

- [ ] **Step 3: Implement the markup**

Pass `:quick-messages="$this->quickMessages"` and `:quick-messages-url="QuickMessageResource::getUrl('index')"` only on `composer-full`. In the composer, everything below is inside `@if ($quickMessages !== null)`; other usages render exactly as today.

- The list goes to Alpine with `@js($quickMessages)` inside the form's existing `x-data` (attachments branch — the full Chat field always has `attachments`); add state `quickOpen`, `quickSearch`, `quickSending`, getter `quickFiltered`, methods `toggleQuick()`, `closeQuick()`, `insertQuick(item)`, `sendQuick(item)`.
- Search: lower-case and strip accents on both sides (`normalize('NFD').replace(/[̀-ͯ]/g, '')`), match on title or body.
- `insertQuick`: `$wire.body = current.trim() === '' ? item.body : current.replace(/\s+$/, '') + '\n' + item.body`; close; `$nextTick` focus the textarea with the caret at the end (the existing `x-effect` already resizes).
- `sendQuick`: return if `busy || quickSending || recording`; set `quickSending`; `$dispatch('chat-sending')`; `await $wire.sendQuickMessage(item.id)` in `try/finally`; close. Both item buttons carry `x-bind:disabled="busy || quickSending"` (Review Focus 1).
- Right column: wrap the bolt and the existing send/microphone buttons in `flex shrink-0 flex-col items-end`. Bolt: `type="button"`, `data-quick-toggle`, `aria-label`/`title` "Mensagens rápidas", `heroicon-m-bolt`, `size-11 lg:size-8`, same gray classes as the clip, `x-show="! recording && ! noteMode"` with `@style(['display: none' => $noteOn])`, `x-bind:disabled="busy"`, `aria-expanded`. The microphone and send buttons keep their current sizes and classes; check that the "Enviar" Filament button on desktop and the `contents` wrapper still lay out correctly inside the new column.
- Panel (`data-quick-panel`, `x-show="quickOpen"`, `x-cloak`, `x-on:click.outside`, `x-on:keydown.escape.window`): positioned above the field row (the form or row becomes `relative`); below `lg` `inset-x-0` full width; from `lg` `right-0 w-96`; `max-h-[60vh] lg:max-h-96` with the list scrolling; white/dark surface, ring and shadow like the other popovers. Header "Mensagens rápidas"; search `<input type="search">` with the exact placeholder, `text-base lg:text-sm`, focused on open only when `matchMedia('(min-width: 1024px)')` matches; `x-for` over `quickFiltered` with `x-text` for title (bold, one line) and body (`line-clamp-2`, `whitespace-pre-line`, `x-bind:title`); buttons "Editar" (`data-quick-insert`, neutral) and "Enviar" (`data-quick-send`, primary), `min-h-11 lg:min-h-8`. "Nenhuma mensagem encontrada" when the filter is empty and the list is not; `data-quick-empty` with the copy and the "Cadastrar" link when the list is empty.
- The items are rendered by Alpine only, never by Blade. The render tests of Step 1 find the titles in the JSON that `@js` writes into the page source; assert on that encoded form.
- Close and clear the search when the conversation changes: the composer is re-rendered per conversation; confirm the `wire:key` of the thread makes Alpine state reset, and if it does not, close on the event the thread already dispatches when the conversation switches.

- [ ] **Step 4: Run the tests and build**

Run the new test file and `tests/Feature/Livewire` + `tests/Feature/Filament/ChatPageTest.php` — PASS. Run `npm run build` — no error.

- [ ] **Step 5: Check in the browser (local, user `aliah@…`, password `password`)**

At desktop width and at 390px: the bolt sits above the microphone and above the send button once there is text; the list opens and closes (Esc, click outside); search finds by title, by body, and without accents ("orcamento" finds "Orçamento"); "Editar" on an empty field and on a field with text (appended on a new line, caret at the end, field grows); note mode and recording hide the bolt; the left column (pencil, clip) and the rest of the field look as before. **Do not click "Enviar"** on any conversation of the local database; sending is covered by Task 3's tests. Report what was and was not checked.

- [ ] **Step 6: Gates and commit** — `git commit -m "feat: quick messages picker in the Chat message field"`.

---

### Task 5: Example data and documentation

**Files:**
- Modify: `database/seeders/DemoSeeder.php`; its test in `tests/Feature/Seeders/`
- Modify: `CLAUDE.md` ("Padrões adotados", "Estado atual", suite count), `docs/superpowers/specs/2026-11-17-mensagens-rapidas-design.md` (the "Estado" note)

- [ ] **Step 1: Failing test** — in the DemoSeeder test: after seeding, `QuickMessage::count()` is 3 and seeding twice keeps 3.
- [ ] **Step 2: Run it** — FAIL (0).
- [ ] **Step 3: Implement** — `firstOrCreate` by title for three invented messages: "Boas-vindas", "Formas de pagamento", "Pedido de dados da viagem" (no real phone, link or price). Do **not** run `db:seed`; the test database is the only place it runs.
- [ ] **Step 4: Run the seeder test** — PASS.
- [ ] **Step 5: Docs** — add to `CLAUDE.md` a "Mensagens rápidas" bullet (register of the team, `RecordPolicy`, only active ones in the Chat, sending only by `ConversationThread::sendQuickMessage` → `SendAgentMessage`, "Editar" is browser only, bolt only in the full field), a row in "Estado atual" (branch local, not merged; owner deploy: `git pull`, `php artisan migrate --force`, `npm ci && npm run build`), and the new suite count. Update the spec's "Estado".
- [ ] **Step 6: Gates and commit** — `git commit -m "docs: quick messages state and example data"`.

---

## After the last task

Ask for a fresh review of the branch (a reviewer without the implementation context, given the spec, this plan's Review Focus and the diff against `dev`; repeat the absolute rules in its prompt), fix what it finds with the gates green, then **stop at the last local commit**, report, and ask the owner about merge and push.
