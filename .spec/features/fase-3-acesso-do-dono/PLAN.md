# Implementation Plan

## Request Summary

- Objective: dar ao dono da plataforma um login no domínio central, em `/plataforma`, com guarda, provedor e sessão próprios, segundo fator obrigatório por aplicativo autenticador, uma tela "Nova empresa" sobre `App\Actions\Tenants\CreateTenant` (com trava central por subdomínio e entrega única de endereço, e-mail, senha e segredo da API) e uma lista de empresas só de leitura. A pessoa da plataforma é uma tabela central nova, criada e reaberta só por comando.
- Scope: in — itens 1 a 8 da SPEC (tabela central de pessoas da plataforma e `sessions` central; comandos de criar e de reabrir o acesso; painel `/plataforma` com login, limite de tentativas e sessão central; dois fatores obrigatórios; tela "Nova empresa" com trava e entrega; lista de empresas; documentos; testes com `a`, `b` e o domínio central). out — editar, suspender ou apagar empresa; planos; acesso de suporte; papéis entre pessoas da plataforma; recuperar senha por e-mail, perfil, "lembrar de mim", códigos de recuperação; criação em fila; link na página `/`; pessoa da plataforma em seeder ou migration; qualquer mudança em `CreateTenant`, `TenantCreationFailed`, `CreatedTenant`, `Subdomain`, reservados, comandos `tenants:*`, painel `admin`, papéis e permissões das empresas, WhatsApp, IA e separação da fase 1.
- Tier: complete
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md`, `docs/agents/coding_guidelines.md` e as regras do dono em `CLAUDE.md` ("Regras absolutas", "Empresas", "Padrões técnicos", "Portões antes de todo commit"). Não existe cadeia de init (`.spec/init/`).

### Regras de arquitetura que as tarefas preservam

- `docs/agents/architecture.md`, "Layer responsibilities": middleware decide a empresa pelo host e guarda o que só existe dentro (`EnsureTenant`) ou fora (`EnsureCentral`, novo) de uma empresa; páginas Filament e componentes Livewire não guardam regra de negócio nem model em propriedade pública; Actions guardam a regra; Console é casca fina sobre Actions.
- `AGENTS.md`, "Convenções gerais", e `CLAUDE.md`, padrão 1: regra em `app/Actions/`, uma classe por operação, método `handle()`. As Actions novas ficam em `app/Actions/Platform/`; nenhum `handle()` recebe `Tenant` (`tests/Feature/Config/RepositoryAuditTest.php:187`). `CreateTenant` é chamada, nunca reescrita (RF-43).
- `CLAUDE.md`, padrão 2: autorização só em policy e no `Gate::before`. A lista e a criação de empresas são autorizadas por `App\Policies\TenantPolicy`. O `Gate::before` do Super Admin mantém o comportamento; muda só o tipo do parâmetro, em T07 (decisão 1 do dono, abaixo).
- `AGENTS.md` e `CLAUDE.md`, "Empresas": o banco central guarda só o que é da plataforma (as duas tabelas novas são da plataforma: migrations em `database/migrations/`, nunca em `tenant/`); domínio do produto só de `config('tenancy.product_domain')` e URL de empresa só por `App\Support\TenantUrl`; nome do produto só de `config('app.name')`; dentro de uma empresa nada de `Cache::lock` (a trava nova é tomada e solta só no contexto central); toda separação nova ganha teste em `tests/Tenancy` com `a` e `b`.
- `CLAUDE.md`, padrão 4: data mostrada por `App\Support\LocalTime` (fora de empresa, o fuso padrão `America/Sao_Paulo`).
- `CLAUDE.md`, padrão 6 e "Ambiente": corte único em `lg`, mesmo markup; `npm run build` quando muda view Blade ou classe Tailwind em `app/` ou `resources/views/filament/`.
- `AGENTS.md`, "Never in this repository": sem `ignoreErrors` nem baseline no PHPStan; nenhum domínio escrito à mão.

### Nomes fixados pelo plano

Cada fase do `ralph.sh` roda numa sessão nova, sem memória da anterior. Os nomes abaixo (que a SPEC deixa à escolha de quem constrói) ficam fixados aqui; trocar um deles exige trocar em todas as tarefas.

| Assunto | Nome |
|---|---|
| Migration central de sessões | `database/migrations/2026_12_22_000100_create_sessions_table.php` (mesma estrutura de `sessions` em `database/migrations/tenant/0001_01_01_000000_create_users_table.php`) |
| Migration central de pessoas | `database/migrations/2026_12_22_000200_create_platform_users_table.php`; tabela `platform_users` (`id`, `name` 255, `email` 255 único, `password`, `app_authentication_secret` texto nulo, `created_at`, `updated_at`) |
| Model | `App\Models\PlatformUser` (`use CentralConnection`, `#[Fillable]`, `#[Hidden]`, `@property`, `FilamentUser`, `HasAppAuthentication`); factory `Database\Factories\PlatformUserFactory` com o estado `withAppAuthentication()` |
| Guarda e provedor | guarda `platform` (driver `session`), provedor `platform_users` (eloquent, `PlatformUser`); o padrão continua `web` / `users` |
| Painel | `App\Providers\Filament\PlatformPanelProvider`, `->id('platform')->path('plataforma')`, registrado em `bootstrap/providers.php`; rotas `filament.platform.*` |
| Middleware do domínio central | `App\Http\Middleware\EnsureCentral` (apelido `central`): com empresa iniciada responde 404 |
| Middleware do guarda | `App\Http\Middleware\UsePlatformGuard`: `Auth::shouldUse('platform')`, persistente no painel |
| Middleware de cache do navegador | `App\Http\Middleware\PreventResponseCaching`: acrescenta `Cache-Control: no-store` |
| Marca da sessão central | `BindSessionToTenant::CENTRAL = '@central'` (o `@` não cabe num subdomínio) |
| Login | `App\Filament\Platform\Auth\Login` (sem "lembrar de mim"; e-mail em minúsculas e sem espaços) |
| Início | `App\Filament\Platform\Pages\Home` (fora do menu), view `filament.platform.pages.home` |
| Nova empresa | `App\Filament\Platform\Pages\CreateCompany`, slug `nova-empresa`, rótulo `Nova empresa`, view `filament.platform.pages.create-company` |
| Lista | `App\Filament\Platform\Resources\Companies\CompanyResource` (model `Tenant`, slug `empresas`, rótulo `Empresas`), página `Pages\ListCompanies`, tabela `Tables\CompaniesTable` |
| Policy | `App\Policies\TenantPolicy` (`viewAny` e `create` verdadeiros só para `PlatformUser`; `view`, `update`, `delete`, `deleteAny`, `forceDelete`, `restore` falsos) |
| Actions | `app/Actions/Platform/`: `CreatePlatformUser`, `ResetPlatformUserPassword`, `ResetPlatformUserTwoFactor`, `CreateCompany`; recusa `PlatformActionNotAllowed` (com `field`), trava `CompanyCreationInProgress` |
| Valor da senha gerada | `App\Support\PlatformCredentials` (`email`, `#[SensitiveParameter] password`), só leitura |
| Encerrar sessões | `App\Support\PlatformSessions::endFor(PlatformUser $person): int` (apaga as linhas de `sessions` da conexão central com o `user_id` da pessoa) |
| Trava de criação | chave `platform:create-company:{subdomínio}`, `CreateCompany::LOCK_SECONDS = 900`, mensagem `CompanyCreationInProgress::MESSAGE` = `Criação em andamento para este subdomínio. Aguarde terminar antes de tentar de novo.` |
| Comandos | `platform:user {name} {email}` (`App\Console\Commands\CreatePlatformUserCommand`); `platform:user-reset {email} {--new-password} {--reset-2fa}` (`App\Console\Commands\ResetPlatformUserCommand`; sem nenhuma das duas opções, recusa) |
| Helpers de teste | em `tests/Pest.php`: `platformPerson(bool $withTwoFactor = true, array $attributes = []): PlatformUser`, `signInToPlatform(PlatformUser $person): void`, `platformUrl(string $path = ''): string` (= `centralUrl('/plataforma'.$path)`) |
| Valores de teste | `Ana Inventada` / `ana@example.com` (pessoa da plataforma); `Empresa Inventada`, `inventada`, `Bia Inventada`, `bia@example.com` (empresa criada pela tela); senha de empresa `senha-inventada` |
| Passo a passo do dono | `docs/plataforma.md` |
| Registro de entrega | `.spec/features/fase-3-acesso-do-dono/ENTREGA.md` (linha de base, duração por fase, duração de uma criação pela tela, testes alterados, passos do dono) |

### Rotas e grupo `web` depois da fase

O grupo `web` deixa de começar por `EnsureTenant` (`bootstrap/app.php:55`), porque o Livewire 4 força o grupo `web` em qualquer rota de atualização, inclusive numa rota própria (`vendor/livewire/livewire/src/Mechanisms/HandleRequests/HandleRequests.php`, `setUpdateRoute`): sem essa mudança, nenhum componente do painel da plataforma atualiza no domínio central. O guarda passa a ser explícito em cada rota que só existe dentro de uma empresa, e a atualização do Livewire fica sem decisão de empresa, com a recusa feita pelos middlewares persistentes de cada painel (`EnsureTenant` no `admin`, `EnsureCentral` na plataforma) e pela conferência de origem do próprio Livewire.

| Rota (grupo `web` hoje) | Depois |
|---|---|
| `routes/web.php` (mídia, prévia, imagem de mensagem rápida, exportar e-mails, redirecionamento de marketing) | dentro de `Route::middleware('tenant')->group(...)` |
| `/broadcasting/auth` | `->withBroadcasting(channels, ['middleware' => ['tenant', 'web']])` no lugar de `channels:` em `withRouting` |
| grupo `filament.actions` (download de exportação e de falhas de importação) | redefinido em `AppServiceProvider::boot()` para `[EnsureTenant::class, 'web']` |
| `livewire.upload-file` e `livewire.preview-file` | `EnsureTenant` acrescentado (configuração `livewire.temporary_file_upload.middleware` e `FilePreviewController::$middleware`); `tests/Tenancy/FilesIsolationTest.php:223` continua provando |
| `default-livewire.update` | grupo `web` sem `EnsureTenant`; recusa por componente |

