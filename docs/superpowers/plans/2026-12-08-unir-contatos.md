# Unir contatos — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** um contato pode ter mais de um número; a gerência une dois contatos num só; o telefone do cliente é corrigido no LaraTransfer e a sincronização diária respeita a união, nos dois sentidos.

**Architecture:** os números que não são o principal ficam em `contact_phones`; toda mudança passa por Actions de `app/Actions/Contacts/`, que compartilham um núcleo (`App\Support\ContactPhones`). A correção no LaraTransfer é um job depois do commit que chama uma rota nova do LaraTransfer-V2. A sincronização decide a ligação cliente → contato numa passada global antes de gravar.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Pest, PostgreSQL (Lara Atende); Laravel + Filament, MySQL, Sanctum (LaraTransfer-V2).

**Spec:** `docs/superpowers/specs/2026-12-08-unir-contatos-design.md` (leia antes de cada tarefa; os textos de tela e de recusa estão lá e valem ao pé da letra).

## Global Constraints

- **Regras absolutas do `CLAUDE.md` valem nos dois repositórios e devem ser repassadas a todo subagente:** nunca `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed`, nem `DELETE/UPDATE/TRUNCATE/DROP` por tinker ou SQL; só `migrate` para frente e a suíte de testes. Nunca acessar produção. Nunca `git merge`, nunca `git push`. Commits só em `feature/unir-contatos` (Lara Atende) e `feature/lara-atende-client-phone` (LaraTransfer-V2, criada da `dev`); conferir `git branch --show-current` antes de cada commit. Nenhum comando destrutivo de git. n8n intocado.
- Lara Atende: tudo que toca o banco roda com `vendor/bin/sail`. Portões antes de todo commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignores), `vendor/bin/pint --dirty --format agent`.
- LaraTransfer-V2: `vendor/bin/sail test` e `vendor/bin/sail bin pint --dirty` antes do commit.
- Código em inglês; rótulos, mensagens e eventos em português. Commits em inglês (`feat:`, `docs:`), com o trailer `Co-Authored-By` do modelo em uso.
- Dados de exemplo inventados: telefones `+5511988880000`, `+5567991110000`, e-mails `@exemplo.test`. Nenhum dado real.
- Models no estilo do projeto: `#[Fillable]`, `@property` por coluna, models estritos (passar todas as colunas ao criar o que será lido na mesma requisição). Nenhum model em propriedade pública de Livewire. Regra de negócio só em Action.
- Telefone sempre canônico, por `PhoneNormalizer`. Datas mostradas por `LocalTime`.
- Mudou Blade ou classe Tailwind: `npm run build`.
- Dentro de `x-data` nunca aspas duplas.

## Review Focus

1. **Mensagem chegando durante a união.** A entrada trava por `pg_advisory_xact_lock(hashtext(telefone))`; a união pega as travas dos dois telefones em ordem alfabética antes de travar as linhas. Esperado: a mensagem cai no contato unido ou a união enxerga a conversa recém-aberta; nunca conversa órfã nem deadlock. (Teste na Tarefa 7.)
2. **Número principal informado com máscara** (`(67) 99111-0000`). Esperado: normalizado antes de comparar; não recusar como "principal de fora". (Tarefa 7.)
3. **Número novo pertence a contato na lixeira.** `contacts.phone` é único com a lixeira. Esperado: `ChangeContactPhone` recusa com "Este número é de um contato na lixeira. Restaure-o e una os dois contatos."; a sincronização trata como possível duplicado, sem estourar a restrição. (Tarefas 6 e 8.)
4. **Remover um número enquanto a correção no LaraTransfer está pendente.** Sem a linha, a regra 1 da sincronização deixa de proteger a união. Esperado: `RemoveContactPhone` recusa com "Há uma correção pendente no LaraTransfer. Resolva antes de remover o número." (Tarefa 6.)
5. **Job rodando duas vezes ou depois de o contato sumir.** Esperado: contato inexistente ou sem marca de cliente não chama nada; segunda execução não duplica observação nem muda o estado. (Tarefa 5.)

---

## Parte 1 — LaraTransfer-V2

### Task 1: rota `PATCH /api/lara-atende/clients/{client}/phone`

Repositório `~/Projects/LaraTransfer-V2`. Antes: `git checkout dev && git checkout -b feature/lara-atende-client-phone` (não tocar nos arquivos não rastreados que já estão lá).

**Files:**
- Create: `app/Http/Controllers/Api/LaraAtendeClientPhoneController.php`, `app/Http/Requests/UpdateLaraAtendeClientPhoneRequest.php`
- Modify: `routes/api.php` (junto da linha de `/lara-atende/clients`, mesmo middleware)
- Test: `tests/Feature/Api/LaraAtendeClientPhoneApiTest.php`
- Create: `docs/superpowers/logs/2026-12-08-lara-atende-client-phone-api.md`

**Interfaces:**
- Produces: `PATCH /api/lara-atende/clients/{client}/phone`, corpo `{phone_number: string ≤40, notes?: string[] (≤5, cada ≤120)}`. 200 `{data: {id, name, phone_number, note_saved: bool}}`; 409 `{message, conflict: {id, name}}`; 422 `{message: "Telefone inválido."}`; 404; 401.

- [ ] **Step 1: testes que falham** (helper `laClient()` como em `LaraAtendeClientsApiTest.php`):

