# Implementation Plan

## Request Summary
- Objective: remover deste repositório tudo o que é particular da Seu Transfer (LaraTransfer, JetSales, legado, conteúdo e textos da empresa, nome "Bela", nome "Lara Atende") e deixar o sistema rodando, com suíte, PHPStan nível 7 e Pint verdes, como um atendimento genérico de uma empresa só. Nenhuma funcionalidade nova.
- Scope: in — RF-01 a RF-19, UI-01 a UI-05, CT-01 a CT-03, RNF-01 a RNF-08 da SPEC v1.1 (`.spec/features/fase-0-fundacao/SPEC.md`). out — qualquer funcionalidade nova; separação por empresa, configurações, cadastro e cobrança; tela para escolher o nome da IA; os dois documentos do produto SaaS em `docs/superpowers/specs/2026-12-18-produto-saas-*.md`; a palavra "transferir"/"transferência" e os identificadores da operação de transferir conversa; acesso a produção, ao n8n ou a banco que não seja o de teste.
- Tier: complete
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md` (apoio para o contrato: `docs/agents/api_contracts.md`)

Regras de arquitetura que as tarefas preservam (fonte: `docs/agents/architecture.md`, tabela "Layer responsibilities"; `docs/agents/domain_rules.md`; `AGENTS.md`):

- Regra de negócio só em `app/Actions`, uma operação por classe com `handle()`, `DB::transaction` e trava de linha. `app/Filament` e `app/Livewire` só cuidam de tela e convertem `ConversationActionNotAllowed` / `ContactActionNotAllowed` em notificação. A nova regra da união (RF-06) é mudada em `App\Actions\Contacts\MergeContacts`, nunca em tela.
- `app/Http/Controllers/Api/Integrations` + `Requests` + `Resources` validam a forma e serializam; a decisão de estado é das Actions. As mudanças de CT-01 ficam em `ConversationStateResource`.
- `app/Services/<Nome>/` com interface, implementação real e implementação "não configurada", ligadas no `AppServiceProvider`. A remoção do LaraTransfer tira o diretório inteiro, a ligação e o fake de `tests/Support/`, sem interface órfã.
- Autorização só em `app/Policies` por `App\Enums\Permission` e nível (`RoleHierarchy`), nunca por nome de papel. A permissão `ver_legado` sai do enum, de `UserRole::permissions` e do conteúdo inicial junto com o menu.
- `app/Jobs` não decide quem pode enviar; `app/Observers` + `App\Support\Realtime` avisam as telas depois do commit; canal privado único `atendimento`. Nada disso muda.
- Convenções de `AGENTS.md`: código em inglês, rótulos e mensagens em português; models com `#[Fillable]` e PHPDoc `@property` por coluna (models estritos: atributo inexistente lança); testes Feature com Pest e factories; `vendor/bin/sail` para tudo que toca o banco.

## AS IS — Componentes impactados

```mermaid
flowchart LR
  Panel["app/Providers/Filament/AdminPanelProvider.php"] -->|"descobre"| FilPages["app/Filament/Pages<br/>BelaSimulator, MarketingAudience"]
  Panel -->|"descobre"| FilRes["app/Filament/Resources<br/>Contacts, LegacyConversations, Simulations, WhatsappTemplates"]
  FilPages -->|"usa"| LwSim["app/Livewire/Simulator"]
  FilPages -->|"exporta"| MktExport["app/Support/MarketingEmailExport.php"]
  FilRes -->|"usa"| LwLegacy["app/Livewire/Legacy/LegacyThread.php"]
  LwChat["app/Livewire/Chat<br/>ConversationThread, ContactProfilePanel, ConversationList"] -->|"chama"| ActContacts["app/Actions/Contacts<br/>MergeContacts, ChangeContactPhone, RetryLaraTransferPhonePush, SyncLaraTransferClients, ImportJetSalesContacts"]
  LwChat -->|"chama"| ActAtend["app/Actions/Atendimento<br/>ReceiveWhatsappMessage, StartSimulation"]
  LwSim -->|"chama"| ActAtend
  ApiInt["app/Http/Controllers/Api/Integrations<br/>ConversationStateResource"] -->|"delega"| ActAtend
  ActAtend -->|"captura foto"| CtxSupport["app/Support/ContactContext.php"]
  CtxSupport -->|"consulta"| SvcLT["app/Services/LaraTransfer"]
  ActContacts -->|"usa"| SupPhones["app/Support/ContactPhones.php<br/>ContactDuplicates, ContactSearch"]
  SupPhones -->|"despacha"| JobPush["app/Jobs/PushContactPhoneToLaraTransfer.php"]
  JobPush -->|"PATCH"| SvcLT
  ActContacts -->|"lê e grava"| Models["app/Models<br/>Contact, Conversation, Message, Scopes/NotLegacy"]
  ActLegacy["app/Actions/Legacy"] -->|"usa"| SupJS["app/Support/JetSales"]
  ActLegacy -->|"grava is_legacy"| Models
  Cmds["app/Console/Commands<br/>bela:*, laratransfer:*, legacy:*, contacts:import-jetsales"] -->|"chama"| ActContacts
  Cmds -->|"chama"| ActLegacy
  Sched["routes/console.php"] -->|"agenda"| Cmds
  Cfg["config/services.php, app.php, filesystems.php, marketing.php, jetsales.php"] -->|"configura"| Panel
  Cfg -->|"configura"| SvcLT
  Migr["database/migrations<br/>55 arquivos"] -->|"chama"| Init["app/Support/InitialContent.php"]
  Seed["database/seeders/DemoSeeder.php"] -->|"procura usuários fixos de"| Init
  DocsIa["docs/bela<br/>prompt.md, workflow.md, workflow.json"] -.->|"conferido por"| DocTest["tests/Feature/Docs/BelaWorkflowJsonTest.php"]
  Cmds -->|"lê"| DocsIa
  Tests["tests<br/>213 arquivos, Pest.php, Support"] -.->|"cobre"| ActContacts
```

Todos os nós foram conferidos no código (listagens de diretório e `grep` no commit `c0ef930`). A integração com o LaraTransfer entra por três caminhos (foto do contato, correção de telefone, sincronização), o legado atravessa os models por escopo global, e o teste de documentação amarra `docs/bela/prompt.md` ao `workflow.json` byte a byte, o que obriga a mexer nos dois na mesma fase.

## TO BE — Componentes propostos

```mermaid
flowchart LR
  Panel["AdminPanelProvider.php (alterado)<br/>marca em texto, grupo pelo nome da IA"] -->|"descobre"| FilPages["app/Filament/Pages (alterado)<br/>AiSimulator, MarketingAudience"]
  Panel -->|"descobre"| FilRes["app/Filament/Resources (alterado)<br/>Contacts, Simulations, WhatsappTemplates"]
  FilPages -->|"usa"| LwSim["app/Livewire/Simulator (alterado)"]
  FilPages -->|"exporta"| MktExport["MarketingEmailExport.php (alterado)<br/>6 colunas"]
  LwChat["app/Livewire/Chat (alterado)"] -->|"chama"| ActContacts["app/Actions/Contacts (alterado)<br/>MergeContacts: fica o de menor id"]
  LwChat -->|"chama"| ActAtend["app/Actions/Atendimento (alterado)"]
  LwSim -->|"chama"| ActAtend
  ApiInt["Api/Integrations (alterado)<br/>chave ai, sem contact_context"] -->|"delega"| ActAtend
  ActContacts -->|"usa"| SupPhones["ContactPhones, ContactDuplicates, ContactSearch (alterado)"]
  ActContacts -->|"lê e grava"| Models["app/Models (alterado)<br/>sem NotLegacy nem colunas removidas"]
  Cmds["app/Console/Commands (alterado)<br/>ai:*, contacts:harvest-emails"] -->|"chama"| ActAtend
  Sched["routes/console.php (alterado)"] -->|"agenda"| Cmds
  Cfg["config (alterado)<br/>services.ai, app.name Lara.IA, raiz s3 derivada"] -->|"configura"| Panel
  NEW_Schema["database/migrations consolidadas (novo)"] -->|"última migration chama"| Init["InitialContent.php (alterado)<br/>sem usuários"]
  Seed["DemoSeeder.php (alterado)<br/>cria admin e atendentes"] -->|"usa papéis de"| Init
  NEW_SchemaTest["tests/Feature/Database/ConsolidatedSchemaTest.php (novo)"] -.->|"confere"| NEW_Schema
  DocsIa["docs/ia (alterado)<br/>prompt genérico, workflow"] -.->|"conferido por"| DocTest["AiWorkflowJsonTest.php (alterado)"]
  Cmds -->|"lê"| DocsIa
  NEW_Contract[".spec/features/fase-0-fundacao/openapi.yaml (novo)"] -.->|"descreve"| ApiInt
  Docs["docs/*.md, docs/agents, CLAUDE.md, AGENTS.md (alterado)"] -.->|"descreve"| ApiInt
```

