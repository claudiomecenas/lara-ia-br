# Legado do JetSales — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** importar os atendimentos e as mensagens do backup do JetSales como conversas de legado, invisíveis à operação, visíveis no histórico do contato no Chat e num menu Legado só de leitura.

**Architecture:** conversa de legado é uma `Conversation` com `is_legacy = true`, escondida de toda consulta por um escopo global (`NotLegacy`), no molde do `NotSimulated`. Só o histórico do contato, as contagens de retorno, o menu Legado e a importação pedem o legado de volta. A importação é uma Action chamada por um comando, lê os CSV em fluxo e grava em lotes, sem observers nem tempo real.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Pest 4, Larastan nível 7, PostgreSQL (Sail).

**Spec:** `docs/superpowers/specs/2026-11-10-legado-jetsales-design.md`. Leia a spec inteira antes de qualquer tarefa; este plano não repete as tabelas dela.

## Global Constraints

- Regras absolutas do `CLAUDE.md` valem para todo executor e **devem ser repassadas a subagentes**: nunca `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE/UPDATE/TRUNCATE/DROP` à mão; nunca acessar produção; nunca `git merge` nem `git push`; nunca commitar na `main`; n8n só o workflow `Lara-Atende-Bela`; segredos do `.env` nunca ecoados.
- **A importação real nunca é rodada pelo executor**, nem no banco local: só `--dry-run`. A carga real é do dono.
- Branch `feature/legado-jetsales`, criada a partir da `dev`.
- Tudo que toca o banco roda com `vendor/bin/sail`. Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, sem ignores), `vendor/bin/pint --dirty --format agent`. Mudou Blade ou classe Tailwind: `npm run build`.
- Código em inglês; rótulos, mensagens e docs em português. Commits em inglês (`feat:`, `fix:`, `docs:`) com o trailer `Co-Authored-By` do modelo em uso.
- Dados de teste sempre inventados. Nenhuma linha do backup real entra no repositório.
- Models estritos: ao criar registros lidos na mesma requisição, passe todas as colunas. Datas exibidas passam por `App\Support\LocalTime`.
- Toda mensagem de legado é `kind = text`; nenhuma mídia é baixada.
- A importação não dispara evento de tempo real, som, notificação nem contador.

## Review Focus

1. **Conversa de legado aberta pelo Chat por id** (URL ou evento com o id de uma conversa de legado): não abre como conversa viva, não aceita mensagem nem ação. Teste na tarefa 1.
2. **Atendimento sem nenhuma mensagem**: vira conversa com `last_message_preview` nulo e `closed_at` = `updatedAt`; aparece no histórico e no menu Legado sem quebrar. Testes nas tarefas 4 e 7.
3. **Mensagem cujo `ticketId` não está no `tickets.csv`** (backup cortado): pulada com motivo próprio, sem derrubar a carga. Teste na tarefa 5.
4. **Carga interrompida no meio e rodada de novo**: termina sem duplicar e com a última mensagem de cada conversa correta. Teste na tarefa 5.
5. **Etapa renomeada ou com outra caixa** ("Logistica", "LEGADO ANALISAR") e **usuário ausente**: nome sem diferenciar maiúsculas resolve; ausência para o comando antes de gravar qualquer coisa. Teste na tarefa 4.

---

## Estrutura de arquivos

| arquivo | responsabilidade |
|---|---|
| `database/migrations/2026_11_11_100000_add_legacy_fields_to_conversations_and_messages.php` | colunas da spec |
| `app/Models/Scopes/NotLegacy.php` | escopo global |
| `config/jetsales.php` | mapas de departamento, responsável e assinatura |
| `app/Support/JetSales/LegacyCsv.php` | leitura em fluxo de um CSV do backup |
| `app/Support/JetSales/LegacyMessageText.php` | assinatura, rótulo de mídia e motivo de descarte de uma mensagem |
| `app/Support/JetSales/LegacyImportReport.php` | contadores da importação |
| `app/Actions/Legacy/ImportJetSalesLegacy.php` | a regra da importação |
| `app/Console/Commands/ImportJetSalesLegacy.php` | `legacy:import-jetsales` |
| `app/Filament/Resources/LegacyConversations/` | menu Legado (Resource, `Tables/`, `Pages/`) |
| `app/Livewire/Legacy/LegacyThread.php` + view | mensagens paginadas da conversa de legado |
| `database/migrations/2026_11_11_100100_grant_view_legacy_permission.php` | permissão em produção |