```php
it('exige token', fn () => $this->patchJson('/api/lara-atende/clients/1/phone', [])->assertUnauthorized());

it('troca o telefone e acrescenta a observação sem apagar a que existe', function () {
    Sanctum::actingAs(User::factory()->create());
    Queue::fake();
    $client = laClient(['phone_number' => '(11) 98888-0000', 'obs' => 'Prefere van']);

    $this->patchJson("/api/lara-atende/clients/{$client->id}/phone", [
        'phone_number' => '+5567991110000',
        'notes' => ['Número antigo: +55 (11) 98888-0000 (Lara Atende, 08/12/2026)'],
    ])->assertOk()->assertJsonPath('data.phone_number', '+5567991110000')->assertJsonPath('data.note_saved', true);

    expect($client->fresh()->obs)->toBe('Prefere van | Número antigo: +55 (11) 98888-0000 (Lara Atende, 08/12/2026)');
    Queue::assertPushed(NotifyCentralClientChanged::class, 1);
});

it('recusa com 409 quando o número é de outro cliente em outra máscara', function () {
    // outro cliente com '(67) 99111-0000'; PATCH com '+5567991110000'
    // ->assertStatus(409)->assertJsonPath('conflict.id', $other->id); telefone do primeiro intocado
});

it('recusa telefone inválido com 422');                      // 'abc' → 422, 'Telefone inválido.'
it('devolve 200 sem regravar quando o número já é o do cliente'); // mesma chave, máscara diferente: phone_number intocado
it('troca o telefone mesmo quando a observação não cabe');   // obs com 250 caracteres → note_saved false, obs intocada, telefone trocado
it('não repete linha que já está na observação');            // duas chamadas iguais → obs com a linha uma vez
it('devolve 404 para cliente inexistente');
it('não devolve CPF, valores nem observação');               // chaves de data: só id, name, phone_number, note_saved
```

- [ ] **Step 2:** `vendor/bin/sail test tests/Feature/Api/LaraAtendeClientPhoneApiTest.php` → falham (rota inexistente).
- [ ] **Step 3: implementar.** `__invoke(UpdateLaraAtendeClientPhoneRequest $request, Client $client, ClientFinder $finder): JsonResponse`. Chave por `PhoneKey::key`; conflito por `$finder->findByPhone()` com id diferente; mesma chave do próprio cliente não toca `phone_number`. Observação: linhas ainda ausentes de `obs`, unidas por ` | `; se o total passar de 255, nenhuma linha entra. Um `update()` só (e nenhum se nada mudou).
- [ ] **Step 4:** os testes passam; suíte inteira verde; pint.
- [ ] **Step 5:** log em `docs/superpowers/logs/` (o que a rota faz, testes, ordem do deploy: este repositório primeiro, sem migration). Commit `feat: Lara Atende can fix a client's phone and append the other number to the notes`. **Parar aqui neste repositório: sem merge, sem push.**

---

## Parte 2 — Lara Atende

Branch `feature/unir-contatos` (já existe, com a spec).

### Task 2: modelo de dados e permissão

**Files:**
- Create: migrations `create_contact_phones_table`, `create_contact_merges_table`, `add_phone_change_fields_to_contacts_table`, `grant_merge_contacts_permission`
- Create: `app/Models/ContactPhone.php`, `app/Models/ContactMerge.php`, `app/Enums/ContactPhoneKind.php`, `app/Enums/LaraTransferPhoneIssue.php`, `database/factories/ContactPhoneFactory.php`
- Modify: `app/Models/Contact.php`, `app/Enums/Permission.php`, `app/Enums/UserRole.php`, `app/Support/InitialContent.php`, `app/Policies/ContactPolicy.php`
- Test: `tests/Feature/Models/ContactPhoneTest.php`, `tests/Feature/Policies/ContactPolicyTest.php` (acrescentar), teste de `InitialContent` existente (acrescentar)

**Interfaces — Produces:**
- `contact_phones`: `contact_id` (FK cascade), `phone` (unique), `kind`, `created_by_user_id` (nullOnDelete), timestamps.
- `contact_merges`: `contact_id` (FK cascade), `absorbed` (json), `primary_phone`, `user_id` (nullOnDelete), timestamps.
- `contacts`: `inbound_cutoff_at`, `laratransfer_phone_pending_at` (timestamps nulos), `laratransfer_phone_issue` (string nula), `laratransfer_phone_conflict_contact_id` (FK nula para `contacts`, nullOnDelete). Casts e `@property` no model; **fora** do `#[Fillable]` (gravadas com `forceFill`, como a marca de cliente).
- `ContactPhoneKind`: `Previous = 'previous'` ("Número antigo"), `Other = 'other'` ("Outro número"); `label(): string`.
- `LaraTransferPhoneIssue`: `Unavailable`, `PhoneTaken`, `ClientMissing`, `NoteNotSaved` (valores em snake_case), `label()` com os textos da spec.
- `ContactPhone`: mutator de `phone` pelo `PhoneNormalizer` (lança `InvalidArgumentException` como o de `Contact`); `contact()`; `static ownerOf(string $canonical, ?int $exceptContactId = null): ?ContactPhone` (linha de **outro** contato real, fora da lixeira, com `contact` carregado).
- `Contact::phones(): HasMany<ContactPhone>` (ordem `created_at desc`); `Contact::hasLaraTransferPhonePending(): bool`.
- `Permission::MergeContacts = 'unir_contatos'`, rótulo "Unir contatos e trocar telefone de cliente"; em `UserRole` para Manager e Administrator; `InitialContent::installMergeContactsPermission()`; migration como a `grant_export_contacts_permission`.
- `ContactPolicy::merge(User $user): bool`.