Saem sem substituto `app/Services/LaraTransfer`, `ContactContext`, `PushContactPhoneToLaraTransfer`, `app/Actions/Legacy`, `app/Support/JetSales`, `app/Livewire/Legacy`, `LegacyConversations` e `config/jetsales.php` (T02, T07 a T12). "Api/Integrations (alterado)" vem de T02 e T18; "MarketingEmailExport" e "app/Filament/Pages" de T04, T05 e T17; "app/Actions/Contacts" e "ContactPhones…" de T06 a T09 e T12; "app/Models" de T09, T11 e T12; "Commands" e "routes/console.php" de T09, T10, T12 e T17; "config" de T09, T17, T19 e T22; "AdminPanelProvider" de T19 e T22; "InitialContent" de T13 e T23; "DemoSeeder" de T14; "migrations consolidadas" e "ConsolidatedSchemaTest" de T23; "docs/ia" e "AiWorkflowJsonTest" de T03, T17, T18 e T21; "Docs" de T01 e T24 a T27; o contrato `openapi.yaml` foi emitido neste plano.

## Tasks

Portões que valem para toda tarefa (RNF-01 a RNF-03): `vendor/bin/sail test --compact` com 0 falhas, `vendor/bin/phpstan analyse --no-progress` com 0 erros (sem `ignoreErrors`, baseline nem supressão nova) e `vendor/bin/pint --dirty --format agent` sem arquivo a corrigir. Tarefa que mexe em Blade, CSS ou JS roda também `npm run build` (RNF-04). Nenhum teste é apagado se cobre comportamento que continua; nenhum `skip`/`todo` novo (RF-17). O PHPStan analisa `database/`: migration que chama classe ou método removido é ajustada ou apagada na mesma tarefa.

Regra de fronteira das migrations: até a T23 as colunas removidas continuam existindo no esquema (todas são nulas ou têm padrão: conferido em `2026_11_10_110000`, `2026_11_11_100000`, `2026_11_27_110000`, `2026_12_08_100200`). O código deixa de lê-las e gravá-las; o esquema só perde as colunas na consolidação.

### T01 — Apagar a documentação particular e o histórico de specs e planos
- **Files**: `docs/estado.md`, `docs/ecossistema.md`, `docs/importacao-jetsales.md`, `docs/virada-jetsales.md`, `docs/pagamento-conta-whatsapp-antiga.md`, `docs/marketing-brevo.md`, `docs/superpowers/plans/*` (31 arquivos), `docs/superpowers/specs/*` menos `2026-12-18-produto-saas-fase-0-descricao.md` e `2026-12-18-produto-saas-roteiro-design.md`
- **Change**: apagar os arquivos. Não tocar nos dois documentos do produto SaaS. Nenhum código ou teste lê esses arquivos (conferido: só `docs/bela/` é lido por `PublishBelaWorkflow` e por dois testes).
- **Covers**: RF-05
- **Tests**: nenhum teste novo; a suíte inteira continua verde.
- **Risk**: Low — só documentos sem leitor no código.
- **Dependencies**: none

### T02 — Remover a foto do contato (`ContactContext`) do código e da API
- **Files**: `app/Support/ContactContext.php` (apagar), `app/Actions/Atendimento/ReceiveWhatsappMessage.php`, `app/Actions/Atendimento/StartSimulation.php`, `app/Http/Controllers/Api/Integrations/ConversationController.php`, `app/Http/Resources/Integrations/ConversationStateResource.php`, `app/Livewire/Chat/ConversationThread.php`, `app/Livewire/Simulator/SimulationThread.php`, `app/Models/Conversation.php`, `resources/views/livewire/chat/thread-header-desktop.blade.php`, `resources/views/livewire/chat/thread-header-mobile.blade.php`, `resources/views/livewire/simulator/simulation-thread.blade.php`; testes `tests/Feature/Support/ContactContextTest.php` (apagar), `tests/Feature/Actions/StartSimulationTest.php`, `tests/Feature/Api/Integrations/ConversationShowTest.php`, `InboundTest.php`, `SimulationVisibilityTest.php`, `tests/Feature/Livewire/Chat/ConversationThreadTest.php`, `tests/Feature/Livewire/Simulator/SimulationThreadTest.php`, `tests/Feature/Models/ConversationAiClosureTest.php`
- **Change**: tirar a captura (`ContactContext::capture`), a releitura no `show` (`isUnavailable`), o atributo `contact_context` do model (PHPDoc, casts, fillable) e a chave `contact_context` da resposta com histórico. `previous` e `has_more_previous` continuam. Nas telas sai a linha "Cliente do LaraTransfer · N transfers" e o que mais lia a foto. A decisão continua nas Actions; o Resource só deixa de serializar o campo. A coluna do banco fica até a T23.
- **Covers**: RF-01 (foto do contato), CT-01 (exceção `contact_context`), RF-18
- **Tests**: `tests/Feature/Api/Integrations/ConversationShowTest.php` — a resposta não tem a chave `contact_context` e traz `previous` e `has_more_previous`; `InboundTest.php` — o item de `results` com a IA não tem a chave.
- **Risk**: Medium — toca a entrada de mensagens e a API que o fluxo lê; a mudança é só de remoção.
- **Dependencies**: T01

### T03 — Tirar `contact_context` do prompt, do fluxo documentado e do teste de documentação
- **Files**: `docs/bela/prompt.md`, `docs/bela/workflow.json`, `docs/bela/workflow.md`, `tests/Feature/Docs/BelaWorkflowJsonTest.php`
- **Change**: o prompt e o nó "Montar pedido" deixam de ler `contact_context`; o nome do contato passa a vir de `conversation.contact.name` e o "já conversou" de `previous`. O nó do prompt em `workflow.json` continua byte a byte igual ao bloco cercado de `prompt.md`. O teste "gives the … contact name … inside contact_context" é ajustado para provar o nome vindo de `conversation.contact.name`, não apagado. Os dois marcadores de corte continuam uma vez cada.
- **Covers**: RF-01, RF-14 (marcadores), RF-17
- **Tests**: `tests/Feature/Docs/BelaWorkflowJsonTest.php` — prompt idêntico ao nó; `contact_context` ausente dos três arquivos; marcadores uma vez cada.
- **Risk**: Medium — `workflow.json` tem 1.723 linhas editadas à mão; o teste de igualdade byte a byte pega divergência.
- **Dependencies**: T01 (arquivos disjuntos de T02)

### T04 — Marketing → Público com quatro filtros e dois números
- **Files**: `app/Filament/Pages/MarketingAudience.php`, `app/Filament/Pages/Widgets/MarketingAudienceStats.php`, `resources/views/filament/pages/marketing-audience.blade.php`, `tests/Feature/Filament/MarketingAudienceTest.php`
- **Change**: tirar os filtros Cliente, Tipo de cliente e Já viajou e a coluna "Transfers"; ficam `email`, `uf`, `talked` e `source`. O widget fica com "Contatos" e "Contatos com e-mail". O filtro Origem lista só as origens que existirem no enum `ContactSource` (as opções `JetSales` e `LaraTransfer` somem de vez em T09 e T12). O botão de exportar deixa de mandar o recorte de cliente.
- **Covers**: UI-03, UI-05
- **Tests**: `tests/Feature/Filament/MarketingAudienceTest.php` — a tabela tem exatamente os filtros `email`, `uf`, `talked`, `source`; o widget tem 2 números com os rótulos "Contatos" e "Contatos com e-mail"; os testes dos filtros que ficam continuam.
- **Risk**: Low — tela isolada.
- **Dependencies**: T02, T03

### T05 — Exportação de e-mails com seis colunas e nome de arquivo pelo produto
- **Files**: `app/Support/MarketingEmailExport.php`, `app/Http/Controllers/MarketingEmailExportController.php`, `tests/Feature/Support/MarketingEmailExportTest.php`, `tests/Feature/Http/MarketingEmailExportControllerTest.php`
- **Change**: `HEADER` passa a `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE`; saem `CLIENTE`, `TIPO_CLIENTE`, `TRANSFERS` e os trechos `clientes-`/`nao-clientes-`. Nome do arquivo `emails-<slug>-AAAA-MM-DD.csv` com `Str::slug(config('app.name'))`. BOM, separador `;`, um endereço por linha, só e-mail ativo, sem quem recusou ofertas, `SMS` só na primeira linha, proteção contra fórmula e filtro da tela ficam iguais.
- **Covers**: RF-07, CT-03, RF-10 (nome do arquivo)
- **Tests**: `MarketingEmailExportTest.php` — primeira linha é o cabeçalho de 6 colunas e toda linha tem 6 campos; `MarketingEmailExportControllerTest.php` — o nome do arquivo não contém `lara-atende`, `clientes-` nem `nao-clientes-` e segue `app.name` trocado no teste.
- **Risk**: Low — helper puro com suíte própria.
- **Dependencies**: T04 (a exportação recebe o filtro da tela)