---

### Task 1: Esquema, escopo `NotLegacy` e invisibilidade

**Files:**
- Create: a migration de colunas, `app/Models/Scopes/NotLegacy.php`, `tests/Feature/Models/LegacyConversationTest.php`
- Modify: `app/Models/Conversation.php`, `app/Models/Message.php`, `database/factories/ConversationFactory.php`, `database/factories/MessageFactory.php`

**Interfaces — Produces:**
- Colunas da seção "Modelo de dados" da spec (`conversations.is_legacy`, `jetsales_ticket_id`, `jetsales_status`, `jetsales_data`; `messages.jetsales_id`).
- `Conversation::withLegacy(): Builder<Conversation>` (remove só o `NotLegacy`; o `NotSimulated` continua).
- `Conversation::legacyOnly(): Builder<Conversation>` = `withLegacy()->where('is_legacy', true)`.
- `ConversationFactory::legacy(): static` — `is_legacy = true`, `closed_at` preenchido, `jetsales_ticket_id` único, `jetsales_status = 'closed'`, `closing_reason_id`, `closed_by_user_id` e `summary` nulos.
- `@property` novos em `Conversation` (`bool $is_legacy`, `int|null $jetsales_ticket_id`, `string|null $jetsales_status`, `array<string, mixed>|null $jetsales_data`) e em `Message` (`string|null $jetsales_id`); casts `is_legacy => boolean`, `jetsales_data => array`; `#[Fillable]` atualizado; `$attributes['is_legacy'] = false`.
- `Message::conversation()` ignora também o `NotLegacy`.

- [ ] **Step 1: testes que falham** em `LegacyConversationTest.php`:

```php
it('hides legacy conversations from every default query', function () {
    $legacy = Conversation::factory()->legacy()->create();

    expect(Conversation::query()->whereKey($legacy->id)->exists())->toBeFalse()
        ->and(Conversation::query()->closed()->count())->toBe(0)
        ->and(Conversation::withLegacy()->whereKey($legacy->id)->exists())->toBeTrue()
        ->and(Conversation::legacyOnly()->count())->toBe(1);
});

it('keeps simulations hidden when legacy is asked for', function () {
    Conversation::factory()->simulation()->create();
    expect(Conversation::withLegacy()->count())->toBe(0);
});

it('resolves the legacy conversation of a message', function () {
    $legacy = Conversation::factory()->legacy()->create();
    $message = Message::factory()->for($legacy)->create();
    expect($message->fresh()->conversation->id)->toBe($legacy->id);
});
```

Mais um teste por tela/contador, cada um criando uma conversa de legado e afirmando que ela não aparece: quadro (`Atendimento`), abas Todas e Fechados do `ConversationList`, `PendingCounter::count()`, `AiClosureCounter::count()`, `ConversationResource` (lista), comando `bela:close-silent`. E o do Review Focus 1: `ConversationThread` montado com o id de uma conversa de legado tem `conversation` nulo e `send` não grava mensagem.

- [ ] **Step 2:** rodar `vendor/bin/sail test --compact tests/Feature/Models/LegacyConversationTest.php`; esperado: falha por coluna/método inexistente.
- [ ] **Step 3:** migration, escopo, model, factories. Depois procurar consultas que não passam pelo model (`grep -rn "DB::table\|->toBase()\|selectRaw\|whereRaw" app`) e conferir que nenhuma enxerga legado; corrigir e cobrir com teste a que enxergar.
- [ ] **Step 4:** `vendor/bin/sail artisan migrate` (para frente) e a suíte inteira verde.
- [ ] **Step 5:** portões e commit `feat: legacy conversations hidden from the operation by a global scope`.

### Task 2: Histórico e contagens de retorno com legado

**Files:**
- Modify: `app/Models/Conversation.php` (`previousOf`, `realPreviousOf`, `contactConversations`), `app/Http/Resources/Integrations/ConversationStateResource.php`
- Test: `tests/Feature/Models/LegacyConversationTest.php`, o teste existente da API de estado em `tests/Feature/Api/`, `tests/Feature/Support/` (ContactContext)

