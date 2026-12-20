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
| 4 — Identificação pelo domínio e página central | 2026-12-19 | 2.392 (2.345 + 47 novos) | não medida inteira na sessão (ver nota); 315,6 s nos 1.433 testes que tangem a fase | a conferir no portão do `ralph.sh` |
| 5 — Sessão e login por empresa | 2026-12-19 | 2.411 (2.392 + 19 novos) | não medida inteira na sessão (ver nota); 43,5 s nos 233 testes que tangem a fase | a conferir no portão do `ralph.sh` |
| 6 — Chamada ao n8n com o segredo da plataforma | 2026-12-19 | 2.427 (2.411 + 16 novos) | não medida inteira na sessão (ver nota); 44,2 s nos 268 testes que tangem a fase | a conferir no portão do `ralph.sh` |

Fase 1: 0 falhas, 8.366 asserções. Os 11 testes a mais são `CacheStoreTest` (7) e `CiWorkflowTest` (4). Depois da rodada, os bancos 0 e 1 do Redis (desenvolvimento) seguiam com as mesmas chaves de antes e o banco 15 (cache de teste) ficou vazio.

Fase 2: a sessão que implementou a fase não rodou a suíte completa, por instrução do `ralph.sh` (o portão 2 dele roda `vendor/bin/sail test --compact` depois da sessão); a duração desta linha sai desse portão e deve ser copiada para cá. Na sessão rodaram juntos os testes que tangem a fase (`tests/Feature/Tenancy`, `tests/Unit/Support/SubdomainTest.php`, `tests/Feature/Support/TenantUrlTest.php`, `tests/Feature/Database`, `tests/Feature/Config`, `tests/Feature/Http`, `tests/Feature/Jobs`, `tests/Feature/Seeders`, `tests/Feature/Broadcasting`): 201 testes, 0 falhas, 70,3 s. PHPStan nível 7 com 0 erros e Pint limpo. Os 58 testes novos são `PackageSetupTest` (14), `CentralTablesTest` (8), `SubdomainTest` (28) e `TenantUrlTest` (8). Nenhum banco foi criado: `sail artisan migrate` e `tenants:*` não foram rodados no ambiente local; as duas tabelas centrais novas só existem no banco `testing`.

Fase 3: a suíte completa num comando só fica para o portão 2 do `ralph.sh` (instrução da sessão). Como a tarefa T09 é "rodar a suíte e corrigir o que falhar", a sessão rodou `vendor/bin/sail test --compact tests/Feature tests/Unit` inteiro dentro da empresa `principal`: 2.308 testes, 0 falhas, 8.494 asserções, 365,1 s. `tests/Tenancy` rodou à parte: 37 testes, 0 falhas, 151 asserções, 7,6 s. A soma (cerca de 373 s) é a duração anotada na tabela; o número do portão deve substituí-la. PHPStan nível 7 com 0 erros e Pint limpo.

- Nenhum teste de `tests/Feature` falhou pelo arranjo novo além dos três arquivos listados abaixo (testes sobre o banco central e sobre "nenhuma empresa iniciada"); `tests/Feature/Config/S3DiskTest.php` passou sem mudança. Nenhum código de aplicação mudou nesta fase.
- Os 37 testes novos são `CentralSchemaTest` (8), `DataIsolationTest` (12) e `TestTenantsGuardTest` (17).
- O arranjo cria `teste_empresa_principal` uma vez por rodada (e `teste_empresa_a` e `teste_empresa_b` só quando roda um teste de `tests/Tenancy`); o custo medido do arranjo inteiro é de 2 a 3 s. O teste "a leftover of an interrupted run..." refaz o arranjo uma vez, de propósito.
- Depois de cada rodada da sessão, a lista de bancos do PostgreSQL não tinha nenhum banco com `teste_empresa_` (conferido por leitura em `pg_database`). Nenhum banco de prefixo `empresa_` existia antes nem foi criado: `sail artisan migrate`, `tenants:*` e o `DemoSeeder` não foram rodados no ambiente local.
- `tests/TestCase.php` estava na lista de arquivos de T08 e não precisou mudar: o Laravel chama `setUpInTestTenant()` e `setUpTwoTenants()` sozinho, pelo nome do trait.
- Para a fase 4 em diante: um teste de `tests/Feature` que precisa do banco central puro chama `tenancy()->end()` no preparo; em `tests/Tenancy` a limpeza só esvazia as empresas do arranjo que o teste iniciou (pelo evento do pacote), então `Event::fake()` sem lista de eventos desliga também o início da empresa.