- [ ] **Step 1: testes que falham**

```php
it('guarda o número canônico e recusa o que não normaliza', function () {
    $row = ContactPhone::factory()->create(['phone' => '(11) 98888-0000']);
    expect($row->phone)->toBe('+5511988880000');
    expect(fn () => ContactPhone::factory()->create(['phone' => 'abc']))->toThrow(InvalidArgumentException::class);
});

it('acha o outro contato que registrou o número, fora simulação e lixeira', function () {
    // linha em A: ownerOf('+5511988880000') devolve a linha; ownerOf(..., exceptContactId: A) devolve null;
    // A na lixeira ou is_simulation → null
});

it('só Gerente, Administrador e Super Admin podem unir', function () {
    expect(loginAsAttendant()->can('merge', Contact::class))->toBeFalse();
    expect(loginAsManager()->can('merge', Contact::class))->toBeTrue();
    expect(loginAsAdministrator()->can('merge', Contact::class))->toBeTrue();
    expect(loginAsSuperAdmin()->can('merge', Contact::class))->toBeTrue();
});

it('instala a permissão unir_contatos nos papéis que já existem'); // no molde do teste da exportar_contatos
```

- [ ] **Step 2:** rodar → falham. **Step 3:** implementar; `vendor/bin/sail artisan migrate`. **Step 4:** portões verdes. **Step 5:** commit `feat: contact phones, merge log and the merge permission`.

### Task 3: envio e janela seguem o número principal

**Files:**
- Modify: `app/Models/Contact.php` (`whatsappRecipient`), `app/Models/Conversation.php` (`inboundOfContact`)
- Test: `tests/Feature/Models/ContactTest.php` e `ConversationTest.php` (ou os arquivos onde essas funções já são testadas; procurar por `whatsappRecipient` e `lastInboundAtOn` em `tests/`)

**Interfaces — Produces:** `whatsappRecipient()`: `wa_id`; senão o primeiro número de `jetsales_data` cujo `PhoneNormalizer::key()` é igual a `phone`; senão os dígitos de `phone`. `inboundOfContact()` ignora mensagens com `created_at` anterior a `contact.inbound_cutoff_at` (vale para `lastInboundAtOn` e `lastInboundAtByNumber`).

- [ ] **Step 1: testes que falham**

```php
it('ignora o número do JetSales que não é o telefone principal', function () {
    $contact = Contact::factory()->create(['phone' => '+5567991110000', 'wa_id' => null,
        'jetsales_data' => [['number' => '5511988880000']]]);
    expect($contact->whatsappRecipient())->toBe('5567991110000');
});

it('continua usando o número do JetSales quando ele é o principal'); // jetsales '551188880000' (sem o 9) e phone '+5511988880000' → devolve '551188880000'

it('não conta para a janela mensagem recebida antes do corte', function () {
    // inbound pelo número N há 2 h; contact.inbound_cutoff_at = há 1 h → lastInboundAtOn(N) null e lastInboundAtByNumber() vazio
    // inbound depois do corte → conta
});
```

- [ ] **Steps 2–5:** falha, implementação, portões, commit `fix: WhatsApp recipient and the 24h window follow the contact's primary phone`.

### Task 4: cliente HTTP `updateClientPhone`

**Files:**
- Create: `app/Services/LaraTransfer/ClientPhoneUpdate.php`
- Modify: `LaraTransferClient.php`, `HttpLaraTransferClient.php`, `UnconfiguredLaraTransferClient.php`, `tests/Support/FakeLaraTransferClient.php`
- Test: `tests/Feature/Services/` (junto do teste atual do `HttpLaraTransferClient`)

**Interfaces — Produces:**

```php
enum ClientPhoneUpdateStatus: string { case Updated = 'updated'; case PhoneTaken = 'phone_taken'; case ClientMissing = 'client_missing'; }

final readonly class ClientPhoneUpdate {
    public function __construct(public ClientPhoneUpdateStatus $status, public bool $noteSaved = true, public ?string $conflictName = null) {}
}

// LaraTransferClient
/** @param list<string> $notes  @throws LaraTransferUnavailable rede, 5xx, 401, resposta inválida, não configurado */
public function updateClientPhone(int $clientId, string $phone, array $notes): ClientPhoneUpdate;
```

(`ClientPhoneUpdateStatus` no mesmo diretório, arquivo próprio.) Fake: `phoneUpdates(): list<array{clientId:int, phone:string, notes:list<string>}>`, `nextPhoneUpdate(ClientPhoneUpdate $result): self`, e o `failing` atual faz lançar `LaraTransferUnavailable`.

- [ ] **Step 1: testes** com `Http::fake`: 200 com `note_saved` true e false → `Updated`; 409 → `PhoneTaken` com `conflictName`; 404 → `ClientMissing`; 500 e timeout → `LaraTransferUnavailable`; o pedido é `PATCH …/lara-atende/clients/7/phone` com `phone_number` e `notes`. Não configurado → lança.
- [ ] **Steps 2–5:** falha, implementação (um método `patch` privado ao lado do `get`), portões, commit `feat: LaraTransfer client can fix a client's phone`.

