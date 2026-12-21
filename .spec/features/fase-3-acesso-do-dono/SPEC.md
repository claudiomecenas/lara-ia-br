# SPEC: fase-3-acesso-do-dono

## Metadata
- Source: developer description via /plan (`docs/superpowers/specs/2026-12-21-produto-saas-fase-3-descricao.md`, seções "Descrição (colar no `/plan`)" e "Chamadas minhas neste documento"; contexto de produto em `docs/superpowers/specs/2026-12-18-produto-saas-roteiro-design.md`, seção "Revisão de 2026-12-21")
- Service: lara-ia-br
- Tier: complete
- Version: 1.1 (1.0 → 1.1: respostas do dono a Q-01..Q-07 aplicadas; marcador do RF-20 resolvido)
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md`, `docs/agents/coding_guidelines.md` (regras do dono em `CLAUDE.md`, seções "Regras absolutas", "Empresas" e "Padrões técnicos")

## Context

Depois das fases 0, 1 e 2, cada empresa tem o seu banco, o seu subdomínio e o seu WhatsApp, mas **uma empresa só nasce pelo terminal** (`tenants:create`), e o domínio central mostra só uma página simples, sem painel e sem login. O dono quer criar empresas por uma tela, sem terminal, enquanto os planos e a página pública não existem.

Nesta fase **o dono da plataforma ganha um login no domínio central, com dois fatores, uma tela "Nova empresa" e uma lista simples de empresas**. É um pedaço pequeno do painel da plataforma, que no roteiro era todo de uma fase posterior; a fase do painel completo o estende. O cadastro público continua para quando houver planos e landing page.

**Decisões já tomadas pelo dono (não são perguntas em aberto):**

- Um segundo painel Filament no domínio central, com login, guarda e sessão próprios. "Cadastro na home com aprovação" e "continuar só com `tenants:create`" foram descartadas.
- A pessoa da plataforma é uma tabela central nova, separada dos usuários das empresas; não é papel dentro de empresa. Os papéis e as permissões das empresas não mudam.
- A pessoa da plataforma é criada só por um comando, rodado pelo dono; a senha é gerada e mostrada uma vez, e é trocada só pelo comando. Não há tela de "esqueci a senha" nem de gerenciar pessoas da plataforma.
- Dois fatores obrigatórios (aplicativo autenticador, recurso do próprio Filament), configurados no primeiro acesso e pedidos a cada login.
- O caminho do painel é `/plataforma` no domínio central.
- A empresa é criada dentro da requisição, pela mesma Action do comando (`App\Actions\Tenants\CreateTenant`), sem duplicar regra e sem mudá-la.
- O comportamento de `CreateTenant` com subdomínio de empresa não pronta (refaz do zero, apagando o banco dela) continua; a tela deixa claro que tentar de novo com o mesmo subdomínio recomeça do zero.

**Ponto de partida:** não existe nenhuma empresa real nem pessoa da plataforma. Não há conversão. A migration central nova é aplicada pelo dono.

**Regras de arquitetura que esta SPEC respeita (fonte entre parênteses):**

- Camadas: middleware decide a empresa pelo host e guarda o que só existe dentro (ou fora) de uma empresa; páginas Filament e componentes Livewire não guardam regra de negócio; Actions guardam a regra; Console é casca fina sobre Actions (`docs/agents/architecture.md`, "Layer responsibilities").
- Regra de negócio em `app/Actions/`, uma classe por operação, método `handle()`; os comandos `tenants:*` são casca fina sobre as Actions de `app/Actions/Tenants/` (`AGENTS.md`, "Convenções gerais"; `CLAUDE.md`, "Empresas" e padrão 1).
- Autorização só em policies e no `Gate::before` do Super Admin, por permissão e nível, nunca por nome de papel (`AGENTS.md`, "Convenções gerais"; `CLAUDE.md`, padrão 2).
- O banco central guarda só o que é da plataforma; migration de tabela de negócio vai em `database/migrations/tenant/`, migration central em `database/migrations/` (`AGENTS.md`, "Empresas").
- A empresa é decidida pelo host antes de tudo: `IdentifyTenantByHost` (global), `EnsureTenant` (grupos `web` e `api` e o painel, persistente no Livewire), `BindSessionToTenant` (`docs/agents/architecture.md`, "Empresas").
- Domínio do produto de `config('tenancy.product_domain')` e nome do produto de `config('app.name')`, nunca escritos à mão (`AGENTS.md`, "Never in this repository").
- Horário exibido por `App\Support\LocalTime`; nunca `->format()` direto em coluna de data (`CLAUDE.md`, padrão 4).
- Toda separação nova entre empresas ganha um teste em `tests/Tenancy` com as duas empresas (`CLAUDE.md`, "Ambiente").
- `tenants:*`, o comando novo e `migrate:*` destrutivos nunca são rodados por quem implementa; só a suíte os exercita (`CLAUDE.md`, regra absoluta 1 e "Empresas").

**Achados no código que a fase precisa cobrir (verificados em 2026-12-21, branch `dev`, commit `85bf7bc`):**

| Hoje | Onde |
|---|---|
| Filament 5.12.7, Livewire 4.4.13, stancl/tenancy 3.10.1, `pragmarx/google2fa` 9.1.0 instalados | `vendor/composer/installed.json` |
| Dois fatores por aplicativo existem no Filament: provedor `AppAuthentication`, contrato `HasAppAuthentication` no model, códigos de recuperação opcionais (`recoverable()`), obrigatoriedade por `multiFactorAuthentication(..., isRequired: true)` | `vendor/filament/filament/src/Auth/MultiFactor/App/AppAuthentication.php:37,351`; `vendor/filament/filament/src/Auth/MultiFactor/App/Contracts/HasAppAuthentication.php`; `vendor/filament/filament/src/Panel/Concerns/HasAuth.php:690` |
| Limite de tentativas do login das empresas é o do Filament (5 por minuto, também no desafio do segundo fator) | `vendor/filament/filament/src/Auth/Pages/Login.php:81,86`; `app/Filament/Auth/Login.php` estende essa página |
| Um painel só (`admin`), guardado por `EnsureTenant` persistente | `app/Providers/Filament/AdminPanelProvider.php:47-48,100-102` |
| Um guarda só (`web`, provedor `users`, model `App\Models\User`) | `config/auth.php` |
| `User::canAccessPanel()` devolve `true` para qualquer painel | `app/Models/User.php:83-86` |
| Domínio central segue sem empresa; host de empresa pronta inicia a empresa; outro host → 404 | `app/Http/Middleware/IdentifyTenantByHost.php` |
| O grupo `web` começa por `EnsureTenant`: toda rota do grupo responde 404 no domínio central | `bootstrap/app.php:55` |
| A rota de atualização do Livewire usa o grupo `web`, então hoje responde 404 no domínio central | `vendor/livewire/livewire/src/Mechanisms/HandleRequests/HandleRequests.php:30`; `tests/Tenancy/HostRoutingTest.php:351,357` |
| Visitante em rota web autenticada vai para o login do painel `admin` | `bootstrap/app.php:61` |
| `/` no domínio central mostra a view `central`, sem sessão e sem cookie | `bootstrap/app.php:32`; `resources/views/central.blade.php`; `tests/Tenancy/HostRoutingTest.php:285,314` |
| Sessão no banco (`SESSION_DRIVER=database`, conexão padrão), tabela `sessions` só nos bancos de empresa; o banco central não tem `sessions`. A suíte usa `SESSION_DRIVER=array` | `config/session.php:21`; `.env.example:36`; `phpunit.xml:45`; `app/Http/Middleware/EnsureTenant.php` (comentário) |
| `CreateTenant::handle(name, subdomain, adminName, adminEmail)` devolve `CreatedTenant` (endereço, e-mail, senha e segredo da API, com `#[SensitiveParameter]`); recusa e falha por `TenantCreationFailed` com `step`, `state`, `field` (nome do campo em português) e `database` | `app/Actions/Tenants/CreateTenant.php:71`; `app/Support/CreatedTenant.php`; `app/Actions/Tenants/TenantCreationFailed.php:372-381` |
| Nomes dos campos e dos passos em português, como constantes | `app/Actions/Tenants/CreateTenant.php:38-62` |
| A falha de passo é registrada no log com `report($cause)` | `app/Actions/Tenants/CreateTenant.php:195,261,270` |
| Regra do subdomínio e lista de reservados | `app/Support/Subdomain.php:18`; `config/tenancy.php:64-71` |
| O comando mostra endereço, e-mail, senha e segredo e o teste confere que nenhum dos dois segredos vai ao log | `app/Console/Commands/CreateTenantCommand.php:474-479`; `tests/Tenancy/CreateTenantCommandTest.php:64` |
| Model central com conexão fixa | `use CentralConnection` em `app/Models/WhatsappNumberOwner.php` |
| Fora de empresa, `LocalTime` usa o fuso padrão `America/Sao_Paulo`; o fuso do Filament só é definido quando a empresa é iniciada | `app/Support/LocalTime.php:24-25`; `AGENTS.md`, "Dados e infraestrutura" |
| Durante uma requisição web, `TenancyServiceProvider` não força a raiz das URLs | `app/Providers/TenancyServiceProvider.php:160-164` |
| Testes que fixam "um painel só", "nenhuma pasta nova em `app/Filament`", o esquema central e "nenhum painel nem login no domínio central" | `tests/Feature/Config/RepositoryAuditTest.php:202,234`; `tests/Tenancy/CentralSchemaTest.php:36,68`; `tests/Tenancy/HostRoutingTest.php:323,351` |
| Documentos que dizem que não existe usuário nem painel de plataforma | `CLAUDE.md:40,42,121`; `AGENTS.md:72`; `docs/agents/project_overview.md:34,51,52` |

