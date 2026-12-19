# Base de Contatos Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Trazer os 12.946 contatos do JetSales para o Lara Atende (comando de importação), enriquecer o contato com e-mail, UF pelo DDD, origem e data de lead, e proteger a lista com lixeira.

**Architecture:** Colunas novas em `contacts` + `SoftDeletes`; a UF é gravada pelo mutator do telefone a partir de `App\Support\BrazilianStates`. A importação separa leitura (`JetSalesSpreadsheet`), interpretação de linha (`JetSalesContactRow`) e gravação (`App\Actions\Contacts\ImportJetSalesContacts`), chamada pelo comando `contacts:import-jetsales`. As regras da lixeira ficam em Actions (`TrashContact`, `OpenConversation`) e em `ReceiveWhatsappMessage`.

**Tech Stack:** Laravel 13, Filament 5, Pest 4, PostgreSQL (Sail), `openspout/openspout` ^4.23 (já instalada pelo Filament; passa a ser exigida no `composer.json`).

**Spec:** `docs/superpowers/specs/2026-11-10-base-de-contatos-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md`: nada de `migrate:fresh`/`refresh`/`rollback`/`db:wipe`/seed fora do banco de teste; só `sail artisan migrate` para frente. Nunca acessar produção. Commits só na `feature/base-de-contatos`; nada de merge ou push sem autorização escrita do dono no turno. Subagentes recebem estas regras no prompt.
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignores), `vendor/bin/pint --dirty --format agent`. Mudou Blade/Tailwind em `app/`? `npm run build`.
- Código em inglês; rótulos, mensagens e docs em português. Commits em inglês (`feat:`/`fix:`/`docs:`) com o trailer `Co-Authored-By` do modelo.
- **Dados reais nunca entram no repositório.** Testes usam planilhas montadas no próprio teste, com nomes, telefones e e-mails inventados.
- Telefone sempre por `PhoneNormalizer`/mutator de `Contact::phone`.
- Mensagens fixas da spec: "Feche a conversa antes de excluir o contato"; "Restaure o contato antes de abrir uma conversa"; "Este telefone é de um contato na lixeira; restaure-o".
- Rótulos de origem: `whatsapp` → "WhatsApp", `manual` → "Manual", `jetsales` → "JetSales", `simulation` → "Simulação".
- Serial de data do Excel é UTC: `45502.52015` → `2024-07-29 12:29` UTC.

## Review Focus

1. **Nome só com símbolos ou emoji** (`~~♡`, `.`, `-✈️`): não é útil (sem letra Unicode); cai no `pushname` ou no telefone formatado. Teste na Task 4.
2. **Nome ou e-mail maiores que a coluna** (nome > 150, e-mail > 255): nome cortado em 150 caracteres; e-mail descartado. Teste na Task 4.
3. **`createdAt` vazio ou não numérico:** a linha entra com `created_at` = agora e o relatório conta "sem data". Teste na Task 4.
4. **Linhas totalmente vazias no fim da planilha** (comum em exportações): ignoradas sem contar como lidas. Teste na Task 4.
5. **Mensagem do WhatsApp chegando para contato importado na lixeira, com nome provisório:** restaura e troca o nome pelo perfil na mesma entrada. Teste na Task 2.

---

### Task 1: Colunas novas, origem, UF e lixeira no model

**Files:**
- Create: `app/Enums/ContactSource.php`, `app/Support/BrazilianStates.php`, `app/Support/ContactBackfill.php`, `database/migrations/2026_11_10_110000_add_base_fields_to_contacts_table.php`
- Modify: `app/Models/Contact.php`, `database/factories/ContactFactory.php`, `app/Actions/Atendimento/ReceiveWhatsappMessage.php:54-57`, `app/Actions/Atendimento/StartSimulation.php:40-44`
- Test: `tests/Feature/Support/BrazilianStatesTest.php`, `tests/Feature/Models/ContactTest.php`, `tests/Feature/Support/ContactBackfillTest.php`, `tests/Feature/Actions/StartSimulationTest.php`, `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`