**Interfaces — Produces:**
- `Conversation::previousOf($c)`: as conversas anteriores de hoje **mais todo o legado do contato, sem o corte por data**, ordenado por `opened_at desc, id desc`.
- `Conversation::realPreviousOf($simulated)`: inclui o legado do contato real.
- `contactConversations()` inclui legado (o selo "Voltou · N" e `previousConversationsCount()` contam cada atendimento).
- `ConversationStateResource`: `returning` usa a consulta com legado; `previous` e `has_more_previous` usam a mesma consulta com `->where('is_legacy', false)`.

- [ ] **Step 1: testes que falham:**

```php
it('lists every legacy conversation of the contact as previous, even a newer one', function () {
    $contact = Contact::factory()->create();
    $current = Conversation::factory()->for($contact)->create(['opened_at' => now()->subDays(2)]);
    $older = Conversation::factory()->legacy()->for($contact)->create(['opened_at' => now()->subYear()]);
    $newer = Conversation::factory()->legacy()->for($contact)->create(['opened_at' => now()->subDay()]);

    expect(Conversation::previousOf($current)->pluck('id')->all())->toBe([$newer->id, $older->id])
        ->and($current->fresh()->isReturning())->toBeTrue()
        ->and($current->fresh()->previousConversationsCount())->toBe(2);
});
```

Mais: `ContactContext::capture` de um contato só com legado devolve `kind = returning` e `previous_conversations = 1`; a API de estado devolve `conversation.returning = true`, `previous = []` e `has_more_previous = false` para esse contato; com uma conversa fechada do Lara Atende e uma de legado, `previous` tem só a do Lara Atende; simulação de cliente real (`realPreviousOf`) conta o legado do contato real em `contact_context` e não o entrega em `previous`.

- [ ] **Step 2:** rodar os arquivos alterados; esperado: falham porque o legado não entra.
- [ ] **Step 3:** implementar. `previousOf` passa a partir de `withLegacy()` e a condição vira `is_legacy = true OR (corte por data atual)`.
- [ ] **Step 4:** suíte inteira verde (os testes de histórico e de cartão existentes não mudam de resultado).
- [ ] **Step 5:** portões e commit `feat: legacy conversations count as previous conversations of the contact`.

### Task 3: Configuração, leitura do CSV e texto da mensagem

**Files:**
- Create: `config/jetsales.php`, `app/Support/JetSales/LegacyCsv.php`, `app/Support/JetSales/LegacyMessageText.php`, `tests/Feature/Support/LegacyCsvTest.php`, `tests/Feature/Support/LegacyMessageTextTest.php`, `tests/Support/JetSalesBackup.php`

**Interfaces — Produces:**

```php
// config/jetsales.php
return [
    'queues' => [394 => 'SDR', 230 => 'ATENDIMENTO', 403 => 'FOLLOW UP', 405 => 'FOLLOW UP', 404 => 'FOLLOW UP'],
    'other_queues_stage' => 'LOGISTICA',
    'no_queue_stage' => 'Legado Analisar',
    'users' => [342 => 'ingrid@seutransfer.com.br', 874 => 'aliah@seutransfer.com.br', 343 => 'felipe@seutransfer.com.br', 344 => 'felipe@seutransfer.com.br'],
    'signatures' => ['ingrid' => 'ingrid@seutransfer.com.br', 'aliah' => 'aliah@seutransfer.com.br', 'felipe' => 'felipe@seutransfer.com.br', 'claudio' => 'mecenas@seutransfer.com.br'],
    'company_sender' => 'Seu Transfer',
];
```

```php
final class LegacyCsv
{
    public int $malformed = 0;                       // linhas com número errado de colunas, após iterar
    /** @param list<string> $required */
    public function __construct(string $path, array $required) {} // InvalidArgumentException: "Arquivo não encontrado: …" / "Coluna obrigatória ausente em <arquivo>: <coluna>"
    /** @return Generator<int, array<string, string>> coluna => valor */
    public function rows(): Generator {}
}

final readonly class LegacyMessageText
{
    public function __construct(
        public string $body,          // texto final a gravar
        public ?string $signature,    // nome como veio na assinatura ("Cláudio"), ou null
        public ?string $skip,         // 'reaction' | 'revoked' | 'empty' | null
    ) {}
    public static function parse(string $body, bool $fromMe, string $mediaType): self {}
    public static function signatureKey(string $name): string {} // minúsculas, sem acento: "Cláudio" => "claudio"
}
```