`EnsureTenant` entra na lista de prioridade antes de `EncryptCookies` (`$middleware->prependToPriorityList`), para recusar antes de a sessão começar em qualquer rota que o declare.

### Regras para quem executa (valem em todas as fases)

- TDD por tarefa: o teste da tarefa é escrito primeiro e falha antes da implementação. Durante o ciclo, rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões, sempre pelo Sail (um hook bloqueia PHP no host) — decisão 2 do dono:
  - **Ao fim de cada tarefa**: só os arquivos de teste da tarefa (os listados em "Tests", inclusive os existentes citados como "passam sem mudança"), com `vendor/bin/sail test --compact <arquivos>`; mais `vendor/bin/sail bin phpstan analyse --no-progress` e `vendor/bin/sail bin pint --dirty --format agent`. Os três verdes. A suíte inteira **não** roda por tarefa.
  - **Uma vez por fase, antes do commit da fase**: a suíte inteira (`vendor/bin/sail test --compact`), o PHPStan e o Pint, verdes (o gate 2 do `ralph.sh` também roda a suíte). Se a suíte inteira acusar falha, corrigir antes do commit e registrar em `ENTREGA.md`.
  - `npm run build` (no host) quando a fase muda view Blade ou classe Tailwind.
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v` ou remoção de volume. Quem executa também não roda `sail artisan migrate`, `platform:user`, `platform:user-reset`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: tudo isso é exercitado só pela suíte, no banco `testing` e nos bancos de prefixo `teste_empresa_` (decisão 6 do dono). As duas migrations centrais novas são aplicadas pelo dono (ver "Passos do dono").
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`, atrás da guarda de `Tests\Support\TestTenants`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Git: commit só na branch `feature/fase-3-acesso-do-dono`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo.
- Nunca ler o `.env`; nunca acessar produção; nada é lido, publicado ou alterado no n8n.
- PHP só pelo Sail; nenhuma dependência nova (o QR code sai de `pragmarx/google2fa-qrcode` com `chillerlan/php-qrcode`, já instalados). Se parecer necessária, pare e registre em `ENTREGA.md`.
- Dados de exemplo sempre inventados (e-mails em `example.com`). Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes da tabela "Nomes fixados pelo plano".
- Antes de usar uma API do Filament 5, do Livewire 4 ou do Laravel 13 que dependa de versão, consulte a documentação pelo `search-docs` do Laravel Boost (em especial: segundo fator do Filament, middlewares persistentes, rota de upload do Livewire, ação de copiar no cliente).
- Se o Redis ou o PostgreSQL não responderem na suíte, pare e registre em `ENTREGA.md`; nunca contorne relaxando uma guarda.
- Teste existente alterado ou removido entra na lista de `ENTREGA.md` com o comportamento que deixou de existir (RF-42). Ao fim de cada fase, anote a duração da suíte inteira (a rodada antes do commit da fase) e a diferença contra a linha de base (RNF-09).
- Testes novos baratos: só os testes da tarefa T13 criam empresa de verdade (cada criação cria um banco); os demais trocam `CreateTenant` no container por um dublê de teste. Casos parecidos viram dataset.
- Testes do painel da plataforma ficam em `tests/Tenancy` (o teste começa fora de empresa e as requisições vão a `centralUrl()`/`platformUrl()`); testes de model, Action e comando de pessoa da plataforma podem ficar em `tests/Feature` (a conexão central também está em transação lá).

## AS IS — Componentes impactados

```mermaid
flowchart LR
  Boot["bootstrap/app.php<br/>grupo web começa por EnsureTenant<br/>channels em withRouting"] --> Ident["app/Http/Middleware/IdentifyTenantByHost.php"]
  Boot --> Ensure["app/Http/Middleware/EnsureTenant.php"]
  Boot --> Bind["app/Http/Middleware/BindSessionToTenant.php<br/>sem efeito fora de empresa"]
  Web["routes/web.php<br/>mídia, imagens, exportar e-mails"] --> Ensure
  LwUpdate["rota de atualização do Livewire<br/>grupo web"] --> Ensure
  Actions["grupo filament.actions = web"] --> Ensure
  Upload["livewire.upload-file e preview-file<br/>grupo web"] --> Ensure
  AdminPanel["app/Providers/Filament/AdminPanelProvider.php<br/>único painel, EnsureTenant persistente"] --> Login["app/Filament/Auth/Login.php"]
  AdminPanel --> User["app/Models/User.php<br/>canAccessPanel sempre verdadeiro"]
  Asp["app/Providers/AppServiceProvider.php<br/>Gate::before com parâmetro User"] --> User
  Auth["config/auth.php<br/>só o guarda web"] --> User
  Cmd["app/Console/Commands/CreateTenantCommand.php"] --> Create["app/Actions/Tenants/CreateTenant.php"]
  Create --> Central[("banco central<br/>tenants, domains, whatsapp_number_owners, jobs")]
  Create --> NewDb[("banco da empresa nova")]
  Home["rota / em bootstrap/app.php<br/>view central"]
  Tests["tests/Support/TestTenants.php<br/>cleanCentral"] --> Central
  Docs["CLAUDE.md, AGENTS.md, docs/agents,<br/>docs/api-n8n.md"]
```

Todos os nós foram conferidos na branch `dev` (commit `85bf7bc`). Hoje o grupo `web` inteiro, inclusive a atualização do Livewire, responde 404 no domínio central; há um painel, um guarda, nenhuma sessão central, e a empresa nasce só pelo comando.

## TO BE — Componentes propostos

```mermaid
flowchart LR
  Boot["bootstrap/app.php (alterado)<br/>web sem EnsureTenant, broadcasting com tenant"] --> Ident["app/Http/Middleware/IdentifyTenantByHost.php"]
  Boot --> Ensure["app/Http/Middleware/EnsureTenant.php<br/>prioridade antes da sessão"]
  Boot --> Bind["app/Http/Middleware/BindSessionToTenant.php (alterado)<br/>marca a sessão central"]
  Web["routes/web.php (alterado)<br/>grupo tenant explícito"] --> Ensure
  Asp["app/Providers/AppServiceProvider.php (alterado)<br/>filament.actions com EnsureTenant, upload, Gate::before tolerante"] --> Ensure
  LwUpdate["rota de atualização do Livewire<br/>decisão por componente"]
  EnsureC["app/Http/Middleware/EnsureCentral.php (novo)"]
  Guard["app/Http/Middleware/UsePlatformGuard.php (novo)"]
  NoStore["app/Http/Middleware/PreventResponseCaching.php (novo)"]
  PlatPanel["app/Providers/Filament/PlatformPanelProvider.php (novo)<br/>/plataforma, guarda platform, dois fatores"] --> EnsureC
  PlatPanel --> Guard
  PlatPanel --> NoStore
  PlatPanel --> Bind
  PlatPanel --> PLogin["app/Filament/Platform/Auth/Login.php (novo)"]
  PlatPanel --> PHome["app/Filament/Platform/Pages/Home.php (novo)"]
  PlatPanel --> PCreate["app/Filament/Platform/Pages/CreateCompany.php (novo)"]
  PlatPanel --> PList["app/Filament/Platform/Resources/Companies (novo)"]
  PCreate --> ACreate["app/Actions/Platform/CreateCompany.php (novo)<br/>trava central por subdomínio"]
  ACreate --> Create["app/Actions/Tenants/CreateTenant.php<br/>sem mudança"]
  PList --> Policy["app/Policies/TenantPolicy.php (novo)"]
  PCreate --> Policy
  Auth["config/auth.php (alterado)<br/>guarda platform, provedor platform_users"] --> PUser["app/Models/PlatformUser.php (novo)"]
  PUser --> PTable[("database/migrations (alterado)<br/>platform_users e sessions")]
  CmdP["app/Console/Commands/CreatePlatformUserCommand.php,<br/>ResetPlatformUserCommand.php (novo)"] --> APerson["app/Actions/Platform/CreatePlatformUser.php,<br/>ResetPlatformUserPassword.php,<br/>ResetPlatformUserTwoFactor.php (novo)"]
  APerson --> PUser
  APerson --> Sess["app/Support/PlatformSessions.php (novo)"]
  Sess --> PTable
  User["app/Models/User.php (alterado)<br/>só o painel admin"]
  AdminPanel["app/Providers/Filament/AdminPanelProvider.php<br/>sem mudança"] --> User
  Tests["tests/Support/TestTenants.php (alterado)<br/>limpa platform_users e sessions"] --> PTable
  Docs["docs/plataforma.md (novo), docs/api-n8n.md,<br/>CLAUDE.md, AGENTS.md, docs/agents (alterado)"]
```

Quem produz cada nó: a migration de `sessions` em T02; `bootstrap/app.php`, `routes/web.php`, `EnsureCentral` e a parte de rotas de `AppServiceProvider` em T03; `PlatformUser`, a migration de `platform_users` e `TestTenants` em T04; as três Actions de pessoa, `PlatformActionNotAllowed`, `PlatformCredentials` e `PlatformSessions` em T05; os dois comandos em T06; `config/auth.php`, `User::canAccessPanel` e o `Gate::before` tolerante em T07; `PlatformPanelProvider`, `UsePlatformGuard`, `PreventResponseCaching`, `BindSessionToTenant`, o login e `Home` em T08; os dois fatores em T09; `CreateCompany` (Action) e `CompanyCreationInProgress` em T11; `TenantPolicy` e a página `CreateCompany` em T12; `CompanyResource` em T14; os documentos em T16 e T17.

## Tasks