**Interfaces:**
- Produces:
  - `enum ContactSource: string { Whatsapp = 'whatsapp'; Manual = 'manual'; JetSales = 'jetsales'; Simulation = 'simulation'; public function label(): string }`
  - `BrazilianStates::fromPhone(string $canonical): ?string` (UF de 2 letras; nulo fora do Brasil ou DDD inexistente); `BrazilianStates::all(): array<string, string>` (sigla → nome, as 27 UFs, para o filtro).
  - `Contact`: propriedades `email ?string`, `uf ?string`, `source ContactSource`, `jetsales_id ?int`, `jetsales_data ?array`, `deleted_at`; `use SoftDeletes`; `static findByPhoneWithTrashed(string $canonical): ?Contact` (real, inclusive lixeira); `findByPhone` inalterado; `hasPlaceholderName(): bool` (nome vazio, igual ao `phone` ou a `PhoneNormalizer::format($phone)`).
  - `ContactBackfill::run(): void` — preenche `uf` e `source` de todos os contatos (regra da decisão 16).
  - Factory: estados `jetsales()` e `whatsapp()`; `simulation()` passa a pôr `source = simulation`.

- [ ] **Step 1: Testes que falham**
  - `BrazilianStatesTest`: `fromPhone('+5511987654321')` → `'SP'`; `+5579…` → `'SE'`; `+5561…` → `'DF'`; `+5592…` → `'AM'`; `+5551…` → `'RS'`; `+5520…` (DDD inexistente) → `null`; `+14155550100` → `null`; `count(all())` → 27.
  - `ContactTest`: criar com `+5521998765432` grava `uf = 'RJ'`; trocar o telefone para `+5531998765432` muda para `'MG'`; contato sem `source` explícito fica `Manual`; `delete()` deixa `deleted_at` preenchido e `findByPhone` não acha, `findByPhoneWithTrashed` acha; `hasPlaceholderName()` true para nome `'+55 (11) 98765-4321'` e para `'+5511987654321'` com esse telefone, false para `'Ana'`.
  - `ContactBackfillTest`: com três contatos criados e `uf`/`source` zerados por `DB::table` (setup do teste, banco `testing`): o de `is_simulation = true` vira `simulation`; o que tem mensagem `inbound` com `wamid` vira `whatsapp`; o outro vira `manual`; todos ganham `uf` pelo telefone.
  - `StartSimulationTest`: contato da simulação tem `source = Simulation`.
  - `ReceiveWhatsappMessageTest`: contato novo tem `source = Whatsapp` e `uf = 'SP'` para `5511…`.
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter='BrazilianStates|ContactTest|ContactBackfill|StartSimulation|ReceiveWhatsappMessage'` → FAIL.
- [ ] **Step 3: Implementar**
  - Migration: `email` string(255) nulo; `uf` char(2) nulo, índice; `source` string(20) não nulo default `'manual'`, índice; `jetsales_id` unsignedBigInteger nulo único; `jetsales_data` jsonb nulo; `softDeletes()`. No `up()`, depois do `Schema::table`, chama `ContactBackfill::run()`. `down()` remove as colunas.
  - `BrazilianStates`: mapa dos 67 DDDs — SP 11-19; RJ 21,22,24; ES 27,28; MG 31-35,37,38; PR 41-46; SC 47-49; RS 51,53-55; DF 61; GO 62,64; TO 63; MT 65,66; MS 67; AC 68; RO 69; BA 71,73-75,77; SE 79; PE 81,87; AL 82; PB 83; RN 84; CE 85,88; PI 86,89; PA 91,93,94; AM 92,97; RR 95; AP 96; MA 98,99.
  - `Contact::phone()` passa a `Attribute::set` devolvendo `['phone' => $canonical, 'uf' => BrazilianStates::fromPhone($canonical)]`. `uf` fora do `#[Fillable]`. `$attributes` ganha `'source' => 'manual'`; cast `source` → `ContactSource`, `jetsales_data` → `array`.
  - `ContactBackfill::run()`: sem passar pelo model (sem eventos), por `DB::table`, em lotes por id; `source` pelas três regras na ordem simulação → whatsapp → manual.
  - `ReceiveWhatsappMessage` cria com `'source' => ContactSource::Whatsapp`; `StartSimulation` com `ContactSource::Simulation`.
- [ ] **Step 4:** mesmo filtro → PASS; depois a suíte inteira e `vendor/bin/sail artisan migrate` (para frente, banco local).
- [ ] **Step 5:** portões; `git commit -m "feat: contacts get email, state by area code, source and trash"`.

