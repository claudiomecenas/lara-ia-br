# Phases: fase-0-fundacao

Gerado por /plan a partir de PLAN.md — view executável para `./ralph.sh .spec/features/fase-0-fundacao/PHASES.md`.

## Phase 1: Documentação particular removida

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.

- [ ] T01 — Apagar a documentação particular e o histórico de specs e planos
      Arquivos: `docs/estado.md`, `docs/ecossistema.md`, `docs/importacao-jetsales.md`, `docs/virada-jetsales.md`, `docs/pagamento-conta-whatsapp-antiga.md`, `docs/marketing-brevo.md`, `docs/superpowers/plans/*`, `docs/superpowers/specs/*` menos os dois `2026-12-18-produto-saas-*.md`
      Mudança: apagar os arquivos; não tocar nos dois documentos do produto SaaS. Nenhum código ou teste lê esses arquivos.
      Cobre: RF-05
      Acceptance criteria: os seis arquivos não existem; `docs/superpowers/plans/` não tem nenhum arquivo; `ls docs/superpowers/specs` devolve exatamente `2026-12-18-produto-saas-fase-0-descricao.md` e `2026-12-18-produto-saas-roteiro-design.md`; `git diff c0ef930 -- docs/superpowers/specs/2026-12-18-produto-saas-roteiro-design.md` não mostra mudança feita nesta fase.
      Testes: nenhum teste novo — a suíte inteira continua verde.

## Phase 2: Foto do contato fora

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-0-fundacao/openapi.yaml` — contrato da API `integrations` depois da fase (sem `contact_context`)

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Nesta fase as colunas do banco não mudam: a coluna `conversations.contact_context` continua no esquema até a fase 15; só o código deixa de usá-la.

- [ ] T02 — Remover a foto do contato (`ContactContext`) do código e da API
      Arquivos: `app/Support/ContactContext.php` (apagar), `app/Actions/Atendimento/ReceiveWhatsappMessage.php`, `app/Actions/Atendimento/StartSimulation.php`, `app/Http/Controllers/Api/Integrations/ConversationController.php`, `app/Http/Resources/Integrations/ConversationStateResource.php`, `app/Livewire/Chat/ConversationThread.php`, `app/Livewire/Simulator/SimulationThread.php`, `app/Models/Conversation.php`, `resources/views/livewire/chat/thread-header-desktop.blade.php`, `resources/views/livewire/chat/thread-header-mobile.blade.php`; testes `tests/Feature/Support/ContactContextTest.php` (apagar), `tests/Feature/Actions/StartSimulationTest.php`, `tests/Feature/Api/Integrations/{ConversationShowTest,InboundTest,SimulationVisibilityTest}.php`, `tests/Feature/Livewire/Chat/ConversationThreadTest.php`, `tests/Feature/Livewire/Simulator/SimulationThreadTest.php`, `tests/Feature/Models/ConversationAiClosureTest.php`
      Mudança: tirar a captura (`ContactContext::capture`), a releitura no `show`, o atributo `contact_context` do model (PHPDoc, casts, fillable) e a chave `contact_context` da resposta com histórico; `previous` e `has_more_previous` continuam. Nas telas sai a linha "Cliente do LaraTransfer · N transfers" e o que mais lia a foto. A decisão de estado continua nas Actions; o Resource só deixa de serializar o campo.
      Cobre: RF-01, CT-01, RF-18
      Acceptance criteria: `grep -ri "contact_context\|ContactContext" app resources routes tests` devolve 0 linhas; a resposta de `GET /api/integrations/conversations/{conversation}` não tem a chave `contact_context` e traz `previous` e `has_more_previous`; o único arquivo de teste apagado é `ContactContextTest.php`.
      Testes: `tests/Feature/Api/Integrations/ConversationShowTest.php` — resposta sem `contact_context`, com `previous` e `has_more_previous`; `InboundTest.php` — item de `results` com a IA sem a chave.
- [ ] T03 — Tirar `contact_context` do prompt, do fluxo documentado e do teste de documentação
      Arquivos: `docs/bela/prompt.md`, `docs/bela/workflow.json`, `docs/bela/workflow.md`, `tests/Feature/Docs/BelaWorkflowJsonTest.php`
      Mudança: o prompt e o nó "Montar pedido" deixam de ler `contact_context`; o nome do contato vem de `conversation.contact.name` e o "já conversou" de `previous`. O nó do prompt em `workflow.json` continua byte a byte igual ao bloco cercado de `prompt.md`. O teste do nome do contato é ajustado para a nova fonte, não apagado.
      Cobre: RF-01, RF-14, RF-17
      Acceptance criteria: `grep -ri contact_context docs/bela tests/Feature/Docs` devolve 0 linhas; em `docs/bela/prompt.md` há exatamente 1 linha iniciada por `## Conhecimento ensinado pela equipe` e 1 por `## Dados desta conversa`, a primeira antes da segunda; o número de testes (`it(`) de `BelaWorkflowJsonTest.php` não diminui.
      Testes: `tests/Feature/Docs/BelaWorkflowJsonTest.php` — prompt idêntico ao nó; nome do contato lido de `conversation.contact.name`; marcadores uma vez cada.

## Phase 3: Marketing → Público genérico

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Ordem: T04 antes de T05. Os escopos `Contact::client()` e `recurringClient()` continuam existindo até a fase 6; aqui só deixam de ser usados pelo Marketing.

- [ ] T04 — Marketing → Público com quatro filtros e dois números
      Arquivos: `app/Filament/Pages/MarketingAudience.php`, `app/Filament/Pages/Widgets/MarketingAudienceStats.php`, `resources/views/filament/pages/marketing-audience.blade.php`, `tests/Feature/Filament/MarketingAudienceTest.php`
      Mudança: tirar os filtros Cliente, Tipo de cliente e Já viajou e a coluna "Transfers"; ficam `email`, `uf`, `talked` e `source`. O widget fica com "Contatos" e "Contatos com e-mail". O botão de exportar deixa de mandar o recorte de cliente.
      Cobre: UI-03, UI-05
      Acceptance criteria: a tabela da página tem exatamente 4 filtros, com as chaves `email`, `uf`, `talked` e `source`; o widget mostra exatamente 2 números, com os rótulos "Contatos" e "Contatos com e-mail"; `grep -ni "laratransfer\|recurringClient\|transfers" app/Filament/Pages/MarketingAudience.php app/Filament/Pages/Widgets/MarketingAudienceStats.php` devolve 0 linhas.
      Testes: `tests/Feature/Filament/MarketingAudienceTest.php` — chaves dos filtros; rótulos e quantidade dos números; os testes dos filtros que ficam continuam passando.
- [ ] T05 — Exportação de e-mails com seis colunas e nome de arquivo pelo produto
      Arquivos: `app/Support/MarketingEmailExport.php`, `app/Http/Controllers/MarketingEmailExportController.php`, `tests/Feature/Support/MarketingEmailExportTest.php`, `tests/Feature/Http/MarketingEmailExportControllerTest.php`
      Mudança: `HEADER` passa a `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE`; saem `CLIENTE`, `TIPO_CLIENTE`, `TRANSFERS` e os trechos `clientes-`/`nao-clientes-`. Nome do arquivo `emails-<slug>-AAAA-MM-DD.csv`, com `Str::slug(config('app.name'))`. BOM, separador `;`, um endereço por linha, só e-mail ativo, sem quem recusou ofertas, `SMS` só na primeira linha, proteção contra fórmula e filtro da tela ficam iguais.
      Cobre: RF-07, CT-03, RF-10
      Acceptance criteria: a primeira linha do arquivo exportado é `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE` e toda linha tem 6 campos; o arquivo começa com o BOM UTF-8; o nome do arquivo não contém `lara-atende`, `clientes-` nem `nao-clientes-` e muda quando `app.name` muda.
      Testes: `tests/Feature/Support/MarketingEmailExportTest.php` — cabeçalho e 6 campos por linha, regras mantidas; `tests/Feature/Http/MarketingEmailExportControllerTest.php` — nome do arquivo derivado de `app.name`.