### T01 — Medir a linha de base e abrir o registro de entrega
- **Files**: `.spec/features/fase-3-acesso-do-dono/ENTREGA.md` (novo)
- **Change**: antes de qualquer mudança de código, conferir `git branch --show-current` (deve ser `feature/fase-3-acesso-do-dono`; se for `dev` ou `main`, parar e registrar), rodar `vendor/bin/sail test --compact` (a suíte inteira, uma vez, como linha de base) e registrar em `ENTREGA.md` a duração, o número de testes e o número de arquivos PHP em `tests/` (a SPEC conta 275). Criar as seções "Linha de base", "Duração por fase", "Duração de uma criação pela tela" (RNF-05), "Testes alterados ou removidos" (RF-42) e "Passos do dono". Se a suíte já falhar antes de qualquer mudança, parar e registrar.
- **Covers**: RNF-09, RNF-01
- **Tests**: nenhum teste novo — a evidência é a seção "Linha de base" preenchida.
- **Risk**: Low — só leitura e um arquivo de registro.
- **Dependencies**: none

### T02 — Tabela `sessions` no banco central
- **Files**: `database/migrations/2026_12_22_000100_create_sessions_table.php` (novo), `tests/Tenancy/CentralSchemaTest.php`, `tests/Support/TestTenants.php`
- **Change**: migration central (em `database/migrations/`, nunca em `tenant/`) com a mesma estrutura da tabela `sessions` das empresas (`id` texto primário, `user_id` inteiro nulo indexado, `ip_address` 45 nulo, `user_agent` texto nulo, `payload` texto longo, `last_activity` inteiro indexado), copiada de `database/migrations/tenant/0001_01_01_000000_create_users_table.php`. `TestTenants::cleanCentral()` passa a esvaziar `sessions` na lista de tabelas centrais (linha 331). Nada mais muda: o driver de sessão continua o configurado e a conexão continua a padrão (central fora de empresa).
- **Covers**: RF-04 (parte da sessão), CT-02, RF-42
- **Tests**: `CentralSchemaTest.php` — as listas das linhas 36 e 68 passam a trazer a migration nova e a tabela `sessions` (duas afirmações mudam; listar em `ENTREGA.md`); afirmação nova: as colunas de `sessions` no banco central são as mesmas, na mesma ordem e com os mesmos tipos, que as de `sessions` no banco de `a` (`information_schema.columns`); teste novo no par "escrito por um teste / some no seguinte", como o das linhas 107-114, para uma linha de `sessions` central.
- **Risk**: Low — tabela nova, sem leitura ainda.
- **Dependencies**: T01

### T03 — Grupo `web` sem decisão de empresa; guarda explícito nas rotas de empresa; `EnsureCentral`
- **Files**: `bootstrap/app.php`, `routes/web.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Middleware/EnsureCentral.php` (novo), `tests/Tenancy/HostRoutingTest.php`, `tests/Tenancy/CentralRoutesTest.php` (novo), `tests/Feature/Http/EnsureCentralTest.php` (novo)
- **Change**: tirar `EnsureTenant` do `prepend` de `$middleware->web(...)` (fica só o `append` de `BindSessionToTenant`); pôr `EnsureTenant` na lista de prioridade antes de `EncryptCookies` (`prependToPriorityList`); envolver todo o `routes/web.php` em `Route::middleware('tenant')->group(...)`; trocar `channels:` de `withRouting` por `->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['tenant', 'web']])`; em `AppServiceProvider::boot()`, redefinir o grupo `filament.actions` como `[EnsureTenant::class, 'web']`; acrescentar `EnsureTenant` às rotas `livewire.upload-file` (`config(['livewire.temporary_file_upload.middleware' => ...])` ou equivalente conferido pelo `search-docs`) e `livewire.preview-file` (`FilePreviewController::$middleware`), antes de o Livewire registrar as rotas (em `register()`, se preciso). A rota de atualização do Livewire continua com o grupo `web` e passa a não decidir empresa. Criar `EnsureCentral` (apelido `central` em `bootstrap/app.php`): com `tenancy()->initialized` responde 404; sem empresa segue; docblock no desenho de `EnsureTenant`. Comentários de `bootstrap/app.php` e de `EnsureTenant` atualizados (o grupo `web` não guarda mais).
- **Covers**: RF-11, RF-12 (lado da empresa), RF-14, RF-10 (o middleware), RF-42, RF-45
- **Tests**: `HostRoutingTest.php:351` — a afirmação de que `POST` na atualização do Livewire com `components` vazio responde 404 no domínio central sai (única mudança no arquivo; listar em `ENTREGA.md` com o comportamento: "a rota de atualização do Livewire, sozinha, não responde mais 404 no domínio central; a recusa é por componente"); todos os demais testes do arquivo, inclusive os das linhas 285, 314, 323, 329 e 357, passam sem mudança. `CentralRoutesTest.php` (novo, `tests/Tenancy`) — no domínio central, `GET /filament/exports/1/download` e `GET /filament/imports/1/failed-rows/download` respondem 404 sem consulta fora da conexão central; o download de exportação continua chegando ao controller no host de `a` (não 404 pelo guarda); teste de auditoria: toda rota registrada cujo conjunto de middlewares (`gatherRouteMiddleware`) contém `StartSession` contém também `EnsureTenant` ou `EnsureCentral`, salvo a rota de atualização do Livewire (lista de exceções com um item só); em toda rota que contém `EnsureTenant` e `StartSession`, `EnsureTenant` vem antes. `EnsureCentralTest.php` — sem empresa segue; com empresa iniciada lança 404. `tests/Tenancy/FilesIsolationTest.php:223`, `tests/Tenancy/SessionIsolationTest.php:276` e `tests/Tenancy/RealtimeIsolationTest.php` passam sem mudança (rodados junto com os arquivos da tarefa, por ser a mudança de maior raio da fase).
- **Risk**: High — muda a porta de entrada de todas as rotas de sessão; uma rota esquecida passaria a abrir no domínio central com o banco central como padrão.
- **Dependencies**: T02

### T04 — Pessoa da plataforma: tabela e model central
- **Files**: `database/migrations/2026_12_22_000200_create_platform_users_table.php` (novo), `app/Models/PlatformUser.php` (novo), `database/factories/PlatformUserFactory.php` (novo), `tests/Support/TestTenants.php`, `tests/Tenancy/CentralSchemaTest.php`, `tests/Feature/Models/PlatformUserTest.php` (novo)
- **Change**: migration central com a tabela fixada (sem `remember_token`, sem coluna de códigos de recuperação). `PlatformUser` estende `Illuminate\Foundation\Auth\User`, `use CentralConnection` e `HasFactory`, implementa `Filament\Models\Contracts\FilamentUser` e `HasAppAuthentication`; `#[Fillable(['name', 'email', 'password'])]`, `#[Hidden(['password', 'app_authentication_secret'])]`; casts `password => hashed` e `app_authentication_secret => encrypted`; mutator de `email` com `mb_strtolower(trim())`; `canAccessPanel()` verdadeiro só para o painel de id `platform`; `getAppAuthenticationSecret()`, `saveAppAuthenticationSecret(#[SensitiveParameter] ?string)` (grava e salva), `getAppAuthenticationHolderName()` (o e-mail); `getRememberTokenName()` devolve string vazia (não há coluna). `TestTenants::cleanCentral()` esvazia `platform_users`.
- **Covers**: RF-01, RF-02, RF-07a (gravação), CT-01, RF-04 (lista central)
- **Tests**: `PlatformUserTest.php` — gravado com ` Ana@Example.COM `, a coluna guarda `ana@example.com`; o valor bruto da senha é diferente e `Hash::check` aceita; uma segunda linha com o mesmo e-mail é recusada pelo banco (`UniqueConstraintViolationException`); com a empresa `principal` iniciada, o model grava e lê na conexão central (`getConnectionName()` e consulta direta na central); depois de `saveAppAuthenticationSecret('SEGREDOINVENTADO234')`, o valor bruto da coluna é diferente e não contém o segredo e o model o lê igual; `canAccessPanel` verdadeiro para `platform` e falso para `admin`. `CentralSchemaTest.php` — as listas passam a trazer `platform_users` e a migration nova (listar em `ENTREGA.md`); `platform_users` não existe nos bancos de `a` e de `b`; par de testes "escrito / some no seguinte" para `platform_users`.
- **Risk**: Medium — model de autenticação novo; um cast ou mutator errado muda o login.
- **Dependencies**: T03

### T05 — Actions de criar a pessoa da plataforma e de reabrir o acesso
- **Files**: `app/Actions/Platform/CreatePlatformUser.php` (novo), `app/Actions/Platform/ResetPlatformUserPassword.php` (novo), `app/Actions/Platform/ResetPlatformUserTwoFactor.php` (novo), `app/Actions/Platform/PlatformActionNotAllowed.php` (novo), `app/Support/PlatformCredentials.php` (novo), `app/Support/PlatformSessions.php` (novo), `tests/Feature/Actions/Platform/CreatePlatformUserTest.php` (novo), `tests/Feature/Actions/Platform/ResetPlatformUserAccessTest.php` (novo)
- **Change**: `CreatePlatformUser::handle(string $name, string $email): PlatformCredentials` normaliza o e-mail (`trim` e minúsculas), valida nome (obrigatório, até 255) e e-mail (formato `email`, até 255) e recusa e-mail já existente, cada recusa como `PlatformActionNotAllowed` com mensagem em português que nomeia o campo (`nome` ou `e-mail`) e `field` preenchido; gera a senha com `Str::password(24, symbols: false)`, grava e devolve `PlatformCredentials` (a senha com `#[SensitiveParameter]`). `ResetPlatformUserPassword::handle(string $email): PlatformCredentials` acha a pessoa pelo e-mail normalizado (ausente: `PlatformActionNotAllowed` sem criar ninguém), grava senha nova e chama `PlatformSessions::endFor()`. `ResetPlatformUserTwoFactor::handle(string $email): void` grava `null` no segredo do autenticador e chama `PlatformSessions::endFor()`; não toca na senha. `PlatformSessions::endFor()` apaga, na conexão central explícita (`config('tenancy.database.central_connection')`), as linhas de `sessions` com o `user_id` da pessoa e devolve quantas. Nada vai a log; nenhum `handle()` recebe empresa.
- **Covers**: RF-05 (regra), RF-06 (regra), RF-07, RF-07a, RF-08 (Action), RF-20 (regra), RF-20a (apagar as sessões), CT-03, RNF-08
- **Tests**: `CreatePlatformUserTest.php` — cria 1 linha e a senha devolvida confere com `Hash::check`; ` Ana@Example.COM ` vira `ana@example.com`; recriar com `ana@example.com` e com ` Ana@Example.COM ` é recusado com mensagem contendo "e-mail" e a contagem continua 1; nome vazio e `nao-e-email` recusados nomeando o campo (dataset); o parâmetro de senha de `PlatformCredentials` tem `SensitiveParameter`. `ResetPlatformUserAccessTest.php` — a troca de senha faz a antiga falhar e a nova passar em `Hash::check`, a contagem não muda; `ANA@example.com` acha a mesma pessoa; e-mail inexistente é recusado e nada é criado (as duas Actions, dataset); zerar o segundo fator deixa o segredo nulo e a senha igual; com duas linhas de `sessions` da pessoa e uma de outra pessoa, cada uma das duas Actions apaga as duas e mantém a da outra.
- **Risk**: Medium — a senha gerada não pode escapar por log nem por rastro.
- **Dependencies**: T04