### T06 — Telas do LaraTransfer fora do painel do cliente no Chat
- **Files**: `app/Livewire/Chat/ContactProfilePanel.php`, `resources/views/livewire/chat/contact-profile-panel.blade.php`, `resources/views/livewire/chat/partials/merge-contacts.blade.php`, `app/Support/ContactDuplicates.php`, `app/Actions/Contacts/RetryLaraTransferPhonePush.php` (apagar), `tests/Feature/Livewire/Chat/ContactProfilePanelTest.php`, `tests/Feature/Livewire/Chat/ContactProfileToggleTest.php`, `tests/Feature/Livewire/Chat/ConversationThreadReplyTest.php`, `tests/Feature/Actions/Contacts/RetryLaraTransferPhonePushTest.php` (apagar)
- **Change**: sai a faixa de pendência com "Tentar de novo", o aviso "Possível duplicado" vindo da sincronização e a linha "Cliente · N transfers". `ContactDuplicates` passa a considerar só o aviso de e-mail `other_contact`. A seção "Outros números", a união e os avisos de e-mail continuam. Nenhuma regra vai para o componente: ele só deixa de chamar a Action removida.
- **Covers**: UI-01, RF-01, UI-05
- **Tests**: `ContactProfilePanelTest.php` — o painel mostra "Outros números" e não mostra faixa de pendência; o aviso `other_contact` continua acendendo a bolinha.
- **Risk**: Medium — componente grande (8 referências) com muitos testes.
- **Dependencies**: T05

### T07 — Telas do LaraTransfer fora de Contatos
- **Files**: `app/Filament/Resources/Contacts/Schemas/ContactForm.php`, `app/Filament/Resources/Contacts/Pages/EditContact.php`, `app/Filament/Resources/Contacts/Tables/ContactsTable.php`, `resources/views/filament/resources/contacts/phones.blade.php`, `app/Rules/CanonicalPhone.php`, `tests/Feature/Filament/ContactResourceTest.php`
- **Change**: saem os filtros "Telefone pendente no LaraTransfer" e "Possível duplicado" (o da sincronização), a pendência no formulário e o telefone travado de cliente. O campo Telefone fica editável para quem pode editar o contato, validado por `CanonicalPhone` (formato e unicidade pelo canônico) como já é para quem não é cliente; some o ramo `unique: false` que só servia ao cliente.
- **Covers**: UI-01, RF-01
- **Tests**: `ContactResourceTest.php` — o Telefone é editável sem distinção por marca de cliente; a tabela não tem os dois filtros; a recusa "Este número já está no cadastro." continua.
- **Risk**: Medium — muda o caminho de gravação do telefone no formulário; ver Open Questions.
- **Dependencies**: T06 (usa `ContactDuplicates` já ajustado)

### T08 — Simulador e busca de contato sem o LaraTransfer; telefones sem envio ao ERP
- **Files**: `app/Support/ContactSearch.php`, `app/Livewire/Simulator/StartSimulationForm.php`, `resources/views/livewire/simulator/start-simulation-form.blade.php`, `app/Actions/Atendimento/StartSimulation.php`, `app/Support/ContactPhones.php`, `app/Actions/Contacts/ChangeContactPhone.php`, `app/Actions/Contacts/AddContactPhone.php`, `app/Actions/Contacts/RemoveContactPhone.php`, `app/Jobs/PushContactPhoneToLaraTransfer.php` (apagar), `app/Support/LaraTransferPhoneNotes.php` (apagar); testes `tests/Feature/Support/ContactSearchTest.php`, `tests/Feature/Livewire/Simulator/StartSimulationFormTest.php`, `tests/Feature/Actions/StartSimulationTest.php`, `tests/Feature/Actions/Contacts/ChangeContactPhoneTest.php`, `AddContactPhoneTest.php`, `RemoveContactPhoneTest.php`, `tests/Feature/Models/ContactPhoneTest.php`, `tests/Feature/Jobs/PushContactPhoneToLaraTransferTest.php` (apagar)
- **Change**: `ContactSearch` busca só nos contatos reais (principal e outros números). O formulário do Simulador perde o aviso de LaraTransfer fora do ar. `ContactPhones::queuePush` e o job saem; `changePrimary` e `ensureAvailable` ficam como estão. `RemoveContactPhone` perde a recusa por pendência aberta. As Actions continuam com `LocksContact` e com a autorização por `ContactPolicy::merge`.
- **Covers**: RF-01, RF-18
- **Tests**: `ChangeContactPhoneTest.php`, `AddContactPhoneTest.php`, `RemoveContactPhoneTest.php` — efeito, evento e cada recusa que continua; `ContactSearchTest.php` — acha pelo principal e pelos outros números.
- **Risk**: Medium — núcleo de telefones compartilhado pela união e pela entrada de mensagens.
- **Dependencies**: T07

### T09 — Remover a integração LaraTransfer e unir contatos pelo menor id
- **Files**: `app/Services/LaraTransfer/` (apagar o diretório, 9 arquivos), `app/Actions/Contacts/SyncLaraTransferClients.php`, `app/Console/Commands/SyncLaraTransferClients.php`, `app/Support/LaraTransferSyncReport.php`, `app/Enums/LaraTransferClientType.php`, `app/Enums/LaraTransferPhoneIssue.php` (apagar os cinco), `app/Actions/Contacts/MergeContacts.php`, `app/Models/Contact.php`, `app/Enums/ContactSource.php`, `app/Enums/ContactEmailSource.php`, `app/Support/ContactEmails.php`, `app/Support/BrazilianStates.php`, `app/Providers/AppServiceProvider.php`, `config/services.php`, `routes/console.php`, `.env.example`, `database/factories/ContactFactory.php`, `tests/Pest.php`, `tests/Support/FakeLaraTransferClient.php` (apagar); testes apagados: `tests/Feature/Actions/Contacts/SyncLaraTransferClientsTest.php`, `tests/Feature/Console/SyncLaraTransferClientsCommandTest.php`, `tests/Feature/Services/LaraTransferClientTest.php`, `tests/Feature/Models/ContactLaraTransferScopesTest.php`, `tests/Unit/LaraTransferClientTypeTest.php`; testes ajustados: `tests/Feature/Actions/Contacts/MergeContactsTest.php` e os demais que citem o termo
- **Change**: apagar a integração inteira, a ligação no `AppServiceProvider`, o bloco `services.laratransfer`, as variáveis `LARATRANSFER_*`, o agendamento `laratransfer:sync-clients`, os escopos `client`, `notClient`, `traveled`, `recurringClient`, `notTraveled`, `hasLaraTransferPhonePending`, as colunas `laratransfer_*` do PHPDoc e dos casts, a origem `laratransfer`, o estado `laraTransferClient` da factory e o helper `clientContact()`. Em `MergeContacts` (Action, não tela): fica sempre o contato de menor id, a recusa "Os dois contatos são clientes no LaraTransfer…" sai, e saem as gravações de `laratransfer_*`; as demais recusas, `contact_merges`, a ordem das travas (`pg_advisory_xact_lock` em ordem alfabética, depois as linhas por id), `phone_alert` e o corte da janela ficam.
- **Covers**: RF-01, RF-06, CT-02 (agenda sem `laratransfer:`), RF-17
- **Tests**: `MergeContactsTest.php` — com ids `a` < `b`, fica `a`, some `b` e nasce 1 linha em `contact_merges`, nas duas ordens de argumento; cada recusa que continua lança `ContactActionNotAllowed` com a mesma mensagem. `grep -ri laratransfer app config routes resources tests .env.example` devolve 0 linhas, salvo o padrão de domínios de `config/marketing.php`, que sai na T15.
- **Risk**: High — `MergeContacts` e `Contact` são centrais; a regra de quem fica muda.
- **Dependencies**: T08

### T10 — Remover a importação e a promoção do legado, o menu Legado e a permissão
- **Files**: `app/Console/Commands/ImportJetSalesLegacy.php`, `app/Console/Commands/PromoteLegacyConversations.php`, `app/Actions/Legacy/` (2 arquivos), `app/Support/JetSales/LegacyCsv.php`, `LegacyImportReport.php`, `LegacyMessageText.php`, `LegacyPromotionReport.php`, `app/Filament/Resources/LegacyConversations/` (5 arquivos), `app/Livewire/Legacy/LegacyThread.php`, `resources/views/livewire/legacy/legacy-thread.blade.php` (apagar todos); `app/Enums/Permission.php`, `app/Enums/UserRole.php`, `app/Support/InitialContent.php`, `database/migrations/2026_11_11_100100_grant_view_legacy_permission.php` (apagar); testes apagados: `tests/Feature/Actions/ImportJetSalesLegacyTest.php`, `PromoteLegacyConversationsTest.php`, `tests/Feature/Console/ImportJetSalesLegacyCommandTest.php`, `PromoteLegacyConversationsCommandTest.php`, `tests/Feature/Filament/LegacyConversationResourceTest.php`, `tests/Feature/Support/LegacyCsvTest.php`, `LegacyMessageTextTest.php`, `tests/Support/JetSalesBackup.php`; ajustados: `tests/Feature/Models/RoleTest.php`, `tests/Feature/Enums/UserRoleTest.php`
- **Change**: saem os comandos `legacy:import-jetsales` e `legacy:promote-open`, as Actions, o Resource com o menu "Legado" e o endereço `legado`, o componente `LegacyThread`, o caso `Permission::ViewLegacy` (`ver_legado`), a concessão em `UserRole::permissions` e `InitialContent::installLegacyPermission`. A autorização continua só em policy por permissão.
- **Covers**: RF-02, UI-02, RF-17
- **Tests**: teste de rota em `tests/Feature/Filament/AdminPanelLayoutTest.php` — `/admin/legado` responde 404 e o menu não tem "Legado"; `UserRoleTest.php` e `RoleTest.php` sem `ver_legado`.
- **Risk**: Medium — remove uma permissão do enum fixo.
- **Dependencies**: T09