## Phase 4: Telas do LaraTransfer fora

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Ordem: T06 antes de T07. Regra de arquitetura: nenhuma regra de negócio em componente Livewire ou página Filament; a tela só deixa de mostrar e de chamar o que saiu. A integração em si (`app/Services/LaraTransfer`, sincronização, job) continua existindo até as fases 5 e 6.

- [ ] T06 — Telas do LaraTransfer fora do painel do cliente no Chat
      Arquivos: `app/Livewire/Chat/ContactProfilePanel.php`, `resources/views/livewire/chat/contact-profile-panel.blade.php`, `resources/views/livewire/chat/partials/merge-contacts.blade.php`, `app/Support/ContactDuplicates.php`, `app/Actions/Contacts/RetryLaraTransferPhonePush.php` (apagar), `tests/Feature/Livewire/Chat/{ContactProfilePanelTest,ContactProfileToggleTest,ConversationThreadReplyTest}.php`, `tests/Feature/Actions/Contacts/RetryLaraTransferPhonePushTest.php` (apagar)
      Mudança: sai a faixa de pendência com "Tentar de novo", o aviso "Possível duplicado" vindo da sincronização e a linha "Cliente · N transfers". `ContactDuplicates` passa a considerar só o aviso de e-mail `other_contact`. A seção "Outros números", a união e os avisos de e-mail continuam.
      Cobre: UI-01, RF-01, UI-05
      Acceptance criteria: `grep -ni laratransfer app/Livewire/Chat/ContactProfilePanel.php app/Support/ContactDuplicates.php resources/views/livewire/chat/contact-profile-panel.blade.php resources/views/livewire/chat/partials/merge-contacts.blade.php` devolve 0 linhas; o painel renderizado mostra "Outros números" e não mostra "Tentar de novo"; `RetryLaraTransferPhonePush.php` não existe; o único teste apagado é `RetryLaraTransferPhonePushTest.php`.
      Testes: `tests/Feature/Livewire/Chat/ContactProfilePanelTest.php` — "Outros números" visível, sem faixa de pendência, aviso `other_contact` ainda acende a bolinha.
- [ ] T07 — Telas do LaraTransfer fora de Contatos
      Arquivos: `app/Filament/Resources/Contacts/Schemas/ContactForm.php`, `app/Filament/Resources/Contacts/Pages/EditContact.php`, `app/Filament/Resources/Contacts/Tables/ContactsTable.php`, `resources/views/filament/resources/contacts/phones.blade.php`, `app/Rules/CanonicalPhone.php`, `tests/Feature/Filament/ContactResourceTest.php`
      Mudança: saem os filtros "Telefone pendente no LaraTransfer" e "Possível duplicado" (o da sincronização), a pendência no formulário e o telefone travado de cliente. O Telefone fica editável para quem pode editar o contato, validado por `CanonicalPhone` (formato e unicidade pelo canônico); some o ramo `unique: false` que só servia ao cliente.
      Cobre: UI-01, RF-01
      Acceptance criteria: `grep -ni laratransfer` nos cinco arquivos de código listados devolve 0 linhas; no formulário de Contatos o campo Telefone não está desabilitado para nenhum contato real quando quem edita tem permissão de editar; a tabela de Contatos não tem filtro de telefone pendente; salvar um telefone que já é de outro contato continua sendo recusado pela validação.
      Testes: `tests/Feature/Filament/ContactResourceTest.php` — Telefone editável sem distinção por marca de cliente; filtros removidos ausentes; recusa de número repetido mantida.

## Phase 5: Telefones e Simulador sem o ERP

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Regra de arquitetura: os números do contato continuam mudando só pelas Actions de `app/Actions/Contacts/` sobre `App\Support\ContactPhones`, com `LocksContact` e autorização por `ContactPolicy::merge`. `SyncLaraTransferClients` e `app/Services/LaraTransfer` ainda existem nesta fase (saem na fase 6): se o teste deles depender do que saiu aqui, ajuste o teste, não o apague.

- [ ] T08 — Simulador e busca de contato sem o LaraTransfer; telefones sem envio ao ERP
      Arquivos: `app/Support/ContactSearch.php`, `app/Livewire/Simulator/StartSimulationForm.php`, `resources/views/livewire/simulator/start-simulation-form.blade.php`, `app/Actions/Atendimento/StartSimulation.php`, `app/Support/ContactPhones.php`, `app/Actions/Contacts/{ChangeContactPhone,AddContactPhone,RemoveContactPhone}.php`, `app/Jobs/PushContactPhoneToLaraTransfer.php` (apagar), `app/Support/LaraTransferPhoneNotes.php` (apagar); testes `tests/Feature/Support/ContactSearchTest.php`, `tests/Feature/Livewire/Simulator/StartSimulationFormTest.php`, `tests/Feature/Actions/StartSimulationTest.php`, `tests/Feature/Actions/Contacts/{ChangeContactPhoneTest,AddContactPhoneTest,RemoveContactPhoneTest}.php`, `tests/Feature/Models/ContactPhoneTest.php`, `tests/Feature/Jobs/PushContactPhoneToLaraTransferTest.php` (apagar)
      Mudança: `ContactSearch` busca só nos contatos reais (principal e outros números). O formulário do Simulador perde o aviso de LaraTransfer fora do ar. `ContactPhones::queuePush` e o job saem; `changePrimary` e `ensureAvailable` ficam como estão. `RemoveContactPhone` perde a recusa por pendência aberta.
      Cobre: RF-01, RF-18
      Acceptance criteria: `grep -ni laratransfer` nos oito arquivos de código que ficam devolve 0 linhas; `app/Jobs/PushContactPhoneToLaraTransfer.php` e `app/Support/LaraTransferPhoneNotes.php` não existem; as mensagens de recusa de `ensureAvailable` ("Este número já é de outro contato. Una os dois contatos.", "Este número já está no cadastro.") continuam iguais; o único teste apagado é `PushContactPhoneToLaraTransferTest.php`.
      Testes: `ChangeContactPhoneTest.php`, `AddContactPhoneTest.php`, `RemoveContactPhoneTest.php` — efeito, evento e cada recusa que continua; `ContactSearchTest.php` — acha pelo principal e pelos outros números.

## Phase 6: Integração LaraTransfer fora e união pelo menor id

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Regra de arquitetura: a regra de quem fica na união muda só em `App\Actions\Contacts\MergeContacts`, nunca em tela. Integração externa sai inteira (interface, implementações, ligação no `AppServiceProvider`, fake de `tests/Support/`). As colunas `laratransfer_*` continuam no esquema até a fase 15; as migrations não mudam aqui.

