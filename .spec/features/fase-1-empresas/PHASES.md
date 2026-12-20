# Phases: fase-1-empresas

Gerado por /plan a partir de PLAN.md — view executável para `./ralph.sh .spec/features/fase-1-empresas/PHASES.md`.

## Phase 1: Linha de base e cache no Redis

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; nunca esvaziar o Redis fora do banco de teste.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Dados de exemplo inventados (e-mails em `example.com`). Sem `ignoreErrors` nem baseline no PHPStan.
- Se o Redis ou o PostgreSQL não responderem, pare e registre em `.spec/features/fase-1-empresas/ENTREGA.md`; não contorne.
- Ao fim da fase, anote em `ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T01 — Medir a linha de base e abrir o registro de entrega
      Arquivos: `.spec/features/fase-1-empresas/ENTREGA.md` (novo)
      Mudança: antes de qualquer mudança de código, rodar `vendor/bin/sail test --compact` e registrar duração, número de testes e teto (2 vezes a duração). Criar as seções "Linha de base", "Duração por fase", "Testes alterados ou removidos" e "Passos do dono". Se a suíte já falhar, parar e registrar.
      Cobre: RNF-04, RNF-01
      Acceptance criteria: `ENTREGA.md` existe com as quatro seções e a "Linha de base" traz a duração medida, a contagem de testes e o teto calculado.
      Testes: nenhum teste novo — a evidência é a seção "Linha de base" preenchida.
- [ ] T02 — Cache padrão no Redis, também na suíte
      Arquivos: `config/cache.php`, `.env.example`, `phpunit.xml`, `tests/TestCase.php`, `tests/Support/TestCache.php` (novo), `tests/Feature/Config/CacheStoreTest.php` (novo), `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`
      Mudança: `cache.default` passa a `redis`; `.env.example` com `CACHE_STORE=redis`; no `phpunit.xml` sai `CACHE_STORE=array` e entram `CACHE_STORE=redis`, `REDIS_CACHE_DB=15`, `REDIS_CACHE_LOCK_CONNECTION=cache`, `REDIS_DB=14` e um `CACHE_PREFIX` de teste. `TestCase::setUp` esvazia o cache por `TestCache::flush()`, que só roda com `APP_ENV=testing` e com a conexão de cache no banco de teste do Redis; fora disso lança exceção sem apagar nada. Nenhum `FLUSHALL`. O `Cache::flush()` de `ReceiveWhatsappMessageTest` passa a usar o helper.
      Cobre: RF-31, RF-69, RF-57
      Acceptance criteria: `config/cache.php` tem `redis` como padrão; `phpunit.xml` não contém `CACHE_STORE` com `array`; a suíte passa com o cache no Redis; `grep -ri flushall tests/` devolve zero linhas; `TestCache::flush()` recusa fora do banco de teste.
      Testes: `tests/Feature/Config/CacheStoreTest.php` — o armazenamento em uso é o Redis; a conexão usa o banco de teste; `TestCache::flush()` recusa com banco diferente e com `APP_ENV` diferente de `testing`; zero ocorrências de `flushall` em `tests/`.
- [ ] T03 — Redis no workflow do GitHub
      Arquivos: `.github/workflows/tests.yml`, `tests/Feature/Config/CiWorkflowTest.php` (novo)
      Mudança: acrescentar o serviço `redis` (`redis:alpine`, porta 6379, health check), `REDIS_HOST=127.0.0.1` e `REDIS_PORT` no `env` do job e a extensão `redis` no `setup-php`. Manter os hashes das actions.
      Cobre: RF-57, RF-31
      Acceptance criteria: o YAML tem um serviço `redis`, a variável `REDIS_HOST` e a extensão `redis`; os passos `composer setup` e `composer ci:check` continuam.
      Testes: `tests/Feature/Config/CiWorkflowTest.php` — lê o YAML como texto e afirma o serviço `redis` e a extensão `redis`.

## Phase 2: Pacote de empresas e banco central

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; nunca esvaziar o Redis fora do banco de teste.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Instalar dependência só por `vendor/bin/sail composer`. A branch `spike/tenancy` é só consulta (`git show spike/tenancy:<arquivo>`): nada dela entra por merge nem por cópia de arquivo.
- Dados de exemplo inventados (e-mails em `example.com`). Sem `ignoreErrors` nem baseline no PHPStan.
- Use os nomes da tabela "Nomes fixados pelo plano" do PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T04 — Instalar o pacote e configurar empresa, provider e model
      Arquivos: `composer.json`, `composer.lock`, `config/tenancy.php` (novo), `app/Models/Tenant.php` (novo), `app/Providers/TenancyServiceProvider.php` (novo), `bootstrap/providers.php`, `tests/Feature/Tenancy/PackageSetupTest.php` (novo)
      Mudança: `vendor/bin/sail composer require stancl/tenancy:^3.10`. `config/tenancy.php` com `tenant_model` = `App\Models\Tenant`, `product_domain` de `PRODUCT_DOMAIN` (sem valor, o host de `APP_URL`), `central_domains` = o domínio do produto, `database.prefix` de `TENANT_DB_PREFIX` (padrão `empresa_`), caminho das migrations de empresa em `database/migrations/tenant`, `routes` desligado e só o bootstrapper de banco de dados ligado. `Tenant` com `HasDatabase`, `HasDomains`, colunas `name` e `ready_at`, nome do banco derivado do subdomínio (`-` vira `_`), `isReady()` e escopo `ready()`. O provider registra só iniciar e encerrar a empresa, sem pipeline automático de criar, migrar ou apagar banco. Não publicar `routes/tenant.php`.
      Cobre: RNF-08, RF-08, RF-01
      Acceptance criteria: `composer.json` exige `stancl/tenancy` `^3.10`; o provider está em `bootstrap/providers.php`; `routes/tenant.php` não existe; criar um `Tenant` não cria banco; a suíte de hoje segue verde.
      Testes: `tests/Feature/Tenancy/PackageSetupTest.php` — provider registrado; `tenancy.product_domain` segue `PRODUCT_DOMAIN` e, sem ela, o host de `APP_URL`; o banco de `minha-empresa` é o prefixo mais `minha_empresa`; nenhum ouvinte de `TenantCreated` cria banco.
- [ ] T05 — Tabelas centrais de empresas e domínios; fila presa à conexão central
      Arquivos: `database/migrations/2026_12_19_000100_create_tenants_table.php` (novo), `database/migrations/2026_12_19_000200_create_domains_table.php` (novo), `config/queue.php`, `tests/Feature/Tenancy/CentralTablesTest.php` (novo)
      Mudança: migrations centrais `tenants` (`id` texto, `name`, `ready_at` anulável, `data` JSON anulável, datas) e `domains` (`domain` único, `tenant_id` com chave estrangeira). Em `config/queue.php`, a conexão `database`, `batching.database` e `failed.database` ficam presos ao nome da conexão central.
      Cobre: RF-01, RF-22
      Acceptance criteria: as duas migrations existem em `database/migrations/`; `config('queue.connections.database.connection')` é o nome da conexão central; a suíte segue verde.
      Testes: `tests/Feature/Tenancy/CentralTablesTest.php` — as duas tabelas existem com as colunas previstas; criar um `Tenant` com domínio grava as duas linhas e não cria banco; a fila `database` usa a conexão central.
- [ ] T06 — Regra de subdomínio, reservados e host da empresa
      Arquivos: `app/Support/Subdomain.php` (novo), `app/Support/TenantUrl.php` (novo), `config/tenancy.php`, `tests/Unit/Support/SubdomainTest.php` (novo), `tests/Feature/Support/TenantUrlTest.php` (novo)
      Mudança: `Subdomain::validate()` devolve o motivo da recusa em português ou nulo: só `a-z`, `0-9` e hífen, 3 a 40 caracteres, sem hífen nas pontas, fora de `tenancy.reserved_subdomains` (`www`, `app`, `admin`, `api`, `suporte`, `painel`). `TenantUrl::host()` monta `subdominio.dominio-do-produto` e `TenantUrl::base()` a base da URL com esquema e porta de `APP_URL`; o domínio vem só de `config('tenancy.product_domain')`.
      Cobre: RF-05, RF-06, RF-08, RF-55, RF-67
      Acceptance criteria: os dois helpers existem; nenhum domínio de produto está escrito à mão em `app/`; os casos de aceite e recusa do RF-05 e os seis reservados do RF-06 estão cobertos por teste verde.
      Testes: `tests/Unit/Support/SubdomainTest.php` — aceita `acme`, `a1b`, `minha-empresa-2` e um de 40; recusa `ab`, um de 41, `-acme`, `acme-`, `Acme`, `ac_me`, `ac.me`, `açme` e os seis reservados. `tests/Feature/Support/TenantUrlTest.php` — esquema e porta de `APP_URL` (`http`, 8000); trocar o domínio do produto muda o host; com `localhost` o host é `<subdominio>.localhost`.

## Phase 3: Migrations de empresa e suíte dentro de uma empresa de teste

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`, depois de conferir `APP_ENV=testing` e banco central `testing`. Recriar o esquema é permitido só no banco `testing` e nos bancos com esse prefixo, e só pelo código da suíte.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Nenhum teste é apagado só para a suíte passar: mexa no preparo, não na afirmação; o que mudar vai para `ENTREGA.md` com o comportamento que deixou de existir.
- As quatro tarefas fecham juntas: a suíte só volta a passar no fim da fase.
- Dados de exemplo inventados. Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte (teto: 2 vezes a linha de base).