**Leituras desta SPEC que o dono confirma ao aprovar (derivadas do texto ou de precedente no código, não de escolha livre):**

1. "Trocar a senha só pelo comando" e "recusa e-mail repetido" convivem assim: criar recusa e-mail que já existe; trocar a senha de uma pessoa que já existe é um pedido explícito ao comando (opção ou subcomando), que gera uma senha nova e a mostra uma vez (RF-05, RF-06).
2. A tela de entrega também mostra o e-mail da primeira pessoa, como o comando mostra (`CreateTenantCommand.php:476`); o e-mail não é segredo.
3. A recusa "banco já existe e não pertence a nenhuma empresa" (`TenantCreationFailed::existingDatabase`) não tem campo; a tela a mostra no campo subdomínio, porque o nome do banco vem dele (RF-24).
4. "Quando foi criada" é mostrado no fuso padrão `America/Sao_Paulo`, que é o de `LocalTime` fora de empresa (RF-31).
5. "Numa tela que não volta a abrir" inclui o botão "voltar" do navegador: as páginas do painel da plataforma saem com `Cache-Control: no-store` (RF-21).
6. A página `/` do domínio central continua como está, sem link para `/plataforma` (RF-14); quem entra no painel usa o endereço direto.

## AS IS — Estado atual

```mermaid
flowchart LR
  Dono["Dono no terminal"] -->|"tenants:create"| Cmd["CreateTenantCommand"]
  Cmd --> Acao["CreateTenant"]
  Acao --> DBC[("Banco central<br/>tenants, domains, whatsapp_number_owners, jobs")]
  Acao --> DBN[("Banco da empresa nova<br/>esquema, conteúdo, settings, Super Admin")]
  Cmd -->|"senha e segredo uma vez"| Tela["Saída do terminal"]
  Visitante["Visitante"] -->|"host central"| Ident["IdentifyTenantByHost"]
  Ident -->|"GET /"| Central["view central<br/>sem sessão"]
  Ident -->|"/admin, Livewire, rotas web"| NF["404 por EnsureTenant"]
  Equipe["Equipe da empresa"] -->|"subdominio.dominio"| Ident
  Ident -->|"empresa pronta"| Admin["Painel admin<br/>guarda web, sessão no banco da empresa"]
  Admin --> DBE[("Banco da empresa")]
```

Hoje a empresa só nasce pelo terminal, que mostra a senha e o segredo uma vez. O domínio central responde só a página simples; o painel, as rotas do grupo `web` e a atualização do Livewire respondem 404 ali, e o banco central não guarda sessão nem pessoa.

## TO BE — Estado proposto

```mermaid
flowchart LR
  Dono["Dono no terminal"] -->|"tenants:create"| Cmd["CreateTenantCommand"]
  Dono -->|"comando novo"| NEW_CmdP["Comando da pessoa da plataforma (novo)<br/>cria ou troca a senha, mostra uma vez"]
  NEW_CmdP --> NEW_Pessoa[("Banco central (alterado)<br/>pessoas da plataforma e sessions")]
  Cmd --> Acao["CreateTenant"]
  Acao --> DBC[("Banco central<br/>tenants, domains, whatsapp_number_owners, jobs")]
  Acao --> DBN[("Banco da empresa nova<br/>esquema, conteúdo, settings, Super Admin")]
  Visitante["Visitante"] -->|"host central"| Ident["IdentifyTenantByHost"]
  Ident -->|"GET /"| Central["view central<br/>sem sessão"]
  Ident -->|"/plataforma e Livewire do painel"| NEW_Plat["Painel da plataforma (novo)<br/>guarda e sessão próprios, dois fatores"]
  NEW_Plat --> NEW_Pessoa
  NEW_Plat --> NEW_Nova["Tela Nova empresa (novo)<br/>entrega única de senha e segredo"]
  NEW_Nova --> Acao
  NEW_Plat --> NEW_Lista["Lista de empresas (novo)<br/>só leitura"]
  NEW_Lista --> DBC
  Ident -->|"/admin e rotas de empresa"| NF["404"]
  Equipe["Equipe da empresa"] -->|"subdominio.dominio"| Ident
  Ident -->|"empresa pronta"| Admin["Painel admin<br/>guarda web, sessão no banco da empresa"]
  Ident -->|"/plataforma no subdomínio"| NEW_NF["404 (novo)"]
  Admin --> DBE[("Banco da empresa")]
```

Nós novos e alterados e os requisitos que os realizam: pessoas da plataforma e `sessions` no banco central (RF-01 a RF-04, CT-01, CT-02); comando da pessoa da plataforma (RF-05 a RF-08, RF-07a, CT-03); painel da plataforma no domínio central e o 404 no subdomínio (RF-09 a RF-17, CT-04, UI-01); dois fatores (RF-18 a RF-20, RF-20a, UI-02); tela "Nova empresa", a trava por subdomínio e a entrega única (RF-21 a RF-30, RF-26a, UI-03 a UI-05); lista de empresas (RF-31 a RF-33, UI-06). `CreateTenant`, o comando `tenants:create` e o painel `admin` aparecem sem mudança (RF-43 a RF-45).

## Scope

- **In**:
  - Tabela central de pessoas da plataforma, com model próprio, separada dos usuários das empresas (item 1).
  - Comando artisan que cria a pessoa da plataforma e troca a senha dela, mostrando a senha uma vez (item 2).
  - Painel Filament da plataforma em `/plataforma` no domínio central, com login por e-mail e senha, guarda e sessão próprios, sessão no banco central e limite de tentativas (item 3).
  - Dois fatores obrigatórios por aplicativo autenticador, do próprio Filament (item 4).
  - Tela "Nova empresa" sobre `CreateTenant`, com entrega única do endereço, da senha e do segredo da API (item 5).
  - Lista de empresas só de leitura (item 6).
  - `CLAUDE.md`, `AGENTS.md`, `docs/agents/` e os documentos de `docs/` que descrevem como criar empresa; passo a passo do dono em `docs/` (item 7).
  - Testes de separação com duas empresas e o domínio central (item 8).
- **Out**:
  - Editar, suspender, reativar ou apagar empresa.
  - Planos, limites e uso do mês.
  - Acesso de suporte autorizado pela empresa.
  - Mais de um tipo de pessoa da plataforma ou permissões entre elas; tela para gerenciar pessoas da plataforma.
  - Recuperar senha por e-mail no painel da plataforma; trocar a senha pelo painel; página de perfil; "lembrar de mim" no login da plataforma; códigos de recuperação do segundo fator.
  - Código novo para recuperar o acesso de uma empresa: o passo a passo do dono cobre o caminho com o que já existe (RF-40).
  - Cadastro público, landing page e cobrança; e-mail de boas-vindas à empresa criada.
  - Criar a empresa em fila com tela de acompanhamento (fica para quando a criação ficar lenta).
  - Link para o painel da plataforma na página `/` do domínio central.
  - Pessoa da plataforma criada pelo `DemoSeeder` ou por migration.
  - Mudança em: `CreateTenant` e as suas regras (passos, desfazer em caso de falha, refazer empresa não pronta, subdomínios reservados), os comandos `tenants:*`, o painel `admin` das empresas, papéis e permissões das empresas, o WhatsApp por empresa da fase 2, a IA de pré-atendimento, a separação por empresa da fase 1.