- [ ] T09 — Remover a integração LaraTransfer e unir contatos pelo menor id
      Arquivos: `app/Services/LaraTransfer/` (apagar), `app/Actions/Contacts/SyncLaraTransferClients.php`, `app/Console/Commands/SyncLaraTransferClients.php`, `app/Support/LaraTransferSyncReport.php`, `app/Enums/LaraTransferClientType.php`, `app/Enums/LaraTransferPhoneIssue.php` (apagar os cinco), `app/Actions/Contacts/MergeContacts.php`, `app/Models/Contact.php`, `app/Enums/ContactSource.php`, `app/Enums/ContactEmailSource.php`, `app/Support/ContactEmails.php`, `app/Support/BrazilianStates.php`, `app/Providers/AppServiceProvider.php`, `config/services.php`, `routes/console.php`, `.env.example`, `database/factories/ContactFactory.php`, `tests/Pest.php`, `tests/Support/FakeLaraTransferClient.php` (apagar); testes apagados `tests/Feature/Actions/Contacts/SyncLaraTransferClientsTest.php`, `tests/Feature/Console/SyncLaraTransferClientsCommandTest.php`, `tests/Feature/Services/LaraTransferClientTest.php`, `tests/Feature/Models/ContactLaraTransferScopesTest.php`, `tests/Unit/LaraTransferClientTypeTest.php`; ajustados `tests/Feature/Actions/Contacts/MergeContactsTest.php` e os demais de `tests/` que citem o termo
      Mudança: apagar a integração inteira, a ligação no `AppServiceProvider`, o bloco `services.laratransfer`, as variáveis `LARATRANSFER_*`, o agendamento `laratransfer:sync-clients`, os escopos `client`, `notClient`, `traveled`, `recurringClient`, `notTraveled`, `hasLaraTransferPhonePending`, as colunas `laratransfer_*` do PHPDoc e dos casts, a origem `laratransfer`, o estado `laraTransferClient` da factory e o helper `clientContact()`. Em `MergeContacts`: fica sempre o contato de menor id, a recusa "Os dois contatos são clientes no LaraTransfer…" sai, e saem as gravações de `laratransfer_*`; as demais recusas, `contact_merges`, a ordem das travas, `phone_alert` e o corte da janela ficam.
      Cobre: RF-01, RF-06, CT-02, RF-17
      Acceptance criteria: `grep -ri laratransfer app routes resources tests .env.example config/services.php` devolve 0 linhas; `routes/console.php` não agenda comando com o prefixo `laratransfer:`; a união de dois contatos válidos de ids `a` < `b` deixa `a`, apaga `b` e grava 1 linha em `contact_merges`, nas duas ordens de argumento; as recusas "mesmo contato", "as duas com conversa aberta", lixeira, simulação e "principal que não é de nenhum dos dois" continuam lançando `ContactActionNotAllowed` com as mesmas mensagens do commit `c0ef930`; os testes apagados são exatamente os cinco listados.
      Testes: `tests/Feature/Actions/Contacts/MergeContactsTest.php` — menor id fica nas duas ordens; cada recusa mantida; evento e `contact_merges`.

## Phase 7: Legado fora

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Ordem: T10 antes de T11. Regra de arquitetura: autorização só em policy por `App\Enums\Permission`; a permissão sai do enum, de `UserRole::permissions` e do conteúdo inicial. As colunas `is_legacy`, `jetsales_*` e `legacy_kept_reason` continuam no esquema até a fase 15; a única migration apagada aqui é a que chama o método removido (o PHPStan analisa `database/`).

- [ ] T10 — Remover a importação e a promoção do legado, o menu Legado e a permissão
      Arquivos: apagar `app/Console/Commands/{ImportJetSalesLegacy,PromoteLegacyConversations}.php`, `app/Actions/Legacy/`, `app/Support/JetSales/{LegacyCsv,LegacyImportReport,LegacyMessageText,LegacyPromotionReport}.php`, `app/Filament/Resources/LegacyConversations/`, `app/Livewire/Legacy/`, `resources/views/livewire/legacy/`, `database/migrations/2026_11_11_100100_grant_view_legacy_permission.php`; alterar `app/Enums/Permission.php`, `app/Enums/UserRole.php`, `app/Support/InitialContent.php`; testes apagados `tests/Feature/Actions/{ImportJetSalesLegacyTest,PromoteLegacyConversationsTest}.php`, `tests/Feature/Console/{ImportJetSalesLegacyCommandTest,PromoteLegacyConversationsCommandTest}.php`, `tests/Feature/Filament/LegacyConversationResourceTest.php`, `tests/Feature/Support/{LegacyCsvTest,LegacyMessageTextTest}.php`, `tests/Support/JetSalesBackup.php`; ajustados `tests/Feature/Models/RoleTest.php`, `tests/Feature/Enums/UserRoleTest.php`, `tests/Feature/Filament/AdminPanelLayoutTest.php`
      Mudança: saem os comandos `legacy:import-jetsales` e `legacy:promote-open`, as Actions, o Resource com o menu "Legado" e o endereço `legado`, o componente `LegacyThread`, o caso `Permission::ViewLegacy` (`ver_legado`), a concessão em `UserRole::permissions` e `InitialContent::installLegacyPermission`.
      Cobre: RF-02, UI-02, RF-17
      Acceptance criteria: os diretórios `app/Actions/Legacy`, `app/Filament/Resources/LegacyConversations`, `app/Livewire/Legacy` e `resources/views/livewire/legacy` não existem; `grep -rn "ver_legado\|ViewLegacy" app database tests` devolve 0 linhas; `GET /admin/legado` com usuário logado responde 404; o menu lateral não tem o item "Legado"; os testes apagados são exatamente os sete arquivos `*Test.php` listados mais o apoio `JetSalesBackup.php`.
      Testes: `tests/Feature/Filament/AdminPanelLayoutTest.php` — `/admin/legado` responde 404 e o menu não tem "Legado"; `UserRoleTest.php` e `RoleTest.php` — permissões iniciais sem `ver_legado`.
- [ ] T11 — Remover `is_legacy` e o escopo `NotLegacy` do domínio
      Arquivos: `app/Models/Scopes/NotLegacy.php` (apagar), `app/Models/{Conversation,Message,Stage,WhatsappNumber}.php`, `app/Actions/Atendimento/{AddConversationNote,RecordInboundMessage}.php`, `app/Actions/Contacts/{HarvestEmailsFromConversation,MergeContacts}.php`, `app/Console/Commands/HarvestContactEmails.php`, `app/Jobs/DeliverWhatsappMessage.php`, `app/Http/Resources/Integrations/ConversationStateResource.php`, `app/Support/{AwaitingReplyBackfill,WhatsappBackfill}.php`, `app/Filament/Resources/Contacts/Widgets/ContactStats.php`, `app/Livewire/Chat/{ContactProfilePanel,ConversationList,ConversationThread}.php`, `resources/views/components/chat/history-card.blade.php`, `resources/views/livewire/chat/{contact-history,reply-quote}.blade.php`, `database/factories/ConversationFactory.php`; testes `tests/Feature/Models/LegacyConversationTest.php` (apagar) e ajustados `tests/Feature/Livewire/Chat/ContactHistoryTest.php`, `tests/Feature/View/HistoryCardTest.php`, `tests/Feature/Filament/ConversationWithoutStageTest.php`, `tests/Feature/Models/{WhatsappSendingModelsTest,AwaitingReplyTest}.php`, `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`, `tests/Feature/Api/Integrations/{ConversationShowTest,SimulationVisibilityTest}.php` e os demais que citem `legacy`
      Mudança: sai o escopo global, `withLegacy()`, `legacyOnly()`, `is_legacy`, `jetsales_ticket_id`, `jetsales_status`, `legacy_kept_reason`, `messages.jetsales_id` e o estado `legacy` da factory. `contactConversations`, `previousOf` e `realPreviousOf` perdem só o `withoutGlobalScope(NotLegacy::class)`; `NotSimulated` fica. No Resource da API saem o filtro `is_legacy`, o `whereNull('jetsales_id')` e a parte "veio do JetSales" de `returning`. O cartão do histórico perde a variante `legacy`.
      Cobre: RF-02, UI-02, RF-18, RF-17
      Acceptance criteria: `grep -ri "legacy" app resources routes tests database/factories` devolve 0 linhas; `app/Models/Scopes/NotLegacy.php` não existe e `NotSimulated.php` existe; o histórico do contato no Chat lista as conversas fechadas anteriores e nenhum cartão tem `data-history-variant="legacy"`; na API, `conversation.returning` é verdadeiro só quando o contato tem conversa anterior; o único arquivo de teste apagado nesta tarefa é `LegacyConversationTest.php`.
      Testes: `tests/Feature/Livewire/Chat/ContactHistoryTest.php` e `tests/Feature/View/HistoryCardTest.php` — fechadas anteriores listadas, sem variante de legado; `tests/Feature/Api/Integrations/ConversationShowTest.php` — `returning` pela conversa anterior.