- [ ] T07 — Separar as migrations em central e de empresa
      Arquivos: `database/migrations/tenant/` (novo; recebe por `git mv` tudo de `database/migrations/` menos `0001_01_01_000002_create_jobs_table.php` e as duas centrais de T05), `database/migrations/0001_01_01_000001_create_cache_table.php` (removido), `tests/Feature/Database/ConsolidatedSchemaTest.php`, `tests/Tenancy/CentralSchemaTest.php` (novo)
      Mudança: mover as migrations de negócio para `database/migrations/tenant/` sem mudar o conteúdo; ficam centrais `jobs` (com `job_batches` e `failed_jobs`), `tenants` e `domains`; a migration de `cache` e `cache_locks` sai. `ConsolidatedSchemaTest` passa a ler `database_path('migrations/tenant')`.
      Cobre: RF-01, RF-02, RF-03, CT-08
      Acceptance criteria: `database/migrations/` contém só as três migrations centrais; `database/migrations/tenant/` contém as demais, inclusive a de conteúdo inicial como última; não existe migration de `cache`.
      Testes: `tests/Tenancy/CentralSchemaTest.php` — no banco central de teste o conjunto de tabelas é exatamente `tenants`, `domains`, `jobs`, `job_batches`, `failed_jobs` e a de controle de migrations; `a` e `b` têm o mesmo conjunto de tabelas de empresa (esse caso fecha depois de T10, na mesma fase).
- [ ] T08 — Arranjo de teste: empresa de teste por rodada, guarda e limpeza
      Arquivos: `tests/Support/TestTenants.php` (novo), `tests/Support/InTestTenant.php` (novo), `tests/Support/DropTestTenantDatabases.php` (novo), `tests/Pest.php`, `tests/TestCase.php`, `phpunit.xml`, `tests/Tenancy/TestTenantsGuardTest.php` (novo)
      Mudança: `TestTenants`, uma vez por rodada: guarda (`APP_ENV=testing`, banco central `testing`, prefixo igual à constante `teste_empresa_`; senão exceção sem apagar nada); apaga sobras com o prefixo; recria o esquema central no `testing`; cria a empresa `principal` (banco `teste_empresa_principal`), aplica as migrations de empresa e marca como pronta. Trait `InTestTenant` substitui `RefreshDatabase` em `tests/Feature`: inicia `principal`, abre transação na conexão central e na da empresa, desfaz as duas e encerra a empresa no fim. Extensão `DropTestTenantDatabases` em `<extensions>` do `phpunit.xml` apaga, ao fim da rodada, os bancos com o prefixo, pela mesma guarda. `phpunit.xml` ganha `TENANT_DB_PREFIX=teste_empresa_`, `PRODUCT_DOMAIN=produto.test` e a suíte `Tenancy`. `CREATE DATABASE` fora de transação. Helpers de `tests/Pest.php` assumem `principal`.
      Cobre: RF-59, RF-61, RNF-04, RNF-06
      Acceptance criteria: a constante do prefixo está no código de teste, não lida de configuração; a guarda exige as três condições; os bancos de empresa são criados uma vez por rodada; depois de uma rodada completa não sobra banco com `teste_empresa_`; um banco com prefixo `empresa_` nunca entra na seleção de limpeza.
      Testes: `tests/Tenancy/TestTenantsGuardTest.php` — recusa com `APP_ENV` diferente; recusa com banco central diferente de `testing`; recusa com prefixo diferente; nos três casos nenhum `DROP` é emitido (espião); a seleção devolve só nomes iniciados por `teste_empresa_`; uma sobra com o prefixo não impede o arranjo.
- [ ] T09 — Adaptar a suíte de hoje para rodar dentro da empresa de teste
      Arquivos: `tests/Feature/**` (os que falharem), `tests/Feature/Config/S3DiskTest.php`, `tests/Feature/Database/ConsolidatedSchemaTest.php`, `.spec/features/fase-1-empresas/ENTREGA.md`
      Mudança: rodar a suíte e corrigir o que falhar pelo novo arranjo, mexendo no preparo dos testes e não no que afirmam. Toda afirmação alterada ou teste removido vai para "Testes alterados ou removidos" em `ENTREGA.md`. Código de aplicação só muda se um teste revelar dependência real do banco único.
      Cobre: RF-59, UI-02, RF-46, RF-37
      Acceptance criteria: a suíte inteira passa dentro da empresa `principal`; a contagem de testes não cai além dos itens listados em `ENTREGA.md`; cada item listado traz o comportamento que deixou de existir.
      Testes: a suíte existente verde; nenhum arquivo novo.
- [ ] T10 — Arranjo de duas empresas e isolamento dos dados
      Arquivos: `tests/Support/TwoTenants.php` (novo), `tests/Support/TestTenants.php`, `tests/Pest.php`, `tests/Tenancy/DataIsolationTest.php` (novo)
      Mudança: `TestTenants` cria sob demanda, uma vez por rodada, as empresas `a` e `b` (`teste_empresa_a`, `teste_empresa_b`). Trait `TwoTenants`, ligado a `tests/Tenancy`, entrega `$this->a` e `$this->b`, não abre transação na conexão central e, ao fim de cada teste, encerra a empresa e esvazia as tabelas de negócio das duas e as linhas centrais criadas pelo teste, só em bancos com o prefixo de teste. Helpers `inTenant()` e `tenantUrl()`.
      Cobre: RF-02, RF-60, RF-63, RNF-02
      Acceptance criteria: existe teste verde com duas empresas para contato, conversa, mensagem, usuário e papel; `a`, `b` e o central têm nomes de banco diferentes; um teste de `tests/Tenancy` não deixa dado para o seguinte.
      Testes: `tests/Tenancy/DataIsolationTest.php` — cada um dos cinco registros gravado em `a` conta 1 em `a`, 0 em `b`, e a tabela não existe no central; nomes de banco diferentes; papéis instalados em `a` não existem em `b`.