## RIGID (Non-Negotiable)

Vocabulário: **pessoa da plataforma** é quem opera a plataforma, guardada no banco central; **pessoa de empresa** é um `App\Models\User` no banco de uma empresa; **painel da plataforma** é o painel novo em `/plataforma` no domínio central; **painel da empresa** é o painel `admin` de hoje; **entrega** é a tela que mostra uma vez o resultado da criação.

### Functional Requirements

#### Pessoas da plataforma (item 1)

- RF-01 [Ubiquitous]: O banco central deve ter uma tabela de pessoas da plataforma, com nome, e-mail único, senha guardada só como hash e os dados do segundo fator, com um model próprio de conexão central, diferente de `App\Models\User` (verified at `app/Models/User.php:44`).
  - AC: Depois de `migrate`, a tabela existe no banco central e não existe em nenhum banco de empresa; uma segunda linha com o mesmo e-mail é recusada pelo próprio banco; o valor gravado na coluna de senha é diferente da senha e é aceito por `Hash::check`; o model lê e grava no banco central mesmo com uma empresa iniciada.
- RF-02 [Ubiquitous]: O segredo do aplicativo autenticador da pessoa da plataforma deve ficar cifrado em repouso. Não há códigos de recuperação nesta fase (RF-20).
  - AC: Depois da configuração do segundo fator, o valor bruto dessa coluna no banco central é diferente do segredo e não o contém; o model o lê de volta igual.
- RF-03 [Ubiquitous]: A pessoa da plataforma não é papel nem usuário de empresa: os papéis, as permissões, `App\Enums\Permission`, `App\Enums\UserRole` e o `Gate::before` do Super Admin não mudam, e nenhuma tabela de empresa ganha coluna ou linha por causa dela.
  - AC: As 9 permissões e os 4 papéis de sistema continuam com os mesmos valores; o diff da fase não altera `app/Enums/Permission.php`, `app/Enums/UserRole.php` nem a pasta `database/migrations/tenant/`.
- RF-04 [Ubiquitous]: O banco central deve passar a guardar a sessão do domínio central numa tabela `sessions` própria, e só ela; as sessões das empresas continuam nos bancos delas.
  - AC: Depois de `migrate`, o banco central tem `tenants`, `domains`, `whatsapp_number_owners`, `jobs`, `job_batches`, `failed_jobs`, `migrations`, a tabela de pessoas da plataforma e `sessions`, e nada mais; `tests/Tenancy/CentralSchemaTest.php` (verified at linhas 36 e 68) passa a listar as duas tabelas novas e as migrations novas.

#### Comando da pessoa da plataforma (item 2)

- RF-05 [Event-Driven]: Quando o dono roda o comando com nome e e-mail, o sistema deve criar a pessoa da plataforma, gerar a senha e mostrá-la uma única vez na saída do terminal, com o aviso de que não será mostrada de novo e de que o segundo fator é configurado no primeiro acesso.
  - AC: Rodado na suíte com `Ana Inventada` e `ana@example.com`, o comando termina com código 0, cria 1 linha no banco central, mostra uma senha com que `Hash::check` confere e mostra o endereço do painel da plataforma montado a partir de `config('tenancy.product_domain')`.
- RF-06 [Event-Driven]: Quando o dono pede ao comando, de forma explícita, uma senha nova para uma pessoa da plataforma que já existe, o sistema deve gerar outra senha, mostrá-la uma única vez e fazer a antiga deixar de valer na hora.
  - AC: Depois da troca, o login com a senha antiga falha e com a nova passa da etapa da senha; a contagem de pessoas da plataforma não muda; pedir a troca para um e-mail que não existe termina com código diferente de 0 e não cria ninguém.
- RF-07 [Unwanted]: Se o e-mail já for de uma pessoa da plataforma, ou o nome ou o e-mail forem inválidos, então a criação deve ser recusada com uma mensagem em português que nomeia o campo, sem criar nada.
  - AC: Criar de novo com `ana@example.com` termina com código diferente de 0, mostra uma mensagem em português com a palavra "e-mail" e a contagem de pessoas da plataforma continua 1; criar com ` Ana@Example.COM ` (maiúsculas e espaços nas pontas) também é recusado como e-mail repetido e a contagem continua 1; nome vazio e e-mail `nao-e-email` também são recusados, cada um nomeando o campo.
- RF-07a [Ubiquitous]: O e-mail da pessoa da plataforma deve ser guardado e comparado em minúsculas e sem espaços nas pontas, na criação, na troca de senha ou do segundo fator pelo comando e no login.
  - AC: Criada com ` Ana@Example.COM `, a coluna de e-mail guarda `ana@example.com`; a troca de senha pedida com `ANA@example.com` acha a mesma pessoa; ver também os ACs do RF-07 e do RF-09.
- RF-08 [Ubiquitous]: A regra de criar e de trocar a senha da pessoa da plataforma deve ficar em Action(s) de `app/Actions/`, com o comando como casca fina; a senha gerada não vai a log.
  - AC: O comando só lê os argumentos, chama a Action e escreve a saída; um teste que escuta `MessageLogged`, como `tests/Tenancy/CreateTenantCommandTest.php:64`, confere que a senha mostrada não aparece em nenhuma linha de log, nem em rastro de exceção.

#### Painel da plataforma no domínio central (item 3)

- RF-09 [Ubiquitous]: O painel da plataforma deve responder no caminho `/plataforma` do domínio central, com login por e-mail e senha da pessoa da plataforma, guarda próprio e provedor de pessoas apontando para o model do RF-01.
  - AC: `GET /plataforma/login` no domínio central responde 200; uma pessoa da plataforma com segundo fator configurado entra com e-mail, senha e código; a mesma pessoa (gravada como `ana@example.com`) passa da etapa da senha digitando ` Ana@Example.COM `; o guarda do painel não é `web` e o provedor dele não é `users`.
- RF-10 [Unwanted]: Se a requisição ao painel da plataforma chegar no host de uma empresa pronta, num subdomínio desconhecido ou num host que não é do produto, então a resposta deve ser 404, sem abrir sessão.
  - AC: `GET` em `/plataforma`, `/plataforma/login` e em toda página do painel da plataforma responde 404 no host de `a` e no de `b`; a resposta no host de `a` não traz cookie de sessão e não grava linha em `sessions` de `a`.
- RF-11 [Ubiquitous]: O painel da empresa continua respondendo 404 no domínio central, e as rotas de empresa continuam 404 ali (verified at `tests/Tenancy/HostRoutingTest.php:323,329`).
  - AC: Os testes de `HostRoutingTest` sobre `/admin`, `/admin/login`, `/admin/atendimento`, `/admin/password-reset/request`, `/media/1`, `/api/integrations/*` e `/broadcasting/auth` no domínio central passam sem mudança no que afirmam.
- RF-12 [Ubiquitous]: As atualizações do Livewire devem seguir a mesma separação: um componente do painel da plataforma só é atendido no domínio central e um componente do painel da empresa só no host de uma empresa pronta.
  - AC: A atualização de um componente do painel da plataforma enviada ao host de `a` responde 404; a atualização do quadro de `a` enviada ao domínio central responde 404 e não contém dados de `a` (verified at `tests/Tenancy/HostRoutingTest.php:357`); a atualização de um componente do painel da plataforma no domínio central, com sessão da plataforma válida, responde 200.
- RF-13 [Ubiquitous]: A sessão do painel da plataforma deve ser gravada na tabela `sessions` do banco central, num cookie só do host central (sem atributo `Domain`), e nunca num banco de empresa.
  - AC: Com o driver de sessão `database` no teste, depois de entrar no painel da plataforma existe 1 linha em `sessions` do banco central e nenhuma linha nova em `sessions` de `a` nem de `b`; o cookie de sessão da resposta não tem `Domain`.
- RF-14 [Ubiquitous]: A página `/` do domínio central continua a mesma: sem sessão, sem cookie, sem formulário e sem link (verified at `tests/Tenancy/HostRoutingTest.php:285,314`).
  - AC: Os testes da página central em `HostRoutingTest` passam sem mudança no que afirmam.
