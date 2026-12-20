# Implementation Plan

## Request Summary

- Objective: fazer o WhatsApp ser de cada empresa. Cada empresa informa as credenciais da própria conta da Meta numa tela de configurações, a Meta fala direto com o produto no subdomínio da empresa (com a assinatura conferida), o envio da equipe sai com o token dela e o produto aciona o n8n quando chega mensagem para uma conversa que está com a IA. As respostas da IA continuam saindo pelo n8n.
- Scope: in — itens 1 a 11 da SPEC (tela Configurações → WhatsApp com permissão nova; endereço de webhook e código de verificação; webhook público da Meta com verificação e recebimento assinado; acionar a IA por job em fila; `WhatsappCloudApi` com o token da empresa; "Testar conexão"; "Buscar da Meta" em Números e Modelos; tabela central número → empresa; tutorial; documentos e fluxo; testes com duas empresas) e os dois pontos de operação (`/up` em qualquer host; validade das travas da agenda). out — apagar credencial pela tela, chave por empresa para ligar a IA, Configurações → IA, envio da IA pelo produto, painel do dono, planos e cobrança, cadastro embutido da Meta, criar modelo na Meta, retirar a rota `whatsapp/inbound`, fila para o lote do webhook, publicar no n8n, chamar a Meta de verdade, conversão de dados, mudança nas Actions de envio e de recebimento.
- Tier: complete
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md` e as regras do dono em `CLAUDE.md` ("Regras absolutas", "Empresas", "Padrões técnicos", "Portões antes de todo commit"). Também consultado: `docs/agents/api_contracts.md`. Não existe cadeia de init (`.spec/init/`).

### Regras de arquitetura que as tarefas preservam

- `docs/agents/architecture.md`, "Layer responsibilities": middleware cuida de empresa pelo host e de segredo (a assinatura da Meta entra aqui, irmã de `EnsureIntegrationSecret`); controller faz validação de forma, chama a Action e serializa; `app/Filament` e `app/Livewire` não guardam regra de negócio nem model em propriedade pública; Actions guardam regra, transação e despacho de job depois do commit; jobs entregam e tentam de novo; Services são o cliente de cada integração e não acessam o banco de negócio; Support guarda regras transversais (configurações da empresa, URL da empresa).
- `AGENTS.md`, "Convenções gerais", e `CLAUDE.md`, padrão 1: regra de negócio em `app/Actions/`, uma classe por operação, método `handle()`. As Actions novas ficam em `app/Actions/Whatsapp/` (pasta nova dentro de `app/Actions/`, o diretório que os documentos reservam às Actions). Nenhum `handle()` de `app/Actions/` recebe empresa, e nada em `Atendimento/` ou `Contacts/` passa a citar empresa (`tests/Feature/Config/RepositoryAuditTest.php`, linhas 144 e 175). A assinatura de `handle()` das sete Actions do RF-70 não muda.
- `CLAUDE.md`, padrão 1, e `AGENTS.md`, "Never in this repository": nunca chamar `WhatsappCloudApi` de tela, controller ou Action de outro assunto. As leituras novas da Meta ficam atrás da interface `WhatsappAccountApi` e só são chamadas por Actions de `app/Actions/Whatsapp/` (RNF-08). Mensagem da equipe continua nascendo só pelas Actions de envio, que despacham `DeliverWhatsappMessage` depois do commit.
- `docs/agents/domain_rules.md`, "Papéis e permissões", e `CLAUDE.md`, padrão 2: autorização só em policy e no `Gate::before`, por permissão e nível, nunca por nome de papel. Permissão nova entra em `App\Enums\Permission`, em `UserRole::permissions()` e num método de instalação de `InitialContent`.
- `AGENTS.md`, "Convenções gerais": integração externa atrás de interface em `app/Services/Whatsapp/`, com implementação real, "não configurada" e fake em `tests/Support/`.
- `AGENTS.md` e `CLAUDE.md`, "Empresas": configurações da empresa na tabela `settings` do banco dela, lidas por `App\Support\TenantSettings`, sem cache (o segredo nunca vai ao Redis); dentro de uma empresa só a fachada `Cache` e o helper `cache()`; migration de tabela de negócio em `database/migrations/tenant/`, e o banco central só com o que é da plataforma (a tabela número → empresa é da plataforma: migration central); domínio do produto só de `config('tenancy.product_domain')`, URL de empresa só por `App\Support\TenantUrl`; toda separação nova entre empresas ganha teste em `tests/Tenancy` com `a` e `b`.
- `AGENTS.md`, "Dados e infraestrutura": tempo real pelos observers e por `App\Support\Realtime`, depois do commit; telefone sempre por `App\Support\PhoneNormalizer`; horário mostrado por `App\Support\LocalTime`.
- `CLAUDE.md`, padrão 6 e "Ambiente": um corte de layout em `lg`, mesmo markup; `npm run build` quando muda view ou classe Tailwind; nome do produto de `config('app.name')` e nome da IA de `config('services.n8n.ai_name')`, nunca à mão.
- `AGENTS.md`, "Never in this repository": nenhum `ignoreErrors` nem baseline no PHPStan.

### Nomes fixados pelo plano

Cada fase do `ralph.sh` roda numa sessão nova, sem memória da anterior. Para as fases combinarem entre si, os nomes abaixo (que a SPEC deixa à escolha de quem constrói) ficam fixados aqui. Trocar um deles exige trocar em todas as tarefas.

| Assunto | Nome |
|---|---|
| Permissão nova | caso `Permission::ConfigureWhatsapp`, valor `configurar_whatsapp`, rótulo `Configurar a conta do WhatsApp da empresa` |
| Instalação da permissão | `InitialContent::installConfigureWhatsappPermission()` (mesmo desenho de `installWhatsappPermission()`); nenhuma migration de empresa nova (ver Assumptions e "Passos do dono") |
| Policy | `App\Policies\SettingPolicy`, habilidade `configureWhatsapp(User)`, ligada ao model `App\Models\Setting` pela descoberta padrão de policies |
| Chaves em `settings` | `whatsapp_business_account_id`, `whatsapp_token` (cifrada), `whatsapp_app_secret` (cifrada), `whatsapp_verify_token` |
| Leitura e gravação | `TenantSettings::whatsappBusinessAccountId()`, `whatsappToken()`, `whatsappAppSecret()`, `whatsappVerifyToken()` e os quatro `set...()` correspondentes; os dois de segredo com `#[SensitiveParameter]` |
| Código de verificação | 40 caracteres de `Str::random(40)` |
| Pasta das Actions novas | `app/Actions/Whatsapp/`; recusa por `App\Actions\Whatsapp\WhatsappActionNotAllowed` (mesmo desenho de `ContactActionNotAllowed`) |
| Actions de configuração | `SaveWhatsappCredentials`, `EnsureWhatsappVerifyToken`, `RotateWhatsappVerifyToken`, `TestWhatsappConnection` |
| Actions do webhook | `ConfirmMetaWebhookSubscription`, `HandleMetaWebhook` (devolve `App\Support\MetaWebhookOutcome`: `failed` e as conversas acionadas) |
| Actions de número | `RegisterWhatsappNumber`, `UpdateWhatsappNumber`, `DeleteWhatsappNumber` |
| Actions de "Buscar da Meta" | `ListMetaPhoneNumbers`, `ImportMetaPhoneNumbers`, `ListMetaTemplates`, `ImportMetaTemplates` |
| Rota do webhook | caminho `/webhooks/whatsapp`, nome `webhooks.whatsapp` (`GET` e `POST`), registrada no `then:` de `bootstrap/app.php`, fora dos grupos `web` e `api`, com o middleware `tenant` |
| Controller do webhook | `App\Http\Controllers\Webhooks\MetaWhatsappWebhookController` (métodos `verify` e `receive`) |
| Middleware da assinatura | `App\Http\Middleware\VerifyMetaSignature`, apelido `meta.signature` |
| Cliente por empresa | `App\Services\Whatsapp\TenantWhatsappCloudApi` (ligado a `WhatsappCloudApi`; lê o token a cada chamada e delega a `GraphWhatsappCloudApi` ou a `UnconfiguredWhatsappCloudApi`) |
| Leituras da conta | interface `App\Services\Whatsapp\WhatsappAccountApi`; `GraphWhatsappAccountApi`, `UnconfiguredWhatsappAccountApi`, `TenantWhatsappAccountApi`; valores `MetaPhoneNumber` e `MetaTemplate`; falha `WhatsappAccountUnavailable` com o motivo `WhatsappAccountFailure` (`InvalidToken`, `AccountNotFound`, `AccessDenied`, `Unreachable`, `Other`); fake `Tests\Support\FakeWhatsappAccountApi` |
| Paginação da Meta | páginas de 100, seguindo `paging.next` até o fim ou até 10 páginas (teto de 1.000 itens); só segue endereço do host `graph.facebook.com` |
| Job de acionar a IA | `App\Jobs\TriggerAiReply(int $conversationId, int $messageId)`, fila `default`, `$tries = 3`, `$backoff = [10, 30]` |
| Tabela central | `whatsapp_number_owners` (`id`, `phone_number_id` texto de 40 único, `tenant_id` com chave estrangeira para `tenants` e exclusão em cascata, datas); migration `database/migrations/2026_12_21_000100_create_whatsapp_number_owners_table.php`; model `App\Models\WhatsappNumberOwner` na conexão central |
| Registro central | `App\Support\WhatsappNumberRegistry` (`claim`, `release`, `isTakenByAnother`); mensagem `WhatsappNumberRegistry::TAKEN` = `Este número do WhatsApp já está cadastrado em outra empresa.` |
| Regra de modelo importável | `App\Support\MetaTemplateEligibility` (devolve os dados do cadastro ou o motivo em português) |
| Páginas | `App\Filament\Pages\WhatsappSettings` (slug `configuracoes/whatsapp`, rótulo `WhatsApp`) e `App\Filament\Pages\WhatsappTutorial` (slug `configuracoes/whatsapp/tutorial`, rótulo `Tutorial da Meta`); views `filament.pages.whatsapp-settings` e `filament.pages.whatsapp-tutorial`; grupo de navegação `Configurações` |
| Marca do Chat | `Não enviada: WhatsApp não configurado nesta empresa` |
| Texto do cliente "não configurado" | `WhatsApp não configurado nesta empresa (Configurações → WhatsApp)` |
| Helpers de teste | `useWhatsappToken(string)`, `useWhatsappAppSecret(string)`, `metaWebhookEnvelope(array ...$values)`, `signedMetaPost(string $url, string $body, string $secret)` em `tests/Pest.php` |
| Valores de teste | token `tok-teste-123`, segredo do aplicativo `seg-teste-456`, conta `200000000000001`, números `1000000000000NN` (todos inventados) |
| Registro de entrega | `.spec/features/fase-2-whatsapp/ENTREGA.md` (linha de base, duração por fase, testes alterados, passos do dono) |

### Intervalos do job de acionar a IA (RF-26)

`TriggerAiReply` declara `$tries = 3` e `$backoff = [10, 30]`: a segunda tentativa sai 10 s depois da primeira falha e a terceira, 30 s depois da segunda. Com o tempo limite da chamada (`services.n8n.simulation_timeout`, padrão 5 s), as três tentativas terminam em cerca de 55 s, abaixo dos 5 minutos de `services.ai.reply_alert_minutes`: quando a vigia `ai:watch-replies` olha a conversa, o acionamento já acabou (RF-30). Não há quarta tentativa; a falha final vai ao log com o id da conversa e sem o conteúdo da mensagem.

### Regras para quem executa (valem em todas as fases)