## Phase 8: JetSales fora

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- As colunas `contacts.jetsales_id` e `jetsales_data` continuam no esquema até a fase 15. Não mexer em `composer.json` nem instalar ou remover pacote. `ContactBackfill`, `ContactEmailBackfill` e os testes deles ficam (só perdem as referências ao JetSales).

- [ ] T12 — Remover a importação de contatos do JetSales e os dados dele no contato
      Arquivos: apagar `app/Console/Commands/ImportJetSalesContacts.php`, `app/Actions/Contacts/ImportJetSalesContacts.php`, `app/Support/JetSales/` (o que restou), `config/jetsales.php`; alterar `app/Models/Contact.php`, `app/Enums/{ContactSource,ContactEmailSource}.php`, `app/Actions/Contacts/MergeContacts.php`, `app/Support/{ContactEmails,ContactEmailBackfill,ContactBackfill}.php`, `database/factories/ContactFactory.php`; testes apagados `tests/Feature/Actions/ImportJetSalesContactsTest.php`, `tests/Feature/Console/ImportJetSalesContactsCommandTest.php`, `tests/Feature/Support/{JetSalesContactRowTest,JetSalesSpreadsheetTest}.php`, `tests/Support/JetSalesSpreadsheetFactory.php`; ajustados `tests/Feature/Models/ContactTest.php`, `tests/Feature/Actions/Contacts/MergeContactsTest.php`, `tests/Feature/Support/{ContactEmailsTest,ContactEmailBackfillTest,ContactBackfillTest}.php`, `tests/Feature/Actions/StartConversationWithContactTest.php`, `tests/Feature/Filament/MarketingAudienceTest.php` e os demais que citem `jetsales`
      Mudança: saem o comando `contacts:import-jetsales`, a Action, o diretório `app/Support/JetSales`, `config/jetsales.php`, `jetsales_id` e `jetsales_data` do model `Contact`, a origem `jetsales` (ficam `whatsapp`, `manual`, `simulation` em `ContactSource` e `manual`, `conversation` em `ContactEmailSource`), o estado `jetsales` da factory e a soma de `jetsales_data` na união. `Contact::whatsappRecipient()` devolve o `wa_id` quando preenchido e, senão, os dígitos de `contacts.phone`.
      Cobre: RF-02, RF-12, UI-03, RF-17
      Acceptance criteria: `grep -riE "jetsales|legacy" app config routes resources tests database/factories database/seeders` devolve 0 linhas; `app/Support/JetSales` e `config/jetsales.php` não existem; para um contato com `wa_id` nulo, `whatsappRecipient()` devolve os dígitos de `phone`, e com `wa_id` preenchido devolve o `wa_id`; o filtro Origem de Marketing → Público não oferece `JetSales` nem `LaraTransfer`; os testes apagados são exatamente os quatro `*Test.php` listados mais o apoio `JetSalesSpreadsheetFactory.php`.
      Testes: `tests/Feature/Models/ContactTest.php` — os dois casos de `whatsappRecipient()`; `tests/Feature/Filament/MarketingAudienceTest.php` — opções do filtro Origem.

## Phase 9: Conteúdo inicial sem usuários e seeder de exemplo

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Ordem: T13 antes de T14. O seeder é provado só pela suíte (o teste roda o seeder no banco `testing`); nunca rodar `db:seed` no banco local.

- [ ] T13 — Conteúdo inicial sem usuários
      Arquivos: `app/Support/InitialContent.php`, `tests/Feature/Support/InitialContentTest.php`
      Mudança: saem `USERS`, `DEFAULT_PASSWORD` e `installUsers()`; `install()` instala só permissões, papéis de sistema, etapas e motivos. O docblock da classe deixa de falar nos usuários do time.
      Cobre: RF-03, RF-04, RF-19
      Acceptance criteria: depois de `InitialContent::install()` num banco recém-migrado, `users` tem 0 linhas e existem as etapas, os motivos de fechamento, as permissões de `App\Enums\Permission` e os papéis de `App\Enums\UserRole`; `grep -n "seutransfer\|penseon\|installUsers" app/Support/InitialContent.php` devolve 0 linhas.
      Testes: `tests/Feature/Support/InitialContentTest.php` — 0 usuários e conteúdo de sistema presente; `install()` duas vezes não duplica.
- [ ] T14 — Seeder local cria o administrador e os atendentes de exemplo, com roteiros neutros
      Arquivos: `database/seeders/DemoSeeder.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/Seeders/DemoSeederTest.php`
      Mudança: o `DemoSeeder` deixa de procurar usuários por e-mail e cria, de forma idempotente, `admin@example.com` (Super Admin, senha `password`) e 2 ou 3 atendentes com nomes inventados e e-mails em `example.com` (papel Atendente); as conversas de exemplo com responsável ficam distribuídas entre pelo menos 2 deles. Os roteiros passam a um negócio fictício neutro e não escrevem o nome da IA (usam `config('services.n8n.ai_name')`). Fora de `local` o `DatabaseSeeder` não chama nada.
      Cobre: RF-13, RF-04, RF-19
      Acceptance criteria: com `APP_ENV=local`, o seeder deixa 1 usuário `admin@example.com` com o papel Super Admin e de 2 a 3 usuários com o papel Atendente, todos com e-mail em `example.com`; com outro ambiente, 0 usuários; as conversas com responsável estão em pelo menos 2 usuários; o administrador de exemplo recebe HTTP 200 na entrada do painel (seguindo o redirecionamento, se houver), em Atendimento, no Chat e em `/admin/marketing/publico`; rodar o seeder duas vezes não duplica; `grep -niwE "seutransfer|penseon|transfers|um transfer|o transfer|de transfer" database/seeders/DemoSeeder.php` devolve 0 linhas; os 12 testes do arquivo continuam existindo (o primeiro reescrito para a nova regra).
      Testes: `tests/Feature/Seeders/DemoSeederTest.php` — usuários e papéis em `local`; 0 usuários fora de `local`; distribuição das conversas; quatro respostas 200 do administrador; idempotência.

## Phase 10: Textos e dados da empresa

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Não renomear nada da operação de transferir conversa: "transferir", "transferência", `TransferConversation`, `ConversationTransferTest`, `meta.note = transfer` ficam. O que sai é "transfer" como serviço de transporte e o verbo inglês "transfers" em comentário ou nome de teste (o `grep -w transfers` o pega). Os documentos de `docs/` ficam para as fases 13, 16 e 17.