### T06 — Comandos `platform:user` e `platform:user-reset`
- **Files**: `app/Console/Commands/CreatePlatformUserCommand.php` (novo), `app/Console/Commands/ResetPlatformUserCommand.php` (novo), `tests/Feature/Console/PlatformUserCommandTest.php` (novo)
- **Change**: casca fina no desenho de `CreateTenantCommand`: lê os argumentos, chama a Action, escreve a saída e devolve `SUCCESS` ou `FAILURE`. `platform:user {name} {email}` mostra o e-mail, a senha, o endereço do painel (`TenantUrl::central().'/plataforma'`), o aviso de que a senha não é mostrada de novo e o de que o segundo fator é configurado no primeiro acesso. `platform:user-reset {email} {--new-password} {--reset-2fa}` exige ao menos uma opção (senão recusa com mensagem e código 1); com `--new-password` mostra a senha nova e o aviso; com `--reset-2fa` avisa que o autenticador é configurado de novo no próximo acesso; com as duas faz as duas (senha primeiro); sempre avisa que as sessões abertas da pessoa foram encerradas. `PlatformActionNotAllowed` vira `$this->error()` em português e `FAILURE`. Descrições e textos em português, sem "tenant" nem "inquilino".
- **Covers**: RF-05, RF-06, RF-07, RF-07a, RF-08, RF-20 (comando), RF-20a (comando), CT-03, UI-04, RNF-03
- **Tests**: `PlatformUserCommandTest.php` — `platform:user "Ana Inventada" ana@example.com` termina com 0, cria 1 linha, mostra uma senha que confere com `Hash::check` e o endereço que começa por `TenantUrl::central()` e termina em `/plataforma`; repetir termina com 1 e mostra "e-mail"; `platform:user-reset` sem opção termina com 1; com `--new-password` mostra senha nova que confere, e a antiga não confere mais; com `--reset-2fa` o segredo fica nulo e a senha continua; e-mail inexistente termina com 1 e nada é criado; com um ouvinte de `MessageLogged` (como `tests/Tenancy/CreateTenantCommandTest.php:64`), nenhuma linha de log, contexto ou rastro de exceção contém a senha mostrada, também numa execução em que a Action lança (dublê no container que lança depois de gerar a senha); a saída não contém "tenant" nem "inquilino".
- **Risk**: Low — casca sobre as Actions.
- **Dependencies**: T05

### T07 — Guarda `platform`, acesso a cada painel e `Gate::before` tolerante
- **Files**: `config/auth.php`, `app/Models/User.php`, `app/Providers/AppServiceProvider.php`, `tests/Feature/Config/PlatformAuthConfigTest.php` (novo), `tests/Feature/Models/UserTest.php`
- **Change**: em `config/auth.php`, guarda `platform` (`session`, provedor `platform_users`) e provedor `platform_users` (`eloquent`, `PlatformUser::class`); `defaults` continua `web` / `users`; nenhuma chave nova de `.env`. `User::canAccessPanel()` devolve verdadeiro só para o painel de id `admin`. O `Gate::before` do Super Admin passa a aceitar qualquer pessoa autenticada e decide só para `User`: `fn (Authenticatable $user): ?bool => $user instanceof User && $user->isSuperAdmin() ? true : null` — muda só o tipo do parâmetro (decisão 1 do dono); o comportamento para pessoas de empresa é idêntico; para `PlatformUser` devolve nulo em vez de lançar `TypeError` (hoje a closure tipada com `User` quebraria qualquer checagem de policy no painel da plataforma).
- **Covers**: CT-06, RF-09 (guarda e provedor), RF-03, RF-45 (`User` só no `admin`)
- **Tests**: `PlatformAuthConfigTest.php` — `config('auth.defaults.guard')` é `web` e o provedor de `web` é `users`; o guarda `platform` usa o provedor `platform_users` com o model `PlatformUser`; `Auth::guard('platform')->getProvider()` não é o de `users`; `Gate::forUser($platformPerson)->allows('qualquer-coisa')` devolve falso sem lançar; um Super Admin de empresa continua passando por `Gate::before` (efeito idêntico ao de hoje). `UserTest.php` — caso novo: `canAccessPanel` verdadeiro para `admin` e falso para `platform` (sem mudar os existentes). Ao fim da tarefa, rodar também `tests/Feature/Policies` (sem mudança), que prova o mesmo efeito do `Gate::before` para pessoas de empresa.
- **Risk**: Medium — toca no `Gate::before`, que decide tudo do Super Admin; a mudança é só de tipo, provada pelos testes de policy existentes.
- **Dependencies**: T06

### T08 — Painel da plataforma em `/plataforma`: login, sessão central e 404 fora do domínio central
- **Files**: `app/Providers/Filament/PlatformPanelProvider.php` (novo), `bootstrap/providers.php`, `app/Http/Middleware/UsePlatformGuard.php` (novo), `app/Http/Middleware/PreventResponseCaching.php` (novo), `app/Http/Middleware/BindSessionToTenant.php`, `app/Filament/Platform/Auth/Login.php` (novo), `app/Filament/Platform/Pages/Home.php` (novo), `resources/views/filament/platform/pages/home.blade.php` (novo), `tests/Pest.php`, `tests/Feature/Config/RepositoryAuditTest.php`, `tests/Tenancy/PlatformPanelTest.php` (novo), `tests/Tenancy/SessionIsolationTest.php`
- **Change**: painel `platform` em `/plataforma`, não padrão, com `->authGuard('platform')`, `->login(Login::class)`, sem `passwordReset()`, `profile()`, `registration()` nem `emailVerification()`; `brandName` de `config('app.name')`; mesmo tema (`resources/css/filament/admin/theme.css`); descoberta só em `app/Filament/Platform/Pages` e `app/Filament/Platform/Resources`; `->homeUrl` para a lista de empresas (quando existir, T14; até lá, `Home`). Middlewares: `EnsureCentral` e `UsePlatformGuard` primeiros e persistentes (`isPersistent: true`); depois `EncryptCookies`, `AddQueuedCookiesToResponse`, `StartSession`, `BindSessionToTenant`, `AuthenticateSession`, `ShareErrorsFromSession`, `PreventRequestForgery`, `SubstituteBindings`, `DisableBladeIconComponents`, `DispatchServingFilamentEvent`, `PreventResponseCaching`; `authMiddleware([Authenticate::class])`. `BindSessionToTenant` passa a agir também fora de empresa: no domínio central a sessão é marcada com `CENTRAL`, e uma sessão marcada com empresa é invalidada (e vice-versa no host da empresa), do mesmo jeito que hoje entre empresas. O nome do cookie de sessão não muda (decisão 5 do dono). `Login` estende o login do Filament: tira o componente "lembrar de mim" do formulário e normaliza o e-mail (`trim` e minúsculas) em `getCredentialsFromFormData`; não muda limite de tentativas. `Home` (fora do menu) mostra uma frase curta em português. Em `tests/Pest.php`, os helpers `platformPerson()`, `signInToPlatform()` e `platformUrl()`. `npm run build` ao fim.
- **Covers**: RF-09, RF-10, RF-13, RF-14, RF-16 (cadastro, recuperação, perfil, "lembrar de mim"), RF-17, RF-21 (`no-store`), RF-36 (marcação), CT-04, UI-01 (nome do produto), UI-04, UI-05, UI-07, RF-42
- **Tests**: `PlatformPanelTest.php` — `GET platformUrl('/login')` responde 200 com `config('app.name')` (e com `Produto Inventado` depois de trocar `app.name`), sem caixa "lembrar de mim" e com `Cache-Control` contendo `no-store`; a mesma pessoa gravada como `ana@example.com`, com segundo fator configurado, passa da etapa da senha digitando ` Ana@Example.COM `; `GET` em `/plataforma`, `/plataforma/login` e em cada página do painel responde 404 no host de `a` e de `b` (dataset), sem cookie de sessão na resposta e sem linha nova em `sessions` de `a` (com `config(['session.driver' => 'database'])`); visitante em `platformUrl('/empresas')` (ou em `Home` até T14) vai ao login da plataforma no host central e o `Location` não contém `/admin/login`; não existe rota nomeada `filament.platform.auth.register`, `filament.platform.auth.password-reset.*` nem `filament.platform.auth.profile`; com o driver `database`, depois de entrar há 1 linha em `sessions` do banco central com o `user_id` da pessoa e nenhuma linha nova em `sessions` de `a` nem de `b`, e o cookie da sessão não tem `Domain`; o HTML do login não referencia script nem folha de estilo de outro domínio; a página `/` central continua sem cookie (os testes de `HostRoutingTest.php:285,314` passam sem mudança). `RepositoryAuditTest.php:234` — a lista de pastas de `app/Filament` passa a `['Auth', 'Pages', 'Platform', 'Resources']` e `Filament::getPanels()` a 2 (listar em `ENTREGA.md`); o teste da linha 202 passa sem mudança. `SessionIsolationTest.php` — caso novo no dataset da linha 276 para `filament.platform.auth.login` (acréscimo aceito pelo dono, decisão 3; sem mudar os existentes e fora da lista do RF-42).
- **Risk**: High — primeiro painel no domínio central; a ordem dos middlewares decide se uma sessão é aberta no host errado.
- **Dependencies**: T07