### T11 — Remover `is_legacy` e o escopo `NotLegacy` do domínio
- **Files**: `app/Models/Scopes/NotLegacy.php` (apagar), `app/Models/Conversation.php`, `app/Models/Message.php`, `app/Models/Stage.php`, `app/Models/WhatsappNumber.php`, `app/Actions/Atendimento/AddConversationNote.php`, `app/Actions/Atendimento/RecordInboundMessage.php`, `app/Actions/Contacts/HarvestEmailsFromConversation.php`, `app/Actions/Contacts/MergeContacts.php` (comentário), `app/Console/Commands/HarvestContactEmails.php`, `app/Jobs/DeliverWhatsappMessage.php`, `app/Http/Resources/Integrations/ConversationStateResource.php`, `app/Support/AwaitingReplyBackfill.php`, `app/Support/WhatsappBackfill.php`, `app/Filament/Resources/Contacts/Widgets/ContactStats.php`, `app/Livewire/Chat/ContactProfilePanel.php`, `app/Livewire/Chat/ConversationList.php`, `app/Livewire/Chat/ConversationThread.php`, `resources/views/components/chat/history-card.blade.php`, `resources/views/livewire/chat/contact-history.blade.php`, `resources/views/livewire/chat/reply-quote.blade.php`, `database/factories/ConversationFactory.php`; testes: `tests/Feature/Models/LegacyConversationTest.php` (apagar) e os ajustados `tests/Feature/Livewire/Chat/ContactHistoryTest.php`, `tests/Feature/View/HistoryCardTest.php`, `tests/Feature/Filament/ConversationWithoutStageTest.php`, `tests/Feature/Models/WhatsappSendingModelsTest.php`, `AwaitingReplyTest.php`, `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`, `tests/Feature/Api/Integrations/ConversationShowTest.php`, `SimulationVisibilityTest.php`, e os demais que citem `legacy`
- **Change**: sai o escopo global, `withLegacy()`, `legacyOnly()`, `is_legacy`, `jetsales_ticket_id`, `jetsales_status`, `legacy_kept_reason`, `messages.jetsales_id` e o estado `legacy` da factory. `contactConversations`, `previousOf` e `realPreviousOf` perdem só o `withoutGlobalScope(NotLegacy::class)`; `NotSimulated` fica. No Resource da API saem o filtro `is_legacy`, o `whereNull('jetsales_id')` e a parte "veio do JetSales" de `returning` (fica "tem conversa anterior"). O cartão do histórico perde a variante `legacy`. `Stage::hasOpenConversations()` continua enxergando simulação.
- **Covers**: RF-02, UI-02, RF-18, RF-17
- **Tests**: `ContactHistoryTest.php` e `HistoryCardTest.php` — o histórico lista as fechadas anteriores e nenhum cartão tem `data-history-variant="legacy"`; `ConversationShowTest.php` — `returning` verdadeiro só com conversa anterior.
- **Risk**: High — o model `Conversation` tem 29 referências e é lido por quase toda a suíte.
- **Dependencies**: T10

### T12 — Remover a importação de contatos do JetSales e os dados dele no contato
- **Files**: `app/Console/Commands/ImportJetSalesContacts.php`, `app/Actions/Contacts/ImportJetSalesContacts.php`, `app/Support/JetSales/` (o que restou: `ImportReport.php`, `JetSalesContactRow.php`, `JetSalesSpreadsheet.php`), `config/jetsales.php` (apagar todos); `app/Models/Contact.php`, `app/Enums/ContactSource.php`, `app/Enums/ContactEmailSource.php`, `app/Actions/Contacts/MergeContacts.php`, `app/Support/ContactEmails.php`, `app/Support/ContactEmailBackfill.php`, `app/Support/ContactBackfill.php`, `database/factories/ContactFactory.php`; testes apagados: `tests/Feature/Actions/ImportJetSalesContactsTest.php`, `tests/Feature/Console/ImportJetSalesContactsCommandTest.php`, `tests/Feature/Support/JetSalesContactRowTest.php`, `JetSalesSpreadsheetTest.php`, `tests/Support/JetSalesSpreadsheetFactory.php`; ajustados: `tests/Feature/Models/ContactTest.php`, `tests/Feature/Actions/Contacts/MergeContactsTest.php`, `tests/Feature/Support/ContactEmailsTest.php`, `ContactEmailBackfillTest.php`, `ContactBackfillTest.php`, `tests/Feature/Actions/StartConversationWithContactTest.php` e os demais que citem `jetsales`
- **Change**: saem o comando `contacts:import-jetsales`, a Action, o diretório `app/Support/JetSales`, `config/jetsales.php`, `contacts.jetsales_id` e `jetsales_data` do model, a origem `jetsales` (ficam `whatsapp`, `manual`, `simulation` em `ContactSource` e `manual`, `conversation` em `ContactEmailSource`), o estado `jetsales` da factory e a soma de `jetsales_data` na união. `Contact::whatsappRecipient()` devolve o `wa_id` quando preenchido e, senão, os dígitos de `contacts.phone`.
- **Covers**: RF-02, RF-12 (factories), RF-17
- **Tests**: `tests/Feature/Models/ContactTest.php` — `whatsappRecipient()` com `wa_id` nulo devolve os dígitos de `phone`; com `wa_id` preenchido devolve o `wa_id`. `grep -riE "jetsales|legacy" app config routes resources tests` devolve 0 linhas.
- **Risk**: Medium — `whatsappRecipient()` define para onde a mensagem sai.
- **Dependencies**: T11

### T13 — Conteúdo inicial sem usuários
- **Files**: `app/Support/InitialContent.php`, `tests/Feature/Support/InitialContentTest.php`
- **Change**: saem `USERS`, `DEFAULT_PASSWORD` e `installUsers()`; `install()` instala só permissões, papéis de sistema, etapas e motivos. O docblock da classe deixa de falar em "team's users".
- **Covers**: RF-03, RF-04, RF-19
- **Tests**: `InitialContentTest.php` — depois de `install()`, `users` tem 0 linhas e etapas, motivos, permissões e papéis de sistema existem; `install()` duas vezes não duplica.
- **Risk**: Low
- **Dependencies**: T12

### T14 — Seeder local cria o administrador e os atendentes de exemplo, com roteiros neutros
- **Files**: `database/seeders/DemoSeeder.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/Seeders/DemoSeederTest.php`
- **Change**: o `DemoSeeder` deixa de procurar usuários por e-mail (`loadUsers`) e passa a criar, de forma idempotente, `admin@example.com` (Super Admin, senha `password`) e 2 ou 3 atendentes com nomes inventados e e-mails em `example.com` (papel Atendente), pelos papéis de sistema já instalados; as conversas de exemplo com responsável são distribuídas entre pelo menos 2 deles. Os roteiros são reescritos com um negócio fictício neutro (sem transfer, aeroportos e cidades do roteiro antigo como serviço) e não escrevem o nome da IA: usam `config('services.n8n.ai_name')` onde o nome aparece. Fora de `local` o `DatabaseSeeder` continua sem chamar nada. O teste "uses the initial users instead of creating its own" é reescrito para a nova regra.
- **Covers**: RF-13, RF-04, RF-19
- **Tests**: `DemoSeederTest.php` — em `local`: 1 usuário `admin@example.com` Super Admin e de 2 a 3 Atendentes em `example.com`; conversas com responsável em pelo menos 2 usuários; fora de `local`: 0 usuários; o administrador recebe HTTP 200 na entrada do painel, em Atendimento, no Chat e em `/admin/marketing/publico`; idempotência mantida.
- **Risk**: Medium — arquivo de 581 linhas com 12 testes que dependem dos roteiros.
- **Dependencies**: T13 (mesmo contrato de papéis e usuários)