- [ ] T15 — Textos e dados da empresa fora do código, da configuração e das views
      Arquivos: `app/Services/Ai/ClaudeConversationSummarizer.php`, `config/marketing.php`, `app/Filament/Resources/WhatsappTemplates/Schemas/WhatsappTemplateForm.php`, `app/Actions/Atendimento/SendAgentMessage.php`, `resources/views/filament/pages/atendimento/team-board.blade.php`, e todo arquivo de `app`, `config`, `database/migrations`, `resources` e `routes` que o `grep` de RF-04 acuse; testes `tests/Feature/Filament/WhatsappTemplateResourceTest.php`, `tests/Feature/Support/EmailExtractorTest.php`, `tests/Feature/Actions/SuggestConversationSummaryTest.php`
      Mudança: o prompt do resumo fala de "uma empresa" e cita a IA pelo nome da configuração; o padrão de `MARKETING_IGNORED_EMAIL_DOMAINS` fica só com domínio inventado (`example.com`); o texto de ajuda dos modelos perde a regra do prefixo e o número de exemplo, e nenhuma validação exige prefixo; o verbo inglês "transfers" em comentário é trocado.
      Cobre: RF-04, RF-19, UI-04, UI-05
      Acceptance criteria: `grep -riE "seu transfer|apptransfer|seutransfer|penseon" app config resources routes` devolve 0 linhas; `grep -riwE "transfers|um transfer|o transfer|de transfer" app config resources routes` devolve 0 linhas; `WhatsappTemplateForm::HELP` não contém a palavra "prefixo" nem sequência de 10 ou mais dígitos; um modelo com nome sem prefixo numérico é salvo sem erro de validação.
      Testes: `tests/Feature/Filament/WhatsappTemplateResourceTest.php` — ajuda sem "prefixo" e sem 10 dígitos seguidos; modelo sem prefixo salvo; `tests/Feature/Support/EmailExtractorTest.php` — domínios ignorados com endereços inventados.
- [ ] T16 — Textos e dados da empresa fora dos testes, das factories e das fixtures
      Arquivos: `tests/Fixtures/meta/inbound-mixed.json`, `database/factories/*.php` e os arquivos de `tests/` que o `grep` de RF-04 acuse (entre eles `tests/Feature/Services/SpeechToTextTest.php`, `tests/Feature/Livewire/Chat/{ConversationTransferTest,CloseConversationModalTest}.php`, `tests/Feature/Jobs/ProcessInboundMediaTest.php`, `tests/Feature/Actions/TransferConversationTest.php`), menos os três testes da T15
      Mudança: os textos que falavam de transfer passam a um negócio fictício neutro; e-mails em `seutransfer`/`penseon` passam a domínio inventado; nomes de teste em inglês com o verbo "transfers" são reescritos sem mudar o que o teste prova. Nenhum teste é apagado.
      Cobre: RF-04, RF-19, RF-17
      Acceptance criteria: `grep -riE "seu transfer|apptransfer|seutransfer|penseon" tests database/factories` devolve 0 linhas; `grep -riwE "transfers|um transfer|o transfer|de transfer" tests database/factories` devolve 0 linhas; `git diff --diff-filter=D --name-only HEAD -- tests` não lista nenhum arquivo apagado por esta tarefa; a quantidade de testes da suíte não diminui nesta fase.
      Testes: a suíte inteira — os mesmos testes, com textos neutros.

## Phase 11: Identificadores da IA

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-0-fundacao/openapi.yaml` — contrato da API `integrations` (chave `ai`, esquema `AiSettings`)

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Ordem: T17 antes de T18. Renomear com `git mv` (operação local, permitida). O comando `ai:publish-workflow` é testado só com `Http::fake`; nunca executá-lo. Esta fase renomeia identificadores; os textos visíveis com o nome da IA ficam para a fase 12.

- [ ] T17 — Renomear os identificadores "Bela" para "Ai"
      Arquivos: `app/Console/Commands/PublishBelaWorkflow.php` → `PublishAiWorkflow.php`, `app/Console/Commands/{CloseSilentAiConversations,AbandonStaleSimulations,WatchAiReplies}.php`, `app/Filament/Pages/BelaSimulator.php` → `AiSimulator.php`, `resources/views/filament/pages/bela-simulator.blade.php` → `ai-simulator.blade.php`, `app/Support/BelaReplyAlertRecipients.php` → `AiReplyAlertRecipients.php`, `config/services.php`, `.env.example`, `routes/console.php`, os arquivos de `app/` que leem `services.bela.*`, `docs/bela/` → `docs/ia/`; testes `tests/Feature/Console/PublishBelaWorkflowTest.php` → `PublishAiWorkflowTest.php`, `tests/Feature/Docs/BelaWorkflowJsonTest.php` → `AiWorkflowJsonTest.php`, `tests/Feature/Filament/BelaSimulatorPageTest.php` → `AiSimulatorPageTest.php`, `tests/Feature/Console/{WatchAiRepliesTest,CloseSilentAiConversationsTest,AbandonStaleSimulationsTest}.php` e os que usam `services.bela`
      Mudança: comandos `ai:close-silent`, `ai:abandon-simulations`, `ai:watch-replies`, `ai:publish-workflow`; bloco `services.ai`; variáveis `AI_GOOGLE_REVIEWS_URL`, `AI_BUSINESS_HOURS`, `AI_SILENCE_HOURS`, `AI_REPLY_ALERT_MINUTES`, `AI_REPLY_ALERT_EMAILS`; agenda com as mesmas frequências. O comando de publicação lê o nome esperado do workflow de `N8N_WORKFLOW_NAME`, recusa sem chamar o n8n quando ausente ou vazia e recusa sem alterar nada quando o nome remoto difere; `.env.example` traz só a chave, sem valor. O campo `name` de `docs/ia/workflow.json` passa a um nome neutro.
      Cobre: RF-09, CT-02, RF-17
      Acceptance criteria: `find app config database resources routes tests docs -iname '*bela*' -not -path 'docs/superpowers/*'` devolve 0 linhas; `grep -rn "services\.bela\|BELA_\|bela:" app config routes tests .env.example` devolve 0 linhas; `routes/console.php` agenda exatamente `ai:close-silent` (de hora em hora), `ai:abandon-simulations` (de hora em hora), `ai:watch-replies` (a cada minuto, sem sobreposição) e `contacts:harvest-emails --open` (03:00 no fuso de `app.display_timezone`, sem sobreposição); `grep -n "Lara-Atende" app/Console/Commands/PublishAiWorkflow.php docs/ia/workflow.json` devolve 0 linhas; sem `N8N_WORKFLOW_NAME` o comando termina com falha sem nenhuma requisição HTTP, e com nome remoto diferente termina com falha sem requisição de escrita.
      Testes: `tests/Feature/Console/PublishAiWorkflowTest.php` — os dois casos da trava pelo nome; teste da agenda (em `tests/Feature/Console/`) — os quatro comandos e as frequências; `tests/Feature/Filament/AiSimulatorPageTest.php` — a página abre.
- [ ] T18 — Chave `ai` na resposta da API e no prompt
      Arquivos: `app/Http/Resources/Integrations/ConversationStateResource.php`, `docs/ia/prompt.md`, `docs/ia/workflow.json`, `docs/ia/workflow.md`, `tests/Feature/Api/Integrations/{ConversationShowTest,InboundTest}.php`, `tests/Feature/Docs/AiWorkflowJsonTest.php`
      Mudança: a chave de primeiro nível `bela` passa a `ai`, com os mesmos campos `name`, `google_reviews_url` e `business_hours`, lidos de `services.n8n.ai_name` e `services.ai.*`; `now` usa `services.ai.timezone`. O prompt e o fluxo passam a `{{ai.name}}`, `{{ai.business_hours}}` e `{{ai.google_reviews_url}}`, com o nó do prompt ainda idêntico ao bloco de `prompt.md`.
      Cobre: CT-01, RF-09, RF-18
      Acceptance criteria: a resposta com histórico tem a chave `ai` com exatamente os campos `name`, `google_reviews_url` e `business_hours`, e não tem as chaves `bela` nem `contact_context`; as chaves `conversation`, `history`, `previous`, `has_more_previous`, `ai_messages`, `knowledge` e `now` continuam; `grep -n "bela\." docs/ia/prompt.md docs/ia/workflow.json docs/ia/workflow.md` devolve 0 linhas; `routes/api.php` não mudou em relação ao commit `c0ef930`.
      Testes: `tests/Feature/Api/Integrations/ConversationShowTest.php` — chaves de primeiro nível exatas e os três campos de `ai`; `tests/Feature/Docs/AiWorkflowJsonTest.php` — prompt idêntico ao nó, com `{{ai.*}}`.

## Phase 12: Nome visível da IA e IA de Fallback

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-0-fundacao/openapi.yaml` — contrato de `POST /api/integrations/ai-fallback` (`AiFallbackRequest`)

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Nenhuma tela nova para escolher o nome da IA: o nome vem só de `config('services.n8n.ai_name')`. Dentro do `x-data` do campo do Chat nunca usar aspas duplas. A T20 é dona de `app/Mail/AiFallbackAlertMail.php` e de `resources/views/mail/ai-fallback-alert.blade.php`; a T19 não mexe neles.