### T09 — Dois fatores obrigatórios, limite de tentativas e encerramento de sessões
- **Files**: `app/Providers/Filament/PlatformPanelProvider.php`, `tests/Tenancy/PlatformTwoFactorTest.php` (novo)
- **Change**: `->multiFactorAuthentication([AppAuthentication::make()->brandName((string) config('app.name'))], isRequired: true)`, sem `->recoverable()`; o QR code é a imagem `data:` gerada no servidor pelo Filament (biblioteca já instalada). Conferir pelo `search-docs` que a página de configuração obrigatória existe sem `->profile()`. Nenhum texto novo em inglês escrito à mão; os textos do Filament seguem o mesmo idioma configurado do painel da empresa (decisão 4 do dono), sem tradução à mão nesta fase.
- **Covers**: RF-15, RF-16 (cookie `remember_*`), RF-18, RF-19, RF-20, RF-20a, RF-30 (sem segundo fator), UI-02, RNF-04
- **Tests**: `PlatformTwoFactorTest.php` — pessoa recém-criada (`platformPerson(withTwoFactor: false)`) entra com a senha e é levada à configuração; nesse estado `GET` em `Home` e nas páginas do painel redireciona para a configuração e não mostra dado de empresa; a configuração mostra uma imagem `data:image`, a chave e o campo do código, e não mostra códigos de recuperação; código errado não conclui e o certo (`AppAuthentication::getCurrentCode`) conclui e leva ao início; com segundo fator, senha certa sem código não autentica (o guarda `platform` continua vazio), código errado é recusado com mensagem, código certo autentica, e depois de sair e entrar de novo o código é pedido outra vez; a 6ª senha errada no mesmo minuto mostra o aviso de espera sem conferir a senha, e o 6º código errado também; nenhuma resposta do login com senha e código certos traz cookie `remember_*`; com o driver `database`, uma sessão autenticada da pessoa, depois de `ResetPlatformUserPassword` e, em outro caso, de `ResetPlatformUserTwoFactor`, é levada ao login na requisição seguinte e não autentica ninguém, enquanto a sessão de outra pessoa da plataforma continua valendo (dataset); depois de zerar, um código gerado com o segredo antigo não conclui nem o login nem a configuração, e o aplicativo novo passa a valer.
- **Risk**: Medium — depende do fluxo de segundo fator do Filament 5, não usado ainda no repositório.
- **Dependencies**: T08

### T10 — Separação entre a plataforma e as empresas (logins, sessões e Livewire)
- **Files**: `tests/Tenancy/PlatformIsolationTest.php` (novo); correções em `BindSessionToTenant`, `EnsureCentral` ou `PlatformPanelProvider` só se algum teste falhar
- **Change**: provar os pontos 1, 2, 3, 4 e 7 do RF-41 e os RF-34 a RF-37 com `a`, `b` e o domínio central. Nenhum código novo é esperado; se um teste falhar, a correção é no middleware de host ou de sessão, nunca relaxando um guarda.
- **Covers**: RF-10, RF-12, RF-34, RF-35, RF-36, RF-37, RF-41 (pontos 1, 2, 3, 4 e 7), RF-45, RNF-02
- **Tests**: `PlatformIsolationTest.php` — "the platform panel answers 404 on the hosts of a and b"; "a person of a does not enter the platform panel, not even with the same e-mail and password" (`pessoa@example.com` / `senha-inventada` em `a`: erro no campo e-mail e guarda `platform` vazio); "the platform person does not enter the panel of a" (sem pessoa de mesmo e-mail em `a`, e com uma de mesmo e-mail e senha diferente); "the platform session is worth nothing on a and the session of a is worth nothing on the central domain" (a sessão da plataforma no host de `a` leva ao login de `a`; a de `a` em `/plataforma` leva ao login da plataforma; depois, cada sessão original continua valendo no seu host; com o driver `array` e com o driver `database`, dataset); "the same numeric id on both sides inherits no session" (pessoa da plataforma de id 1 e pessoa de `a` de id 1); "each Livewire update is refused on the host of the other" (componente do painel da plataforma enviado ao host de `a` responde 404; o quadro de `a` enviado ao domínio central responde 404 sem dados de `a`; componente do painel da plataforma no domínio central, com sessão válida, responde 200), no desenho de `refreshBoardOf` de `HostRoutingTest.php`; `User` não entra no painel da plataforma nem com o guarda `platform` forçado (`canAccessPanel`).
- **Risk**: Medium — prova de isolamento; um ponto que falhe exige mexer no middleware de sessão.
- **Dependencies**: T09

### T11 — Action `CreateCompany`: trava central por subdomínio em volta de `CreateTenant`
- **Files**: `app/Actions/Platform/CreateCompany.php` (novo), `app/Actions/Platform/CompanyCreationInProgress.php` (novo), `tests/Tenancy/CreateCompanyActionTest.php` (novo)
- **Change**: `CreateCompany::handle(string $name, string $subdomain, string $adminName, #[SensitiveParameter] string $adminEmail): CreatedTenant`, com `CreateTenant` injetada no construtor. Ordem: (1) se `tenancy()->initialized`, lança `LogicException` sem tomar trava nem chamar `CreateTenant` (a trava só existe no contexto central); (2) `$lock = Cache::lock('platform:create-company:'.$subdomain, self::LOCK_SECONDS)` e `$lock->get()` sem espera; falso → `CompanyCreationInProgress` (campo `subdomínio`, `MESSAGE`), sem chamar `CreateTenant` e sem apagar nada; (3) `try { return $this->createTenant->handle(...); } finally { if (tenancy()->initialized) { tenancy()->end(); } $lock->release(); }` — a soltura usa o mesmo objeto de trava (o dono e a conexão ficam nele), depois de conferir que o contexto voltou ao central, com sucesso ou falha; a exceção de `CreateTenant` sobe sem mudança. A trava tomada fora de empresa passa pela fachada sem etiqueta de empresa; o objeto guardado não depende do contexto em que a soltura acontece. `CreateTenant` não muda (RF-43). Docblock explica por que `Cache::lock` é aceito aqui (contexto central, contra a regra que vale dentro de empresa).
- **Covers**: RF-26a, RF-21 (Action fina), RF-27 (volta ao contexto central), CT-05, RNF-08
- **Tests**: `CreateCompanyActionTest.php` (com um dublê de `CreateTenant` no container, salvo onde dito) — com a trava de `inventada` tomada pelo teste no contexto central, e com a empresa `inventada` não pronta e o banco dela existentes (linha com `ready_at` nulo e banco vazio criado pelo gerenciador de banco da empresa, apagados pela limpeza da suíte), o `handle` lança `CompanyCreationInProgress` com o campo `subdomínio`, o dublê não é chamado, e a linha e o banco continuam; depois de o teste soltar a trava, o mesmo pedido chega ao dublê; enquanto o dublê roda, `tenant()` é nulo na chamada e `Cache::lock(chave)->get()` feito pelo teste no contexto central devolve falso; depois do sucesso e depois de uma `TenantCreationFailed` lançada pelo dublê (que sobe sem mudança), `tenant()` é nulo e a trava pode ser tomada de novo no contexto central; um dublê que inicia a empresa `a` e lança sem encerrá-la deixa, depois do `handle`, `tenant()` nulo e a trava livre no contexto central; com a empresa `a` iniciada antes da chamada, o `handle` lança `LogicException`, o dublê não é chamado e a trava de `inventada` continua livre; a trava de `inventada` não barra `outra`; `LOCK_SECONDS` é maior que o tempo máximo de requisição documentado em `docs/plataforma.md` (T16 confere o texto). Um caso com o `CreateTenant` real: a criação de `inventada` termina com a trava livre (pode ficar em T13 para não criar banco duas vezes).
- **Risk**: High — a trava é tomada num contexto e solta depois de `CreateTenant` iniciar e encerrar empresas; uma soltura no contexto errado deixaria o subdomínio preso por 15 minutos.
- **Dependencies**: T10