### T15 — Textos e dados da empresa fora do código, da configuração e das views
- **Files**: `app/Services/Ai/ClaudeConversationSummarizer.php`, `config/marketing.php`, `app/Filament/Resources/WhatsappTemplates/Schemas/WhatsappTemplateForm.php`, `app/Actions/Atendimento/SendAgentMessage.php` (comentário), `resources/views/filament/pages/atendimento/team-board.blade.php` (comentário), e todo arquivo de `app`, `config`, `database/migrations`, `resources` e `routes` que o `grep` de RF-04 ainda acuse; testes donos desta tarefa: `tests/Feature/Filament/WhatsappTemplateResourceTest.php`, `tests/Feature/Support/EmailExtractorTest.php`, `tests/Feature/Actions/SuggestConversationSummaryTest.php`
- **Change**: o prompt do resumo fala de "uma empresa" e cita a IA pelo nome da configuração; o padrão de `MARKETING_IGNORED_EMAIL_DOMAINS` fica só com domínio inventado (`example.com`); o texto de ajuda dos modelos perde a regra do prefixo e o número de exemplo, e nenhuma validação exige prefixo; o verbo inglês "transfers" em comentário é trocado (o `grep -w transfers` de RF-04 o pega).
- **Covers**: RF-04, RF-19, UI-04, UI-05
- **Tests**: `WhatsappTemplateResourceTest.php` — a ajuda não contém "prefixo" nem sequência de 10 ou mais dígitos, e um modelo sem prefixo numérico é salvo; `EmailExtractorTest.php` — domínios ignorados com endereços inventados.
- **Risk**: Low
- **Dependencies**: T14

### T16 — Textos e dados da empresa fora dos testes, das factories e das fixtures
- **Files**: `tests/Fixtures/meta/inbound-mixed.json`, `database/factories/*.php` e os cerca de 30 arquivos de `tests/` que o `grep` de RF-04 acusa (entre eles `tests/Feature/Services/SpeechToTextTest.php`, `tests/Feature/Livewire/Chat/ConversationTransferTest.php`, `CloseConversationModalTest.php`, `tests/Feature/Jobs/ProcessInboundMediaTest.php`, `tests/Feature/Actions/TransferConversationTest.php`), menos os três testes da T15
- **Change**: os textos que falavam de transfer passam a um negócio fictício neutro; e-mails em `seutransfer`/`penseon` passam a domínio inventado; nomes de teste em inglês com o verbo "transfers" são reescritos sem mudar o que o teste prova (por exemplo "hands the conversation over"). Nenhum teste é apagado.
- **Covers**: RF-04, RF-19, RF-17
- **Tests**: a suíte inteira; `grep -riE "seu transfer|apptransfer|seutransfer|penseon" app config database resources routes tests` e `grep -riwE "transfers|um transfer|o transfer|de transfer" app config database resources routes tests` devolvem 0 linhas.
- **Risk**: Low — só textos; o risco é mudar por engano um texto que o código compara.
- **Dependencies**: T14 (arquivos disjuntos de T15)

### T17 — Renomear os identificadores "Bela" para "Ai"
- **Files**: `app/Console/Commands/PublishBelaWorkflow.php` → `PublishAiWorkflow.php`, `CloseSilentAiConversations.php`, `AbandonStaleSimulations.php`, `WatchAiReplies.php`, `app/Filament/Pages/BelaSimulator.php` → `AiSimulator.php`, `resources/views/filament/pages/bela-simulator.blade.php` → `ai-simulator.blade.php`, `app/Support/BelaReplyAlertRecipients.php` → `AiReplyAlertRecipients.php`, `config/services.php`, `.env.example`, `routes/console.php`, os 6 arquivos de `app/` que leem `services.bela.*`, `docs/bela/` → `docs/ia/`; testes `tests/Feature/Console/PublishBelaWorkflowTest.php` → `PublishAiWorkflowTest.php`, `tests/Feature/Docs/BelaWorkflowJsonTest.php` → `AiWorkflowJsonTest.php`, `tests/Feature/Filament/BelaSimulatorPageTest.php` → `AiSimulatorPageTest.php`, `tests/Feature/Console/WatchAiRepliesTest.php`, `CloseSilentAiConversationsTest.php`, `AbandonStaleSimulationsTest.php` e os que usam `services.bela`
- **Change**: comandos `ai:close-silent`, `ai:abandon-simulations`, `ai:watch-replies`, `ai:publish-workflow`; bloco `services.ai`; variáveis `AI_GOOGLE_REVIEWS_URL`, `AI_BUSINESS_HOURS`, `AI_SILENCE_HOURS`, `AI_REPLY_ALERT_MINUTES`, `AI_REPLY_ALERT_EMAILS`; agenda com as mesmas frequências. O comando de publicação deixa de trazer o nome do workflow: lê `N8N_WORKFLOW_NAME` como as outras `N8N_*`, recusa sem chamar o n8n quando ausente ou vazia e recusa sem alterar nada quando o nome remoto difere; `.env.example` traz só a chave. O campo `name` de `docs/ia/workflow.json` passa a um nome neutro. Renomeações com `git mv` para manter o histórico.
- **Covers**: RF-09, CT-02, RF-17
- **Tests**: `PublishAiWorkflowTest.php` — sem `N8N_WORKFLOW_NAME` recusa sem requisição HTTP; nome remoto diferente recusa sem `PUT`; teste da agenda (em `WatchAiRepliesTest.php` ou num teste de console) — exatamente `ai:close-silent` e `ai:abandon-simulations` de hora em hora, `ai:watch-replies` a cada minuto sem sobreposição e `contacts:harvest-emails --open` às 03:00; `find app config database resources routes tests docs -iname '*bela*'` devolve 0 linhas.
- **Risk**: Medium — renomeação larga de chaves de configuração; chave esquecida vira `null` silencioso.
- **Dependencies**: T15, T16

### T18 — Chave `ai` na resposta da API e no prompt
- **Files**: `app/Http/Resources/Integrations/ConversationStateResource.php`, `docs/ia/prompt.md`, `docs/ia/workflow.json`, `docs/ia/workflow.md`, `tests/Feature/Api/Integrations/ConversationShowTest.php`, `InboundTest.php`, `tests/Feature/Docs/AiWorkflowJsonTest.php`
- **Change**: a chave de primeiro nível `bela` passa a `ai`, com os mesmos campos `name`, `google_reviews_url` e `business_hours`, lidos de `services.n8n.ai_name` e `services.ai.*`; `now` usa `services.ai.timezone`. O prompt e o fluxo passam a `{{ai.name}}`, `{{ai.business_hours}}` e `{{ai.google_reviews_url}}`, com o nó do prompt ainda idêntico ao bloco de `prompt.md`. Conforme `.spec/features/fase-0-fundacao/openapi.yaml` (`AiSettings`).
- **Covers**: CT-01, RF-09, RF-18
- **Tests**: `ConversationShowTest.php` — a resposta tem `ai` com exatamente `name`, `google_reviews_url`, `business_hours` e não tem `bela` nem `contact_context`; as demais chaves (`conversation`, `history`, `previous`, `has_more_previous`, `ai_messages`, `knowledge`, `now`) iguais.
- **Risk**: Medium — muda o que o fluxo lê; não há workflow publicado para este repositório.
- **Dependencies**: T17 (mesmos arquivos de `docs/ia` e do teste de documentação)

### T19 — Nome visível da IA pela configuração, padrão "IA"
- **Files**: `config/services.php` (padrão de `ai_name`), `app/Providers/Filament/AdminPanelProvider.php` (grupo de menu), `app/Filament/Pages/AiSimulator.php`, `app/Filament/Resources/Simulations/**`, `app/Filament/Resources/AiKnowledge/AiKnowledgeResource.php`, `app/Filament/Auth/EditProfile.php`, `app/Livewire/Simulator/*.php`, `app/Livewire/Chat/*.php`, `app/Livewire/AiReplyFailuresBell.php`, `AiClosuresBell.php`, `app/Actions/Atendimento/{SendSimulatedLeadMessage,StartSimulation,RequestAiReply,MarkAiReplyFailed,EvaluateSimulation}.php`, `app/Console/Commands/*.php`, `app/Mail/AiReplyFailedMail.php`, `app/Rules/CanonicalPhone.php`, `app/Models/*.php` e `app/Policies/*.php` (comentários), `app/Services/N8n/N8nClient.php`, `resources/views/livewire/simulator/*.blade.php`, `resources/views/livewire/chat/conversation-list.blade.php`, `resources/views/filament/resources/simulations/transcript.blade.php`, `resources/views/mail/ai-reply-failed.blade.php`, `database/factories/{Contact,Conversation,Message}Factory.php`, `database/seeders/DemoSeeder.php`, `database/migrations/*` (comentários), e os cerca de 50 arquivos de `tests/` que citam "Bela"
- **Change**: padrão de `services.n8n.ai_name` vira `IA`. Onde o nome aparece sozinho (autor da mensagem e da nota da IA, grupo de menu, coluna da IA no quadro por time, assunto do e-mail de IA sem responder, sujeito dos eventos gravados pela IA) lê a configuração; onde havia artigo, texto fixo "a IA"/"da IA" ("Simulador da IA", "Mensagens da IA", "Nota da IA", "Fazer a IA responder", "Não foi possível acionar a IA", "Nenhuma etapa da IA ativa"). O grupo de menu é o mesmo valor em `navigationGroups()` e nos dois `getNavigationGroup()`. Comentários de código também perdem a palavra.
- **Covers**: RF-08, UI-05
- **Tests**: teste de configuração — sem `N8N_AI_NAME`, `config('services.n8n.ai_name')` é `IA`; com `services.n8n.ai_name` trocado para um valor de teste, o grupo de menu, a coluna do quadro por time, o autor das mensagens, o assunto do e-mail de IA sem responder e os eventos mostram o valor, e o Simulador continua "Simulador da IA" e o botão "Fazer a IA responder"; `grep -riw bela app config database resources routes tests` devolve 0 linhas.
- **Risk**: Medium — cerca de 100 arquivos; os testes que comparam texto apontam o que faltou.
- **Dependencies**: T18

