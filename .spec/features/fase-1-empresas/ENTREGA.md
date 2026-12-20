# Entrega — Fase 1 (empresas)

Registro de quem executa o plano: a linha de base da suíte, a duração ao fim de cada fase, os testes existentes que mudaram e os passos que ficam para o dono.

## Linha de base

Medida em 2026-12-19, na branch `feature/fase-1-empresas`, commit `9551c48`, antes de qualquer mudança de código, com `vendor/bin/sail test --compact`.

| Medida | Valor |
| --- | --- |
| Resultado | passou (0 falhas) |
| Testes | 2.239 |
| Asserções | 8.337 |
| Duração informada pelo Pest | 335,1 s (5 min 35 s) |
| Duração de relógio do comando | 336,9 s (5 min 37 s) |
| **Teto (2 vezes a duração do Pest)** | **670,1 s (11 min 10 s)** |

A comparação de cada fase usa a duração informada pelo Pest (`duration_ms`), na mesma máquina. Passar do teto reprova a fase (RNF-04).

## Duração por fase

| Fase | Data | Testes | Duração (Pest) | Dentro do teto? |
| --- | --- | --- | --- | --- |
| Linha de base | 2026-12-19 | 2.239 | 335,1 s | — |
| 1 — Linha de base e cache no Redis | 2026-12-19 | 2.250 | 361,6 s (6 min 2 s) | Sim (1,08 vez a linha de base) |
| 2 — Pacote de empresas e banco central | 2026-12-19 | 2.308 (esperado: 2.250 + 58 novos) | não medida na sessão (ver nota) | a conferir no portão do `ralph.sh` |
| 3 — Migrations de empresa e suíte dentro de uma empresa de teste | 2026-12-19 | 2.345 (2.308 + 37 novos) | 365,1 s em `tests/Feature` e `tests/Unit` + 7,6 s em `tests/Tenancy` = cerca de 373 s (6 min 13 s) | Sim (1,11 vez a linha de base); a conferir no portão do `ralph.sh` |

Fase 1: 0 falhas, 8.366 asserções. Os 11 testes a mais são `CacheStoreTest` (7) e `CiWorkflowTest` (4). Depois da rodada, os bancos 0 e 1 do Redis (desenvolvimento) seguiam com as mesmas chaves de antes e o banco 15 (cache de teste) ficou vazio.

Fase 2: a sessão que implementou a fase não rodou a suíte completa, por instrução do `ralph.sh` (o portão 2 dele roda `vendor/bin/sail test --compact` depois da sessão); a duração desta linha sai desse portão e deve ser copiada para cá. Na sessão rodaram juntos os testes que tangem a fase (`tests/Feature/Tenancy`, `tests/Unit/Support/SubdomainTest.php`, `tests/Feature/Support/TenantUrlTest.php`, `tests/Feature/Database`, `tests/Feature/Config`, `tests/Feature/Http`, `tests/Feature/Jobs`, `tests/Feature/Seeders`, `tests/Feature/Broadcasting`): 201 testes, 0 falhas, 70,3 s. PHPStan nível 7 com 0 erros e Pint limpo. Os 58 testes novos são `PackageSetupTest` (14), `CentralTablesTest` (8), `SubdomainTest` (28) e `TenantUrlTest` (8). Nenhum banco foi criado: `sail artisan migrate` e `tenants:*` não foram rodados no ambiente local; as duas tabelas centrais novas só existem no banco `testing`.

Fase 3: a suíte completa num comando só fica para o portão 2 do `ralph.sh` (instrução da sessão). Como a tarefa T09 é "rodar a suíte e corrigir o que falhar", a sessão rodou `vendor/bin/sail test --compact tests/Feature tests/Unit` inteiro dentro da empresa `principal`: 2.308 testes, 0 falhas, 8.494 asserções, 365,1 s. `tests/Tenancy` rodou à parte: 37 testes, 0 falhas, 151 asserções, 7,6 s. A soma (cerca de 373 s) é a duração anotada na tabela; o número do portão deve substituí-la. PHPStan nível 7 com 0 erros e Pint limpo.