### T12 — Policy e tela "Nova empresa": formulário, recusa, falha e entrega
- **Files**: `app/Policies/TenantPolicy.php` (novo), `app/Filament/Platform/Pages/CreateCompany.php` (novo), `resources/views/filament/platform/pages/create-company.blade.php` (novo), `tests/Tenancy/CreateCompanyPageTest.php` (novo), `tests/Feature/Policies/TenantPolicyTest.php` (novo)
- **Change**: `TenantPolicy` com os métodos fixados, todos recebendo `Authenticatable` e decidindo por `instanceof PlatformUser` (sem nome de papel). A página (`canAccess()` pela policy `create` de `Tenant`) tem os quatro campos (nome da empresa, subdomínio, nome da primeira pessoa, e-mail da primeira pessoa) e o aviso de que tentar de novo com o mesmo subdomínio recomeça a criação do zero. O envio chama `$this->authorize('create', Tenant::class)` e depois `CreateCompany`; a página não valida subdomínio nem cita a expressão, a lista de reservados ou `createDatabase`. Resultado guardado numa propriedade `protected ?CreatedTenant` (fora do snapshot do Livewire), mostrado só na resposta da criação; o formulário é esvaziado; sem redirecionamento e sem notificação com segredo. Recusa (`isRefusal()`): erro no campo indicado por `field` (mapa dos quatro rótulos de `CreateTenant::FIELD_*` para as chaves do formulário; sem campo, no subdomínio), campos mantidos. `CompanyCreationInProgress`: erro no subdomínio. Falha de passo: aviso na tela com o `step`, o `state`, a frase "O motivo técnico está no log da aplicação." e a frase de recomeço do zero, sem segredo. Entrega: endereço, e-mail, senha e segredo em 4 campos `readonly`, cada um com botão de copiar no navegador (Alpine `navigator.clipboard.writeText`, sem `wire:click`), aviso em destaque de que a senha e o segredo não serão mostrados de novo e link "Ir para a lista de empresas" (até T14, para `Home`). Botão de enviar desabilitado e com indicação de andamento enquanto a criação corre (`wire:loading`). Markup único com classes `lg:`; textos em português, com "empresa". `npm run build` ao fim.
- **Covers**: RF-21, RF-22, RF-24, RF-25, RF-26 (botão), RF-26a (tela), RF-30, RF-33, UI-01 (menu), UI-03, UI-04, UI-05, UI-07, RNF-08
- **Tests**: `CreateCompanyPageTest.php` (dublê de `CreateTenant` no container) — com o dublê devolvendo um `CreatedTenant` inventado, a resposta da criação contém os 4 valores em campos `readonly`, 4 botões de copiar sem `wire:click`, o aviso e o link; a próxima atualização Livewire da página, o recarregamento da URL (formulário vazio) e o `Home` não contêm a senha nem o segredo; o snapshot da página não contém nenhum dos dois; dataset das recusas com `TenantCreationFailed::refused()` para cada `FIELD_*` e `existingDatabase()` → erro no campo certo e campos mantidos; `CompanyCreationInProgress` → erro no subdomínio; dataset de `TenantCreationFailed::atStep()` para cada um dos cinco passos e os dois estados → a tela mostra passo, estado e as duas frases e nenhuma entrega; o HTML do botão de enviar traz o atributo de desabilitar durante o carregamento; sem sessão, com sessão de pessoa de `a` e com pessoa da plataforma sem segundo fator, a página não mostra o formulário; o menu de uma pessoa autenticada tem exatamente "Nova empresa" (e "Empresas" a partir de T14 — este caso fica em T14); nenhuma classe de `app/Filament/Platform` contém a expressão regular de `App\Support\Subdomain`, `reserved_subdomains` nem `createDatabase`; nenhum texto da página contém "tenant" nem "inquilino". `TenantPolicyTest.php` — chamando os métodos da policy direto: `viewAny` e `create` verdadeiros para `PlatformUser` e falsos para `User`; `view`, `update`, `delete`, `deleteAny` falsos para todos (o `Gate::before` de um Super Admin de empresa não importa aqui: ele não tem acesso ao painel da plataforma, RF-34 e RF-45).
- **Risk**: Medium — o segredo não pode voltar por snapshot, sessão ou notificação; a propriedade protegida é a única guarda.
- **Dependencies**: T11

### T13 — Criação real pela tela: empresa pronta, só ela, entrega única e primeira pessoa
- **Files**: `tests/Tenancy/CreateCompanyDeliveryTest.php` (novo); correções em `app/Filament/Platform/Pages/CreateCompany.php` ou `app/Actions/Platform/CreateCompany.php` só se algum teste falhar
- **Change**: provar com o `CreateTenant` real, no menor número de criações possível (uma criação por teste, de `inventada`, apagada pela limpeza da suíte). Medir a duração de uma criação pela tela e registrar em `ENTREGA.md` (RNF-05).
- **Covers**: RF-21, RF-22, RF-23, RF-26, RF-27, RF-28, RF-29, RF-41 (pontos 5 e 6), RNF-03, RNF-05, RNF-09
- **Tests**: `CreateCompanyDeliveryTest.php` — "creating a company on the screen creates only it, ready, with the first person as Super Admin, and touches neither a nor b": com as contagens de usuários, papéis, etapas, configurações e sessões e o segredo da API de `a` e de `b` lidos antes, a criação de `Empresa Inventada` / `inventada` / `Bia Inventada` / `bia@example.com` deixa `inventada` pronta, com 1 usuário `super_admin` de e-mail `bia@example.com`, a resposta com o endereço igual a `TenantUrl::base`, o e-mail, uma senha que confere com `Hash::check` contra esse usuário e um segredo igual a `TenantSettings::integrationSecret()` dentro de `inventada`, e as contagens e segredos de `a` e de `b` iguais; depois, `tenant()` é nulo, a requisição seguinte ao painel da plataforma responde 200 sem login, `sessions` de `inventada` não tem linha e a trava de `inventada` está livre. "the password and the secret of the delivery stay out of the log and of the session" (driver `database`; ouvinte de `MessageLogged` com contexto e rastro; `Mail::fake` e `Notification::fake`): nenhum log, nenhuma sessão central decodificada e nenhuma notificação do Filament posta na sessão contém os dois valores; nenhum e-mail em fila. "a second submission of the same subdomain, after the first ends, is refused": 1 empresa pronta e a recusa "já é usado por outra empresa" no subdomínio. "the first person enters the created company with the delivered password": no host de `inventada`, o login com o e-mail e a senha da entrega autentica e abre `/admin/atendimento`; a mesma senha não entra no painel da plataforma nem no de `a`.
- **Risk**: Medium — cada teste cria um banco (custo de suíte); o número de criações fica em quatro.
- **Dependencies**: T12

### T14 — Lista de empresas só de leitura
- **Files**: `app/Filament/Platform/Resources/Companies/CompanyResource.php` (novo), `app/Filament/Platform/Resources/Companies/Pages/ListCompanies.php` (novo), `app/Filament/Platform/Resources/Companies/Tables/CompaniesTable.php` (novo), `app/Providers/Filament/PlatformPanelProvider.php`, `app/Filament/Platform/Pages/CreateCompany.php`, `resources/views/filament/platform/pages/create-company.blade.php`, `tests/Tenancy/CompanyListTest.php` (novo), `tests/Tenancy/PlatformPanelTest.php`
- **Change**: Resource sobre `Tenant`, só com a página de lista (`getPages()` com `index`), rótulo `Empresas`, slug `empresas`; colunas nome, subdomínio (link para `TenantUrl::base($tenant)` com `target="_blank"` e `rel="noopener"` só quando pronta; não pronta: texto sem link), situação ("pronta" ou "não pronta", em texto) e criada em (`LocalTime::format($tenant->created_at, 'd/m/Y H:i')`, fuso padrão fora de empresa); sem ações de linha, sem ações em massa, sem ação de criar no cabeçalho (a criação é a página "Nova empresa"); autorização pela `TenantPolicy`. A consulta usa só a conexão central (nada de `tenancy()->initialize`, `run()` nem leitura de banco de empresa). `homeUrl` do painel e o link da entrega passam a apontar para a lista. `npm run build` ao fim.
- **Covers**: RF-31, RF-32, RF-33, UI-01 (menu de dois itens), UI-03 (link da entrega), UI-06, RNF-08
- **Tests**: `CompanyListTest.php` — com `a` pronta e uma empresa não pronta montada pelo teste (só a linha central, `ready_at` nulo), a lista mostra as duas com "pronta" e "não pronta"; o link de `a` é exatamente `TenantUrl::base($this->a)`, com `target="_blank"` e `rel="noopener"`; a linha da não pronta não tem `<a>` e mostra o subdomínio como texto; uma empresa com `created_at` às 02:30 UTC aparece com o dia anterior e 23:30; a tabela não tem ações de linha nem em massa; não existe rota `filament.platform.resources.empresas.edit`, `.view` nem `.create`; com `DB::listen`, nenhuma consulta durante a renderização sai da conexão central; o menu da pessoa autenticada tem exatamente "Nova empresa" e "Empresas" (UI-01); a lista não contém senha nem segredo de uma entrega anterior (UI-03). `PlatformPanelTest.php` — o caso de visitante passa a usar `platformUrl('/empresas')` (acréscimo).
- **Risk**: Low — tabela simples sobre a conexão central.
- **Dependencies**: T13

### T15 — Matriz dos 7 pontos e auditoria do que não muda
- **Files**: `tests/Tenancy/PlatformIsolationMatrixTest.php` (novo), `tests/Feature/Config/PlatformAuditTest.php` (novo)
- **Change**: `PlatformIsolationMatrixTest.php` fixa, para cada um dos 7 pontos do RF-41, o arquivo de `tests/Tenancy` e o nome do teste que o prova (pontos 1–4 e 7 em `PlatformIsolationTest.php`; 5 e 6 em `CreateCompanyDeliveryTest.php`), no desenho de `IsolationMatrixTest.php`, com nomes de função próprios (os arquivos das fases 1 e 2 não são alterados). `PlatformAuditTest.php` ganha: as 9 permissões e os 4 papéis de sistema com os valores de hoje; nenhum arquivo novo em `database/migrations/tenant/` desde a fase 2 (lista fixa de nomes); nenhum texto em `app/Filament/Platform`, `resources/views/filament/platform`, nos dois comandos novos e em `app/Actions/Platform` contém "tenant" ou "inquilino" fora de nomes de classe e de código (strings de texto), montado por concatenação; nenhuma view nova referencia `http`/`https` de outro domínio em `<script>` ou `<link>`; nenhuma página ou componente de `app/Filament/Platform` chama `CreateTenant` direto (só `CreateCompany`); `CreateTenant`, `TenantCreationFailed`, `CreatedTenant`, `Subdomain` e `config('tenancy.reserved_subdomains')` mantêm os métodos públicos, as constantes e a lista de hoje (retrato fixado no teste).
- **Covers**: RF-41, RNF-02, RF-03, RF-43, RF-44, RF-45, UI-04, UI-07, RNF-08
- **Tests**: os dois arquivos acima; os 11 pontos de `IsolationMatrixTest.php` e os 9 de `WhatsappIsolationMatrixTest.php` continuam verdes sem mudança; `CreateTenantTest.php`, `CreateTenantCommandTest.php`, `TenantSettingsCommandTest.php`, `MigrateTenantsTest.php` e `RefusedPackageCommandsTest.php` passam sem mudança.
- **Risk**: Low — só testes.
- **Dependencies**: T14