### T20 — "IA de Fallback" no alerta, na validação e nos logs
- **Files**: `app/Mail/AiFallbackAlertMail.php`, `resources/views/mail/ai-fallback-alert.blade.php`, `app/Http/Requests/Api/Integrations/AiFallbackRequest.php`, `app/Services/Ai/AiFallbackAlerter.php`, `tests/Feature/Api/Integrations/AiFallbackTest.php` e o teste do alerta, se houver outro
- **Change**: assunto e corpo do e-mail, mensagens de validação e de log passam de "reserva" para "IA de Fallback"; o corpo deixa de citar o nome antigo da IA e do sistema (usa `config('app.name')` e `config('services.n8n.ai_name')`). Os testes mandam `feature: ai`. A rota, as regras e o código 202 não mudam. A "reserva" da transcrição de áudio e o "polling de reserva" do Reverb ficam como estão.
- **Covers**: RF-14 (texto visível e rota), UI-05, CT-01
- **Tests**: `AiFallbackTest.php` — a rota responde 202 como antes; assunto e corpo contêm "IA de Fallback" e não contêm "reserva"; `feature` de até 60 caracteres aceito, 61 recusado.
- **Risk**: Low
- **Dependencies**: T18 (arquivos disjuntos de T19: esta tarefa é dona da view `ai-fallback-alert.blade.php` e do `AiFallbackAlertMail.php`)

### T21 — Prompt genérico e documentos da IA
- **Files**: `docs/ia/prompt.md`, `docs/ia/workflow.json`, `docs/ia/workflow.md`, `tests/Feature/Docs/AiWorkflowJsonTest.php`
- **Change**: o prompt vira um modelo genérico de qualificar o lead e entregar à equipe: saem "Veículos e fretamento", "Shows, eventos e estádios", "Só transfer", as regras de preço, vaga e reserva de transfer e o passo de reserva na conversa; os exemplos passam a um negócio neutro. `## Conhecimento ensinado pela equipe` e `## Dados desta conversa` continuam uma vez cada, nessa ordem. O `workflow.md` descreve o passo do provedor acionado na falha como "IA de Fallback" e manda `feature: ai`; nenhum nome de workflow, de empresa ou de número real. O nó do prompt continua idêntico ao bloco de `prompt.md`. Os testes de documentação são ajustados ao texto novo, não apagados.
- **Covers**: RF-14, RF-15 (os três documentos da IA), RF-04, RF-08, RF-10
- **Tests**: `AiWorkflowJsonTest.php` — exatamente 1 linha iniciada por cada marcador, o do conhecimento antes; as três seções de transfer ausentes; igualdade byte a byte prompt ↔ nó; `feature` enviado a `ai-fallback` diferente de `bela`.
- **Risk**: Medium — reescrita de 396 linhas de prompt amarrada a um JSON de 1.723 linhas.
- **Dependencies**: T19, T20

### T22 — Nome do sistema por `app.name`, marca em texto e raiz do `s3` derivada
- **Files**: `config/app.php`, `.env.example`, `config/filesystems.php`, `config/filament.php` (comentário), `app/Providers/Filament/AdminPanelProvider.php`, `public/images/lara-atende-logo.png`, `public/images/lara-atende-icon.png` (apagar), `public/favicon.ico`, `public/favicon.svg`, `public/apple-touch-icon.png`, `app/Mail/RefusedWhatsappNumberMail.php`, `app/Mail/AiFallbackAlertMail.php` (prefixo do assunto), `resources/views/mail/refused-whatsapp-number.blade.php`, `app/Actions/Atendimento/ReceiveWhatsappMessage.php` e `app/Actions/Contacts/HarvestEmailsFromConversation.php` (`sender_name` das notas de alerta), `app/Livewire/Simulator/StartSimulationForm.php` (comentário); testes `tests/Feature/Config/S3DiskTest.php`, `tests/Feature/Filament/AdminPanelLayoutTest.php` e os cerca de 20 que citam "Lara Atende"
- **Change**: padrão de `app.name` e `APP_NAME` vira `Lara.IA`; a raiz do disco `s3` passa a `Str::slug(config('app.name'))` (com o padrão, `laraia`); o painel deixa de chamar `brandLogo`/`brandLogoHeight` e mostra `brandName` de `config('app.name')`; as duas imagens são apagadas e o favicon aponta para um ícone neutro sem a marca antiga; assuntos de e-mail e `sender_name` das notas de sistema usam `config('app.name')`.
- **Covers**: RF-10, UI-05, RNF-04
- **Tests**: `S3DiskTest.php` — a raiz do disco é derivada de `app.name` (valor de teste trocado); `AdminPanelLayoutTest.php` — título e marca mostram o valor de teste; teste de configuração — sem `APP_NAME`, `config('app.name')` é `Lara.IA`; `find public -iname '*lara-atende*'` devolve 0 linhas; `npm run build` conclui.
- **Risk**: Medium — a raiz do `s3` muda de `lara-atende` para a derivada; sem produção neste repositório, mas o bucket local do dono passa a ser lido em outra pasta.
- **Dependencies**: T21

### T23 — Esquema inicial consolidado
- **Files**: `database/migrations/*` (os 54 arquivos restantes são substituídos por um arquivo por tabela, mais as três do framework e uma migration final de conteúdo inicial), `app/Support/InitialContent.php`, `tests/Feature/Support/InitialContentTest.php`, `tests/Feature/Database/ConsolidatedSchemaTest.php` (novo)
- **Change**: reescrever as migrations com a forma final de cada tabela, sem `laratransfer_*`, `jetsales_*`, `is_legacy`, `legacy_kept_reason` e `contact_context`, mantendo tipo, padrão, nulabilidade, índices, FKs e restrições do que ficou: `conversations_open_has_stage`, unicidade de `contact_phones`, índice único `lower(title)` de `ai_knowledge`, extensão `unaccent`, tabelas do Spatie com `label`/`level`/`is_system`. Ordem dos arquivos respeita as FKs. A última migration chama `InitialContent::install()` fora da suíte (mantém a guarda `runningUnitTests()`), depois de todas as tabelas e colunas existirem; `install()` passa a marcar também a etapa que recebe a entrega da IA. As migrations `*_grant_*_permission`, `insert_disrespect_closing_reason` e as chamadas de preenchimento (`ContactBackfill`, `WhatsappBackfill`, `ContactEmailBackfill`, `AwaitingReplyBackfill`) deixam de existir nas migrations; os métodos `install*Permission` de `InitialContent` saem se nenhum teste os cobre como comportamento. A recriação do banco local é passo do dono (ver "Rollout e passos do dono"); o executor valida só pela suíte, que recria o banco `testing`.
- **Covers**: RF-11, RF-12, RF-03, RNF-06
- **Tests**: `ConsolidatedSchemaTest.php` — nenhuma coluna ou tabela com `laratransfer`, `jetsales` ou `legacy` no nome (consulta a `information_schema`); existem `conversations_open_has_stage`, o índice único de `contact_phones` e a extensão `unaccent`; `InitialContent::install()` sobre o esquema consolidado termina sem erro, deixa 0 usuários e o conteúdo de sistema; a última migration em ordem de nome é a de conteúdo inicial. A suíte inteira passa sem mudança nas factories.
- **Risk**: High — todo o esquema é reescrito; diferença de tipo ou padrão só aparece onde há teste.
- **Dependencies**: T22

### T24 — Reescrever `docs/dominio.md` e `docs/notas-e-times.md`
- **Files**: `docs/dominio.md`, `docs/notas-e-times.md`
- **Change**: descrever o sistema como ficou: sem LaraTransfer, JetSales, legado, nome da empresa, nome antigo do sistema e da IA; a IA citada como "a IA" e o produto pelo papel ("o sistema") ou pelo nome de `app.name`.
- **Covers**: RF-15, RF-04, RF-08, RF-10
- **Tests**: nenhum teste lê estes arquivos; conferência pelos `grep` de RF-01, RF-02, RF-04, RF-08 e RF-10 restritos aos dois arquivos, com 0 linhas.
- **Risk**: Low
- **Dependencies**: T23