### Task 5: job `PushContactPhoneToLaraTransfer`

**Files:**
- Create: `app/Jobs/PushContactPhoneToLaraTransfer.php`, `app/Support/LaraTransferPhoneNotes.php`
- Test: `tests/Feature/Jobs/PushContactPhoneToLaraTransferTest.php`

**Interfaces:**
- Consumes: `LaraTransferClient::updateClientPhone`, `Contact::phones()`.
- Produces: `PushContactPhoneToLaraTransfer::__construct(public int $contactId)`, fila `default`, `$tries = 5`, `backoff(): [60, 300, 900, 3600]`; `failed()` grava `Unavailable`. `LaraTransferPhoneNotes::for(Contact $contact): list<string>`: os 5 `contact_phones` mais recentes, cada um `"{rótulo do kind}: {PhoneNormalizer::format($phone) ?? $phone} (Lara Atende, {LocalTime::format($row->created_at, 'd/m/Y')})"`. (Conferir a assinatura real de `LocalTime::format` e usá-la.)
- Estado gravado com `forceFill`: aceito com nota → `pending_at` e `issue` nulos; aceito sem nota → `issue = NoteNotSaved`, `pending_at` mantido; `PhoneTaken`/`ClientMissing` → o motivo, sem nova tentativa; `LaraTransferUnavailable` → relança para a fila tentar de novo.

- [ ] **Step 1: testes** (com `FakeLaraTransferClient` ligado no container):

```php
it('manda o principal e uma linha por outro número, e limpa a pendência', function () {
    $contact = clientContact(['phone' => '+5567991110000', 'laratransfer_client_id' => 7, 'laratransfer_phone_pending_at' => now()]);
    ContactPhone::factory()->for($contact)->create(['phone' => '+5511988880000', 'kind' => ContactPhoneKind::Previous, 'created_at' => '2026-12-08 15:00:00']);

    (new PushContactPhoneToLaraTransfer($contact->id))->handle(app(LaraTransferClient::class));

    expect($fake->phoneUpdates())->toBe([['clientId' => 7, 'phone' => '+5567991110000',
        'notes' => ['Número antigo: +55 (11) 98888-0000 (Lara Atende, 08/12/2026)']]]);
    expect($contact->fresh()->laratransfer_phone_pending_at)->toBeNull();
});

it('grava cada motivo', function (ClientPhoneUpdate $result, LaraTransferPhoneIssue $issue) { /* … */ })->with([
    'número de outro cliente' => [new ClientPhoneUpdate(ClientPhoneUpdateStatus::PhoneTaken), LaraTransferPhoneIssue::PhoneTaken],
    'cliente sumiu' => [new ClientPhoneUpdate(ClientPhoneUpdateStatus::ClientMissing), LaraTransferPhoneIssue::ClientMissing],
    'observação não coube' => [new ClientPhoneUpdate(ClientPhoneUpdateStatus::Updated, noteSaved: false), LaraTransferPhoneIssue::NoteNotSaved],
]);

it('relança quando o LaraTransfer está fora e marca indisponível ao esgotar');   // handle lança; failed() grava Unavailable
it('não chama nada para contato sem marca de cliente, inexistente ou na lixeira'); // Review Focus 5
it('rodar duas vezes manda o mesmo pedido e deixa o mesmo estado');               // Review Focus 5
it('manda no máximo cinco linhas, as mais recentes');
it('usa o número cru quando ele não tem formato brasileiro');                     // '+351912345678'
```

- [ ] **Steps 2–5:** falha, implementação, portões, commit `feat: push the contact's phone to LaraTransfer after commit`.

### Task 6: trocar, acrescentar e remover número

**Files:**
- Create: `app/Support/ContactPhones.php`, `app/Actions/Contacts/ChangeContactPhone.php`, `AddContactPhone.php`, `RemoveContactPhone.php`, `RetryLaraTransferPhonePush.php`
- Test: um arquivo por Action em `tests/Feature/Actions/Contacts/`

**Interfaces — Produces:**

```php
// App\Support\ContactPhones — núcleo sem autorização, chamado dentro da transação de quem usa
public static function changePrimary(Contact $contact, string $newPhone, ContactPhoneKind $oldKind, ?User $actor): void;
//  antigo principal → contact_phones (kind, created_by); se $newPhone está em contact_phones de QUALQUER contato, a linha sai;
//  phone = novo; wa_id = null; inbound_cutoff_at = now(); UF recalculada salvo uf_is_manual;
//  conversa aberta do contato: last_inbound_at = null + evento "Telefone do contato trocado para {formatado}. A janela de 24 h recomeça quando o cliente escrever pelo número novo."
public static function queuePush(Contact $contact): void;
//  só se laratransfer_client_id !== null: forceFill pending_at = now(), issue = null; PushContactPhoneToLaraTransfer::dispatch($id)->afterCommit()

// Actions (todas: DB::transaction, LocksContact, Gate 'merge', telefone normalizado na entrada)
ChangeContactPhone::handle(Contact $contact, string $newPhone, ContactPhoneKind $oldKind, User $actor): void
AddContactPhone::handle(Contact $contact, string $phone, ContactPhoneKind $kind, User $actor): ContactPhone
RemoveContactPhone::handle(ContactPhone $phone, User $actor): void
RetryLaraTransferPhonePush::handle(Contact $contact, User $actor): void   // recusa sem pendência: 'Este contato não tem correção pendente no LaraTransfer.'
```