### T16 — Passo a passo do dono e documentos de criar empresa
- **Files**: `docs/plataforma.md` (novo), `docs/api-n8n.md`, `tests/Feature/Docs/PlatformDocsTest.php` (novo)
- **Change**: `docs/plataforma.md`, em português, com os quatro passos na ordem (aplicar a migration central; rodar `platform:user "Nome" email@example.com`; entrar em `{dominio-do-produto}/plataforma` com o autenticador; criar a primeira empresa pela tela "Nova empresa"); seção "Tempo máximo da requisição em produção" (o que o PHP — `max_execution_time` — e o servidor web — por exemplo o tempo de leitura do FastCGI ou do proxy — precisam permitir para a criação na requisição, com o valor medido em T13 e a observação de que a trava de criação expira em 15 minutos); seção "Recuperar o acesso de uma empresa cuja entrega se perdeu" (`tenants:settings {subdomain} --new-secret` para o segredo e "esqueci a senha" do painel da empresa para a senha da primeira pessoa); seção "Recuperar o acesso da pessoa da plataforma" (`platform:user-reset email --new-password`, `--reset-2fa`, os dois juntos, e o efeito de encerrar as sessões). Nenhum domínio real. `docs/api-n8n.md:35` passa a citar a tela "Nova empresa" ao lado de `tenants:create` como origem do segredo da API.
- **Covers**: RF-40, CT-03 (registro), RNF-05, RNF-06
- **Tests**: `PlatformDocsTest.php` — `docs/plataforma.md` existe, traz os quatro passos na ordem (posição de cada marcador), `{dominio-do-produto}/plataforma`, `platform:user`, `platform:user-reset`, `--new-password`, `--reset-2fa`, `tenants:settings`, `--new-secret`, `max_execution_time` e as três seções; nenhum domínio com ponto além de `example.com` e do marcador; `docs/api-n8n.md` cita "Nova empresa" e continua citando `tenants:create`.
- **Risk**: Low — documento.
- **Dependencies**: T15

### T17 — `CLAUDE.md`, `AGENTS.md` e `docs/agents/`
- **Files**: `CLAUDE.md`, `AGENTS.md`, `docs/agents/project_overview.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md`, `docs/agents/coding_guidelines.md`, `docs/agents/data_model.md`, `docs/agents/tech_stack.md`, `tests/Feature/Docs/AgentDocsTest.php`
- **Change**: atualizar à mão o que deixou de ser verdade: "Não existe usuário de plataforma" (`CLAUDE.md:40`, `AGENTS.md:72`), "não existe painel nem usuário de plataforma" (`docs/agents/project_overview.md:34,51,52`), o domínio central "sem painel", a lista de tabelas centrais (mais `platform_users` e `sessions`), a ordem dos middlewares (`EnsureTenant` explícito nas rotas de empresa, não mais no início do grupo `web`; `EnsureCentral` no painel da plataforma; `BindSessionToTenant` marca a sessão central) e "Fora de escopo" (sai "painel do dono da plataforma"; fica "o restante do painel do dono: editar, suspender, planos, uso, suporte"). Descrever: o painel `/plataforma`, o guarda `platform`, a sessão central, os dois fatores, a trava de criação (o único `Cache::lock` do código, tomado só fora de empresa), os comandos `platform:user` e `platform:user-reset` como do dono (nunca rodados pelo Claude Code), e `docs/plataforma.md` nas referências. As quatro regras absolutas não são tocadas: o `git diff` da seção é vazio. `docs/agents/` e `AGENTS.md` mantêm o aviso do `/ai-context`.
- **Covers**: RF-38, RF-39, RF-42
- **Tests**: `AgentDocsTest.php` — casos novos: nenhum dos três conjuntos contém "não existe usuário de plataforma" nem "não existe painel"; os três citam `/plataforma`, `platform_users` e `platform:user`; `CLAUDE.md` cita `sessions` no banco central; os testes das linhas 149 (aviso do `/ai-context`) e 205 (quatro regras) passam sem mudança. Se algum teste existente fixar a ausência de painel ou de pessoa da plataforma, ajustar só a afirmação e listar em `ENTREGA.md`. Conferência do `git diff` da seção "Regras absolutas" antes do commit: vazio.
- **Risk**: Medium — o `CLAUDE.md` guarda as regras do dono; qualquer diff na seção de regras reprova a tarefa.
- **Dependencies**: T16

### T18 — Entrega final ao dono
- **Files**: `.spec/features/fase-3-acesso-do-dono/ENTREGA.md`
- **Change**: fechar `ENTREGA.md` com: a duração final da suíte contra a linha de base de T01; a duração de uma criação pela tela (T13); a lista completa de testes alterados ou removidos com o comportamento que deixou de existir, conferida contra a lista esperada do RF-42 (`CentralSchemaTest.php:36,68`; `RepositoryAuditTest.php:234`; `HostRoutingTest.php:351`; `AgentDocsTest.php`, se houver); a conferência de que `app/Actions/Tenants/CreateTenant.php`, `TenantCreationFailed.php`, `app/Support/CreatedTenant.php`, `app/Support/Subdomain.php`, `config/tenancy.php` (lista de reservados), `app/Enums/Permission.php`, `app/Enums/UserRole.php` e `database/migrations/tenant/` não aparecem no `git diff dev...HEAD`; os "Passos do dono" copiados da seção de mesmo nome deste plano, para ele rodar; a confirmação de que nenhuma tarefa rodou `migrate`, `platform:user`, `platform:user-reset` ou `tenants:*` no ambiente local nem tocou no n8n. Rodar os três portões com a suíte inteira (é o fim da fase 7) e `npm run build` uma última vez e parar no último commit local, sem merge nem push.
- **Covers**: RF-42, RF-43, RF-44, RNF-01, RNF-05, RNF-06, RNF-07, RNF-09
- **Tests**: os três portões (suíte inteira, PHPStan e Pint) e `npm run build` verdes; conferência do conteúdo de `ENTREGA.md` e do `git diff` dos arquivos que não mudam.
- **Risk**: Low — registro e conferência.
- **Dependencies**: T17

## Execution Phases

| Phase | Tasks | Parallel-safe? |
|-------|-------|----------------|
| 1 — Linha de base, sessão central e grupo `web` sem decisão de empresa | T01, T02, T03 | Não: T01 mede antes de qualquer mudança; T03 depende da tabela de T02 no ambiente do dono e muda `bootstrap/app.php` |
| 2 — Pessoa da plataforma: tabela, Actions e comandos | T04, T05, T06 | Não: T05 usa o model de T04; T06 chama as Actions de T05 |
| 3 — Painel da plataforma: guarda, login, dois fatores e isolamento | T07, T08, T09, T10 | Não: mesmo provedor de painel e mesmos middlewares; T10 prova o conjunto |
| 4 — Nova empresa: trava, tela e criação real | T11, T12, T13 | Não: T12 chama a Action de T11; T13 prova a tela de T12 com a criação real |
| 5 — Lista de empresas | T14 | Tarefa única |
| 6 — Matriz de isolamento e auditoria | T15 | Tarefa única |
| 7 — Documentos e entrega | T16, T17, T18 | Não: T17 cita o documento de T16; T18 fecha o que T17 produz |

As fases são sequenciais: o `ralph.sh` roda uma por sessão, exige a suíte verde e faz um commit por fase. Por tarefa rodam só os arquivos de teste da tarefa, o PHPStan nível 7 e o Pint; a suíte inteira roda uma vez por fase, antes do commit da fase (decisão 2 do dono), e o gate 2 do `ralph.sh` a roda de novo. Cada fase deixa a suíte, o PHPStan e o Pint verdes por si. A mudança estrutural de maior risco (grupo `web`, guarda explícito, `EnsureCentral`, adaptação de `HostRoutingTest.php:351`) fica na fase 1, junto com a tabela central de sessões, como a SPEC pede.

## Risks

| Risk | Blast radius | Mitigation | Rollback |
|------|-------------|------------|----------|
| Uma rota do grupo `web` fica sem `EnsureTenant` depois de T03 e passa a abrir no domínio central, com o banco central como padrão | Consulta a tabela de negócio inexistente no banco central (500) ou, pior, serve algo sem empresa | Teste de auditoria de T03 sobre todas as rotas com `StartSession` (exceção única: atualização do Livewire); testes de `HostRoutingTest.php:329` e `FilesIsolationTest.php:223` sem mudança | Reverter a fase 1; o grupo `web` volta a começar por `EnsureTenant` |
| Atualização Livewire de um componente de empresa aceita no domínio central (ou o contrário) | Dados de uma empresa em resposta central | Middlewares persistentes de cada painel (`EnsureTenant`, `EnsureCentral`) mais a conferência de origem do Livewire 4; `HostRoutingTest.php:357` e T10 | Reverter a fase 3 |
| Trava de criação solta no contexto errado ou presa depois de `CreateTenant` iniciar e encerrar empresas | Subdomínio barrado por até 15 minutos, ou duas criações do mesmo subdomínio (a segunda apagaria o banco da primeira, não pronta) | `LogicException` se houver empresa iniciada na chamada; soltura em `finally` pelo mesmo objeto de trava, depois de `tenancy()->end()` quando preciso; testes do contexto central, da falha e do dublê que deixa empresa iniciada (T11) | A trava expira sozinha em `LOCK_SECONDS`; reverter a fase 4 |
| Senha da primeira pessoa ou segredo da API em snapshot, sessão, log ou notificação | Acesso total a uma empresa nova | `CreatedTenant` só em propriedade protegida; sem redirecionamento nem notificação com valores; `#[SensitiveParameter]`; testes de T12 e T13 com sessão real e ouvinte de log | Trocar pelo `tenants:settings --new-secret` e pelo "esqueci a senha" da empresa |
| `Gate::before` tipado com `User` lança `TypeError` para a pessoa da plataforma | Toda página do painel da plataforma com policy quebra | T07 troca só o tipo do parâmetro, com o mesmo efeito para `User` (decisão 1 do dono); `tests/Feature/Policies` roda ao fim de T07 | Reverter T07 |
| Sessão da plataforma aproveitada num host de empresa (ou o contrário) | Pessoa autenticada do lado errado | Guardas e provedores separados, bancos de sessão separados, marca `CENTRAL` em `BindSessionToTenant`, `canAccessPanel` de cada model; testes com driver `array` e `database` (T08, T10) | Reverter a fase 3 |
| Reabrir o acesso de uma pessoa da plataforma não derruba uma sessão sem `user_id` | Sessão roubada continua válida depois do reset | `UsePlatformGuard` persistente grava o `user_id` desde a resposta do login; `AuthenticateSession` cobre a troca de senha; teste de T08 sobre o `user_id` e de T09 sobre o encerramento | Apagar as sessões centrais da pessoa pelo comando de novo |
| Criação longa estoura o tempo da requisição em produção | Empresa fica não pronta; a tela mostra erro genérico | Duração medida em T13; `docs/plataforma.md` diz o que o dono precisa permitir no PHP e no servidor web; `CreateTenant` deixa a empresa não pronta, refeita do zero no próximo envio | O dono usa `tenants:create` no terminal |
| Fluxo de segundo fator do Filament 5 diferente do previsto (página obrigatória sem perfil, textos, limite do código) | Fase 3 atrasa | `search-docs` antes de T09; o comportamento do Filament é o contrato, sem código próprio de segundo fator | Ajustar a configuração do painel |
| Testes de criação real pesam na suíte | Mais tempo de `ralph.sh` | Só T13 cria banco (quatro criações); o resto usa dublê de `CreateTenant` | — |
| Regressão fora dos arquivos da tarefa passa despercebida até o fim da fase (suíte inteira só uma vez por fase) | Uma fase inteira refeita | Cada tarefa roda também os testes existentes citados como "passam sem mudança"; a suíte inteira roda antes do commit da fase e no gate 2 do `ralph.sh` | Corrigir antes do commit da fase |