- TDD por tarefa: o teste da tarefa é escrito primeiro e falha antes da implementação. Durante o ciclo, rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões, sempre pelo Sail (um hook bloqueia PHP no host), verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. `npm run build` (no host) quando a fase muda view Blade ou classe Tailwind.
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v` ou remoção de volume. Nesta feature quem executa também não roda `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder contra o ambiente local: tudo isso é exercitado só pela suíte, no banco `testing` e nos bancos de prefixo `teste_empresa_`. A migration central nova é aplicada no ambiente local pelo dono (ver "Passos do dono").
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`, atrás da guarda de `Tests\Support\TestTenants`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Git: commit só na branch de feature em que a execução começou (`feature/fase-2-whatsapp`); nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo.
- Nunca ler o `.env`; nunca acessar produção; nunca listar, ler, publicar ou alterar nada no n8n (`ai:publish-workflow` não é rodado); nenhuma chamada real à Meta (`graph.facebook.com` só em respostas HTTP falsas).
- PHP só pelo Sail; dependência nova não é prevista nesta fase (se parecer necessária, pare e registre em `ENTREGA.md`).
- Dados de exemplo sempre inventados (e-mails em `example.com`); nenhum token, segredo, id de conta, telefone ou captura de tela real no repositório.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes da tabela "Nomes fixados pelo plano".
- Antes de usar uma API do Filament, do Livewire ou do Laravel que dependa de versão, consulte a documentação pelo `search-docs` do Laravel Boost.
- Se o Redis ou o PostgreSQL não responderem na suíte, pare e registre o bloqueio em `ENTREGA.md`; nunca contorne relaxando uma guarda.
- Teste existente alterado ou removido entra na lista de `ENTREGA.md` com o comportamento que deixou de existir (RF-65). Ao fim de cada fase, anote em `ENTREGA.md` a duração da suíte e a diferença contra a linha de base (RNF-09).
- Testes novos baratos: nenhum teste novo cria banco; os de `tests/Tenancy` usam as empresas `a` e `b` do arranjo; casos parecidos viram dataset no mesmo teste.

## AS IS — Componentes impactados

```mermaid
flowchart LR
  Boot["bootstrap/app.php<br/>health /up, throttleApi integrations"] --> Ident["app/Http/Middleware/IdentifyTenantByHost.php<br/>404 em host desconhecido, inclusive /up"]
  Boot --> ApiRoutes["routes/api.php<br/>integrations/whatsapp/inbound"]
  ApiRoutes --> Secret["app/Http/Middleware/EnsureIntegrationSecret.php"]
  ApiRoutes --> InboundCtl["app/Http/Controllers/Api/Integrations/WhatsappInboundController.php"]
  InboundCtl --> Receive["app/Actions/Atendimento/ReceiveWhatsappMessage.php"]
  InboundCtl --> Statuses["app/Actions/Atendimento/RecordWhatsappStatuses.php"]
  Receive --> MediaJob["app/Jobs/ProcessInboundMedia.php"]
  SendActions["app/Actions/Atendimento<br/>SendAgentMessage, SendAgentMedia,<br/>SendTemplateMessage, SwitchConversationNumber"] --> Api["app/Services/Whatsapp/WhatsappCloudApi.php"]
  SendActions --> DeliverJob["app/Jobs/DeliverWhatsappMessage.php"]
  DeliverJob --> Api
  MediaJob --> Api
  Thread["app/Livewire/Chat/ConversationThread.php<br/>isConfigured"] --> Api
  ASP["app/Providers/AppServiceProvider.php<br/>liga pelo token da configuração"] --> Api
  ASP --> Cfg["config/services.php<br/>whatsapp.token de WHATSAPP_TOKEN"]
  Api --> Graph["app/Services/Whatsapp/GraphWhatsappCloudApi.php"]
  Api --> Unconf["app/Services/Whatsapp/UnconfiguredWhatsappCloudApi.php"]
  Settings["app/Support/TenantSettings.php<br/>integration_secret, display_timezone"] --> SettingModel["app/Models/Setting.php"]
  Secret --> Settings
  ReqAi["app/Actions/Atendimento/RequestAiReply.php"] --> N8n["app/Services/N8n/N8nClient.php<br/>triggerReply"]
  Perm["app/Enums/Permission.php<br/>8 permissões"] --> Roles["app/Enums/UserRole.php"]
  Roles --> Initial["app/Support/InitialContent.php"]
  NumRes["app/Filament/Resources/WhatsappNumbers<br/>grava direto pelo Resource"] --> NumModel["app/Models/WhatsappNumber.php"]
  TplRes["app/Filament/Resources/WhatsappTemplates<br/>grava direto pelo Resource"] --> TplModel["app/Models/WhatsappTemplate.php"]
  Panel["app/Providers/Filament/AdminPanelProvider.php<br/>grupos IA, Cadastros, Marketing"] --> NumRes
  Panel --> TplRes
  Console["routes/console.php<br/>travas sem validade própria"]
  Mark["resources/views/components/chat/delivery-status.blade.php<br/>WhatsApp desligado neste ambiente"]
  Central[("database/migrations<br/>jobs, tenants, domains")]
  Docs["docs/envio-whatsapp.md, docs/api-n8n.md,<br/>docs/ia/workflow.md, docs/ia/workflow.json"]
```

Todos os nós foram conferidos no código da branch `dev` (commit `96abb5a`). Hoje o token é um só, lido da configuração no `AppServiceProvider`; as mensagens entram só pela rota `integrations/whatsapp/inbound`, com o segredo da API; números e modelos são gravados direto pelos Resources; `/up` passa pela decisão por host.

## TO BE — Componentes propostos

```mermaid
flowchart LR
  Boot["bootstrap/app.php (alterado)<br/>rota /webhooks/whatsapp, apelido meta.signature"] --> Ident["app/Http/Middleware/IdentifyTenantByHost.php (alterado)<br/>/up passa sem empresa"]
  Boot --> Sig["app/Http/Middleware/VerifyMetaSignature.php (novo)"]
  Boot --> HookCtl["app/Http/Controllers/Webhooks/MetaWhatsappWebhookController.php (novo)"]
  Sig --> Settings["app/Support/TenantSettings.php (alterado)<br/>conta, token, segredo do aplicativo, código"]
  HookCtl --> Confirm["app/Actions/Whatsapp/ConfirmMetaWebhookSubscription.php (novo)"]
  HookCtl --> Handle["app/Actions/Whatsapp/HandleMetaWebhook.php (novo)"]
  Confirm --> Settings
  Handle --> Receive["app/Actions/Atendimento/ReceiveWhatsappMessage.php"]
  Handle --> Statuses["app/Actions/Atendimento/RecordWhatsappStatuses.php"]
  Handle --> AiJob["app/Jobs/TriggerAiReply.php (novo)"]
  AiJob --> N8n["app/Services/N8n/N8nClient.php<br/>triggerReply"]
  Receive --> MediaJob["app/Jobs/ProcessInboundMedia.php"]
  SendActions["app/Actions/Atendimento<br/>Actions de envio, sem mudança"] --> Api["app/Services/Whatsapp/WhatsappCloudApi.php"]
  DeliverJob["app/Jobs/DeliverWhatsappMessage.php"] --> Api
  MediaJob --> Api
  ASP["app/Providers/AppServiceProvider.php (alterado)"] --> TenantApi["app/Services/Whatsapp/TenantWhatsappCloudApi.php (novo)"]
  Api --> TenantApi
  TenantApi --> Settings
  TenantApi --> Graph["app/Services/Whatsapp/GraphWhatsappCloudApi.php (alterado)"]
  TenantApi --> Unconf["app/Services/Whatsapp/UnconfiguredWhatsappCloudApi.php (alterado)"]
  ASP --> Account["app/Services/Whatsapp/WhatsappAccountApi.php (novo)<br/>Graph, Unconfigured e Tenant"]
  Account --> Settings
  Cfg["config/services.php (alterado)<br/>sem whatsapp.token"]
  Perm["app/Enums/Permission.php (alterado)<br/>ConfigureWhatsapp"] --> Roles["app/Enums/UserRole.php (alterado)"]
  Roles --> Initial["app/Support/InitialContent.php (alterado)"]
  Policy["app/Policies/SettingPolicy.php (novo)"] --> Perm
  SettingsPage["app/Filament/Pages/WhatsappSettings.php (novo)"] --> Policy
  SettingsPage --> Save["app/Actions/Whatsapp/SaveWhatsappCredentials.php,<br/>EnsureWhatsappVerifyToken.php,<br/>RotateWhatsappVerifyToken.php (novo)"]
  SettingsPage --> TestConn["app/Actions/Whatsapp/TestWhatsappConnection.php (novo)"]
  SettingsPage --> Tutorial["app/Filament/Pages/WhatsappTutorial.php (novo)"]
  Save --> Settings
  TestConn --> Account
  Panel["app/Providers/Filament/AdminPanelProvider.php (alterado)<br/>grupo Configurações"] --> SettingsPage
  NumRes["app/Filament/Resources/WhatsappNumbers (alterado)<br/>Buscar da Meta, criar, editar e apagar por Action"] --> NumActions["app/Actions/Whatsapp/RegisterWhatsappNumber.php,<br/>UpdateWhatsappNumber.php,<br/>DeleteWhatsappNumber.php (novo)"]
  NumRes --> ImportNum["app/Actions/Whatsapp/ListMetaPhoneNumbers.php,<br/>ImportMetaPhoneNumbers.php (novo)"]
  ImportNum --> Account
  ImportNum --> NumActions
  NumActions --> Registry["app/Support/WhatsappNumberRegistry.php (novo)"]
  Registry --> Owner["app/Models/WhatsappNumberOwner.php (novo)"]
  Owner --> Central[("database/migrations (alterado)<br/>whatsapp_number_owners")]
  TplRes["app/Filament/Resources/WhatsappTemplates (alterado)<br/>Buscar da Meta"] --> ImportTpl["app/Actions/Whatsapp/ListMetaTemplates.php,<br/>ImportMetaTemplates.php (novo)"]
  ImportTpl --> Account
  ImportTpl --> Elig["app/Support/MetaTemplateEligibility.php (novo)"]
  Console["routes/console.php (alterado)<br/>travas de 5 e 15 minutos"]
  Mark["resources/views/components/chat/delivery-status.blade.php (alterado)"]
  Docs["docs/envio-whatsapp.md, docs/api-n8n.md,<br/>docs/ia/workflow.md, docs/ia/workflow.json,<br/>CLAUDE.md, AGENTS.md, docs/agents (alterado)"]
```

Quem produz cada nó: `IdentifyTenantByHost` em T02; `routes/console.php` em T03; `Permission`, `UserRole`, `InitialContent` e `SettingPolicy` em T04; `TenantSettings` em T05; `SaveWhatsappCredentials`, `EnsureWhatsappVerifyToken` e `RotateWhatsappVerifyToken` em T06; `TenantWhatsappCloudApi`, `AppServiceProvider`, `GraphWhatsappCloudApi`, `UnconfiguredWhatsappCloudApi` e `config/services.php` em T07 (jobs provados em T08, marca do Chat em T09); a rota, o controller e `ConfirmMetaWebhookSubscription` em T10; `VerifyMetaSignature` e `HandleMetaWebhook` em T11 (regras do lote em T12 a T14); `TriggerAiReply` em T15 e o despacho em T16 e T17; a tabela central, `WhatsappNumberOwner` e `WhatsappNumberRegistry` em T18; as três Actions de número em T19 e os Resources em T20; `WhatsappAccountApi` em T21 e `TestWhatsappConnection` em T22; `WhatsappSettings` e o grupo de navegação em T23 e T24; `WhatsappTutorial` em T25; "Buscar da Meta" de números em T27 e de modelos, com `MetaTemplateEligibility`, em T28 e T29; os documentos em T31 a T33.

## Tasks

### T01 — Medir a linha de base e abrir o registro de entrega
- **Files**: `.spec/features/fase-2-whatsapp/ENTREGA.md` (novo)
- **Change**: antes de qualquer mudança de código, conferir `git branch --show-current` (deve ser `feature/fase-2-whatsapp`; se for `dev` ou `main`, parar e registrar), rodar `vendor/bin/sail test --compact` e registrar em `ENTREGA.md` a duração, o número de testes e o número de arquivos PHP em `tests/` (a SPEC conta 243). Criar as seções "Linha de base", "Duração por fase", "Testes alterados ou removidos" (RF-65) e "Passos do dono". Anotar que a referência conhecida é de 2.682 testes em 733 s, já acima do teto de 670 s da fase 1; nesta fase não há teto que reprove, só a comparação (RNF-09). Se a suíte já falhar antes de qualquer mudança, parar e registrar.
- **Covers**: RNF-09, RNF-01
- **Tests**: nenhum teste novo — a evidência é a seção "Linha de base" preenchida com duração e contagens.
- **Risk**: Low — só leitura e um arquivo de registro.
- **Dependencies**: none

### T02 — `/up` responde 200 em qualquer host
- **Files**: `app/Http/Middleware/IdentifyTenantByHost.php`, `tests/Tenancy/HostRoutingTest.php`
- **Change**: em `IdentifyTenantByHost`, quando o caminho da requisição é exatamente o da sonda de saúde (`/up`), encerrar a empresa se houver uma iniciada e seguir adiante sem consultar a tabela de empresas e sem iniciar empresa nenhuma, em qualquer host. Nenhum outro caminho ganha exceção (`/up/qualquer` e `/upx` continuam pela regra de hoje). A regra continua no middleware, que é a camada que decide empresa pelo host (`docs/agents/architecture.md`).
- **Covers**: RF-63, RF-65 (lista de caminhos)
- **Tests**: `tests/Tenancy/HostRoutingTest.php` — `pathsOfEverySurface()` deixa de trazer `/up` (única mudança em teste existente; listar em `ENTREGA.md`); teste novo: `GET /up` responde 200 no domínio central, no host de `a`, num subdomínio desconhecido e num host que não é do produto, e depois dele nenhuma empresa está iniciada; `/` e `/admin` no subdomínio desconhecido continuam 404.
- **Risk**: Low — exceção de um caminho, antes de qualquer banco de empresa.
- **Dependencies**: T01

### T03 — Validade das travas da agenda
- **Files**: `routes/console.php`, `tests/Feature/Console/ScheduleTest.php`
- **Change**: `withoutOverlapping(5)` na entrada de `tenants:each ai:watch-replies` e `withoutOverlapping(15)` na entrada da colheita das 03:00. Frequências e comandos não mudam.
- **Covers**: RF-64
- **Tests**: `tests/Feature/Console/ScheduleTest.php` — afirmações novas: a trava da vigia expira em 5 minutos e a da colheita em 15 (`$event->expiresAt`); as afirmações de hoje (expressões `* * * * *` e `*/15 * * * *`, `withoutOverlapping` verdadeiro, quatro entradas) ficam como estão.
- **Risk**: Low — dois argumentos.
- **Dependencies**: T02

### T04 — Permissão de configurações e policy
- **Files**: `app/Enums/Permission.php`, `app/Enums/UserRole.php`, `app/Support/InitialContent.php`, `app/Policies/SettingPolicy.php` (novo), `tests/Feature/Policies/SettingPolicyTest.php` (novo), `tests/Feature/Support/InitialContentTest.php`, `tests/Feature/Enums/UserRoleTest.php`
- **Change**: caso `ConfigureWhatsapp = 'configurar_whatsapp'` com o rótulo fixado; entra em `UserRole::permissions()` de `Administrator` (o `SuperAdmin` recebe por `Permission::cases()`); `Manager` e `Attendant` não recebem. `InitialContent::installConfigureWhatsappPermission()` segue o desenho de `installWhatsappPermission()` (idempotente). `SettingPolicy::configureWhatsapp(User)` devolve `$user->can(Permission::ConfigureWhatsapp->value)`: decide por permissão, nunca por nome de papel (`docs/agents/domain_rules.md`, "Papéis e permissões"). Os oito valores de hoje não mudam. Nenhuma migration de empresa nova: `tests/Feature/Database/ConsolidatedSchemaTest.php` fixa que só a última migration instala conteúdo, e `install()` já percorre `Permission::cases()`.
- **Covers**: RF-06 (permissão), RF-07, RF-08 (policy), CT-06, RF-71
- **Tests**: `tests/Feature/Policies/SettingPolicyTest.php` — Administrador e Super Admin passam; Gerente e Atendente não; um papel criado pela empresa, de nível 15, com a permissão marcada, passa; uma pessoa com `gerenciar_whatsapp` e sem a permissão nova não passa; chamar `installConfigureWhatsappPermission()` duas vezes deixa uma permissão e não duplica vínculo. `InitialContentTest` e `UserRoleTest` — a lista tem 9 permissões; as 8 de hoje continuam com o mesmo valor e os mesmos papéis iniciais (afirmação nova, sem mudar as existentes).
- **Risk**: Low — enum e conteúdo inicial; testes que contam permissões usam `Permission::cases()`.
- **Dependencies**: T03

### T05 — Credenciais do WhatsApp nas configurações da empresa
- **Files**: `app/Support/TenantSettings.php`, `tests/Pest.php`, `tests/Feature/Support/TenantSettingsWhatsappTest.php` (novo), `tests/Tenancy/WhatsappCredentialsIsolationTest.php` (novo)
- **Change**: quatro constantes de chave e os oito métodos fixados. Token e segredo do aplicativo são gravados com `Crypt::encryptString` e lidos como `integrationSecret()` é lido hoje: valor que a chave da aplicação não consegue ler conta como ausente; os parâmetros levam `#[SensitiveParameter]`. Conta e código de verificação ficam em texto. Fora de uma empresa, os quatro são ausentes. Leitura direta no banco a cada chamada, sem cache. Em `tests/Pest.php`, os helpers `useWhatsappToken()` e `useWhatsappAppSecret()` (gravam pela própria `TenantSettings` na empresa iniciada).
- **Covers**: RF-01, RF-02, CT-05, RF-66 (ponto 8), RNF-03
- **Tests**: `TenantSettingsWhatsappTest.php` — cada um dos três dados pode estar preenchido ou não, de forma independente; o valor bruto das linhas `whatsapp_token` e `whatsapp_app_secret` é diferente do texto informado e não o contém; um valor bruto ilegível devolve nulo; fora de empresa os quatro são nulos e gravar lança a exceção de hoje. `WhatsappCredentialsIsolationTest.php` — "the credentials saved in a do not exist in b": salvos os três em `a`, a leitura em `a` devolve os três e em `b` devolve três ausentes; os códigos de verificação gravados em `a` e em `b` são independentes.
- **Risk**: Medium — guarda de segredo; um erro aqui vaza token em banco ou em rastro.
- **Dependencies**: T04