Recusas (`ContactActionNotAllowed`), além das do `LocksContact`:
- telefone que não normaliza: "Telefone inválido.";
- igual ao principal do próprio contato ou já nos outros números dele: "Este número já está no cadastro.";
- principal de outro contato: "Este número já é de outro contato. Una os dois contatos.";
- principal de contato na lixeira: "Este número é de um contato na lixeira. Restaure-o e una os dois contatos.";
- nos outros números de outro contato (`ContactPhone::ownerOf`): "Este número está registrado no cadastro de {nome}. Una os dois contatos.";
- principal de contato de simulação: "Este número é de uma simulação.";
- `RemoveContactPhone` com pendência aberta: "Há uma correção pendente no LaraTransfer. Resolva antes de remover o número."

`ChangeContactPhone` e `AddContactPhone` chamam `queuePush`; `RemoveContactPhone` não. Todas chamam `notifyScreens`.

- [ ] **Step 1: testes.** Para cada Action: o efeito completo (colunas acima, evento, job despachado para cliente e não despachado para não cliente, `Queue::fake`), cada recusa da lista com o texto exato, e a permissão (atendente → `AuthorizationException`). Review Focus 3 e 4 são dois desses testes.
- [ ] **Steps 2–5:** falha, implementação, portões, commit `feat: change, add and remove a contact's phone numbers`.

### Task 7: `MergeContacts`

**Files:**
- Create: `app/Actions/Contacts/MergeContacts.php`
- Modify: `app/Support/ContactEmails.php` (se precisar de um ajudante para mover linhas), `app/Support/ContactPhones.php`
- Test: `tests/Feature/Actions/Contacts/MergeContactsTest.php`

**Interfaces:**
- Consumes: `ContactPhones::queuePush`, `ContactPhone`, `ContactMerge`, `RecordConversationEvent`, `Realtime::conversationChanged`.
- Produces: `MergeContacts::handle(Contact $a, Contact $b, string $primaryPhone, ContactPhoneKind $otherKind, User $actor): Contact` (devolve quem ficou).

Ordem dentro da transação (a spec, seção "MergeContacts", tem cada regra de campo):

1. normalizar `$primaryPhone`; `pg_advisory_xact_lock(hashtext(?))` para os dois telefones principais em ordem alfabética; travar os dois contatos em ordem de id (`lockContact`), autorizar `merge`;
2. recusas, com os textos da spec; "principal de fora": "Escolha como principal o número de um dos dois contatos.";
3. escolher quem fica; montar a fotografia do absorvido;
4. mover conversas (`Conversation::withLegacy()->where('contact_id', …)->update`), guardando os ids;
5. mover e-mails (regra do repetido), números do absorvido e a linha do número que deixa de ser principal (tirando-a de um terceiro, se houver; anotar em `absorbed.moved_phone_from_contact_id`);
6. preencher perfil, JetSales e aceite; `forceDelete()` do absorvido; **só então** gravar `phone`, `wa_id` e UF em quem fica;
7. janela: regras da spec ("Janela de 24 h", item União);
8. `contact_merges`; evento na conversa aberta; limpar `laratransfer_phone_conflict_contact_id` nos dois sentidos; conferir avisos `other_contact` do par;
9. `queuePush` se quem ficou é cliente; depois do commit, `Realtime::conversationChanged($id)` para cada conversa movida.

- [ ] **Step 1: testes** (um `it` por linha; valores inventados):

```php
it('une no caso do cliente que trocou de número', function () {
    $old = clientContact(['name' => 'Emília Exemplo', 'phone' => '+5511988880000', 'email' => 'emilia@exemplo.test', 'laratransfer_client_id' => 7]);
    $new = Contact::factory()->create(['name' => 'Emília', 'phone' => '+5567991110000', 'wa_id' => '556791110000']);
    // $old: 2 conversas fechadas + 1 legado; $new: 1 aberta com inbound há 10 min; e-mail emilia@exemplo.test em $new com alerta other_contact pendente
    $kept = app(MergeContacts::class)->handle($old, $new, '+5567991110000', ContactPhoneKind::Previous, loginAsManager());

    expect($kept->id)->toBe($old->id)
        ->and($kept->phone)->toBe('+5567991110000')
        ->and($kept->wa_id)->toBe('556791110000')
        ->and($kept->laratransfer_client_id)->toBe(7)
        ->and($kept->phones()->pluck('kind', 'phone')->all())->toBe(['+5511988880000' => ContactPhoneKind::Previous])
        ->and(Conversation::withLegacy()->where('contact_id', $old->id)->count())->toBe(4)
        ->and(Contact::withTrashed()->find($new->id))->toBeNull()
        ->and($kept->emails()->where('email', 'emilia@exemplo.test')->count())->toBe(1)
        ->and(EmailAlertCounter::count())->toBe(0)
        ->and(ContactMerge::where('contact_id', $old->id)->value('primary_phone'))->toBe('+5567991110000');
    Queue::assertPushed(PushContactPhoneToLaraTransfer::class, fn ($job) => $job->contactId === $old->id);
});
```