Fase 4: a suíte completa fica para o portão 2 do `ralph.sh` (instrução da sessão); a duração desta linha sai desse portão e deve ser copiada para cá. Como a fase põe um middleware global na frente de toda requisição e muda a raiz de toda URL gerada na suíte, a sessão rodou num comando só todos os arquivos de `tests/Feature` e `tests/Unit` que fazem requisição, usam Livewire, geram URL ou e-mail (91 arquivos, achados por busca), mais `tests/Feature/Console`, `tests/Feature/Seeders` e `tests/Tenancy`: 1.433 testes, 0 falhas, 5.794 asserções, 315,6 s. Esse recorte reúne os testes mais lentos da suíte (painel e Livewire); o que ficou de fora (Actions, Models, Policies e outros sem requisição) não passa pelo código alterado. PHPStan nível 7 com 0 erros, Pint limpo e `npm run build` concluído.

- Os 47 testes novos são `tests/Tenancy/HostRoutingTest.php` (41), cinco casos em `tests/Feature/Support/TenantUrlTest.php` e um em `tests/Feature/Http/HomeRouteTest.php`.
- Nenhum teste existente precisou mudar de afirmação: com a raiz de URL forçada ao iniciar a empresa fora de requisição, as chamadas relativas da suíte (`$this->get('/admin')`) já saem no host da empresa `principal` e atravessam `IdentifyTenantByHost`.
- A empresa é achada pelo subdomínio do host, que é o `id` dela (`Tenant::ready()->find()`), sob `config('tenancy.product_domain')`; a tabela `domains` não é consultada na identificação. Assim, trocar o domínio do produto na configuração muda os hosts aceitos sem tocar em dado (RF-08), o que o teste "changing the product domain changes the hosts that answer" prova. O domínio central é só o valor de `tenancy.product_domain` (a lista `tenancy.central_domains`, montada com o mesmo valor quando a configuração é carregada, não é lida pelo middleware).
- O middleware não exige o formato do RF-05 no host (3 a 40 caracteres): só um rótulo de `a-z`, `0-9` e hífen. As empresas de teste fixadas pelo plano são `a` e `b`, de um caractere; o formato continua sendo exigido na criação da empresa (T30).
- Fora de requisição, além da raiz, o esquema do gerador de URL também é forçado para o de `APP_URL` (`TenantUrl::forceAsRoot`), e os dois voltam ao encerrar a empresa (`TenantUrl::releaseRoot`). Nada no código da aplicação forçava raiz ou esquema antes, então "devolver a raiz original" é tirar a força.
- A rota `/` está em `bootstrap/app.php` (`then:` do `withRouting`), fora do grupo `web`. `EnsureTenant` é o primeiro middleware dos grupos `web` e `api` e o primeiro, persistente, do painel; a rota de atualização do Livewire e `broadcasting/auth` usam o grupo `web` e respondem 404 no domínio central (provado em `HostRoutingTest`).
- Nesta fase os arquivos, o cache e a sessão ainda não são por empresa (T15, T22, T24): os testes das rotas de arquivo provam a separação pelo banco (mesmo id nas duas empresas, cada host lê o seu registro), e a suíte usa `SESSION_DRIVER=array`.
- Para as fases seguintes: em `tests/Tenancy`, uma requisição no host de uma empresa deixa essa empresa iniciada (e a raiz de URL forçada para ela) até o fim do teste ou até outra requisição; uma requisição no domínio central ou em host desconhecido encerra a empresa. Helpers novos em `tests/Pest.php`: `centralUrl($path)`; em `HostRoutingTest.php`: `signInAt($tenant)`, `subdomainUrl()`, `refreshBoardOf()`.
- `sail artisan migrate`, `tenants:*` e o `DemoSeeder` não foram rodados no ambiente local; só `route:list` (leitura, sem banco) para conferir as rotas do Livewire e de `broadcasting/auth`.

Fase 5: a suíte completa fica para o portão 2 do `ralph.sh` (instrução da sessão); a duração desta linha sai desse portão e deve ser copiada para cá. Na sessão rodaram juntos `tests/Tenancy`, `tests/Feature/Http`, `tests/Feature/Config`, `tests/Feature/Broadcasting`, `tests/Feature/Support/TenantUrlTest.php` e os testes de `tests/Feature/Filament` que passam por login ou sessão (`ChatPageTest`, `AdminPanelLayoutTest`, `AiSimulatorPageTest`, `PasswordResetTest`, `AtendimentoPageTest`): 233 testes, 0 falhas, 844 asserções, 43,5 s. PHPStan nível 7 com 0 erros e Pint limpo.