### T06 — Actions de salvar credenciais e do código de verificação
- **Files**: `app/Actions/Whatsapp/SaveWhatsappCredentials.php` (novo), `app/Actions/Whatsapp/EnsureWhatsappVerifyToken.php` (novo), `app/Actions/Whatsapp/RotateWhatsappVerifyToken.php` (novo), `app/Actions/Whatsapp/WhatsappActionNotAllowed.php` (novo), `tests/Feature/Actions/Whatsapp/SaveWhatsappCredentialsTest.php` (novo), `tests/Feature/Actions/Whatsapp/WhatsappVerifyTokenTest.php` (novo)
- **Change**: `SaveWhatsappCredentials::handle(string $businessAccountId, #[SensitiveParameter] ?string $token, #[SensitiveParameter] ?string $appSecret): void` grava a conta (só dígitos, até 40; senão `WhatsappActionNotAllowed` com mensagem em português) e substitui o token e o segredo só quando vieram preenchidos; nulo ou vazio mantém o valor guardado. Não existe caminho que apague credencial (RF-04). `EnsureWhatsappVerifyToken::handle(): string` devolve o código gravado ou gera e grava um de 40 caracteres. `RotateWhatsappVerifyToken::handle(): string` gera outro, diferente do atual, e grava: o antigo deixa de valer na leitura seguinte. Nenhuma das três recebe empresa nem decide autorização (a policy decide, na página). Nada é escrito em log.
- **Covers**: RF-03, RF-04, RF-08 (gravação em Action), RF-10, RF-11, RF-68
- **Tests**: `SaveWhatsappCredentialsTest.php` — salva os três; token e segredo vazios mantêm os guardados ao mudar só a conta; trocar o token de `T1` para `T2` faz a leitura seguinte devolver `T2`; conta com letra é recusada e nada muda; a classe não tem método que remova credencial. `WhatsappVerifyTokenTest.php` — sem código, `Ensure` gera um de 40 caracteres; chamado de novo devolve o mesmo; `Rotate` devolve um diferente e o antigo some.
- **Risk**: Low — regra pequena sobre `TenantSettings`.
- **Dependencies**: T05

### T07 — Cliente da Meta com o token da empresa iniciada; `WHATSAPP_TOKEN` sai
- **Files**: `app/Services/Whatsapp/TenantWhatsappCloudApi.php` (novo), `app/Services/Whatsapp/GraphWhatsappCloudApi.php`, `app/Services/Whatsapp/UnconfiguredWhatsappCloudApi.php`, `app/Providers/AppServiceProvider.php`, `config/services.php`, `.env.example`, `phpunit.xml`, `tests/Feature/Services/TenantWhatsappCloudApiTest.php` (novo), `tests/Feature/Services/WhatsappCloudApiTest.php`, `tests/Feature/Config/EnvExampleTest.php`, `tests/Feature/Config/WhatsappTokenAuditTest.php` (novo)
- **Change**: `TenantWhatsappCloudApi` implementa `WhatsappCloudApi` sem guardar token: a cada chamada lê `TenantSettings::whatsappToken()` e delega a um `GraphWhatsappCloudApi` montado com esse token e a versão de `services.whatsapp.graph_version`, ou a `UnconfiguredWhatsappCloudApi` quando não há token; `isConfigured()` responde pela empresa iniciada. O `AppServiceProvider` liga `WhatsappCloudApi` a ele: uma instância injetada num job ou numa Action continua certa quando a empresa muda ou o token é trocado. A interface e as cinco assinaturas não mudam (CT-07). O parâmetro do token no construtor de `GraphWhatsappCloudApi` ganha `#[SensitiveParameter]`. Os textos de `UnconfiguredWhatsappCloudApi` trocam `services.whatsapp.token` pelo texto fixado. `config/services.php` perde a chave `token` (ficam `marketing_cost_factor` e `graph_version`); `.env.example` e `phpunit.xml` perdem `WHATSAPP_TOKEN`. Os testes existentes do comportamento "sem token" continuam valendo porque a empresa de teste nasce sem token. Tudo isto fica na mesma tarefa: tirar a chave quebra `WhatsappCloudApiTest` e `EnvExampleTest` de uma vez.
- **Covers**: RF-31, RF-33 (comportamento), RF-34, RF-35, CT-07, CT-10, RF-65
- **Tests**: `TenantWhatsappCloudApiTest.php` — com o token gravado por `useWhatsappToken()`, cada uma das cinco operações leva `Authorization: Bearer <token>` (`Http::fake`); sem token, `isConfigured()` é falso e as cinco falham como hoje, sem requisição; trocar o token entre duas chamadas da mesma instância muda o cabeçalho da segunda. `WhatsappCloudApiTest.php` — os três `config(['services.whatsapp.token' => ...])` viram `useWhatsappToken()` e o teste da ligação passa a afirmar o cliente por empresa (listar em `ENTREGA.md`). `EnvExampleTest.php` — `WHATSAPP_TOKEN` sai da lista de chaves (listar). `WhatsappTokenAuditTest.php` — zero ocorrências do nome da variável e de `services.whatsapp.token` em `app/`, `config/`, `routes/`, `bootstrap/`, `database/`, `tests/`, `phpunit.xml` e `.env.example` (termos montados por concatenação); definir a variável no ambiente não muda `isConfigured()`; as chaves `graph_version` e `marketing_cost_factor` continuam em `config/services.php`.
- **Risk**: High — todo envio e toda baixa de mídia passam por esta ligação; um token resolvido cedo demais leva o de outra empresa.
- **Dependencies**: T06

### T08 — Jobs com o token da empresa que os despachou
- **Files**: `tests/Tenancy/WhatsappTokenIsolationTest.php` (novo), `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`, `tests/Feature/Jobs/ProcessInboundMediaTest.php`, `app/Jobs/DeliverWhatsappMessage.php` e `app/Jobs/ProcessInboundMedia.php` (só se algum teste falhar)
- **Change**: provar que `DeliverWhatsappMessage` e `ProcessInboundMedia`, que recebem `WhatsappCloudApi` por injeção no `handle()`, usam o token da empresa do job, lido na execução. O desenho de T07 já deve bastar; se um teste falhar, a correção é no job (resolver o cliente dentro do `handle()`), sem mudar fila, tentativas nem esperas (RNF-05).
- **Covers**: RF-32, RF-03 (envio seguinte leva o token novo), RNF-05, RF-66 (ponto 6)
- **Tests**: `WhatsappTokenIsolationTest.php` — "each company sends with its own token, also in a queued job": com `TA` em `a` e `TB` em `b`, as cinco operações feitas dentro de cada empresa levam o token dela e nunca o da outra (dataset das cinco); no mesmo worker (`queue:work --stop-when-empty`, como em `QueueIsolationTest.php`), um `DeliverWhatsappMessage` de `a` seguido de um de `b` leva `TA` e depois `TB`; um job de `a` despachado antes de trocar o token e executado depois leva o token novo; `a` sem token e `b` com token: `SendAgentMessage` em `a` grava sem situação de entrega e não despacha, em `b` grava `pending` e despacha. Nos dois arquivos de `tests/Feature/Jobs`, um caso novo cada: o job executado com token leva o `Bearer` da empresa.
- **Risk**: Medium — depende de como o worker resolve dependências entre jobs de empresas diferentes.
- **Dependencies**: T07

### T09 — Marca do Chat e recusa do token sem expor o token
- **Files**: `resources/views/components/chat/delivery-status.blade.php`, `tests/Feature/Livewire/Chat/WhatsappSendingTest.php`, `app/Services/Whatsapp/GraphWhatsappCloudApi.php`, `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`, `tests/Feature/Config/WhatsappTokenAuditTest.php`
- **Change**: a marca passa a `Não enviada: WhatsApp não configurado nesta empresa`. Em `GraphWhatsappCloudApi`, o texto de erro que vira `WhatsappSendFailed` ou `WhatsappMediaUnavailable` passa por uma limpeza que troca qualquer ocorrência do token por `***` antes de sair da classe (o motivo gravado e o log nunca levam o token). O `ConversationThread` não muda. `npm run build` ao fim.
- **Covers**: RF-33 (marca), RF-36, RF-05 (envio com falha), UI-08
- **Tests**: `WhatsappSendingTest.php:165` — a afirmação troca o texto antigo pelo novo (listar em `ENTREGA.md`; nada mais muda no teste). `WhatsappTokenAuditTest.php` — o texto antigo tem zero ocorrências em `resources/` e `tests/`. `DeliverWhatsappMessageTest.php` — com a resposta falsa `401` da Meta cujo `error.message` repete o token, a mensagem termina `failed` com motivo em português que não contém o token, e nenhuma linha de log capturada o contém.
- **Risk**: Low — texto e limpeza de mensagem.
- **Dependencies**: T08

### T10 — Rota do webhook da empresa e verificação da Meta
- **Files**: `bootstrap/app.php`, `app/Http/Controllers/Webhooks/MetaWhatsappWebhookController.php` (novo), `app/Actions/Whatsapp/ConfirmMetaWebhookSubscription.php` (novo), `tests/Feature/Http/MetaWebhookVerificationTest.php` (novo), `tests/Tenancy/WhatsappWebhookIsolationTest.php` (novo)
- **Change**: registrar `GET /webhooks/whatsapp` (nome `webhooks.whatsapp`) no `then:` de `bootstrap/app.php`, com o middleware `tenant` e fora dos grupos `web` e `api`: sem sessão, sem CSRF, sem `X-Integration-Secret` e sem o limitador `integrations`. O método `verify` lê `hub_mode`, `hub_verify_token` e `hub_challenge` (o PHP troca o ponto por sublinhado), chama `ConfirmMetaWebhookSubscription::handle(?string $mode, ?string $token): bool` e responde 200 com o desafio em `text/plain`, sem mais nada, ou 403 com corpo vazio. A Action compara com `hash_equals` contra `TenantSettings::whatsappVerifyToken()`; empresa sem código, código ausente e modo diferente de `subscribe` são falsos. O controller é casca fina (contrato em `openapi.yaml`).
- **Covers**: RF-12, RF-13, RF-14 (GET), RF-11 (o código antigo deixa de valer), CT-01, RNF-03, RF-66 (ponto 2)
- **Tests**: `MetaWebhookVerificationTest.php` — com o código da empresa e `hub.challenge=1158201444`, 200 e corpo exatamente `1158201444`; 403 sem o desafio no corpo para código ausente, errado, modo diferente e empresa sem código (dataset); depois de `RotateWhatsappVerifyToken`, o código antigo responde 403 e o novo 200; a rota responde sem cookie e sem cabeçalho de segredo e o caminho de `route('webhooks.whatsapp')` não começa por `/api/integrations/`. `WhatsappWebhookIsolationTest.php` — "the verification code of a is not valid on b"; `GET` no domínio central e num subdomínio desconhecido responde 404.
- **Risk**: Medium — rota pública nova; a ordem dos middlewares decide o 404 fora de empresa.
- **Dependencies**: T09