### Task 2: Entrada do WhatsApp restaura e dá nome; lixeira nas Actions

**Files:**
- Create: `app/Actions/Contacts/TrashContact.php`, `tests/Feature/Actions/TrashContactTest.php`
- Modify: `app/Actions/Atendimento/ReceiveWhatsappMessage.php`, `app/Actions/Atendimento/OpenConversation.php`, `app/Actions/Atendimento/ReopenConversation.php:32`, `app/Models/Conversation.php:153-156`, `app/Rules/CanonicalPhone.php`
- Test: `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`, `tests/Feature/Actions/OpenConversationTest.php`, `tests/Feature/Actions/ReopenConversationTest.php`, `tests/Feature/Filament/ContactResourceTest.php` (CanonicalPhone pelo formulário)

**Interfaces:**
- Consumes: `Contact::findByPhoneWithTrashed`, `hasPlaceholderName()`, `SoftDeletes` (Task 1).
- Produces: `TrashContact::handle(Contact $contact): void` — lança `ConversationActionNotAllowed('Feche a conversa antes de excluir o contato')` se houver conversa aberta; senão `delete()`. Trava a linha do contato (`lockForUpdate`) dentro de `DB::transaction`.

- [ ] **Step 1: Testes que falham**
  - `ReceiveWhatsappMessageTest`:
    - contato com nome provisório + `profileName = 'Bruna Teixeira'` → nome vira `'Bruna Teixeira'`;
    - contato `'Carlos'` + perfil `'Cacá'` → continua `'Carlos'`;
    - contato na lixeira → `deleted_at` nulo, mesma `id`, conversa aberta criada, nenhum contato novo;
    - (Review Focus 5) contato na lixeira com nome provisório → restaurado e renomeado na mesma entrada.
  - `OpenConversationTest`: contato na lixeira → `ConversationActionNotAllowed` com "Restaure o contato antes de abrir uma conversa"; nenhuma conversa criada.
  - `ReopenConversationTest`: conversa fechada de contato na lixeira → mesma exceção (hoje dá `ModelNotFound`).
  - `TrashContactTest`: sem conversa aberta → vai para a lixeira, conversas fechadas continuam no banco e `$conversation->contact` ainda carrega; com conversa aberta → exceção com a mensagem da spec, contato intacto.
  - `ContactResourceTest`: criar contato com telefone de um contato na lixeira → erro no campo `phone` com "Este telefone é de um contato na lixeira; restaure-o".
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter='ReceiveWhatsappMessage|OpenConversation|ReopenConversation|TrashContact|ContactResource'` → FAIL.
- [ ] **Step 3: Implementar**
  - `ReceiveWhatsappMessage`: dentro da transação, `Contact::findByPhoneWithTrashed($phone)`; se na lixeira, `restore()`; se `hasPlaceholderName()` e `profileName` não vazio, grava o nome; senão cria como hoje.
  - `OpenConversation`: após o `lockForUpdate`, carrega com `withTrashed()` e, se `trashed()`, lança a exceção.
  - `ReopenConversation`: `Contact::withTrashed()->findOrFail(...)`.
  - `Conversation::contact()` → `->withTrashed()`.
  - `CanonicalPhone`: usa `findByPhoneWithTrashed`; se o encontrado está na lixeira (e não é o ignorado), a mensagem da lixeira; senão a atual.
- [ ] **Step 4:** mesmo filtro → PASS; suíte inteira.
- [ ] **Step 5:** portões; `git commit -m "feat: trashed contacts are restored by WhatsApp and cannot open conversations"`.

### Task 3: Tela de Contatos

**Files:**
- Modify: `app/Filament/Resources/Contacts/ContactResource.php`, `app/Filament/Resources/Contacts/Tables/ContactsTable.php`, `app/Filament/Resources/Contacts/Schemas/ContactForm.php`, `app/Filament/Resources/Contacts/Pages/EditContact.php`
- Test: `tests/Feature/Filament/ContactResourceTest.php`, `tests/Feature/Filament/ConversationResourceTest.php`

**Interfaces:**
- Consumes: `ContactSource::label()`, `BrazilianStates::all()`, `TrashContact` (Tasks 1 e 2).

- [ ] **Step 1: Testes que falham** (`ContactResourceTest`)
  - colunas `name`, `phone`, `uf`, `email`, `source`, `created_at`, `conversations_count` existem (`assertTableColumnExists`);
  - UF mostra "Exterior" para `+14155550100` e "—" para DDD sem UF (`assertTableColumnFormattedStateSet`);
  - busca `'bruna@exemplo.test'` acha só o contato desse e-mail;
  - filtro UF `['SE']` mostra só sergipanos; filtro UF `['exterior']` mostra só `+1…`; filtro Origem `jetsales`; filtro Criado de/até;
  - ordem padrão: `created_at` desc;
  - sem `DeleteBulkAction` (`assertTableBulkActionDoesNotExist('delete')`);
  - `TrashedFilter` + `RestoreAction`: contato na lixeira aparece com o filtro "só excluídos" e volta com a ação; atendente sem `DeleteRecords` não vê "Restaurar" nem "Excluir";
  - excluir pela edição com conversa aberta → notificação de perigo com "Feche a conversa antes de excluir o contato" e contato intacto; sem conversa aberta → vai para a lixeira;
  - formulário grava `email` válido; recusa `'bom dia'`; edição mostra UF, Origem e Criado em sem deixar editar.
  - `ConversationResourceTest`: o seletor de contato da nova conversa não oferece contato na lixeira; conversa fechada de contato na lixeira abre na visualização.
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter='ContactResource|ConversationResource'` → FAIL.
- [ ] **Step 3: Implementar**
  - `ContactResource::getRecordRouteBindingEloquentQuery()` sem o `SoftDeletingScope` (padrão do Filament para lixeira).
  - Tabela: colunas da spec (`phone` formatado por `PhoneNormalizer::format`; `uf` com estado "Exterior"/"—"; `source` com `label()`; `created_at` `d/m/Y`), `defaultSort('created_at', 'desc')`, busca em nome/telefone/e-mail; filtros `SelectFilter` UF múltiplo (opções de `BrazilianStates::all()` + `'exterior' => 'Exterior'`, que filtra `phone not like '+55%'`), `SelectFilter` origem, filtro de data com Criado de/até, `TrashedFilter`; ações `EditAction`, `RestoreAction`; sem bulk.
  - `EditContact`: `DeleteAction::make()->using(...)` chama `TrashContact` e converte `ConversationActionNotAllowed` em notificação + `Halt`.
  - Formulário: `email` (`email()`, `maxLength(255)`, opcional, salvo minúsculo); `uf`, `source`, `created_at` como `TextEntry`/placeholder só na edição.