- RF-15 [Unwanted]: Se uma pessoa errar o login do painel da plataforma repetidas vezes, então o sistema deve aplicar o mesmo limite de tentativas do login das empresas (5 por minuto, verified at `vendor/filament/filament/src/Auth/Pages/Login.php:86`), também no código do segundo fator.
  - AC: A 6ª tentativa de senha errada no mesmo minuto é recusada com o aviso de espera, sem conferir a senha; o mesmo vale para o 6º código errado do segundo fator.
- RF-16 [Ubiquitous]: O painel da plataforma não deve ter cadastro, recuperação de senha por e-mail, página de perfil, tela de gerenciar pessoas da plataforma nem "lembrar de mim" no login.
  - AC: Não existe rota de registro, de `password-reset` nem de perfil com o prefixo `/plataforma`; a lista de páginas e Resources do painel da plataforma é exatamente: o início, "Nova empresa" e a lista de empresas (mais as páginas de login e de configurar o segundo fator do Filament); o formulário de login não tem a caixa "lembrar de mim"; nenhuma resposta do login (com senha e código certos) traz um cookie `remember_*`.
- RF-17 [Unwanted]: Se o visitante não estiver autenticado no painel da plataforma, então toda página dele, salvo o login, deve levar ao login da plataforma no domínio central, nunca ao login de uma empresa.
  - AC: `GET /plataforma/empresas` (ou o caminho da lista) sem sessão redireciona para o login do painel da plataforma no host central; o `Location` não contém `/admin/login`.

#### Dois fatores (item 4)

- RF-18 [State-Driven]: Enquanto a pessoa da plataforma não tiver o aplicativo autenticador configurado, o painel deve permitir, depois da senha certa, só a tela de configurar o segundo fator; nenhuma outra página do painel abre.
  - AC: Uma pessoa recém-criada pelo comando entra com a senha e é levada à configuração; `GET` na lista de empresas e na tela "Nova empresa" nesse estado redireciona para a configuração e não mostra dado de empresa.
- RF-19 [Event-Driven]: Quando a pessoa da plataforma com segundo fator configurado faz login, o painel deve exigir o código do aplicativo depois da senha, a cada login.
  - AC: Senha certa sem código não autentica (o guarda continua sem pessoa); senha certa com o código atual (`AppAuthentication::getCurrentCode`) autentica; código errado é recusado com mensagem; depois de sair e entrar de novo, o código é pedido outra vez.
- RF-20a [Event-Driven]: Quando o comando troca a senha (RF-06) ou zera o segundo fator (RF-20) de uma pessoa da plataforma, o sistema deve encerrar todas as sessões dessa pessoa no painel da plataforma.
  - AC: Com o driver de sessão `database` no teste, uma sessão autenticada da pessoa antes da troca, apresentada na requisição seguinte a uma página do painel da plataforma, é levada ao login da plataforma e não autentica ninguém; o mesmo vale depois de zerar o segundo fator; a sessão de outra pessoa da plataforma continua valendo.
- RF-20 [Event-Driven]: Quando o dono pede ao comando, de forma explícita (opção própria, que pode vir junto com a troca de senha do RF-06 ou sozinha), que zere o segundo fator de uma pessoa da plataforma que já existe, o sistema deve apagar o segredo do aplicativo autenticador dela, para que o próximo login, depois da senha certa, leve à configuração de um aplicativo novo (RF-18). Não há códigos de recuperação nesta fase (decisão do dono, Q-01).
  - AC: Depois de zerar, o login com a senha leva à configuração do segundo fator e nenhuma outra página abre; um código gerado com o segredo antigo não conclui nem o login nem a configuração; depois de configurar um aplicativo novo, a pessoa entra com o código novo; zerar para um e-mail que não existe termina com código diferente de 0 e não cria ninguém; pedir só o zerar não muda a senha (a senha antiga continua passando da etapa da senha); a configuração do autenticador não mostra códigos de recuperação.

#### Tela "Nova empresa" (item 5)

- RF-21 [Ubiquitous]: A tela "Nova empresa" deve ter os campos nome da empresa, subdomínio, nome da primeira pessoa e e-mail da primeira pessoa, e criar a empresa dentro da própria requisição por uma Action fina da plataforma (RF-26a) que chama `App\Actions\Tenants\CreateTenant::handle()` (verified at `app/Actions/Tenants/CreateTenant.php:71`) sem mudá-la e sem reimplementar nenhuma regra dela. As páginas do painel da plataforma saem com `Cache-Control` contendo `no-store`.
  - AC: Preencher `Empresa Inventada`, `inventada`, `Bia Inventada`, `bia@example.com` e confirmar cria a empresa `inventada` pronta (`ready_at` preenchido), com 1 usuário de papel `super_admin` e e-mail `bia@example.com`; nenhuma classe do painel da plataforma contém a expressão regular do subdomínio, a lista de reservados nem `createDatabase`; as respostas `GET` do painel da plataforma trazem `no-store`.
- RF-22 [Event-Driven]: Quando a criação termina, o sistema deve mostrar, uma única vez e na própria tela, a entrega: o endereço da empresa (`CreatedTenant::url`), o e-mail da primeira pessoa, a senha gerada e o segredo da API, cada um com botão de copiar, e o aviso de que a senha e o segredo não serão mostrados de novo.
  - AC: A resposta da criação contém o endereço igual a `TenantUrl::base` da empresa, o e-mail, uma senha com que `Hash::check` confere contra o único usuário da empresa e um segredo igual a `TenantSettings::integrationSecret()` dentro da empresa, e o texto do aviso.
- RF-23 [Unwanted]: Depois de mostrada a entrega, a senha e o segredo da API não devem aparecer em nenhuma resposta posterior, nem na sessão, nem em log, nem em notificação, nem em e-mail.
  - AC: Depois da entrega: recarregar a URL da tela mostra o formulário vazio; a lista de empresas, o início do painel e qualquer atualização Livewire seguinte do painel não contêm a senha nem o segredo; o conteúdo decodificado da sessão (driver `database` no teste) não contém nenhum dos dois; nenhuma linha de log da criação os contém (teste com `MessageLogged`, como `tests/Tenancy/CreateTenantCommandTest.php:64`); nenhuma notificação do Filament é posta na sessão com eles; nenhum e-mail é posto em fila.
- RF-24 [Unwanted]: Se `CreateTenant` recusar um valor (`TenantCreationFailed` com `isRefusal()`, verified at `app/Actions/Tenants/TenantCreationFailed.php:426`), então a tela deve mostrar a mensagem em português no campo recusado, indicado pelo `field` da falha, manter o que foi digitado e não mostrar entrega; a recusa sem campo (banco já existente sem dono) aparece no campo subdomínio.
  - AC: Subdomínio `www`, `ab`, `Maiusculo`, `-borda` e o subdomínio de uma empresa pronta mostram erro no campo subdomínio com o texto que `Subdomain::validate` ou `CreateTenant` devolve; e-mail `nao-e-email` mostra erro no campo e-mail; nome vazio mostra erro no campo do nome; em todos, nenhuma empresa nova é criada e os campos continuam preenchidos.
- RF-25 [Unwanted]: Se a criação falhar num passo depois de começar, então a tela deve mostrar em português o passo que falhou (`step`) e o estado final (`state`), dizer que o motivo técnico está no log da aplicação e dizer que tentar de novo com o mesmo subdomínio recomeça a criação do zero.
  - AC: Com a falha forçada em cada passo (como em `tests/Tenancy/CreateTenantTest.php:122`), a tela mostra o nome do passo, o estado ("desfeita" ou "não pronta") e a frase sobre tentar de novo; nenhuma entrega é mostrada; a mensagem não contém senha nem segredo.
- RF-26 [Unwanted]: Se o mesmo formulário for enviado duas vezes seguidas, então só uma criação deve começar por envio, e o botão deve ficar desabilitado enquanto a criação corre.
  - AC: Durante a criação o botão aparece desabilitado e com indicação de andamento; dois envios seguidos do mesmo subdomínio, o segundo depois de o primeiro terminar, resultam em 1 empresa pronta e, no segundo, a recusa "já é usado por outra empresa".