### T11 — Recebimento assinado: assinatura sobre o corpo bruto e gravação pelas Actions de hoje
- **Files**: `app/Http/Middleware/VerifyMetaSignature.php` (novo), `bootstrap/app.php`, `app/Http/Controllers/Webhooks/MetaWhatsappWebhookController.php`, `app/Actions/Whatsapp/HandleMetaWebhook.php` (novo), `app/Support/MetaWebhookOutcome.php` (novo), `tests/Pest.php`, `tests/Feature/Http/MetaWebhookSignatureTest.php` (novo), `tests/Feature/Http/MetaWebhookReceivingTest.php` (novo), `tests/Tenancy/WhatsappWebhookIsolationTest.php`
- **Change**: `POST /webhooks/whatsapp` com `tenant` e `meta.signature`. `VerifyMetaSignature` lê `TenantSettings::whatsappAppSecret()`: ausente responde 404; cabeçalho `X-Hub-Signature-256` fora do formato `sha256=` mais 64 hexadecimais, ou diferente de `hash_hmac('sha256', $request->getContent(), $segredo)` por `hash_equals`, responde 401 com corpo vazio, antes de qualquer leitura do conteúdo. O método `receive` entrega o corpo bruto a `HandleMetaWebhook::handle(string $rawBody): MetaWebhookOutcome` e responde 200 com corpo vazio. A Action decodifica o JSON, percorre `entry[].changes[]` na ordem, trata só `field = messages`, e para cada `value` monta `InboundWhatsappMessage::fromMeta($item, $contacts)` e chama `ReceiveWhatsappMessage::handle($inbound, $phoneNumberId)` por mensagem, e `RecordWhatsappStatuses::handle()` para os avisos, como `WhatsappInboundController` faz. As duas Actions de `Atendimento/` não mudam (RF-70). Item sem `id` ou sem `from` é pulado. Helpers `metaWebhookEnvelope()` e `signedMetaPost()` em `tests/Pest.php`.
- **Covers**: RF-15, RF-16, RF-17, RF-18, RF-19, RF-14 (POST), RF-03 (troca do segredo), CT-02, RNF-03, RF-66 (pontos 1, 3 e 4)
- **Tests**: `MetaWebhookSignatureTest.php` — corpo assinado é aceito; o mesmo corpo com um espaço a mais e a assinatura original é recusado; dataset dos casos ausente, mal formada e errada: 401, contagens de contatos, conversas e mensagens iguais, nenhum job (`Queue::fake`), nenhum e-mail em fila, `FakeN8nClient` sem chamada; empresa sem segredo do aplicativo responde 404 com e sem assinatura; depois de trocar o segredo, o antigo dá 401 e o novo 200. `MetaWebhookReceivingTest.php` — o conteúdo de `tests/Fixtures/meta/inbound-mixed.json` no envelope cria os mesmos contatos, conversas e mensagens que o mesmo conteúdo cria por `POST /api/integrations/whatsapp/inbound` (comparação de tipo, formato e corpo); um aviso `delivered` avança a mensagem enviada; lote com 2 entradas grava as 2 mensagens; lote com uma mudança de outro campo e uma de mensagens grava só a de mensagens e responde 200. `WhatsappWebhookIsolationTest.php` — "a webhook signed with the secret of a is refused on the host of b" (401, nada gravado em nenhuma das duas); "a message received in a does not show up in b"; "a delivery status received in a does not change the message of b with the same Meta id"; `a` sem segredo responde 404 e `b` continua 200.
- **Risk**: High — porta pública que grava; a assinatura é a única prova de quem chama.
- **Dependencies**: T10

### T12 — Regras de recebimento de hoje valendo no webhook; 200 para item recusado e corpo estranho
- **Files**: `app/Actions/Whatsapp/HandleMetaWebhook.php`, `tests/Feature/Http/MetaWebhookReceivingTest.php`, `tests/Tenancy/WhatsappWebhookIsolationTest.php`
- **Change**: fechar o comportamento do lote sem tocar nas Actions de `Atendimento/`: corpo que não é JSON, JSON que não é objeto, `object` diferente de `whatsapp_business_account` e envelope sem `entry` não gravam nada e respondem 200; item recusado (`invalid`), ignorado (reação) ou duplicado não muda a resposta. A recusa de número continua saindo por `RefusedWhatsappNumberAlerter`, e a mídia por `ProcessInboundMedia`, ambos chamados por `ReceiveWhatsappMessage` como hoje.
- **Covers**: RF-20, RF-21, RF-66 (ponto 5)
- **Tests**: `MetaWebhookReceivingTest.php` — o mesmo lote duas vezes deixa 1 mensagem por id da Meta; numa empresa com número cadastrado, um lote de `phone_number_id` desconhecido não cria conversa, registra a recusa no log e põe 1 e-mail em fila aos Administradores; uma mensagem de imagem despacha 1 `ProcessInboundMedia`; uma reação não grava; lote com 1 válida, 1 de número não cadastrado e 1 duplicada responde 200 e grava só a válida; `nao-e-json` bem assinado e um evento de outro produto da Meta respondem 200 e não gravam nada (dataset). `WhatsappWebhookIsolationTest.php` — "media received in a stays only under the files root of a" (com `TenantDisks::fake` e `FakeWhatsappCloudApi::returning`, o arquivo existe no disco de `a` e não no de `b`).
- **Risk**: Medium — muitos casos de borda num caminho só.
- **Dependencies**: T11

### T13 — Erro inesperado num item: segue o lote, registra e responde 500
- **Files**: `app/Actions/Whatsapp/HandleMetaWebhook.php`, `app/Http/Controllers/Webhooks/MetaWhatsappWebhookController.php`, `tests/Feature/Http/MetaWebhookFailureTest.php` (novo)
- **Change**: cada mensagem e cada aviso de entrega é tratado dentro de um `try` próprio (os avisos passam a ir a `RecordWhatsappStatuses::handle()` um a um, para a falha de um não derrubar os outros). Um `Throwable` inesperado é registrado com `Log::error`, levando só o id da Meta do item e a classe da exceção, sem o conteúdo da mensagem e sem os dados do item; o lote segue e `MetaWebhookOutcome::$failed` fica verdadeiro. O controller responde 500 com corpo vazio quando `failed`, sem deixar a exceção subir (nenhum rastro no corpo). As conversas dos itens gravados continuam no resultado: no reenvio eles voltam como duplicados.
- **Covers**: RF-22, CT-02 (resposta 500), RF-05 (exceção forçada no webhook)
- **Tests**: `MetaWebhookFailureTest.php` — num lote de 2 mensagens em que a primeira lança uma exceção forçada (um `ReceiveWhatsappMessage` de teste, trocado no container, que lança para um id da Meta), a segunda é gravada, a resposta é 500 com corpo vazio e há 1 linha de log de erro com o id da primeira e sem o texto dela; reenviado o lote sem a falha, a resposta é 200, a primeira é gravada e a segunda continua 1 só; um aviso de entrega que lança não impede o seguinte de ser aplicado e a resposta é 500.
- **Risk**: Medium — engolir exceção de mais esconderia erro de verdade; o 500 e o log são a saída.
- **Dependencies**: T12

### T14 — Webhook fora do limitador e sem chamada externa antes da resposta
- **Files**: `tests/Feature/Http/MetaWebhookLimitsTest.php` (novo), `bootstrap/app.php` (só se algum teste falhar)
- **Change**: provar que a rota não herda o limitador `integrations` (ela está fora do grupo `api`) e que nada externo é chamado dentro da requisição. Nenhum código novo é esperado; se o limitador alcançar a rota, a correção é no registro da rota.
- **Covers**: RF-23, RF-24, RNF-04
- **Tests**: `MetaWebhookLimitsTest.php` — 301 `POST` bem assinados do mesmo IP no mesmo minuto respondem todos 200 (corpo mínimo, com `entry` vazio, para o teste ser barato); a 301ª requisição a uma rota `integrations/*` continua respondendo 429; num lote com texto, imagem e número recusado, com `Queue::fake` e `Http::fake`, nenhuma requisição HTTP é registrada antes da resposta, `ProcessInboundMedia` está na fila `media` e o e-mail de recusa está em fila.
- **Risk**: Low — testes; 301 requisições em memória custam pouco.
- **Dependencies**: T13

### T15 — Job que aciona a IA
- **Files**: `app/Jobs/TriggerAiReply.php` (novo), `tests/Feature/Jobs/TriggerAiReplyTest.php` (novo), `tests/Support/FakeN8nClient.php`
- **Change**: `TriggerAiReply(int $conversationId, int $messageId)`, na fila `default`, com `$tries = 3` e `$backoff = [10, 30]`. O `handle(N8nClient $n8n)` devolve sem fazer nada quando `isConfigured()` é falso e, senão, chama `triggerReply()`; `N8nUnavailable` sobe para a fila tentar de novo. O `failed(Throwable)` registra `Log::error` com o id da conversa e o id da mensagem, sem conteúdo. O job não lê nem grava a conversa: nenhuma regra nova (RF-30). O endereço da empresa continua saindo de `HttpN8nClient`, que lê `TenantUrl::base()` na hora da chamada. `FakeN8nClient` ganha `failingTimes(int)` (falha as N primeiras chamadas) sem mudar o que já oferece.
- **Covers**: RF-26, RNF-05, CT-03
- **Tests**: `TriggerAiReplyTest.php` — o job declara 3 tentativas, esperas de 10 e 30 segundos e a fila `default`; com o cliente configurado, 1 chamada com os dois ids; com o cliente não configurado, 0 chamadas; com `N8nUnavailable`, a exceção sobe; `failed()` grava 1 linha de log com o id da conversa e sem texto de mensagem, e a conversa não tem evento novo nem campo alterado.
- **Risk**: Low — job pequeno, sem estado.
- **Dependencies**: T14

### T16 — O webhook despacha o acionamento, uma vez por conversa
- **Files**: `app/Actions/Whatsapp/HandleMetaWebhook.php`, `tests/Feature/Http/MetaWebhookAiTriggerTest.php` (novo), `tests/Tenancy/WhatsappWebhookIsolationTest.php`, `tests/Feature/Api/Integrations/InboundTest.php`
- **Change**: em `HandleMetaWebhook`, depois de cada `ReceiveWhatsappMessage` com resultado `recorded` cuja conversa está aberta e com a IA (`isOpen()` e `isHandledByAi()`), guardar o id da mensagem por conversa (a mais nova substitui a anterior). No fim do lote, quando `N8nClient::isConfigured()` é verdadeiro, despachar um `TriggerAiReply` por conversa, com `afterCommit`. Duplicada, recusada, ignorada, conversa em etapa da equipe e aviso de entrega não entram. A rota `integrations/whatsapp/inbound` e o `WhatsappInboundController` não mudam e não acionam nada. `RequestAiReply` não é reutilizada (ela exige ator e grava evento).
- **Covers**: RF-25, RF-27, RF-28, RF-29, RF-26 (despacho depois do commit), RF-69, RF-66 (ponto 9)
- **Tests**: `MetaWebhookAiTriggerTest.php` — com `Queue::fake`, 1 mensagem para conversa com a IA põe 1 `TriggerAiReply` na fila com os ids gravados e nenhuma chamada ao n8n dentro da requisição; 3 mensagens da mesma conversa produzem 1 job com o id da terceira; mensagens de 2 conversas com a IA produzem 2 jobs; o mesmo lote duas vezes produz 1 job no total; conversa em etapa da equipe, número não cadastrado, reação e lote só de avisos produzem 0 (dataset); com o cliente não configurado o lote é gravado, a resposta é 200 e nada é despachado; com a fila `database` e o `FakeN8nClient` falhando 2 vezes, o worker entrega 1 chamada aceita na terceira tentativa; falhando 3 vezes não há quarta, a mensagem continua gravada e a falha está no log. `InboundTest.php` — caso novo: mensagem gravada pela rota `integrations/whatsapp/inbound` numa conversa com a IA produz 0 chamadas ao n8n. `WhatsappWebhookIsolationTest.php` — "the AI trigger of a carries the address of a": a chamada registrada leva `company_url` igual a `TenantUrl::base($this->a)` e nenhuma leva o de `b` (sonda HTTP como em `N8nCallTest.php`).
- **Risk**: Medium — o despacho depende do estado da conversa no momento da gravação; um engano aciona a IA em conversa da equipe.
- **Dependencies**: T15