## Phase 4: Identificação pelo domínio e página central

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host. `npm run build` (no host) porque a fase cria uma view.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Nenhum domínio de produto escrito à mão em código, rota, view ou teste: sempre `config('tenancy.product_domain')` e os helpers. Nome do produto só por `config('app.name')`.
- Textos visíveis em português, com a palavra "empresa"; nunca "tenant" nem "inquilino".
- Dados de exemplo inventados. Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T11 — Identificação da empresa pelo host e guarda das rotas de empresa
      Arquivos: `app/Http/Middleware/IdentifyTenantByHost.php` (novo), `app/Http/Middleware/EnsureTenant.php` (novo), `bootstrap/app.php`, `app/Providers/Filament/AdminPanelProvider.php`, `app/Providers/TenancyServiceProvider.php`
      Mudança: `IdentifyTenantByHost` como primeiro middleware global: domínio central segue sem empresa; host de empresa pronta inicia a empresa; qualquer outro host responde 404 em qualquer caminho. `EnsureTenant` (apelido `tenant`) responde 404 sem empresa iniciada; entra no começo dos grupos `web` e `api`, antes de `StartSession`, e como primeiro middleware do painel com `isPersistent: true`. `redirectGuestsTo` segue para o login do painel no host da empresa. `/up` continua no domínio central.
      Cobre: RF-09, RF-12, RF-13, CT-01
      Acceptance criteria: os dois middlewares existem e estão registrados em `bootstrap/app.php`; o painel tem `EnsureTenant` como middleware persistente; nenhuma requisição no domínio central chega a `StartSession` numa rota de empresa.
      Testes: cobertos por `tests/Tenancy/HostRoutingTest.php` (T14).
- [ ] T12 — Endereço da empresa nos links e suíte no host da empresa
      Arquivos: `app/Providers/TenancyServiceProvider.php`, `app/Support/TenantUrl.php`, `tests/Support/InTestTenant.php`, `tests/Support/TwoTenants.php`, `tests/Feature/Support/TenantUrlTest.php`
      Mudança: ao iniciar uma empresa fora de requisição HTTP (worker, agenda, comando, suíte), forçar a raiz do gerador de URL para `TenantUrl::base()`; ao encerrar, devolver a raiz original. As chamadas relativas da suíte passam a sair no host da empresa `principal`.
      Cobre: RF-67, RF-10
      Acceptance criteria: dentro de uma empresa, fora de requisição, toda URL gerada começa pela base da empresa com esquema e porta de `APP_URL`; encerrada a empresa, a raiz volta à de `APP_URL`.
      Testes: `tests/Feature/Support/TenantUrlTest.php` — `url('/x')` e a URL de uma página do painel começam pela base da empresa; depois de encerrar, voltam à raiz de `APP_URL`.
- [ ] T13 — Página do domínio central e `/` por host
      Arquivos: `routes/web.php`, `bootstrap/app.php`, `resources/views/central.blade.php` (novo), `tests/Feature/Http/HomeRouteTest.php`
      Mudança: a rota `/` sai do grupo `web` e decide pelo contexto: com empresa iniciada redireciona para `/admin` no mesmo host; no domínio central responde 200 com `central.blade.php`, página simples com `config('app.name')`, sem link para painel, login ou cadastro e sem formulário, em português.
      Cobre: RF-10, RF-11, UI-01, UI-03, RF-07
      Acceptance criteria: `GET /` no domínio central responde 200 com o valor de `config('app.name')`; a view não tem `<form`, não traz o nome do produto escrito à mão nem as palavras "tenant" e "inquilino"; no host da empresa `/` redireciona para `/admin`.
      Testes: `tests/Feature/Http/HomeRouteTest.php` (existente, no host da empresa) e os casos do domínio central em `tests/Tenancy/HostRoutingTest.php` (T14).
- [ ] T14 — Testes de endereço por superfície
      Arquivos: `tests/Tenancy/HostRoutingTest.php` (novo)
      Mudança: escrever os testes de host com as empresas `a` e `b`, usando só `tenantUrl()` e a configuração.
      Cobre: RF-08, RF-09, RF-10, RF-11, RF-12, RF-13, CT-01
      Acceptance criteria: cada superfície do RF-09 disponível nesta fase (painel, login, quatro rotas de arquivo, atualização do Livewire) tem um teste que lê só dados de `a` no host de `a` e só de `b` no de `b`; os 404 do RF-11, RF-12 e RF-13 estão provados; nenhum domínio aparece escrito à mão no arquivo.
      Testes: `tests/Tenancy/HostRoutingTest.php` — painel e login por empresa; `media.show`, `media.preview`, `quick-messages.image` e `marketing.export-emails` por empresa; atualização do Livewire no host de `a` com dados de `a`; `/` e `/media/1` sem sessão no host de `a`; domínio central com `/admin` e `/admin/login` 404, `/media/1`, `/api/integrations/conversations/1` e autorização do tempo real 404, `/up` 200; subdomínio inexistente e empresa com `ready_at` nulo com 404 em `/`, `/admin`, `/admin/login` e na API; trocar `tenancy.product_domain` muda os hosts aceitos.

## Phase 5: Sessão e login por empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Autorização continua só nas policies e no `Gate::before`; nada decidido por nome de papel.
- Dados de exemplo inventados (e-mails em `example.com`). Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T15 — Sessão e login por empresa
      Arquivos: `app/Http/Middleware/BindSessionToTenant.php` (novo), `app/Providers/Filament/AdminPanelProvider.php`, `bootstrap/app.php`, `.env.example`, `tests/Tenancy/SessionIsolationTest.php` (novo)
      Mudança: `BindSessionToTenant`, logo depois de `StartSession` no painel e no grupo `web`, grava na sessão o identificador da empresa e, quando a sessão traz o de outra, encerra o login e invalida a sessão. `SESSION_DOMAIN` vazio no `.env.example` e no padrão de `config/session.php`. Policies e `Gate::before` não mudam.
      Cobre: RF-14, RF-15, RF-16, RF-63
      Acceptance criteria: a sessão de `a` apresentada no host de `b` leva ao login de `b`, mesmo com usuário de mesmo id e e-mail nas duas; o cookie de sessão sai sem atributo `Domain`; o login só aceita o usuário no host da própria empresa.
      Testes: `tests/Tenancy/SessionIsolationTest.php` — `pessoa@example.com` só em `a` entra em `a` e é recusada em `b` com a mensagem de credenciais inválidas de hoje; cookie do login sem `Domain`; sessão de `a` em `/admin/atendimento` no host de `b` redireciona para o login de `b` sem mostrar dado de nenhuma; o Super Admin de `a` não abre nada em `b`.