### T25 — Reescrever `docs/api-n8n.md` e `docs/envio-whatsapp.md`
- **Files**: `docs/api-n8n.md`, `docs/envio-whatsapp.md`
- **Change**: `docs/api-n8n.md` descreve exatamente as seis rotas de CT-01 conforme `.spec/features/fase-0-fundacao/openapi.yaml` (chave `ai`, sem `contact_context`, `feature: ai` no exemplo de `ai-fallback`). `docs/envio-whatsapp.md` perde a regra do prefixo de telefone no nome do modelo, a conta dividida com o AppTransfer, números reais e o legado.
- **Covers**: RF-15, CT-01, UI-04, RF-19
- **Tests**: conferência pelos mesmos `grep`, com 0 linhas; a lista de rotas do documento é igual à de `routes/api.php`.
- **Risk**: Low
- **Dependencies**: T23 (arquivos disjuntos de T24)

### T26 — Reescrever os guias de `docs/agents/`
- **Files**: `docs/agents/architecture.md`, `api_contracts.md`, `data_model.md`, `domain_rules.md`, `project_overview.md`, `tech_stack.md`, `dependencies.md`, `coding_guidelines.md`
- **Change**: editar à mão para refletir o código depois da fase: diretórios, contagens, comandos `ai:*`, agenda de CT-02, tabela de permissões sem `ver_legado`, integrações sem LaraTransfer, raiz do `s3` derivada, contrato da API com a chave `ai`, modelo de dados do esquema consolidado.
- **Covers**: RF-16
- **Tests**: `grep` de RF-01, RF-02, RF-04, RF-08 e RF-10 em `docs/agents`, com 0 linhas.
- **Risk**: Low
- **Dependencies**: T24, T25

### T27 — `CLAUDE.md`, `AGENTS.md` e auditoria final de aceite
- **Files**: `CLAUDE.md`, `AGENTS.md`, e qualquer arquivo em que a auditoria ache sobra
- **Change**: `CLAUDE.md` mantém as quatro regras absolutas do dono (nenhum comando que apague ou recrie dados; nenhum acesso a produção; git sem commit na `main`, sem `merge`/`push` sem autorização, sem comando destrutivo; n8n restrito a um único workflow, o de `N8N_WORKFLOW_NAME`) e, dos padrões técnicos, os oito que valem: Actions como contrato, policies por permissão, telefone canônico, horário por `LocalTime`, tempo real pelos observers, um corte de layout em `lg`, upload com `preventFilePathTampering`, regra das aspas duplas no `x-data` do campo. Saem ecossistema, repositórios irmãos, usuários fixos, legado, LaraTransfer e o histórico de pedidos. `AGENTS.md` perde as menções particulares e aponta para `docs/ia/`. Depois, rodar a auditoria: todos os `grep` e `find` de RNF-05, RF-01, RF-02, RF-04, RF-08, RF-09, RF-10, RF-16 e RF-19; `git diff --diff-filter=D --name-only c0ef930 -- tests` conferido contra RF-17; `grep` de `skip`/`todo` sem linha nova; `npm run build`; os três portões. Sobra encontrada é corrigida nesta tarefa.
- **Covers**: RF-16, RF-17, RF-19, RNF-01 a RNF-08
- **Tests**: a suíte inteira, PHPStan e Pint; os comandos de auditoria listados, todos com 0 linhas.
- **Risk**: Medium — é a última rede; o que escapar daqui fica no repositório.
- **Dependencies**: T26

## Execution Phases
| Phase | Tasks | Parallel-safe? |
|-------|-------|----------------|
| 1 — Documentação particular removida | T01 | Sim (tarefa única) |
| 2 — Foto do contato fora | T02, T03 | Sim (arquivos disjuntos; portão só no fim da fase) |
| 3 — Marketing → Público genérico | T04, T05 | Não (T04 antes de T05: a exportação recebe o filtro da tela) |
| 4 — Telas do LaraTransfer fora | T06, T07 | Não (T06 antes de T07: `ContactDuplicates` é compartilhado) |
| 5 — Telefones e Simulador sem o ERP | T08 | Sim (tarefa única) |
| 6 — Integração LaraTransfer fora e união pelo menor id | T09 | Sim (tarefa única) |
| 7 — Legado fora | T10, T11 | Não (T10 antes de T11: os importadores usam o escopo) |
| 8 — JetSales fora | T12 | Sim (tarefa única) |
| 9 — Conteúdo inicial sem usuários e seeder de exemplo | T13, T14 | Não (T13 antes de T14) |
| 10 — Textos e dados da empresa | T15, T16 | Sim (arquivos disjuntos) |
| 11 — Identificadores da IA | T17, T18 | Não (T17 antes de T18: mesmos arquivos de `docs/ia`) |
| 12 — Nome visível da IA e IA de Fallback | T19, T20 | Sim (arquivos disjuntos) |
| 13 — Prompt genérico e documentos da IA | T21 | Sim (tarefa única) |
| 14 — Nome do sistema | T22 | Sim (tarefa única) |
| 15 — Esquema inicial consolidado | T23 | Sim (tarefa única) |
| 16 — Documentos reescritos | T24, T25 | Sim (arquivos disjuntos) |
| 17 — Guias dos agentes e auditoria final | T26, T27 | Não (T26 antes de T27: a auditoria confere `docs/agents`) |

Cada fase é uma sessão autônoma do `ralph.sh`, seguida da suíte inteira e de um commit; por isso toda fase termina com suíte, PHPStan e Pint verdes, e a ordem vai dos consumidores para o núcleo (telas antes da integração, importadores antes do escopo, código antes do esquema).

## Contracts emitted
| Artifact | Path | RFs covered | Compatibility |
|---|---|---|---|
| OpenAPI 3.1 da API `integrations` | `.spec/features/fase-0-fundacao/openapi.yaml` | CT-01, RF-01 (sai `contact_context`), RF-14 (`feature` de `ai-fallback`), RF-18 (o resto igual) | Não havia contrato em arquivo no repositório (nenhum `openapi.yaml`, `*.proto` ou `asyncapi.yaml`); comparado com `docs/agents/api_contracts.md` e com o código. Duas quebras declaradas e autorizadas pela SPEC na resposta com histórico: sai `contact_context`, `bela` vira `ai`. Demais rotas, corpos e códigos iguais. |

CT-02 (nomes dos comandos da agenda) e CT-03 (formato do CSV) não são interface REST, gRPC nem de eventos; ficam descritos nas tarefas T17 e T05, sem artefato próprio.

## Risks
| Risk | Blast radius | Mitigation | Rollback |
|------|-------------|------------|----------|
| O banco local do dono fica incompatível com as migrations consolidadas (T23): `migrate` tenta criar tabelas que já existem | Só o ambiente local; não há produção para este repositório | O executor não roda `migrate` no banco local; valida pela suíte (banco `testing`). O comando de recriação é entregue ao dono | `git revert` do commit da fase 15 devolve as 54 migrations |
| O `migrate` real em banco vazio fora da suíte não é exercitado pelo executor (a migration de conteúdo tem a guarda `runningUnitTests()`) | RF-11 e RNF-06 provados em duas metades | `ConsolidatedSchemaTest` roda `InitialContent::install()` sobre o esquema que o `RefreshDatabase` acabou de criar; o dono confirma no primeiro `migrate:fresh --seed` | Corrigir a migration apontada pelo erro; nada foi publicado |
| Diferença de tipo, padrão ou índice entre o esquema antigo e o consolidado | Qualquer tela ou Action sem teste da coluna | Reescrever tabela por tabela somando as migrations de origem; RF-12 proíbe mexer nas factories; revisar `git diff` das colunas por tabela | `git revert` da fase 15 |
| A regra de quem fica na união muda (T09) | União de contatos e tudo que ela carrega (conversas, e-mails, números) | Mudança só em `MergeContacts`; teste nas duas ordens de argumento e de cada recusa mantida; ordem das travas intocada | `git revert` da fase 6 |
| `Conversation` perde o escopo global `NotLegacy` (T11) | Toda consulta de conversas | Tirar só o `withoutGlobalScope(NotLegacy::class)`; manter `NotSimulated`; a suíte cobre lista, quadro, histórico e API | `git revert` da fase 7 |
| `prompt.md` e `workflow.json` divergem em edição manual (T03, T18, T21) | Documentação do fluxo e o comando `ai:publish-workflow` | O teste de igualdade byte a byte fica; editar o bloco do prompt e copiar para o nó na mesma tarefa | `git revert` da fase correspondente |
| Chave de configuração renomeada pela metade (`services.bela` → `services.ai`, T17) | Horário de atendimento, alerta de IA sem responder, fechamento por silêncio | `grep -rn "services.bela\|BELA_"` com 0 linhas como critério; testes que leem a configuração | `git revert` da fase 11 |
| O `.env` local do dono continua com `BELA_*`, sem `N8N_WORKFLOW_NAME` e com o `APP_NAME` antigo | Ambiente local: alerta sem destinatário, título antigo, raiz do `s3` derivada do nome antigo | Lista de passos do dono abaixo; o executor nunca lê nem edita o `.env` | O dono ajusta as variáveis |
| A raiz do disco `s3` muda (T22) | Arquivos de mídia e de mensagens rápidas já gravados em `lara-atende/` no bucket local | Sem produção nesta fase; registrado como passo do dono | Voltar `APP_NAME` ou mover a pasta no bucket |
| Teste apagado por engano junto com o que saiu (RF-17) | Cobertura das partes mantidas | Lista fechada de testes apagados nas tarefas T02, T06, T08 a T12; auditoria com `git diff --diff-filter=D` na T27 | Restaurar o arquivo do commit `c0ef930` |
| Fase grande demais para uma sessão (fases 6, 7, 12 e 15) | A sessão do `ralph.sh` termina com a suíte vermelha | As fases já estão divididas por consumidor; se uma falhar, dividir a fase no `PHASES.md` mantendo a ordem das tarefas | Repetir a fase; nada é enviado ao remote |

