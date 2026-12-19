# SPEC: fase-0-fundacao

## Metadata
- Source: developer description via /plan (`docs/superpowers/specs/2026-12-18-produto-saas-fase-0-descricao.md`, seção "Descrição (colar no `/plan`)" até "Depois do `/plan`"; contexto em `docs/superpowers/specs/2026-12-18-produto-saas-roteiro-design.md`)
- Service: lara-ia-br (monólito Laravel 13 + Filament 5 + Livewire, cópia do Lara Atende; ponto de partida no commit `c0ef930`)
- Tier: complete
- Version: 1.1
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md`

## Context

Este repositório é uma cópia do Lara Atende, sistema de atendimento ao cliente por WhatsApp feito sob medida para uma empresa de transfers (Seu Transfer). Ele vai virar um produto por assinatura para qualquer empresa. Nesta primeira fase, o objetivo é **remover tudo o que é particular da Seu Transfer e deixar o sistema rodando, com a suíte de testes verde, como um atendimento genérico de uma empresa só**. Nenhuma funcionalidade nova. Separação por empresa, configurações por empresa, cadastro e cobrança são fases posteriores e não entram aqui.

Correções do desenvolvedor sobre o texto da descrição, já incorporadas:

1. No critério do `grep`, o termo `bela` é conferido como palavra inteira (`grep -riw`), porque "tabela" e "estabelece" casariam como trecho.
2. No item 8, o nome visível padrão da IA é **"IA"** (decisão do dono em 2026-12-19; substitui "Assistente" e o "Agente de IA" cogitado antes).

Decisões do dono em 2026-12-19 (registradas em `.handoff/clarifier-answers.md`) que mudam a leitura literal da descrição:

1. A API `integrations/*` tem duas exceções declaradas ao "não mudar": o campo `contact_context` sai (RF-01) e a chave de topo `bela` vira `ai` (CT-01). O resto do contrato fica igual.
2. O provedor de IA acionado quando o principal falha e a rota `ai-fallback` ficam; o texto visível passa de "Reserva" para "IA de Fallback" (RF-14). O "passo de reserva" que a descrição manda tirar é só o de reserva de transfer na conversa.
3. O nome padrão do produto é `Lara.IA` (RF-10).
4. O usuário de exemplo do seeder é `admin@example.com`, Super Admin, acompanhado de atendentes inventados (RF-13).
5. O critério dos e-mails de exemplo foi afrouxado (RF-19) e a remoção de "transfer" como serviço ganhou critério de `grep` (RF-04).
6. O logo em imagem sai e o painel mostra o nome em texto (RF-10).
7. `CLAUDE.md`, `AGENTS.md` e `docs/agents/` são editados à mão pelo executor, e as regras absolutas do dono ficam (RF-16).

Regras de arquitetura que esta fase respeita (fonte: `docs/agents/architecture.md`, tabela "Layer responsibilities", e `docs/agents/domain_rules.md`):

- Regra de negócio fica em `app/Actions`, uma operação por classe com `handle()`, transação e trava de linha; `app/Filament` e `app/Livewire` só cuidam de tela e convertem `ConversationActionNotAllowed` em notificação. A mudança da regra da união (RF-06) é feita na Action, nunca na tela.
- Controllers de `app/Http/Controllers/Api/Integrations` validam a forma e serializam; a decisão de estado é delegada às Actions.
- Integrações externas ficam em `app/Services/<Nome>/` com interface, implementação real e implementação "não configurada"; a remoção do LaraTransfer (RF-01) tira a integração inteira, sem deixar a interface órfã.
- Autorização só em `app/Policies` por permissão (`App\Enums\Permission`) e nível, nunca por nome de papel; a permissão do legado sai junto com o menu (RF-02).
- `app/Jobs` não decide quem pode enviar; `app/Observers` e `App\Support\Realtime` avisam as telas depois do commit. Nada disso muda nesta fase (RF-18).
- `AGENTS.md` é gerado pelo Laravel Boost e guarda as convenções genéricas de Laravel, Pest e Pint.

Tamanho do que será tocado, medido no ponto de partida com `grep -ril` em `app`, `config`, `database`, `resources`, `routes`, `tests` e `docs`:

| Termo | Arquivos |
|---|---|
| `laratransfer` | 115 |
| `jetsales` | 105 |
| `legacy` | 102 |
| `lara atende` | 79 |
| `seu transfer` | 45 |
| `apptransfer` | 23 |
| `bela` (palavra inteira, `-w`) | 177 |

A suíte tem 213 arquivos `*Test.php`; 65 deles citam LaraTransfer, JetSales ou legado. O diretório `database/migrations` tem 55 migrations.

## AS IS — Estado atual

```mermaid
flowchart LR
  Equipe["Equipe no painel"] -->|"usa"| Painel["Painel Filament e Livewire<br/>título Lara Atende"]
  N8n["n8n"] -->|"POST e GET integrations"| Api["API integrations"]
  Painel -->|"chama"| Actions["app/Actions"]
  Api -->|"delega"| Actions
  Actions -->|"MergeContacts: fica o cliente do LaraTransfer"| Banco[("PostgreSQL<br/>55 migrations")]
  Actions -->|"consulta e grava"| LaraSvc["app/Services/LaraTransfer"]
  Agenda["Agenda routes/console.php"] -->|"laratransfer:sync-clients 02:30"| SyncLT["SyncLaraTransferClients"]
  Agenda -->|"bela:close-silent, bela:watch-replies, bela:abandon-simulations"| Actions
  SyncLT -->|"lê clientes"| LaraSvc
  LaraSvc -->|"HTTP"| ErpLT["LaraTransfer ERP"]
  JobPush["PushContactPhoneToLaraTransfer"] -->|"PATCH telefone"| LaraSvc
  CtxLT["ContactContext"] -->|"consulta cliente para a IA"| LaraSvc
  Import["Comandos de importação<br/>contacts:import-jetsales, legacy:import-jetsales, legacy:promote-open"] -->|"grava is_legacy e jetsales_data"| Banco
  Painel -->|"menu Legado"| LegacyRes["LegacyConversationResource"]
  LegacyRes -->|"lê legado"| Banco
  Painel -->|"filtros Cliente, Tipo de cliente, Já viajou"| Mkt["MarketingAudience"]
  Mkt -->|"CSV com 9 colunas"| Csv["MarketingEmailExport"]
  Migr["Migration insert_initial_content"] -->|"instala 5 usuários fixos"| Init["InitialContent"]
  Init -->|"grava"| Banco
  Cfg["config/services.php<br/>ai_name padrão Bela, blocos bela e laratransfer"] -->|"nome da IA"| Painel
  S3[("Disco s3<br/>raiz lara-atende")] -->|"arquivos"| Painel
```

O sistema atual liga o painel, a agenda e a entrada de mensagens à integração com o LaraTransfer (sincronização diária, correção de telefone, contexto do cliente para a IA) e carrega a importação e o menu do legado do JetSales. O conteúdo inicial cria cinco usuários fixos por migration, o nome "Bela" é o padrão da configuração e aparece escrito em rótulos, e "Lara Atende" está no nome do aplicativo e na raiz do disco `s3`. Todos os nós foram conferidos no código (ver as marcas `verified at` em RIGID).

## TO BE — Estado proposto

```mermaid
flowchart LR
  Equipe["Equipe no painel"] -->|"usa"| Painel["Painel Filament e Livewire<br/>título de app.name (alterado)"]
  N8n["n8n"] -->|"POST e GET integrations"| Api["API integrations (alterado)"]
  Painel -->|"chama"| Actions["app/Actions (alterado)"]
  Api -->|"delega"| Actions
  Actions -->|"MergeContacts: fica o de menor id"| Banco[("PostgreSQL<br/>esquema inicial consolidado (alterado)")]
  Agenda["Agenda routes/console.php (alterado)"] -->|"ai:close-silent, ai:watch-replies, ai:abandon-simulations"| Actions
  Painel -->|"filtros E-mail, UF, Conversou aqui, Origem"| Mkt["MarketingAudience (alterado)"]
  Mkt -->|"CSV com 6 colunas"| Csv["MarketingEmailExport (alterado)"]
  NEW_Schema["Esquema inicial consolidado (novo)"] -->|"cria tabelas e depois o conteúdo inicial"| Init["InitialContent (alterado)<br/>sem usuários"]
  Init -->|"grava etapas, motivos, permissões, papéis"| Banco
  Seeder["DemoSeeder (alterado)"] -->|"cria o administrador e os atendentes de exemplo em APP_ENV=local"| Banco
  Cfg["config/services.php (alterado)<br/>ai_name padrão IA"] -->|"nome da IA"| Painel
  S3[("Disco s3<br/>raiz derivada de app.name (alterado)")] -->|"arquivos"| Painel
  NEW_Docs["Documentação reescrita e prompt genérico (novo)"] -.->|"descreve"| Api
```

Saem do desenho, sem substituto, os nós `app/Services/LaraTransfer`, `SyncLaraTransferClients`, `PushContactPhoneToLaraTransfer`, `ContactContext` pelo LaraTransfer e o ERP (RF-01), os comandos de importação e o `LegacyConversationResource` (RF-02). "Painel (alterado)" realiza UI-01, UI-04, UI-05 e RF-10; "API integrations (alterado)" realiza RF-01, RF-08 e CT-01; "app/Actions (alterado)" realiza RF-06; "Agenda (alterado)" realiza RF-01 e RF-09; "MarketingAudience (alterado)" e "MarketingEmailExport (alterado)" realizam UI-03 e RF-07; "NEW_Schema" e "PostgreSQL (alterado)" realizam RF-11 e RF-12; "InitialContent (alterado)" e "DemoSeeder (alterado)" realizam RF-03 e RF-13; "config/services.php (alterado)" realiza RF-08 e RF-09; "Disco s3 (alterado)" realiza RF-10; "NEW_Docs" realiza RF-05, RF-14, RF-15 e RF-16.

## Scope

- **In**:
  - Remoção por inteiro da integração com o LaraTransfer, do JetSales e do legado, do conteúdo da Seu Transfer, da regra do prefixo de telefone no nome dos modelos do WhatsApp e da documentação particular (itens 1 a 5 da descrição).
  - Ajuste da união de contatos, de Marketing → Público, da IA de pré-atendimento (neutra, nome pela configuração, padrão "IA"), do nome do sistema, das migrations (esquema inicial consolidado) e de `CLAUDE.md` / `AGENTS.md` (itens 6 a 11).
  - Ajuste dos testes do que ficou e retirada dos testes do que saiu.
- **Out**:
  - Qualquer funcionalidade nova.
  - Separação por empresa, configurações por empresa, cadastro e cobrança (fases 1 a 6 do roteiro).
  - Mudança de comportamento em: quadro por etapas e por time, Chat (notas, mensagens rápidas, emoji, citação, contato de agenda, preview de PDF, áudio, anexos), transferência e fechamento, contatos (outros números, união fora do que o RF-06 muda, e-mails com alertas, lixeira), papéis e permissões, tempo real, layout de celular, números, modelos, janela por número e retomada, Conhecimento, Simulador, vigia de "sem resposta" e sino, a API `integrations/*` usada pelo n8n. Exceções declaradas na API, e só estas: o campo `contact_context` sai (RF-01) e a chave de topo `bela` passa a `ai` (CT-01).
  - Tela para escolher o nome da IA no painel, restrita ao Super Admin: pedido do dono (2026-12-19) para a fase de configurações. Nesta fase o nome vem só de `services.n8n.ai_name`.
  - Os dois documentos do produto SaaS (`docs/superpowers/specs/2026-12-18-produto-saas-fase-0-descricao.md` e `docs/superpowers/specs/2026-12-18-produto-saas-roteiro-design.md`), que contam a origem e ficam como estão.
  - A palavra "transferir" / "transferência" e os identificadores da operação de transferir conversa (por exemplo o valor `transfer` de `meta.note` e a Action de transferência): são do domínio genérico e ficam. O item 3 trata de "transfer" como o serviço de transporte da Seu Transfer.
  - Acesso a servidor de produção, ao n8n ou a qualquer workflow dele; alteração de dados em banco que não seja o de teste.

## RIGID (Non-Negotiable)

### Functional Requirements

- RF-01 [Ubiquitous]: O sistema não deve conter a integração com o LaraTransfer. Saem por inteiro:
  - o diretório `app/Services/LaraTransfer` (verified at app/Services/LaraTransfer/LaraTransferClient.php:1);
  - a Action `SyncLaraTransferClients` (verified at app/Actions/Contacts/SyncLaraTransferClients.php:1), o comando `laratransfer:sync-clients` (verified at app/Console/Commands/SyncLaraTransferClients.php:14) e o agendamento dele (verified at routes/console.php:15);
  - o job `PushContactPhoneToLaraTransfer` (verified at app/Jobs/PushContactPhoneToLaraTransfer.php:1);
  - `LaraTransferPhoneNotes` (verified at app/Support/LaraTransferPhoneNotes.php:1) e `LaraTransferSyncReport` (verified at app/Support/LaraTransferSyncReport.php:1);
  - os enums `LaraTransferClientType` e `LaraTransferPhoneIssue` (verified at app/Enums/LaraTransferClientType.php:1 e app/Enums/LaraTransferPhoneIssue.php:1);
  - a Action `RetryLaraTransferPhonePush` (verified at app/Actions/Contacts/RetryLaraTransferPhonePush.php:1);
  - as colunas `contacts.laratransfer_client_id`, `laratransfer_transfers`, `laratransfer_client_type`, `laratransfer_synced_at`, `laratransfer_phone_pending_at`, `laratransfer_phone_issue` e `laratransfer_phone_conflict_contact_id` (verified at app/Models/Contact.php:42-49);
  - os escopos `Contact::client()` e `Contact::recurringClient()` (verified at app/Models/Contact.php:172 e app/Models/Contact.php:203) e os demais escopos do model que leem `laratransfer_*`;
  - a origem `laratransfer` dos e-mails e dos contatos (verified at app/Enums/ContactEmailSource.php:33 e app/Enums/ContactSource.php:10);
  - a consulta de contexto do cliente feita para a IA pelo LaraTransfer (verified at app/Support/ContactContext.php:30) e, com ela, a "foto do contato" inteira: a classe `ContactContext`, a coluna `conversations.contact_context` (verified at database/migrations/2026_10_19_100000_add_ai_closure_and_contact_context_to_conversations_table.php:16) e o campo `contact_context` da resposta da API (verified at app/Http/Resources/Integrations/ConversationStateResource.php:64), inclusive as partes que não vinham do LaraTransfer (`kind`, `previous_conversations`; verified at app/Support/ContactContext.php:52-64). Saem os usos em `ReceiveWhatsappMessage`, `StartSimulation`, `ConversationController`, `ConversationThread`, `SimulationThread`, no model `Conversation`, no prompt e no `workflow.json`. A lista `previous` da API continua sendo a fonte do que o contato já conversou;
  - o bloco `laratransfer` de `config/services.php` (verified at config/services.php:94) e as variáveis `LARATRANSFER_*` de `.env.example` (verified at .env.example:98-102);
  - todas as telas, filtros, avisos e testes ligados a isso: pendência de telefone, "Possível duplicado" vindo da sincronização, telefone de cliente travado.
  - AC: `grep -ri laratransfer app config database resources routes tests docs .env.example`, excluídos os dois documentos do produto SaaS, devolve 0 linhas.
  - AC: `routes/console.php` não agenda nenhum comando com o prefixo `laratransfer:`.
  - AC: `grep -ri "contact_context\|ContactContext" app config database resources routes tests docs`, excluídos os dois documentos do produto SaaS, devolve 0 linhas.
  - AC: a resposta de `GET /api/integrations/conversations/{conversation}` não tem a chave `contact_context` e continua trazendo `previous` e `has_more_previous`.

- RF-02 [Ubiquitous]: O sistema não deve conter o JetSales nem o legado. Saem por inteiro:
  - os comandos `contacts:import-jetsales`, `legacy:import-jetsales` e `legacy:promote-open` (verified at app/Console/Commands/ImportJetSalesContacts.php:15, app/Console/Commands/ImportJetSalesLegacy.php:14 e app/Console/Commands/PromoteLegacyConversations.php:11) e as Actions `ImportJetSalesContacts`, `ImportJetSalesLegacy` e `PromoteLegacyConversations` (verified at app/Actions/Contacts/ImportJetSalesContacts.php:1 e app/Actions/Legacy/ImportJetSalesLegacy.php:1);
  - `config/jetsales.php` (verified at config/jetsales.php:4) e o diretório `app/Support/JetSales` (verified at app/Support/JetSales/LegacyCsv.php:1);
  - a coluna `conversations.is_legacy` (verified at app/Models/Conversation.php:54), o escopo global `NotLegacy` (verified at app/Models/Scopes/NotLegacy.php:1 e app/Models/Conversation.php:75), `Conversation::withLegacy()` e `Conversation::legacyOnly()` (verified at app/Models/Conversation.php:200 e app/Models/Conversation.php:210);
  - as demais colunas do legado criadas pelas migrations: `jetsales_id`, `jetsales_status`, `jetsales_ticket_id`, `legacy_kept_reason` (verified at database/migrations/2026_11_11_100000_add_legacy_fields_to_conversations_and_messages.php:1 e database/migrations/2026_11_12_130000_add_legacy_kept_reason_to_conversations.php:1);
  - o Resource `LegacyConversations`, com o menu "Legado" e o endereço `legado` (verified at app/Filament/Resources/LegacyConversations/LegacyConversationResource.php:36-42), o componente `LegacyThread` (verified at app/Livewire/Legacy/LegacyThread.php:1) e a permissão `ver_legado` (verified at app/Enums/Permission.php:14);
  - a origem `jetsales` dos e-mails e dos contatos (verified at app/Enums/ContactEmailSource.php:31 e app/Enums/ContactSource.php:9);
  - `contacts.jetsales_data` e o uso do número do JetSales em `Contact::whatsappRecipient()` (verified at app/Models/Contact.php:254-268);
  - os testes e documentos correspondentes.
  - AC: `grep -ri` por `jetsales`, `legacy` e `is_legacy` em `app`, `config`, `database`, `resources`, `routes`, `tests` e `docs`, excluídos os dois documentos do produto SaaS, devolve 0 linhas.
  - AC: o menu lateral do painel não tem o item "Legado" e o endereço `/admin/legado` responde 404.
  - AC: para um contato com `wa_id` nulo, `Contact::whatsappRecipient()` devolve os dígitos de `contacts.phone`; com `wa_id` preenchido, devolve o `wa_id`.

- RF-03 [Ubiquitous]: O conteúdo inicial não deve criar nenhum usuário. `InitialContent` continua instalando etapas, motivos de fechamento, permissões e papéis de sistema; a lista de usuários fixos (verified at app/Support/InitialContent.php:45-51) e a instalação deles (verified at app/Support/InitialContent.php:210) saem.
  - AC: num banco novo, depois de `migrate`, a tabela `users` tem 0 linhas e as tabelas de etapas, motivos, permissões e papéis têm o conteúdo de sistema.

- RF-04 [Ubiquitous]: O repositório não deve conter nomes, e-mails, telefones, endereços nem textos que citem "Seu Transfer", "transfer" (o serviço de transporte), "AppTransfer" ou "LaraTransfer", em código, testes, views, seeders e documentação. Isso inclui os domínios de e-mail da empresa usados em configuração e testes (verified at config/marketing.php:16 e tests/Feature/Support/EmailExtractorTest.php:1) e os roteiros do `DemoSeeder` (verified at database/seeders/DemoSeeder.php:217).
  - AC: `grep -ri` por `seu transfer` e `apptransfer` em `app`, `config`, `database`, `resources`, `routes`, `tests` e `docs`, excluídos os dois documentos do produto SaaS, devolve 0 linhas.
  - AC: `grep -ri` por `seutransfer` e `penseon` nos mesmos diretórios, com a mesma exclusão, devolve 0 linhas.
  - AC: `grep -riwE "transfers|um transfer|o transfer|de transfer"` nos mesmos diretórios, com a mesma exclusão, devolve 0 linhas. Os textos de teste, das factories e do seeder que falavam de transfer passam a um negócio fictício neutro.

- RF-05 [Ubiquitous]: A documentação particular não deve existir no repositório: `docs/estado.md`, `docs/ecossistema.md`, `docs/importacao-jetsales.md`, `docs/virada-jetsales.md`, `docs/pagamento-conta-whatsapp-antiga.md`, `docs/marketing-brevo.md` (os seis verified at docs/, listagem do diretório) e todo o conteúdo de `docs/superpowers/plans/` e `docs/superpowers/specs/`, menos os dois documentos do produto SaaS.
  - AC: os seis arquivos não existem; `docs/superpowers/plans/` não tem nenhum arquivo; `docs/superpowers/specs/` tem exatamente os arquivos `2026-12-18-produto-saas-fase-0-descricao.md` e `2026-12-18-produto-saas-roteiro-design.md`.

- RF-06 [Event-Driven]: Quando dois contatos são unidos, o sistema deve manter o contato de menor id e absorver o outro. A recusa "os dois são clientes" (verified at app/Actions/Contacts/MergeContacts.php:88-89) deixa de existir. Outros números, troca de telefone, `contact_merges`, nota `phone_alert` e o corte da janela continuam como estão.
  - AC: a união de dois contatos válidos de ids `a` < `b` deixa existindo o de id `a`, apaga o de id `b` e grava uma linha em `contact_merges`, qualquer que seja a ordem dos argumentos.
  - AC: as demais recusas da união (o mesmo contato, as duas com conversa aberta, lixeira, simulação, principal que não é de nenhum dos dois) continuam lançando `ContactActionNotAllowed` com as mesmas mensagens do ponto de partida.

- RF-07 [Event-Driven]: Quando a exportação de e-mails de Marketing → Público é pedida, o sistema deve gerar o CSV com exatamente as colunas `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE`, nessa ordem. As colunas `CLIENTE`, `TIPO_CLIENTE` e `TRANSFERS` (verified at app/Support/MarketingEmailExport.php:21) saem. O nome do arquivo deixa de trazer `lara-atende` e os trechos `clientes-` / `nao-clientes-` (verified at app/Support/MarketingEmailExport.php:91) e passa a derivar do nome do produto (RF-10). As demais regras da exportação (UTF-8 com BOM, separador `;`, um endereço por linha, só e-mail ativo, sem quem recusou ofertas, `SMS` só na primeira linha do contato, proteção contra fórmula de planilha, filtro da tela aplicado) ficam iguais.
  - AC: a primeira linha do arquivo exportado é `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE` e toda linha tem 6 campos.
  - AC: o nome do arquivo não contém `lara-atende`, `clientes-` nem `nao-clientes-`.

- RF-08 [Ubiquitous]: O nome visível da IA deve vir sempre de `config('services.n8n.ai_name')` (verified at config/services.php:62), onde o nome aparece sozinho: autor da mensagem e da nota da IA, grupo de menu (hoje "Bela", verified at app/Filament/Pages/BelaSimulator.php:20-22), coluna da IA no quadro por time, assunto do e-mail de IA sem responder e sujeito dos eventos de conversa gravados pela IA. As frases que hoje levam artigo antes do nome ("Simulador da Bela", "Mensagens da Bela", "Nota da Bela", "Fazer a Bela responder", "Não foi possível acionar a Bela") passam a dizer "a IA" / "da IA", em texto fixo ("Simulador da IA", "Fazer a IA responder"). O texto "Bela" não aparece escrito em lugar nenhum. O valor padrão da configuração é `IA`.
  - AC: com `N8N_AI_NAME` ausente, `config('services.n8n.ai_name')` devolve `IA`.
  - AC: com `services.n8n.ai_name` trocado para um valor de teste, o grupo de menu, a coluna da IA no quadro por time, o autor das mensagens da IA, o assunto do e-mail de IA sem responder e os eventos de conversa gravados pela IA mostram o valor de teste.
  - AC: com o mesmo valor de teste, o rótulo do Simulador é "Simulador da IA" e o botão do Chat é "Fazer a IA responder", sem o valor de teste.
  - AC: `grep -riw bela app config database resources routes tests docs`, excluídos os dois documentos do produto SaaS, devolve 0 linhas.

- RF-09 [Ubiquitous]: Os identificadores de código com "Bela" devem ser renomeados para "Ai" / `ai:*`: classes, comandos e chaves de configuração. Isso inclui os comandos `bela:close-silent`, `bela:abandon-simulations`, `bela:watch-replies` e `bela:publish-workflow` (verified at app/Console/Commands/CloseSilentAiConversations.php:14, AbandonStaleSimulations.php:15, WatchAiReplies.php:19 e PublishBelaWorkflow.php:16), o agendamento deles (verified at routes/console.php:11-13), o bloco `bela` de `config/services.php` (verified at config/services.php:80), as variáveis `BELA_*` de `.env.example` (verified at .env.example:91-96), as classes `BelaSimulator`, `PublishBelaWorkflow` e `BelaReplyAlertRecipients` (verified at app/Filament/Pages/BelaSimulator.php:1, app/Console/Commands/PublishBelaWorkflow.php:1 e app/Support/BelaReplyAlertRecipients.php:1) e o diretório `docs/bela/` (verified at docs/bela/prompt.md:1), cujo caminho é citado em código e testes (verified at app/Console/Commands/PublishBelaWorkflow.php:65).
  - AC: `php artisan list` não mostra nenhum comando com o prefixo `bela:` e mostra `ai:close-silent`, `ai:abandon-simulations` e `ai:watch-replies`.
  - AC: `routes/console.php` agenda `ai:close-silent` e `ai:abandon-simulations` de hora em hora e `ai:watch-replies` a cada minuto sem sobreposição, com as mesmas frequências do ponto de partida.
  - AC: nenhum arquivo nem diretório sob `app`, `config`, `database`, `resources`, `routes`, `tests` e `docs` tem "bela" no nome (`find ... -iname '*bela*'` devolve 0 linhas).
  - AC: o comando de publicação do fluxo não traz escrito o nome de nenhum workflow do n8n (hoje "Lara-Atende-Bela", verified at app/Console/Commands/PublishBelaWorkflow.php:17-20). O nome esperado vem da variável de ambiente `N8N_WORKFLOW_NAME`, lida como as outras `N8N_*` do comando; `.env.example` traz só o nome da chave, sem valor.
  - AC: a trava pelo nome continua (verified at app/Console/Commands/PublishBelaWorkflow.php:57-59): com `N8N_WORKFLOW_NAME` ausente ou vazia o comando recusa sem chamar o n8n, e com o workflow remoto de nome diferente recusa sem alterar nada.

- RF-10 [Ubiquitous]: O nome do aplicativo, o título do painel, a pasta raiz do disco `s3` e os textos devem usar o nome do produto vindo de `config('app.name')`; nada escrito "Lara Atende". A raiz fixa `lara-atende` do disco `s3` (verified at config/filesystems.php:60) e o valor padrão `Lara Atende` de `app.name` (verified at config/app.php:16 e .env.example:1) saem. O valor padrão de `config('app.name')` e de `APP_NAME` em `.env.example` é `Lara.IA`. O logo em imagem sai: o painel deixa de usar `brandLogo` e mostra o nome em texto; as imagens `public/images/lara-atende-logo.png` e `public/images/lara-atende-icon.png` (verified at app/Providers/Filament/AdminPanelProvider.php:53-55) são apagadas e o favicon passa a ser um ícone neutro, sem a marca antiga.
  - AC: com `APP_NAME` ausente, `config('app.name')` devolve `Lara.IA`.
  - AC: `find public -iname '*lara-atende*'` devolve 0 linhas e `AdminPanelProvider` não chama `brandLogo`.
  - AC: `grep -ri "lara atende" app config database resources routes tests docs`, excluídos os dois documentos do produto SaaS, devolve 0 linhas.
  - AC: `grep -ri "lara-atende" app config database resources routes tests .env.example` devolve 0 linhas.
  - AC: com `app.name` trocado para um valor de teste, o título e a marca do painel mostram o valor de teste e a raiz do disco `s3` é derivada dele.

- RF-11 [Ubiquitous]: As migrations devem formar um esquema inicial consolidado: sem as colunas e tabelas removidas por RF-01 e RF-02, sem migrations de dados da Seu Transfer e com o conteúdo inicial instalado depois de todas as tabelas e colunas existirem. O defeito conhecido do ponto de partida deixa de existir: num banco vazio, `migrate` falha hoje em `2026_10_16_200100_insert_initial_content` com `column "notify_scope" of relation "users" does not exist` (verified at database/migrations/2026_10_16_200100_insert_initial_content.php:18; a coluna só nasce em database/migrations/2026_10_17_215126_add_notification_preferences_to_users_table.php:13).
  - AC: num banco vazio, `migrate` termina com código de saída 0.
  - AC: depois do `migrate`, o esquema não tem nenhuma coluna nem tabela com `laratransfer`, `jetsales` ou `legacy` no nome.
  - AC: depois do `migrate`, as restrições e índices do que ficou existem, entre eles a restrição `conversations_open_has_stage`, a unicidade de `contact_phones` e a extensão `unaccent`.

- RF-12 [Ubiquitous]: O esquema consolidado deve manter todas as tabelas e colunas usadas pelas partes que não mudam (RF-18), com os mesmos tipos, padrões e nulabilidade do ponto de partida.
  - AC: a suíte de testes das partes que não mudam passa contra o esquema consolidado sem alteração nas factories além da retirada de estados do que foi removido (por exemplo os estados `jetsales` e de cliente do LaraTransfer, verified at database/factories/ContactFactory.php:50-61).

- RF-13 [State-Driven]: Enquanto `APP_ENV` for `local`, o seeder deve criar um usuário administrador de exemplo com o papel de sistema Super Admin, e-mail `admin@example.com` e senha `password`, mais 2 ou 3 atendentes de exemplo com o papel de sistema Atendente, nomes inventados e e-mails em `example.com`, entre os quais as conversas de exemplo ficam distribuídas; fora de `local`, o seeder não cria usuário. O `DemoSeeder` deixa de procurar os usuários fixos por e-mail (verified at database/seeders/DemoSeeder.php:122-132).
  - AC: num banco novo, `migrate` seguido do seeder com `APP_ENV=local` deixa 1 usuário `admin@example.com` com o papel Super Admin e de 2 a 3 usuários com o papel Atendente, todos com e-mail em `example.com`; o mesmo com `APP_ENV` diferente de `local` deixa 0 usuários.
  - AC: depois do seeder em `local`, as conversas de exemplo com responsável estão distribuídas entre pelo menos 2 usuários.
  - AC: o administrador de exemplo entra no painel, vê o quadro (Atendimento), abre o Chat e abre Marketing → Público (`/admin/marketing/publico`, verified at app/Filament/Pages/MarketingAudience.php:61), e as quatro respostas têm código HTTP 200.

- RF-14 [Ubiquitous]: O prompt da IA em `docs/` deve ser um modelo genérico (qualificar o lead e entregar à equipe), sem regras de preço, vaga e reserva de transfer e sem o passo de reserva de transfer na conversa. O provedor de IA acionado quando o principal falha continua, com a rota `POST /api/integrations/ai-fallback` (verified at routes/api.php:12) e o passo correspondente do fluxo documentado (hoje "7. Reserva", verified at docs/bela/workflow.md:63-67); onde o texto visível ou a documentação o chamam de "reserva", passa a ser "IA de Fallback": assunto e corpo do e-mail de alerta (verified at app/Mail/AiFallbackAlertMail.php:22 e resources/views/mail/ai-fallback-alert.blade.php:1), mensagens de validação da rota (verified at app/Http/Requests/Api/Integrations/AiFallbackRequest.php:43), mensagens de log (verified at app/Services/Ai/AiFallbackAlerter.php:22) e os documentos da IA. A "reserva" da transcrição de áudio e o "polling de reserva" do Reverb são outro assunto e ficam como estão. Os marcadores de corte `## Dados desta conversa` e `## Conhecimento ensinado pela equipe` continuam aparecendo uma vez só como título (verified at docs/bela/prompt.md:341 e docs/bela/prompt.md:337).
  - AC: no arquivo do prompt, existe exatamente 1 linha iniciada por `## Dados desta conversa` e exatamente 1 linha iniciada por `## Conhecimento ensinado pela equipe`, e a segunda vem antes da primeira.
  - AC: o teste de documentação que confere os marcadores (hoje tests/Feature/Docs/BelaWorkflowJsonTest.php) continua existindo, com outro nome, e passa.
  - AC: o prompt não contém as seções de regras de transfer do ponto de partida ("Veículos e fretamento", "Shows, eventos e estádios", "Só transfer", verified at docs/bela/prompt.md:113-150).
  - AC: o documento do fluxo descreve o passo do provedor acionado na falha com o nome "IA de Fallback", e a rota `POST /api/integrations/ai-fallback` responde como no ponto de partida.
  - AC: o assunto do e-mail de alerta e o corpo dele contêm "IA de Fallback" e não contêm a palavra "reserva".
  - AC: o valor de `feature` que o fluxo documentado e os testes mandam para `ai-fallback` não é `bela` (hoje é, verified at tests/Feature/Api/Integrations/AiFallbackTest.php:39); o campo continua texto livre de até 60 caracteres.

- RF-15 [Ubiquitous]: Os documentos `docs/dominio.md`, `docs/api-n8n.md`, `docs/envio-whatsapp.md`, `docs/notas-e-times.md` e os do diretório da IA (hoje `docs/bela/`: `prompt.md`, `workflow.md`, `workflow.json`) devem ser reescritos sem as partes particulares, descrevendo o sistema como ele fica depois desta fase.
  - AC: os sete arquivos existem (os três da IA sob o diretório renomeado por RF-09) e passam nos critérios de `grep` de RF-01, RF-02, RF-04, RF-08 e RF-10.
  - AC: `docs/api-n8n.md` descreve as mesmas rotas de CT-01 e nenhuma outra.

- RF-16 [Ubiquitous]: O `CLAUDE.md` copiado, o `AGENTS.md` e os documentos de `docs/agents/` devem ser editados à mão pelo executor, na última tarefa da fase, para descrever o sistema como ele fica (o `/ai-context` é interativo e não roda na execução; o dono pode rodá-lo depois). O `CLAUDE.md` mantém as regras absolutas do dono (banco de dados e servidores, git, produção, n8n; a do n8n sem o nome de workflow do ponto de partida, apontando para o workflow de `N8N_WORKFLOW_NAME`) e, dos padrões técnicos, só os que continuam valendo: Actions como contrato, policies por permissão, telefone canônico, horário por `LocalTime`, tempo real pelos observers, um corte de layout em `lg`, upload com `preventFilePathTampering`, regra das aspas duplas no `x-data` do campo. Os documentos de `docs/agents/` (gerados pelo `/ai-context`, verified at docs/agents/architecture.md:3) devem refletir o código depois desta fase.
  - AC: `grep -riE "laratransfer|jetsales|seu transfer|apptransfer|lara atende" CLAUDE.md AGENTS.md` devolve 0 linhas, e `grep -iw bela CLAUDE.md AGENTS.md` devolve 0 linhas.
  - AC: `CLAUDE.md` cita os oito padrões técnicos listados acima.
  - AC: `CLAUDE.md` mantém as quatro regras absolutas: nenhum comando que apague ou recrie dados, nenhum acesso a servidor de produção, as regras de git (sem commit na `main`, sem `merge` nem `push` sem autorização, sem comando destrutivo) e a restrição do n8n a um único workflow.
  - AC: os arquivos de `docs/agents/` passam nos critérios de `grep` de RF-01, RF-02, RF-04, RF-08 e RF-10.

- RF-17 [Unwanted]: Se um teste do ponto de partida cobre comportamento que continua existindo, então ele não deve ser apagado: é ajustado e continua provando o mesmo comportamento. Só sai o teste do que foi removido por RF-01 a RF-05 e UI-02.
  - AC: para cada arquivo listado por `git diff --diff-filter=D --name-only c0ef930 -- tests`, o assunto do arquivo é um elemento removido por RF-01, RF-02, RF-03, RF-05 ou UI-02; nenhum arquivo de teste de assunto listado em RF-18 aparece nessa lista.
  - AC: nenhum teste é marcado como pulado ou incompleto (`skip`, `todo`, `markTestSkipped`, `markTestIncomplete`) para a suíte passar: `grep -rnE "->skip\(|->todo\(|markTestSkipped|markTestIncomplete" tests` não devolve linha nova em relação ao commit `c0ef930`.

- RF-18 [Ubiquitous]: O comportamento das partes a seguir deve ficar igual ao do ponto de partida, salvo onde citavam o que foi removido: quadro por etapas e por time; Chat (notas, mensagens rápidas, emoji, citação, contato de agenda, preview de PDF, áudio, anexos); transferência e fechamento; contatos (outros números, união fora do RF-06, e-mails com alertas, lixeira); papéis e permissões; tempo real; layout de celular; números, modelos, janela por número e retomada; Conhecimento; Simulador; vigia de "sem resposta" e sino; a API `integrations/*` usada pelo n8n, com as duas exceções declaradas (sai `contact_context`, RF-01; a chave `bela` vira `ai`, CT-01).
  - AC: os testes do ponto de partida que cobrem essas partes passam, com alterações restritas à retirada de referências ao que foi removido e à troca de nomes de RF-08, RF-09 e RF-10.
  - AC: o canal privado de tempo real continua sendo `atendimento` (verified at routes/channels.php:6).

- RF-19 [Ubiquitous]: O repositório não deve conter nenhum dado real: CPF, telefone, e-mail, endereço, link ou chave. Os dados de exemplo são inventados.
  - AC: o número de telefone usado como exemplo de prefixo de modelo no ponto de partida (verified at app/Filament/Resources/WhatsappTemplates/Schemas/WhatsappTemplateForm.php:19) não aparece em nenhum arquivo versionado fora dos dois documentos do produto SaaS.
  - AC: nenhum arquivo versionado contém valor de token, senha de serviço ou chave de API; `.env.example` tem as chaves de integração com valor vazio.
  - AC: nenhum e-mail em `app`, `config`, `database`, `resources`, `routes` e `tests` usa domínio da empresa removida (`seutransfer`, `penseon`) nem é endereço de pessoa real. Ficam os domínios inventados que o ponto de partida já usa (`exemplo.*`, `example.*`, `.test`) e os domínios de provedor de que os testes do detector de erro de digitação precisam (por exemplo `gmail.com`, `gmial.com`, `hotmail.com`, `hotmal.com`), sempre com a parte local inventada. Os usuários criados pelo seeder usam `example.com` (RF-13).

### UI Requirements

- UI-01 [Ubiquitous]: O painel não deve mostrar nenhuma tela, filtro, coluna, aviso ou botão do LaraTransfer: a pendência de telefone com "Tentar de novo", o aviso "Possível duplicado" vindo da sincronização, o telefone de cliente travado no formulário de Contatos e os filtros "Telefone pendente no LaraTransfer" e "Possível duplicado" de Contatos. O aviso de possível duplicado vindo do alerta de e-mail (`other_contact`) e a seção "Outros números" continuam.
  - AC: no formulário de Contatos, o campo Telefone é editável para quem tem a permissão de editar o contato, sem distinção por marca de cliente.
  - AC: o painel do cliente no Chat mostra a seção "Outros números" e não mostra faixa de pendência de telefone.

- UI-02 [Ubiquitous]: O painel não deve mostrar o menu "Legado", o histórico de legado nem a variante de cartão de legado no histórico do contato (verified at resources/views/components/chat/history-card.blade.php:8). O histórico do contato continua mostrando as conversas anteriores fechadas.
  - AC: o histórico do contato no Chat lista as conversas fechadas anteriores do contato e nenhum cartão com `data-history-variant="legacy"`.

- UI-03 [Ubiquitous]: A página Marketing → Público deve ter exatamente os filtros E-mail, UF, Conversou aqui e Origem, e o widget com exatamente os números "Contatos" e "Contatos com e-mail". Saem os filtros Cliente, Tipo de cliente e Já viajou (verified at app/Filament/Pages/MarketingAudience.php:167-203) e os números de clientes e os percentuais por tipo (verified at app/Filament/Pages/Widgets/MarketingAudienceStats.php:43-83). O filtro Origem não oferece `JetSales` nem `LaraTransfer`.
  - AC: a tabela da página tem 4 filtros, com as chaves `email`, `uf`, `talked` e `source`.
  - AC: o widget mostra 2 números, com os rótulos "Contatos" e "Contatos com e-mail".

- UI-04 [Ubiquitous]: O texto de ajuda do cadastro de modelos do WhatsApp não deve citar a regra do prefixo de telefone no nome do modelo nem trazer número de telefone de exemplo (verified at app/Filament/Resources/WhatsappTemplates/Schemas/WhatsappTemplateForm.php:19). Nenhuma validação, teste ou documento exige o prefixo.
  - AC: o texto de ajuda não contém a palavra "prefixo" nem sequência de 10 ou mais dígitos.
  - AC: um modelo com nome sem prefixo numérico é salvo sem erro de validação.

- UI-05 [Ubiquitous]: Os rótulos, títulos, mensagens e e-mails do painel não devem conter os textos "Bela", "Lara Atende", "Seu Transfer", "AppTransfer", "LaraTransfer" nem "JetSales"; onde havia o nome da IA entra o valor da configuração ou o texto fixo "a IA" / "da IA", conforme RF-08, e onde havia o nome do sistema entra o valor de RF-10.
  - AC: as views de `resources/views` (inclusive `resources/views/mail`) passam nos critérios de `grep` de RF-01, RF-02, RF-04, RF-08 e RF-10.

### Contracts

- CT-01: A API usada pelo n8n mantém, sob o prefixo `integrations` e o middleware `integration.secret` (verified at routes/api.php:10), as rotas e os métodos do ponto de partida (verified at routes/api.php:11-16):
  - `POST /api/integrations/whatsapp/inbound`
  - `POST /api/integrations/ai-fallback`
  - `GET /api/integrations/conversations/{conversation}`
  - `POST /api/integrations/conversations/{conversation}/ai-messages`
  - `POST /api/integrations/conversations/{conversation}/handoff`
  - `POST /api/integrations/conversations/{conversation}/close`

  Corpos de pedido, códigos de resposta e campos de resposta ficam iguais, com duas exceções declaradas, as duas na resposta de `GET /api/integrations/conversations/{conversation}`:
  - a chave de primeiro nível `contact_context` sai (RF-01);
  - a chave de primeiro nível `bela` (verified at app/Http/Resources/Integrations/ConversationStateResource.php:66-69) passa a se chamar `ai`, com os mesmos três campos: `name`, `google_reviews_url` (dado genérico da empresa, vindo da configuração, vazio por padrão) e `business_hours`. O prompt e o fluxo em `docs/` passam a usar `{{ai.name}}`, `{{ai.business_hours}}` e `{{ai.google_reviews_url}}` (hoje `{{bela.*}}`, verified at docs/bela/prompt.md:19).

  As exceções se justificam por não haver produção nem workflow publicado para este repositório. As demais chaves dessa resposta (`conversation`, `history`, `previous`, `has_more_previous`, `ai_messages`, `knowledge`, `now`) ficam iguais.
  - AC: a resposta com histórico tem a chave `ai` com exatamente os campos `name`, `google_reviews_url` e `business_hours`, e não tem as chaves `bela` nem `contact_context`.

- CT-02: Nomes de comando da agenda depois desta fase: `ai:close-silent` (de hora em hora), `ai:abandon-simulations` (de hora em hora), `ai:watch-replies` (a cada minuto, sem sobreposição) e `contacts:harvest-emails --open` (todo dia às 03:00 no fuso de `app.display_timezone`, sem sobreposição; verified at routes/console.php:14). Nenhum outro comando agendado.

- CT-03: Arquivo de exportação de Marketing → Público: CSV em UTF-8 com BOM, separador `;`, cabeçalho `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE`.

### Non-Functional Requirements

- RNF-01: A suíte de testes passa inteira: 0 falhas, 0 erros.
- RNF-02: PHPStan no nível 7 (verified at phpstan.neon:13) termina com 0 erros, sem `ignoreErrors`, sem baseline e sem anotação de supressão nova em relação ao commit `c0ef930`.
- RNF-03: Pint termina sem nenhum arquivo a corrigir.
- RNF-04: `npm run build` conclui com código de saída 0.
- RNF-05: A busca `grep -ri` por `laratransfer`, `jetsales`, `legacy`, `is_legacy`, `seu transfer`, `apptransfer` e `lara atende`, mais `grep -riw` por `bela` e `grep -riwE "transfers|um transfer|o transfer|de transfer"` (RF-04), em `app`, `config`, `database`, `resources`, `routes`, `tests` e `docs`, devolve 0 linhas fora dos dois documentos do produto SaaS.
- RNF-06: Num banco novo, `migrate` termina com código de saída 0 e deixa 0 usuários (RF-03, RF-11).
- RNF-07: Nenhum dado real no repositório: 0 ocorrências de CPF, telefone, e-mail, endereço, link ou chave reais (RF-19).
- RNF-08: Nenhuma funcionalidade nova: a fase não acrescenta rota, página, Action, comando, tabela nem permissão que não seja renomeação ou consolidação do que já existe no commit `c0ef930`. A variável `N8N_WORKFLOW_NAME` (RF-09) não conta como funcionalidade nova: tira do código um valor que já existia.

## FLEXIBLE (Implementation Suggestions)

- Ordem de trabalho sugerida, do que menos quebra para o que mais quebra: documentação particular (RF-05); LaraTransfer (RF-01, UI-01, UI-03, RF-07); JetSales e legado (RF-02, UI-02); união (RF-06); conteúdo e textos (RF-03, RF-04, UI-04, RF-19); renomeação da IA (RF-08, RF-09); nome do sistema (RF-10); migrations (RF-11, RF-12); seeder (RF-13); documentos reescritos e `CLAUDE.md` (RF-14, RF-15, RF-16). Suíte, PHPStan e Pint verdes ao fim de cada passo.
- Renomeações sugeridas: bloco `services.bela` para `services.ai`; variáveis `BELA_*` para `AI_*`; `BelaSimulator` para `AiSimulator`; `PublishBelaWorkflow` para `PublishAiWorkflow`; `BelaReplyAlertRecipients` para `AiReplyAlertRecipients`; diretório `docs/bela/` para `docs/ia/`; teste `BelaWorkflowJsonTest` para `AiWorkflowJsonTest`; grupo de menu "Bela" lido de `services.n8n.ai_name`.
- Raiz do disco `s3` e nome do arquivo de exportação: `Str::slug(config('app.name'))`; arquivo no formato `emails-<slug>-AAAA-MM-DD.csv`. Com o padrão `Lara.IA` o slug sai `laraia`. Trocar o nome do produto depois muda a raiz do disco; nesta fase não há produção, então fica só o registro.
- Valor de `feature` enviado a `ai-fallback` pelo fluxo documentado e pelos testes: `ai`.
- Migrations: um arquivo por tabela com a forma final das colunas, mais uma migration final que chama `InitialContent::install()`; as migrations `*_grant_*_permission.php` e `insert_disrespect_closing_reason` somem dentro do conteúdo inicial, e os métodos `install*Permission` de `InitialContent` que só existiam para elas podem sair. Como o Pest usa `RefreshDatabase` no banco `testing`, o esquema consolidado é exercitado pela própria suíte.
- `InitialContent`: as posições e cores históricas das etapas (constantes de migração de dados antigos) podem ser retiradas se nenhuma migration restante as usa.
- `ContactSource` e `ContactEmailSource` ficam com `whatsapp`, `manual`, `simulation` e com `manual`, `conversation`, respectivamente.
- `ContactDuplicates` passa a considerar só o aviso de e-mail `other_contact`.
- Para o histórico do contato, `contactConversations` e `previousOf` perdem só o `withoutGlobalScope(NotLegacy::class)`; o escopo `NotSimulated` fica.
- `DemoSeeder`: criar o administrador e os atendentes de exemplo com a factory e os papéis de sistema, e reescrever os roteiros de conversa com um negócio fictício neutro.
- A chave `lara_sidebar_collapsed_by_default` do `localStorage` e os nomes `window.laraEmoji`, `window.laraPdf`, `lara-fullbleed` e `--lara-chrome-h` não são pegos pelo critério do `grep` ("lara atende"); renomeá-los é opcional e, se feito, deve ser em todos os pontos de uma vez (script, tema, views e testes de texto do script).

## Acceptance Criteria Summary

| ID | Criterion | Testable? |
|----|-----------|-----------|
| RF-01 | `grep -ri laratransfer` nos diretórios auditados e em `.env.example` devolve 0 linhas; agenda sem `laratransfer:`; `contact_context` e `ContactContext` ausentes do código e da resposta da API | Sim |
| RF-02 | `grep -ri` por `jetsales`, `legacy`, `is_legacy` devolve 0 linhas; `/admin/legado` responde 404; `whatsappRecipient()` usa `wa_id` ou `phone` | Sim |
| RF-03 | Banco novo depois de `migrate` tem 0 usuários e o conteúdo de sistema | Sim |
| RF-04 | `grep -ri` por `seu transfer`, `apptransfer`, `seutransfer`, `penseon` devolve 0 linhas; `grep -riwE "transfers\|um transfer\|o transfer\|de transfer"` devolve 0 linhas | Sim |
| RF-05 | Os 6 documentos e o histórico de `docs/superpowers/` não existem; restam os 2 documentos do produto SaaS | Sim |
| RF-06 | União mantém o de menor id; recusa "os dois são clientes" não existe; demais recusas iguais | Sim |
| RF-07 | CSV com cabeçalho `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE` e 6 campos por linha; nome do arquivo sem `lara-atende` | Sim |
| RF-08 | Padrão de `services.n8n.ai_name` é `IA`; onde o nome aparece sozinho segue a configuração; frases com artigo dizem "a IA" / "da IA"; `grep -riw bela` devolve 0 linhas | Sim |
| RF-09 | Nenhum comando `bela:`; `ai:*` agendados com as mesmas frequências; nenhum arquivo com "bela" no nome; nome do workflow vem de `N8N_WORKFLOW_NAME` e a trava pelo nome continua | Sim |
| RF-10 | `grep -ri "lara atende"` e `"lara-atende"` devolvem 0 linhas; padrão de `app.name` é `Lara.IA`; título, marca em texto e raiz do `s3` seguem `app.name`; sem `brandLogo` nem imagens `lara-atende-*` | Sim |
| RF-11 | `migrate` em banco vazio sai com código 0; esquema sem colunas removidas; restrições mantidas | Sim |
| RF-12 | Suíte das partes mantidas passa contra o esquema consolidado | Sim |
| RF-13 | Com `APP_ENV=local` o seeder cria `admin@example.com` (Super Admin) e de 2 a 3 atendentes em `example.com`; o administrador abre painel, quadro, Chat e Marketing → Público com HTTP 200; fora de `local`, 0 usuários | Sim |
| RF-14 | Prompt genérico; cada marcador de corte aparece 1 vez como título; seções de transfer ausentes; provedor da falha e rota `ai-fallback` mantidos com o nome "IA de Fallback" | Sim |
| RF-15 | Os 7 documentos reescritos existem e passam nos critérios de `grep` | Sim |
| RF-16 | `CLAUDE.md`, `AGENTS.md` e `docs/agents/` sem os termos proibidos, editados à mão; `CLAUDE.md` cita os 8 padrões e mantém as 4 regras absolutas | Sim |
| RF-17 | Todo teste apagado desde `c0ef930` é de elemento removido; nenhum `skip`/`todo` novo | Sim |
| RF-18 | Testes das partes mantidas passam; canal `atendimento` mantido | Sim |
| RF-19 | Nenhum dado real; nenhum e-mail em domínio da empresa removida nem de pessoa real; chaves vazias em `.env.example` | Sim |
| UI-01 | Sem telas, filtros e avisos do LaraTransfer; Telefone editável; "Outros números" mantido | Sim |
| UI-02 | Sem menu Legado nem cartão de legado no histórico | Sim |
| UI-03 | Marketing → Público com 4 filtros (`email`, `uf`, `talked`, `source`) e 2 números no widget | Sim |
| UI-04 | Ajuda de modelos sem "prefixo" e sem sequência de 10 ou mais dígitos | Sim |
| UI-05 | Views sem os nomes proibidos | Sim |
| CT-01 | As 6 rotas de `integrations` com os mesmos métodos e middleware; resposta com a chave `ai` e sem `bela` nem `contact_context` | Sim |
| CT-02 | Agenda com exatamente os 4 comandos listados | Sim |
| CT-03 | CSV UTF-8 com BOM, `;`, cabeçalho de 6 colunas | Sim |
| RNF-01 | Suíte com 0 falhas | Sim |
| RNF-02 | PHPStan nível 7 com 0 erros, sem ignores nem baseline | Sim |
| RNF-03 | Pint sem arquivo a corrigir | Sim |
| RNF-04 | `npm run build` com código 0 | Sim |
| RNF-05 | Busca dos 8 termos e das expressões de "transfer" como serviço devolve 0 linhas fora dos 2 documentos do produto SaaS | Sim |
| RNF-06 | `migrate` em banco novo com código 0 e 0 usuários | Sim |
| RNF-07 | 0 dado real no repositório | Sim |
| RNF-08 | Nenhuma rota, página, Action, comando, tabela ou permissão nova | Sim |

## Distribution by Repo (if multi-repo)

| Repo | RFs | Contracts |
|------|-----|-----------|
| lara-ia-br (único) | RF-01 a RF-19, UI-01 a UI-05, RNF-01 a RNF-08 | CT-01, CT-02, CT-03 |

O fluxo do n8n fica fora deste repositório e não é lido nem alterado nesta fase. As duas exceções da API (a chave `bela` vira `ai`; `contact_context` sai) e o valor de `feature` enviado a `ai-fallback` mudam o que o fluxo lê e manda: este repositório ajusta só a cópia documentada em `docs/`, e o ajuste do fluxo publicado no n8n, quando houver um, é do dono.

## Marcadores em aberto

Nenhum. Os cinco marcadores da versão 1.0 (RF-01, RF-10, RF-13, RF-14, CT-01) e as oito perguntas da análise foram resolvidos na versão 1.1 com as respostas do dono de 2026-12-19, registradas em `.handoff/clarifier-answers.md`.