- [ ] T19 — Nome visível da IA pela configuração, padrão "IA"
      Arquivos: `config/services.php`, `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/Pages/AiSimulator.php`, `app/Filament/Resources/Simulations/**`, `app/Filament/Resources/AiKnowledge/AiKnowledgeResource.php`, `app/Filament/Auth/EditProfile.php`, `app/Livewire/**`, `app/Actions/Atendimento/{SendSimulatedLeadMessage,StartSimulation,RequestAiReply,MarkAiReplyFailed,EvaluateSimulation}.php`, `app/Console/Commands/*.php`, `app/Mail/AiReplyFailedMail.php`, `app/Rules/CanonicalPhone.php`, `app/Models/*.php`, `app/Policies/*.php`, `app/Services/N8n/N8nClient.php`, `resources/views/livewire/simulator/*.blade.php`, `resources/views/livewire/chat/conversation-list.blade.php`, `resources/views/filament/resources/simulations/transcript.blade.php`, `database/factories/{Contact,Conversation,Message}Factory.php`, `database/seeders/DemoSeeder.php`, `database/migrations/*` (comentários) e os arquivos de `tests/` que citam "Bela"
      Mudança: padrão de `services.n8n.ai_name` vira `IA`. Onde o nome aparece sozinho (autor da mensagem e da nota da IA, grupo de menu, coluna da IA no quadro por time, assunto do e-mail de IA sem responder, sujeito dos eventos gravados pela IA) lê a configuração; onde havia artigo, texto fixo "a IA"/"da IA" ("Simulador da IA", "Mensagens da IA", "Nota da IA", "Fazer a IA responder", "Não foi possível acionar a IA", "Nenhuma etapa da IA ativa"). O grupo de menu usa o mesmo valor em `navigationGroups()` e nas duas classes que hoje declaram `$navigationGroup = 'Bela'`. Comentários de código também perdem a palavra.
      Cobre: RF-08, UI-05
      Acceptance criteria: com `N8N_AI_NAME` ausente, `config('services.n8n.ai_name')` devolve `IA`; com `services.n8n.ai_name` trocado para um valor de teste, o grupo de menu, a coluna da IA no quadro por time, o autor das mensagens da IA, o assunto do e-mail de IA sem responder e os eventos de conversa gravados pela IA mostram o valor de teste; com o mesmo valor, o rótulo do Simulador é "Simulador da IA" e o botão do Chat é "Fazer a IA responder", sem o valor de teste; `grep -riw bela app config database resources routes tests` devolve 0 linhas.
      Testes: teste de configuração em `tests/Feature/Config/` — padrão `IA`; `tests/Feature/Filament/AiSimulatorPageTest.php`, `AtendimentoTeamViewTest.php`, `tests/Feature/Console/WatchAiRepliesTest.php` e os testes do Chat — valor de teste onde o nome aparece sozinho e texto fixo onde havia artigo.
- [ ] T20 — "IA de Fallback" no alerta, na validação e nos logs
      Arquivos: `app/Mail/AiFallbackAlertMail.php`, `resources/views/mail/ai-fallback-alert.blade.php`, `app/Http/Requests/Api/Integrations/AiFallbackRequest.php`, `app/Services/Ai/AiFallbackAlerter.php`, `tests/Feature/Api/Integrations/AiFallbackTest.php`
      Mudança: assunto e corpo do e-mail, mensagens de validação e de log passam de "reserva" para "IA de Fallback"; o corpo deixa de citar o nome antigo da IA e do sistema (usa `config('app.name')` e `config('services.n8n.ai_name')`). Os testes mandam `feature: ai`. Rota, regras e código 202 não mudam. A "reserva" da transcrição de áudio e o "polling de reserva" do Reverb ficam como estão.
      Cobre: RF-14, UI-05, CT-01
      Acceptance criteria: `POST /api/integrations/ai-fallback` com corpo válido responde 202 com `{"message": "Incidente registrado"}`; o assunto e o corpo do e-mail de alerta contêm "IA de Fallback" e não contêm a palavra "reserva"; `grep -ni "reserva" app/Mail/AiFallbackAlertMail.php resources/views/mail/ai-fallback-alert.blade.php app/Http/Requests/Api/Integrations/AiFallbackRequest.php app/Services/Ai/AiFallbackAlerter.php` devolve 0 linhas; nenhum teste manda `feature` igual a `bela`; `feature` com 60 caracteres é aceito e com 61 é recusado com 422.
      Testes: `tests/Feature/Api/Integrations/AiFallbackTest.php` — 202 mantido, textos do e-mail, limite de 60 em `feature`.

## Phase 13: Prompt genérico e documentos da IA

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- O fluxo real do n8n não é lido nem alterado: só a cópia documentada em `docs/ia/`. Edite o bloco do prompt em `prompt.md` e copie para o nó de `workflow.json` na mesma tarefa.

