# Novo contato na "Nova conversa" Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Cadastrar um contato novo dentro da janela "Nova conversa" do Chat e seguir para a conversa.

**Architecture:** O `Select` `contact_id` da ação `startConversation` (`App\Livewire\Chat\ConversationList`) ganha `createOptionForm`/`createOptionUsing`/`createOptionAction`. Os campos vêm de um método comum em `ContactForm`. Nenhuma Action nova, nenhuma migration; a conversa continua nascendo por `StartConversationWithContact`.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Pest.

**Spec:** `docs/superpowers/specs/2026-11-16-novo-contato-na-nova-conversa-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md`: nada de `migrate:fresh`/`db:seed`/SQL de escrita; commits só na `feature/novo-contato-na-nova-conversa`; sem `merge` nem `push`.
- Testes e artisan pelo Sail: `vendor/bin/sail test --compact`. Pint e PHPStan no host.
- Portões antes do commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignores), `vendor/bin/pint --dirty --format agent`.
- Código em inglês; rótulos e mensagens em português. Dados de exemplo inventados.
- Telefone sempre canônico: validar com `App\Rules\CanonicalPhone`; o mutator de `Contact::phone` normaliza.
- Autorização só por policy (`ContactPolicy::create`), nunca por nome de papel.
- Commit em inglês (`feat:`), com o trailer `Co-Authored-By` do modelo em uso.

## Review Focus

- Telefone digitado com máscara ou sem `+55` (`11 98888-0001`): grava `+5511988880001`.
- Telefone de contato na lixeira: erro "Este telefone é de um contato na lixeira; restaure-o", nada restaurado.
- Telefone de contato do simulador: recusado pela mesma regra de unicidade (não vira contato real).
- Chamada direta ao `createOptionUsing` por quem não passa na policy: não cria.
- E-mail vazio grava `null`; e-mail com maiúsculas grava em minúsculas (o `dehydrateStateUsing` do campo precisa valer também no formulário do "+").

---

### Task 1: Campos comuns e cadastro pelo "+" da janela

**Files:**
- Modify: `app/Filament/Resources/Contacts/Schemas/ContactForm.php`
- Modify: `app/Livewire/Chat/ConversationList.php` (`startConversationAction`, linhas ~84-123)
- Test: `tests/Feature/Livewire/Chat/ConversationListTest.php` (junto dos testes de `startConversation`, ~linha 310)

**Interfaces:**
- Produces: `ContactForm::entryFields(?int $ignoreContactId = null): array` — `list<TextInput>` com `name`, `phone`, `email`, exatamente os três campos de hoje (rótulos, `helperText`, `maxLength`, regra `CanonicalPhone`, e-mail em minúsculas). `ContactForm::configure` passa a usar esse método (mantendo o `CanonicalPhone` com o id do registro em edição) seguido dos três `Placeholder`.

- [ ] **Step 1: Escrever os testes (falhando)**

Antes, consultar no `search-docs` do Boost (Filament 5, "testing actions", "createOptionForm") como chamar no teste a ação `createOption` de um campo dentro do modal de uma ação (ação aninhada em componente de schema). Testes, no `describe`/arquivo existente, com `$this->me` já logado como atendente:

```php
it('registers a new contact from the Nova conversa dialog and opens a conversation with it', function () {
    // mount startConversation, call the createOption action of contact_id with:
    // ['name' => 'Rita Exemplo', 'phone' => '11 98888-0001', 'email' => 'Rita@Exemplo.test']
    // then submit startConversation
    $contact = Contact::query()->where('phone', '+5511988880001')->firstOrFail();
    expect($contact->name)->toBe('Rita Exemplo')
        ->and($contact->email)->toBe('rita@exemplo.test')
        ->and($contact->source)->toBe(ContactSource::Manual);
    $conversation = Conversation::query()->where('contact_id', $contact->id)->firstOrFail();
    expect($conversation->assigned_user_id)->toBe($this->me->id);
    // assertDispatched('conversation-selected', conversationId: $conversation->id)
});

it('refuses in the dialog a phone that already belongs to a contact, in the trash or of the simulator', function () {
    // datasets: live contact → 'Já existe um contato com este telefone.';
    // trashed → 'Este telefone é de um contato na lixeira; restaure-o' (still trashed);
    // simulation contact → has form error on phone.
    // In every case Contact::withTrashed()->count() does not change.
});

it('validates name and phone of the new contact in the dialog', function () {
    // name '' and phone '123' → form errors on name and phone; no contact created;
    // email '' with valid data → contact created with email null.
});

it('hides the new contact option from who cannot create contacts', function () {
    // Gate::before is Super Admin only, so deny with: Gate::policy(Contact::class, <anonymous policy with create() false>)
    // or Gate::define override, whichever the suite already uses; assert the createOption action is hidden
    // and that no contact is created when it is called anyway.
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/ConversationListTest.php`
Expected: os quatro testes novos falham (ação `createOption` inexistente); os demais passam.

- [ ] **Step 3: Extrair `ContactForm::entryFields()`**

Mover os três `TextInput` para o método novo, sem mudar comportamento. Em `configure`, o `phone` continua ignorando o registro em edição (a closure `fn (?Contact $record)` de hoje pode ficar dentro de `entryFields`; nesse caso o parâmetro `$ignoreContactId` é desnecessário e some da assinatura — escolher uma forma só e ajustar o bloco Interfaces).

- [ ] **Step 4: Ligar o cadastro no `Select`**

No `Select::make('contact_id')` de `startConversationAction()`:

- `->createOptionForm(ContactForm::entryFields())`
- `->createOptionUsing(fn (array $data): int => ...)`: `Gate::authorize('create', Contact::class)`; `Contact::create` só com `name`, `phone`, `email` (origem pelo padrão do model); devolve o id.
- `->createOptionAction(fn (Action $action) => $action->modalHeading('Novo contato')->modalSubmitActionLabel('Cadastrar')->tooltip('Cadastrar novo contato')->visible(fn (): bool => $this->currentUser()->can('create', Contact::class)))`
- trocar o `modalDescription` para: `'Escolha o contato ou cadastre um novo pelo +. Se ele já tiver uma conversa aberta, ela é aberta; senão, começa uma nova com você.'`

O `getOptionLabelUsing` existente já dá o rótulo do contato recém-criado.

- [ ] **Step 5: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/ConversationListTest.php tests/Feature/Filament/ContactResourceTest.php`
Expected: PASS.

- [ ] **Step 6: Portões**

Run: `vendor/bin/sail test --compact && vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent`
Expected: tudo verde, zero erros.

- [ ] **Step 7: Commit**

```bash
git branch --show-current   # feature/novo-contato-na-nova-conversa
git add app/Filament/Resources/Contacts/Schemas/ContactForm.php app/Livewire/Chat/ConversationList.php tests/Feature/Livewire/Chat/ConversationListTest.php
git commit -m "feat: register a new contact from the Chat's new conversation dialog"
```

### Task 2: Documentação

**Files:**
- Modify: `CLAUDE.md` (linha nova na tabela "Estado atual", contagem da suíte)
- Modify: `docs/superpowers/specs/2026-11-16-novo-contato-na-nova-conversa-design.md` (nota "Estado")

- [ ] **Step 1:** Acrescentar a linha `feature/novo-contato-na-nova-conversa` na tabela (o que faz, spec, "implementada, aguardando merge do dono") e atualizar o número de testes com o total que a suíte imprimiu.
- [ ] **Step 2:** Atualizar a nota "Estado" da spec para "implementada na `feature/novo-contato-na-nova-conversa`, aguardando merge".
- [ ] **Step 3:** Commit `docs: state of the new contact in the new conversation dialog`.