- [ ] **Step 4:** mesmo filtro → PASS; suíte inteira; `npm run build`.
- [ ] **Step 5:** portões; `git commit -m "feat: contacts list with state, email, source, filters and trash"`.

### Task 4: Leitura e interpretação da planilha do JetSales

**Files:**
- Create: `app/Support/JetSales/JetSalesSpreadsheet.php`, `app/Support/JetSales/JetSalesContactRow.php`, `tests/Support/JetSalesSpreadsheetFactory.php`
- Modify: `composer.json` (`"openspout/openspout": "^4.23"` em `require`, via `composer require openspout/openspout:^4.23` no host; não deve baixar versão nova)
- Test: `tests/Feature/Support/JetSalesContactRowTest.php`, `tests/Feature/Support/JetSalesSpreadsheetTest.php`

**Interfaces:**
- Produces:
  - `JetSalesSpreadsheet::rows(string $path): \Generator<int, array<string, string|null>>` — linhas como coluna → valor (texto), pelo cabeçalho; ignora linhas totalmente vazias; lança `InvalidArgumentException("Coluna obrigatória ausente na planilha: {nome}")` se faltar `id`, `name`, `number`, `email`, `pushname`, `isGroup` ou `createdAt`. Células numéricas viram texto sem notação científica (`5511987654321`, não `5.51E+12`); `createdAt` como `DateTimeInterface` vira o serial equivalente ou é tratado no `JetSalesContactRow` — escolha do construtor, coberta pelo teste do serial.
  - `JetSalesContactRow::from(array $raw): JetSalesContactRow` com propriedades públicas readonly: `int $jetsalesId`, `?string $phone` (canônico ou nulo), `?string $skipReason` (`'group'` | `'invalid_phone'` | null), `string $name`, `?string $email`, `?CarbonImmutable $createdAt`, `bool $nameIsUseful`, `bool $emailDiscarded`, `array $raw`.
  - `tests/Support/JetSalesSpreadsheetFactory::make(array $rows, ?array $header = null): string` — escreve um `.xlsx` temporário com openspout e devolve o caminho.