- Nenhum teste de `tests/Feature` falhou pelo arranjo novo além dos três arquivos listados abaixo (testes sobre o banco central e sobre "nenhuma empresa iniciada"); `tests/Feature/Config/S3DiskTest.php` passou sem mudança. Nenhum código de aplicação mudou nesta fase.
- Os 37 testes novos são `CentralSchemaTest` (8), `DataIsolationTest` (12) e `TestTenantsGuardTest` (17).
- O arranjo cria `teste_empresa_principal` uma vez por rodada (e `teste_empresa_a` e `teste_empresa_b` só quando roda um teste de `tests/Tenancy`); o custo medido do arranjo inteiro é de 2 a 3 s. O teste "a leftover of an interrupted run..." refaz o arranjo uma vez, de propósito.
- Depois de cada rodada da sessão, a lista de bancos do PostgreSQL não tinha nenhum banco com `teste_empresa_` (conferido por leitura em `pg_database`). Nenhum banco de prefixo `empresa_` existia antes nem foi criado: `sail artisan migrate`, `tenants:*` e o `DemoSeeder` não foram rodados no ambiente local.
- `tests/TestCase.php` estava na lista de arquivos de T08 e não precisou mudar: o Laravel chama `setUpInTestTenant()` e `setUpTwoTenants()` sozinho, pelo nome do trait.
- Para a fase 4 em diante: um teste de `tests/Feature` que precisa do banco central puro chama `tenancy()->end()` no preparo; em `tests/Tenancy` a limpeza só esvazia as empresas do arranjo que o teste iniciou (pelo evento do pacote), então `Event::fake()` sem lista de eventos desliga também o início da empresa.

## Testes alterados ou removidos

Nenhum teste removido até aqui.

| Fase | Arquivo | O que mudou | Comportamento que deixou de existir |
| --- | --- | --- | --- |
| 1 | `tests/Feature/Actions/ReceiveWhatsappMessageTest.php` | No teste "e-mails the administrators, once per window, when a message is refused for an unknown number", `Cache::flush()` virou `TestCache::flush()` (e saiu o `use` de `Cache`). | Nenhum: o teste afirma o mesmo; só a limpeza de cache passou pelo helper com guarda. |
| 1 | `tests/TestCase.php` | Ganhou `setUp()`, que esvazia o cache de teste antes de cada teste. | Nenhum: com `CACHE_STORE=array` cada teste já começava com o cache vazio. |
| 2 | `tests/Feature/Database/ConsolidatedSchemaTest.php` | No teste "keeps every table of the parts that stay", a lista exata de tabelas ganhou `domains` e `tenants`. | Nenhum: a lista continua exata; o banco (ainda único nesta fase) passou a ter as duas tabelas centrais de empresas. |
| 3 | `tests/Pest.php` | `tests/Feature` deixou de usar `RefreshDatabase` e passou a usar o trait `Tests\Support\InTestTenant` (empresa `principal`, transação na conexão central e na da empresa). | Nenhum: cada teste continua começando com o banco vazio e sem ver o que o anterior gravou; só mudou onde o esquema nasce. |
| 3 | `tests/Feature/Database/ConsolidatedSchemaTest.php` | Passou a ler `database_path('migrations/tenant')`. No teste "keeps every table of the parts that stay", a lista exata de tabelas perdeu `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `tenants` e `domains`. | O banco único deixou de existir: o banco da empresa não tem as tabelas de fila nem as de empresas (ficam no central, conferidas em `tests/Tenancy/CentralSchemaTest.php`), e as tabelas `cache` e `cache_locks` saíram do sistema com o cache no Redis (a migration foi removida). |
| 3 | `tests/Feature/Tenancy/CentralTablesTest.php` | Ganhou `beforeEach(fn () => tenancy()->end())` (preparo: os testes são sobre o banco central). No teste "the ready scope and isReady follow the ready date", a consulta afirmada ganhou `->whereKey(['pronta', 'pendente'])`. | Nenhum: o escopo `ready()` continua devolvendo só a empresa pronta; o banco central de teste agora já tem a empresa `principal` (pronta), que o filtro tira da comparação. |
| 3 | `tests/Feature/Tenancy/PackageSetupTest.php` | Ganhou `beforeEach(fn () => tenancy()->end())`. | Nenhum: preparo. Com a empresa de teste iniciada a conexão padrão é a da empresa; a afirmação "a conexão central é a padrão" vale fora de empresa, como antes. |
| 3 | `tests/Feature/Support/TenantUrlTest.php` | O teste "without a company given or started there is no base to build" encerra a empresa de teste antes de afirmar. | Nenhum: preparo. |

## Passos do dono

A lista completa é copiada do `PLAN.md` na última tarefa do plano (T38). Quem executa não roda nenhum destes comandos.