- `tests/Support/JetSalesBackup.php`: helper de teste `JetSalesBackup::write(array $tickets, array $messages): string` que grava `tickets.csv` e `messages.csv` (com BOM, `;`, aspas) numa pasta temporária e devolve o caminho; cabeçalhos iguais aos da spec.

Regras de `parse` (spec, decisões minhas 4 a 6 e tabela de `mediaType`):
- Assinatura só com `fromMe = true` e só no começo: `*<nome> - Seu Transfer*` ou `*<nome> da Seu Transfer*`, `:` opcional, espaços e uma quebra de linha depois. `<nome>` é uma palavra. A assinatura sai do `body`.
- Mídia: `body` = rótulo, mais `"\n"` e a legenda quando houver texto. Para `image`, `video`, `application`, `file`, `document`, `ptt`, `audio`, `sticker`, um texto que é só nome de arquivo continua sendo legenda (não tentar adivinhar).
- `skip`: `reaction` → `'reaction'`; `revoke` → `'revoked'`; tipo de texto com corpo vazio depois de tirar a assinatura → `'empty'`.

- [ ] **Step 1: testes que falham.** `LegacyCsvTest`: BOM no cabeçalho; campo entre aspas com `;`, `""` e quebra de linha vem inteiro; linha com colunas a mais ou a menos é pulada e `malformed` conta; arquivo inexistente e coluna faltando lançam com as mensagens acima. `LegacyMessageTextTest`, com dataset:

```php
it('parses the signature', function (string $raw, ?string $signature, string $body) {
    $text = LegacyMessageText::parse($raw, true, 'chat');
    expect($text->signature)->toBe($signature)->and($text->body)->toBe($body)->and($text->skip)->toBeNull();
})->with([
    ["*Ingrid - Seu Transfer*:\nBom dia!", 'Ingrid', 'Bom dia!'],
    ["*Aliah da Seu Transfer*:\nOlá", 'Aliah', 'Olá'],
    ["*Cláudio - Seu Transfer*\nOi", 'Cláudio', 'Oi'],
    ["*Como funciona*\nNosso serviço", null, "*Como funciona*\nNosso serviço"],
    ["Oi\n*Ingrid - Seu Transfer*:\nx", null, "Oi\n*Ingrid - Seu Transfer*:\nx"],
]);
```

Mais: assinatura com `fromMe = false` fica no texto e `signature` nulo; `signatureKey('Cláudio') === 'claudio'`; cada `mediaType` da tabela da spec dá o rótulo certo, com e sem legenda (`image` + "Foto do carro" → `"[Imagem]\nFoto do carro"`); tipo desconhecido → `[Mídia]`; `reaction`, `revoke` e texto vazio dão o `skip` certo; mensagem só com assinatura dá `'empty'`.

- [ ] **Step 2:** rodar os dois arquivos; esperado: classes inexistentes.
- [ ] **Step 3:** implementar. `LegacyCsv` usa `SplFileObject`/`fgetcsv` com separador `;` e aspas `"`, tira o BOM do primeiro campo.
- [ ] **Step 4:** os dois arquivos verdes.
- [ ] **Step 5:** portões e commit `feat: JetSales backup reader and legacy message text rules`.

### Task 4: Importação dos atendimentos

**Files:**
- Create: `app/Actions/Legacy/ImportJetSalesLegacy.php`, `app/Support/JetSales/LegacyImportReport.php`, `tests/Feature/Actions/ImportJetSalesLegacyTest.php`

**Interfaces:**
- Consumes: tarefa 1 (colunas, `withLegacy`), tarefa 3 (`LegacyCsv`, `config('jetsales')`, `JetSalesBackup`).
- Produces:

```php
class ImportJetSalesLegacy
{
    /** @throws InvalidArgumentException arquivo/coluna faltando, etapa ou usuário ausente */
    public function handle(string $directory, bool $dryRun = false): LegacyImportReport {}
}

final class LegacyImportReport
{
    public int $ticketsRead = 0, $ticketsCreated = 0, $ticketsUpdated = 0, $ticketsOnBoard = 0;
    /** @var array<string, int> motivo => quantidade; motivos: 'contact_not_found' */
    public array $ticketsSkipped = [];
    /** @var array<string, int> */ public array $byStage = [];        // nome da etapa => atendimentos aceitos
    /** @var array<string, int> */ public array $byAssignee = [];     // nome do usuário ou 'Sem responsável'
    /** @var array<string, int> */ public array $byStatus = [];       // open | pending | closed
    public int $messagesRead = 0, $messagesCreated = 0, $messagesAlreadyImported = 0;
    /** @var array<string, int> motivos: 'malformed_line','reaction','revoked','empty','ticket_skipped','ticket_not_found','ticket_on_board' */
    public array $messagesSkipped = [];
    /** @var array<string, int> */ public array $byAuthor = [];       // nome do usuário, nome do ex-colaborador, 'Sem assinatura'
}
```