- [ ] T21 — Prompt genérico e documentos da IA
      Arquivos: `docs/ia/prompt.md`, `docs/ia/workflow.json`, `docs/ia/workflow.md`, `tests/Feature/Docs/AiWorkflowJsonTest.php`
      Mudança: o prompt vira um modelo genérico de qualificar o lead e entregar à equipe: saem "Veículos e fretamento", "Shows, eventos e estádios", "Só transfer", as regras de preço, vaga e reserva de transfer e o passo de reserva na conversa; os exemplos passam a um negócio neutro. Os dois marcadores de corte continuam uma vez cada, o do conhecimento antes. O `workflow.md` descreve o passo do provedor acionado na falha como "IA de Fallback" e manda `feature: ai`; nenhum nome de workflow, de empresa, de sistema antigo nem número real. Os testes de documentação são ajustados ao texto novo, não apagados.
      Cobre: RF-14, RF-15, RF-04, RF-08, RF-10
      Acceptance criteria: em `docs/ia/prompt.md` há exatamente 1 linha iniciada por `## Dados desta conversa` e 1 por `## Conhecimento ensinado pela equipe`, a segunda antes da primeira; o arquivo não contém os títulos "Veículos e fretamento", "Shows, eventos e estádios" nem "Só transfer"; `docs/ia/workflow.md` descreve o passo com o nome "IA de Fallback"; nos três arquivos, `grep -iE "laratransfer|jetsales|legacy|seu transfer|apptransfer|lara atende|lara-atende"`, `grep -iw bela` e `grep -iwE "transfers|um transfer|o transfer|de transfer"` devolvem 0 linhas; o valor de `feature` enviado a `ai-fallback` no fluxo não é `bela`; o número de testes de `AiWorkflowJsonTest.php` não diminui.
      Testes: `tests/Feature/Docs/AiWorkflowJsonTest.php` — marcadores, seções de transfer ausentes, igualdade byte a byte prompt ↔ nó, `feature` do fallback.

## Phase 14: Nome do sistema

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Regra que continua: tudo é gravado pelo disco `s3` com caminho relativo, nunca com prefixo escrito à mão. Não mover, listar nem apagar nada em bucket real. Os nomes `lara_sidebar_collapsed_by_default`, `window.laraEmoji`, `window.laraPdf`, `window.laraRecorder`, `lara-fullbleed` e `--lara-chrome-h` ficam como estão.

- [ ] T22 — Nome do sistema por `app.name`, marca em texto e raiz do `s3` derivada
      Arquivos: `config/app.php`, `.env.example`, `config/filesystems.php`, `config/filament.php`, `app/Providers/Filament/AdminPanelProvider.php`, `public/images/lara-atende-logo.png` e `public/images/lara-atende-icon.png` (apagar), `public/favicon.ico`, `public/favicon.svg`, `public/apple-touch-icon.png`, `app/Mail/RefusedWhatsappNumberMail.php`, `app/Mail/AiFallbackAlertMail.php`, `resources/views/mail/refused-whatsapp-number.blade.php`, `app/Actions/Atendimento/ReceiveWhatsappMessage.php`, `app/Actions/Contacts/HarvestEmailsFromConversation.php`, `app/Livewire/Simulator/StartSimulationForm.php`; testes `tests/Feature/Config/S3DiskTest.php`, `tests/Feature/Filament/AdminPanelLayoutTest.php` e os que citam "Lara Atende"
      Mudança: padrão de `app.name` e de `APP_NAME` em `.env.example` vira `Lara.IA`; a raiz do disco `s3` passa a `Str::slug(config('app.name'))`; o painel deixa de chamar `brandLogo`/`brandLogoHeight` e mostra `brandName` de `config('app.name')`; as duas imagens são apagadas e o favicon aponta para um ícone neutro sem a marca antiga; assuntos de e-mail e `sender_name` das notas de sistema usam `config('app.name')`.
      Cobre: RF-10, UI-05, RNF-04
      Acceptance criteria: com `APP_NAME` ausente, `config('app.name')` devolve `Lara.IA`; `find public -iname '*lara-atende*'` devolve 0 linhas e `grep -n brandLogo app/Providers/Filament/AdminPanelProvider.php` devolve 0 linhas; `grep -ri "lara atende" app config database resources routes tests` devolve 0 linhas; `grep -ri "lara-atende" app config database resources routes tests .env.example` devolve 0 linhas; com `app.name` trocado para um valor de teste, o título e a marca do painel mostram o valor de teste e a raiz do disco `s3` é o slug dele; `npm run build` termina com código 0.
      Testes: `tests/Feature/Config/S3DiskTest.php` — raiz derivada de `app.name` e padrão `Lara.IA`; `tests/Feature/Filament/AdminPanelLayoutTest.php` — título e marca em texto com o valor de teste.

## Phase 15: Esquema inicial consolidado

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- NÃO rodar `migrate` (nem para frente) no banco local nesta fase: ele tem as migrations antigas registradas e ficaria incompatível. A única validação do esquema é a suíte, que recria o banco `testing`. Recriar o banco local é passo do dono (o comando está em "Rollout e passos do dono" do PLAN.md); não execute esse comando.
- Não mudar as factories (RF-12). `ContactBackfill`, `WhatsappBackfill`, `ContactEmailBackfill`, `AwaitingReplyBackfill` e os testes deles ficam; só deixam de ser chamados por migration.

- [ ] T23 — Esquema inicial consolidado
      Arquivos: `database/migrations/*` (substituir os arquivos por um por tabela, mais as três do framework e uma migration final de conteúdo inicial), `app/Support/InitialContent.php`, `tests/Feature/Support/InitialContentTest.php`, `tests/Feature/Database/ConsolidatedSchemaTest.php` (novo)
      Mudança: reescrever as migrations com a forma final de cada tabela, sem `laratransfer_*`, `jetsales_*`, `is_legacy`, `legacy_kept_reason` e `contact_context`, mantendo tipo, padrão, nulabilidade, índices, FKs e restrições do que ficou (`conversations_open_has_stage`, unicidade de `contact_phones`, índice único `lower(title)` de `ai_knowledge`, extensão `unaccent`, colunas `label`/`level`/`is_system` de `roles`). Ordem dos arquivos respeita as FKs. A última migration chama `InitialContent::install()` fora da suíte (mantém a guarda `runningUnitTests()`), depois de todas as tabelas existirem; `install()` passa a marcar também a etapa que recebe a entrega da IA. Somem as migrations `*_grant_*_permission` e `insert_disrespect_closing_reason` e as chamadas de preenchimento dentro de migrations; métodos `install*Permission` de `InitialContent` saem só se nenhum teste os cobre como comportamento.
      Cobre: RF-11, RF-12, RF-03, RNF-06
      Acceptance criteria: `grep -riE "laratransfer|jetsales|legacy|contact_context" database` devolve 0 linhas; a suíte inteira passa sem nenhuma mudança em `database/factories` nesta fase (`git diff --stat HEAD -- database/factories` vazio); no banco `testing` recém-migrado não existe coluna nem tabela com `laratransfer`, `jetsales` ou `legacy` no nome, e existem a restrição `conversations_open_has_stage`, o índice único de `contact_phones` e a extensão `unaccent`; `InitialContent::install()` sobre esse esquema termina sem erro, deixa 0 linhas em `users` e instala etapas (uma com `receives_ai_handoff`), motivos, permissões e papéis; a última migration em ordem de nome é a de conteúdo inicial e nenhuma outra chama `InitialContent`; nenhuma migration referencia a coluna `notify_scope` antes de criá-la.
      Testes: `tests/Feature/Database/ConsolidatedSchemaTest.php` — nomes proibidos ausentes em `information_schema`, restrições e extensão presentes, `install()` com 0 usuários, ordem da migration final; `tests/Feature/Support/InitialContentTest.php` — conteúdo de sistema completo por `install()`.