- [ ] **Step 1: Testes que falham** (`JetSalesContactRowTest`, com arrays inventados)
  - `number = '551187654321'` (sem 9º dígito) → `phone = '+5511987654321'`; `'14155550100'` → `'+14155550100'`; `'0'` → `skipReason = 'invalid_phone'`; `isGroup = '1'` → `'group'`;
  - nome: `name = 'Ana Lima'` → `'Ana Lima'`; `name = '5511987654321'` (igual ao número) + `pushname = 'Aninha'` → `'Aninha'`; `name = '~~♡'`, `pushname = '~'` → `'+55 (11) 98765-4321'` e `nameIsUseful = false`; nome de 200 letras → 150 caracteres;
  - e-mail: `' Ana@Exemplo.TEST '` → `'ana@exemplo.test'`; `'bom dia'` → null e `emailDiscarded = true`; e-mail de 256 caracteres → null; vazio → null e `emailDiscarded = false`;
  - `createdAt = '45502.52015'` → `2024-07-29 12:29` UTC (minuto); `''` e `'abc'` → null.
  - `JetSalesSpreadsheetTest`: planilha da factory com 2 linhas + 3 linhas vazias no fim → gera 2; número longo volta como `'5511987654321'`; cabeçalho sem `number` → exceção com "Coluna obrigatória ausente na planilha: number".
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter='JetSales'` → FAIL.
- [ ] **Step 3: Implementar** — `phone` por `PhoneNormalizer::key('+'.digits)` quando o número não começa com `55`, e `key(digits)` quando começa (mesma regra da entrada da Meta); "útil" = `preg_match('/\p{L}/u')`, não só dígitos, diferente do número; serial → `CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')->addSeconds((int) round($serial * 86400))`.
- [ ] **Step 4:** mesmo filtro → PASS.
- [ ] **Step 5:** portões; `git commit -m "feat: read and interpret the JetSales contacts export"`.

### Task 5: Importação (Action + comando) e passo a passo do dono

**Files:**
- Create: `app/Actions/Contacts/ImportJetSalesContacts.php`, `app/Support/JetSales/ImportReport.php`, `app/Console/Commands/ImportJetSalesContacts.php` (assinatura `contacts:import-jetsales {file} {--dry-run}`), `docs/importacao-jetsales.md`
- Modify: `docs/superpowers/specs/2026-11-10-base-de-contatos-design.md` (nota "Estado"), `CLAUDE.md` (tabela "Estado atual")
- Test: `tests/Feature/Actions/ImportJetSalesContactsTest.php`, `tests/Feature/Console/ImportJetSalesContactsCommandTest.php`

**Interfaces:**
- Consumes: `JetSalesSpreadsheet::rows`, `JetSalesContactRow::from`, `Contact::findByPhoneWithTrashed`, `hasPlaceholderName()`, `ContactSource::JetSales` (Tasks 1 e 4).
- Produces: `ImportJetSalesContacts::handle(iterable $rows, bool $dryRun = false): ImportReport`. `ImportReport` com contadores públicos `read`, `created`, `enriched`, `alreadyImported`, `trashed`, `withoutDate`, `emailsDiscarded` e `array<string, list<string>> $skipped` (motivo → números).