Mensagens de erro (português): `Etapa não encontrada: <nome>` e `Usuário não encontrado: <e-mail>`.

- [ ] **Step 1: testes que falham** (backup montado com `JetSalesBackup::write`; etapas criadas com `Stage::factory()` com os cinco nomes; usuários com os quatro e-mails):
  - cada linha da tabela de departamentos cai na etapa certa: dataset `[394,'SDR'], [230,'ATENDIMENTO'], [403,'FOLLOW UP'], [405,'FOLLOW UP'], [404,'FOLLOW UP'], [228,'LOGISTICA'], [999,'LOGISTICA'], ['', 'Legado Analisar']`;
  - responsável: `342` → Ingrid, `874` → Aliah, `343` e `344` → Felipe, vazio → nulo;
  - campos da conversa conforme a tabela "Como cada conversa de legado é gravada" da spec: `is_legacy`, `jetsales_ticket_id`, `jetsales_status`, `jetsales_data` sem `lastMessage`, `opened_at` e `created_at` = `createdAt` em UTC (`2024-03-05T14:30:00.000Z` → `2024-03-05 14:30:00`), `closed_at` = `closedAt`, `position` 0, `unread_count` 0;
  - contato achado por `contacts.jetsales_id` e por um `id` dentro de `jetsales_data`; contato na lixeira recebe a conversa; contato inexistente → `ticketsSkipped['contact_not_found']`;
  - atendimento `open` vira conversa com `closed_at` preenchido e `jetsales_status = 'open'`;
  - segunda rodada com etapa, responsável e situação mudados atualiza a mesma conversa (`ticketsUpdated`), sem criar outra;
  - conversa com `is_legacy = false` e o mesmo `jetsales_ticket_id` não é tocada (`ticketsOnBoard`);
  - `dryRun = true`: nenhuma conversa gravada e relatório igual ao da rodada real;
  - Review Focus 5: etapas chamadas "Logistica" e "LEGADO ANALISAR" resolvem; sem a etapa ou sem um dos usuários lança a mensagem acima e nada é gravado;
  - `Event::fake()` do broadcast: nenhuma `ConversationChanged` emitida (use o que os testes de tempo real do projeto já usam para afirmar isso).
- [ ] **Step 2:** rodar o arquivo; esperado: classe inexistente.
- [ ] **Step 3:** implementar só a parte dos atendimentos. Índice de contatos montado uma vez em memória (`Contact::withTrashed()` com `jetsales_id` ou `jetsales_data`; chave = cada id do JetSales). Gravar sem eventos de model. `closed_at` sem `closedAt` fica provisório em `updatedAt`; a tarefa 5 o ajusta pela última mensagem.
- [ ] **Step 4:** arquivo verde.
- [ ] **Step 5:** portões e commit `feat: import JetSales tickets as legacy conversations`.

### Task 5: Importação das mensagens

**Files:**
- Modify: `app/Actions/Legacy/ImportJetSalesLegacy.php`, `tests/Feature/Actions/ImportJetSalesLegacyTest.php`

**Interfaces — Consumes:** `LegacyMessageText::parse`, `signatureKey`, `config('jetsales.signatures')`, `config('jetsales.company_sender')`.

Regras fixadas:
- A conversa da mensagem é a do `ticketId`; o `contactId` da mensagem é ignorado.
- `outbound` com assinatura no mapa: `user_id` do usuário e `sender_name` = `users.name`. Assinatura fora do mapa (Vitória, Neto, qualquer outra): `user_id` nulo e `sender_name` = o nome como veio. Sem assinatura: `user_id` nulo e `sender_name` = `Seu Transfer`.
- `inbound`: `user_id` e `sender_name` nulos (como `RecordInboundMessage` grava hoje).
- `meta` = `['jetsales' => ['media_type' => <mediaType>, 'ack' => (int) <ack>]]`; `created_at` e `updated_at` = `createdAt`.
- Entra só `jetsales_id` ainda não gravado; a existente nunca é alterada.
- Depois da carga, para cada conversa de legado que recebeu mensagem nesta rodada: `last_message_at` e `last_message_preview` da mensagem mais recente (o preview segue o mesmo corte que `Conversation::recordActivity` usa), e `closed_at` = data dessa mensagem quando o atendimento não tem `closedAt`.

