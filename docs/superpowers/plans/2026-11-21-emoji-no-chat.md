# Emoji no campo do Chat Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A smiley button in the Chat's message field opens a WhatsApp-like emoji panel (categories, Portuguese search, skin tone) that inserts at the cursor, with a "Recentes" strip kept per person on the server.

**Architecture:** The panel is the `emoji-picker-element` web component, loaded on first opening through a small new Vite entry (`window.laraEmoji`) and served entirely from our build. Button, panel and the "Recentes" strip live in a new Blade partial with its own nested Alpine scope inside `x-chat.composer`, behind a new `emoji` prop. The recents are a JSON column on `users`, written only by the Action `RecordEmojiUse` and reached through two `#[Renderless]` methods of `ConversationThread`.

**Tech Stack:** Laravel 13, Livewire 4, Alpine, Tailwind (custom Filament theme), Vite, Pest, PostgreSQL through Sail, `emoji-picker-element` 1.29.1, `emoji-picker-element-data` 1.8.0.

**Spec:** `docs/superpowers/specs/2026-11-21-emoji-no-chat-design.md`

## Global Constraints

- **Absolute rules of `CLAUDE.md` apply to every task and must be repeated to any subagent:** no `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed`, no `DELETE/UPDATE/TRUNCATE/DROP` by tinker or SQL, no volume removal; only `sail artisan migrate` forward. Never touch production or n8n. Commits only on `feature/emoji-no-chat` (check `git branch --show-current` first); never `merge`, never `push`, no destructive git.
- Everything that touches the database runs with `vendor/bin/sail`. Pint, PHPStan, npm and git run on the host.
- Gates before every commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (level 7, zero errors, no ignores), `vendor/bin/pint --dirty --format agent`.
- Code in English; labels and docs in Portuguese. Commits in English (`feat:`, `docs:`), ending with `Co-Authored-By: Claude Fable 5.2 <noreply@anthropic.com>`.
- No model in a public Livewire property. No business rule in Livewire or Blade: the recents are written only by `RecordEmojiUse`.
- **Inside any `x-data` attribute of the composer or of the new partial, never a double quote, not even in a comment.**
- Nothing is fetched from another site: no `jsdelivr`, no absolute `http(s)` URL in `resources/js/chat-emoji.js`. The library is downloaded only when the panel first opens (dynamic `import()`).
- Desktop only: button and panel carry `hidden lg:flex`. Not in the Simulator.
- Exact copy: button `aria-label`/`title` "Emojis"; strip title "Recentes"; panel `aria-label` "Emojis".
- Limits: recents `RecordEmojiUse::LIMIT = 16`; one emoji at most `RecordEmojiUse::MAX_BYTES = 64`.
- Dependency versions pinned exactly (no `^`): `emoji-picker-element` `1.29.1`, `emoji-picker-element-data` `1.8.0`.
- When checking in the browser, never click a button that sends or acts on a conversation: it changes the local database. Picking emojis and typing without sending is fine (it writes only the logged user's `recent_emojis`).

## Review Focus

1. **Livewire re-renders the thread while the panel is open** (a message arrives, polling, realtime): the panel stays open, the picker is not rebuilt, the typed text and cursor stay. Owned by Task 4 (manual check, `wire:ignore`).
2. **Emoji made of several code points** (family with ZWJ, flag, skin tone, keycap `1️⃣`, kiss with two skin tones, 35 bytes): stored whole, never cut, accepted by the validation. Owned by Task 1 (tests).
3. **Several emojis picked quickly**: each lands in the field in order, the strip shows them newest first, and no call blocks typing; a lost recent is acceptable, a broken list is not. Owned by Task 1 (test: the Action reads the fresh list before writing) and Task 4 (manual).
4. **Saving the recent fails** (session expired, offline): the emoji is already in the field, no error is shown, the field keeps working. Owned by Task 4 (manual, `try/catch`).
5. **Library or data fails to load** (offline at first opening): the button and the field keep working, the panel can be closed, and a later opening tries again. Owned by Task 3 (`mount` rejects without leaving a half-built picker) and Task 4 (manual).

---

### Task 1: recents on the server (`users.recent_emojis`, `RecordEmojiUse`)

**Files:**
- Create: `database/migrations/2026_11_21_130000_add_recent_emojis_to_users_table.php`
- Create: `app/Actions/Atendimento/RecordEmojiUse.php`
- Modify: `app/Models/User.php` (`@property`, `#[Fillable]`, default `null`, cast `array`, next to `stage_sorts`)
- Test: `tests/Feature/Actions/RecordEmojiUseTest.php` (model on `tests/Feature/Actions/SetStageSortTest.php`)

**Interfaces:**
- Produces: `User::$recent_emojis` (`list<string>|null`); `RecordEmojiUse::LIMIT` (16); `RecordEmojiUse::MAX_BYTES` (64); `RecordEmojiUse::handle(User $user, string $emoji): array` returning `list<string>`, newest first; throws `InvalidArgumentException` on anything that is not one emoji.

- [ ] **Step 1: Write the failing tests** in `RecordEmojiUseTest.php`:

```php
it('stores the first emoji', function (): void {
    $user = User::factory()->create();

    expect(app(RecordEmojiUse::class)->handle($user, '👍'))->toBe(['👍'])
        ->and($user->fresh()->recent_emojis)->toBe(['👍']);
});

it('puts the newest first and moves a repeated one to the front', function (): void {
    $user = User::factory()->create();
    $action = app(RecordEmojiUse::class);

    $action->handle($user, '👍');
    $action->handle($user, '🙏');

    expect($action->handle($user, '👍'))->toBe(['👍', '🙏']);
});

it('keeps only the last sixteen', function (): void {
    $user = User::factory()->create(['recent_emojis' => ['😀', '😃', '😄', '😁', '😆', '😅', '🤣', '😂', '🙂', '🙃', '😉', '😊', '😇', '🥰', '😍', '🤩']]);

    $list = app(RecordEmojiUse::class)->handle($user, '👍');

    expect($list)->toHaveCount(16)->and($list[0])->toBe('👍')->and($list)->not->toContain('🤩');
});

it('accepts emojis made of several code points', function (string $emoji): void {
    $user = User::factory()->create();

    expect(app(RecordEmojiUse::class)->handle($user, $emoji))->toBe([$emoji]);
})->with(['👍🏽', '🇧🇷', '👨‍👩‍👧‍👦', '1️⃣', '❤️', '🧑🏻‍❤️‍💋‍🧑🏿']);

it('refuses what is not one emoji', function (string $text): void {
    $user = User::factory()->create();

    expect(fn () => app(RecordEmojiUse::class)->handle($user, $text))->toThrow(InvalidArgumentException::class)
        ->and($user->fresh()->recent_emojis)->toBeNull();
})->with(['', ' ', 'a', 'oi 👍', '👍 👍', '123', '!!!', str_repeat('👍', 17)]);

it('writes over the list stored now, not the one the model was loaded with', function (): void {
    $user = User::factory()->create();
    $stale = User::query()->findOrFail($user->id);
    $action = app(RecordEmojiUse::class);

    $action->handle($user, '👍');

    expect($action->handle($stale, '🙏'))->toBe(['🙏', '👍']);
});

it('keeps each person their own list', function (): void {
    [$one, $other] = User::factory()->count(2)->create();

    app(RecordEmojiUse::class)->handle($one, '👍');

    expect($other->fresh()->recent_emojis)->toBeNull();
});
```

- [ ] **Step 2: Run to verify they fail**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/RecordEmojiUseTest.php`
Expected: FAIL (class `RecordEmojiUse` not found).

- [ ] **Step 3: Migration** adding `recent_emojis` (`json`, nullable) to `users`; `down()` drops the column. Run `vendor/bin/sail artisan migrate` (forward only).

- [ ] **Step 4: `User` model**: `@property list<string>|null $recent_emojis the last emojis picked in the Chat panel, newest first`; add to `#[Fillable]`, default `null` in `$attributes`, cast `array`.

- [ ] **Step 5: Implement `RecordEmojiUse`** in the mould of `SetStageSort` (personal preference: `$user->refresh()` first, no lock, no event, `forceFill(...)->save()`). Validation, in this order: not empty, `strlen($emoji) <= MAX_BYTES`, no letter and no whitespace (`/[\p{L}\s]/u` refuses), and at least one emoji mark:

```php
private const string EMOJI_MARK = '/[\p{Extended_Pictographic}\x{1F1E6}-\x{1F1FF}\x{20E3}]/u';
```

If the PCRE of the Sail image refuses `\p{Extended_Pictographic}`, replace that class by explicit ranges that keep every test of Step 1 green. Message of the exception: `'Emoji inválido.'`.

- [ ] **Step 6: Run the tests** (same command). Expected: PASS.

- [ ] **Step 7: Gates and commit**

```bash
git add database/migrations/2026_11_21_130000_add_recent_emojis_to_users_table.php app/Actions/Atendimento/RecordEmojiUse.php app/Models/User.php tests/Feature/Actions/RecordEmojiUseTest.php
git commit -m "feat: recent emojis kept per person"
```

---

### Task 2: `ConversationThread` hands and records the recents

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php` (next to `loadQuickMessages`)
- Test: `tests/Feature/Livewire/Chat/EmojiRecentsTest.php` (setup as in `tests/Feature/Livewire/Chat/QuickMessagesTest.php`)

**Interfaces:**
- Consumes: `RecordEmojiUse::handle(User $user, string $emoji): array`.
- Produces: `ConversationThread::recentEmojis(): array` (`list<string>`, `#[Renderless]`) and `ConversationThread::recordEmojiUse(string $emoji): array` (`list<string>`, `#[Renderless]`; returns the list after the write, or the unchanged list when the input is refused).

- [ ] **Step 1: Write the failing tests**

```php
it('hands the recents of who is logged in', function (): void {
    $user = loginAsAttendant();
    $user->forceFill(['recent_emojis' => ['👍', '🙏']])->save();
    User::factory()->create(['recent_emojis' => ['🚗']]);

    // $thread: Livewire::test(ConversationThread::class, ...) on an open conversation, as in QuickMessagesTest
    $thread->call('recentEmojis')->assertReturned(['👍', '🙏']);
});

it('hands an empty list to who never used the panel', function (): void {
    loginAsAttendant();

    $thread->call('recentEmojis')->assertReturned([]);
});

it('records the emoji picked and answers the new list', function (): void {
    $user = loginAsAttendant();

    $thread->call('recordEmojiUse', '👍')->assertReturned(['👍']);

    expect($user->fresh()->recent_emojis)->toBe(['👍']);
});

it('ignores what is not an emoji, without error', function (): void {
    $user = loginAsAttendant();
    $user->forceFill(['recent_emojis' => ['👍']])->save();

    $thread->call('recordEmojiUse', '<b>oi</b>')->assertHasNoErrors()->assertReturned(['👍']);

    expect($user->fresh()->recent_emojis)->toBe(['👍']);
});
```

Add one test that both methods carry the `Renderless` attribute, by reflection (`(new ReflectionMethod(ConversationThread::class, 'recentEmojis'))->getAttributes(Renderless::class)` not empty; same for `recordEmojiUse`).

- [ ] **Step 2: Run to verify they fail**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/EmojiRecentsTest.php`
Expected: FAIL (method not found).

- [ ] **Step 3: Implement the two methods.** Both work with or without a conversation selected (the recents belong to the person). `recordEmojiUse` catches `InvalidArgumentException` and answers the current list; no notification.

- [ ] **Step 4: Run the tests.** Expected: PASS.

- [ ] **Step 5: Gates and commit**

```bash
git add app/Livewire/Chat/ConversationThread.php tests/Feature/Livewire/Chat/EmojiRecentsTest.php
git commit -m "feat: the Chat hands and records the recent emojis"
```

---

### Task 3: the library, served by us and loaded on demand (`window.laraEmoji`)

**Files:**
- Modify: `package.json`, `package-lock.json` (`npm install --save-exact emoji-picker-element@1.29.1 emoji-picker-element-data@1.8.0`)
- Create: `resources/js/chat-emoji.js`
- Modify: `vite.config.js` (add the entry to `input`), `app/Providers/Filament/AdminPanelProvider.php` (the `HEAD_END` hook renders both entries: `@vite(['resources/js/chat-recorder.js', 'resources/js/chat-emoji.js'])`)
- Test: `tests/Feature/Filament/AdminPanelLayoutTest.php` (new case), `tests/Feature/View/ChatEmojiScriptTest.php` (new)

**Interfaces:**
- Produces, on `window.laraEmoji`:
  - `mount(host: HTMLElement, onPick: (emoji: string) => void): Promise<void>`. First call: dynamic `import('emoji-picker-element')` and `import('emoji-picker-element/i18n/pt_BR.js')`; creates one `<emoji-picker>` with `locale = 'pt'`, `i18n` = the pt_BR object, `dataSource` = the URL of `emoji-picker-element-data/pt/cldr/data.json` as emitted by our build (Vite `?url` import); appends to its `shadowRoot` a `<style>` with `.favorites { display: none }`; sets the class `dark` or `light` from `document.documentElement.classList.contains('dark')` and keeps it in step with a `MutationObserver`; listens to `emoji-click` and calls `onPick(event.detail.unicode)`; appends the element to `host`. A host that already has its picker resolves at once. If an import fails the promise rejects, nothing is appended, and the next call tries again.
  - `splice(value: string, start: number, end: number, emoji: string): { value: string, caret: number }`: `value` with `[start, end)` replaced by `emoji`; `caret = start + emoji.length` (UTF-16 units, what `setSelectionRange` takes).

- [ ] **Step 1: Write the failing tests**

In `AdminPanelLayoutTest.php`, a copy of "loads the voice recorder script in the head of the Chat page" asserting `http://vite.test/resources/js/chat-emoji.js` before `</head>`.

In `ChatEmojiScriptTest.php`:

```php
it('serves the emoji picker from our own build, loaded on demand', function (): void {
    $script = (string) file_get_contents(resource_path('js/chat-emoji.js'));

    expect($script)->not->toContain('jsdelivr')
        ->and($script)->not->toMatch('#https?://#')
        ->and($script)->toContain("import('emoji-picker-element')")
        ->and($script)->toContain('emoji-picker-element-data/pt/cldr/data.json')
        ->and($script)->toContain('dataSource')
        ->and($script)->toContain('window.laraEmoji');
});

it('pins the emoji packages to exact versions', function (): void {
    $package = json_decode((string) file_get_contents(base_path('package.json')), true);

    expect($package['dependencies']['emoji-picker-element'])->toBe('1.29.1')
        ->and($package['dependencies']['emoji-picker-element-data'])->toBe('1.8.0');
});

it('builds the emoji entry', function (): void {
    expect((string) file_get_contents(base_path('vite.config.js')))->toContain('resources/js/chat-emoji.js');
});
```

- [ ] **Step 2: Run to verify they fail**

Run: `vendor/bin/sail test --compact tests/Feature/View/ChatEmojiScriptTest.php tests/Feature/Filament/AdminPanelLayoutTest.php`
Expected: FAIL (file not found / script not in the page).

- [ ] **Step 3: Install the packages, write `chat-emoji.js`, add the entry and the hook** as in Interfaces. No static import of the library at the top of the file (only the `?url` of the data).

- [ ] **Step 4: Run the tests, then `npm run build`.** Expected: PASS; the build output lists `chat-emoji` as a small entry, the picker as a separate chunk and the `data` JSON as an asset.

- [ ] **Step 5: Gates and commit**

```bash
git add package.json package-lock.json vite.config.js resources/js/chat-emoji.js app/Providers/Filament/AdminPanelProvider.php tests/Feature/Filament/AdminPanelLayoutTest.php tests/Feature/View/ChatEmojiScriptTest.php
git commit -m "feat: emoji picker library served by the panel, loaded on demand"
```

---

### Task 4: the smiley, the panel and the "Recentes" strip in the field

**Files:**
- Create: `resources/views/components/chat/emoji-picker.blade.php` (`x-chat.emoji-picker`, prop `recordable` default `false`)
- Modify: `resources/views/components/chat/composer.blade.php` (prop `emoji` default `false`; the form gets `relative` also when `$emoji`; the partial goes in the field row, right before the `<textarea>`; the quick panel closes when the emoji panel opens)
- Modify: `resources/views/livewire/chat/conversation-thread.blade.php` (`:emoji="true"` on the three `x-chat.composer` uses; the Simulator's view is not touched)
- Modify: `resources/css/filament/admin/theme.css` (the picker's CSS variables)
- Test: `tests/Feature/Livewire/Chat/EmojiPickerViewTest.php` (setup and the double-quote check as in `tests/Feature/Livewire/Chat/QuickMessagesViewTest.php`)

**Interfaces:**
- Consumes: `window.laraEmoji.mount(host, onPick)`, `window.laraEmoji.splice(value, start, end, emoji)`; `$wire.recentEmojis()`, `$wire.recordEmojiUse(emoji)`; from the composer's scopes: `resize()`, `$refs.field`, `$wire.body`, and `recording` (only when `recordable`).
- Produces: markup hooks `data-emoji-toggle` (button), `data-emoji-panel` (panel), `data-emoji-recents` (strip); window event `chat-panel-opened` with `detail` `'emoji'` or `'quick'`.

Behaviour of the partial (its own nested `x-data`: `emojiOpen`, `recents`):

- Button: `heroicon-m-face-smile`, `type="button"`, `aria-label`/`title` "Emojis", `aria-haspopup="dialog"`, `x-bind:aria-expanded`, classes of the clip button at `lg:size-8` plus `hidden lg:flex`; primary tint while open (as the bolt). With `recordable`, `x-show="! recording"`; without it, no reference to `recording` at all (the notes-only scope does not have it).
- Panel: `absolute bottom-full left-3 z-20 mb-1 hidden lg:flex flex-col` in the look of the quick panel (rounded, shadow, ring, dark variants), `role="dialog"`, `aria-label="Emojis"`, `x-show="emojiOpen"`, `x-cloak`, `x-on:click.outside`, `x-on:keydown.escape.window`. Inside: the strip (`x-show="recents.length > 0"`, title "Recentes", one `<button type="button">` per emoji drawn with `x-for`/`x-text`), then a `wire:ignore` host `<div x-ref="emojiHost">` for the picker.
- Opening: sets `emojiOpen`, dispatches `chat-panel-opened` with `'emoji'`, asks `$wire.recentEmojis()` (keeps the list on screen if it fails) and calls `laraEmoji.mount($refs.emojiHost, (emoji) => pick(emoji))`; a rejected mount leaves the panel open with the strip.
- `pick(emoji)`: `splice` over `$refs.field.value` with the field's `selectionStart`/`selectionEnd`; writes `$wire.body`; on `$nextTick` calls `resize()`, focuses the field and sets the caret; moves the emoji to the front of `recents` locally (no repetition, 16 at most); then `$wire.recordEmojiUse(emoji)` inside `try/catch`, not awaited before the insertion. The panel stays open.
- Closes on Esc, click outside, `chat-panel-opened` with `'quick'`, the form's `submit`, and when the component is torn down (conversation switched).
- In the composer: `toggleQuick()` dispatches `chat-panel-opened` with `'quick'` when it opens, and the quick panel listens to `chat-panel-opened.window` to close on `'emoji'`.
- Theme: in `theme.css`, an `emoji-picker` rule setting `--num-columns: 8`, the border off (the panel already has the ring), background, input and hover colours from the panel's grays, `--indicator-color` and `--outline-color` from the primary colour; a `.dark emoji-picker` rule for the dark values.

- [ ] **Step 1: Write the failing tests** in `EmojiPickerViewTest.php` (each renders `ConversationThread` as `QuickMessagesViewTest` does):

- `shows the smiley in the full field`: open conversation inside the window → HTML contains `data-emoji-toggle`, `data-emoji-panel`, `aria-label="Emojis"` and `Recentes`.
- `shows the smiley in the notes-only field with the AI`: conversation in the AI's stage, user who can write notes → contains `data-note-only` and `data-emoji-toggle`.
- `shows the smiley in the notes-only field outside the window`: window closed → contains `data-emoji-toggle`.
- `has no smiley in a closed conversation`: does not contain `data-emoji-toggle`.
- `has no smiley in the Simulator`: the rendered `simulator.simulation-thread` does not contain `data-emoji-toggle`.
- `keeps the smiley off the phone`: the tag carrying `data-emoji-toggle` and the one carrying `data-emoji-panel` both have `hidden` and `lg:flex` in their `class`.
- `never references the recording outside the full field`: in the notes-only render, the tag carrying `data-emoji-toggle` has no `recording` in it.
- `keeps double quotes out of the x-data of the emoji partial and of the field`: the same extraction `QuickMessagesViewTest` uses, over the full field and over the notes-only field with `emoji` on.

- [ ] **Step 2: Run to verify they fail**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/EmojiPickerViewTest.php`
Expected: FAIL (`data-emoji-toggle` not found).

- [ ] **Step 3: Implement** the partial, the composer prop and wiring, the three `:emoji="true"` and the theme rules, as described above.

- [ ] **Step 4: Run the tests and `npm run build`.** Expected: PASS, build without warnings about the new classes.

- [ ] **Step 5: Check in the browser** (desktop width, logged as an attendant, never clicking send or any conversation action), light and dark theme:

1. The smiley sits after the clip; the panel opens above the field, closes on Esc, on click outside and when another conversation is opened.
2. Search in Portuguese ("coração", "avião") finds emojis; skin tone changes the hands; the library's "Favoritos" row is not there.
3. An emoji goes in at the cursor in the middle of a text, replaces a selection, and several in a row land in order with the cursor after the last; the field grows; nothing is sent.
4. "Recentes" appears after the first pick, newest first, no repetition; reloading the page keeps it; logging in as another user shows another list.
5. Note mode and the notes-only field (a conversation with the AI): the smiley works, the field stays yellow.
6. Opening the bolt closes the emoji panel and the other way round; while recording audio there is no smiley.
7. Review Focus 1: with the panel open, make the thread re-render (send a simulated inbound through the API to that conversation, or wait for a realtime update): the panel stays open and the typed text stays.
8. Review Focus 4 and 5: with the browser offline (DevTools), pick a recent: it goes into the field and no error shows; open the panel for the first time offline in a fresh profile: the field still works and the panel closes; back online, it opens.
9. Network tab: no request to another host; the picker chunk and the data JSON are requested only at the first opening.
10. Below 1024px there is no smiley.

- [ ] **Step 6: Gates and commit**

```bash
git add resources/views/components/chat/emoji-picker.blade.php resources/views/components/chat/composer.blade.php resources/views/livewire/chat/conversation-thread.blade.php resources/css/filament/admin/theme.css tests/Feature/Livewire/Chat/EmojiPickerViewTest.php
git commit -m "feat: emoji panel in the Chat field, with the person's recents"
```

---

### Task 5: docs, fresh review, stop

**Files:**
- Modify: `CLAUDE.md` (a paragraph "Emoji no campo" in "Padrões adotados"; a row in "Estado atual"; test count), `docs/superpowers/specs/2026-11-21-emoji-no-chat-design.md` (the "Estado" note)

- [ ] **Step 1: `CLAUDE.md`**: the pattern paragraph says: the smiley is `x-chat.emoji-picker` behind the composer's `emoji` prop (Chat only, desktop only, never in the Simulator); the library comes from our build through `window.laraEmoji` (`resources/js/chat-emoji.js`), never from a CDN, loaded on first opening; the recents are per person (`users.recent_emojis`, 16, newest first), written only by `RecordEmojiUse`; the library's "Favoritos" row is hidden; the no-double-quote rule covers the partial's `x-data`.
- [ ] **Step 2: Spec "Estado"**: implemented on `feature/emoji-no-chat`, waiting for the owner's go on merge and push.
- [ ] **Step 3: The three gates over the whole branch.**
- [ ] **Step 4: Commit** (`docs: emoji picker in the Chat field implemented`).
- [ ] **Step 5: Fresh review** by a subagent without the implementation context (pass it the absolute rules, the spec, this plan and `git diff dev...HEAD`); fix what is real, with tests, gates and a commit.
- [ ] **Step 6: Stop at the last local commit** and report to the owner: state of the branch, what was checked in the browser and what was not, the deploy line (`git pull`, `php artisan migrate --force`, `npm ci && npm run build`), and ask about merge and push.