- [ ] **Step 1: Testes que falham** (`ImportJetSalesContactsTest`, linhas como arrays; dados inventados)
  - linha nova → contato com telefone canônico, nome, e-mail, `created_at` do serial, `source = JetSales`, `jetsales_id`, `jetsales_data` = `[linha]`, `uf`; `report->created = 1`;
  - duas linhas `551187654321` (id 10, 2024) e `5511987654321` (id 20, 2025) → um contato, `jetsales_id = 10`, `jetsales_data` com as duas linhas, data de 2024;
  - grupo e telefone inválido → não gravados; `skipped['group']`/`skipped['invalid_phone']` com os números;
  - contato existente `'Carlos'`, e-mail `'carlos@exemplo.test'`, criado hoje, `source = Whatsapp` + linha com outro nome, outro e-mail, data de 2024 → nome e e-mail mantidos, `created_at` de 2024, `source = JetSales`, `jetsales_id` gravado; `enriched = 1`;
  - contato existente com nome provisório + linha com nome útil → nome trocado;
  - segunda rodada com a mesma linha, depois de editar o nome no Lara Atende → nome editado mantido, `alreadyImported = 1`, nenhum contato novo;
  - segunda rodada com a linha id 10 alterada e uma linha nova id 30 do mesmo telefone → `jetsales_data` tem 10 (atualizada), 20 e 30; nenhuma removida;
  - contato na lixeira → enriquecido e ainda na lixeira; `trashed = 1`;
  - linha sem `createdAt` → `created_at` ≈ agora; `withoutDate = 1`;
  - `dryRun: true` → `Contact::count()` inalterado e relatório com os mesmos números da rodada real;
  - nenhum `Realtime`/evento de broadcast disparado (`Event::fake()` e assert de nada enviado).
  - `ImportJetSalesContactsCommandTest`: com planilha da factory, `artisan('contacts:import-jetsales', ['file' => $path])` sai 0 e mostra "Criados: 2"; `--dry-run` mostra "Modo de teste: nada foi gravado" e não grava; arquivo inexistente → sai 1 com "Arquivo não encontrado"; cabeçalho incompleto → sai 1 com a mensagem da coluna.
- [ ] **Step 2:** `vendor/bin/sail test --compact --filter='ImportJetSalesContacts'` → FAIL.
- [ ] **Step 3: Implementar**
  - Agrupa as linhas por telefone canônico antes de gravar (a colisão do 9º dígito pode estar em linhas distantes); por grupo: procura por `jetsales_id` (qualquer id do grupo, inclusive dentro de `jetsales_data` de contato existente) e depois `findByPhoneWithTrashed`; aplica as regras 8, 9 e 11 da spec. `created_at` gravado explicitamente (`forceFill` + `timestamps` desligados só para esse campo, ou `DB::table`, escolha do construtor desde que o teste da data passe).
  - Grava em lotes de 500 grupos por `DB::transaction`; em `dryRun` faz tudo dentro de uma transação desfeita no fim **ou** sem gravar — escolha do construtor; o teste exige contagens iguais e banco intacto.
  - Comando: valida o arquivo, chama a Action, imprime o relatório em português (uma linha por contador + tabela de pulados) e, no `--dry-run`, "Modo de teste: nada foi gravado".
  - `docs/importacao-jetsales.md`: passo a passo do dono em produção — copiar a planilha para fora do repositório (`scp … /tmp/`), `php artisan migrate --force`, `php artisan contacts:import-jetsales /tmp/contatos-todos-desde-2023.xlsx --dry-run`, conferir com os números esperados (≈12.917 aceitos, 17 grupos, 11 inválidos, 1 colisão, 1.183 e-mails), rodar sem `--dry-run`, apagar o arquivo. Sem dados reais no documento.
  - Spec: nota "Estado" com "implementada em `feature/base-de-contatos`, aguardando merge". `CLAUDE.md`: linha da `feature/base-de-contatos` na tabela.
- [ ] **Step 4:** mesmo filtro → PASS; suíte inteira.
- [ ] **Step 5:** portões; `git commit -m "feat: import JetSales contacts with a dry-run command"`.

### Task 6: Conferência com a planilha real (local) e revisão

- [ ] **Step 1:** `vendor/bin/sail artisan contacts:import-jetsales "<caminho da planilha copiada para storage/app/private/, fora do git>" --dry-run` no banco local; conferir os números com a spec. Nada é gravado; a cópia é apagada depois. (O Sail só enxerga arquivos dentro do projeto; `storage/app/private` está no `.gitignore`.)
- [ ] **Step 2:** revisão fresca de toda a branch (subagente sem o contexto da implementação), corrigir os achados importantes com testes.
- [ ] **Step 3:** parar no último commit local e perguntar ao dono sobre merge e push.