- [ ] **Step 1: testes que falham:**
  - entrada e saída viram `inbound`/`outbound`, `kind = text`, datas do JetSales, `meta` como acima, `jetsales_id` gravado;
  - autoria: Ingrid com e sem "da", "Cláudio" com acento → usuário `mecenas@seutransfer.com.br`; Vitória → sem usuário, `sender_name = 'Vitória'`; sem assinatura → `Seu Transfer`; `byAuthor` do relatório soma certo;
  - mídia, reação, apagada e vazio: gravadas ou puladas conforme a tarefa 3, com os motivos no relatório;
  - `contactId` da mensagem diferente do atendimento não muda nada;
  - mensagem de atendimento pulado → `ticket_skipped`; Review Focus 3: `ticketId` ausente do `tickets.csv` → `ticket_not_found`; linha quebrada → `malformed_line`;
  - mensagem de conversa já no quadro (`is_legacy = false`) → `ticket_on_board`, nada gravado;
  - última mensagem: `last_message_at`/`last_message_preview` da mais recente; atendimento `open` sem `closedAt` fica com `closed_at` = data da última mensagem; Review Focus 2: atendimento sem mensagem fica com preview nulo e `closed_at` = `updatedAt`;
  - segunda rodada com o mesmo backup: `messagesCreated = 0`, `messagesAlreadyImported` = total; com uma mensagem nova, só ela entra e a última mensagem da conversa é atualizada; mensagem editada no banco não é sobrescrita;
  - Review Focus 4: rodar com um `messages.csv` contendo só a primeira metade e depois com o arquivo inteiro dá o mesmo resultado de uma rodada única (contagem de mensagens e última mensagem de cada conversa);
  - `dryRun`: nenhuma mensagem gravada, mesmos números.
- [ ] **Step 2:** rodar; esperado: falham por não haver mensagens.
- [ ] **Step 3:** implementar. Leitura em fluxo, lotes de 1.000, existência conferida por lote (`whereIn('jetsales_id', …)`), inserção em massa com `meta` já em JSON. Nada de carregar o arquivo inteiro.
- [ ] **Step 4:** arquivo verde.
- [ ] **Step 5:** portões e commit `feat: import JetSales messages into the legacy conversations`.

### Task 6: Comando `legacy:import-jetsales`

**Files:**
- Create: `app/Console/Commands/ImportJetSalesLegacy.php`, `tests/Feature/Console/ImportJetSalesLegacyCommandTest.php`

**Interfaces:** assinatura `legacy:import-jetsales {directory : Pasta do backup do JetSales (tickets.csv e messages.csv)} {--dry-run : Lê, decide e mostra o relatório sem gravar nada}`; descrição `Importa os atendimentos e as mensagens do backup do JetSales como legado`. Segue o molde de `app/Console/Commands/ImportJetSalesContacts.php` (erros, `QueryException`, aviso "Modo de teste: nada foi gravado").

- [ ] **Step 1: testes que falham:** sucesso imprime as seções do relatório (atendimentos lidos/criados/atualizados/já no quadro/pulados por motivo; por etapa; por responsável; por situação; mensagens lidas/novas/já importadas/puladas por motivo; por autor), com números no formato brasileiro e rótulos em português para os motivos; pasta inexistente, arquivo faltando, coluna faltando, etapa e usuário ausentes saem com `FAILURE` e a mensagem; `--dry-run` não grava e avisa.
- [ ] **Step 2:** rodar; esperado: comando inexistente.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** arquivo verde.
- [ ] **Step 5:** portões e commit `feat: legacy:import-jetsales command`.