Demais: quem fica é o mais antigo quando nenhum é cliente e o job não sai; principal = número de quem fica (a conversa aberta do outro lado fica com `last_inbound_at` nulo, evento, e `inbound_cutoff_at` gravado); janela intacta quando a aberta já era do principal; e-mail repetido com uma linha removida e outra ativa → fica ativa; principal de e-mail de quem fica preservado; perfil preenche só vazios; nome de quem fica trocado só se era o telefone; aceite recusado prevalece; `jetsales_data` somado; número do terceiro contato movido; evento "… uniu este contato ao cadastro de …" na aberta; `Realtime` chamado por conversa movida; cada recusa (dois clientes, duas abertas, mesmo contato, lixeira, simulação, principal de fora, atendente); **principal com máscara aceito** (Review Focus 2); **entrada concorrente** (Review Focus 1): com a união feita, `ReceiveWhatsappMessage` do número principal cai na conversa aberta do contato unido e não cria contato; e o teste confere que a união chama `pg_advisory_xact_lock` para os dois telefones em ordem (via `DB::listen`).

- [ ] **Steps 2–5:** falha, implementação, portões, commit `feat: merge two contacts into one`.

### Task 8: sincronização

**Files:**
- Modify: `app/Actions/Contacts/SyncLaraTransferClients.php`, `app/Support/LaraTransferSyncReport.php`, `app/Console/Commands/SyncLaraTransferClients.php`
- Test: `tests/Feature/Actions/Contacts/SyncLaraTransferClientsTest.php` (acrescentar), teste do comando existente

**Interfaces:**
- Consumes: `ContactPhones::changePrimary($contact, $phone, ContactPhoneKind::Previous, null)`.
- Produces: no relatório, `sameContact`, `phoneDiffers`, `phonesChanged`, `phoneChangesWaiting`, `possibleDuplicates`; no comando, as linhas "Mesmo contato", "Telefone diferente no LaraTransfer", "Telefones trocados", "Trocas aguardando conversa fechar", "Possíveis duplicados".

A ligação passa a ser decidida numa passada global, antes de gravar (o `writeChunk` por blocos de 200 continua só para a gravação). Algoritmo, depois do `dedupe`:

```
Passada A — clientes cuja marca já está num contato real (holder), fora da lixeira:
  telefone do cliente == holder.phone          → alvo = holder; limpa pendência e conflito
  telefone ∈ outros números do holder          → alvo = holder (regra 1); phoneDiffers++
  holder com pendência aberta                  → alvo = holder; phoneDiffers++
  outro contato (lixeira incluída) tem o telefone como principal
                                               → alvo = holder; conflito = id do outro se real e fora da lixeira, senão nulo; possibleDuplicates++
  holder com conversa aberta                   → alvo = holder; phoneChangesWaiting++
  senão                                        → changePrimary(holder, telefone, Previous, null); alvo = holder; phonesChanged++
Passada B — os demais clientes (sem holder, ou holder na lixeira: comportamento de hoje):
  contato com o telefone como principal        → alvo (regra 2; simulação pulada como hoje)
  contato real, fora da lixeira, com o telefone nos outros números → alvo (regra 3)
  ninguém                                      → cria (regra 4)
  alvo já tomado por outro cliente nesta rodada → sameContact++, nada é gravado nem criado
```

Marca, e-mail e `unmarkMissing` seguem como hoje sobre o alvo. A troca da passada A não despacha job, não grava nota e não avisa telas.

- [ ] **Step 1: testes**

```php
it('mantém a marca no contato unido enquanto o LaraTransfer está com o número antigo', function () {
    $united = clientContact(['phone' => '+5567991110000', 'laratransfer_client_id' => 7]);
    ContactPhone::factory()->for($united)->create(['phone' => '+5511988880000']);
    $stranger = Contact::factory()->create(['phone' => '+5511988880000']);   // escreveu do número antigo depois
    fakeLaraTransfer()->withClientRows([row(id: 7, phone: '+5511988880000')]);

    $report = app(SyncLaraTransferClients::class)->handle();

    expect($united->fresh()->laratransfer_client_id)->toBe(7)
        ->and($stranger->fresh()->laratransfer_client_id)->toBeNull()
        ->and($report->created)->toBe(0)->and($report->phoneDiffers)->toBe(1);
});

it('troca o número do contato quando o LaraTransfer trocou e ninguém tem o novo', function () {
    // holder +5511988880000 (cliente 7, sem conversa aberta); linha do cliente 7 com +5567991110000
    // → phone novo, contact_phones com o antigo como Previous e created_by nulo, wa_id nulo, created 0, phonesChanged 1; Queue::assertNothingPushed()
});
```

Demais: espera com conversa aberta e troca na rodada seguinte, depois de fechada; número novo é principal de outro contato → marca fica, `laratransfer_phone_conflict_contact_id` gravado, o outro não é marcado, `possibleDuplicates` 1; número novo é de contato **na lixeira** → conflito nulo, nada estoura (Review Focus 3); pendência aberta mantém o número daqui; pendência e conflito limpos quando o telefone bate; regra 3 (sem holder, telefone nos outros números de um contato) marca esse contato; dois clientes no mesmo contato com a regra 1 vencendo → `sameContact` 1; holder na lixeira segue o comportamento antigo; `--dry-run` devolve os mesmos números e não deixa `contact_phones` nem telefone trocado; os testes antigos da suíte continuam verdes sem alteração de expectativa, **exceto** o que cobria "telefone mudou para o de outro contato → a marca muda de contato", que passa a esperar o possível duplicado (citar a mudança no commit).