## Phase 6: Chamada ao n8n com o segredo da plataforma

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-1-empresas/openapi.yaml` — contrato da chamada do sistema ao n8n (CT-03)

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção.
- n8n: nada é lido, publicado nem alterado lá. Não rodar `ai:publish-workflow`, não chamar a API do n8n, não criar credencial. Esta fase muda só código e documentos do repositório; toda chamada HTTP nos testes é falsa.
- Nenhum segredo real em arquivo; `.env.example` com as chaves de integração sem valor. Links e endereços de exemplo inventados.
- Nenhuma Action muda de assinatura; a interface `N8nClient` não muda.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T16 — Chamada ao n8n com o segredo da plataforma e o endereço da empresa
      Arquivos: `config/services.php`, `app/Providers/AppServiceProvider.php`, `app/Services/N8n/HttpN8nClient.php`, `app/Services/N8n/UnconfiguredN8nClient.php`, `.env.example`, `phpunit.xml`, `tests/Feature/Services/N8nClientTest.php`, `tests/Tenancy/N8nCallTest.php` (novo)
      Mudança: entra `services.n8n.platform_secret` (`N8N_PLATFORM_SECRET`, sem valor no `.env.example`, vazio no `phpunit.xml`). O `AppServiceProvider` liga `UnconfiguredN8nClient` quando a URL ou o segredo da plataforma está vazio. `HttpN8nClient` manda `X-Platform-Secret` e o corpo `conversation_id`, `message_id` e `company_url` (`TenantUrl::base()` na hora da chamada). `services.n8n.secret` continua só para o middleware da API (sai em T19).
      Cobre: RF-47, RF-48, RF-66, RF-51, RF-67, CT-03, RF-62
      Acceptance criteria: a requisição ao n8n leva `X-Platform-Secret` com o segredo da plataforma e os três campos do `openapi.yaml`; nenhum segredo de API de empresa aparece nela; com o segredo da plataforma vazio `isConfigured()` é falso e nada é enviado; os testes do Simulador e de `RequestAiReply` passam sem mudar o que afirmam sobre a tela.
      Testes: `tests/Feature/Services/N8nClientTest.php` — URL preenchida e segredo vazio: não configurado e nenhuma requisição; os dois preenchidos: cabeçalho e três campos. `tests/Tenancy/N8nCallTest.php` — chamadas em `a` e em `b` levam o mesmo segredo da plataforma e cada uma a base da própria empresa; fora de requisição o endereço é a base de `a`.
- [ ] T17 — Documentos do contrato com o n8n
      Arquivos: `docs/api-n8n.md`, `docs/ia/workflow.md`, `docs/ia/workflow.json`, `tests/Feature/Docs/AiWorkflowJsonTest.php`
      Mudança: os três documentos descrevem os dois segredos distintos (`X-Platform-Secret` na chamada do sistema ao n8n; `X-Integration-Secret` da empresa nas chamadas do n8n à API), o campo `company_url` e a API no subdomínio da empresa. No `workflow.json`: "Webhook Simulação" com credencial de cabeçalho para `X-Platform-Secret`; o nó de `/api/integrations/whatsapp/inbound` monta a URL só com `Configuração.app_url`; os demais nós de `/api/integrations/*` usam o endereço do corpo quando existe e `Configuração.app_url` quando não. `workflow.md` descreve a regra, o `app_url` como subdomínio da única empresa com WhatsApp até a fase 2, a limitação do fuso (`America/Sao_Paulo` até a fase 3) e a do RF-51. O prompt do nó continua idêntico a `docs/ia/prompt.md`.
      Cobre: RF-49, RF-50, CT-03
      Acceptance criteria: os três documentos trazem `X-Platform-Secret` e `company_url` e nenhum afirma que o segredo enviado ao n8n é o da API; a regra de URL vale em todos os nós HTTP do `workflow.json`; `America/Sao_Paulo` continua nos mesmos lugares; `AiWorkflowJsonTest` passa; nada foi publicado no n8n.
      Testes: `tests/Feature/Docs/AiWorkflowJsonTest.php` — o nó de `whatsapp/inbound` usa só `Configuração.app_url`; todo outro nó com `/api/integrations/` referencia o endereço do corpo com queda para `Configuração.app_url`; o fuso do fluxo não mudou; os dois `.md` contêm o cabeçalho e o campo novos; o teste do prompt idêntico segue verde.

## Phase 7: Configurações da empresa e segredo da API

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: a migration nova é aplicada só pela suíte.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Segredo nunca em log, nunca em cache entre requisições, nunca em texto no banco. Nenhum segredo real em arquivo.
- O formato da API `integrations/*` não muda: nos testes existentes troque só o preparo, nunca a afirmação sobre corpo e código. Os controllers continuam delegando às Actions.
- Models estritos com `#[Fillable]` e `@property`. Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T18 — Configurações da empresa no banco dela
      Arquivos: `database/migrations/tenant/2026_12_19_101700_create_settings_table.php` (novo), `app/Models/Setting.php` (novo), `app/Support/TenantSettings.php` (novo), `tests/Feature/Support/TenantSettingsTest.php` (novo), `tests/Tenancy/SettingsIsolationTest.php` (novo), `tests/Feature/Database/ConsolidatedSchemaTest.php`
      Mudança: tabela `settings` (`key` única, `value` texto, datas) no banco da empresa, antes da migration de conteúdo inicial. `TenantSettings` lê e grava `integrationSecret()` (cifrado em repouso com a chave da aplicação) e `displayTimezone()` (padrão `America/Sao_Paulo`).
      Cobre: RF-38, RNF-03, RF-02
      Acceptance criteria: o valor bruto de `integration_secret` no banco é diferente do texto e só a aplicação o lê; uma configuração de `a` não existe em `b`; sem fuso gravado vale `America/Sao_Paulo`.
      Testes: `tests/Feature/Support/TenantSettingsTest.php` — valor bruto cifrado e leitura pela aplicação; padrão do fuso. `tests/Tenancy/SettingsIsolationTest.php` — configuração gravada em `a` ausente em `b`.
- [ ] T19 — Segredo da API por empresa
      Arquivos: `app/Http/Middleware/EnsureIntegrationSecret.php`, `config/services.php`, `.env.example`, `phpunit.xml`, `tests/Pest.php`, `tests/Feature/Api/Integrations/*.php` (preparo), `tests/Feature/Api/Integrations/SecretTest.php`
      Mudança: o middleware `integration.secret` lê `TenantSettings::integrationSecret()`: sem segredo 404; ausente, errado ou de outra empresa 401 com a mensagem de hoje. Saem `services.n8n.secret` e `N8N_INTEGRATION_SECRET` de `config/services.php`, `.env.example` e `phpunit.xml`. Um helper de `tests/Pest.php` grava o segredo da empresa de teste; `integrationHeaders()` fica igual; os testes da API trocam só a linha de preparo.
      Cobre: RF-39, RF-40, RF-42, RF-46
      Acceptance criteria: `grep -r N8N_INTEGRATION_SECRET app config routes bootstrap database phpunit.xml .env.example` devolve zero linhas; nenhuma variável de ambiente altera o resultado da checagem; os testes de `tests/Feature/Api/Integrations/` passam sem mudança nas afirmações.
      Testes: `tests/Feature/Api/Integrations/SecretTest.php` — sem segredo as seis rotas respondem 404; segredo certo passa, errado responde 401; variável de ambiente com outro valor não muda o resultado.
- [ ] T20 — API `integrations/*` com duas empresas
      Arquivos: `tests/Tenancy/IntegrationsApiIsolationTest.php` (novo)
      Mudança: testes de duas empresas para a API; nenhuma mudança de código de aplicação esperada.
      Cobre: RF-09, RF-43, RF-44, RF-45, RF-40, RF-60, CT-02, RNF-02
      Acceptance criteria: as seis rotas estão provadas com duas empresas para segredo trocado (401, nada gravado) e as quatro rotas de conversa para id de outra empresa (404 com o corpo de hoje).
      Testes: `tests/Tenancy/IntegrationsApiIsolationTest.php` — `whatsapp/inbound` em `a` com o segredo de `a` grava só em `a`; segredo de `a` no host de `b` responde 401 nas seis rotas sem gravar nada; id que só existe em `a` responde 404 `{"message":"Recurso não encontrado"}` em `b`; id que existe nas duas devolve em `b` só os dados de `b`; segredo de `a` removido dá 404 em `a` e `b` segue respondendo.

## Phase 8: Fuso de exibição por empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- `app.timezone` (UTC) não muda. Toda data mostrada continua passando por `App\Support\LocalTime`.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T21 — Fuso de exibição por empresa
      Arquivos: `app/Support/LocalTime.php`, `app/Providers/AppServiceProvider.php`, `app/Providers/TenancyServiceProvider.php`, `app/Console/Commands/CloseSilentAiConversations.php`, `app/Http/Resources/Integrations/ConversationStateResource.php`, `config/app.php`, `config/services.php`, `routes/console.php`, `.env.example`, `tests/Pest.php`, `tests/Feature/Support/LocalTimeTest.php`, `tests/Feature/LocalTimeDisplayTest.php`, `tests/Feature/Console/ScheduleTest.php`, `tests/Feature/Console/HarvestContactEmailsTest.php`, `tests/Feature/Models/ConversationAiClosureTest.php`, `tests/Tenancy/TimezoneIsolationTest.php` (novo)
      Mudança: `LocalTime::timezone()` devolve `TenantSettings::displayTimezone()` dentro de uma empresa e `America/Sao_Paulo` fora. O fuso do Filament sai do `boot` do `AppServiceProvider` e é definido ao iniciar a empresa (e devolvido ao padrão ao encerrar). `ai:close-silent` e `ConversationStateResource` leem `LocalTime::timezone()`. Saem `app.display_timezone`, `services.ai.timezone` e `APP_DISPLAY_TIMEZONE`. Em `routes/console.php` a linha das 03:00 usa provisoriamente `LocalTime::timezone()`. Os testes que trocavam a configuração passam a gravar o fuso da empresa de teste por um helper de `tests/Pest.php`.
      Cobre: RF-41, RF-42
      Acceptance criteria: `grep -r APP_DISPLAY_TIMEZONE app config routes bootstrap database phpunit.xml .env.example` devolve zero linhas; `config('app.display_timezone')` e `config('services.ai.timezone')` não são lidos em `app/` nem em `routes/`; com `a` e `b` em fusos diferentes cada painel e cada resposta da API mostra o fuso da própria empresa.
      Testes: `tests/Tenancy/TimezoneIsolationTest.php` — `a` em `America/Sao_Paulo` e `b` em `America/Manaus` mostram horas diferentes para o mesmo instante UTC no painel; o campo `now` do estado da conversa traz o deslocamento de cada uma; empresa sem fuso usa `America/Sao_Paulo`. `LocalTimeTest` e `LocalTimeDisplayTest` verdes com o preparo novo.

## Phase 9: Arquivos por empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- S3 só pelo disco `s3`, caminho relativo, raiz derivada de `config('app.name')`; nenhuma pasta raiz escrita à mão. Os testes usam disco falso: nada vai a um bucket de verdade.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T22 — Raiz de arquivos por empresa e temporários de upload
      Arquivos: `config/tenancy.php`, `app/Providers/AppServiceProvider.php` ou `config/livewire.php` (se for preciso publicar), `tests/Feature/Config/S3DiskTest.php`, `tests/Tenancy/FilesIsolationTest.php` (novo)
      Mudança: ligar o bootstrapper de arquivos do pacote para os discos `s3` e `local`, com a raiz da empresa abaixo da raiz do produto e sem trocar o `storage_path()` da aplicação. As rotas de upload temporário e de prévia do Livewire passam pela empresa do host. `config/filesystems.php` não muda.
      Cobre: RF-28, RF-30
      Acceptance criteria: a raiz do `s3` em `a` e em `b` são diferentes e começam pela raiz do produto; fora de empresa a raiz é a do produto; o temporário de upload de `a` não aparece na listagem de `b`; `config/filesystems.php` sem diff.
      Testes: `tests/Tenancy/FilesIsolationTest.php` — raízes do `s3` por empresa e fora dela; upload temporário de `a` ausente em `b`. `tests/Feature/Config/S3DiskTest.php` — a raiz do produto vale fora da empresa e, dentro, a raiz começa por ela (mudança anotada em `ENTREGA.md`).
- [ ] T23 — Caminho forjado não alcança arquivo de outra empresa
      Arquivos: `tests/Tenancy/FilesIsolationTest.php`, e, só se um teste falhar, `app/Http/Controllers/MediaController.php`, `app/Http/Controllers/MediaPreviewController.php`, `app/Http/Controllers/QuickMessageImageController.php`
      Mudança: provar com duas empresas que id, caminho com `..` e caminho com a raiz da outra empresa não leem, não listam e não apagam arquivo alheio; se algum caso passar, corrigir no ponto que serve ou apaga o arquivo, mantendo a conferência de pasta existente.
      Cobre: RF-29, RF-09, RF-60, RNF-02
      Acceptance criteria: as três rotas de arquivo respondem 404 em `b` para arquivo de `a`; a listagem de `b` não contém o arquivo; nenhuma tentativa de apagar por caminho forjado em `b` remove o arquivo de `a`.
      Testes: `tests/Tenancy/FilesIsolationTest.php` — `media.show`, `media.preview` e `quick-messages.image` em `b` com id ou caminho de `a` respondem 404; listagem de `b` sem o arquivo; apagar com `..` e com a raiz de `a` deixa o arquivo de `a` existente.

## Phase 10: Cache por empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Redis: nunca `FLUSHALL`; esvaziar só pelo helper `TestCache::flush()`, no banco de teste. Não voltar a suíte para cache em memória.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Autorização continua por permissão e nível nas policies; o cache de permissões é só infraestrutura.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte, todo teste existente alterado ou removido e, se o plano B do cache foi usado, o motivo.

- [ ] T24 — Cache por empresa e cache de permissões
      Arquivos: `config/tenancy.php`, `app/Providers/TenancyServiceProvider.php`, `tests/Tenancy/CacheIsolationTest.php` (novo)
      Mudança: ligar o bootstrapper de cache do pacote (etiqueta por empresa, sobre o Redis). Ao iniciar e ao encerrar a empresa, trocar a chave de cache do `PermissionRegistrar` (uma por empresa) e limpar a coleção em memória. Se os testes mostrarem vazamento que a etiqueta não cobre, trocar por um bootstrapper próprio que muda o prefixo do cache por empresa e registrar a decisão em `ENTREGA.md`.
      Cobre: RF-32, RF-60, RNF-02
      Acceptance criteria: uma chave gravada em `a` não é lida em `b` nem fora de empresa; a checagem de permissão em `b` logo depois de aquecer o cache em `a` devolve o resultado de `b`.
      Testes: `tests/Tenancy/CacheIsolationTest.php` — chave de `a` ausente em `b` e fora de empresa; papel de mesmo nome com permissões diferentes em `a` e `b` responde certo em `b` depois de aquecer `a`.
- [ ] T25 — Avisos com intervalo e limitador da API por empresa
      Arquivos: `app/Providers/AppServiceProvider.php`, `app/Services/Ai/AiFallbackAlerter.php`, `app/Support/RefusedWhatsappNumberAlerter.php`, `tests/Tenancy/CacheIsolationTest.php`
      Mudança: o limitador `integrations` inclui o identificador da empresa na chave e mantém 300 por minuto por IP. Conferir por teste que `Cache::add` dos dois avisos fica por empresa; se não ficar, incluir o identificador da empresa na chave.
      Cobre: RF-32, RF-33, CT-02
      Acceptance criteria: o limite continua 300 por minuto por IP; um 429 em `a` não vale para o mesmo IP em `b`; um aviso com intervalo disparado em `a` não bloqueia o de `b`.
      Testes: `tests/Tenancy/CacheIsolationTest.php` — `AiFallbackAlerter` e `RefusedWhatsappNumberAlerter` disparados em `a` não impedem o mesmo aviso em `b` dentro do intervalo; depois do 429 do IP X em `a`, a próxima requisição do mesmo IP em `b` não responde 429.

## Phase 11: Tempo real por empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-1-empresas/asyncapi.yaml` — contrato do canal por empresa (CT-04)

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host. `npm run build` (no host) porque a fase muda duas views.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Tempo real só pelos observers e por `App\Support\Realtime`: um evento por conversa por transação, depois do commit; falha do Reverb nunca quebra a operação. Nomes de evento e corpos não mudam.
- Nenhuma tela muda de conteúdo, layout ou comportamento. Não clicar em botão de ação de conversa no navegador.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T26 — Canal de tempo real por empresa
      Arquivos: `app/Support/TenantChannel.php` (novo), `app/Events/ConversationChanged.php`, `app/Events/StagesChanged.php`, `app/Events/MessageReceived.php`, `app/Events/ConversationHandedOff.php`, `app/Events/ConversationClosedByAi.php`, `routes/channels.php`, `app/Broadcasting/AtendimentoChannel.php`, `resources/views/filament/pages/atendimento.blade.php`, `resources/views/livewire/realtime-alerts.blade.php`, `tests/Feature/Broadcasting/AtendimentoChannelTest.php`, `tests/Feature/Filament/AtendimentoPageTest.php`, `tests/Tenancy/RealtimeIsolationTest.php` (novo)
      Mudança: `TenantChannel::name()` devolve `atendimento.{id da empresa}` e lança exceção fora de uma empresa. Os cinco eventos usam o helper em `broadcastOn()`. `routes/channels.php` registra `atendimento.{tenant}` e `AtendimentoChannel::join` autoriza só quando o parâmetro é a empresa iniciada e o usuário pode abrir o painel. As duas views escutam o canal vindo do helper. Rodar `npm run build`.
      Cobre: RF-34, RF-35, RF-36, RF-37, RF-09, RF-60, CT-04, UI-02
      Acceptance criteria: `grep -rn "atendimento')" app/Events routes/channels.php resources/views` não encontra o canal sem empresa; os cinco eventos saem só no canal da empresa; a autorização responde 403 para o canal de outra empresa; os testes de "um evento por transação" e "falha do Reverb" passam sem mudança; `npm run build` conclui.
      Testes: `tests/Tenancy/RealtimeIsolationTest.php` — cada um dos cinco eventos disparado em `a` sai no canal de `a`, diferente do de `b`; usuário de `a` autorizado no canal de `a` e 403 no de `b`; sessão de `a` no host de `b` não autorizada em nenhum canal; o HTML das duas telas traz o canal da empresa do host e nunca `Echo.private('atendimento')`. `AtendimentoChannelTest` e `AtendimentoPageTest` passam a afirmar o canal da empresa (anotado em `ENTREGA.md`).

## Phase 12: Filas por empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*`, `queue:work` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- As Actions de envio não mudam; nada chama `WhatsappCloudApi` fora delas. Nos testes o WhatsApp e o e-mail são falsos: nada sai de verdade.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T27 — Filas por empresa com um worker só
      Arquivos: `config/tenancy.php`, `config/queue.php`, `tests/Support/RecordTenantJob.php` (novo, job só de teste), `tests/Tenancy/QueueIsolationTest.php` (novo)
      Mudança: ligar o bootstrapper de fila do pacote: o job despachado dentro de uma empresa carrega o identificador dela e o worker inicia essa empresa antes de rodar e a encerra depois. Vale para `DeliverWhatsappMessage`, `ProcessInboundMedia`, os três e-mails em fila e os avisos em fila, sem mudar as Actions. Conferir que o despacho depois do commit acontece ainda dentro da empresa. Nenhum job de aplicação novo.
      Cobre: RF-22, RF-23, RF-24, RF-60, RNF-07
      Acceptance criteria: um único `queue:work` executa jobs de `a` e de `b`, cada um no banco de quem despachou; a tabela `jobs` existe só no banco central; job de `b` depois de job de `a` não herda nada de `a`.
      Testes: `tests/Tenancy/QueueIsolationTest.php` (fila `database` só nesses testes) — job de `a` grava 1 em `a`, 0 em `b`, 0 no central; job de `a` seguido de job de `b` no mesmo processo, cada um na própria empresa; job de `a` lê o fuso de `a` com fusos diferentes; `AiReplyFailedMail` posto em fila em `a` fica na `jobs` central e não há `jobs` em banco de empresa.

## Phase 13: Agenda por empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*`, `schedule:run` nem o `DemoSeeder` no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Os quatro comandos de negócio (`ai:close-silent`, `ai:abandon-simulations`, `ai:watch-replies`, `contacts:harvest-emails`) e as Actions que eles chamam não mudam.
- Saída e log em português, com "empresa"; e-mails de exemplo em `example.com`.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T28 — Agenda por empresa
      Arquivos: `app/Console/Commands/RunForEachTenant.php` (novo), `routes/console.php`, `tests/Feature/Console/ScheduleTest.php`, `tests/Tenancy/ScheduleIsolationTest.php` (novo)
      Mudança: comando `tenants:each {comando}` que percorre as empresas prontas, entra em cada uma, roda o comando e, se ele falhar numa empresa, grava 1 linha de erro no log com o subdomínio dela e segue para as outras. `routes/console.php` agenda `tenants:each ai:close-silent` e `tenants:each ai:abandon-simulations` de hora em hora e `tenants:each ai:watch-replies` a cada minuto sem sobreposição.
      Cobre: RF-25, RF-26, RF-60, RNF-07
      Acceptance criteria: uma rodada trata a conversa de `a` em `a` e a de `b` em `b`; a falha em `a` não impede `b` e deixa 1 linha de log de erro com o subdomínio de `a`; empresa não pronta é pulada; as frequências são as de hoje.
      Testes: `tests/Tenancy/ScheduleIsolationTest.php` — `ai:close-silent` por empresa; conversa só de `a` não tocada pela execução de `b`; exceção em `a` com `b` concluindo e 1 linha de log com o subdomínio de `a`; empresa com `ready_at` nulo pulada. `tests/Feature/Console/ScheduleTest.php` — mesmas frequências nas entradas `tenants:each ...` (anotado em `ENTREGA.md`).
- [ ] T29 — Colheita às 03:00 do fuso de cada empresa e links no host da empresa
      Arquivos: `app/Console/Commands/RunForEachTenant.php`, `routes/console.php`, `tests/Feature/Console/ScheduleTest.php`, `tests/Tenancy/ScheduleIsolationTest.php`, `tests/Tenancy/TenantLinksTest.php` (novo)
      Mudança: `tenants:each` ganha `--local-time=HH:MM`: roda o comando só nas empresas em que a hora local está no intervalo de 15 minutos que começa nesse horário. `routes/console.php` agenda `tenants:each "contacts:harvest-emails --open" --local-time=03:00` a cada 15 minutos, sem sobreposição. O link "abrir no Chat" do e-mail e do log de `ai:watch-replies` sai no host da empresa pela raiz de URL de T12; esta tarefa prova.
      Cobre: RF-27, RF-67, RF-25
      Acceptance criteria: a colheita de cada empresa é devida às 03:00 do fuso dela e uma vez por dia local; o link do e-mail de cada empresa começa pela base da URL dela, com esquema e porta de `APP_URL`, nunca pelo domínio central.
      Testes: `tests/Tenancy/ScheduleIsolationTest.php` — `a` em `America/Sao_Paulo` e `b` em `America/Manaus`, viajando no tempo: instantes UTC diferentes e nenhuma execução repetida no mesmo dia local. `tests/Tenancy/TenantLinksTest.php` — numa rodada de `ai:watch-replies`, link de `a` pela base de `a` e de `b` pela de `b`; com `APP_URL` em `http` e porta 8000 os links trazem `http` e `:8000`.

## Phase 14: Comando que cria uma empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais.
- Nunca rodar `tenants:create` no ambiente local: o comando é exercitado só pelos testes, que criam bancos com o prefixo `teste_empresa_`.
- O único `DROP DATABASE` de código de aplicação é o desfazer do `CreateTenant`, e só para o banco que a própria execução criou ou o de uma empresa não pronta. Banco pré-existente nunca é apagado.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Regra de negócio na Action (`handle()`), comando como casca fina. Papel atribuído por `UserRole::SuperAdmin`; autorização segue nas policies.
- Senha e segredo: mostrados uma vez no terminal, nunca em log; senha só como hash, segredo só cifrado. Saída em português, com "empresa"; nunca "tenant" nem "inquilino". E-mails de exemplo em `example.com`.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte (teto: 2 vezes a linha de base; estes testes criam banco de propósito, mantenha-os poucos).

- [ ] T30 — Action que cria uma empresa, com desfazer
      Arquivos: `app/Actions/Tenants/CreateTenant.php` (novo), `app/Actions/Tenants/TenantCreationFailed.php` (novo), `app/Support/CreatedTenant.php` (novo), `tests/Tenancy/CreateTenantTest.php` (novo)
      Mudança: `CreateTenant::handle(nome, subdomínio, nome da pessoa, e-mail)` em passos nomeados: validar (formato, reservados, e-mail, subdomínio usado por empresa pronta); recusar se o banco que usaria já existe sem empresa, dizendo o nome; limpar o que sobrou de uma empresa não pronta de mesmo subdomínio; criar registro (com `ready_at` nulo) e domínio; criar o banco; migrations de empresa; `InitialContent::install()`; configurações iniciais (segredo gerado, fuso `America/Sao_Paulo`); primeira pessoa com senha gerada e papel Super Admin; marcar `ready_at`. Falha num passo: desfaz o que a execução criou e lança `TenantCreationFailed` com o passo e o estado `desfeita`; se o desfazer falha, `ready_at` fica nulo e o estado é `não pronta`. O resultado traz endereço, e-mail, senha e segredo uma única vez.
      Cobre: RF-17, RF-18, RF-20, RF-21, RF-05, RF-06, RF-13, RNF-03
      Acceptance criteria: sucesso deixa uma empresa pronta com o conteúdo do `InitialContent` e exatamente 1 usuário Super Admin; falha forçada em cada um dos cinco passos não deixa registro, domínio nem banco; falha do desfazer deixa a empresa não pronta e inacessível; nova execução sobre empresa não pronta recria do zero; banco pré-existente sem empresa é recusado e fica intacto.
      Testes: `tests/Tenancy/CreateTenantTest.php` — sucesso (conteúdo, 1 usuário, senha só hash, segredo só cifrado); falha em criar banco, migrations, modelo padrão, configurações e primeira pessoa (nada sobra, 404 no subdomínio, estado `desfeita`); falha do desfazer (estado `não pronta`, 404, login impossível); recriação sobre não pronta (1 usuário, nenhum dado anterior); banco pré-existente (recusa com o nome, banco intacto, nenhum registro).
- [ ] T31 — Comando `tenants:create`
      Arquivos: `app/Console/Commands/CreateTenantCommand.php` (novo), `tests/Tenancy/CreateTenantCommandTest.php` (novo)
      Mudança: `tenants:create {name} {subdomain} {admin_name} {admin_email}`, casca fina sobre `CreateTenant`. Sucesso (código 0): endereço, e-mail, senha gerada e segredo da API. Recusa (código diferente de 0): o campo recusado ou o banco pré-existente. Falha: o passo e o estado final. Saída em português.
      Cobre: RF-17, RF-18, RF-19, RF-20, RF-21, RF-07, UI-03, CT-05
      Acceptance criteria: código 0 no sucesso e diferente de 0 nas recusas e falhas; a saída nomeia o campo recusado; a primeira pessoa abre o quadro, o Chat e Marketing → Público com 200; nenhuma saída contém "tenant" nem "inquilino"; senha e segredo ausentes do log.
      Testes: `tests/Tenancy/CreateTenantCommandTest.php` — sucesso com os quatro dados na saída; subdomínio inválido, cada um dos seis reservados, já usado e e-mail inválido com código diferente de 0, campo nomeado e nada criado; as três páginas com 200 para a primeira pessoa no host da empresa criada; vocabulário da saída; senha e segredo fora do log.

## Phase 15: Comando de configurações e migrations por empresa

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais.
- Nunca rodar `tenants:settings`, `tenants:migrate` nem `sail artisan migrate` no ambiente local: só a suíte os exercita, no `testing` e nos bancos de prefixo `teste_empresa_`.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Regra de negócio nas Actions (`handle()`), comando como casca fina. Segredo novo mostrado uma vez, nunca em log. Saída em português, com "empresa".
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T32 — Comando `tenants:settings`
      Arquivos: `app/Actions/Tenants/RotateIntegrationSecret.php` (novo), `app/Actions/Tenants/SetDisplayTimezone.php` (novo), `app/Console/Commands/TenantSettingsCommand.php` (novo), `tests/Tenancy/TenantSettingsCommandTest.php` (novo)
      Mudança: `tenants:settings {subdomain} {--new-secret} {--timezone=}`. `RotateIntegrationSecret` gera o segredo, grava cifrado e devolve o texto uma vez; o antigo deixa de valer na hora. `SetDisplayTimezone` aceita só identificador IANA existente. O comando entra na empresa pelo subdomínio e mostra o segredo novo e a confirmação do fuso; fuso ou empresa inexistente terminam com código diferente de 0 sem mudar nada.
      Cobre: RF-52, RF-53, RF-54, RF-07, UI-03, CT-06, RNF-03
      Acceptance criteria: depois de `--new-secret` o segredo antigo responde 401 e o novo passa; `--timezone` muda só a empresa indicada; fuso inválido e subdomínio inexistente terminam com código diferente de 0 e nada muda; a saída não contém "tenant".
      Testes: `tests/Tenancy/TenantSettingsCommandTest.php` — rotação do segredo (401 no antigo, passa no novo, texto só na saída); `America/Manaus` em `a` não muda `b`; `Marte/Olympus` recusado com o fuso intacto; subdomínio inexistente recusado; vocabulário da saída.
- [ ] T33 — `tenants:migrate` segue adiante quando uma empresa falha
      Arquivos: `app/Console/Commands/MigrateTenants.php` (novo), `app/Providers/TenancyServiceProvider.php`, `tests/Tenancy/MigrateTenantsTest.php` (novo)
      Mudança: `tenants:migrate` passa a ser a versão da aplicação, que estende a do pacote: aplica as migrations de empresa em cada empresa pronta, captura a falha de uma, informa qual falhou e segue; termina com código diferente de 0 se alguma falhou. `migrate` continua só com as centrais.
      Cobre: RF-03, RF-04, CT-08, RNF-07
      Acceptance criteria: com três empresas em que a segunda falha, a primeira e a terceira terminam migradas e a saída identifica a segunda; `migrate` no central não cria tabela de negócio.
      Testes: `tests/Tenancy/MigrateTenantsTest.php` — `migrate` central sem tabela de negócio; `principal`, `a` e `b` com uma migration de teste, numa pasta temporária, que falha só na segunda; depois de `tenants:migrate`, `a` e `b` com o mesmo conjunto de tabelas.

## Phase 16: Ambiente local, seeder e CI

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais.
- Nunca rodar o `DemoSeeder`, `db:seed`, `composer setup` nem `tenants:*` no ambiente local: o seeder é exercitado só pelos testes, com o prefixo `teste_empresa_`. Recriar o ambiente local é passo do dono.
- O código do seeder não contém `DROP DATABASE` e não apaga nem altera banco que já existe.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`.
- Nunca ler o `.env` (o `.env.example` pode ser lido e editado); nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Dados de exemplo sempre inventados: nomes, telefones, links e e-mails (em `example.com`). Chaves de integração sem valor no `.env.example`.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-1-empresas/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T34 — `DemoSeeder` com duas empresas de exemplo
      Arquivos: `database/seeders/DemoSeeder.php`, `database/seeders/DatabaseSeeder.php`, `tests/Feature/Seeders/DemoSeederTest.php` (movido para `tests/Tenancy/DemoSeederTest.php`)
      Mudança: em `local`, o seeder cria a empresa `exemplo` (pelo `CreateTenant`, trocando depois a senha da primeira pessoa para `password`) com o conteúdo de hoje e a empresa `exemplo2`, menor, também com `admin@example.com` e `password`. Antes de criar qualquer coisa confere se o banco de alguma das duas já existe: se existir, para com mensagem que traz o nome do banco e o que o dono deve fazer. Fora de `local` não cria nada.
      Cobre: RF-56, RF-68, RNF-05
      Acceptance criteria: depois do seeder existem exatamente 2 empresas; a primeira tem os usuários e conversas de hoje; a segunda tem `admin@example.com` Super Admin, menos conversas e nenhum registro da primeira; banco pré-existente faz o seeder parar com o nome do banco e sem alterar nada; `grep -i "drop database" database/seeders/` devolve zero linhas.
      Testes: `tests/Tenancy/DemoSeederTest.php` — seeder rodado uma vez por arquivo; casos de hoje dentro da primeira empresa; 2 empresas; conteúdo da segunda; fora de `local` nenhuma empresa; banco pré-existente (erro, nome na mensagem, banco intacto); seeder sem `DROP DATABASE`; todos os e-mails em `@example.com`.
- [ ] T35 — `.env.example`, `composer setup`, `phpunit.xml` e CI
      Arquivos: `.env.example`, `composer.json`, `phpunit.xml`, `.github/workflows/tests.yml`, `tests/Feature/Config/EnvExampleTest.php` (novo), `tests/Feature/Config/CiWorkflowTest.php`
      Mudança: `.env.example` com `DB_CONNECTION=pgsql` (linhas `DB_*` com valores de exemplo), `PRODUCT_DOMAIN=localhost`, `N8N_PLATFORM_SECRET=` sem valor, `CACHE_STORE=redis`, `SESSION_DOMAIN` vazio, sem `N8N_INTEGRATION_SECRET` e sem `APP_DISPLAY_TIMEZONE`. `composer setup` continua com `migrate --force`, agora só central, sem criar empresa. No workflow, conferir que o usuário do PostgreSQL pode criar banco e que o passo do `testing` continua. `phpunit.xml` revisado.
      Cobre: RF-55, RF-57, RF-42, CT-07, RNF-03
      Acceptance criteria: `.env.example` traz as chaves novas e não traz as duas removidas; nenhuma chave de integração tem valor; `phpunit.xml` sem `CACHE_STORE` igual a `array` e sem `N8N_INTEGRATION_SECRET`; o workflow tem `redis`, `composer setup` e `composer ci:check`.
      Testes: `tests/Feature/Config/EnvExampleTest.php` — chaves presentes, chaves removidas ausentes, integração sem valor, `phpunit.xml` sem cache em memória. `tests/Feature/Config/CiWorkflowTest.php` — serviço `redis` e os dois passos do Composer.

## Phase 17: Documentação e entrega

Antes de implementar, leia:
1. `.spec/features/fase-1-empresas/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-1-empresas/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host. `npm run build` (no host) uma última vez.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` em massa nem `docker compose down -v` nos bancos locais. Não rodar `sail artisan migrate`, `tenants:*` nem o `DemoSeeder` no ambiente local.
- Os "Passos do dono" são escritos em `ENTREGA.md` para ele rodar; nenhum deles é executado aqui, inclusive os `DROP DATABASE` das empresas de exemplo e o `migrate:fresh --seed`.
- No `CLAUDE.md`, a seção "Regras absolutas" muda somente na frase sobre o banco de teste; as quatro regras (banco, produção, git, n8n) ficam como estão. Confira o `git diff` antes do commit.
- Commit só na branch de feature corrente; nunca `merge`, nunca `push`, nunca na `main`. Pare no último commit local.
- Nunca ler o `.env`; nunca acessar produção; nunca chamar o n8n nem rodar `ai:publish-workflow`.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.

- [ ] T36 — Auditoria do isolamento e do que não muda
      Arquivos: `tests/Tenancy/IsolationMatrixTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php` (novo)
      Mudança: `IsolationMatrixTest` confere que existe pelo menos um teste para cada um dos 11 pontos do RF-60 (lista fixa de arquivos e nomes; falha se um sumir). `RepositoryAuditTest` faz as buscas da SPEC: `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE` com zero ocorrências em `app/`, `config/`, `routes/`, `bootstrap/`, `database/`, `phpunit.xml` e `.env.example`; o domínio de exemplo configurado com zero ocorrências em `app/`, `routes/`, `resources/`, `bootstrap/` e `database/`; nenhum `handle()` de `app/Actions/Atendimento` e `app/Actions/Contacts` recebe `Tenant`; a lista de páginas e Resources do painel é a de antes da fase; `phpstan.neon` sem `ignoreErrors` e sem baseline. Termos montados por concatenação.
      Cobre: RF-60, RF-62, RF-08, RF-42, RF-07, UI-02, RNF-01, RNF-02
      Acceptance criteria: os 11 pontos do RF-60 têm teste verde com duas empresas; as buscas do RF-08 e do RF-42 devolvem zero; nenhuma Action existente recebe empresa; o painel tem as mesmas páginas e Resources.
      Testes: `tests/Tenancy/IsolationMatrixTest.php` e `tests/Feature/Config/RepositoryAuditTest.php`.
- [ ] T37 — `CLAUDE.md`, `AGENTS.md` e `docs/agents/`
      Arquivos: `CLAUDE.md`, `AGENTS.md`, `docs/agents/project_overview.md`, `docs/agents/architecture.md`, `docs/agents/tech_stack.md`, `docs/agents/coding_guidelines.md`, `docs/agents/domain_rules.md`, `docs/agents/api_contracts.md`, `docs/agents/data_model.md`, `docs/agents/dependencies.md`, `tests/Feature/Docs/AgentDocsTest.php` (novo)
      Mudança: atualizar à mão o que deixou de ser verdade ("para uma empresa só", "canal privado único `atendimento`", cache em banco como padrão, `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE` em uso, seeder com uma empresa, agenda única, portões no host). Descrever banco central e por empresa, as duas pastas de migrations, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate`, as duas empresas do seeder, o arranjo de teste e o prefixo `teste_empresa_`. No `CLAUDE.md`, "Regras absolutas" muda só na frase do banco de teste. `docs/agents/` mantém o aviso do `/ai-context`.
      Cobre: RF-64, RF-65
      Acceptance criteria: nenhum dos arquivos traz as afirmações antigas; os comandos novos e as duas empresas do seeder estão descritos; o `git diff` da seção "Regras absolutas" mostra mudança só na frase sobre o banco de teste.
      Testes: `tests/Feature/Docs/AgentDocsTest.php` — as afirmações antigas ausentes e os comandos novos presentes nos três conjuntos de documentos.
- [ ] T38 — Entrega final ao dono
      Arquivos: `.spec/features/fase-1-empresas/ENTREGA.md`
      Mudança: fechar `ENTREGA.md` com a duração final da suíte contra o teto, a lista completa de testes alterados ou removidos com o comportamento que deixou de existir, os "Passos do dono" copiados do PLAN.md (ajuste do `.env`, `DROP DATABASE` de `empresa_exemplo` e `empresa_exemplo2`, `migrate:fresh --seed`, limpeza do cache, credenciais e publicação do fluxo no n8n) e a confirmação de que nada foi publicado no n8n. Rodar os três portões e `npm run build` uma última vez e parar no último commit local.
      Cobre: RF-58, RF-59, RF-50, RNF-01, RNF-04, RNF-06, UI-02
      Acceptance criteria: `ENTREGA.md` contém os dois `DROP DATABASE` pelos nomes exatos, a duração final menor ou igual ao teto e a lista de testes alterados; os três portões e `npm run build` passam; nenhum comando dos "Passos do dono" foi executado; nenhum `merge` nem `push` foi feito.
      Testes: os três portões e `npm run build` verdes; conferência do conteúdo de `ENTREGA.md`.