### Task 7: Legado no histórico do contato (Chat)

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php`, `resources/views/livewire/chat/contact-history.blade.php`
- Test: o teste existente do histórico em `tests/Feature/Livewire/Chat/`

**Interfaces — Produces:**
- `ConversationThread::HISTORY_MESSAGES_PAGE = 50`.
- `previousMessages` devolve, por conversa, só as `N` mensagens mais recentes em ordem cronológica, `N` começando em 50; vale para toda conversa anterior, de legado ou não.
- `loadOlderPrevious(int $conversationId): void` soma 50 ao limite daquela conversa (só para ids que estão em `previousConversations`).
- `previousHasOlder(int $conversationId): bool`.
- `previousConversations` carrega também `stage` e `assignee`.

Na view, conversa com `is_legacy`:
- `x-chat.history-card variant="legacy"`;
- título `d/m/Y H:i → d/m/Y H:i` por `LocalTime`; com `jetsales_status` diferente de `closed`, o fim é `em aberto no JetSales`;
- no `meta`: selo com o nome da etapa e `· <responsável>` quando houver; sem o slot `summary`;
- sem mensagens: texto `Sem mensagens`;
- botão `Carregar mensagens anteriores` (`wire:click="loadOlderPrevious(id)"`) acima das mensagens quando `previousHasOlder`.

- [ ] **Step 1: testes que falham:** contato com uma conversa fechada do Lara Atende e duas de legado → `previousCount` 3, cartões na ordem de abertura, `data-history-variant="legacy"` nas de legado, selo "Legado · JetSales", etapa e responsável visíveis, "Sem resumo" ausente nas de legado; atendimento aberto no JetSales mostra "em aberto no JetSales"; conversa de legado com 120 mensagens mostra as 50 mais recentes e, após `loadOlderPrevious`, 100; `loadOlderPrevious` com id de fora não faz nada; legado sem mensagens mostra "Sem mensagens"; horário exibido em São Paulo.
- [ ] **Step 2:** rodar; esperado: falham (variante `previous`, tudo carregado).
- [ ] **Step 3:** implementar. As 50 mais recentes por conversa numa consulta por conversa expandida (são poucas por vez).
- [ ] **Step 4:** `npm run build`; suíte inteira verde.
- [ ] **Step 5:** portões e commit `feat: JetSales legacy in the contact history of the Chat`.

### Task 8: Permissão `ver_legado` e menu Legado

**Files:**
- Create: `app/Filament/Resources/LegacyConversations/LegacyConversationResource.php`, `…/Tables/LegacyConversationsTable.php`, `…/Pages/ListLegacyConversations.php`, `…/Pages/ViewLegacyConversation.php` (+ view Blade da página), `app/Livewire/Legacy/LegacyThread.php` (+ view), a migration de permissão, `tests/Feature/Filament/LegacyConversationResourceTest.php`
- Modify: `app/Enums/Permission.php`, `app/Enums/UserRole.php`, `app/Support/InitialContent.php`

**Interfaces — Produces:**
- `Permission::ViewLegacy = 'ver_legado'`, rótulo `Consultar o legado do JetSales`; entra nas permissões iniciais de `UserRole::Manager` e `UserRole::Administrator`.
- `InitialContent::installLegacyPermission(): void` — cria a permissão se faltar e a dá aos papéis de sistema Gerente e Administrador; idempotente. Chamada pela migration `grant_view_legacy_permission`, no molde de `2026_11_10_100000_add_receives_ai_handoff_to_stages_table.php` (fora da suíte de testes).
- Resource: model `Conversation`, slug `legado`, rótulos `Legado` / `Legado`, mesmo grupo de navegação de Conversas, logo abaixo dela; `getEloquentQuery()` = `Conversation::legacyOnly()` com `contact`, `stage`, `assignee` e `withCount('messages')`.
- Acesso: `canAccess()`/`canViewAny()`/`canView()` pelo `Permission::ViewLegacy` (o `Gate::before` do Super Admin continua valendo); `canCreate`, `canEdit`, `canDelete`, `canDeleteAny` sempre `false`. Não usar a `ConversationPolicy` para liberar.
- `LegacyThread` (Livewire de classe): recebe `int $conversationId`, consulta com `Conversation::legacyOnly()->findOrFail`, pagina as mensagens em ordem cronológica, 100 por página, abrindo na última; renderiza cada uma com `livewire.chat.message`.

Tela, conforme a spec ("Menu Legado"): colunas Contato, Telefone (formatado), Etapa, Responsável (`—` sem), Situação no JetSales (`open` → Aberto, `pending` → Pendente, `closed` → Fechado), Aberta em, Fechada em, Mensagens; ordem padrão `last_message_at desc`; busca por nome e telefone do contato; filtros de período (dia local por `LocalTime::dayStart`/`dayEnd`, sobre `opened_at`), etapa, responsável e situação; 50 por página; colunas secundárias escondidas abaixo de `lg` como nas outras tabelas. A página de ver mostra contato, telefone, etapa, responsável, situação e datas no topo e o `LegacyThread` abaixo, sem campo de resposta nem ações.

- [ ] **Step 1: testes que falham:** Gerente e Administrador veem o item de menu e a lista; Atendente recebe 403 na lista e na página de ver; a lista traz só legado (uma conversa normal fechada não aparece); busca por nome e por telefone; cada filtro; rótulos de situação; página de ver mostra as mensagens e não tem campo de mensagem; conversa com 250 mensagens abre na última página; não existem rotas de criar/editar; `InitialContent::installLegacyPermission()` dá a permissão aos dois papéis e pode rodar duas vezes; `Permission::ViewLegacy` aparece no CRUD de Papéis.
- [ ] **Step 2:** rodar; esperado: Resource inexistente.
- [ ] **Step 3:** implementar.
- [ ] **Step 4:** `vendor/bin/sail artisan migrate`, `npm run build`, suíte inteira verde.
- [ ] **Step 5:** portões e commit `feat: Legado menu to consult the JetSales legacy`.

### Task 9: Prompt da Bela para o retorno sem conversa anterior

**Files:**
- Modify: `docs/bela/prompt.md`, `docs/bela/workflow.json`
- Test: `tests/Feature/Docs/BelaWorkflowJsonTest.php` (já confere o sincronismo)

- [ ] **Step 1:** em `docs/bela/prompt.md`, na seção "Lead retornando", acrescentar a regra da spec ("Prompt da Bela"): com `kind` `returning` e `previous` vazio, reconhecer a volta com simpatia, **sem citar conversa, trajeto, data ou valor anterior**, e perguntar sobre a viagem de agora; a fala premium segue a versão curta do lead retornando. Acrescentar um exemplo numerado no bloco de exemplos e um caso no roteiro de teste manual.
- [ ] **Step 2:** sincronizar o `workflow.json` com o prompt do jeito que as revisões anteriores fizeram (ver `BelaWorkflowJsonTest` e `bela:publish-workflow`); rodar `vendor/bin/sail test --compact tests/Feature/Docs`; esperado: verde.
- [ ] **Step 3:** portões e commit `docs: Bela prompt for a returning lead without a previous conversation`.
- [ ] **Step 4:** publicar o nó do prompt no n8n com `vendor/bin/sail artisan bela:publish-workflow` (só o workflow `Lara-Atende-Bela`; nunca ecoar as variáveis `N8N_*`). Se a chave local for recusada, parar e entregar o comando ao dono.

### Task 10: Docs, ensaio com o backup real e revisão

**Files:**
- Modify: `docs/importacao-jetsales.md`, `docs/dominio.md` (conceito de legado), `CLAUDE.md` (Estado atual, padrão "legado é `is_legacy`, nunca pelo nome"), a nota "Estado" da spec

- [ ] **Step 1:** `docs/importacao-jetsales.md` ganha a seção das mensagens: copiar a pasta do backup para a VPS fora do repositório, `php artisan migrate --force`, `php artisan legacy:import-jetsales <pasta> --dry-run`, conferir, rodar sem `--dry-run`, apagar a pasta; a mesma receita para o banco local com `vendor/bin/sail`. Comandos escritos para o dono, nunca executados.
- [ ] **Step 2:** ensaio local: `vendor/bin/sail artisan legacy:import-jetsales <pasta do backup real> --dry-run` (a pasta precisa estar visível dentro do contêiner; se não estiver, entregar o comando ao dono). Conferir com a spec: 8.294 atendimentos lidos, os de grupo e de telefone inválido pulados, 5 linhas quebradas, autores na ordem de grandeza de "O backup". Anotar tempo e memória. Divergência é bug: volta à tarefa dona.
- [ ] **Step 3:** revisão fresca do código da branch por um subagente sem o contexto da implementação (repassar as regras absolutas no prompt); corrigir o que for confirmado, com teste.
- [ ] **Step 4:** os três portões, `npm run build`, commit `docs: JetSales legacy import steps and phase state`.
- [ ] **Step 5:** parar no último commit local, relatar e perguntar ao dono sobre merge e push.