- RF-26a [Unwanted]: Se chegar um envio para um subdomínio cuja criação ainda está correndo (de outra aba, de outra pessoa da plataforma ou repetido), então o sistema deve recusá-lo com a mensagem "criação em andamento" no campo subdomínio, sem chamar `CreateTenant` e sem apagar nada. A trava é de uma Action da plataforma em `app/Actions/`, que toma uma trava de cache central por subdomínio, chama `CreateTenant` sem mudança e solta a trava ao terminar, com sucesso ou falha.
  - AC: Com a trava do subdomínio `inventada` já tomada no teste (simulando a primeira criação em curso, inclusive com a empresa `inventada` não pronta e o banco dela existentes), um envio de `inventada` mostra "criação em andamento" no campo subdomínio, não mostra entrega, e o banco e a linha da empresa não pronta continuam existindo; depois de soltar a trava, o mesmo envio segue para `CreateTenant`; depois de uma falha forçada num passo, a trava está solta; um envio de outro subdomínio não é barrado pela trava de `inventada`; a trava é tomada no contexto central (`tenant()` nulo), nunca dentro de uma empresa.
- RF-27 [Event-Driven]: Quando a criação termina com sucesso ou falha, a pessoa da plataforma continua autenticada no painel, com a sessão no banco central, e o processo volta ao contexto central.
  - AC: Depois da entrega, a requisição seguinte ao painel da plataforma responde 200 sem pedir login; `tenant()` é nulo depois da criação; nenhuma linha de `sessions` foi gravada no banco da empresa criada.
- RF-28 [Ubiquitous]: Criar uma empresa pela tela deve criar só ela e não tocar nos bancos das outras empresas.
  - AC: Com `a` e `b` existentes, criar `c` pela tela deixa as contagens de usuários, papéis, etapas, configurações e sessões de `a` e de `b` iguais às de antes e o segredo da API de `a` e de `b` igual ao de antes.
- RF-29 [Ubiquitous]: A primeira pessoa da empresa criada pela tela entra no painel da empresa, no subdomínio dela, com o e-mail e a senha da entrega, como Super Admin.
  - AC: No host da empresa criada, o login com o e-mail e a senha da entrega autentica; a pessoa abre o quadro (`/admin/atendimento`); a mesma senha não entra no painel da plataforma nem no painel de `a`.
- RF-30 [Ubiquitous]: A tela "Nova empresa" e a lista só respondem a uma pessoa da plataforma autenticada e com o segundo fator concluído.
  - AC: Sem sessão, com sessão de pessoa de empresa e com sessão de pessoa da plataforma sem o segundo fator concluído, nenhuma das duas páginas mostra o formulário nem a lista.

#### Lista de empresas (item 6)

- RF-31 [Ubiquitous]: O painel da plataforma deve ter uma lista só de leitura de todas as empresas da tabela central `tenants`, com nome, subdomínio (com link para o endereço da empresa, `TenantUrl::base`, só quando ela está pronta; a empresa não pronta mostra o subdomínio como texto, sem link), se está pronta e quando foi criada, mostrada pelo `LocalTime` no fuso padrão `America/Sao_Paulo`.
  - AC: Com `a` pronta e uma empresa não pronta montada pelo teste, a lista mostra as duas, com "pronta" e "não pronta"; o link de `a` é exatamente `TenantUrl::base($a)`; a linha da empresa não pronta não tem nenhum elemento `<a>` e mostra o subdomínio como texto; a data de criação de uma empresa criada às 02:30 UTC aparece com o dia anterior e 23:30 no fuso de São Paulo.
- RF-32 [Ubiquitous]: A lista não deve ter ação de criar por formulário próprio, editar, suspender, apagar nem ação em massa, e não deve abrir o banco de nenhuma empresa.
  - AC: A tabela não tem ações de linha nem ações em massa; não existe rota de editar nem de ver empresa no painel da plataforma; enquanto a lista é renderizada, nenhuma consulta é feita fora da conexão central.
- RF-33 [Ubiquitous]: A autorização da lista e da criação deve ficar em policy, como no resto do sistema, e não na página.
  - AC: Existe uma policy para as empresas no painel da plataforma que permite listar e criar e nega ver, editar e apagar; a página não decide autorização por conta própria.

#### Separação entre plataforma e empresas (item 8)

- RF-34 [Unwanted]: Se uma pessoa de empresa tentar entrar no painel da plataforma, mesmo com o mesmo e-mail e a mesma senha de uma pessoa da plataforma que não existe com esse e-mail, então o login deve ser recusado como credencial inválida.
  - AC: Com `pessoa@example.com` e senha `senha-inventada` em `a` e nenhuma pessoa da plataforma com esse e-mail, o login no painel da plataforma é recusado com erro no campo e-mail e o guarda da plataforma continua sem pessoa.
- RF-35 [Unwanted]: Se uma pessoa da plataforma tentar entrar no painel de uma empresa, então o login deve ser recusado.
  - AC: Com a pessoa da plataforma `dono@example.com` e nenhuma pessoa de `a` com esse e-mail, o login no painel de `a` com o mesmo e-mail e senha é recusado; com uma pessoa de `a` de mesmo e-mail e senha diferente, o login com a senha da plataforma é recusado.
- RF-36 [Unwanted]: Se o cookie de sessão do painel da plataforma for apresentado no host de uma empresa, ou o de uma empresa no domínio central, então nenhuma pessoa deve ficar autenticada do outro lado.
  - AC: A sessão autenticada da plataforma, enviada ao host de `a`, leva ao login de `a` e não autentica ninguém em `a`; a sessão autenticada de `a`, enviada a `/plataforma` no domínio central, leva ao login da plataforma e não autentica ninguém; depois de cada tentativa, as duas sessões originais continuam valendo nos seus hosts.
- RF-37 [Ubiquitous]: Os ids das pessoas não se confundem entre os dois lados: uma pessoa da plataforma e uma pessoa de empresa com o mesmo id numérico não herdam a sessão uma da outra.
  - AC: Com a pessoa da plataforma de id 1 e a pessoa de `a` de id 1, cada uma autenticada no seu lado, a sessão de cada lado, apresentada ao outro, não autentica a pessoa de mesmo id.

#### Documentos (item 7)

- RF-38 [Event-Driven]: Quando a última tarefa da fase for executada, `CLAUDE.md` deve ser atualizado nos fatos que mudaram (a frase "Não existe usuário de plataforma", a descrição do domínio central, a lista de tabelas do banco central, o comando novo na lista de comandos do dono e o item "painel do dono da plataforma" em "Fora de escopo", que passa a falar só do que ainda falta), sem tocar nas quatro regras absolutas.
  - AC: `CLAUDE.md` não contém mais "Não existe usuário de plataforma" nem afirma que o domínio central não tem painel; cita `/plataforma`, a tabela de pessoas da plataforma, `sessions` no banco central e o comando novo como do dono; o diff da seção "Regras absolutas" é vazio; `tests/Feature/Docs/AgentDocsTest.php` (verified at linha 205) continua passando.
- RF-39 [Ubiquitous]: `AGENTS.md` e `docs/agents/` devem deixar de afirmar que não existe painel nem usuário de plataforma (verified at `AGENTS.md:72`, `docs/agents/project_overview.md:34,51,52`) e descrever o painel da plataforma, o guarda próprio, a sessão central e o comando novo, mantendo o aviso do `/ai-context`.
  - AC: Nenhum dos dois contém "não existe usuário de plataforma" nem "não existe painel"; os dois citam `/plataforma`; o teste do aviso do `/ai-context` (verified at `tests/Feature/Docs/AgentDocsTest.php:149`) continua passando.
- RF-40 [Ubiquitous]: Os documentos de `docs/` que dizem como criar empresa (verified at `docs/api-n8n.md:35`) devem citar a tela "Nova empresa" ao lado de `tenants:create`, e `docs/` deve ganhar o passo a passo do dono: aplicar a migration central, rodar o comando que cria a pessoa da plataforma, entrar em `/plataforma` com o autenticador e criar a primeira empresa pela tela. O passo a passo também cobre, sem código novo: (1) o tempo máximo da requisição que o servidor de produção precisa permitir no PHP e no servidor web para a criação pela tela (RNF-05); (2) como recuperar o acesso de uma empresa criada cuja entrega se perdeu, com o que já existe: o segredo da API pelo `tenants:settings {subdomain} --new-secret` e a senha da primeira pessoa pelo "esqueci a senha" do painel da empresa; (3) como a pessoa da plataforma volta a entrar sem a senha ou sem o autenticador, pelo comando (RF-06, RF-20).
  - AC: O passo a passo existe em `docs/`, em português, com os quatro passos na ordem e o endereço escrito como `{dominio-do-produto}/plataforma`, sem domínio real; traz a seção do tempo máximo da requisição em produção, a seção de recuperação da empresa com `tenants:settings --new-secret` e o "esqueci a senha" da empresa, e a seção de recuperação da pessoa da plataforma pelo comando; `docs/api-n8n.md` cita a tela como origem do segredo da API além do comando.