### T17 — Nenhuma regra nova na conversa; a vigia continua valendo
- **Files**: `tests/Feature/Console/WatchAiRepliesTest.php`, `tests/Feature/Http/MetaWebhookAiTriggerTest.php`
- **Change**: só testes. Provar que o acionamento automático não cria evento nem altera campo da conversa (em especial `ai_reply_requested_at` e `ai_reply_failed_at`) e que `ai:watch-replies` marca a conversa com as regras de hoje depois de um acionamento que falhou nas 3 tentativas.
- **Covers**: RF-30
- **Tests**: `MetaWebhookAiTriggerTest.php` — depois das 3 falhas, a conversa tem os mesmos eventos e os mesmos campos de antes do acionamento. `WatchAiRepliesTest.php` — caso novo: passado `services.ai.reply_alert_minutes`, a vigia marca essa conversa como marca hoje; os testes existentes da vigia e de `RequestAiReply` passam sem mudança.
- **Risk**: Low — só testes.
- **Dependencies**: T16

### T18 — Tabela central número da Meta → empresa
- **Files**: `database/migrations/2026_12_21_000100_create_whatsapp_number_owners_table.php` (novo), `app/Models/WhatsappNumberOwner.php` (novo), `app/Support/WhatsappNumberRegistry.php` (novo), `tests/Support/TestTenants.php`, `tests/Tenancy/CentralSchemaTest.php`, `tests/Feature/Support/WhatsappNumberRegistryTest.php` (novo)
- **Change**: migration central (em `database/migrations/`, nunca em `tenant/`) da tabela fixada. `WhatsappNumberOwner` é model estrito na conexão central, com `#[Fillable]` e `@property`. `WhatsappNumberRegistry` usa a empresa iniciada (`tenant()`), nunca um parâmetro de Action: `claim(string $phoneNumberId)` insere a linha e, na violação do índice único por outra empresa, lança `WhatsappActionNotAllowed` com `TAKEN` (sem consulta prévia: a corrida do RF-49 é decidida pelo banco); repetir o `claim` do próprio número é aceito; `release()` apaga só a linha da empresa iniciada; `isTakenByAnother()` serve à validação do formulário. Fora de empresa, lança. `TestTenants::cleanCentral()` passa a esvaziar a tabela entre os testes de `tests/Tenancy` (em `tests/Feature` a transação da conexão central já desfaz).
- **Covers**: RF-46, CT-08, RF-49 (índice único), RF-52 (sem tela)
- **Tests**: `CentralSchemaTest.php` — a pasta central passa a ter quatro migrations e o banco central lista `whatsapp_number_owners`; os bancos de `a` e de `b` não têm a tabela (duas listas mudam; listar em `ENTREGA.md`). `WhatsappNumberRegistryTest.php` — `claim` grava 1 linha com a empresa iniciada; uma segunda linha com o mesmo id é recusada pelo próprio banco; `claim` de id de outra empresa lança com `TAKEN`, e a mensagem não contém o id, o nome nem o subdomínio da dona; `release` não apaga linha de outra empresa; a tabela começa vazia em dois testes seguidos.
- **Risk**: Medium — primeira tabela de negócio no banco central; a limpeza da suíte precisa conhecê-la.
- **Dependencies**: T17

### T19 — Actions de cadastrar, trocar e apagar número
- **Files**: `app/Actions/Whatsapp/RegisterWhatsappNumber.php` (novo), `app/Actions/Whatsapp/UpdateWhatsappNumber.php` (novo), `app/Actions/Whatsapp/DeleteWhatsappNumber.php` (novo), `tests/Feature/Actions/Whatsapp/RegisterWhatsappNumberTest.php` (novo), `tests/Feature/Actions/Whatsapp/UpdateWhatsappNumberTest.php` (novo), `tests/Feature/Actions/Whatsapp/DeleteWhatsappNumberTest.php` (novo)
- **Change**: as três gravam a linha central primeiro, dentro de uma transação da conexão central, e a da empresa dentro dela: se a gravação da empresa falha, a central é desfeita; se a central falha, a da empresa nem começa (RF-51). `RegisterWhatsappNumber::handle(array $data): WhatsappNumber` (dados do formulário: nome, telefone, id, ativo, padrão) reivindica o id e cria o número. `UpdateWhatsappNumber::handle(WhatsappNumber $number, array $data): WhatsappNumber` reivindica o id novo e libera o antigo quando o `phone_number_id` muda; mudar só `is_active` não toca a tabela central. `DeleteWhatsappNumber::handle(WhatsappNumber $number): void` recusa número em uso (`isInUse()`, com o texto de `WhatsappNumberResource::IN_USE_BODY`), apaga e libera o id. O telefone continua passando pelo mutator do model (`PhoneNormalizer`). Nenhuma recebe empresa.
- **Covers**: RF-47, RF-48, RF-49, RF-50, RF-51, RF-68
- **Tests**: os três arquivos, com efeito e cada recusa: cadastrar grava o número e 1 linha central da empresa iniciada; id de outra empresa (linha central criada pelo teste) é recusado com `TAKEN` e nada é gravado; com a linha central criada para outra empresa depois de qualquer validação, a gravação falha com a mesma mensagem e a empresa fica sem o número; trocar de `N1` para `N2` libera `N1` e registra `N2`; desativar não libera; apagar libera; número em uso não é apagado e a linha central fica; forçando a falha da gravação da empresa (telefone inválido no mutator) não sobra linha central; forçando a falha da central não sobra `WhatsappNumber`.
- **Risk**: High — duas conexões na mesma operação; uma ordem errada deixa número órfão ou id preso.
- **Dependencies**: T18

### T20 — Números do WhatsApp gravam pelas Actions
- **Files**: `app/Filament/Resources/WhatsappNumbers/Pages/CreateWhatsappNumber.php`, `app/Filament/Resources/WhatsappNumbers/Pages/EditWhatsappNumber.php`, `app/Filament/Resources/WhatsappNumbers/Tables/WhatsappNumbersTable.php`, `app/Filament/Resources/WhatsappNumbers/Schemas/WhatsappNumberForm.php`, `tests/Feature/Filament/WhatsappNumberResourceTest.php`, `tests/Tenancy/WhatsappNumberOwnershipTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php`
- **Change**: as páginas de criar e de editar passam a gravar por `RegisterWhatsappNumber` e `UpdateWhatsappNumber` (sobrescrevendo a gravação do registro da página), a exclusão da página de edição e a exclusão em massa por `DeleteWhatsappNumber`; `WhatsappActionNotAllowed` vira notificação de erro, sem gravar. O campo `phone_number_id` do formulário ganha uma regra que usa `WhatsappNumberRegistry::isTakenByAnother()` e mostra `TAKEN`; os campos e as validações de hoje ficam como estão (RF-45). Nenhuma página lê a tabela central para exibir (RF-52).
- **Covers**: RF-47 (formulário), RF-48 (formulário e edição), RF-50 (exclusão em massa), RF-45, RF-52, RNF-08, RF-66 (ponto 7)
- **Tests**: `WhatsappNumberResourceTest.php` — casos novos: criar pelo formulário grava a linha central; editar o id troca a linha; apagar pela página e pela exclusão em massa libera; id de outra empresa mostra `TAKEN` no formulário e não cria; os testes existentes passam sem mudança. `WhatsappNumberOwnershipTest.php` — "a number of a cannot be registered in b": com `N` em `a`, cadastrar `N` em `b` é recusado, `b` fica sem o número e a linha continua de `a`; depois de trocar o id em `a`, o antigo pode ir para `b` e o novo não; com o número de `a` só desativado, `b` continua recusada; apagado em `a`, `b` consegue. `RepositoryAuditTest.php` — teste novo: em `app/`, fora de `app/Actions/Whatsapp/`, ninguém cria nem apaga `WhatsappNumber`, e nenhuma página ou Resource cita `WhatsappNumberOwner` ou `WhatsappNumberRegistry` a não ser a regra do formulário.
- **Risk**: Medium — os pontos de extensão do Filament 5 para trocar a gravação precisam ser conferidos na documentação.
- **Dependencies**: T19

### T21 — Leituras da conta da Meta atrás de interface
- **Files**: `app/Services/Whatsapp/WhatsappAccountApi.php` (novo), `app/Services/Whatsapp/GraphWhatsappAccountApi.php` (novo), `app/Services/Whatsapp/UnconfiguredWhatsappAccountApi.php` (novo), `app/Services/Whatsapp/TenantWhatsappAccountApi.php` (novo), `app/Services/Whatsapp/MetaPhoneNumber.php` (novo), `app/Services/Whatsapp/MetaTemplate.php` (novo), `app/Services/Whatsapp/WhatsappAccountUnavailable.php` (novo), `app/Enums/WhatsappAccountFailure.php` (novo), `app/Providers/AppServiceProvider.php`, `tests/Support/FakeWhatsappAccountApi.php` (novo), `tests/Feature/Services/WhatsappAccountApiTest.php` (novo)
- **Change**: interface com `missing(): list<string>` (o que falta para chamar: token, identificador da conta), `phoneNumbers(): list<MetaPhoneNumber>` e `messageTemplates(): list<MetaTemplate>`. `GraphWhatsappAccountApi` faz `GET {conta}/phone_numbers` e `GET {conta}/message_templates` com `Authorization: Bearer` e a versão de `services.whatsapp.graph_version`, páginas de 100, seguindo `paging.next` até 10 páginas e só no host `graph.facebook.com` (contrato em `openapi-meta.yaml`). Erros viram `WhatsappAccountUnavailable` com o motivo (`InvalidToken`, `AccountNotFound`, `AccessDenied`, `Unreachable`, `Other`) e o texto da Meta com o token trocado por `***`. `TenantWhatsappAccountApi` lê token e conta de `TenantSettings` a cada chamada e delega à implementação real ou à "não configurada", como `TenantWhatsappCloudApi`. O serviço não acessa tabela de negócio. Só `GET`: nada é gravado na Meta.
- **Covers**: CT-04, CT-07 (interface à parte), RF-45 (só leitura), RF-67, RF-38 e RF-44 (classificação do erro)
- **Tests**: `WhatsappAccountApiTest.php` — com `Http::fake`, as duas leituras levam o `Bearer` da empresa e a versão configurada e toda requisição registrada é `GET`; duas páginas são juntadas; `paging.next` de outro host não é seguido; a décima primeira página não é pedida; dataset dos erros: 401 ou código 190, 404 ou código 100, 403 ou código 10 e 200, falha de conexão e 5xx viram os motivos certos; a mensagem da exceção nunca contém o token, mesmo quando a resposta falsa o repete; sem token ou sem conta, `missing()` diz o que falta e nenhuma requisição sai.
- **Risk**: Medium — os nomes de campo e os códigos de erro da Meta não foram conferidos na origem (ver Assumptions).
- **Dependencies**: T20

### T22 — Action "Testar conexão"
- **Files**: `app/Actions/Whatsapp/TestWhatsappConnection.php` (novo), `app/Support/WhatsappConnectionReport.php` (novo), `tests/Feature/Actions/Whatsapp/TestWhatsappConnectionTest.php` (novo)
- **Change**: `TestWhatsappConnection::handle(): WhatsappConnectionReport` usa `WhatsappAccountApi`: quando falta token ou conta, não chama a Meta e devolve o relatório com o nome do campo que falta, como aparece na tela; em sucesso, diz que o token vale, que a conta foi encontrada e lista os números (telefone formatado por `PhoneNormalizer::format` e id); em falha, uma mensagem em português por motivo (token recusado; conta não encontrada; acesso à conta negado; Meta inacessível), com o texto que a Meta devolveu quando houver. Nunca lança para quem chama e nunca grava em `whatsapp_numbers` nem na tabela central. O relatório é um valor simples (sem model, sem token), pronto para a tela.
- **Covers**: RF-37, RF-38, RF-39, RF-68
- **Tests**: `TestWhatsappConnectionTest.php` — com o `FakeWhatsappAccountApi` devolvendo 2 números, o relatório traz sucesso e as 2 linhas com telefone e id, e as contagens de `WhatsappNumber` e de linhas centrais não mudam; os quatro motivos produzem quatro mensagens diferentes, em português, sem o token (dataset); sem token, e depois sem conta, o fake não é chamado e o relatório nomeia o campo que falta; uma falha do serviço não vira exceção.
- **Risk**: Low — tradução de resultado.
- **Dependencies**: T21

### T23 — Tela Configurações → WhatsApp: credenciais, endereço e código
- **Files**: `app/Filament/Pages/WhatsappSettings.php` (novo), `resources/views/filament/pages/whatsapp-settings.blade.php` (novo), `app/Providers/Filament/AdminPanelProvider.php`, `tests/Feature/Filament/WhatsappSettingsPageTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php`
- **Change**: grupo de navegação `Configurações` no `AdminPanelProvider` e a página com os nomes fixados. `canAccess()` pergunta à `SettingPolicy`; os métodos de salvar e de gerar código chamam `$this->authorize('configureWhatsapp', Setting::class)` antes da Action, de modo que chamar a operação sem passar pelo `mount` também é recusado. Três campos: identificador da conta (preenchido do banco), token e segredo do aplicativo como campos de senha, sem revelar, que abrem sempre vazios e voltam a vazio depois de salvar na mesma resposta; ao lado de cada um, "preenchido" ou "não preenchido". Salvar chama `SaveWhatsappCredentials`. O endereço de webhook (`route('webhooks.whatsapp')`, no host da empresa, com o esquema e a porta de `APP_URL`) e o código (`EnsureWhatsappVerifyToken` no `mount`) aparecem em campos só de leitura com botão de copiar (Alpine do build local, sem CDN). "Gerar novo código" pede confirmação, avisa que o código antigo deixa de valer na Meta e chama `RotateWhatsappVerifyToken`. Nenhum model em propriedade pública; nenhuma regra na página. Textos em português, com "empresa". `npm run build` ao fim.
- **Covers**: RF-06, RF-08, RF-09, RF-10, RF-11, RF-04, RF-05 (tela), UI-01, UI-02, UI-03, UI-04, UI-08, RNF-08
- **Tests**: `WhatsappSettingsPageTest.php` — Administrador vê o grupo "Configurações" com "WhatsApp"; Gerente e Atendente não veem o grupo e recebem 403 na tela, mesmo com `gerenciar_whatsapp`; uma pessoa com a permissão nova e sem `gerenciar_whatsapp` abre a tela e recebe 403 em Números do WhatsApp; papel de nível 15 com a permissão abre e salva; `call('save')` e `call` da troca de código por quem não tem a permissão são recusados e nada muda; com credenciais salvas, o HTML e o estado do componente não contêm `tok-teste-123` nem `seg-teste-456`, mostram a conta e "preenchido" duas vezes; sem credenciais, "não preenchido"; salvar mudando só a conta mantém token e segredo; a tela não tem ação de remover credencial; o endereço mostrado é o de `route('webhooks.whatsapp')` e começa por `TenantUrl::base()`; abrir duas vezes mostra o mesmo código; "Gerar novo código" só troca depois da confirmação; nenhum texto contém "tenant" ou "inquilino"; o HTML não referencia script ou folha de estilo de outro domínio. `RepositoryAuditTest.php:190` — a lista de páginas passa a trazer `WhatsappSettings` (listar em `ENTREGA.md`); a lista de pastas da linha 220 não muda, porque as páginas ficam em `app/Filament/Pages/`.
- **Risk**: Medium — o segredo não pode voltar ao navegador pelo estado do Livewire.
- **Dependencies**: T22