- Os 19 testes novos são `tests/Tenancy/SessionIsolationTest.php`. Antes do middleware, com a mesma pessoa (mesmo id, e-mail e senha gravada) nas duas empresas, a sessão de `a` abria o painel de `b` na suíte; esse é o caso que o teste prova.
- `BindSessionToTenant` grava na sessão a chave `tenant_id` (constante `SESSION_KEY`) com o id da empresa do host. Sessão sem a chave é marcada; sessão com a chave de outra empresa é invalidada (dados apagados, id e token CSRF novos) e marcada com a empresa do host, e a requisição segue como de visitante, o que leva ao login do host. O login é encerrado pela sessão, não por `Auth::logout()`: o `logout()` procuraria o id da sessão no banco da empresa do host e trocaria o `remember_token` de uma pessoa que não tem nada com isso.
- No painel o middleware está escrito logo depois de `StartSession` na lista do `AdminPanelProvider`. No grupo `web` ele é acrescentado ao fim e levado para logo depois de `StartSession` pela lista de prioridade (`appendToPriorityList` em `bootstrap/app.php`); o teste "the session is bound to the company right after it starts..." confere a posição em cinco rotas (login, Atendimento, atualização do Livewire, `media.show`, `marketing.export-emails`).
- `SESSION_DOMAIN` ficou sem valor no `.env.example` (era `null`, que o Laravel também lê como vazio); `config/session.php` não mudou, o padrão já era `env('SESSION_DOMAIN')` sem valor. O teste do cookie lê a configuração efetiva: se o `.env` local tiver `SESSION_DOMAIN` preenchido, ele falha (o passo 1 dos passos do dono manda deixar vazio).
- A suíte continua com `SESSION_DRIVER=array`: num teste, as requisições dividem uma sessão só, como um navegador que mandasse o mesmo cookie aos dois hosts. É o pior caso do RF-16 e o que os testes exercitam; com `SESSION_DRIVER=database` a tabela `sessions` de cada empresa já separa antes.
- Policies e `Gate::before` não mudaram.

Fase 6: a suíte completa fica para o portão 2 do `ralph.sh` (instrução da sessão); a duração desta linha sai desse portão e deve ser copiada para cá. Na sessão rodaram juntos `tests/Tenancy`, `tests/Feature/Docs`, `tests/Feature/Config`, `tests/Feature/Services/N8nClientTest.php`, `PublishAiWorkflowTest`, `WatchAiRepliesTest`, `SecretTest` e os testes do Simulador e de "Fazer a IA responder" (`RequestAiReplyTest`, `SendSimulatedLeadMessageTest`, `RequestAiReplyButtonTest`, `ConversationThreadReplyTest`, `SimulationThreadTest`, `StartSimulationFormTest`, `AiSimulatorPageTest`): 268 testes, 0 falhas, 1.448 asserções, 44,2 s. PHPStan nível 7 com 0 erros e Pint limpo.