### Passos do dono (para ele rodar; quem executa nunca roda)

Quem executa copia este bloco para `ENTREGA.md` (T18) e não roda nenhum destes comandos.

Antes do `ralph.sh`:

1. Criar a branch a partir da `dev`: `git switch dev && git switch -c feature/fase-3-acesso-do-dono`. Versionar a pasta `.spec/features/fase-3-acesso-do-dono/` nela, se quiser o plano no histórico.
2. Conferir que os containers do Sail estão de pé (`pgsql` e `redis`): a suíte depende dos dois.

Depois da fase, no ambiente local:

3. Aplicar as duas migrations centrais novas, para frente: `vendor/bin/sail artisan migrate`.
4. `npm run build`.
5. Criar a sua pessoa da plataforma: `vendor/bin/sail artisan platform:user "Seu Nome" voce@example.com` (troque pelo seu e-mail). Guarde a senha mostrada.
6. Abrir `http://localhost/plataforma` (com a porta de `APP_URL`), entrar com o e-mail e a senha, ler o QR code no aplicativo autenticador e confirmar o código. Criar uma empresa de teste pela tela "Nova empresa" e conferir a entrega.
7. Se perder o autenticador ou a senha: `vendor/bin/sail artisan platform:user-reset voce@example.com --reset-2fa` e/ou `--new-password`.

Em produção (só o dono):

8. `php artisan migrate --force` (as duas tabelas centrais novas); `php artisan platform:user "Seu Nome" seu-email`.
9. Ajustar o tempo máximo da requisição no PHP (`max_execution_time`) e no servidor web para a criação pela tela, conforme `docs/plataforma.md` (valor medido registrado em `ENTREGA.md`).
10. Entrar em `{dominio-do-produto}/plataforma` e configurar o autenticador.

## Decisões do dono (2026-12-21)

O dono aprovou as seis recomendações levantadas como perguntas abertas na primeira versão do plano.

1. **`Gate::before` e a RF-03.** A closure de hoje (`app/Providers/AppServiceProvider.php:109`) tipa o parâmetro como `App\Models\User`; o `Gate` do Laravel a chama com qualquer pessoa autenticada, então a primeira checagem de policy com uma `PlatformUser` lançaria `TypeError`. Decisão: T07 muda só o tipo do parâmetro (para `Authenticatable`, decidindo só para `User`), com o mesmo comportamento para as pessoas de empresa. A autorização do painel novo continua por policy (RF-33).
2. **Frequência dos portões.** Decisão: por tarefa, rodam só os arquivos de teste da tarefa (inclusive os existentes que ela cita como "passam sem mudança"), mais PHPStan e Pint; a suíte inteira roda uma vez por fase, antes do commit da fase (o gate 2 do `ralph.sh` também a roda). Aplicado em "Regras para quem executa", em "Execution Phases" e em cada fase do `PHASES.md`.
3. **Novo caso em `SessionIsolationTest.php:276`.** Decisão: T08 acrescenta `filament.platform.auth.login` ao dataset do teste da posição de `BindSessionToTenant`. É acréscimo, não mudança de afirmação; fica fora da lista do RF-42.
4. **Idioma dos textos do Filament.** Decisão: os textos de login e de segundo fator do painel da plataforma seguem o mesmo idioma do painel das empresas (UI-02), o que o `APP_LOCALE` de cada ambiente define; nenhum texto do Filament é traduzido à mão nesta fase.
5. **Nome de cookie próprio para a plataforma.** Decisão: manter o nome atual. O cookie é só do host (sem `Domain`), a sessão central vive em outro banco e é marcada com `CENTRAL`.
6. **`tenants:*`, `platform:*` e `migrate` nas regras de execução.** Decisão: leitura estrita. Nenhum comando `tenants:*` nem `platform:*` é rodado fora da suíte, e `migrate` também não: as migrations centrais são aplicadas pelo dono.

## Open Questions

- Nenhuma em aberto. As seis perguntas da primeira versão foram decididas pelo dono em 2026-12-21 (ver "Decisões do dono").

## Assumptions

- O Livewire 4 força o grupo `web` em qualquer rota de atualização, inclusive numa rota própria — evidência: `vendor/livewire/livewire/src/Mechanisms/HandleRequests/HandleRequests.php`, `setUpdateRoute` ("Ensure the route includes the `web` middleware group"). Por isso o plano tira `EnsureTenant` do grupo `web` em vez de criar uma rota de atualização própria.
- O Livewire 4 recusa com 404 uma atualização cujo `memo.origin` é de outro host e reaplica os middlewares persistentes da rota de origem — evidência: `vendor/livewire/livewire/src/Mechanisms/PersistentMiddleware/PersistentMiddleware.php` (`applyPersistentMiddleware`).
- As rotas `livewire.upload-file` e `livewire.preview-file` aceitam middlewares a mais por `livewire.temporary_file_upload.middleware` e por `FilePreviewController::$middleware` — evidência parcial: `vendor/livewire/livewire/src/Features/SupportFileUploads/FileUploadController.php` e `FilePreviewController.php`; [UNVERIFIED] quanto ao momento exato em que precisam ser definidos (antes do registro das rotas); `tests/Tenancy/FilesIsolationTest.php:223` prova o resultado.
- O grupo `filament.actions` é definido como `['web']` no `boot()` do `ActionsServiceProvider` (`vendor/filament/actions/src/ActionsServiceProvider.php:37`) e pode ser redefinido no `boot()` do `AppServiceProvider`, que roda depois dos provedores de pacote — [UNVERIFIED] quanto à ordem; o teste de T03 prova.
- A tabela `sessions` grava `user_id` pelo guarda padrão no momento de salvar (`DatabaseSessionHandler::addUserInformation`), e o `Authenticate` do Filament troca o guarda padrão (`shouldUse`) só nas páginas autenticadas — evidência: `vendor/filament/filament/src/Http/Middleware/Authenticate.php:29`. Daí `UsePlatformGuard`, persistente, para a resposta do login já gravar o `user_id`.
- `Cache::lock()` chamado fora de empresa vai ao `CacheManager` original (sem etiqueta), e o objeto `Lock` guarda a conexão e o dono; soltar pelo mesmo objeto funciona depois de a empresa ser iniciada e encerrada — evidência: `vendor/stancl/tenancy/src/CacheManager.php` (as etiquetas só entram com empresa iniciada) e `CacheTenancyBootstrapper::revert()`.
- `CreateTenant::inside()` sempre volta ao contexto em que a criação começou — evidência: `app/Actions/Tenants/CreateTenant.php:321-336`. O `finally` de `CreateCompany` encerra a empresa só como defesa.
- O driver `database` de sessão resolve a conexão quando a sessão começa (central, no domínio central) e a mantém até salvar, mesmo que `CreateTenant` troque a conexão padrão no meio — [UNVERIFIED]; T13 prova ("`sessions` de `inventada` não tem linha").
- O QR code do Filament sai como imagem `data:` com `pragmarx/google2fa-qrcode` e `chillerlan/php-qrcode`, já instalados — evidência: `vendor/chillerlan/php-qrcode` e `AppAuthentication::generateQrCodeDataUri`; [UNVERIFIED] quanto ao formato exato do `data:`.
- A página de configuração obrigatória do segundo fator existe sem `->profile()` — evidência: `vendor/filament/filament/routes/web.php:102-106` (rota sob `authMiddleware`); [UNVERIFIED] quanto ao comportamento completo, conferido em T09.
- `CreateTenant` não é `final` e pode ser trocada no container por um dublê de teste — evidência: `app/Actions/Tenants/CreateTenant.php:36`.
- `config/app.php` usa `APP_LOCALE` (padrão `en`; `.env.example` traz `en`) e não há `setLocale` no código; o idioma do painel da plataforma é o mesmo do painel das empresas em cada ambiente (decisão 4).
- Contratos não emitidos de propósito: a SPEC não declara API REST, gRPC nem de eventos. CT-01 e CT-02 são tabelas, CT-03 é comando de terminal, CT-04 são páginas HTML do Filament (com as rotas internas do Livewire), CT-05 é chamada PHP e CT-06 é configuração; os nomes estão na tabela "Nomes fixados pelo plano".
- Não existe pessoa da plataforma nem empresa real; não há conversão (SPEC, "Ponto de partida").