#### Testes (item 8)

- RF-41 [Ubiquitous]: Devem existir testes em `tests/Tenancy`, com as duas empresas `a` e `b` e o domínio central, provando: (1) o painel da plataforma responde 404 no host de `a` e no de `b` (RF-10); (2) quem é de `a` não entra no painel da plataforma, nem com o mesmo e-mail e senha (RF-34); (3) a pessoa da plataforma não entra no painel de `a` (RF-35); (4) a sessão da plataforma não vale em `a` e a de `a` não vale no domínio central (RF-36); (5) criar uma empresa pela tela cria só ela, pronta, com a primeira pessoa como Super Admin, e não toca nos bancos de `a` nem de `b` (RF-21, RF-28); (6) a senha e o segredo da entrega não aparecem em log nem ficam na sessão (RF-23); (7) a atualização Livewire de cada painel é recusada no host do outro (RF-12).
  - AC: Para cada um dos 7 pontos existe pelo menos 1 teste verde em `tests/Tenancy` que usa `a` e `b`.
- RF-42 [Ubiquitous]: A suíte de hoje (275 arquivos PHP em `tests/`, contagem verificada em 2026-12-21) deve continuar provando o mesmo comportamento; nenhum teste é apagado só para a suíte passar.
  - AC: Todo teste removido ou com afirmação mudada aparece listado na entrega com o comportamento que deixou de existir. A lista esperada tem só: a lista de migrations e de tabelas centrais de `tests/Tenancy/CentralSchemaTest.php:36,68` (RF-04); "um painel só" e "nenhuma pasta nova em `app/Filament`" de `tests/Feature/Config/RepositoryAuditTest.php:202,234`, que passam a admitir o painel da plataforma; a afirmação de `tests/Tenancy/HostRoutingTest.php:351` de que toda atualização Livewire responde 404 no domínio central, que passa a valer só para componentes de empresa (RF-12); e afirmações de `tests/Feature/Docs/AgentDocsTest.php` que fixem a ausência de usuário ou painel de plataforma, se houver.

#### O que não muda

- RF-43 [Ubiquitous]: `App\Actions\Tenants\CreateTenant`, `TenantCreationFailed`, `CreatedTenant`, `App\Support\Subdomain` e a lista `tenancy.reserved_subdomains` (verified at `config/tenancy.php:64-71`) não mudam.
  - AC: Esses cinco não aparecem no diff da fase; os testes de `tests/Tenancy/CreateTenantTest.php` e `tests/Tenancy/CreateTenantCommandTest.php` passam sem mudança no que afirmam.
- RF-44 [Ubiquitous]: Os comandos `tenants:create`, `tenants:settings`, `tenants:each` e `tenants:migrate` e a recusa dos comandos do pacote não mudam.
  - AC: Os testes desses comandos e de `RefusedPackageCommandsTest` passam sem mudança no que afirmam.
- RF-45 [Ubiquitous]: O painel da empresa (páginas, Resources, login, recuperação de senha, perfil, guarda `web`), o WhatsApp por empresa da fase 2, a IA de pré-atendimento e a separação por empresa da fase 1 não mudam; pessoa de empresa continua entrando só no painel da empresa.
  - AC: As páginas e Resources do painel `admin` são os mesmos de `RepositoryAuditTest.php:202`; os 11 pontos de `tests/Tenancy/IsolationMatrixTest.php` e os 9 de `tests/Tenancy/WhatsappIsolationMatrixTest.php` continuam verdes; `User` não entra no painel da plataforma.

### UI Requirements

- UI-01 [Ubiquitous]: O painel da plataforma deve ter o nome do produto de `config('app.name')` no cabeçalho e no login, sem nome escrito à mão, e um menu com dois itens: "Nova empresa" e "Empresas".
  - AC: Com `app.name` trocado no teste para `Produto Inventado`, o login e o menu mostram `Produto Inventado`; o menu de uma pessoa da plataforma autenticada tem exatamente os dois itens.
- UI-02 [Ubiquitous]: A configuração do segundo fator deve mostrar o QR code e a chave para digitar no aplicativo, pedir um código para confirmar e só então liberar o painel; os textos ficam em português, no mesmo idioma do painel das empresas.
  - AC: A tela de configuração tem a imagem do QR code, a chave e o campo do código; um código errado não conclui a configuração; um código certo conclui e leva ao início do painel.
- UI-03 [Ubiquitous]: A entrega deve mostrar o endereço, o e-mail, a senha e o segredo em campos só de leitura, cada um com botão de copiar que funciona no navegador, sem nova requisição ao servidor, um aviso em destaque de que a senha e o segredo não serão mostrados de novo e um botão para sair da entrega para a lista de empresas.
  - AC: No HTML da entrega existem 4 campos só de leitura, 4 ações de copiar sem `wire:click`, o aviso e o link para a lista; o link leva à lista, que não traz a senha nem o segredo.
- UI-04 [Ubiquitous]: Os textos novos ficam em português, chamam a unidade isolada de "empresa" e a pessoa de "pessoa da plataforma" ou "dono", nunca "tenant", "inquilino" nem "usuário de plataforma".
  - AC: Nenhum texto novo em view, página, comando ou notificação contém "tenant" nem "inquilino" (busca sem diferenciar maiúsculas); o teste não escreve o nome do produto à mão.
- UI-05 [Ubiquitous]: As telas do painel da plataforma seguem o corte único em `lg` (`CLAUDE.md`, padrão 6): mesmo markup para celular e computador, alvo de toque de 44px e campo de texto com 16px.
  - AC: Nenhuma tela nova tem versão separada para celular; os campos da tela "Nova empresa" usam o tema compilado pelo build local.
- UI-06 [Ubiquitous]: A lista de empresas deve abrir o endereço da empresa numa aba nova e marcar a empresa não pronta de forma visível e com texto, não só por cor.
  - AC: O link do subdomínio de uma empresa pronta tem `target="_blank"` e `rel="noopener"`; a empresa não pronta mostra o texto "não pronta" e o subdomínio sem link (RF-31).
- UI-07 [Ubiquitous]: As telas novas usam o build local; nenhuma biblioteca vem de CDN.
  - AC: `npm run build` conclui com código 0; o HTML das páginas do painel da plataforma não referencia script nem folha de estilo de outro domínio (o QR code é uma imagem `data:` gerada no servidor).

### Contracts

- CT-01 (tabela central de pessoas da plataforma): no banco central, migration em `database/migrations/`; colunas: id, nome (até 255), e-mail (até 255, único, guardado em minúsculas e sem espaços nas pontas, RF-07a), senha (hash), segredo do aplicativo autenticador (cifrado, nulo até configurar e depois de zerado, RF-20) e datas de criação e de alteração. Sem coluna de códigos de recuperação e sem token de "lembrar de mim" (RF-16, RF-20). Nome da tabela e do model à escolha de quem constrói. Model com conexão central fixa e que implementa o contrato de dois fatores do Filament (`HasAppAuthentication`).
- CT-02 (tabela central `sessions`): a mesma estrutura da tabela `sessions` das empresas, no banco central, migration em `database/migrations/`; guarda só sessões do domínio central.
- CT-03 (comando da pessoa da plataforma): `artisan` com dois argumentos, nome e e-mail, para criar; uma forma explícita (opção ou subcomando) para gerar senha nova de uma pessoa existente pelo e-mail; uma opção explícita para zerar o segundo fator de uma pessoa existente pelo e-mail, sozinha ou junto com a senha nova (RF-20). Toda troca de senha ou do segundo fator encerra as sessões da pessoa (RF-20a). Saída: e-mail, senha gerada (quando houver), endereço do painel, aviso de que a senha não é mostrada de novo e, ao zerar, aviso de que o autenticador é configurado de novo no próximo acesso; código 0 no sucesso e diferente de 0 na recusa. Nome e sintaxe à escolha de quem constrói, registrados em `CLAUDE.md`, `AGENTS.md` e no passo a passo de `docs/`.
- CT-04 (rotas do painel da plataforma): prefixo `/plataforma` no host `{dominio-do-produto}` (`config('tenancy.product_domain')`): login, configuração do segundo fator, início, "Nova empresa", lista de empresas e sair; as rotas internas do Filament e do Livewire que essas telas usam. Respostas: 404 em todo host que não é o domínio central; 302 para o login da plataforma sem sessão; 302 para a configuração do segundo fator enquanto ele não está configurado. Páginas com `Cache-Control: no-store`.
- CT-05 (uso de `CreateTenant`): a tela chama a Action fina da plataforma do RF-26a, que toma a trava central por subdomínio e chama `CreateTenant::handle(string $name, string $subdomain, string $adminName, string $adminEmail): CreatedTenant` e a tela trata a recusa "criação em andamento" da trava e `TenantCreationFailed` pelos campos `step`, `state`, `field`, `database` e `isRefusal()` (verified at `app/Actions/Tenants/TenantCreationFailed.php:372-381,426`). Nenhuma assinatura muda.
- CT-06 (configuração de autenticação): `config/auth.php` ganha um guarda de sessão e um provedor para as pessoas da plataforma; o guarda padrão continua `web` com o provedor `users`. Nomes à escolha de quem constrói. Nenhuma chave nova de `.env` é exigida por esta fase.