### Rollout e passos do dono

Nenhum destes passos é tarefa do executor. Sem deploy: este repositório não tem produção.

1. Antes de rodar o `ralph.sh`: a árvore de trabalho tem mudanças sem commit (`docs/superpowers/specs/2026-12-18-produto-saas-fase-0-descricao.md`, `package-lock.json`, `.spec/`, `docs/agents/`). Decidir se entram num commit próprio na `feature/fundacao`, para não se misturarem ao commit da fase 1.
2. Depois da fase 11: no `.env` local, renomear `BELA_GOOGLE_REVIEWS_URL`, `BELA_BUSINESS_HOURS`, `BELA_SILENCE_HOURS`, `BELA_REPLY_ALERT_MINUTES` e `BELA_REPLY_ALERT_EMAILS` para `AI_*`, e criar `N8N_WORKFLOW_NAME` se for usar `ai:publish-workflow`. Apagar as `LARATRANSFER_*`.
3. Depois da fase 14: conferir `APP_NAME` no `.env` local; a raiz do disco `s3` passa a derivar dele.
4. Depois da fase 15, para recriar o banco local com o esquema consolidado (apaga os dados locais; só o dono roda):

   ```bash
   vendor/bin/sail artisan migrate:fresh --seed
   ```

   Resultado esperado em `APP_ENV=local`: `admin@example.com` (senha `password`) como Super Admin e os atendentes de exemplo.
5. Quando houver um workflow do n8n para este produto: ajustar nele a leitura de `ai.*` no lugar de `bela.*`, tirar `contact_context` e mandar `feature: ai` para `ai-fallback`. O repositório só ajusta a cópia em `docs/ia/`.
6. Merge e push continuam sendo decisão do dono, por escrito.

## Open Questions
- **Telefone de quem era cliente no formulário de Contatos (T07).** Hoje o telefone de cliente só muda pela Action `ChangeContactPhone` (guarda o número antigo em `contact_phones`), e o de quem não é cliente é gravado direto pelo formulário. Sem a marca de cliente, o plano manda todo mundo pelo caminho de quem não é cliente, que é o comportamento atual da maioria e é o que UI-01 pede ("editável para quem tem a permissão de editar o contato"). A alternativa (todo telefone pelo `ChangeContactPhone`) seguiria melhor a regra de arquitetura "regra de negócio na Action", mas exigiria a permissão `unir_contatos` de quem hoje edita livremente, o que muda comportamento (RF-18). Impacto: se o dono preferir a alternativa, a T07 muda de tamanho e de testes.
- **Classes de preenchimento usadas só por migrations (T23).** `ContactBackfill`, `WhatsappBackfill` e `ContactEmailBackfill` só são chamadas por migrations que somem na consolidação, mas têm testes próprios, e RF-17 só deixa apagar teste de elemento removido por RF-01, RF-02, RF-03, RF-05 ou UI-02. O plano mantém as três classes e os testes (só sem as referências a legado e JetSales). Apagá-las deixaria o código mais limpo, mas precisa de autorização para apagar os testes. O mesmo vale para os métodos `install*Permission`, `installAiHandoffStage` e as constantes `OLD_POSITIONS`/`OLD_COLORS` de `InitialContent`, se `InitialContentTest` os cobrir.
- **Dependências de pacote que só serviam à importação do JetSales (T12).** Se alguma biblioteca do `composer.json` (leitura de planilha, por exemplo) só era usada por `app/Support/JetSales`, ela fica órfã. O plano não a remove: mexer em `composer.json`/`composer.lock` não está na SPEC e pede instalação. Impacto: nenhum no aceite; fica uma dependência sem uso.
- **Campos do pedido de `POST /whatsapp/inbound` no contrato.** A SPEC diz só que os corpos de pedido "ficam iguais". O `openapi.yaml` descreve os campos da Meta que o código lê e o fixture usa (`metadata`, `contacts`, `messages` com seus tipos, `statuses`), mas só `messages[].id`, `messages[].from` e `messages[].type` são validados pelo `WhatsappInboundRequest`. Os campos de `statuses[]` e de `messages[].contacts[]` foram descritos pelo formato da Meta, sem RF que os liste; não é requisito inventado, é registro de lacuna.
- **Favicon neutro (T22).** A SPEC pede "um ícone neutro, sem a marca antiga" e não diz qual. O plano assume que `public/favicon.ico`, `favicon.svg` e `apple-touch-icon.png` podem ser usados se forem os do esqueleto do Laravel; se carregarem a marca antiga, o executor troca por um SVG simples com a inicial do produto. Impacto só visual.
- **Aviso de arquitetura.** As referências `docs/agents/*.md` descrevem o ponto de partida e são reescritas na T26; entre a fase 2 e a fase 16 elas ficam desatualizadas em relação ao código. O executor de cada fase deve confiar no código e neste plano quando houver divergência.

## Assumptions
- As colunas removidas por RF-01 e RF-02 são todas nulas ou têm padrão, então o código pode deixar de usá-las antes de o esquema perdê-las — conferido em `database/migrations/2026_11_10_110000`, `2026_11_11_100000`, `2026_11_27_110000` e `2026_12_08_100200`; `legacy_kept_reason` e `contact_context` [UNVERIFIED] quanto à nulabilidade (a T02 e a T11 conferem ao abrir as migrations `2026_11_12_130000` e `2026_10_19_100000`).
- As migrations de conteúdo não rodam na suíte (`app()->runningUnitTests()`, conferido em `2026_10_16_200100_insert_initial_content.php`) e os testes instalam papéis por `loginAs()` em `tests/Pest.php`; a consolidação mantém essa guarda.
- O PHPStan analisa `app/`, `bootstrap/app.php`, `config/`, `database/` e `routes/` (conferido em `phpstan.neon`); `tests/` fica fora, então erro de tipo em teste só aparece ao rodar a suíte.
- O `ralph.sh` roda numa máquina com o Sail de pé, e os portões usam `vendor/bin/sail test --compact` [UNVERIFIED: o script não está no repositório].
- O `ralph.sh` faz o commit de cada fase na branch atual (`feature/fundacao`) e não faz `push` [UNVERIFIED]; as restrições de git estão escritas em cada fase do `PHASES.md`.
- Não existe `README.md` na raiz (conferido); `composer.json`, `package.json`, `compose.yaml`, `lang/`, `.github/` e `bootstrap/` não trazem nenhum dos termos proibidos (conferido por `grep`).
- O `grep -riw transfers` de RF-04 pega também o verbo inglês em comentários e nomes de teste (por exemplo `app/Actions/Atendimento/SendAgentMessage.php:34` e `tests/Feature/Actions/TransferConversationTest.php`); o plano os reescreve, sem tocar em "transferir"/"transferência" nem nos identificadores `TransferConversation` e `meta.note = transfer`.
- A entrada `/admin` pode responder com redirecionamento para Atendimento; o critério de RF-13 ("as quatro respostas têm HTTP 200") é lido como: login feito, e as páginas de entrada (seguindo o redirecionamento), Atendimento, Chat e Marketing → Público respondem 200 [UNVERIFIED: depende de `homeUrl` e da rota raiz do painel].
- Os nomes `lara_sidebar_collapsed_by_default`, `window.laraEmoji`, `window.laraPdf`, `window.laraRecorder`, `lara-fullbleed` e `--lara-chrome-h` (28 arquivos) não são pegos por nenhum critério e ficam como estão; renomeá-los é opcional na SPEC e não está neste plano.
- `AGENTS.md` deste repositório tem trechos particulares escritos à mão (6 menções à IA pelo nome antigo), apesar de o `CLAUDE.md` dizer que ele é gerado pelo Laravel Boost; a T27 o edita à mão, como RF-16 manda, e um `boost:update` futuro pode reescrevê-lo.
