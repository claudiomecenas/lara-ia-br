# Implementation Plan

## Request Summary

- Objective: fazer o sistema servir várias empresas na mesma instalação, cada uma com o seu banco PostgreSQL e o seu subdomínio, sem que uma enxergue a outra, e provar isso com testes de duas empresas. Nenhuma tela nova; nada muda no que a equipe de uma empresa vê ou faz.
- Scope: in — itens 1 a 17 da SPEC (banco central e por empresa, empresa e subdomínio, endereço, sessão, comando de criar empresa, filas, agenda, arquivos, cache no Redis, tempo real, configurações da empresa, API `integrations/*` por empresa, chamada ao n8n, comando de configurações, ambiente local e CI, testes, documentação). out — painel do dono, planos, cadastro e cobrança, telas de Configurações, WhatsApp e IA por empresa, apagar ou renomear empresa, publicar no n8n, conversão de dados, DNS e certificado.
- Tier: complete
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md` (regras do dono em `CLAUDE.md`). Não existe cadeia de init (`.spec/init/`).

### Regras de arquitetura que as tarefas preservam

- `docs/agents/architecture.md`, "Layer responsibilities": `app/Filament`, `app/Livewire` e `app/Http/Controllers/Api/Integrations` não decidem estado nem regra de negócio; delegam às Actions. Os comandos novos (`tenants:create`, `tenants:settings`) seguem a mesma regra: são casca fina sobre Actions de `app/Actions/Tenants/`.
- `AGENTS.md`, "Convenções gerais": regra de negócio em `app/Actions/`, uma classe por operação, método `handle()`. Nenhuma Action existente ganha parâmetro de empresa (RF-62).
- `AGENTS.md` e `docs/agents/domain_rules.md`, "Papéis e permissões": autorização só em policies e no `Gate::before`, por permissão e nível, nunca por nome de papel. Super Admin continua sendo papel dentro da empresa (RF-63).
- `AGENTS.md`: integrações externas atrás de interface em `app/Services/<Nome>/` com implementação real, "não configurada" e fake em `tests/Support/`. A mudança do n8n fica dentro de `app/Services/N8n/` e do `AppServiceProvider`; a assinatura de `N8nClient` não muda.
- `AGENTS.md`, "Dados e infraestrutura": tempo real só pelos observers e por `App\Support\Realtime` (um evento por conversa por transação, depois do commit; falha do Reverb não quebra a operação); S3 só pelo disco `s3` com caminho relativo e raiz derivada de `config('app.name')`; horário mostrado só por `App\Support\LocalTime`; `app.timezone` (UTC) não muda.
- `AGENTS.md`, "Never in this repository": nenhum `ignoreErrors` nem baseline no PHPStan; nome do produto e nome da IA nunca escritos à mão.

### Nomes fixados pelo plano

Cada fase do `ralph.sh` roda numa sessão nova, sem memória da anterior. Para as fases combinarem entre si, os nomes abaixo (que a SPEC deixa à escolha de quem constrói) ficam fixados aqui. Trocar um deles exige trocar em todas as tarefas.

| Assunto | Nome |
|---|---|
| Pacote | `stancl/tenancy` `^3.10` |
| Model da empresa | `App\Models\Tenant` (tabela central `tenants`: `id` texto = o subdomínio, `name`, `ready_at`, `data`); domínios no model do pacote (tabela `domains`) |
| Domínio do produto | `config('tenancy.product_domain')`, lido de `PRODUCT_DOMAIN`; sem valor, vale o host de `APP_URL` |
| Subdomínios reservados | `config('tenancy.reserved_subdomains')` |
| Nome do banco da empresa | prefixo + subdomínio com `-` trocado por `_`; prefixo em `config('tenancy.database.prefix')`, lido de `TENANT_DB_PREFIX`, padrão `empresa_` |
| Prefixo exclusivo de teste | `teste_empresa_` (constante em `tests/Support/TestTenants.php`; o `phpunit.xml` define `TENANT_DB_PREFIX` com o mesmo valor) |
| Empresas de teste | `principal` (a suíte de hoje roda dentro dela), `a` e `b` (testes de duas empresas) |
| Domínio do produto na suíte | `produto.test` (só no `phpunit.xml`; os testes leem da configuração) |
| Pastas de migrations | centrais em `database/migrations/`; de empresa em `database/migrations/tenant/` |
| Identificação | `App\Http\Middleware\IdentifyTenantByHost` (global), `App\Http\Middleware\EnsureTenant` (apelido `tenant`), `App\Http\Middleware\BindSessionToTenant` |
| Helpers | `App\Support\Subdomain`, `App\Support\TenantUrl`, `App\Support\TenantSettings`, `App\Support\TenantChannel` |
| Configurações da empresa | tabela `settings` (`key`, `value`) no banco da empresa, model `App\Models\Setting`; chaves `integration_secret` (cifrada) e `display_timezone` |
| Actions novas | `App\Actions\Tenants\CreateTenant`, `RotateIntegrationSecret`, `SetDisplayTimezone` |
| Comandos | `tenants:create`, `tenants:settings`, `tenants:each`; `tenants:migrate` do pacote, estendido |
| Chamada ao n8n | chave `N8N_PLATFORM_SECRET` em `config('services.n8n.platform_secret')`; cabeçalho `X-Platform-Secret`; campo `company_url` |
| Canal de tempo real | `atendimento.{id da empresa}` |
| Empresas de exemplo | subdomínios `exemplo` e `exemplo2`; bancos `empresa_exemplo` e `empresa_exemplo2` |
| Registro de entrega | `.spec/features/fase-1-empresas/ENTREGA.md` (linha de base, duração por fase, testes alterados, comandos do dono) |

### Regras para quem executa (valem em todas as fases)

- Portões, sempre pelo Sail (um hook bloqueia PHP no host): `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. `npm run build` (no host) quando a fase muda view Blade ou classe Tailwind.
- Banco: nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais do dono. Nesta feature quem executa também não roda `sail artisan migrate`, `tenants:migrate`, `tenants:create`, `tenants:settings` nem o `DemoSeeder` contra o ambiente local: tudo isso é exercitado só pela suíte, no banco `testing` e nos bancos com o prefixo `teste_empresa_`.
- Os únicos bancos que código pode apagar: os de prefixo `teste_empresa_`, pela limpeza da suíte (RF-61), e o banco que o próprio `tenants:create` criou na mesma execução (RF-21).
- Git: commit só na branch de feature em que a execução começou; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow` (RF-50).
- Dependências: só por `vendor/bin/sail composer`.
- Dados de exemplo sempre inventados (e-mails em `example.com`); nenhum segredo real no repositório.
- Se o Redis ou o PostgreSQL não responderem na suíte, parar e registrar o bloqueio em `ENTREGA.md`; nunca contornar voltando o cache para `array` nem relaxando uma guarda.
- Teste existente alterado ou removido entra na lista de `ENTREGA.md` com o comportamento que deixou de existir (RF-59). Ao fim de cada fase, anotar em `ENTREGA.md` a duração da suíte; acima de 2 vezes a linha de base, a fase está reprovada (RNF-04).

## AS IS — Componentes impactados

```mermaid
flowchart LR
  Boot["bootstrap/app.php"] -->|"registra"| Web["routes/web.php"]
  Boot -->|"registra"| Api["routes/api.php"]
  Boot -->|"registra"| Chan["routes/channels.php"]
  Boot -->|"registra"| Console["routes/console.php"]
  Panel["app/Providers/Filament/AdminPanelProvider.php"] -->|"páginas e Livewire"| Actions["app/Actions"]
  Api -->|"integration.secret"| Secret["app/Http/Middleware/EnsureIntegrationSecret.php"]
  Secret -->|"services.n8n.secret"| Services["config/services.php"]
  Api --> Actions
  ASP["app/Providers/AppServiceProvider.php"] -->|"liga com o mesmo segredo"| N8n["app/Services/N8n/HttpN8nClient.php"]
  ASP -->|"fuso fixo no boot"| LocalTime["app/Support/LocalTime.php"]
  ASP -->|"limitador por IP"| Cache["config/cache.php<br/>padrão database"]
  LocalTime -->|"app.display_timezone"| AppCfg["config/app.php"]
  Actions --> Realtime["app/Support/Realtime.php"]
  Realtime --> Events["app/Events/*.php<br/>canal atendimento"]
  Chan --> Channel["app/Broadcasting/AtendimentoChannel.php"]
  Actions -->|"despacha"| Jobs["app/Jobs e app/Mail"]
  Jobs --> Queue["config/queue.php<br/>tabela jobs"]
  Console -->|"4 comandos"| Commands["app/Console/Commands"]
  Actions --> S3["config/filesystems.php<br/>disco s3"]
  Migs["database/migrations<br/>21 arquivos, um banco"] --> Seeder["database/seeders/DemoSeeder.php"]
  Pest["tests/Pest.php<br/>RefreshDatabase no banco testing"] --> Phpunit["phpunit.xml<br/>CACHE_STORE=array"]
```

Todos os nós foram conferidos no código da branch `dev`. Hoje há um banco, um canal, um segredo, um fuso e uma agenda; a suíte inteira depende de `RefreshDatabase` no banco `testing` e de cache em memória.

## TO BE — Componentes propostos

```mermaid
flowchart LR
  Boot["bootstrap/app.php (alterado)"] -->|"middleware global"| Ident["app/Http/Middleware/IdentifyTenantByHost.php (novo)"]
  Ident -->|"consulta"| Tenant["app/Models/Tenant.php (novo)"]
  Tenant --> Central[("database/migrations (alterado)<br/>tenants, domains, jobs")]
  Ident -->|"inicia a empresa"| TSP["app/Providers/TenancyServiceProvider.php (novo)"]
  TSP -->|"bootstrappers"| TenCfg["config/tenancy.php (novo)"]
  TSP -->|"raiz da URL"| TUrl["app/Support/TenantUrl.php (novo)"]
  Boot -->|"grupos web e api"| Guard["app/Http/Middleware/EnsureTenant.php (novo)"]
  Guard --> Web["routes/web.php (alterado)"]
  Guard --> Api["routes/api.php"]
  Guard --> Panel["app/Providers/Filament/AdminPanelProvider.php (alterado)"]
  Panel --> Bind["app/Http/Middleware/BindSessionToTenant.php (novo)"]
  Web -->|"domínio central"| CentralView["resources/views/central.blade.php (novo)"]
  Api --> Secret["app/Http/Middleware/EnsureIntegrationSecret.php (alterado)"]
  Secret --> TSet["app/Support/TenantSettings.php (novo)"]
  TSet --> Setting["app/Models/Setting.php (novo)"]
  Setting --> TenantMigs[("database/migrations/tenant (novo)<br/>esquema de hoje + settings")]
  LocalTime["app/Support/LocalTime.php (alterado)"] --> TSet
  ASP["app/Providers/AppServiceProvider.php (alterado)"] -->|"segredo da plataforma"| N8n["app/Services/N8n/HttpN8nClient.php (alterado)"]
  N8n --> TUrl
  Events["app/Events/*.php (alterado)"] --> TChan["app/Support/TenantChannel.php (novo)"]
  ChanAuth["app/Broadcasting/AtendimentoChannel.php (alterado)"] --> TChan
  Console["routes/console.php (alterado)"] --> Each["app/Console/Commands/RunForEachTenant.php (novo)"]
  Create["app/Console/Commands/CreateTenantCommand.php (novo)"] --> CreateAction["app/Actions/Tenants/CreateTenant.php (novo)"]
  CreateAction --> Sub["app/Support/Subdomain.php (novo)"]
  SetCmd["app/Console/Commands/TenantSettingsCommand.php (novo)"] --> SetActions["app/Actions/Tenants/RotateIntegrationSecret.php e SetDisplayTimezone.php (novo)"]
  Seeder["database/seeders/DemoSeeder.php (alterado)"] --> CreateAction
  Pest["tests/Pest.php (alterado)"] --> TestTenants["tests/Support/TestTenants.php (novo)"]
  TestTenants --> Phpunit["phpunit.xml (alterado)<br/>Redis, prefixo de teste"]