- [ ] **Steps 2–5:** falha, implementação, portões, commit `feat: client sync honours merged contacts and follows phone changes made at LaraTransfer`.

### Task 9: nota de alerta na entrada

**Files:**
- Modify: `app/Actions/Atendimento/ReceiveWhatsappMessage.php`, `app/Models/Message.php`, `app/Actions/Contacts/HarvestEmailsFromConversation.php`, `app/Http/Resources/Integrations/ConversationStateResource.php`, o ponto do simulador que pula a `email_alert` (procurar `isEmailAlertNote`), `resources/views/livewire/chat/message.blade.php`
- Test: `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`, `HarvestEmailsFromConversationTest.php`, teste da API de estado da conversa

**Interfaces — Produces:** `Message::NOTE_PHONE_ALERT = 'phone_alert'`; `Message::isPhoneAlertNote(): bool`; `Message::isAlertNote(): bool` (e-mail ou telefone), usada onde hoje se pula a `email_alert`; `noteLook()` devolve `'phone_alert'`, desenhada como a `email_alert` com o rótulo "Alerta de telefone".

Texto da nota (kind em minúsculas, telefone do **dono do registro** formatado):

> Este número está registrado como {número antigo|outro número} de {nome} ({telefone principal dele}). Pergunte ao cliente se ele realmente usa os dois números. Se for a mesma pessoa, avise a gerência para unir os contatos.

Gravada dentro da transação da entrada, só quando `$opened` é verdadeiro e `ContactPhone::ownerOf($phone, $contact->id)` devolve linha. Criada como a `email_alert` da varredura (mesmos campos, sem `user_id`), sem passar por `recordActivity`.

Frase acrescentada ao fim da nota de e-mail `other_contact`: "Pergunte ao cliente se ele trocou de número ou usa os dois. Se for a mesma pessoa, avise a gerência para unir os contatos."

- [ ] **Step 1: testes:** nota com o texto exato ao abrir conversa de número registrado em outro contato (contato novo e contato que já existia); nenhuma nota para número comum; segunda mensagem na mesma conversa não repete; registro em contato na lixeira não gera nota; a nota não mexe em `awaiting_reply_since` além do que a mensagem do cliente já faz; a API da Bela não a entrega; a nota de e-mail traz a frase nova.
- [ ] **Steps 2–5:** falha, implementação, `npm run build`, portões, commit `feat: alert note when a message comes from a number registered on another contact`.

### Task 10: painel do cliente e janela de união

**Files:**
- Modify: `app/Livewire/Chat/ContactProfilePanel.php`, `resources/views/livewire/chat/contact-profile-panel.blade.php`, o componente do cabeçalho que acende a bolinha do ícone do painel (procurar `pendingAlert` em `app/Livewire/Chat/` e `resources/views/`)
- Create: `resources/views/livewire/chat/partials/merge-contacts.blade.php`
- Test: `tests/Feature/Livewire/Chat/ContactProfilePanelTest.php` (acrescentar), `ContactProfilePanelViewTest` se existir (regra das aspas)

**Interfaces — Produces (métodos públicos do componente; recebem ids, consultam com `findOrFail`, erros pelo `attempt()` que já existe):**

```php
public ?int $mergeWithId = null;          // contato do outro lado; a janela está aberta quando não é nulo ou quando $mergeChoosing
public bool $mergeChoosing = false;       // passo de escolha (busca, ou mais de um dono do e-mail)
public string $mergeSearch = '';
public string $mergePrimary = '';         // telefone canônico escolhido
public string $mergeKind = 'previous';
public string $newPhone = ''; public string $newPhoneKind = 'other';

public function openMerge(?int $otherContactId = null): void   // nulo → passo de escolha com busca
public function openMergeForEmail(int $emailId): void          // um dono → direto; vários → escolha entre eles
public function mergeCandidates(): array                       // até 8, por nome ou dígitos, principal ou outros números; sem o próprio, simulação e lixeira
public function chooseMerge(int $contactId): void
public function confirmMerge(): void                           // MergeContacts; depois despacha o evento que o painel já usa para recarregar a conversa
public function cancelMerge(): void
public function addPhone(): void; public function removePhone(int $id): void; public function retryLaraTransfer(): void
public function duplicates(): array   // list<array{reason: 'email'|'phone'|'laratransfer', text: string, contact_id: int}>
public function canMerge(): bool
```

Padrão de `$mergePrimary` ao abrir: o principal **deste** contato (o da conversa na tela). Depois da união, o contato da tela pode ter sido o absorvido: `confirmMerge` passa a apontar `contactId` para quem ficou.

Marcação (atributos para os testes): seção `data-other-phones`; avisos `data-duplicate-alert="{reason}"`; botão `data-merge-open`; janela `data-merge-modal`; faixa âmbar `data-laratransfer-pending`. Textos dos avisos e da janela: os da spec ("Telas"). Sem a permissão: nenhum botão, e cada aviso termina em "Avise a gerência para unir os contatos." A janela segue o desenho de texto da spec; a frase "O telefone será corrigido no LaraTransfer." só quando um dos dois é cliente; cada lado mostra nome, telefone, "Cliente · N transfers" ou "Lead", quantas conversas (com legado) e desde quando, e os e-mails ativos. No celular a janela ocupa a tela; os dois cartões empilham abaixo de `lg`.