### T24 — "Testar conexão" na tela
- **Files**: `app/Filament/Pages/WhatsappSettings.php`, `resources/views/filament/pages/whatsapp-settings.blade.php`, `tests/Feature/Filament/WhatsappSettingsPageTest.php`
- **Change**: ação "Testar conexão" que autoriza pela policy, chama `TestWhatsappConnection` e guarda o relatório numa propriedade de dados simples; a view mostra, na própria página e sem recarregar, o sucesso com uma linha por número (telefone e id) ou a falha com o motivo. A página não chama `WhatsappAccountApi` nem `WhatsappCloudApi`. `npm run build` ao fim.
- **Covers**: UI-05, RF-37, RF-38, RF-39, RF-06, RNF-08
- **Tests**: `WhatsappSettingsPageTest.php` — com o fake devolvendo 2 números, a tela mostra que o token vale, que a conta foi encontrada e as 2 linhas; com cada um dos quatro erros, mostra a mensagem daquele erro, sem o token; sem token, mostra o campo que falta e o fake não é chamado; quem não tem a permissão não consegue acionar.
- **Risk**: Low — casca sobre a Action.
- **Dependencies**: T23

### T25 — Tutorial da Meta
- **Files**: `app/Filament/Pages/WhatsappTutorial.php` (novo), `resources/views/filament/pages/whatsapp-tutorial.blade.php` (novo), `resources/views/filament/pages/whatsapp-settings.blade.php`, `tests/Feature/Filament/WhatsappTutorialPageTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php`
- **Change**: página do grupo `Configurações`, guardada pela mesma policy, com os oito passos na ordem da SPEC (criar a conta de desenvolvedor; verificar a empresa; criar o aplicativo; gerar o token permanente do usuário de sistema; registrar o número; colar o webhook e o código de verificação; assinar os eventos de mensagens; criar o modelo de retomada), cada um com título, texto e um lugar marcado para a imagem (um bloco com `data-tutorial-image="N"`, sem arquivo de imagem). No passo 6 aparecem o endereço de webhook e o código da própria empresa (lidos pelos mesmos caminhos da tela). Link para a tela, e a tela ganha o link para o tutorial. Um markup só, com classes `lg:`; onde o nome do produto aparece, vem de `config('app.name')`. Nenhuma captura de tela entra no repositório. `npm run build` ao fim.
- **Covers**: RF-53, RF-54, RF-55, UI-04, UI-07, UI-08, RF-06
- **Tests**: `WhatsappTutorialPageTest.php` — 200 para quem tem a permissão e 403 para quem não tem; os oito títulos aparecem na ordem; há 8 lugares de imagem, um por passo; o passo 6 mostra o endereço e o código da empresa; a tela tem link para o tutorial e o tutorial para a tela; a view não tem bloco separado para celular (sem `hidden lg:block` duplicando conteúdo) e não contém o nome do produto escrito à mão; nenhum arquivo de imagem novo em `public/` ou `resources/`. `RepositoryAuditTest.php:190` — a lista de páginas passa a trazer `WhatsappTutorial`.
- **Risk**: Low — conteúdo estático com dois valores da empresa.
- **Dependencies**: T24

### T26 — Token e segredo fora de log, resposta e rastro
- **Files**: `tests/Feature/Config/WhatsappSecretsLeakTest.php` (novo); correções nos arquivos de T05 a T24 se algo vazar
- **Change**: um teste que liga um ouvinte de `MessageLogged`, junta mensagem, contexto e o rastro de toda exceção reportada, e exercita com `tok-teste-123` e `seg-teste-456`: salvar pela tela; "Testar conexão" com erro da Meta; envio com falha; webhook com assinatura errada; e uma exceção forçada em cada um desses caminhos. O que vazar é corrigido na origem (`#[SensitiveParameter]`, limpeza do texto de erro, contexto de log sem cabeçalhos).
- **Covers**: RF-05, RNF-03
- **Tests**: `WhatsappSecretsLeakTest.php` — nos cinco caminhos, o conteúdo capturado do log, o corpo das respostas HTTP, as notificações enviadas e o `delivery_error` gravado não contêm nenhum dos dois valores; o rastro de uma exceção lançada de dentro de `TenantSettings::setWhatsappToken()` e de `VerifyMetaSignature` não traz o valor do parâmetro.
- **Risk**: Medium — a prova depende de exercitar todos os caminhos; um caminho esquecido passa em branco.
- **Dependencies**: T25

### T27 — "Buscar da Meta" em Números do WhatsApp
- **Files**: `app/Actions/Whatsapp/ListMetaPhoneNumbers.php` (novo), `app/Actions/Whatsapp/ImportMetaPhoneNumbers.php` (novo), `app/Filament/Resources/WhatsappNumbers/Pages/ListWhatsappNumbers.php`, `tests/Feature/Actions/Whatsapp/ImportMetaPhoneNumbersTest.php` (novo), `tests/Feature/Filament/WhatsappNumberResourceTest.php`
- **Change**: `ListMetaPhoneNumbers::handle()` devolve, para cada número da conta, o id, o telefone e a marca: cadastrável, "já cadastrado" (o id ou o telefone já existe na empresa) ou "não cadastrável" com o motivo (telefone que `PhoneNormalizer` não reconhece); sem token ou sem conta, ou com erro da Meta, lança `WhatsappActionNotAllowed` com o motivo em português (sem token: aponta para Configurações → WhatsApp), sem chamar a Meta no primeiro caso. `ImportMetaPhoneNumbers::handle(array $phoneNumberIds): int` busca de novo na Meta, ignora o que não veio dela e o que já está cadastrado, e cria cada escolhido por `RegisterWhatsappNumber` (nome inicial: o telefone formatado; o primeiro número da empresa nasce padrão, como no formulário); um id que é de outra empresa interrompe com `TAKEN` e não cria aquele número. Na lista, a ação de cabeçalho "Buscar da Meta" fica ao lado de "Criar", visível para quem tem `gerenciar_whatsapp`, e abre uma janela com uma linha por número e seleção por item; o item já cadastrado ou não cadastrável aparece marcado e não é escolhível. A página só chama as duas Actions. `npm run build` ao fim.
- **Covers**: RF-40, RF-41, RF-44, RF-45, RF-47 ("Buscar da Meta"), RF-48, UI-06, RF-68, RNF-08
- **Tests**: `ImportMetaPhoneNumbersTest.php` — com 3 números no fake, a lista traz os 3; escolher 1 cria 1 `WhatsappNumber` com o id e o telefone canônico da Meta e 1 linha central, e os outros 2 não existem; um já cadastrado vem marcado e, se for escolhido à força, não é criado de novo; um id que a tabela central aponta para outra empresa não é criado e a mensagem é `TAKEN`; sem token o fake não é chamado e a mensagem aponta para a tela; com erro do fake nada é criado. `WhatsappNumberResourceTest.php` — a ação aparece para quem tem `gerenciar_whatsapp`; a janela traz uma linha por item com as marcas; o cadastro à mão continua funcionando (testes existentes sem mudança).
- **Risk**: Medium — janela com seleção e itens desabilitados no Filament 5.
- **Dependencies**: T26

### T28 — Modelos importáveis: regra e Actions
- **Files**: `app/Support/MetaTemplateEligibility.php` (novo), `app/Models/WhatsappTemplate.php`, `app/Filament/Resources/WhatsappTemplates/Schemas/WhatsappTemplateForm.php`, `app/Actions/Whatsapp/ListMetaTemplates.php` (novo), `app/Actions/Whatsapp/ImportMetaTemplates.php` (novo), `tests/Unit/Support/MetaTemplateEligibilityTest.php` (novo), `tests/Feature/Actions/Whatsapp/ImportMetaTemplatesTest.php` (novo)
- **Change**: a expressão que recusa variável diferente de `{{1}}` e `{{2}}` sai do formulário para uma constante de `WhatsappTemplate`, usada pelo formulário (comportamento idêntico) e por `MetaTemplateEligibility`. A regra recebe um `MetaTemplate` e devolve os dados do cadastro (nome, idioma, categoria, corpo do componente `BODY`, "usa o nome do contato" quando o corpo tem `{{1}}`, "usa o nome de quem atende" quando tem `{{2}}`) ou o motivo em português: categoria que o cadastro não conhece; variável fora de `{{1}}` e `{{2}}`; `{{2}}` sem `{{1}}`; nome fora de minúsculas, números e sublinhado ou acima de 100; idioma acima de 10; corpo ausente ou acima de 1.024; cabeçalho com `format` diferente de `TEXT` ou com `{{`; botão de endereço com `{{` e botão de código. Cabeçalho de texto fixo, rodapé e botão fixo não impedem. `ListMetaTemplates::handle()` devolve só os aprovados, cada um com nome, idioma, categoria, corpo e a marca. `ImportMetaTemplates::handle(array $templates, int $whatsappNumberId): int` busca de novo, cria os escolhidos que são cadastráveis e ainda não existem para o mesmo número, nome e idioma, ligados ao número escolhido. Erros como em T27.
- **Covers**: RF-42, RF-43, RF-44, RF-68
- **Tests**: `MetaTemplateEligibilityTest.php` (unitário, dataset) — cabeçalho de imagem, variável no cabeçalho, botão de endereço com variável, botão de código, `{{3}}` no corpo, `{{2}}` sem `{{1}}`, categoria de autenticação: cada um com o seu motivo; cabeçalho de texto fixo com rodapé e botão de resposta rápida fixo é cadastrável com o corpo da Meta; `{{1}}` liga "usa o nome do contato"; `{{1}}` e `{{2}}` ligam as duas marcas. `ImportMetaTemplatesTest.php` — com 2 aprovados, 1 pendente e 1 recusado, a lista traz só os 2 com os quatro dados; escolher 1 e um número cria 1 `WhatsappTemplate` igual ao da Meta, ligado ao número; um não cadastrável escolhido à força não é criado; o já cadastrado para o mesmo número, nome e idioma não é criado de novo; sem token e com erro, nada é criado. Os testes existentes de `WhatsappTemplateResourceTest.php` passam sem mudança.
- **Risk**: Medium — mexe numa validação do formulário de hoje; a extração precisa ser idêntica.
- **Dependencies**: T27

### T29 — "Buscar da Meta" em Modelos de mensagens
- **Files**: `app/Filament/Resources/WhatsappTemplates/Pages/ListWhatsappTemplates.php`, `tests/Feature/Filament/WhatsappTemplateResourceTest.php`
- **Change**: ação de cabeçalho "Buscar da Meta" ao lado de "Criar", para quem tem `gerenciar_whatsapp`: abre a janela com uma linha por modelo aprovado (nome, idioma, categoria, corpo), a marca de "já cadastrado" ou de "não cadastrável" com o motivo, seleção por item e a escolha do número cadastrado por onde saem. A página só chama `ListMetaTemplates` e `ImportMetaTemplates`; sem número cadastrado, a janela diz para cadastrar um número antes. `npm run build` ao fim.
- **Covers**: UI-06, RF-42, RF-43 (marca na lista), RF-45, RNF-08
- **Tests**: `WhatsappTemplateResourceTest.php` — casos novos: a ação aparece para quem tem `gerenciar_whatsapp` e não para quem não tem; a janela traz uma linha por item devolvido, com as marcas e os motivos; escolher 1 modelo e 1 número cria o modelo; o `FakeWhatsappAccountApi` só registra leituras; o cadastro à mão continua (testes existentes sem mudança).
- **Risk**: Medium — mesma janela de T27, com um campo a mais.
- **Dependencies**: T28