### Non-Functional Requirements

- RNF-01 (portões): a suíte de testes passa inteira (0 falhas); `vendor/bin/sail bin phpstan analyse --no-progress` no nível 7 termina com 0 erros, sem `ignoreErrors` e sem baseline em `phpstan.neon`; `vendor/bin/sail bin pint --dirty --format agent` não aponta nenhum arquivo; `npm run build` conclui com código 0.
- RNF-02 (isolamento): 0 logins, sessões ou atualizações Livewire que cruzem entre a plataforma e uma empresa nos 7 pontos do RF-41; cada ponto tem pelo menos 1 teste com `a` e `b` em `tests/Tenancy`; os 11 pontos da fase 1 e os 9 da fase 2 continuam verdes.
- RNF-03 (segredos): a senha da primeira pessoa e o segredo da API aparecem em 1 resposta só (a da entrega) e em 0 linhas de log, 0 sessões, 0 notificações e 0 e-mails; a senha da pessoa da plataforma aparece só na saída do comando; senhas só como hash e segredo do autenticador cifrado em repouso; nenhum segredo real entra no repositório.
- RNF-04 (segundo fator): 100% dos logins no painel da plataforma exigem senha e código do aplicativo; 0 páginas do painel abrem sem o segundo fator concluído; limite de 5 tentativas por minuto na senha e no código (RF-15).
- RNF-05 (criação na requisição): a criação roda dentro da requisição, por decisão do dono; nenhum limite em segundos foi fixado. A duração de uma criação pela tela é medida na suíte, na mesma máquina, e registrada na entrega; se ficar lenta com mais migrations, vira fila numa fase posterior. O passo a passo de `docs/` (RF-40) diz ao dono o que o servidor de produção precisa permitir (tempo máximo da requisição no PHP e no servidor web) como passo de operação, sem acessar produção.
- RNF-06 (dados de exemplo): 0 dados reais no repositório; nomes, e-mails (em `example.com`), subdomínios e senhas de testes e documentos são inventados.
- RNF-07 (regras do repositório para quem executa): valem as regras absolutas do `CLAUDE.md` (banco, produção, git, n8n). Em especial: nenhum `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe` nem `DROP` fora dos bancos de teste; a migration central nova é aplicada pelo dono; nem o comando novo nem os `tenants:*` são rodados no ambiente local, só exercitados pela suíte; nenhum commit na `main`; nenhum `merge` ou `push` sem autorização escrita do dono no turno; nenhum acesso a produção; nada no n8n; o `.env` não é lido.
- RNF-08 (camadas): 0 regras de negócio em página Filament ou comando; a tela e o comando chamam Actions; 0 decisões de autorização por nome de papel (`docs/agents/architecture.md`, "Layer responsibilities").
- RNF-09 (duração da suíte): os bancos de empresa de teste continuam criados uma vez por rodada, nunca por teste; a empresa criada pelos testes da tela usa o prefixo `teste_empresa_` e é apagada pela guarda de `Tests\Support\TestTenants`; a linha de base de `vendor/bin/sail test --compact` é medida na primeira tarefa do plano, antes de qualquer mudança, e registrada na entrega.

## FLEXIBLE (Implementation Suggestions)

- **Nomes.** Model `App\Models\PlatformUser` com `use CentralConnection` e tabela `platform_users`; guarda `platform` com provedor `platform_users`; painel `App\Providers\Filament\PlatformPanelProvider` com `->id('platform')->path('plataforma')`; páginas em `app/Filament/Platform/` (por exemplo `Pages/CreateCompany` e `Resources/Companies` sobre `Tenant`); comando `platform:user {name} {email}` com `--new-password` e `--reset-2fa`, sobre Actions em `app/Actions/Platform/` (`CreatePlatformUser`, `ResetPlatformUserPassword`, `ResetPlatformUserTwoFactor`); Action da trava de criação `app/Actions/Platform/CreateCompany`.
- **Painel.** `->authGuard('platform')`, `->login(...)` com uma página de login que esconde o "lembrar de mim", sem `->passwordReset()`, sem `->profile()`, sem `->registration()`; `->multiFactorAuthentication([AppAuthentication::make()->brandName(config('app.name'))], isRequired: true)`, sem `->recoverable()`. Para o RF-20, a Action do comando grava `null` no segredo do autenticador.
- **Encerrar sessões (RF-20a).** Apagar as linhas de `sessions` do banco central com o `user_id` da pessoa, ou o `AuthenticateSession` do Filament/Laravel no painel da plataforma (invalida a sessão quando o hash da senha muda; zerar o segundo fator precisa do mesmo efeito).
- **Trava de criação (RF-26a).** `Cache::lock('platform:create-company:'.$subdomain, <tempo maior que a criação>)` no contexto central, `->get()` sem espera, liberada em `finally`. A regra do `CLAUDE.md` contra `Cache::lock` vale dentro de uma empresa; aqui não há empresa iniciada quando a trava é tomada, mas `CreateTenant` inicia e encerra empresas durante a criação: liberar a trava pelo mesmo objeto de lock, depois de conferir que o contexto voltou ao central.
- **Middleware simétrico.** Um middleware irmão de `EnsureTenant` (por exemplo `EnsureCentral`) que responde 404 quando há empresa iniciada, no painel da plataforma, como persistente no Livewire (`isPersistent: true`), primeiro da lista, antes de `StartSession`.
- **Grupo `web` e Livewire no domínio central.** Hoje o grupo `web` começa por `EnsureTenant` (`bootstrap/app.php:55`), e a rota de atualização do Livewire usa o grupo `web` (`HandleRequests.php:30`). Caminhos: tirar `EnsureTenant` do grupo `web` e pô-lo nas rotas de empresa (`routes/web.php`, `broadcasting/auth`), deixando a rota do Livewire sem decisão de empresa e confiando nos middlewares persistentes de cada painel (`EnsureTenant` no `admin`, `EnsureCentral` na plataforma) para recusar o componente do outro lado; ou uma rota de atualização do Livewire própria. Conferir que `/media/*`, `/quick-messages/*`, `marketing.export-emails` e `/broadcasting/auth` continuam 404 no domínio central (RF-11) e que `HostRoutingTest.php:357` continua verde.
- **Sessão central.** O driver `database` usa a conexão padrão: no domínio central é a central, numa empresa é a da empresa. Basta a migration central de `sessions`. `BindSessionToTenant` hoje não faz nada sem empresa; para o RF-36, marcar a sessão central (por exemplo `tenant_id = null` explícito ou uma chave `central`) e invalidar no domínio central uma sessão marcada com empresa, e vice-versa. Os ids de sessão vivem em bancos diferentes, então um cookie de `a` no domínio central já não acha linha; o teste com driver `database` prova isso. Considerar um nome de cookie próprio para o painel da plataforma.
- **`User::canAccessPanel`.** Passar a devolver `true` só para o painel `admin` (`app/Models/User.php:83`), e `PlatformUser::canAccessPanel` só para o da plataforma: defesa a mais, além dos guardas separados.
- **Redirecionamento de visitante.** `redirectGuestsTo` (`bootstrap/app.php:61`) manda tudo ao login do `admin`; o `Authenticate` do Filament já manda ao login do próprio painel, mas conferir que nada do painel da plataforma cai nessa regra (RF-17).
- **Entrega sem sessão.** Executar `CreateTenant` numa ação do componente e guardar o `CreatedTenant` numa propriedade não pública (privada/protegida), que o Livewire não serializa no snapshot, para renderizar a entrega só naquela resposta; não redirecionar (o redirecionamento exigiria guardar na sessão); não usar `Notification::make()->send()` com os valores (vai à sessão). As ações de copiar no navegador (`x-on:click` com `navigator.clipboard` ou a ação de copiar do Filament que roda no cliente).
- **`no-store`.** Um middleware no painel da plataforma que acrescenta `Cache-Control: no-store` à resposta.
- **Tempo da requisição.** Conferir `max_execution_time` do Sail e anotar no passo a passo do dono o valor necessário em produção.
- **Fuso.** Coluna de data da lista pelo `LocalTime::format` ou com `->timezone(LocalTime::timezone())`, porque `FilamentTimezone` só é definido quando uma empresa é iniciada.
- **E-mail da pessoa da plataforma.** Normalizar num mutator do model e no login (RF-07a, agora RIGID).
- **Testes.** `tests/Tenancy` com `TwoTenants`; sessão real com `config(['session.driver' => 'database'])` nos testes do RF-13, RF-23 e RF-36; a tabela central de pessoas da plataforma precisa ser limpa entre testes, como `CentralSchemaTest.php:107-114` faz com a de números. O código atual do autenticador sai de `AppAuthentication::getCurrentCode($user)`. A empresa criada pela tela num teste nasce com o prefixo `teste_empresa_` e precisa ser apagada no fim, pela mesma guarda.
- **Documentos.** Passo a passo em um arquivo novo de `docs/` (por exemplo `docs/plataforma.md`), referenciado em `CLAUDE.md` e em `AGENTS.md` ("References").
- **Nota para o planejador (ordem das fases do `ralph.sh`).** Mudar o grupo `web` quebra `HostRoutingTest.php:351` de uma vez: a mudança do grupo, o middleware simétrico e a adaptação desse teste ficam na mesma fase. A migration de `sessions` central vem antes do painel. As mudanças em `CentralSchemaTest` e em `RepositoryAuditTest` acompanham a tarefa que cria a tabela e o painel.