- Os 16 testes novos são `tests/Tenancy/N8nCallTest.php` (5), dois a mais em `tests/Feature/Services/N8nClientTest.php` e nove em `tests/Feature/Docs/AiWorkflowJsonTest.php`.
- Nomes usados, os do plano: chave `N8N_PLATFORM_SECRET` (`services.n8n.platform_secret`), cabeçalho `X-Platform-Secret`, campo `company_url`. No `workflow.json` a credencial nova do nó "Webhook Simulação" chama-se `Plataforma (X-Platform-Secret)`.
- A interface `N8nClient`, o `FakeN8nClient` e as Actions não mudaram. Os testes do Simulador e de `RequestAiReply` passaram sem nenhuma edição: usam o `FakeN8nClient`.
- `company_url` é lido por `TenantUrl::base()` dentro da chamada, não na construção do cliente: um cliente resolvido na empresa `a` e usado na `b` manda a base de `b` (provado em `N8nCallTest`).
- **Regra de URL do `workflow.json`, mais estreita que o texto do plano.** Os dez nós que chamam `/api/integrations/*` fora o "Inbound" usam `company_url` do corpo com queda para `Configuração.app_url`, mas o endereço do corpo só é lido do nó "Webhook Simulação" (`$('Webhook Simulação').isExecuted && …body?.company_url || …app_url`), que confere o segredo da plataforma. O webhook da Meta não tem segredo conferido pelo n8n e o nó "Entrada?" manda para o caminho da simulação qualquer corpo com `conversation_id`: se o endereço fosse lido de qualquer corpo, quem conhecesse a URL do webhook da Meta faria o n8n mandar o `X-Integration-Secret` da empresa a um endereço à escolha. O teste "reads the address of the body only from the webhook that checks the platform secret" trava isso.
- A expressão usa `$('Nó').isExecuted`, do n8n. Como o resto do `workflow.json`, não foi executada num n8n real (RF-50: nada foi lido, publicado nem alterado lá; `ai:publish-workflow` não foi rodado). O dono confere ao publicar.
- Para o passo 6 dos passos do dono: o `ai:publish-workflow` copia para cada nó a credencial que o nó já tem no n8n, então depois de publicar a credencial do nó "Webhook Simulação" precisa ser trocada à mão para `Plataforma (X-Platform-Secret)`; sem isso o n8n continua esperando o cabeçalho antigo e responde 403. Está escrito em `docs/ia/workflow.md`, seção "Simulação".
- `AGENTS.md` e `docs/agents/` são gerados pelo `/ai-context` e não foram tocados; se citarem o cabeçalho antigo na chamada ao n8n, a próxima rodada do `/ai-context` corrige.
- `sail artisan migrate`, `tenants:*` e o `DemoSeeder` não foram rodados no ambiente local; o `.env` não foi lido.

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
| 4 | `tests/Feature/Http/HomeRouteTest.php` | Ganhou o teste "home redirects to the panel on the same host of the company". Os três testes que já existiam não mudaram. | Nenhum: `/` continua redirecionando para `/admin` no host da empresa; a rota só saiu do grupo `web`. |
| 4 | `tests/Feature/Support/TenantUrlTest.php` | Ganhou cinco testes (base do domínio central, raiz forçada dentro da empresa, esquema e porta de `APP_URL`, volta à raiz de `APP_URL` ao encerrar, chamadas relativas no host da empresa). Os que já existiam não mudaram. | Nenhum. |
| 4 | `tests/Pest.php` | Ganhou o helper `centralUrl()`. | Nenhum. |
| 4 | `tests/Support/InTestTenant.php`, `tests/Support/TwoTenants.php` | Só o comentário do trait (as requisições relativas saem no host da empresa; em `tests/Tenancy` usa-se `tenantUrl()` e `centralUrl()`). | Nenhum: o código dos dois traits não mudou; a raiz de URL é forçada pelo `TenancyServiceProvider` quando a empresa é iniciada. |
| 5 | `tests/Tenancy/HostRoutingTest.php` | O helper `signInAt()` passou a esvaziar a sessão (`session()->flush()`) antes de entrar na empresa. Nenhuma afirmação mudou. | Nenhum que o produto tivesse: os testes trocavam de empresa dentro da mesma sessão da suíte, o que agora encerra o login (RF-16). O helper representa o navegador de cada empresa, que tem o seu próprio cookie de sessão. |
| 6 | `tests/Feature/Services/N8nClientTest.php` | "posts the ids as json with the integration secret" virou "posts the ids and the company address as json with the platform secret, never the api secret": o corpo afirmado ganhou `company_url` e o cabeçalho afirmado passou de `X-Integration-Secret` para `X-Platform-Secret`. O mesmo no teste "asks the AI to answer a real conversation through the same webhook". O teste "binds the unconfigured client without a url and the http client with one" passou a preencher o segredo da plataforma no preparo. | A chamada ao n8n levava o segredo da API em `X-Integration-Secret` e só os dois ids; bastava a URL para o cliente ficar configurado. Agora leva o segredo da plataforma e o endereço da empresa, e precisa dos dois (URL e segredo) para ficar configurado (RF-47, RF-48, RF-66). |
| 6 | `tests/Feature/Docs/AiWorkflowJsonTest.php` | No teste "has the simulation entry feeding \"Um por vez\" like the Filtro does", a credencial afirmada do nó "Webhook Simulação" passou de `Atendimento (X-Integration-Secret)` para `Plataforma (X-Platform-Secret)`. Ganhou nove testes (credenciais, regra de URL, fuso, os dois `.md`). | O webhook de simulação conferia o mesmo segredo da API (RF-47). |

## Passos do dono

A lista completa é copiada do `PLAN.md` na última tarefa do plano (T38). Quem executa não roda nenhum destes comandos.