### T30 — Matriz dos 9 pontos e auditoria do que não muda
- **Files**: `tests/Tenancy/WhatsappIsolationMatrixTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php`
- **Change**: fechar a prova. `WhatsappIsolationMatrixTest.php` fixa, para cada um dos 9 pontos do RF-66, o arquivo de `tests/Tenancy` e o nome do teste que o prova (webhook de `a` recusado em `b`; código de `a` não vale em `b`; mensagem de `a` não aparece em `b`; aviso de `a` não altera `b`; mídia de `a` só na raiz de `a`; token por empresa, inclusive em job; número de `a` não cadastrável em `b`; credenciais de `a` ausentes em `b`; acionamento de `a` com o endereço de `a`), no desenho de `IsolationMatrixTest.php`, com nomes de função próprios (o arquivo da fase 1 não é alterado). `RepositoryAuditTest.php` ganha: nenhuma referência a `WhatsappAccountApi` em `app/Filament`, `app/Livewire` e `app/Http`; `WhatsappCloudApi` nesses lugares só na consulta `isConfigured()` de `ConversationThread`, que já existe; a assinatura de `handle()` das sete Actions do RF-70 é a de hoje (lista fixa de parâmetros e tipos); as 8 permissões antigas com os mesmos valores; nenhum arquivo de `tests/` chama `Http::` sem `Http::fake` no mesmo arquivo para os hosts da Meta e do n8n.
- **Covers**: RF-66, RNF-02, RNF-08, RF-52, RF-67, RF-70, RF-71
- **Tests**: os dois arquivos acima; os 11 pontos de `IsolationMatrixTest.php` continuam verdes sem mudança.
- **Risk**: Low — só testes.
- **Dependencies**: T29

### T31 — `docs/envio-whatsapp.md`, `docs/api-n8n.md` e `docs/dominio.md`
- **Files**: `docs/envio-whatsapp.md`, `docs/api-n8n.md`, `docs/dominio.md`, `tests/Feature/Docs/WhatsappDocsTest.php` (novo)
- **Change**: `docs/envio-whatsapp.md` — token, conta e segredo do aplicativo informados na tela de cada empresa; sem `WHATSAPP_TOKEN` no `.env` do servidor; a tela, o webhook da empresa (`/webhooks/whatsapp`, CT-01 e CT-02), "Testar conexão" e "Buscar da Meta"; os avisos de entrega chegam pelo webhook da empresa, não mais repassados pelo n8n; a marca nova do Chat. `docs/api-n8n.md` — o fluxo esperado começa com o produto acionando o n8n; `POST /whatsapp/inbound` continua descrita, sem mudança de formato, com a nota de que o fluxo deixou de usá-la; sai a linha de `WHATSAPP_TOKEN` da tabela de variáveis; entra a descrição do webhook da empresa ou o apontamento para `docs/envio-whatsapp.md`; mensagem duplicada não aciona a IA de novo. O formato das seis rotas não muda. `docs/dominio.md:120` — a frase "sem token (`WHATSAPP_TOKEN` vazio...)" passa a falar da empresa sem token configurado (fora da lista da SPEC; ver Open Questions). Exemplos sempre inventados.
- **Covers**: RF-56, RF-57, CT-01 (caminho registrado em documento), RNF-06
- **Tests**: `WhatsappDocsTest.php` — `docs/envio-whatsapp.md` não instrui a pôr a variável do token no `.env`, cita a tela, `/webhooks/whatsapp` e "Testar conexão" e não diz que o n8n repassa os avisos de entrega; `docs/api-n8n.md` traz as quatro mudanças e continua descrevendo as seis rotas com os mesmos caminhos; nenhum dos três documentos traz o nome da variável (termo montado por concatenação).
- **Risk**: Low — documentos; a revisão do diff confirma que o formato das rotas não mudou.
- **Dependencies**: T30

### T32 — Fluxo do n8n sem o webhook da Meta (só nos documentos)
- **Files**: `docs/ia/workflow.json`, `docs/ia/workflow.md`, `tests/Feature/Docs/AiWorkflowJsonTest.php`
- **Change**: no `workflow.json` saem os nós "Webhook Meta (verificação)", "Webhook Meta (mensagens)", "Inbound" e os que só existiam para eles ("Configuração (verificação)", "Responder verificação", "Extrair value", "Filtro"), com as ligações; a única entrada é o webhook que confere o segredo da plataforma; o nó "Configuração" perde `app_url` e nenhum nó lê endereço de API de campo de configuração: toda chamada à API usa o `company_url` do corpo; os nós "Mídia: listar", "Mídia: obter URL", "Mídia: baixar" e "Mídia: anexar" e as ligações deles com "Rota" ficam byte a byte como estão; agrupamento, teto e descarte de resposta atrasada ficam como estão; a credencial `Meta WhatsApp (Bearer)` continua nos nós de mídia e de envio. O nó do prompt e `docs/ia/prompt.md` não mudam. `docs/ia/workflow.md` descreve essas regras, a limitação "a IA responde só para a empresa cujas credenciais estão no n8n, até a fase 3", o passo de operação para as outras empresas (desligar "atendida pela IA" na etapa, pela tela de Etapas), o acionamento por job com até 3 tentativas (10 s e 30 s) e o fato de que mensagem duplicada não aciona a IA de novo (rede de segurança: `ai:watch-replies` e "Fazer a IA responder"). O arquivo é editado como JSON; nada é publicado, lido ou alterado no n8n.
- **Covers**: RF-58, RF-59, RF-60
- **Tests**: `AiWorkflowJsonTest.php` — os testes das linhas 48, 183, 402 e 412 trocam as afirmações do nó "Inbound" e do webhook da Meta pelas novas: não existe nó de webhook da Meta nem nó que chame `/api/integrations/whatsapp/inbound`; nenhum nó de API lê endereço de campo de configuração; os quatro nós de mídia e as ligações com "Rota" são os mesmos (comparados com um retrato fixado no teste). Os testes das linhas 96, 383, 428, 448, 473 e 494 citam nós ou campos que saem: ajustar só o necessário e listar cada um em `ENTREGA.md` (ver Open Questions). O teste do prompt (linha 86) passa sem mudança e `docs/ia/prompt.md` não aparece no diff.
- **Risk**: Medium — JSON grande editado à mão; um nó de mídia tocado por engano reprova a tarefa.
- **Dependencies**: T31

### T33 — `CLAUDE.md`, `AGENTS.md` e `docs/agents/`
- **Files**: `CLAUDE.md`, `AGENTS.md`, `docs/agents/project_overview.md`, `docs/agents/architecture.md`, `docs/agents/tech_stack.md`, `docs/agents/domain_rules.md`, `docs/agents/api_contracts.md`, `docs/agents/data_model.md`, `docs/agents/dependencies.md`, `docs/agents/coding_guidelines.md`, `tests/Feature/Docs/AgentDocsTest.php`
- **Change**: atualizar à mão o que deixou de ser verdade: token único no `.env`, "sem `WHATSAPP_TOKEN` nada é enviado", entrada das mensagens só pelo n8n, banco central com cinco tabelas, oito permissões, três grupos de navegação. Descrever: as quatro configurações novas da empresa, a tela Configurações → WhatsApp e o tutorial, a permissão `configurar_whatsapp`, o webhook `/webhooks/whatsapp` com assinatura, o job `TriggerAiReply`, a tabela central `whatsapp_number_owners`, as Actions de `app/Actions/Whatsapp/`, `/up` em qualquer host e as travas de 5 e 15 minutos. No `CLAUDE.md`: a seção "Empresas" (configurações, banco central, "Limites até as próximas fases" sem o token), "Ambiente" (`.env` sem a variável), o padrão 1 (Actions de número) e "Fora de escopo" (saem "WhatsApp por empresa" e a tela de configurações do WhatsApp; ficam IA por empresa e as demais). As quatro regras absolutas não são tocadas: o `git diff` da seção é vazio. `docs/agents/` e `AGENTS.md` mantêm o aviso de que são gerados pelo `/ai-context`.
- **Covers**: RF-61, RF-62
- **Tests**: `AgentDocsTest.php` — casos novos: nenhum dos três conjuntos afirma que o token vem do `.env` nem que a Meta fala com o n8n; os três citam a tela, o webhook da empresa e a tabela central; os testes das linhas 149 (aviso do `/ai-context`) e 205 (quatro regras) passam sem mudança. Conferência do `git diff` da seção "Regras absolutas" antes do commit: vazio.
- **Risk**: Medium — o `CLAUDE.md` guarda as regras do dono; qualquer diff na seção de regras reprova a tarefa.
- **Dependencies**: T32

### T34 — Entrega final ao dono
- **Files**: `.spec/features/fase-2-whatsapp/ENTREGA.md`
- **Change**: fechar `ENTREGA.md` com: a duração final da suíte contra a linha de base de T01; a lista completa de testes alterados ou removidos com o comportamento que deixou de existir, conferida contra a lista esperada do RF-65; os "Passos do dono" copiados da seção de mesmo nome deste plano, escritos para ele rodar e nunca executados; a confirmação de que nenhuma tarefa rodou `ai:publish-workflow`, chamou a API do n8n ou chamou `graph.facebook.com`, e de que nenhum arquivo de imagem de captura de tela entrou no diff. Rodar os três portões e `npm run build` uma última vez e parar no último commit local, sem merge nem push.
- **Covers**: RF-65, RF-60, RNF-01, RNF-06, RNF-07, RNF-09, UI-08
- **Tests**: os três portões e `npm run build` verdes; conferência do conteúdo de `ENTREGA.md`.
- **Risk**: Low — registro e conferência.
- **Dependencies**: T33

## Execution Phases

| Phase | Tasks | Parallel-safe? |
|-------|-------|----------------|
| 1 — Linha de base e dois pontos de operação | T01, T02, T03 | Não: T01 mede antes de qualquer mudança; T02 e T03 em sequência |
| 2 — Permissão e configurações da empresa | T04, T05, T06 | Não: T06 depende de T05; T05 usa a permissão só nos testes de T04 |
| 3 — Token da empresa no envio | T07, T08, T09 | Não: T08 e T09 provam e ajustam o que T07 liga |
| 4 — Webhook da empresa: verificação e recebimento assinado | T10, T11 | Não: mesma rota, mesmo controller e `bootstrap/app.php` |
| 5 — Webhook: regras do lote e resposta à Meta | T12, T13, T14 | Não: mesma Action (`HandleMetaWebhook`) |
| 6 — Acionar a IA depois de receber | T15, T16, T17 | Não: T16 despacha o job de T15; T17 prova o conjunto |
| 7 — Tabela central de números | T18, T19, T20 | Não: T19 usa o registro de T18; T20 chama as Actions de T19 |
| 8 — Leituras da Meta e teste de conexão | T21, T22 | Não: T22 usa a interface de T21 |
| 9 — Tela Configurações → WhatsApp e tutorial | T23, T24, T25, T26 | Não: mesma página e mesmas views; T26 prova o conjunto |
| 10 — Buscar da Meta | T27, T28, T29 | T27 e T28 tocam arquivos distintos, mas o plano as mantém em ordem; T29 depende de T28 |
| 11 — Matriz de isolamento e auditoria | T30 | Tarefa única |
| 12 — Documentos e fluxo | T31, T32 | Sim entre si (arquivos distintos); mantidas em ordem |
| 13 — Documentação de agentes e entrega | T33, T34 | Não: T34 fecha o que T33 produz |

As fases são sequenciais: o `ralph.sh` roda uma por sessão, exige a suíte verde e faz um commit por fase. Cada fase deixa a suíte, o PHPStan nível 7 e o Pint verdes por si.

## Contracts emitted

| Artifact | Path | RFs covered | Compatibility |
|---|---|---|---|
| OpenAPI 3.1 — webhook da empresa (CT-01, CT-02) e chamada ao n8n (CT-03) | `.spec/features/fase-2-whatsapp/openapi.yaml` | RF-12 a RF-24 (webhook); RF-25 a RF-29 (chamada ao n8n) | O webhook é rota nova (`/webhooks/whatsapp`), sem conflito com as seis rotas de `.spec/features/fase-0-fundacao/openapi.yaml`. O esquema `AiReplyRequest` é idêntico ao de `.spec/features/fase-1-empresas/openapi.yaml`: muda só quem origina a chamada. Compatível. |
| OpenAPI 3.1 — leituras do produto na Graph API da Meta (CT-04) | `.spec/features/fase-2-whatsapp/openapi-meta.yaml` | RF-37 a RF-45 | Contrato de consumo de API de terceiro, novo no repositório. Caminhos e campos seguem a sugestão da SPEC e não foram conferidos contra a documentação da Meta (ver Assumptions). |

Não emitidos, de propósito: CT-09 (as seis rotas `/api/integrations/*`) não muda e já tem contrato em `.spec/features/fase-0-fundacao/openapi.yaml`; CT-05, CT-06, CT-07, CT-08 e CT-10 são configurações, permissão, interface PHP, tabela e ambiente, sem formato REST, gRPC ou de evento (os nomes estão na tabela "Nomes fixados pelo plano"). Nenhum evento novo: os eventos de tempo real da fase 1 (`.spec/features/fase-1-empresas/asyncapi.yaml`) não mudam, e o job `TriggerAiReply` é interno, descrito em CT-03.

## Risks