```

Quem produz cada nó: cache no Redis e `phpunit.xml` em T02 e T03; `config/tenancy.php`, `Tenant` e `TenancyServiceProvider` em T04; tabelas centrais e fila central em T05; `Subdomain` e domínio do produto em T06; pasta de migrations de empresa em T07; `TestTenants` e `tests/Pest.php` em T08 a T10; `IdentifyTenantByHost`, `EnsureTenant`, `TenantUrl` e a página central em T11 a T14; `BindSessionToTenant` em T15; `HttpN8nClient` e `AppServiceProvider` em T16 (documentos em T17); `Setting`, `TenantSettings` e `EnsureIntegrationSecret` em T18 a T20; `LocalTime` em T21; arquivos em T22 e T23; cache por empresa em T24 e T25; `TenantChannel`, eventos e canal em T26; fila em T27; `RunForEachTenant` e `routes/console.php` em T28 e T29; `CreateTenant` e o comando em T30 e T31; comando de configurações em T32; `tenants:migrate` em T33; `DemoSeeder` em T34; ambiente e CI em T35; auditoria, documentação e entrega em T36 a T38.

## Tasks

### T01 — Medir a linha de base e abrir o registro de entrega
- **Files**: `.spec/features/fase-1-empresas/ENTREGA.md` (novo)
- **Change**: antes de qualquer mudança de código, rodar `vendor/bin/sail test --compact` e registrar em `ENTREGA.md` a duração, o número de testes e o teto (2 vezes a duração). Criar no arquivo as seções: "Linha de base", "Duração por fase", "Testes alterados ou removidos" (RF-59), "Passos do dono" (RF-58). Se a suíte já falhar antes de qualquer mudança, parar e registrar.
- **Covers**: RNF-04, RNF-01
- **Tests**: nenhum teste novo — a evidência é a seção "Linha de base" preenchida com duração e contagem.
- **Risk**: Low — só leitura e um arquivo de registro.
- **Dependencies**: none

### T02 — Cache padrão no Redis, também na suíte
- **Files**: `config/cache.php`, `.env.example`, `phpunit.xml`, `tests/TestCase.php`, `tests/Support/TestCache.php` (novo), `tests/Feature/Config/CacheStoreTest.php` (novo), `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`
- **Change**: padrão de `cache.default` passa a `redis`; `.env.example` com `CACHE_STORE=redis`. No `phpunit.xml`, sai `CACHE_STORE=array` e entram `CACHE_STORE=redis`, um banco do Redis exclusivo de teste para cache e bloqueios (`REDIS_CACHE_DB=15`, `REDIS_CACHE_LOCK_CONNECTION=cache`, `REDIS_DB=14`) e um `CACHE_PREFIX` de teste. Com cache em memória cada teste começava vazio; com Redis o estado vaza entre testes (limitador, avisos com intervalo, cache de permissões). `TestCase::setUp` passa a esvaziar o cache por `TestCache::flush()`, que só roda depois de conferir `APP_ENV=testing` e que a conexão de cache aponta para o banco de teste do Redis; fora disso lança exceção e não apaga nada. Nenhum `FLUSHALL`. O `Cache::flush()` já existente em `ReceiveWhatsappMessageTest` passa a usar o mesmo helper.
- **Covers**: RF-31, RF-69, RF-57 (parte do `phpunit.xml` e do `.env.example`)
- **Tests**: `tests/Feature/Config/CacheStoreTest.php` — o armazenamento em uso é o Redis; a conexão de cache usa o banco de teste; `TestCache::flush()` recusa quando o banco configurado não é o de teste e quando `APP_ENV` não é `testing`; uma busca por `flushall` (sem distinguir maiúsculas) em `tests/` devolve zero ocorrências (o próprio teste monta o termo por concatenação).
- **Risk**: Medium — a suíte inteira passa a depender do serviço `redis` do Sail e do `REDIS_HOST` do `.env` do dono (ver Assumptions). Estado de cache entre testes pode expor testes que dependiam do cache vazio.
- **Dependencies**: T01

### T03 — Redis no workflow do GitHub
- **Files**: `.github/workflows/tests.yml`
- **Change**: acrescentar o serviço `redis` (imagem `redis:alpine`, porta 6379, health check), as variáveis `REDIS_HOST=127.0.0.1` e `REDIS_PORT` no `env` do job e a extensão `redis` na lista do `setup-php` (o cliente é `phpredis`). Manter os hashes das actions já fixados.
- **Covers**: RF-57 (parte do CI), RF-31
- **Tests**: `tests/Feature/Config/CiWorkflowTest.php` (novo) — lê o YAML como texto e afirma que há um serviço `redis` e a extensão `redis`. O resultado real do CI só aparece no pull request aberto pelo dono.
- **Risk**: Low — arquivo isolado; não roda localmente.
- **Dependencies**: T02

### T04 — Instalar o pacote e configurar empresa, provider e model
- **Files**: `composer.json`, `composer.lock`, `config/tenancy.php` (novo), `app/Models/Tenant.php` (novo), `app/Providers/TenancyServiceProvider.php` (novo), `bootstrap/providers.php`, `tests/Feature/Tenancy/PackageSetupTest.php` (novo)
- **Change**: `vendor/bin/sail composer require stancl/tenancy:^3.10`. Escrever `config/tenancy.php` com: `tenant_model` = `App\Models\Tenant`; `central_domains` = `[config tenancy.product_domain]`; `product_domain` = `env('PRODUCT_DOMAIN')` ou, sem valor, o host de `APP_URL`; `database.central_connection` = a conexão padrão; `database.prefix` = `env('TENANT_DB_PREFIX', 'empresa_')`, sufixo vazio; `migration_parameters.--path` = `database_path('migrations/tenant')`; `routes` desligado; **somente** o bootstrapper de banco de dados ligado nesta fase (arquivos em T22, cache em T24, fila em T27). `App\Models\Tenant` estende o model do pacote com `HasDatabase` e `HasDomains`, colunas próprias `name` e `ready_at`, nome do banco derivado do subdomínio (`-` vira `_`) e os métodos `isReady()` e escopo `ready()`. `TenancyServiceProvider` registra só os ouvintes de iniciar e encerrar a empresa (`BootstrapTenancy`, `RevertToCentralContext`); **sem** os pipelines automáticos de criar, migrar ou apagar banco (a criação é orquestrada em T30). Não publicar `routes/tenant.php` (no ensaio, a rota `/` de exemplo do pacote encobriu a da aplicação). Nada da branch `spike/tenancy` entra por merge nem por cópia de arquivo: ela é só consulta (RNF-08).
- **Covers**: RNF-08, RF-08 (chave de configuração), RF-01 (base)
- **Tests**: `tests/Feature/Tenancy/PackageSetupTest.php` — o provider está registrado; `config('tenancy.product_domain')` segue `PRODUCT_DOMAIN` e, sem ela, o host de `APP_URL`; o nome do banco de uma empresa `minha-empresa` é o prefixo mais `minha_empresa`; nenhum ouvinte de `TenantCreated` cria banco.
- **Risk**: Medium — dependência nova em Laravel 13, Filament 5 e Livewire 4; o PHPStan nível 7 pode exigir anotações nos helpers do pacote (sem `ignoreErrors`).
- **Dependencies**: T03

### T05 — Tabelas centrais de empresas e domínios; fila presa à conexão central
- **Files**: `database/migrations/2026_12_19_000100_create_tenants_table.php` (novo), `database/migrations/2026_12_19_000200_create_domains_table.php` (novo), `config/queue.php`, `tests/Feature/Tenancy/CentralTablesTest.php` (novo)
- **Change**: migrations centrais `tenants` (`id` texto como chave, `name`, `ready_at` anulável, `data` JSON anulável, datas) e `domains` (`domain` único, `tenant_id` com chave estrangeira). Em `config/queue.php`, a conexão `database`, o lote (`batching.database`) e as falhas (`failed.database`) ficam presos ao nome da conexão central, para que `jobs`, `job_batches` e `failed_jobs` continuem no banco central quando a empresa for iniciada. Nesta fase as tabelas de negócio ainda estão no mesmo banco: a suíte segue como está.
- **Covers**: RF-01, RF-22 (tabelas de fila no central)
- **Tests**: `tests/Feature/Tenancy/CentralTablesTest.php` — as duas tabelas existem com as colunas previstas; criar um `Tenant` com domínio grava as duas linhas e não cria banco; a conexão da fila `database` é a central.
- **Risk**: Low — tabelas novas, nada lido ainda pelo restante do sistema.
- **Dependencies**: T04

### T06 — Regra de subdomínio, reservados e host da empresa
- **Files**: `app/Support/Subdomain.php` (novo), `app/Support/TenantUrl.php` (novo), `config/tenancy.php`, `tests/Unit/Support/SubdomainTest.php` (novo), `tests/Feature/Support/TenantUrlTest.php` (novo)
- **Change**: `Subdomain::validate(string): ?string` devolve o motivo da recusa em português (ou nulo quando vale): só `a-z`, `0-9` e hífen, 3 a 40 caracteres, sem hífen nas pontas, fora da lista `tenancy.reserved_subdomains` (`www`, `app`, `admin`, `api`, `suporte`, `painel`). A unicidade fica na Action de criação (T30). `TenantUrl::host(string $subdomain)` devolve `subdominio.dominio-do-produto` e `TenantUrl::base(?Tenant)` devolve a base da URL da empresa com o esquema e a porta de `APP_URL` (RF-67); o domínio do produto vem sempre de `config('tenancy.product_domain')`.
- **Covers**: RF-05, RF-06, RF-08, RF-55, RF-67 (helper)
- **Tests**: `tests/Unit/Support/SubdomainTest.php` — aceita `acme`, `a1b`, `minha-empresa-2` e um de 40 caracteres; recusa `ab`, um de 41, `-acme`, `acme-`, `Acme`, `ac_me`, `ac.me`, `açme` e cada um dos seis reservados. `tests/Feature/Support/TenantUrlTest.php` — com `APP_URL` em `http` e porta 8000 a base traz `http` e `:8000`; trocar `tenancy.product_domain` muda o host; com domínio do produto `localhost` o host é `<subdominio>.localhost`.
- **Risk**: Low — helpers puros.
- **Dependencies**: T05

### T07 — Separar as migrations em central e de empresa
- **Files**: `database/migrations/tenant/` (novo; recebe por `git mv` todos os arquivos de `database/migrations/` menos `0001_01_01_000002_create_jobs_table.php` e as duas centrais de T05), `database/migrations/0001_01_01_000001_create_cache_table.php` (removido), `tests/Feature/Database/ConsolidatedSchemaTest.php`, `tests/Tenancy/CentralSchemaTest.php` (novo)
- **Change**: mover as migrations de negócio (usuários com `password_reset_tokens` e `sessions`, `unaccent`, permissões, etapas, contatos, conversas, mensagens e as demais, até a de conteúdo inicial) para `database/migrations/tenant/`, sem mudar o conteúdo delas. Ficam centrais: `jobs` (com `job_batches` e `failed_jobs`), `tenants` e `domains`. A migration de `cache` e `cache_locks` sai: com o Redis elas não têm uso (RF-31). `ConsolidatedSchemaTest` passa a ler `database_path('migrations/tenant')`; a afirmação sobre a tabela `cache`, se houver, entra na lista de `ENTREGA.md`. Esta tarefa quebra a suíte inteira e só fecha junto com T08 e T09, na mesma fase.
- **Covers**: RF-01, RF-02, RF-03, CT-08
- **Tests**: `tests/Tenancy/CentralSchemaTest.php` — no banco central de teste, depois de `migrate`, o conjunto de tabelas do esquema `public` é exatamente `tenants`, `domains`, `jobs`, `job_batches`, `failed_jobs` e a de controle de migrations; as empresas de teste `a` e `b` têm o mesmo conjunto de tabelas de empresa.
- **Risk**: High — muda onde nasce todo o esquema; a suíte só volta a passar com o arranjo de T08.
- **Dependencies**: T06

### T08 — Arranjo de teste: empresa de teste por rodada, guarda e limpeza
- **Files**: `tests/Support/TestTenants.php` (novo), `tests/Support/InTestTenant.php` (novo, trait), `tests/Support/DropTestTenantDatabases.php` (novo, extensão do PHPUnit), `tests/Pest.php`, `tests/TestCase.php`, `phpunit.xml`, `tests/Tenancy/TestTenantsGuardTest.php` (novo)
- **Change**: `TestTenants` concentra o arranjo. Uma vez por rodada: (1) guarda — só segue se `APP_ENV` for `testing`, se o banco central conectado for `testing` e se o prefixo configurado for a constante `teste_empresa_`; senão lança exceção sem apagar nada; (2) apaga sobras de bancos com esse prefixo deixadas por uma rodada interrompida; (3) recria o esquema central no banco `testing` (o que o `RefreshDatabase` já faz hoje, agora só com as migrations centrais); (4) cria a empresa `principal` com o domínio dela, o banco `teste_empresa_principal`, aplica as migrations de empresa e marca como pronta. Por teste (trait `InTestTenant`, que substitui `RefreshDatabase` em `tests/Feature`): inicia a empresa `principal`, abre transação na conexão central e na da empresa, e no fim desfaz as duas e encerra a empresa. Os bancos de empresa são criados uma vez por rodada, nunca por teste (RNF-04). `DropTestTenantDatabases`, registrada em `<extensions>` do `phpunit.xml`, apaga ao fim da rodada todo banco com o prefixo de teste, passando pela mesma guarda. O `phpunit.xml` ganha `TENANT_DB_PREFIX=teste_empresa_`, `PRODUCT_DOMAIN=produto.test` e a suíte `Tenancy` (`tests/Tenancy`). O `CREATE DATABASE` roda fora de transação (o PostgreSQL recusa dentro dela). Os helpers de `tests/Pest.php` (`loginAs` e os demais) passam a assumir a empresa `principal`.
- **Covers**: RF-59, RF-61, RNF-04, RNF-06
- **Tests**: `tests/Tenancy/TestTenantsGuardTest.php` — a guarda recusa com `APP_ENV` diferente de `testing`; recusa com banco central diferente de `testing`; recusa com prefixo diferente da constante; nos três casos nenhuma instrução `DROP` é emitida (conferido por espião na função que apaga); a seleção de bancos a apagar devolve só nomes que começam por `teste_empresa_`, mesmo quando existem bancos com o prefixo `empresa_`; uma sobra com o prefixo de teste não impede o arranjo.
- **Risk**: High — é o único código do repositório que apaga bancos em laço; um erro na guarda atingiria os bancos locais do dono. A constante do prefixo fica no código de teste, nunca lida de configuração, e a guarda exige as três condições.
- **Dependencies**: T07

### T09 — Adaptar a suíte de hoje para rodar dentro da empresa de teste
- **Files**: `tests/Feature/**` (os arquivos que falharem), `tests/Feature/Config/S3DiskTest.php`, `tests/Feature/Database/ConsolidatedSchemaTest.php`, `.spec/features/fase-1-empresas/ENTREGA.md`
- **Change**: rodar a suíte e corrigir o que falhar por causa do novo arranjo, mexendo no preparo dos testes e não no que eles afirmam. Toda afirmação alterada ou teste removido vai para a seção "Testes alterados ou removidos" de `ENTREGA.md`, com o comportamento que deixou de existir; nenhum teste é apagado só para a suíte passar (RF-59). Código de aplicação só muda aqui se um teste revelar dependência real do banco único.
- **Covers**: RF-59, UI-02, RF-46 (os testes da API seguem verdes sem mudar afirmações), RF-37
- **Tests**: a suíte inteira verde dentro da empresa `principal`; a contagem de testes não é menor que a da linha de base menos os itens listados em `ENTREGA.md`.
- **Risk**: High — 196 arquivos de teste; o volume de ajustes só se conhece ao rodar.
- **Dependencies**: T08

### T10 — Arranjo de duas empresas e isolamento dos dados
- **Files**: `tests/Support/TwoTenants.php` (novo, trait), `tests/Support/TestTenants.php`, `tests/Pest.php`, `tests/Tenancy/DataIsolationTest.php` (novo)
- **Change**: `TestTenants` passa a criar, sob demanda e uma vez por rodada, as empresas `a` e `b` (bancos `teste_empresa_a` e `teste_empresa_b`). O trait `TwoTenants`, ligado a `tests/Tenancy` em `tests/Pest.php`, entrega `$this->a` e `$this->b`, não abre transação na conexão central (os testes dessa pasta podem criar banco) e, ao fim de cada teste, encerra a empresa e esvazia as tabelas de negócio das duas e as linhas centrais que o teste criou — sempre dentro de bancos com o prefixo de teste. Helpers: `inTenant($tenant, Closure)` e `tenantUrl($tenant, string $path)`.
- **Covers**: RF-02, RF-60 (pontos 1 a 5), RF-63, RNF-02
- **Tests**: `tests/Tenancy/DataIsolationTest.php` — contato, conversa, mensagem, usuário e papel gravados em `a` contam 1 em `a`, 0 em `b`, e a tabela correspondente não existe no banco central; `a` e `b` respondem nomes de banco diferentes entre si e do central; papéis e permissões instalados em `a` não existem em `b`.
- **Risk**: Medium — a limpeza entre testes precisa cobrir as duas empresas sem custo alto.
- **Dependencies**: T09

### T11 — Identificação da empresa pelo host e guarda das rotas de empresa
- **Files**: `app/Http/Middleware/IdentifyTenantByHost.php` (novo), `app/Http/Middleware/EnsureTenant.php` (novo), `bootstrap/app.php`, `app/Providers/Filament/AdminPanelProvider.php`, `app/Providers/TenancyServiceProvider.php`
- **Change**: `IdentifyTenantByHost` entra como primeiro middleware global: host igual a um domínio central segue sem empresa; host de uma empresa pronta inicia a empresa; qualquer outro host (subdomínio desconhecido ou de empresa com `ready_at` nulo) responde 404 em qualquer caminho, antes de sessão e de roteamento. `EnsureTenant` (apelido `tenant`) responde 404 quando não há empresa iniciada; entra no começo dos grupos `web` e `api` (antes de `StartSession`, porque o banco central não tem tabela `sessions`) e como primeiro middleware do painel com `isPersistent: true`, para que as atualizações do Livewire sigam a empresa (achado do ensaio). Como a rota de atualização do Livewire e a de autorização do tempo real usam o grupo `web`, as duas ficam guardadas. `redirectGuestsTo` continua apontando para o login do painel, agora no host da empresa. A rota de saúde `/up` continua respondendo no domínio central.
- **Covers**: RF-09, RF-12, RF-13, CT-01
- **Tests**: cobertos por T14 (`tests/Tenancy/HostRoutingTest.php`).
- **Risk**: High — passa a decidir todo acesso; ordem errada dos middlewares produz erro 500 no domínio central (consulta à tabela `sessions` inexistente).
- **Dependencies**: T10

### T12 — Endereço da empresa nos links e suíte no host da empresa
- **Files**: `app/Providers/TenancyServiceProvider.php`, `app/Support/TenantUrl.php`, `tests/Support/InTestTenant.php`, `tests/Support/TwoTenants.php`, `tests/Feature/Support/TenantUrlTest.php`
- **Change**: ao iniciar uma empresa fora de uma requisição HTTP (worker, agenda, comando, suíte), o provider força a raiz do gerador de URL para `TenantUrl::base()`; ao encerrar, devolve a raiz original. Dentro de requisição a raiz já é o host pedido. Com isso as chamadas relativas da suíte (`$this->get('/admin')`) passam a sair no host da empresa `principal` e atravessam `IdentifyTenantByHost`.
- **Covers**: RF-67, RF-10 (login no host da empresa)
- **Tests**: `tests/Feature/Support/TenantUrlTest.php` — dentro da empresa, `url('/x')` e a URL de uma página do painel começam pela base da empresa, com o esquema e a porta de `APP_URL`; depois de encerrar a empresa a raiz volta à de `APP_URL`.
- **Risk**: Medium — afeta toda URL gerada na suíte; testes com URL absoluta escrita à mão precisam do helper.
- **Dependencies**: T11

### T13 — Página do domínio central e `/` por host
- **Files**: `routes/web.php`, `bootstrap/app.php`, `resources/views/central.blade.php` (novo), `tests/Feature/Http/HomeRouteTest.php`
- **Change**: a rota `/` sai do grupo `web` (o domínio central não tem sessão) e decide pelo contexto: com empresa iniciada, redireciona para `/admin` no mesmo host, como hoje; no domínio central, responde 200 com `central.blade.php`, uma página simples que mostra `config('app.name')`, sem link para painel, login ou cadastro e sem formulário. Texto em português.
- **Covers**: RF-10, RF-11, UI-01, UI-03, RF-07
- **Tests**: `tests/Feature/Http/HomeRouteTest.php` (existente, segue valendo no host da empresa) e casos novos em `tests/Tenancy/HostRoutingTest.php` (T14): `GET /` no domínio central responde 200 com o valor de `config('app.name')`, sem `<form` e sem as palavras "tenant" e "inquilino".
- **Risk**: Low — uma rota e uma view estática.
- **Dependencies**: T12

### T14 — Testes de endereço por superfície
- **Files**: `tests/Tenancy/HostRoutingTest.php` (novo)
- **Change**: escrever os testes de host com as empresas `a` e `b`, usando só `tenantUrl()` e a configuração (nenhum domínio escrito à mão).
- **Covers**: RF-08, RF-09, RF-10, RF-11, RF-12, RF-13, CT-01
- **Tests**: `tests/Tenancy/HostRoutingTest.php` — (a) painel e login respondem em `a` e em `b` e cada um mostra só o dado da própria empresa; (b) `media.show`, `media.preview`, `quick-messages.image` e `marketing.export-emails` leem só da empresa do host; (c) uma atualização do Livewire no host de `a` responde com dados de `a`; (d) `GET /` no host de `a` redireciona para `/admin` no mesmo host e `GET /media/1` sem sessão vai para o login no host de `a`; (e) no domínio central, `/admin` e `/admin/login` respondem 404, `GET /media/1`, `GET /api/integrations/conversations/1` e a autorização do tempo real respondem 404, e `/up` responde 200; (f) num subdomínio inexistente e no de uma empresa com `ready_at` nulo, `/`, `/admin`, `/admin/login` e `/api/integrations/conversations/1` respondem 404; (g) trocar `tenancy.product_domain` muda os hosts aceitos.
- **Risk**: Medium — o teste da atualização do Livewire depende do formato do snapshot (o ensaio mostra um caminho que funcionou).
- **Dependencies**: T13

### T15 — Sessão e login por empresa
- **Files**: `app/Http/Middleware/BindSessionToTenant.php` (novo), `app/Providers/Filament/AdminPanelProvider.php`, `bootstrap/app.php`, `.env.example`, `tests/Tenancy/SessionIsolationTest.php` (novo)
- **Change**: a sessão em banco já nasce no banco da empresa (a tabela `sessions` foi para a pasta de empresa em T07). `BindSessionToTenant`, logo depois de `StartSession` no painel e no grupo `web`, grava na sessão o identificador da empresa e, quando a sessão traz o de outra empresa, encerra o login e invalida a sessão, o que leva ao login da empresa do host. `SESSION_DOMAIN` continua vazio no `.env.example` e no padrão de `config/session.php`: o cookie vale só para o host. Nenhuma mudança em policies nem no `Gate::before`.
- **Covers**: RF-14, RF-15, RF-16, RF-63
- **Tests**: `tests/Tenancy/SessionIsolationTest.php` — `pessoa@example.com` só em `a` entra pelo host de `a` e é recusada no de `b` com a mensagem de credenciais inválidas de hoje; a resposta do login em `a` grava o cookie de sessão sem atributo `Domain`; com usuário de id 1 e e-mail `admin@example.com` nas duas, a sessão criada em `a` e apresentada em `/admin/atendimento` no host de `b` redireciona para o login de `b` e não mostra dado de nenhuma das duas; o Super Admin de `a` não abre nada em `b`.
- **Risk**: Medium — área de autenticação; um engano derruba o login de todos.
- **Dependencies**: T14

### T16 — Chamada ao n8n com o segredo da plataforma e o endereço da empresa
- **Files**: `config/services.php`, `app/Providers/AppServiceProvider.php`, `app/Services/N8n/HttpN8nClient.php`, `app/Services/N8n/UnconfiguredN8nClient.php`, `.env.example`, `phpunit.xml`, `tests/Feature/Services/N8nClientTest.php`, `tests/Tenancy/N8nCallTest.php` (novo)
- **Change**: entra `services.n8n.platform_secret` (`N8N_PLATFORM_SECRET`, sem valor no `.env.example`, vazio forçado no `phpunit.xml`). O `AppServiceProvider` liga `UnconfiguredN8nClient` quando a URL **ou** o segredo da plataforma está vazio (RF-66). `HttpN8nClient` manda o cabeçalho `X-Platform-Secret` com o segredo da plataforma e o corpo com `conversation_id`, `message_id` e `company_url` (`TenantUrl::base()` lida na hora da chamada). A interface `N8nClient` e o `FakeN8nClient` não mudam de assinatura; nenhuma Action muda. `services.n8n.secret` continua existindo nesta fase só para o middleware da API (sai em T19). Contrato: `.spec/features/fase-1-empresas/openapi.yaml`.
- **Covers**: RF-47, RF-48, RF-66, RF-51, RF-67, CT-03, RF-62
- **Tests**: `tests/Feature/Services/N8nClientTest.php` — com URL preenchida e segredo da plataforma vazio, `isConfigured()` é falso e nenhuma requisição sai; com os dois, a requisição leva `X-Platform-Secret` e os três campos. `tests/Tenancy/N8nCallTest.php` — a chamada feita em `a` e a feita em `b` levam o mesmo segredo da plataforma, cada uma a base da URL da própria empresa, e nenhum segredo de API de empresa aparece em cabeçalho ou corpo; fora de requisição (dentro de `inTenant`) o endereço é a base de `a`. Os testes existentes do Simulador e de `RequestAiReply` seguem verdes sem mudar o que afirmam sobre a tela.
- **Risk**: Medium — integração externa; nada é enviado de verdade (`Http::fake`).
- **Dependencies**: T15

### T17 — Documentos do contrato com o n8n
- **Files**: `docs/api-n8n.md`, `docs/ia/workflow.md`, `docs/ia/workflow.json`, `tests/Feature/Docs/AiWorkflowJsonTest.php`
- **Change**: os três documentos passam a descrever: dois segredos distintos (o da plataforma, em `X-Platform-Secret`, na chamada do sistema ao n8n; o da empresa, em `X-Integration-Secret`, nas chamadas do n8n à API); o campo `company_url`; a API chamada no subdomínio da empresa. No `workflow.json`: o nó "Webhook Simulação" passa a usar uma credencial de cabeçalho para `X-Platform-Secret`; o nó que chama `/api/integrations/whatsapp/inbound` monta a URL só com `Configuração.app_url`; os demais nós que chamam `/api/integrations/*` montam a URL com o endereço recebido no corpo quando ele existe e com `Configuração.app_url` quando não existe. `docs/ia/workflow.md` descreve essa regra, o `app_url` como o subdomínio da única empresa com WhatsApp até a fase 2, a limitação do fuso (`America/Sao_Paulo` até a fase 3, sem mudar o fuso do `workflow.json`) e a limitação do RF-51. O prompt do nó continua idêntico a `docs/ia/prompt.md`. Só documentos no repositório: nada é lido, publicado nem alterado no n8n; as credenciais e a publicação são passos do dono.
- **Covers**: RF-49, RF-50, CT-03
- **Tests**: `tests/Feature/Docs/AiWorkflowJsonTest.php` — casos novos: o nó de `whatsapp/inbound` usa só `Configuração.app_url`; todo outro nó com `/api/integrations/` na URL referencia o endereço do corpo com queda para `Configuração.app_url`; `America/Sao_Paulo` aparece nos mesmos lugares de antes; `docs/ia/workflow.md` e `docs/api-n8n.md` contêm `X-Platform-Secret` e `company_url` e não afirmam que o segredo enviado ao n8n é o da API. O teste do prompt idêntico segue verde.
- **Risk**: Medium — o `workflow.json` tem 1.723 linhas e cerca de dez nós HTTP; um nó esquecido passa despercebido sem o teste por varredura.
- **Dependencies**: T16

### T18 — Configurações da empresa no banco dela
- **Files**: `database/migrations/tenant/2026_12_19_101700_create_settings_table.php` (novo), `app/Models/Setting.php` (novo), `app/Support/TenantSettings.php` (novo), `tests/Feature/Support/TenantSettingsTest.php` (novo), `tests/Tenancy/SettingsIsolationTest.php` (novo), `tests/Feature/Database/ConsolidatedSchemaTest.php`
- **Change**: tabela `settings` (`key` única, `value` texto, datas) no banco da empresa, antes da migration de conteúdo inicial. `Setting` é model estrito com `#[Fillable]` e `@property`. `TenantSettings` (em `app/Support`) lê e grava: `integrationSecret(): ?string` e `setIntegrationSecret()` — valor cifrado em repouso com a chave da aplicação; `displayTimezone(): string` com padrão `America/Sao_Paulo` e `setDisplayTimezone()`. O segredo nunca vai para cache entre requisições nem para log.
- **Covers**: RF-38, RNF-03, RF-02
- **Tests**: `tests/Feature/Support/TenantSettingsTest.php` — o valor bruto da linha `integration_secret` é diferente do texto do segredo e volta ao texto pela aplicação; sem fuso gravado vale `America/Sao_Paulo`. `tests/Tenancy/SettingsIsolationTest.php` — uma configuração gravada em `a` não existe em `b`.
- **Risk**: Low — tabela e helper novos, ainda sem consumidor.
- **Dependencies**: T17

### T19 — Segredo da API por empresa
- **Files**: `app/Http/Middleware/EnsureIntegrationSecret.php`, `config/services.php`, `.env.example`, `phpunit.xml`, `tests/Pest.php`, `tests/Feature/Api/Integrations/*.php` (preparo), `tests/Feature/Api/Integrations/SecretTest.php`
- **Change**: o middleware `integration.secret` passa a ler o segredo de `TenantSettings::integrationSecret()`: sem segredo responde 404; segredo ausente, errado ou de outra empresa responde 401 com a mensagem de hoje. Saem `services.n8n.secret` e `N8N_INTEGRATION_SECRET` de `config/services.php`, `.env.example` e `phpunit.xml`. Em `tests/Pest.php`, um helper grava o segredo da empresa de teste e `integrationHeaders()` continua igual; os testes da API trocam só a linha de preparo (`config([... secret ...])`) pelo helper, sem mudar afirmações.
- **Covers**: RF-39, RF-40, RF-42 (parte do segredo), RF-46
- **Tests**: `tests/Feature/Api/Integrations/SecretTest.php` — sem segredo gravado as seis rotas respondem 404; com segredo, o cabeçalho certo passa e o errado responde 401; definir uma variável de ambiente com outro valor não altera o resultado. Os demais testes de `tests/Feature/Api/Integrations/` seguem verdes sem mudança nas afirmações sobre corpo e código.
- **Risk**: High — autenticação da API; 12 arquivos de teste mudam o preparo.
- **Dependencies**: T18

### T20 — API `integrations/*` com duas empresas
- **Files**: `tests/Tenancy/IntegrationsApiIsolationTest.php` (novo)
- **Change**: testes de duas empresas para a API; nenhuma mudança de código de aplicação esperada (os controllers continuam delegando às Actions).
- **Covers**: RF-09, RF-43, RF-44, RF-45, RF-40, RF-60 (ponto 11), CT-02, RNF-02
- **Tests**: `tests/Tenancy/IntegrationsApiIsolationTest.php` — `POST /api/integrations/whatsapp/inbound` no host de `a` com o segredo de `a` cria contato, conversa e mensagem só em `a`; o segredo de `a` no host de `b` responde 401 em cada uma das seis rotas e não grava nada em nenhum banco; um id de conversa que só existe em `a`, chamado em `b` com o segredo de `b`, responde 404 com `{"message":"Recurso não encontrado"}` nas quatro rotas de conversa; um id que existe nas duas devolve em `b` só os dados de `b`; com o segredo de `a` removido as seis rotas respondem 404 em `a` e seguem respondendo em `b`.
- **Risk**: Low — só testes.
- **Dependencies**: T19

### T21 — Fuso de exibição por empresa
- **Files**: `app/Support/LocalTime.php`, `app/Providers/AppServiceProvider.php`, `app/Providers/TenancyServiceProvider.php`, `app/Console/Commands/CloseSilentAiConversations.php`, `app/Http/Resources/Integrations/ConversationStateResource.php`, `config/app.php`, `config/services.php`, `routes/console.php`, `.env.example`, `tests/Pest.php`, `tests/Feature/Support/LocalTimeTest.php`, `tests/Feature/LocalTimeDisplayTest.php`, `tests/Feature/Console/ScheduleTest.php`, `tests/Feature/Console/HarvestContactEmailsTest.php`, `tests/Feature/Models/ConversationAiClosureTest.php`, `tests/Tenancy/TimezoneIsolationTest.php` (novo)
- **Change**: `LocalTime::timezone()` passa a devolver `TenantSettings::displayTimezone()` dentro de uma empresa e `America/Sao_Paulo` fora dela. O fuso do Filament deixa de ser fixado no `boot` do `AppServiceProvider` e passa a ser definido quando a empresa é iniciada (e devolvido ao padrão ao encerrar). `ai:close-silent` e `ConversationStateResource` leem `LocalTime::timezone()`. Saem `app.display_timezone`, `services.ai.timezone` e `APP_DISPLAY_TIMEZONE` (do `config/` e do `.env.example`). Em `routes/console.php` a linha das 03:00 passa provisoriamente a `LocalTime::timezone()` (a agenda por empresa vem em T28 e T29). Os testes que trocavam `config('app.display_timezone')` passam a gravar o fuso da empresa de teste por um helper de `tests/Pest.php`. `app.timezone` (UTC) não muda.
- **Covers**: RF-41, RF-42 (parte do fuso)
- **Tests**: `tests/Tenancy/TimezoneIsolationTest.php` — com `a` em `America/Sao_Paulo` e `b` em `America/Manaus`, o mesmo instante UTC é mostrado com horas diferentes no painel de `a` e no de `b`; o campo `now` do estado da conversa na API traz o deslocamento de cada empresa; empresa sem fuso gravado usa `America/Sao_Paulo`. `LocalTimeTest` e `LocalTimeDisplayTest` seguem verdes com o preparo novo.
- **Risk**: Medium — o fuso é lido em muitas telas; o valor não pode ficar preso de uma empresa para a outra no mesmo processo.
- **Dependencies**: T20

### T22 — Raiz de arquivos por empresa e temporários de upload
- **Files**: `config/tenancy.php`, `app/Providers/AppServiceProvider.php` ou `config/livewire.php` (se for preciso publicar), `tests/Feature/Config/S3DiskTest.php`, `tests/Tenancy/FilesIsolationTest.php` (novo)
- **Change**: ligar o bootstrapper de arquivos do pacote para os discos `s3` e `local`, com a raiz da empresa **abaixo** da raiz do produto (`Str::slug(config('app.name'))` mais um sufixo com o identificador da empresa) e sem trocar o `storage_path()` da aplicação. A rota de upload temporário e a de prévia do Livewire passam pela empresa do host (o middleware global já a inicia; conferir a guarda `tenant` nelas), de modo que o temporário caia no disco já com a raiz da empresa. `config/filesystems.php` não muda: a raiz do produto continua derivada do nome do produto e nenhum caminho é escrito à mão.
- **Covers**: RF-28, RF-30
- **Tests**: `tests/Tenancy/FilesIsolationTest.php` — a raiz efetiva do `s3` em `a` e em `b` são diferentes, as duas começam pela raiz do produto e, fora de qualquer empresa, a raiz volta a ser a do produto; um upload temporário feito no host de `a` fica num local que a listagem de temporários dentro de `b` não devolve. `tests/Feature/Config/S3DiskTest.php` — a afirmação da raiz passa a valer fora da empresa e ganha o caso "dentro da empresa começa pela raiz do produto" (mudança anotada em `ENTREGA.md`).
- **Risk**: Medium — comportamento interno do bootstrapper do pacote só foi conferido no ensaio para o `s3`.
- **Dependencies**: T21

### T23 — Caminho forjado não alcança arquivo de outra empresa
- **Files**: `tests/Tenancy/FilesIsolationTest.php`, e, só se um teste falhar, `app/Http/Controllers/MediaController.php`, `app/Http/Controllers/MediaPreviewController.php`, `app/Http/Controllers/QuickMessageImageController.php`
- **Change**: provar com duas empresas que id, caminho com `..` e caminho com a raiz da outra empresa não leem, não listam e não apagam arquivo alheio. Se algum caso passar pela raiz, corrigir no ponto que serve ou apaga o arquivo, mantendo a conferência de pasta já existente (como `QuickMessage::isImagePath`).
- **Covers**: RF-29, RF-09 (rotas de arquivo), RF-60 (ponto 6), RNF-02
- **Tests**: `tests/Tenancy/FilesIsolationTest.php` — com um arquivo gravado em `a`, `media.show`, `media.preview` e `quick-messages.image` chamadas em `b` com o id ou o caminho correspondente respondem 404; a listagem do disco dentro de `b` não contém o arquivo; apagar por caminho forjado dentro de `b` (com `..` e com a raiz de `a`) deixa o arquivo de `a` existente.
- **Risk**: Medium — segurança de arquivos; usa disco falso por empresa.
- **Dependencies**: T22

### T24 — Cache por empresa e cache de permissões
- **Files**: `config/tenancy.php`, `app/Providers/TenancyServiceProvider.php`, `tests/Tenancy/CacheIsolationTest.php` (novo)
- **Change**: ligar o bootstrapper de cache do pacote (cache com etiqueta por empresa; exige Redis, já em uso desde T02). Ao iniciar e ao encerrar a empresa, trocar a chave de cache do `PermissionRegistrar` (uma por empresa) e limpar a coleção em memória, como no ensaio. Se os testes mostrarem vazamento que a etiqueta não cobre, trocar por um bootstrapper próprio que muda o prefixo do cache por empresa; a decisão fica registrada em `ENTREGA.md`.
- **Covers**: RF-32 (critérios 1 e 2), RF-60 (ponto 9), RNF-02
- **Tests**: `tests/Tenancy/CacheIsolationTest.php` — uma chave gravada em `a` não existe em `b` nem fora de empresa; com um papel de mesmo nome e permissões diferentes em `a` e em `b`, a checagem em `b`, logo depois de aquecer o cache em `a`, devolve o resultado de `b`.
- **Risk**: High — o ensaio deixou esse bootstrapper desligado: é a parte não provada do pacote.
- **Dependencies**: T23

### T25 — Avisos com intervalo e limitador da API por empresa
- **Files**: `app/Providers/AppServiceProvider.php`, `app/Services/Ai/AiFallbackAlerter.php`, `app/Support/RefusedWhatsappNumberAlerter.php`, `tests/Tenancy/CacheIsolationTest.php`
- **Change**: o limitador `integrations` inclui o identificador da empresa na chave e mantém 300 por minuto por IP (o limitador não passa pelo cache com etiqueta). Conferir por teste que `Cache::add` dos dois avisos fica por empresa; se não ficar, incluir o identificador da empresa na chave.
- **Covers**: RF-32 (critério 3), RF-33, CT-02 (429 por empresa)
- **Tests**: `tests/Tenancy/CacheIsolationTest.php` — um aviso com intervalo já disparado em `a` (`AiFallbackAlerter` e `RefusedWhatsappNumberAlerter`) não impede o mesmo aviso em `b` dentro do intervalo; depois de o IP X receber 429 no host de `a`, a próxima requisição do mesmo IP no host de `b` não responde 429.
- **Risk**: Medium — o teste do limitador faz 301 requisições; manter o preparo leve.
- **Dependencies**: T24

### T26 — Canal de tempo real por empresa
- **Files**: `app/Support/TenantChannel.php` (novo), `app/Events/ConversationChanged.php`, `app/Events/StagesChanged.php`, `app/Events/MessageReceived.php`, `app/Events/ConversationHandedOff.php`, `app/Events/ConversationClosedByAi.php`, `routes/channels.php`, `app/Broadcasting/AtendimentoChannel.php`, `resources/views/filament/pages/atendimento.blade.php`, `resources/views/livewire/realtime-alerts.blade.php`, `tests/Feature/Broadcasting/AtendimentoChannelTest.php`, `tests/Feature/Filament/AtendimentoPageTest.php`, `tests/Tenancy/RealtimeIsolationTest.php` (novo)
- **Change**: `TenantChannel::name()` devolve `atendimento.{id da empresa}` e lança exceção fora de uma empresa (nenhum evento sai num canal sem empresa). Os cinco eventos usam o helper em `broadcastOn()`; nomes de evento e corpos não mudam; `App\Support\Realtime` e os observers não mudam. `routes/channels.php` registra `atendimento.{tenant}` e `AtendimentoChannel::join` autoriza só quando o parâmetro é a empresa iniciada e o usuário pode abrir o painel. As duas views escutam o canal vindo do helper. Rodar `npm run build`. Contrato: `.spec/features/fase-1-empresas/asyncapi.yaml`.
- **Covers**: RF-34, RF-35, RF-36, RF-37, RF-09 (autorização do tempo real), RF-60 (ponto 10), CT-04, UI-02
- **Tests**: `tests/Tenancy/RealtimeIsolationTest.php` — cada um dos cinco eventos, disparado em `a`, sai no canal de `a`, diferente do de `b`; usuário de `a` no host de `a` é autorizado no canal de `a` e recebe 403 no de `b`; a sessão de `a` apresentada no host de `b` não é autorizada em nenhum canal; o HTML das duas telas no host de `a` traz o canal de `a`, no de `b` o de `b`, e nenhuma traz `Echo.private('atendimento')`. `AtendimentoChannelTest` e `AtendimentoPageTest:207` trocam o canal único pelo da empresa (mudança anotada em `ENTREGA.md`: o canal único deixou de existir). Os testes de "um evento por transação, depois do commit" e "falha do Reverb não quebra" seguem verdes sem mudança.
- **Risk**: Medium — toca os cinco eventos e duas views; o tempo real não foi coberto pelo ensaio.
- **Dependencies**: T25

### T27 — Filas por empresa com um worker só
- **Files**: `config/tenancy.php`, `config/queue.php`, `tests/Support/RecordTenantJob.php` (novo, job só de teste), `tests/Tenancy/QueueIsolationTest.php` (novo)
- **Change**: ligar o bootstrapper de fila do pacote: o job despachado dentro de uma empresa carrega o identificador dela e o worker inicia essa empresa antes de rodar e a encerra depois. Vale para `DeliverWhatsappMessage`, `ProcessInboundMedia`, os três e-mails em fila e os avisos em fila, sem mudar as Actions que os despacham. Conferir que o despacho depois do commit acontece ainda dentro da empresa (despachar em bloco, não em arrow function, como anotado no ensaio). Nenhum job de aplicação novo.
- **Covers**: RF-22, RF-23, RF-24, RF-60 (ponto 7), RNF-07
- **Tests**: `tests/Tenancy/QueueIsolationTest.php` (com `queue.default` = `database` só nesses testes) — um job despachado em `a` e outro em `b` são executados pelo mesmo `queue:work`; o de `a` grava 1 registro em `a`, 0 em `b` e 0 no central; job de `a` seguido de job de `b` no mesmo processo grava cada um na própria empresa; um job despachado em `a` que lê o fuso de exibição lê o de `a` quando `a` e `b` têm fusos diferentes; `AiReplyFailedMail` posto em fila em `a` fica na tabela `jobs` do banco central e não existe tabela `jobs` em banco de empresa.
- **Risk**: Medium — o ensaio provou um job simples; e-mails e avisos em fila não foram provados.
- **Dependencies**: T26

### T28 — Agenda por empresa
- **Files**: `app/Console/Commands/RunForEachTenant.php` (novo), `routes/console.php`, `tests/Feature/Console/ScheduleTest.php`, `tests/Tenancy/ScheduleIsolationTest.php` (novo)
- **Change**: comando `tenants:each {comando}` que percorre as empresas prontas, entra em cada uma, roda o comando dado e, se ele lançar exceção ou falhar numa empresa, grava 1 linha de erro no log com o subdomínio dela e segue para as outras. `routes/console.php` agenda `tenants:each ai:close-silent` e `tenants:each ai:abandon-simulations` de hora em hora e `tenants:each ai:watch-replies` a cada minuto sem sobreposição. Os quatro comandos de negócio não mudam.
- **Covers**: RF-25, RF-26, RF-60 (ponto 8), RNF-07
- **Tests**: `tests/Tenancy/ScheduleIsolationTest.php` — com `a` e `b` tendo cada uma uma conversa que `ai:close-silent` deve fechar, uma rodada trata a de `a` em `a` e a de `b` em `b`; uma conversa que só existe em `a` não é tocada pela execução de `b`; com a execução em `a` lançando exceção, a de `b` conclui e existe 1 linha de log de erro com o subdomínio de `a`; empresa com `ready_at` nulo é pulada. `tests/Feature/Console/ScheduleTest.php` — as frequências continuam as de hoje, agora nas entradas `tenants:each ...` (mudança anotada em `ENTREGA.md`: a agenda única deixou de existir).
- **Risk**: Medium — a agenda roda sem ninguém olhando; a falha de uma empresa não pode parar as outras.
- **Dependencies**: T27

### T29 — Colheita às 03:00 do fuso de cada empresa e links no host da empresa
- **Files**: `app/Console/Commands/RunForEachTenant.php`, `routes/console.php`, `tests/Feature/Console/ScheduleTest.php`, `tests/Tenancy/ScheduleIsolationTest.php`, `tests/Tenancy/TenantLinksTest.php` (novo)
- **Change**: `tenants:each` ganha a opção `--local-time=HH:MM`: roda o comando só nas empresas em que a hora local (fuso da empresa) está no intervalo de 15 minutos que começa nesse horário. `routes/console.php` agenda `tenants:each "contacts:harvest-emails --open" --local-time=03:00` a cada 15 minutos, sem sobreposição (todo fuso tem deslocamento múltiplo de 15 minutos, então cada empresa é atendida uma vez por dia, às 03:00 dela). O link "abrir no Chat" do e-mail e do log de `ai:watch-replies` já sai no host da empresa pela raiz de URL de T12; esta tarefa prova.
- **Covers**: RF-27, RF-67, RF-25
- **Tests**: `tests/Tenancy/ScheduleIsolationTest.php` — com `a` em `America/Sao_Paulo` e `b` em `America/Manaus`, viajando no tempo, a colheita de `a` é devida às 03:00 de São Paulo e a de `b` às 03:00 de Manaus, em instantes UTC diferentes, e nenhuma roda duas vezes no mesmo dia local. `tests/Tenancy/TenantLinksTest.php` — com `a` e `b` tendo cada uma uma conversa que `ai:watch-replies` marca, numa rodada o link do e-mail de `a` começa pela base de `a` e o de `b` pela de `b`, nenhum aponta para o domínio central, e com `APP_URL` em `http` e porta 8000 os links trazem `http` e `:8000`.
- **Risk**: Medium — troca "uma entrada diária com fuso" por "passo de 15 minutos"; ver Open Questions.
- **Dependencies**: T28

### T30 — Action que cria uma empresa, com desfazer
- **Files**: `app/Actions/Tenants/CreateTenant.php` (novo), `app/Actions/Tenants/TenantCreationFailed.php` (novo, exceção), `app/Support/CreatedTenant.php` (novo, resultado), `tests/Tenancy/CreateTenantTest.php` (novo)
- **Change**: `CreateTenant::handle(nome, subdomínio, nome da pessoa, e-mail)` orquestra, em passos nomeados: validar (formato e reservados por `Subdomain`, e-mail, subdomínio já usado por empresa pronta); recusar se o banco que usaria já existe sem empresa correspondente, dizendo o nome do banco; se o subdomínio é de uma empresa não pronta, terminar a limpeza do que sobrou dela; criar o registro (com `ready_at` nulo) e o domínio; criar o banco; aplicar as migrations de empresa; instalar `InitialContent::install()`; gravar as configurações iniciais (segredo gerado, fuso `America/Sao_Paulo`); criar a primeira pessoa com senha gerada e o papel Super Admin; marcar `ready_at`. Se um passo falha, desfaz o que a própria execução criou (registro, domínio e banco) e lança `TenantCreationFailed` com o passo e o estado final `desfeita`; se o desfazer também falha, a empresa fica com `ready_at` nulo e o estado é `não pronta`. Só apaga banco que a própria execução criou ou que pertence a uma empresa não pronta. O resultado traz endereço, e-mail, senha e segredo em texto, uma única vez; nada disso vai para log. A autorização dentro da empresa continua nas policies; o papel é atribuído por `UserRole::SuperAdmin`, como o `DemoSeeder` já faz.
- **Covers**: RF-17, RF-18, RF-20, RF-21, RF-05, RF-06, RF-13 (empresa não pronta), RNF-03
- **Tests**: `tests/Tenancy/CreateTenantTest.php` — sucesso: o banco tem as etapas, motivos, permissões e papéis do `InitialContent` e exatamente 1 usuário, Super Admin; a senha existe só como hash e o segredo só cifrado. Falha forçada em cada passo (criar banco, migrations, modelo padrão, configurações, primeira pessoa): não sobra registro, domínio nem banco, o subdomínio responde 404 e o estado é `desfeita`. Falha do desfazer: `ready_at` nulo, subdomínio responde 404, login impossível, estado `não pronta`. Nova execução com o subdomínio de uma empresa não pronta termina com uma empresa pronta, 1 usuário e nenhum dado da tentativa anterior. Banco pré-existente de mesmo nome sem empresa: recusa com o nome do banco, banco intacto, nenhum registro. Todos os bancos criados aqui têm o prefixo de teste e são apagados ao fim de cada teste pelo arranjo de T10.
- **Risk**: High — é o único código de aplicação que emite `DROP DATABASE`; a regra "só o que eu mesmo criei" precisa ser provada caso a caso.
- **Dependencies**: T29

### T31 — Comando `tenants:create`
- **Files**: `app/Console/Commands/CreateTenantCommand.php` (novo), `tests/Tenancy/CreateTenantCommandTest.php` (novo)
- **Change**: comando artisan `tenants:create {name} {subdomain} {admin_name} {admin_email}`, casca fina sobre `CreateTenant`. No sucesso (código 0) mostra o endereço da empresa, o e-mail, a senha gerada e o segredo da API. Na recusa (código diferente de 0) nomeia o campo recusado ou o banco pré-existente; na falha, o passo e o estado final (`desfeita` ou `não pronta`). Toda saída em português, com a palavra "empresa".
- **Covers**: RF-17, RF-18, RF-19, RF-20, RF-21, RF-07, UI-03, CT-05
- **Tests**: `tests/Tenancy/CreateTenantCommandTest.php` — sucesso com código 0 e saída contendo endereço, e-mail, senha e segredo; subdomínio inválido, reservado (os seis) ou já usado e e-mail inválido terminam com código diferente de 0, nomeiam o campo e não criam registro nem banco; a primeira pessoa, autenticada no host da empresa recém-criada, recebe 200 em `/admin/atendimento`, no Chat e em Marketing → Público; nenhuma saída contém "tenant" nem "inquilino"; a senha e o segredo não aparecem em nenhuma linha de log.
- **Risk**: Medium — saída com segredos; o teste precisa garantir que não vão para o log.
- **Dependencies**: T30

### T32 — Comando `tenants:settings`
- **Files**: `app/Actions/Tenants/RotateIntegrationSecret.php` (novo), `app/Actions/Tenants/SetDisplayTimezone.php` (novo), `app/Console/Commands/TenantSettingsCommand.php` (novo), `tests/Tenancy/TenantSettingsCommandTest.php` (novo)
- **Change**: `tenants:settings {subdomain} {--new-secret} {--timezone=}`. `RotateIntegrationSecret::handle()` gera o segredo, grava cifrado e devolve o texto uma vez; o antigo deixa de valer na hora. `SetDisplayTimezone::handle(string)` aceita só identificador IANA existente. O comando entra na empresa pelo subdomínio, roda uma ou as duas operações e mostra o segredo novo e a confirmação do fuso; fuso ou empresa inexistente terminam com código diferente de 0 sem mudar nada. Saída em português, com "empresa".
- **Covers**: RF-52, RF-53, RF-54, RF-07, UI-03, CT-06, RNF-03
- **Tests**: `tests/Tenancy/TenantSettingsCommandTest.php` — depois de `--new-secret`, a requisição com o segredo antigo responde 401 e com o novo passa, e o segredo novo aparece só na saída; depois de `--timezone=America/Manaus` em `a`, `LocalTime` dentro de `a` usa Manaus e dentro de `b` continua com o de `b`; `--timezone=Marte/Olympus` termina com código diferente de 0 e o fuso fica como estava; subdomínio inexistente termina com código diferente de 0 e nenhuma configuração muda; nenhuma saída contém "tenant".
- **Risk**: Low — reusa `TenantSettings`.
- **Dependencies**: T31

### T33 — `tenants:migrate` segue adiante quando uma empresa falha
- **Files**: `app/Console/Commands/MigrateTenants.php` (novo, estende o comando do pacote), `app/Providers/TenancyServiceProvider.php`, `tests/Tenancy/MigrateTenantsTest.php` (novo)
- **Change**: o comando `tenants:migrate` passa a ser a versão da aplicação, que estende a do pacote: aplica as migrations de empresa em cada empresa pronta, captura a falha de uma, informa na saída qual falhou e segue para as demais; termina com código diferente de 0 se alguma falhou. `migrate` continua aplicando só as centrais.
- **Covers**: RF-03, RF-04, CT-08, RNF-07
- **Tests**: `tests/Tenancy/MigrateTenantsTest.php` — `migrate` no banco central não cria tabela de negócio; com as três empresas de teste (`principal`, `a`, `b`) e uma migration de teste, numa pasta temporária, que falha só na segunda, a primeira e a terceira terminam migradas e a saída identifica a segunda; depois de `tenants:migrate`, `a` e `b` têm o mesmo conjunto de tabelas.
- **Risk**: Medium — sobrescreve um comando do pacote; a forma de estender precisa ser conferida no código do pacote instalado.
- **Dependencies**: T32

### T34 — `DemoSeeder` com duas empresas de exemplo
- **Files**: `database/seeders/DemoSeeder.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/Seeders/DemoSeederTest.php` (movido para `tests/Tenancy/DemoSeederTest.php`)
- **Change**: em `local`, o seeder cria a empresa `exemplo` (pelo `CreateTenant`, trocando depois a senha da primeira pessoa para `password`) com todo o conteúdo de hoje (`admin@example.com` Super Admin, atendentes, contatos e conversas inventados) e a empresa `exemplo2`, menor, também com `admin@example.com` e senha `password`. Antes de criar qualquer coisa, confere se o banco de alguma das duas já existe: se existir, para com uma mensagem que traz o nome do banco e o que o dono deve fazer, sem apagar nem alterar nada. O arquivo do seeder não contém `DROP DATABASE`. Fora de `local` não cria nada. Quem executa não roda o seeder no ambiente local: só os testes o exercitam, com o prefixo de teste.
- **Covers**: RF-56, RF-68, RNF-05
- **Tests**: `tests/Tenancy/DemoSeederTest.php` — o seeder roda uma vez por arquivo de teste (não por teste), e os casos de hoje continuam valendo dentro da primeira empresa; existem exatamente 2 empresas; a segunda tem `admin@example.com` Super Admin, menos conversas que a primeira e nenhum registro da primeira; fora de `local` nenhuma empresa é criada; com um banco pré-existente de mesmo nome o seeder termina com erro, a mensagem contém o nome do banco, o banco segue intacto; o código do seeder não contém `DROP DATABASE`; todos os e-mails terminam em `@example.com`.
- **Risk**: Medium — o seeder é o caminho do dono para recriar o ambiente; erro aqui só aparece quando ele rodar.
- **Dependencies**: T33

### T35 — `.env.example`, `composer setup`, `phpunit.xml` e CI
- **Files**: `.env.example`, `composer.json`, `phpunit.xml`, `.github/workflows/tests.yml`, `tests/Feature/Config/EnvExampleTest.php` (novo), `tests/Feature/Config/CiWorkflowTest.php`
- **Change**: `.env.example` fica com `DB_CONNECTION=pgsql` (e as linhas `DB_*` do Sail descomentadas com valores de exemplo), `PRODUCT_DOMAIN=localhost`, `N8N_PLATFORM_SECRET=` sem valor, `CACHE_STORE=redis`, `SESSION_DOMAIN` vazio, sem `N8N_INTEGRATION_SECRET` e sem `APP_DISPLAY_TIMEZONE`. `composer setup` continua rodando `migrate --force`, que agora aplica só o banco central e não cria empresa. No workflow, conferir que o usuário do PostgreSQL pode criar banco e que o passo de criar o `testing` continua. `phpunit.xml` revisado: sem `CACHE_STORE=array`, sem `N8N_INTEGRATION_SECRET`.
- **Covers**: RF-55, RF-57, RF-42, CT-07, RNF-03
- **Tests**: `tests/Feature/Config/EnvExampleTest.php` — o `.env.example` traz as chaves novas, não traz as duas removidas e nenhuma chave de integração tem valor; `phpunit.xml` não contém `CACHE_STORE` com `array`. `CiWorkflowTest` — o workflow tem o serviço `redis` e roda `composer setup` e `composer ci:check`.
- **Risk**: Low — arquivos de configuração; o CI real só roda no pull request.
- **Dependencies**: T34

### T36 — Auditoria do isolamento e do que não muda
- **Files**: `tests/Tenancy/IsolationMatrixTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php` (novo)
- **Change**: fechar a prova. `IsolationMatrixTest` confere que existe pelo menos um teste verde para cada um dos 11 pontos do RF-60 (lista fixa de arquivos e nomes de teste; falha se um sumir). `RepositoryAuditTest` faz as buscas que a SPEC pede: `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE` com zero ocorrências em `app/`, `config/`, `routes/`, `bootstrap/`, `database/`, `phpunit.xml` e `.env.example`; o valor de `tenancy.product_domain` de exemplo com zero ocorrências em `app/`, `routes/`, `resources/`, `bootstrap/` e `database/`; nenhuma assinatura de `handle()` das Actions de `app/Actions/Atendimento` e `app/Actions/Contacts` recebe `Tenant`; a lista de páginas e Resources do painel é a mesma de antes da fase; `phpstan.neon` sem `ignoreErrors` e sem baseline. Os termos buscados são montados por concatenação para o próprio teste não se acusar.
- **Covers**: RF-60, RF-62, RF-08, RF-42, RF-07, UI-02, RNF-01, RNF-02
- **Tests**: os dois arquivos acima.
- **Risk**: Low — só testes.
- **Dependencies**: T35

### T37 — `CLAUDE.md`, `AGENTS.md` e `docs/agents/`
- **Files**: `CLAUDE.md`, `AGENTS.md`, `docs/agents/project_overview.md`, `docs/agents/architecture.md`, `docs/agents/tech_stack.md`, `docs/agents/coding_guidelines.md`, `docs/agents/domain_rules.md`, `docs/agents/api_contracts.md`, `docs/agents/data_model.md`, `docs/agents/dependencies.md`, `tests/Feature/Docs/AgentDocsTest.php` (novo)
- **Change**: atualizar à mão o que deixou de ser verdade: "para uma empresa só", "canal privado único `atendimento`", cache em banco como padrão, `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE` como chaves em uso, seeder com uma empresa, agenda única, portões no host (os portões rodam pelo Sail). Descrever: banco central e banco por empresa, as duas pastas de migrations, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate`, as duas empresas do seeder, o arranjo de teste e o prefixo `teste_empresa_`. No `CLAUDE.md`, a seção "Regras absolutas" muda **somente** na frase sobre o banco de teste, que ganha a menção aos bancos de empresa criados pelos testes; as quatro regras ficam como estão. Os arquivos de `docs/agents/` mantêm o aviso de que são gerados pelo `/ai-context`.
- **Covers**: RF-64, RF-65
- **Tests**: `tests/Feature/Docs/AgentDocsTest.php` — nenhum dos arquivos traz as cinco afirmações antigas; os comandos novos e as duas empresas do seeder aparecem; revisão do `git diff` da seção "Regras absolutas" antes do commit (só a frase do banco de teste).
- **Risk**: Medium — o `CLAUDE.md` guarda as regras do dono; um diff maior que o previsto na seção de regras reprova a tarefa.
- **Dependencies**: T36

### T38 — Entrega final ao dono
- **Files**: `.spec/features/fase-1-empresas/ENTREGA.md`
- **Change**: fechar `ENTREGA.md` com: a duração final da suíte contra o teto; a lista completa de testes alterados ou removidos com o comportamento que deixou de existir; os "Passos do dono" copiados da seção de mesmo nome deste plano (ajuste do `.env`, `DROP DATABASE` das duas empresas de exemplo pelos nomes exatos, `migrate:fresh --seed`, limpeza do cache, credenciais e publicação do fluxo no n8n) — escritos para ele rodar, nunca executados; a confirmação de que nenhuma tarefa rodou `ai:publish-workflow` nem chamou a API do n8n. Rodar os três portões e `npm run build` uma última vez e parar no último commit local, sem merge nem push.
- **Covers**: RF-58, RF-59, RF-50, RNF-01, RNF-04, RNF-06, UI-02
- **Tests**: os três portões e `npm run build` verdes; `ENTREGA.md` contém os dois `DROP DATABASE` com `empresa_exemplo` e `empresa_exemplo2`.
- **Risk**: Low — registro e conferência.
- **Dependencies**: T37

## Execution Phases

| Phase | Tasks | Parallel-safe? |
|-------|-------|----------------|
| 1 — Linha de base e cache no Redis | T01, T02, T03 | Não: T01 mede antes de qualquer mudança; T02 e T03 em sequência |
| 2 — Pacote de empresas e banco central | T04, T05, T06 | Não: T05 e T06 dependem da configuração de T04 |
| 3 — Migrations de empresa e suíte dentro de uma empresa de teste | T07, T08, T09, T10 | Não: a suíte só volta a passar com as quatro juntas |
| 4 — Identificação pelo domínio e página central | T11, T12, T13, T14 | Não: mesmos arquivos (`bootstrap/app.php`, provider) |
| 5 — Sessão e login por empresa | T15 | Tarefa única |
| 6 — Chamada ao n8n com o segredo da plataforma | T16, T17 | Sim entre si (código e documentos em arquivos distintos); o plano as mantém em ordem |
| 7 — Configurações da empresa e segredo da API | T18, T19, T20 | Não: T19 depende de T18; T20 de T19 |
| 8 — Fuso de exibição por empresa | T21 | Tarefa única |
| 9 — Arquivos por empresa | T22, T23 | Não: mesmo arquivo de teste |
| 10 — Cache por empresa | T24, T25 | Não: mesmo arquivo de teste e mesmo provider |
| 11 — Tempo real por empresa | T26 | Tarefa única |
| 12 — Filas por empresa | T27 | Tarefa única |
| 13 — Agenda por empresa | T28, T29 | Não: mesmo comando e `routes/console.php` |
| 14 — Comando que cria uma empresa | T30, T31 | Não: T31 é a casca de T30 |
| 15 — Comando de configurações e migrations por empresa | T32, T33 | Sim entre si (arquivos distintos, salvo o provider); mantidas em ordem |
| 16 — Ambiente local, seeder e CI | T34, T35 | Sim entre si; mantidas em ordem |
| 17 — Documentação e entrega | T36, T37, T38 | Não: T38 fecha o que T36 e T37 produzem |

As fases são sequenciais: o `ralph.sh` roda uma por sessão, exige a suíte verde e faz um commit por fase. Cada fase deixa a suíte, o PHPStan nível 7 e o Pint verdes por si.

## Contracts emitted

| Artifact | Path | RFs covered | Compatibility |
|---|---|---|---|
| OpenAPI 3.1 (webhook de saída, CT-03) | `.spec/features/fase-1-empresas/openapi.yaml` | RF-47, RF-48, RF-66, RF-67 | Mudança intencional do contrato de hoje (`docs/api-n8n.md`): o cabeçalho deixa de ser `X-Integration-Secret` e o corpo ganha `company_url`. O lado do n8n é atualizado pelo dono; até lá o fluxo publicado não aceita a chamada nova (ver Risks). |
| AsyncAPI 3.0 (canal por empresa, CT-04) | `.spec/features/fase-1-empresas/asyncapi.yaml` | RF-34, RF-35, RF-36, RF-37 | Nomes de evento e corpos idênticos aos de `app/Events/*.php`; só o endereço do canal muda (`atendimento` para `atendimento.{id}`). Cliente e servidor mudam juntos em T26. |

Não emitidos, de propósito: CT-02 (as seis rotas `/api/integrations/*`) — o formato não muda (RF-46) e a SPEC não traz os campos; a fonte continua sendo `docs/api-n8n.md` e `docs/agents/api_contracts.md` (ver Open Questions). CT-01, CT-05, CT-06, CT-07 e CT-08 são endereços, comandos e configuração, sem formato REST, gRPC ou de evento. Não existe `openapi.yaml`, `*.proto` nem `asyncapi.yaml` anterior no repositório.

## Risks

| Risk | Blast radius | Mitigation | Rollback |
|------|-------------|------------|----------|
| A limpeza dos testes apagar um banco que não é de teste | Bancos locais do dono (central e empresas de exemplo) | Guarda tripla em T08 (`APP_ENV=testing`, banco central `testing`, prefixo igual à constante `teste_empresa_`), seleção só por prefixo, teste da guarda com espião; prefixo de teste diferente do de desenvolvimento | Reverter o commit da fase 3; o dono recria o ambiente pelos "Passos do dono" |
| O desfazer do `tenants:create` apagar banco pré-existente | Um banco de empresa | T30 só apaga o que a própria execução criou ou o de empresa não pronta; recusa antes de criar quando o banco já existe sem empresa; cinco testes de falha por passo | Reverter a fase 14; nenhum dado de produção existe ainda |
| Fase 3 grande demais para uma sessão (196 arquivos de teste) | A execução do `ralph.sh` para na fase 3 | O arranjo mantém os testes sem mudança de afirmação (transação por teste, helpers iguais); só o bootstrapper de banco fica ligado nessa fase | Reiniciar a fase 3 a partir do commit da fase 2 |
| Cache com etiqueta do pacote não isolar tudo (parte não provada no ensaio) | Permissões e avisos vazando entre empresas | T24 e T25 provam os três critérios do RF-32 e o RF-33; plano B registrado (bootstrapper próprio com prefixo por empresa); limitador com a empresa na chave | Desligar o bootstrapper de cache e reverter a fase 10 |
| Ordem dos middlewares produzir 500 no domínio central (sessão em banco sem tabela `sessions`) | Página central e rota de saúde | `EnsureTenant` antes de `StartSession`; rota `/` fora do grupo `web`; testes de T14 no domínio central | Reverter a fase 4 |
| Suíte passar de 2 vezes a linha de base (RNF-04) | Reprova a fase | Bancos criados uma vez por rodada; duração anotada a cada fase; os testes que criam banco de propósito (T30, T31, T34) são poucos | Reduzir os casos que criam banco e medir de novo |
| A suíte depender do Redis do Sail e do `.env` do dono | Todas as fases a partir da 1 | Pré-requisito conferido pelo dono antes do `ralph.sh` (ver Assumptions); quem executa para e registra se o Redis não responder | Nenhum: é pré-condição de ambiente |
| Depois do merge, o fluxo publicado no n8n ainda manda e espera o contrato antigo | Simulador e "Fazer a IA responder" mostram "A IA não respondeu desta vez" até o dono publicar o fluxo | Documentos e `workflow.json` prontos em T17; passo do dono listado | O dono publica o fluxo novo |
| Ambiente local do dono fica inutilizável entre o merge e a recriação | Só a máquina do dono | "Passos do dono" entregues em T38; não há instalação com dados | Voltar para a branch `dev` anterior |
| PHPStan nível 7 acusar tipos do pacote | Portão 2 de várias fases | Tipar `Tenant` e os helpers com `@property` e retornos explícitos; nunca `ignoreErrors` | — |

### Passos do dono (depois da fase, para ele rodar)

Quem executa copia este bloco para `ENTREGA.md` (T38) e não roda nenhum destes comandos.

1. Ajustar o `.env` local: `PRODUCT_DOMAIN=localhost`; `CACHE_STORE=redis`; `REDIS_HOST=redis`; `SESSION_DOMAIN` vazio; acrescentar `N8N_PLATFORM_SECRET=` (um valor novo, só seu); remover `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE`.
2. Apagar os bancos das duas empresas de exemplo, se existirem de uma rodada anterior. O `vendor/bin/sail psql` não repassa `-c`: abra o prompt e digite as duas linhas.

   ```
   vendor/bin/sail psql
   DROP DATABASE IF EXISTS empresa_exemplo;
   DROP DATABASE IF EXISTS empresa_exemplo2;
   \q
   ```

3. Recriar o banco central e as duas empresas de exemplo, e limpar o cache:

   ```
   vendor/bin/sail artisan migrate:fresh --seed
   vendor/bin/sail artisan cache:clear
   ```

4. Abrir `http://exemplo.localhost` e `http://exemplo2.localhost` (com a porta de `APP_URL`), entrar com `admin@example.com` e `password` em cada uma.
5. Para usar a API e a IA na empresa de exemplo: `vendor/bin/sail artisan tenants:settings exemplo --new-secret` mostra o segredo da API uma vez.
6. No n8n (só o dono): criar a credencial de cabeçalho `X-Platform-Secret` com o valor de `N8N_PLATFORM_SECRET`, atualizar a credencial `X-Integration-Secret` com o segredo da empresa, pôr em `Configuração.app_url` o endereço da empresa com WhatsApp e publicar o fluxo de `docs/ia/workflow.json`.
7. Em produção (só o dono): DNS e certificado curinga; `php artisan migrate --force`, depois `php artisan tenants:migrate`; criar a primeira empresa com `php artisan tenants:create`.

## Open Questions

- **CT-02 sem arquivo de contrato.** As seis rotas `/api/integrations/*` não mudam de formato (RF-46) e a SPEC não lista os campos de requisição e resposta; por isso o `openapi.yaml` cobre só a chamada de saída (CT-03). Se o dono quiser o OpenAPI completo das seis rotas, é preciso uma tarefa a mais que transcreva `docs/api-n8n.md` e os `FormRequest`. Impacto de não fazer: nenhum na entrega; o contrato de entrada segue só em Markdown.
- **RF-27 por passo de 15 minutos.** O plano troca "uma entrada diária às 03:00 com fuso" por "a cada 15 minutos, roda nas empresas em que são 03:00". Motivo: o fuso mora no banco de cada empresa (RF-38, RF-41), e montar uma entrada por empresa obrigaria a abrir todos os bancos a cada minuto. Consequência: `ScheduleTest` deixa de afirmar a expressão `0 3 * * *`; a frequência efetiva por empresa continua diária às 03:00 locais. Se o dono preferir uma entrada por empresa, T29 muda.
- **RNF-04 e os testes que criam banco de propósito.** A regra "bancos de teste criados uma vez por rodada, nunca por teste" vale para o arranjo (`principal`, `a`, `b`). Os testes de `tenants:create` (T30, T31) e do `DemoSeeder` (T34) criam banco porque esse é o comportamento provado. O plano os mantém poucos e com o prefixo de teste. Se o dono entender que nem esses podem criar banco por teste, a prova do RF-21 precisa de outro desenho.
- **Identificação por middleware global.** A SPEC sugere (seção FLEXIBLE) um grupo de rotas com os middlewares do pacote. O plano usa um middleware global próprio mais a guarda `tenant`, porque o RF-13 pede 404 em **qualquer** caminho de um subdomínio desconhecido e o banco central não tem tabela de sessão. O middleware persistente no painel, achado do ensaio, é mantido. É escolha de desenho permitida pela SPEC; fica aqui para o dono saber.
- **Documentos de arquitetura dizem que Pint e PHPStan rodam no host.** `AGENTS.md` (seção 4) e o `CLAUDE.md` versionado afirmam isso; a instrução desta execução e o hook do repositório mandam rodar pelo Sail. O plano segue o Sail e T37 corrige os documentos.
- **Branch de trabalho.** O `ralph.sh` faz um commit por fase na branch corrente. A branch `feature/fase-1-empresas` precisa ser criada a partir da `dev` pelo dono (ou por quem coordena) antes da primeira fase; a pasta `.spec/features/fase-1-empresas/` ainda não está versionada.

## Assumptions

- `stancl/tenancy` 3.10 funciona com Laravel 13, Filament 5 e Livewire 4 para banco, papéis, raiz do `s3`, job em fila, painel e atualização do Livewire — evidência: `spike/tenancy:tests/Spike/TenancySpikeTest.php`.
- Iniciar de novo a mesma empresa já iniciada não refaz a conexão (o que permite a transação por teste atravessar as requisições da suíte) — [UNVERIFIED]: comportamento do pacote 3.x lembrado, não conferido (o pacote não está instalado na `dev`). Se não valer, T08 precisa de outro jeito de manter a transação, e a fase 3 cresce.
- O bootstrapper de arquivos do pacote põe o sufixo da empresa abaixo da raiz original do disco quando não há `root_override` — [UNVERIFIED] para o disco `local`; conferido no ensaio só para o `s3` (a raiz continha o identificador e voltava à original).
- O bootstrapper de cache do pacote isola `Cache::add`, mas não o limitador de requisições nem o cache do `PermissionRegistrar` — [UNVERIFIED]; por isso T24 e T25 tratam os dois à parte e provam por teste.
- O comando `tenants:migrate` do pacote para na primeira empresa que falha — [UNVERIFIED]; T33 estende o comando de qualquer forma, e o teste decide.
- As rotas de atualização, upload e prévia do Livewire 4 usam o grupo `web` ou aceitam middleware por configuração — [UNVERIFIED]; T11 e T22 conferem por teste no domínio central e com duas empresas.
- O `.env` local do dono tem `REDIS_HOST=redis` e `REDIS_CLIENT=phpredis`, e o serviço `redis` do Sail está de pé — [UNVERIFIED]: o `.env` não é lido por quem planeja nem por quem executa. O dono confere antes de rodar o `ralph.sh`; sem isso a fase 1 falha no portão.
- O usuário do PostgreSQL do Sail e o do CI podem criar e apagar banco — evidência: `compose.yaml` e `.github/workflows/tests.yml` usam o usuário criado por `POSTGRES_USER`, que é superusuário na imagem oficial.
- O identificador da empresa é o próprio subdomínio (trocar subdomínio está fora de escopo), o que deixa os nomes de banco previsíveis para os "Passos do dono".
- A suíte roda em um processo só (`sail test --compact`, sem `--parallel`) — evidência: comando dos portões; o arranjo de T08 não prevê execução paralela.
- A contradição entre a SPEC e os documentos de arquitetura atuais ("uma empresa só", "canal privado único") é a própria mudança aprovada pelo dono, não um conflito a resolver; T37 atualiza os documentos.
- Nenhum dado de produção existe; não há conversão do banco único (SPEC, "Ponto de partida").