- [ ] **Step 1: testes (Livewire):** atendente vê os três avisos com a orientação e não vê `data-merge-open`, e chamar `confirmMerge` direto é negado; gerente vê o botão; `openMergeForEmail` com um dono abre direto, com dois abre a escolha; `mergeCandidates` acha por nome, por principal e por outro número, e não devolve o próprio contato, simulação nem lixeira; `confirmMerge` une e o painel passa a mostrar quem ficou; recusa da Action vira notificação; `addPhone`/`removePhone`/`retryLaraTransfer` chamam as Actions; a faixa de pendência mostra o rótulo do motivo; a bolinha do ícone acende nos dois casos novos; nenhum `"` dentro de `x-data` do parcial novo.
- [ ] **Step 2–4:** falha, implementação, `npm run build`, portões.
- [ ] **Step 5: conferir no navegador** (receita em memória "Headless browser check": puppeteer-core + Chrome em contexto anônimo, `http://localhost`): abrir o painel de um contato de exemplo como Gerente e como Atendente, em 1440px e 390px; só olhar e tirar capturas. **Não clicar em "Unir contatos", "Remover" nem "Acrescentar": mudam o banco local.**
- [ ] **Step 6:** commit `feat: other numbers, duplicate warnings and the merge window in the Chat's client panel`.

### Task 11: Contatos, buscas e a Bela

**Files:**
- Modify: `app/Filament/Resources/Contacts/Schemas/ContactForm.php`, `Pages/EditContact.php`, `Tables/ContactsTable.php`, `app/Support/ContactSearch.php`, `app/Livewire/Chat/ConversationList.php`, `app/Support/ContactContext.php`
- Test: testes existentes de cada um (acrescentar), em `tests/Feature/Filament/`, `tests/Feature/Support/`, `tests/Feature/Livewire/Chat/`

**Interfaces — Consumes:** `ChangeContactPhone`, `AddContactPhone`, `RemoveContactPhone`, `RetryLaraTransferPhonePush`, `Contact::phones()`.

- **Formulário:** campo Telefone `disabled` e não desidratado quando o registro é cliente e o usuário não pode `merge` (ajuda: "Cliente do LaraTransfer: a gerência troca o telefone."). Em `EditContact`, quando o telefone mudou e o registro é cliente, a gravação do telefone sai pela `ChangeContactPhone` (kind `Previous`) dentro da mesma transação; contato não cliente continua como hoje. Seção "Outros números" (lista com selo, "Remover" e "Acrescentar número" para quem pode) e a faixa de pendência com "Tentar de novo"; aviso de possível duplicado com o nome do outro contato (sem janela de união aqui: "Abra a conversa do contato para unir.").
- **Tabela:** busca do telefone também por `contact_phones.phone`; filtros "Telefone pendente no LaraTransfer" (`laratransfer_phone_pending_at` não nulo) e "Possível duplicado" (`laratransfer_phone_conflict_contact_id` não nulo, ou alvo de um conflito).
- **`ContactSearch::contacts` e a busca de `ConversationList`** (as duas consultas por telefone): `orWhereHas('phones', …)` com os mesmos dígitos.
- **`ContactContext::capture`:** se a consulta pelo principal não acha cliente (e o LaraTransfer respondeu), tenta cada número de `phones()` até achar; indisponibilidade continua como hoje.

- [ ] **Step 1: testes:** atendente não consegue trocar o telefone de cliente pelo formulário (campo travado e valor forjado ignorado); gerente troca, o antigo vai para os outros números e o job é despachado; contato não cliente troca como antes, sem `contact_phones`; os dois filtros; busca de Contatos, do "Nova conversa" e da lista do Chat pelo outro número; a Bela recebe "cliente" quando só o número antigo existe no LaraTransfer, e uma consulta só quando o principal já resolve.
- [ ] **Steps 2–5:** falha, implementação, `npm run build`, portões, commit `feat: other numbers in Contatos, searches and the Bela's client lookup`.

### Task 12: documentação, revisão e parada

**Files:**
- Modify: `CLAUDE.md` (um parágrafo em "Padrões adotados": números do contato, união, correção no LaraTransfer, regras da sincronização, nota `phone_alert`, permissão; tirar de "Fora de escopo" o que deixou de ser), `docs/estado.md`, `docs/marketing-brevo.md` (se citar a regra antiga da marca seguir o telefone), a nota "Estado" da spec, `docs/ecossistema.md` (o Lara Atende passa a escrever no LaraTransfer: uma rota)
- Test: `tests/Feature/Docs/` (se algum teste de docs confere o `CLAUDE.md`, mantê-lo verde)

- [ ] **Step 1:** escrever a documentação; incluir em `docs/estado.md` o passo a passo do deploy para o dono (LaraTransfer-V2 primeiro, sem migration; Lara Atende com `migrate`; depois `laratransfer:sync-clients --dry-run` e conferir as cinco linhas novas do relatório) e o roteiro do caso da conversa 8747.
- [ ] **Step 2:** os três portões; commit `docs: merging contacts and the LaraTransfer phone fix`.
- [ ] **Step 3:** pedir uma revisão fresca do código dos dois repositórios (subagente sem o contexto da implementação, com as regras absolutas no prompt e a spec como referência); corrigir o que for confirmado, com teste, em commits próprios.
- [ ] **Step 4:** **parar no último commit local dos dois repositórios**, relatar o estado e perguntar ao dono sobre merge e push. Nada de merge, nada de push.