| Risk | Blast radius | Mitigation | Rollback |
|------|-------------|------------|----------|
| Token de uma empresa usado no envio de outra (instância do cliente que sobrevive à troca de empresa no worker) | Mensagens de uma empresa saindo pela conta de outra | T07 não guarda token no cliente: lê `TenantSettings` a cada chamada; T08 prova com um worker e dois jobs seguidos e com a troca de token entre despacho e execução | Reverter a fase 3; sem token nas empresas, nada é enviado |
| Webhook público aceitar corpo sem prova de origem | Mensagens falsas gravadas em qualquer empresa | Assinatura sobre o corpo bruto, em tempo constante, antes de ler o conteúdo (T11); 404 sem segredo do aplicativo; teste com o segredo de outra empresa em `tests/Tenancy` | Reverter a fase 4; a rota `integrations/whatsapp/inbound` continua |
| Token ou segredo do aplicativo vazar em log, tela ou rastro | Conta da Meta de uma empresa | `#[SensitiveParameter]`, limpeza do texto de erro da Meta, campos que nunca são preenchidos do banco, teste de vazamento em cinco caminhos (T26) | Corrigir na origem; o dono troca o token na Meta e na tela |
| Gravação em duas conexões deixar número órfão ou id preso na tabela central | Empresa impedida de cadastrar o próprio número | Central primeiro, dentro de transação central; índice único decide a corrida; testes forçando cada falha (T19) | Reverter a fase 7; a tabela central é só diagnóstico e pode ser limpa pelo dono |
| Fila `sync` em produção faria o n8n ser chamado dentro da requisição do webhook | Resposta lenta à Meta e reenvio de lotes | O contrato exige fila real (`database` hoje); T16 afirma com `Queue::fake` que nada sai na requisição; registrado nos "Passos do dono" | Ajuste de `.env` pelo dono |
| Webhook sem limitador (decisão do RF-23) recebe tráfego sem assinatura | Uma leitura de `settings` e um HMAC por requisição recusada | Recusa antes de qualquer gravação e de ler o JSON; ver Open Questions sobre um limitador só para recusas | Limitador na borda (servidor web), pelo dono |
| A IA deixa de responder para toda empresa entre o merge e a publicação do fluxo novo | Conversas com a IA paradas; a vigia marca em 5 minutos e a equipe assume | Documentos e `workflow.json` prontos em T32; passo do dono listado; `ai:watch-replies` e "Fazer a IA responder" continuam | O dono publica o fluxo; até lá a Meta continua apontando para o n8n |
| Empresa sem credenciais no n8n com etapa da IA ligada: o fluxo é acionado, a API recusa o segredo e ninguém responde | Leads esperando até a vigia avisar | Limitação aceita pela SPEC; passo de operação documentado em `docs/ia/workflow.md` (desligar "atendida pela IA" na etapa) | Desligar a etapa da IA na empresa |
| Permissão nova ausente nos bancos de empresa que já existem (não há migration de empresa nova) | Administradores das empresas de exemplo locais sem a tela (Super Admin passa) | Decisão registrada: o dono recria o ambiente local; não há instalação com dados | Recriar o ambiente pelos "Passos do dono" |
| Nomes de campo ou códigos de erro da Meta diferentes do previsto | "Testar conexão" e "Buscar da Meta" com mensagem genérica ou lista vazia | Tudo atrás de `WhatsappAccountApi`; o motivo `Other` mostra o texto da Meta; conferência na documentação pública em T21 | Ajuste dentro de `GraphWhatsappAccountApi` |
| Suíte de 12 minutos rodada inteira a cada tarefa | Execução do `ralph.sh` de muitas horas | Testes novos baratos (sem criar banco, datasets); durante o TDD roda-se só o arquivo da tarefa; ver Open Questions sobre a frequência do portão 1 | — |
| Edição manual do `workflow.json` tocar um nó de mídia | Fluxo documentado diferente do que a SPEC fixa | Retrato dos quatro nós de mídia fixado no teste (T32) | Reverter o arquivo para o commit anterior |
| Pontos de extensão do Filament 5 (trocar a gravação de criar, editar e apagar; janela com seleção) diferentes do lembrado | Fases 7, 9 e 10 | Consulta à documentação pelo `search-docs` antes de usar; as regras ficam nas Actions, a tela é casca | Trocar o gancho; as Actions não mudam |

### Passos do dono (para ele rodar; quem executa nunca roda)

Quem executa copia este bloco para `ENTREGA.md` (T34) e não roda nenhum destes comandos.

Antes do `ralph.sh`:

1. Criar a branch a partir da `dev`: `git switch dev && git switch -c feature/fase-2-whatsapp`. Versionar a pasta `.spec/features/fase-2-whatsapp/` nela, se quiser o plano no histórico.
2. Conferir que os containers do Sail estão de pé (`pgsql` e `redis`): a suíte depende dos dois.

Depois da fase, no ambiente local:

3. Tirar a linha `WHATSAPP_TOKEN=` do `.env` local (ela deixa de ser lida).
4. Aplicar a migration central nova, para frente: `vendor/bin/sail artisan migrate`.
5. Dar a permissão nova às empresas de exemplo. Não há migration de empresa para isso: recrie o ambiente local. O `vendor/bin/sail psql` não repassa `-c`: abra o prompt e digite as linhas.

   ```
   vendor/bin/sail psql
   DROP DATABASE IF EXISTS empresa_exemplo;
   DROP DATABASE IF EXISTS empresa_exemplo2;
   \q
   vendor/bin/sail artisan migrate:fresh --seed
   vendor/bin/sail artisan cache:clear
   ```

   Sem recriar, só o Super Admin (`admin@example.com`) abre Configurações → WhatsApp nas empresas de exemplo.
6. `npm run build` e, com a fila de pé (`vendor/bin/sail artisan queue:work --queue=whatsapp,media,default`), abrir `http://exemplo.localhost` (com a porta de `APP_URL`), menu Configurações → WhatsApp.
7. Em cada empresa real: seguir o tutorial do painel, colar o identificador da conta, o token e o segredo do aplicativo na tela, usar "Testar conexão", copiar o endereço de webhook e o código de verificação para o aplicativo da Meta e assinar o campo de mensagens. As capturas de tela do tutorial são suas: os lugares estão marcados na página.
8. No n8n (só o dono): publicar o fluxo de `docs/ia/workflow.json`; tirar do aplicativo da Meta o webhook que apontava para o n8n; manter a credencial `Meta WhatsApp (Bearer)` e a `X-Integration-Secret` da empresa que a IA atende. Nas outras empresas, desligar "atendida pela IA" na etapa, pela tela de Etapas.
9. Em produção (só o dono): `php artisan migrate --force`; conferir que `QUEUE_CONNECTION` não é `sync` e que o worker atende a fila `default`; tirar `WHATSAPP_TOKEN` do `.env`. Não há migration de empresa nesta fase.

## Open Questions

- **Frequência do portão 1 (suíte inteira).** O `CLAUDE.md` pede os três portões ao fim de cada tarefa; com 34 tarefas e a suíte em cerca de 12 minutos, são perto de 7 horas só de suíte. O plano mantém a regra do dono como está escrita e manda rodar só o arquivo da tarefa durante o TDD. Se o dono aceitar a suíte inteira uma vez por fase (13 vezes, antes de cada commit) e, por tarefa, o arquivo da tarefa mais PHPStan e Pint, a execução cai para menos da metade. Impacto de não decidir: nenhum na correção, só no tempo.
- **Testes de `AiWorkflowJsonTest.php` fora da lista do RF-65.** A SPEC lista as linhas 48, 183, 402 e 412. Tirar os nós da Meta e o campo `app_url` também alcança as linhas 96 (lista de campos de "Configuração" e o nó "Configuração (verificação)"), 383, 428, 448, 473 e 494 (segredos e regra de endereço, "uma empresa só com WhatsApp"). O plano manda ajustar só o necessário e listar cada um em `ENTREGA.md`. Se o dono quiser a lista do RF-65 fechada, a SPEC precisa trazer essas linhas.
- **`docs/dominio.md:120` cita `WHATSAPP_TOKEN`.** O documento não está no item 10 da SPEC, mas a frase deixa de ser verdade. T31 corrige essa frase só. Se o dono preferir não tocar no arquivo nesta fase, basta tirar o arquivo de T31.
- **RNF-08 e a consulta que já existe no Chat.** `app/Livewire/Chat/ConversationThread.php:557` chama `WhatsappCloudApi::isConfigured()` direto de um componente Livewire. A regra de arquitetura diz "nunca chamar `WhatsappCloudApi` de tela"; a SPEC diz que o Chat não muda (RF-71). O plano segue a SPEC e a arquitetura ao mesmo tempo no que é novo (nenhuma chamada nova de tela) e deixa essa consulta como está: ela não vai à Meta. A auditoria de T30 a aceita como única exceção. Se o dono quiser tirá-la, é uma tarefa a mais que mexe no Chat.
- **Limitador para requisições recusadas no webhook.** O RF-23 pede que um `POST` bem assinado nunca seja limitado; a SPEC não fala das recusadas. Hoje o plano não põe limitador nenhum na rota. Um limitador só para assinatura inválida protegeria a leitura de `settings` e o HMAC de uma enxurrada, sem tocar no RF-23; fica fora desta fase por não ter requisito.
- **Permissão em empresa que já exista em produção.** A SPEC afirma que não há instalação com dados. Se, na hora do deploy, já houver empresa criada, ela fica sem a permissão `configurar_whatsapp` nos papéis (o Super Admin passa por `Gate::before`). `InitialContent::installConfigureWhatsappPermission()` existe, mas nenhum comando a chama: seria preciso um comando pequeno rodado por `tenants:each`, que não tem requisito nesta SPEC.
- **`tenants:each` nas regras de execução.** O RNF-07 e o `AGENTS.md` incluem `tenants:each` entre os comandos que quem executa não roda; o `CLAUDE.md` cita `tenants:create` e `tenants:settings` nominalmente. O plano segue a leitura mais restrita: nenhum comando `tenants:*` é rodado fora da suíte.
- **Mensagem duplicada não aciona a IA de novo.** O nó "Filtro" de hoje aciona de novo quando a Meta reenvia uma mensagem e a resposta anterior não foi gravada. Com o RF-28 isso deixa de existir; a rede de segurança passa a ser `ai:watch-replies` e "Fazer a IA responder" (RF-58). É decisão da SPEC; fica aqui porque muda um comportamento de recuperação que existe hoje.

## Assumptions

- A empresa de teste nasce sem credenciais do WhatsApp, o que reproduz o "sem token" de hoje: os testes existentes desse comportamento seguem sem mudança — evidência: `phpunit.xml:50` força a variável vazia e `tests/Pest.php` só troca o cliente por `fakeWhatsapp()`.
- `tests/Feature` roda numa transação também na conexão central (`tests/Support/InTestTenant.php` abre as duas): linhas de `whatsapp_number_owners` gravadas por um teste não chegam ao seguinte. A SPEC (FLEXIBLE) supõe o contrário; o código foi conferido. Em `tests/Tenancy` a limpeza é por `TestTenants::cleanCentral()`, estendida em T18.
- Nenhuma migration de empresa nova pode chamar `InitialContent` nem vir depois da de conteúdo inicial — evidência: `tests/Feature/Database/ConsolidatedSchemaTest.php` ("the only one that installs content") e `tests/Tenancy/CentralSchemaTest.php` (a última termina em `_insert_initial_content.php`). Por isso a permissão chega às empresas novas por `install()` e às locais do dono pela recriação do ambiente.
- A descoberta padrão de policies do Laravel liga `App\Models\Setting` a `App\Policies\SettingPolicy` — [UNVERIFIED] nesta base (as policies de hoje seguem o mesmo padrão de nomes; nenhuma é registrada à mão em `AppServiceProvider`).
- O Filament 5 permite trocar a gravação das páginas de criar e de editar e das ações de apagar (individual e em massa) por uma chamada própria, e montar uma janela de ação com seleção por item e itens desabilitados — [UNVERIFIED]: lembrado de versões anteriores; quem executa confere pelo `search-docs` antes de T20, T27 e T29.
- O evento agendado expõe a validade da trava em `expiresAt` (minutos) — [UNVERIFIED]: `withoutOverlapping` já é lido assim em `tests/Feature/Console/ScheduleTest.php`; T03 confere.
- O worker da suíte (`queue:work --stop-when-empty`, como em `tests/Tenancy/QueueIsolationTest.php`) respeita `$tries` e `$backoff` de um job na conexão `database`; para não esperar 10 s e 30 s de verdade, o teste de T16 adianta o relógio ou libera os jobs reservados — [UNVERIFIED] quanto ao melhor jeito; a afirmação sobre os valores declarados fica em T15.
- Caminhos e campos da Graph API: `GET /{conta}/phone_numbers` (`id`, `display_phone_number`) e `GET /{conta}/message_templates` (`name`, `language`, `category`, `status`, `components`), com `paging.next` — [UNVERIFIED]: vêm da seção FLEXIBLE da SPEC; quem planejou não acessa a Meta. Os códigos de erro (190 para token, 100 para objeto inexistente, 10 e 200 para permissão) também — [UNVERIFIED].
- A Meta assina o corpo exatamente como o envia e o PHP entrega esses bytes em `$request->getContent()` sem reescrever — [UNVERIFIED] atrás de proxy que recomprima; a conferência é no piloto do dono.
- `QUEUE_CONNECTION` em produção é `database` e o worker atende `whatsapp,media,default` — evidência: `AGENTS.md`, seção 4; [UNVERIFIED] quanto ao `.env` de produção, que ninguém além do dono lê.
- O nome inicial de um número importado é o telefone formatado: a SPEC não pede o nome verificado da Meta, e o campo `label` é obrigatório no cadastro; a pessoa troca depois pela edição.
- A contradição entre a SPEC e os documentos de arquitetura atuais (token único, entrada só pelo n8n, banco central com cinco tabelas, oito permissões) é a própria mudança aprovada pelo dono, não um conflito a resolver; T33 atualiza os documentos.
- Nenhum dado de produção existe e nenhuma empresa tem WhatsApp ligado; não há conversão (SPEC, "Ponto de partida").