## Phase 16: Documentos reescritos

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-0-fundacao/openapi.yaml` — contrato que `docs/api-n8n.md` deve descrever

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Escreva a partir do código como ele está agora, não do texto antigo. Exemplos só com dados inventados (telefones fictícios como `+5511900000000`, e-mails em `example.com`).

- [ ] T24 — Reescrever `docs/dominio.md` e `docs/notas-e-times.md`
      Arquivos: `docs/dominio.md`, `docs/notas-e-times.md`
      Mudança: descrever o sistema como ficou: sem LaraTransfer, JetSales, legado, nome da empresa, nome antigo do sistema e da IA; a IA citada como "a IA" e o produto como "o sistema" ou pelo nome de `app.name`.
      Cobre: RF-15, RF-04, RF-08, RF-10
      Acceptance criteria: os dois arquivos existem; neles, `grep -iE "laratransfer|jetsales|legacy|seu transfer|apptransfer|seutransfer|penseon|lara atende|lara-atende|contact_context"`, `grep -iw bela` e `grep -iwE "transfers|um transfer|o transfer|de transfer"` devolvem 0 linhas; toda classe, comando e tabela citados existem no código.
      Testes: nenhum teste lê estes arquivos — a suíte inteira continua verde.
- [ ] T25 — Reescrever `docs/api-n8n.md` e `docs/envio-whatsapp.md`
      Arquivos: `docs/api-n8n.md`, `docs/envio-whatsapp.md`
      Mudança: `docs/api-n8n.md` descreve exatamente as seis rotas de CT-01 conforme o `openapi.yaml` (chave `ai`, sem `contact_context`, `feature: ai` no exemplo de `ai-fallback`). `docs/envio-whatsapp.md` perde a regra do prefixo de telefone no nome do modelo, a conta dividida com outro sistema, números reais e o legado.
      Cobre: RF-15, CT-01, UI-04, RF-19
      Acceptance criteria: os dois arquivos existem e passam nos mesmos três `grep` da T24 com 0 linhas; as rotas listadas em `docs/api-n8n.md` são exatamente as seis de `routes/api.php`, com os mesmos métodos, e nenhuma outra; `docs/envio-whatsapp.md` não contém a palavra "prefixo" ligada a nome de modelo nem sequência de 10 ou mais dígitos que seja telefone real.
      Testes: nenhum teste lê estes arquivos — a suíte inteira continua verde.

## Phase 17: Guias dos agentes e auditoria final

Antes de implementar, leia:
1. `.spec/features/fase-0-fundacao/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-0-fundacao/PLAN.md` — decomposição completa, dependências e riscos

**Restrições absolutas do dono (valem para a fase inteira):**
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa, nem `docker compose down -v` ou remoção de volume. Comando que toca o banco só por `vendor/bin/sail`. O esquema só é recriado pela suíte (`vendor/bin/sail test --compact`, `RefreshDatabase` no banco `testing`).
- Git: commit só na branch atual (`feature/fundacao`); nunca `merge`, `push`, `reset --hard`, `clean -fd`, `branch -D`, `stash drop`, `rebase` nem `commit --amend`.
- Nunca acessar produção nem o n8n (não rodar o comando de publicar workflow); nunca ler nem editar `.env`; nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.
- Não tocar em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`. Não apagar teste de comportamento que continua; nenhum `skip`/`todo` novo.
- Portões ao fim da fase: `vendor/bin/sail test --compact` (0 falhas), `vendor/bin/phpstan analyse --no-progress` (0 erros, sem ignore nem baseline), `vendor/bin/pint --dirty --format agent`; se mexeu em Blade, CSS ou JS, `npm run build`.
- Ordem: T26 antes de T27. Os guias são editados à mão (o `/ai-context` é interativo e não roda aqui; não rodar `boost:update`). As regras absolutas do dono acima continuam escritas no `CLAUDE.md`.

- [ ] T26 — Reescrever os guias de `docs/agents/`
      Arquivos: `docs/agents/{architecture,api_contracts,data_model,domain_rules,project_overview,tech_stack,dependencies,coding_guidelines}.md`
      Mudança: editar à mão para refletir o código depois da fase: diretórios e contagens, comandos `ai:*`, agenda de CT-02, tabela de permissões sem `ver_legado`, integrações sem LaraTransfer, raiz do `s3` derivada de `app.name`, contrato da API com a chave `ai`, modelo de dados do esquema consolidado.
      Cobre: RF-16
      Acceptance criteria: em `docs/agents`, `grep -riE "laratransfer|jetsales|legacy|seu transfer|apptransfer|seutransfer|penseon|lara atende|lara-atende|contact_context"`, `grep -riw bela` e `grep -riwE "transfers|um transfer|o transfer|de transfer"` devolvem 0 linhas; a agenda descrita em `architecture.md` tem exatamente os quatro comandos de CT-02; `api_contracts.md` descreve a chave `ai` e não descreve `contact_context`.
      Testes: nenhum teste lê estes arquivos — a suíte inteira continua verde.
- [ ] T27 — `CLAUDE.md`, `AGENTS.md` e auditoria final de aceite
      Arquivos: `CLAUDE.md`, `AGENTS.md` e qualquer arquivo em que a auditoria ache sobra
      Mudança: `CLAUDE.md` mantém as quatro regras absolutas do dono (nenhum comando que apague ou recrie dados; nenhum acesso a produção; git sem commit na `main`, sem `merge`/`push` sem autorização e sem comando destrutivo; n8n restrito a um único workflow, o de `N8N_WORKFLOW_NAME`) e os oito padrões técnicos que valem: Actions como contrato, policies por permissão, telefone canônico, horário por `LocalTime`, tempo real pelos observers, um corte de layout em `lg`, upload com `preventFilePathTampering`, regra das aspas duplas no `x-data` do campo. Saem ecossistema, repositórios irmãos, usuários fixos, legado, LaraTransfer e o histórico de pedidos. `AGENTS.md` perde as menções particulares e aponta para `docs/ia/`. Depois rodar a auditoria abaixo e corrigir o que sobrar.
      Cobre: RF-16, RF-17, RF-19, RNF-01, RNF-02, RNF-03, RNF-04, RNF-05, RNF-06, RNF-07, RNF-08
      Acceptance criteria: `grep -riE "laratransfer|jetsales|seu transfer|apptransfer|lara atende" CLAUDE.md AGENTS.md` e `grep -iw bela CLAUDE.md AGENTS.md` devolvem 0 linhas; `CLAUDE.md` cita os oito padrões e as quatro regras absolutas; em `app config database resources routes tests docs`, excluídos os dois documentos do produto SaaS, devolvem 0 linhas: `grep -ri` por `laratransfer`, `jetsales`, `legacy`, `is_legacy`, `seu transfer`, `apptransfer`, `seutransfer`, `penseon`, `lara atende`, `contact_context`; `grep -riw bela`; `grep -riwE "transfers|um transfer|o transfer|de transfer"`; `grep -ri "lara-atende" app config database resources routes tests .env.example` devolve 0 linhas; `find app config database resources routes tests docs public -iname '*bela*' -o -iname '*lara-atende*'` devolve 0 linhas; o telefone de exemplo do prefixo de modelo do ponto de partida não aparece em arquivo versionado fora desses dois documentos; `.env.example` tem as chaves de integração sem valor; todo arquivo de `git diff --diff-filter=D --name-only c0ef930 -- tests` é de elemento removido por RF-01, RF-02, RF-03, RF-05 ou UI-02; `grep -rnE "->skip\(|->todo\(|markTestSkipped|markTestIncomplete" tests` não tem linha nova em relação a `c0ef930`; `routes/api.php` tem as mesmas seis rotas e `routes/channels.php` o canal `atendimento`; nenhuma rota, página, Action, comando, tabela ou permissão nova em relação a `c0ef930` além de renomeação; `npm run build` termina com código 0; suíte com 0 falhas, PHPStan nível 7 com 0 erros sem `ignoreErrors` nem baseline, Pint sem arquivo a corrigir.
      Testes: a suíte inteira, PHPStan e Pint; os comandos de auditoria dos critérios acima.