## Acceptance Criteria Summary

| ID | Criterion | Testable? |
|----|-----------|-----------|
| RF-01 | Tabela central de pessoas da plataforma, e-mail único, senha em hash, model central | Sim |
| RF-02 | Segredo do autenticador cifrado em repouso | Sim |
| RF-03 | Papéis e permissões das empresas intactos | Sim |
| RF-04 | `sessions` no banco central; esquema central listado | Sim |
| RF-05 | Comando cria a pessoa e mostra a senha uma vez | Sim |
| RF-06 | Comando gera senha nova para pessoa existente | Sim |
| RF-07 | E-mail repetido ou inválido recusado, nada criado | Sim |
| RF-07a | E-mail guardado e comparado em minúsculas e sem espaços | Sim |
| RF-08 | Regra em Action; senha fora do log | Sim |
| RF-09 | Painel em `/plataforma` com guarda e provedor próprios | Sim |
| RF-10 | Painel da plataforma 404 em subdomínio, sem sessão | Sim |
| RF-11 | Painel e rotas de empresa continuam 404 no domínio central | Sim |
| RF-12 | Livewire de cada painel recusado no host do outro | Sim |
| RF-13 | Sessão da plataforma no banco central, cookie só do host | Sim |
| RF-14 | Página `/` central igual | Sim |
| RF-15 | Limite de 5 tentativas por minuto na senha e no código | Sim |
| RF-16 | Sem cadastro, recuperação, perfil, gestão de pessoas nem "lembrar de mim" | Sim |
| RF-17 | Visitante vai ao login da plataforma | Sim |
| RF-18 | Sem segundo fator configurado, só a configuração abre | Sim |
| RF-19 | Código pedido a cada login | Sim |
| RF-20 | Comando zera o segundo fator; reconfigura no próximo acesso | Sim |
| RF-20a | Troca de senha ou do segundo fator encerra as sessões da pessoa | Sim |
| RF-21 | Tela "Nova empresa" chama `CreateTenant`; `no-store` | Sim |
| RF-22 | Entrega única com endereço, e-mail, senha e segredo | Sim |
| RF-23 | Senha e segredo fora de resposta posterior, sessão, log, notificação e e-mail | Sim |
| RF-24 | Recusa no próprio campo, em português | Sim |
| RF-25 | Falha mostra passo, estado e "recomeça do zero" | Sim |
| RF-26 | Envio duplo não cria duas vezes; botão desabilitado | Sim |
| RF-26a | Envio concorrente recusado "criação em andamento", nada apagado | Sim |
| RF-27 | Sessão central mantida e contexto central depois da criação | Sim |
| RF-28 | Criar pela tela não toca em `a` nem em `b` | Sim |
| RF-29 | Primeira pessoa entra na empresa criada como Super Admin | Sim |
| RF-30 | Telas só para pessoa da plataforma com segundo fator | Sim |
| RF-31 | Lista com nome, link só se pronta, pronta e data no fuso padrão | Sim |
| RF-32 | Lista sem editar, suspender, apagar; só conexão central | Sim |
| RF-33 | Autorização da lista e da criação em policy | Sim |
| RF-34 | Pessoa de empresa não entra na plataforma | Sim |
| RF-35 | Pessoa da plataforma não entra na empresa | Sim |
| RF-36 | Sessão de um lado não vale do outro | Sim |
| RF-37 | Mesmo id dos dois lados não herda sessão | Sim |
| RF-38 | `CLAUDE.md` atualizado, regras absolutas intactas | Sim (revisão do diff) |
| RF-39 | `AGENTS.md` e `docs/agents/` sem afirmações vencidas | Sim |
| RF-40 | Docs de criar empresa e passo a passo do dono | Sim (revisão do diff) |
| RF-41 | Testes com duas empresas nos 7 pontos | Sim |
| RF-42 | Suíte de hoje mantida; mudanças listadas | Sim (lista de testes mudados) |
| RF-43 | `CreateTenant`, falhas, `Subdomain` e reservados intactos | Sim |
| RF-44 | Comandos `tenants:*` intactos | Sim |
| RF-45 | Painel da empresa, WhatsApp, IA e isolamento intactos | Sim |
| UI-01 | Nome do produto de `app.name`; menu com dois itens | Sim |
| UI-02 | Configuração do segundo fator com QR, chave e código | Sim |
| UI-03 | Entrega com 4 campos, copiar no navegador, aviso e saída | Sim |
| UI-04 | Textos em português, "empresa", sem "tenant" | Sim |
| UI-05 | Corte único em `lg`, tema do build | Sim |
| UI-06 | Link em aba nova; "não pronta" com texto | Sim |
| UI-07 | Build local, sem CDN | Sim |
| RNF-01 | Suíte, PHPStan nível 7, Pint e build verdes | Sim |
| RNF-02 | Zero cruzamento nos 7 pontos novos e nos 20 anteriores | Sim |
| RNF-03 | Segredos em 1 resposta só; zero em log, sessão, notificação e e-mail | Sim |
| RNF-04 | Segundo fator em 100% dos logins | Sim |
| RNF-05 | Criação na requisição; duração medida e registrada | Sim (registro na entrega) |
| RNF-06 | Zero dado real | Sim (revisão do diff) |
| RNF-07 | Regras absolutas cumpridas por quem executa | Sim (revisão do histórico) |
| RNF-08 | Nenhuma regra em página ou comando | Sim |
| RNF-09 | Bancos de teste uma vez por rodada; linha de base registrada | Sim |

Marcadores em aberto: 0 (RF-20 resolvido na versão 1.1: o comando zera o segundo fator; sem códigos de recuperação).

## Distribution by Repo (if multi-repo)

| Repo | RFs | Contracts |
|------|-----|-----------|
| lara-ia-br (único) | RF-01 a RF-45 (com RF-07a, RF-20a e RF-26a), UI-01 a UI-07 | CT-01 a CT-06 |

Nada desta fase toca o n8n, a Meta ou produção. A migration central e a criação da primeira pessoa da plataforma são passos do dono, descritos no passo a passo de `docs/`.
