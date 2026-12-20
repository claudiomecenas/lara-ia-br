# SPEC: fase-1-empresas

## Metadata
- Source: developer description via /plan (`docs/superpowers/specs/2026-12-19-produto-saas-fase-1-descricao.md`, seção "Descrição (colar no `/plan`)"; contexto de produto em `docs/superpowers/specs/2026-12-18-produto-saas-roteiro-design.md`)
- Service: lara-ia-br
- Tier: complete
- Version: 1.1
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md` (regras do dono em `CLAUDE.md`)

## Context

O sistema é um atendimento ao cliente por WhatsApp (quadro de conversas, Chat, contatos, IA de pré-atendimento, Marketing) que hoje serve **uma empresa só**: um banco, um canal de tempo real, uma raiz de arquivos, um segredo de API, um fuso de exibição. Ele vai ser vendido por assinatura a várias empresas na mesma instalação, e o pior defeito possível é uma empresa ver dado de outra.

Nesta fase o sistema passa a servir **várias empresas na mesma instalação, cada uma com o seu banco de dados PostgreSQL e o seu subdomínio, sem que uma enxergue a outra**, e isso é provado por testes com duas empresas. Não entra tela nova e nada muda no que a equipe de uma empresa vê ou faz. As fases 2 (WhatsApp por empresa), 3 (IA por empresa) e 4 (painel do dono) dependem desta.

**Decisões já tomadas pelo dono (não são perguntas em aberto):**

- Pacote `stancl/tenancy` 3.x, um banco PostgreSQL por empresa, identificação pelo domínio. Ensaiado em 2026-12-19 na branch local `spike/tenancy` (só consulta, nunca merge), com `"stancl/tenancy": "^3.10"` (verified at `spike/tenancy:composer.json:20`): banco, papéis e permissões, raiz do disco `s3`, job em fila, painel do Filament pelo domínio e atualização do Livewire responderam cada um pela sua empresa em Laravel 13, Filament 5 e Livewire 4. O ensaio **não** cobriu o tempo real (feito à mão nesta fase), o cache por empresa (o bootstrapper de cache ficou desligado no ensaio) nem o uso no navegador.
- "Camada própria" e "todas as empresas no mesmo banco com coluna de empresa" foram descartadas.
- A primeira pessoa da empresa é Super Admin; a senha dela é gerada e mostrada uma vez no terminal; o cache passa para o Redis; o `DemoSeeder` cria duas empresas de exemplo; o domínio central mostra uma página simples e `/admin` responde 404 nele; os testes podem apagar os bancos de empresa que criaram, só no ambiente de teste; a chamada ao n8n usa um segredo da plataforma separado do segredo da API de cada empresa e leva o endereço da empresa; um comando artisan troca o segredo e o fuso; quem executa atualiza o `CLAUDE.md` nos fatos que mudam, sem tocar nas regras absolutas.

**Ponto de partida:** não existe instalação deste repositório com dados. Não há conversão do banco único de hoje para banco de empresa; o banco local do dono é recriado por ele depois da fase, com o comando que o plano entrega.

**Regras de arquitetura que esta SPEC respeita (fonte entre parênteses):**

- Camadas: telas (`app/Filament`, `app/Livewire`) e controllers da API (`app/Http/Controllers/Api/Integrations`) não decidem estado de conversa; delegam às Actions (`docs/agents/architecture.md`, "Layer responsibilities").
- Regra de negócio fica em `app/Actions/`, uma classe por operação, método `handle()`, com transação e trava de linha; as Actions são o contrato que a API do n8n e a IA chamam (`AGENTS.md`, "Convenções gerais"). Consequência nesta fase: **nenhuma Action ganha parâmetro de empresa**; dentro de um banco continua existindo "uma empresa só".
- Autorização só em policies e no `Gate::before` do Super Admin, por permissão e nível, nunca por nome de papel (`AGENTS.md`; `docs/agents/domain_rules.md`, "Papéis e permissões"). Super Admin continua sendo um papel dentro da empresa.
- Integrações externas atrás de interface em `app/Services/<Nome>/`, com implementação real, "não configurada" e fake em `tests/Support/` (`AGENTS.md`).
- Tempo real pelos observers e por `App\Support\Realtime`: um evento por conversa por transação, depois do commit; falha do Reverb não quebra a operação (`AGENTS.md`, "Dados e infraestrutura").
- S3 sempre pelo disco `s3`, com caminho relativo e raiz derivada do nome do produto (`AGENTS.md`; `config/filesystems.php:63`).
- Horário mostrado passa por `App\Support\LocalTime`; `app.timezone` (UTC) não muda (`AGENTS.md`).

**Achados no código que a fase precisa cobrir (verificados):**

| Hoje (único) | Onde |
|---|---|
| Canal privado `atendimento` | `routes/channels.php:6`; os 5 eventos em `app/Events/*.php`; telas em `resources/views/filament/pages/atendimento.blade.php:48` e `resources/views/livewire/realtime-alerts.blade.php:37` |
| Autorização do canal sem conferir empresa | `app/Broadcasting/AtendimentoChannel.php:13` |
| Segredo da API lido de `services.n8n.secret` (`N8N_INTEGRATION_SECRET`) | `config/services.php:60`; `app/Http/Middleware/EnsureIntegrationSecret.php:21` |
| O mesmo segredo mandado ao n8n | `app/Providers/AppServiceProvider.php:78`; `app/Services/N8n/HttpN8nClient.php:34` |
| Corpo da chamada ao n8n só com `conversation_id` e `message_id` | `app/Services/N8n/HttpN8nClient.php:38` |
| Fuso de exibição de `app.display_timezone` (`APP_DISPLAY_TIMEZONE`) | `config/app.php:81`; `app/Support/LocalTime.php:16`; `routes/console.php:14` |
| Fuso da IA de `services.ai.timezone` (`APP_DISPLAY_TIMEZONE`) | `config/services.php:88`; `app/Console/Commands/CloseSilentAiConversations.php:21`; `app/Http/Resources/Integrations/ConversationStateResource.php:69` |
| Fuso do Filament fixado no boot | `app/Providers/AppServiceProvider.php:112` |
| Limitador da API por IP, sem empresa (`integrations:` + IP, 300/min) | `app/Providers/AppServiceProvider.php:114` |
| Chaves de cache dos avisos sem empresa | `app/Services/Ai/AiFallbackAlerter.php:27`; `app/Support/RefusedWhatsappNumberAlerter.php:27` |
| Cache padrão `database`; fila padrão `database`; sessão padrão `database` | `config/cache.php:18`; `config/queue.php:16`; `config/session.php:21` |
| Tabelas `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` no mesmo esquema das tabelas de negócio | `database/migrations/0001_01_01_00000{0,1,2}_*.php` |
| Agenda única | `routes/console.php:11-14` |
| `/` redireciona para `/admin` | `routes/web.php:9` |
| Suíte amarrada a `RefreshDatabase` no banco `testing`, com `CACHE_STORE=array` e `N8N_INTEGRATION_SECRET` forçado vazio | `tests/Pest.php:23-25`; `phpunit.xml:25-38` |
| CI cria `testing` e roda `composer setup` (`migrate --force`), sem Redis | `.github/workflows/tests.yml` |

## AS IS — Estado atual

```mermaid
flowchart LR
  Equipe["Equipe no navegador"] -->|"um endereço só"| Painel["Painel Filament /admin<br/>login, Livewire, rotas de arquivo"]
  N8N["n8n"] -->|"X-Integration-Secret único"| API["API /api/integrations/*<br/>6 rotas"]
  Env[".env<br/>N8N_INTEGRATION_SECRET<br/>APP_DISPLAY_TIMEZONE"] --> API
  Env --> Painel
  Painel --> Actions["Actions"]
  API --> Actions
  Actions --> DB[("Banco único pgsql<br/>negócio + sessions + cache + jobs")]
  Actions -->|"despacha depois do commit"| Fila["Filas whatsapp, media, default"]
  Fila --> Worker["Worker único"]
  Worker --> DB
  Agenda["Agenda<br/>4 comandos"] --> DB
  Actions -->|"observers + Realtime"| Canal["Canal privado atendimento"]
  Canal --> Painel
  Actions --> S3[("Disco s3<br/>raiz do produto")]
  Actions --> Cache[("Cache em banco de dados<br/>chaves sem empresa")]
  Actions -->|"triggerReply com o mesmo segredo<br/>conversation_id + message_id"| N8N
```

Hoje tudo é único: um banco guarda negócio, sessão, cache e filas; um canal privado `atendimento` avisa todas as telas; a API e a chamada ao n8n usam o mesmo segredo vindo do `.env`; o fuso de exibição é um só. Não há noção de empresa em nenhuma camada.

## TO BE — Estado proposto

```mermaid
flowchart LR
  Equipe["Equipe no navegador"] -->|"subdomínio da empresa"| NEW_Ident["Identificação pelo domínio (novo)"]
  N8N["n8n"] -->|"segredo da empresa, no subdomínio dela"| NEW_Ident
  Visitante["Visitante"] -->|"domínio central"| NEW_Central["Página simples do produto (novo)<br/>/admin responde 404"]
  NEW_Ident -->|"empresa desconhecida ou não pronta"| NEW_404["404 (novo)"]
  NEW_Ident --> Painel["Painel Filament /admin (alterado)<br/>login, sessão, Livewire, rotas de arquivo por empresa"]
  NEW_Ident --> API["API /api/integrations/* (alterado)<br/>segredo e limitador por empresa"]
  Painel --> Actions["Actions<br/>sem parâmetro de empresa"]
  API --> Actions
  Actions --> NEW_DBE[("Banco da empresa (novo)<br/>esquema de hoje + configurações")]
  NEW_Cfg["Configurações da empresa (novo)<br/>segredo da API cifrado, fuso"] --> API
  NEW_Cfg --> Painel
  NEW_DBE --- NEW_Cfg
  NEW_DBC[("Banco central (novo)<br/>empresas, domínios, jobs, job_batches, failed_jobs")] --> NEW_Ident
  Actions -->|"despacha com a empresa"| Fila["Filas whatsapp, media, default (alterado)<br/>tabela jobs no banco central"]
  Fila --> NEW_DBC
  Fila --> Worker["Worker único (alterado)<br/>roda cada job na empresa dele"]
  Worker --> NEW_DBE
  Agenda["Agenda (alterado)<br/>4 comandos por empresa"] --> NEW_DBE
  Actions -->|"observers + Realtime"| Canal["Canal privado por empresa (alterado)"]
  Canal --> Painel
  Actions --> S3[("Disco s3 (alterado)<br/>raiz da empresa abaixo da raiz do produto")]
  Actions --> Cache[("Cache no Redis (alterado)<br/>isolado por empresa")]
  Actions -->|"triggerReply com o segredo da plataforma<br/>+ endereço da empresa"| N8N
  NEW_CmdCriar["Comando: criar empresa (novo)"] --> NEW_DBC
  NEW_CmdCriar --> NEW_DBE
  NEW_CmdCfg["Comando: configurações da empresa (novo)"] --> NEW_Cfg
```

Nós novos e alterados e os requisitos que os realizam: banco central e banco da empresa (RF-01 a RF-04, CT-08); identificação pelo domínio, 404 e página central (RF-08 a RF-13, UI-01, CT-01); painel, login e sessão por empresa (RF-10, RF-14 a RF-16); comando de criar empresa (RF-05 a RF-07, RF-17 a RF-21, CT-05); filas e worker (RF-22 a RF-24); agenda (RF-25 a RF-27); disco `s3` (RF-28 a RF-30); cache no Redis (RF-31 a RF-33); canal por empresa (RF-34 a RF-37, CT-04); configurações da empresa e comando de configurações (RF-38 a RF-42, RF-52 a RF-54, CT-06, CT-07); API por empresa (RF-43 a RF-46, CT-02); chamada ao n8n (RF-47 a RF-51, RF-66, CT-03); endereço da empresa em links gerados fora de requisição (RF-67); seeder e testes (RF-56, RF-68, RF-59 a RF-61, RF-69). As Actions aparecem sem mudança de contrato (RF-62).

## Scope

- **In**:
  - Banco central e banco por empresa; migrations em duas pastas (item 1).
  - Empresa com nome, subdomínio validado e subdomínios reservados (item 2).
  - Endereço por subdomínio, domínio do produto em configuração, domínio central sem painel, 404 para subdomínio desconhecido (item 3).
  - Sessão e login por empresa (item 4).
  - Comando artisan que cria uma empresa pronta (item 5).
  - Filas (item 6), agenda (item 7), arquivos (item 8), cache no Redis (item 9), tempo real (item 10) por empresa.
  - Configurações da empresa no banco dela, com segredos cifrados: segredo da API `integrations/*` e fuso de exibição (item 11).
  - API `integrations/*` por empresa (item 12).
  - Chamada do sistema ao n8n com segredo da plataforma e endereço da empresa; documentos `docs/api-n8n.md`, `docs/ia/workflow.md` e `docs/ia/workflow.json` atualizados (item 13).
  - Comando artisan que troca o segredo da API e o fuso de uma empresa (item 14).
  - Desenvolvimento local em `subdominio.localhost`, `DemoSeeder` com duas empresas de exemplo, `composer setup`, workflow do GitHub e `.env.example` ajustados (item 15).
  - Suíte de hoje rodando dentro de uma empresa e testes novos com duas empresas (item 16).
  - Atualização manual de `CLAUDE.md`, `AGENTS.md` e `docs/agents/` na última tarefa (item 17).
- **Out**:
  - Painel do dono da plataforma e usuário de plataforma.
  - Planos, limites e situações da empresa (teste, suspensa, cancelada).
  - Cadastro público e cobrança.
  - Telas de Configurações (inclusive Configurações → WhatsApp e Configurações → IA).
  - Token do WhatsApp e chaves de IA por empresa; `WHATSAPP_TOKEN`, as chaves de IA, `N8N_AI_NAME`, `AI_*` e `N8N_SIMULATION_WEBHOOK_URL` continuam no `.env`, iguais para todas as empresas, até as fases 2 e 3.
  - Webhook da Meta direto no produto.
  - Acesso de suporte.
  - Apagar, exportar ou renomear empresa; trocar o subdomínio; backup por empresa.
  - Certificado e DNS curinga do servidor (são do dono).
  - Publicar qualquer coisa no n8n: publicar o fluxo é do dono.
  - Conversão de dados do banco único de hoje para banco de empresa (não há instalação com dados).
  - Mudança em: quadro por etapas e por time, Chat, transferência e fechamento, contatos, papéis e permissões, números e modelos do WhatsApp, envio e recebimento, IA de pré-atendimento, Conhecimento, Simulador, vigia e sinos, Marketing, layout de celular, formato da API `integrations/*`.
  - Limitação conhecida e aceita: enquanto as fases 2 e 3 não chegam, duas empresas reais não podem usar WhatsApp e IA ao mesmo tempo, porque o token e as chaves ainda são um só.
  - Limitação conhecida e aceita até a fase 3: `AI_REPLY_ALERT_EMAILS` é um só para todas as empresas; o e-mail "A IA não respondeu" de qualquer empresa vai para a mesma lista do `.env`.
  - Limitação conhecida e aceita até a fase 3: o fluxo do n8n continua formatando o histórico e o dia da semana do prompt em `America/Sao_Paulo`, mesmo para empresa com outro fuso; o painel e a API seguem o fuso da empresa (RF-41). A limitação fica registrada em `docs/ia/workflow.md` (RF-49).
  - Limitação conhecida e aceita até a fase 2: no fluxo do n8n, a execução que começa no webhook da Meta usa `Configuração.app_url`, que é o subdomínio da única empresa com WhatsApp (RF-49).

## RIGID (Non-Negotiable)

Vocabulário: **empresa** é a unidade isolada (o nome usado no código é escolha de quem constrói); **domínio central** é o domínio do produto sem subdomínio; **empresa pronta** é a que concluiu todos os passos de criação; **dentro da empresa** significa que banco, arquivos, cache, fila, configurações e tempo real usados são os daquela empresa.

### Functional Requirements

#### Banco central e banco por empresa (item 1)

- RF-01 [Ubiquitous]: O banco central deve guardar somente o que é da plataforma: as empresas, os domínios delas e as tabelas de fila `jobs`, `job_batches` e `failed_jobs` (verified at `database/migrations/0001_01_01_000002_create_jobs_table.php:14,24,37`).
  - AC: Num banco central novo, depois de `migrate`, o conjunto de tabelas do esquema `public` é exatamente: a tabela de empresas, a tabela de domínios, `jobs`, `job_batches`, `failed_jobs` e a tabela de controle de migrations; não existe nenhuma tabela de usuários, contatos, conversas, mensagens, papéis, permissões, sessões ou cache.
- RF-02 [Ubiquitous]: Cada empresa deve ter um banco PostgreSQL próprio com o esquema de empresa (as tabelas de negócio de hoje mais o lugar das configurações da empresa do RF-38).
  - AC: Duas empresas criadas respondem nomes de banco diferentes entre si e diferentes do banco central; um contato gravado na empresa A conta 1 em A, 0 em B e a tabela de contatos não existe no banco central.
- RF-03 [Ubiquitous]: As migrations devem estar separadas em duas pastas, uma central e uma de empresa; `migrate` aplica somente as centrais e o comando do pacote `tenants:migrate` (verified at `spike/tenancy:tests/Spike/TenancySpikeTest.php:55`) aplica as de empresa em todos os bancos de empresa.
  - AC: `migrate` num banco central novo não cria nenhuma tabela de negócio; `tenants:migrate` com duas empresas deixa as duas com o mesmo conjunto de tabelas de empresa.
- RF-04 [Unwanted]: Se a aplicação das migrations de empresa falhar numa empresa, então o comando deve seguir para as demais empresas e informar qual empresa falhou.
  - AC: Com três empresas em que a segunda falha, a primeira e a terceira terminam migradas e a saída do comando identifica a segunda como a que falhou.

#### Empresa (item 2)

- RF-05 [Ubiquitous]: Uma empresa deve ter nome e subdomínio; o subdomínio é único entre as empresas, só com letras minúsculas `a-z`, números `0-9` e hífen, de 3 a 40 caracteres, sem começar nem terminar com hífen.
  - AC: São aceitos `acme`, `a1b`, `minha-empresa-2` e um subdomínio válido de 40 caracteres; são recusados `ab` (2 caracteres), um de 41 caracteres, `-acme`, `acme-`, `Acme`, `ac_me`, `ac.me`, `açme` e um subdomínio já usado por outra empresa.
- RF-06 [Unwanted]: Se o subdomínio pedido estiver na lista de reservados, então o sistema deve recusá-lo; a lista contém pelo menos `www`, `app`, `admin`, `api`, `suporte` e `painel`.
  - AC: Cada um dos seis subdomínios listados é recusado na criação de empresa, sem criar banco nem registro de empresa.
- RF-07 [Ubiquitous]: Em toda saída de comando, página e mensagem visível criada ou alterada nesta fase, a unidade isolada deve ser chamada de "empresa".
  - AC: Nenhuma saída dos comandos do CT-05 e do CT-06 e nenhum texto da página do UI-01 contém as palavras "tenant" ou "inquilino".

#### Endereço (item 3)

- RF-08 [Ubiquitous]: O domínio do produto deve vir de configuração; nenhum arquivo de código, rota, view ou teste traz o domínio do produto escrito à mão.
  - AC: Trocar o valor da configuração do domínio do produto muda os hosts em que as empresas respondem sem outra mudança de código; uma busca pelo domínio de produção ou de exemplo configurado em `app/`, `routes/`, `resources/`, `bootstrap/` e `database/` devolve zero ocorrências (a busca não vale para o valor local `localhost`, que aparece por outros motivos).
- RF-09 [Event-Driven]: Quando chega uma requisição no host `subdominio.dominio-do-produto` de uma empresa pronta, o sistema deve responder dentro daquela empresa em: todo o painel (`/admin`), o login, as rotas de arquivo `media.show`, `media.preview`, `quick-messages.image` e `marketing.export-emails` (verified at `routes/web.php:11-14`), a atualização do Livewire, a autorização do tempo real e as seis rotas `/api/integrations/*` (verified at `routes/api.php:10-16`).
  - AC: Para cada uma dessas superfícies existe um teste em que a mesma requisição, feita no subdomínio de A e no subdomínio de B, lê somente dados de A e somente dados de B, respectivamente.
- RF-10 [Ubiquitous]: No subdomínio de uma empresa, `/` deve continuar redirecionando para `/admin` (verified at `routes/web.php:9`) e visitante sem sessão em rota autenticada deve continuar indo para o login do painel daquela empresa.
  - AC: `GET /` no subdomínio de A responde redirecionamento para `/admin` no mesmo host; `GET /media/1` sem sessão no subdomínio de A redireciona para o login no host de A.
- RF-11 [Ubiquitous]: No domínio central não existe painel: `GET /` responde 200 com a página do UI-01, e `/admin` responde 404.
  - AC: No domínio central, `GET /` responde 200 e `GET /admin` e `GET /admin/login` respondem 404.
- RF-12 [Unwanted]: Se uma rota de empresa (rotas de arquivo, atualização do Livewire, autorização do tempo real, `/api/integrations/*`) for chamada no domínio central, então o sistema deve responder 404 sem ler nenhum banco de empresa.
  - AC: No domínio central, `GET /media/1`, `GET /api/integrations/conversations/1` e a autorização do tempo real respondem 404.
- RF-13 [Unwanted]: Se o host for um subdomínio que não é de nenhuma empresa pronta, então o sistema deve responder 404 em qualquer caminho.
  - AC: `GET /`, `GET /admin`, `GET /admin/login` e `GET /api/integrations/conversations/1` num subdomínio inexistente respondem 404; o mesmo vale para o subdomínio de uma empresa marcada como não pronta (RF-21).

#### Sessão e login por empresa (item 4)

- RF-14 [Ubiquitous]: Um usuário pertence a uma empresa e só entra pelo subdomínio dela.
  - AC: Com `pessoa@example.com` cadastrada só em A, o login com essas credenciais no subdomínio de A entra no painel, e no subdomínio de B é recusado com a mensagem de credenciais inválidas que o login já mostra hoje.
- RF-15 [Ubiquitous]: O cookie de sessão deve valer só para o host do subdomínio, nunca para o domínio do produto inteiro.
  - AC: A resposta de login no subdomínio de A grava o cookie de sessão sem atributo `Domain` que cubra o domínio do produto ou outro subdomínio.
- RF-16 [Unwanted]: Se a sessão autenticada de uma empresa for apresentada no subdomínio de outra, então o sistema não deve abrir o painel da outra, mesmo que as duas empresas tenham um usuário com o mesmo id ou o mesmo e-mail.
  - AC: Com usuário de id 1 e e-mail `admin@example.com` nas duas empresas, a sessão criada em A, apresentada em `/admin/atendimento` no subdomínio de B, não responde 200 nem mostra nenhum dado de A ou de B: redireciona para o login de B.

#### Comando que cria uma empresa (item 5)

- RF-17 [Event-Driven]: Quando o comando de criar empresa recebe nome da empresa, subdomínio, nome e e-mail da primeira pessoa, todos válidos, o sistema deve: criar o banco da empresa; aplicar as migrations de empresa; instalar o modelo padrão de `App\Support\InitialContent` (etapas, motivos de fechamento, permissões e papéis de sistema; verified at `app/Support/InitialContent.php:42`); gravar as configurações iniciais (segredo da API gerado, fuso `America/Sao_Paulo`); e criar a primeira pessoa como Super Admin daquela empresa.
  - AC: Depois do comando, a empresa responde no subdomínio; o banco dela tem as etapas, os motivos, as permissões e os papéis de sistema do `InitialContent` e exatamente 1 usuário, com o papel Super Admin; o comando termina com código de saída 0.
- RF-18 [Ubiquitous]: A senha da primeira pessoa deve ser gerada pelo comando e mostrada uma única vez no terminal; o segredo da API da empresa deve ser gerado na criação e mostrado uma única vez pelo mesmo comando.
  - AC: A saída do comando contém a senha e o segredo em texto; no banco da empresa a senha existe só como hash e o segredo só cifrado; nenhum outro comando, tela ou linha de log mostra esses dois valores.
- RF-19 [Event-Driven]: Quando a primeira pessoa entra com o e-mail e a senha mostrados pelo comando, no subdomínio da empresa criada, o sistema deve abrir o painel e servir o quadro (`/admin/atendimento`, slug verified at `app/Filament/Pages/Atendimento.php:53`), o Chat e a página Marketing → Público sem erro.
  - AC: Numa empresa recém-criada pelo comando, com banco central novo, as três páginas respondem 200 para a primeira pessoa autenticada.
- RF-20 [Unwanted]: Se o subdomínio for inválido (RF-05), reservado (RF-06) ou já usado, ou se o e-mail for inválido, então o comando deve recusar antes de criar qualquer coisa, dizer o motivo e terminar com código de saída diferente de 0.
  - AC: Para cada um dos quatro casos, depois do comando não existe registro novo de empresa nem banco novo, a mensagem nomeia o campo recusado e o código de saída é diferente de 0. "Já usado" significa subdomínio de uma empresa pronta; o subdomínio de uma empresa não pronta segue o RF-21.
- RF-21 [Unwanted]: Se um passo da criação falhar, então o comando deve desfazer tudo o que ele mesmo criou naquela execução (registro da empresa, domínio e banco), dizer qual passo falhou e em que estado a empresa ficou, e terminar com código de saída diferente de 0. A empresa só fica marcada como "não pronta" (e inacessível) quando o próprio desfazer falha.
  - AC: Forçando a falha em cada passo (criar banco, migrations, modelo padrão, configurações, primeira pessoa), depois do comando não existe registro da empresa, domínio nem banco dela, o subdomínio responde 404 e a saída informa o passo que falhou e o estado final "desfeita". Forçando também a falha do desfazer, a empresa fica marcada como não pronta, o subdomínio responde 404, nenhum login é possível nele e a saída informa o estado final "não pronta".
  - Quando o comando é rodado de novo com o subdomínio de uma empresa não pronta, ele termina a limpeza do que sobrou daquela empresa e cria do zero, sem retomar passos.
    - AC: Depois de uma criação que deixou a empresa não pronta, a nova execução com o mesmo subdomínio e entradas válidas termina com código 0 e deixa uma empresa pronta (RF-17), com exatamente 1 usuário e nenhum dado da tentativa anterior.
  - O comando nunca apaga um banco que já existia antes da execução e que não pertence a uma empresa não pronta: se o nome de banco que ele usaria já existe sem empresa correspondente, recusa antes de criar qualquer coisa e diz o nome do banco.
    - AC: Com um banco pré-existente de mesmo nome e nenhum registro de empresa, o comando termina com código diferente de 0, a saída contém o nome do banco, o banco continua existindo com o conteúdo intacto e nenhum registro de empresa é criado.

#### Filas (item 6)

- RF-22 [Ubiquitous]: Um único worker deve atender os jobs de todas as empresas; as tabelas de fila ficam no banco central (RF-01).
  - AC: Com um job despachado em A e outro em B, um único processo de worker executa os dois; nenhuma tabela `jobs` existe em banco de empresa com linhas pendentes.
- RF-23 [Event-Driven]: Quando um job é despachado dentro de uma empresa (`DeliverWhatsappMessage`, `ProcessInboundMedia`, os e-mails em fila `AiFallbackAlertMail`, `AiReplyFailedMail` e `RefusedWhatsappNumberMail`, e os avisos em fila; classes verified at `app/Jobs/` e `app/Mail/`), o job deve carregar a empresa e rodar no banco, nos arquivos, no cache e nas configurações dela.
  - AC: Um job despachado em A que grava um registro deixa 1 registro em A, 0 em B e 0 no banco central; um job despachado em A que lê o fuso de exibição lê o fuso de A quando A e B têm fusos diferentes.
- RF-24 [Unwanted]: Se o worker executar em sequência um job de A e um job de B, então o segundo não deve herdar nada da empresa do primeiro.
  - AC: No mesmo processo de worker, job de A seguido de job de B grava cada registro só no banco da empresa que o despachou.

#### Agenda (item 7)

- RF-25 [Ubiquitous]: `ai:close-silent`, `ai:abandon-simulations`, `ai:watch-replies` e `contacts:harvest-emails --open` (verified at `routes/console.php:11-14`) devem rodar para cada empresa pronta, dentro dela, com as frequências de hoje (de hora em hora, de hora em hora, a cada minuto e diária).
  - AC: Com A e B tendo, cada uma, uma conversa que o comando deve tratar, uma rodada da agenda trata a de A no banco de A e a de B no banco de B; uma conversa que só existe em A não é tocada pela execução de B.
- RF-26 [Unwanted]: Se um comando da agenda falhar numa empresa, então a execução deve continuar para as outras e a falha deve ficar no log com a identificação da empresa.
  - AC: Com a execução em A lançando exceção, a execução em B conclui o efeito esperado e existe 1 linha de log de erro que contém o identificador ou o subdomínio de A.
- RF-27 [State-Driven]: Enquanto uma empresa tiver um fuso de exibição configurado, `contacts:harvest-emails --open` deve rodar para ela às 03:00 desse fuso.
  - AC: Com A em `America/Sao_Paulo` e B em `America/Manaus`, a execução de A é devida às 03:00 de São Paulo e a de B às 03:00 de Manaus, em instantes UTC diferentes.

#### Arquivos (item 8)

- RF-28 [Ubiquitous]: No disco `s3`, cada empresa deve ter uma raiz própria, abaixo da raiz do produto (`Str::slug(config('app.name'))`, verified at `config/filesystems.php:63`).
  - AC: A raiz efetiva do disco `s3` dentro de A e dentro de B são diferentes entre si, as duas começam pela raiz do produto, e fora de qualquer empresa a raiz volta a ser a do produto.
- RF-29 [Unwanted]: Se um caminho forjado apontar para arquivo de outra empresa (inclusive com segmentos `..` ou com a raiz da outra empresa no caminho), então a empresa não deve ler, listar nem apagar esse arquivo.
  - AC: Com um arquivo gravado em A, as rotas `media.show`, `media.preview` e `quick-messages.image` chamadas em B com o id ou o caminho correspondente respondem 404; a listagem do disco dentro de B não contém o arquivo; uma tentativa de apagar por caminho forjado dentro de B deixa o arquivo de A existente.
- RF-30 [Ubiquitous]: Os arquivos temporários de upload devem ser separados por empresa.
  - AC: Um upload temporário feito no subdomínio de A fica num local que a listagem de temporários dentro de B não devolve.

#### Cache (item 9)

- RF-31 [Ubiquitous]: O armazenamento padrão de cache da aplicação deve ser o Redis (o serviço `redis` já existe no Sail, verified at `compose.yaml:53`); o armazenamento em banco de dados deixa de ser o padrão.
  - AC: `.env.example` e o padrão de configuração apontam o cache para o Redis; não existe tabela de cache no banco central (RF-01); a suíte de testes também roda com o cache no Redis (RF-69).
- RF-32 [Ubiquitous]: Nenhuma chave de cache de uma empresa deve ser lida por outra, incluindo: o cache de permissões e papéis; os avisos com intervalo de `AiFallbackAlerter` (verified at `app/Services/Ai/AiFallbackAlerter.php:27`) e `RefusedWhatsappNumberAlerter` (verified at `app/Support/RefusedWhatsappNumberAlerter.php:27`); e o limitador de requisições da API (RF-33).
  - AC: (1) Uma chave gravada em A com um valor não existe em B. (2) Com um papel de mesmo nome tendo permissões diferentes em A e em B, a checagem de permissão em B, feita logo depois de aquecer o cache em A, devolve o resultado de B. (3) Um aviso com intervalo já disparado em A não impede o mesmo aviso de disparar em B dentro do intervalo.
- RF-33 [Ubiquitous]: O limitador de requisições da API `integrations/*` deve contar por empresa, mantendo o limite de 300 requisições por minuto por IP (verified at `app/Providers/AppServiceProvider.php:114`).
  - AC: Depois de o IP X esgotar o limite no subdomínio de A (resposta 429), a próxima requisição do mesmo IP no subdomínio de B não responde 429.

#### Tempo real (item 10)

- RF-34 [Ubiquitous]: O canal privado único `atendimento` (verified at `routes/channels.php:6`) deve dar lugar a um canal privado por empresa; os cinco eventos `ConversationChanged`, `StagesChanged`, `MessageReceived`, `ConversationHandedOff` e `ConversationClosedByAi` (verified at `app/Events/`) saem somente no canal da empresa em que aconteceram.
  - AC: Para cada um dos cinco eventos, disparado dentro de A, o canal de transmissão é o de A e é diferente do canal de B; nenhum evento sai num canal sem empresa.
- RF-35 [Event-Driven]: Quando um usuário pede autorização para um canal de empresa, o sistema deve autorizar somente se o usuário for daquela empresa.
  - AC: Usuário de A autenticado no subdomínio de A é autorizado no canal de A e recusado (403) no canal de B; a sessão de A apresentada no subdomínio de B não é autorizada em nenhum canal.
- RF-36 [Ubiquitous]: As duas telas que escutam, `resources/views/filament/pages/atendimento.blade.php` (verified at linha 48) e `resources/views/livewire/realtime-alerts.blade.php` (verified at linha 37), devem escutar o canal da própria empresa.
  - AC: O HTML das duas telas renderizado no subdomínio de A traz o nome do canal de A e no de B o de B; nenhuma das duas traz o canal sem empresa.
- RF-37 [Ubiquitous]: Continuam valendo: um evento por conversa por transação, enviado depois do commit; e falha do Reverb nunca quebra a operação.
  - AC: Os testes existentes dessas duas garantias passam dentro de uma empresa sem mudança no que afirmam.

#### Configurações da empresa (item 11)

- RF-38 [Ubiquitous]: Cada empresa deve ter, no banco dela, um lugar para as próprias configurações, com os segredos cifrados em repouso.
  - AC: O valor bruto gravado no banco para o segredo da API é diferente do texto do segredo e só é legível pela aplicação com a chave dela; uma configuração gravada em A não existe em B.
- RF-39 [Ubiquitous]: O segredo da API `integrations/*` deve ser uma configuração da empresa, conferido por empresa, e não deve mais ser lido do `.env`.
  - AC: A requisição com o segredo de A no subdomínio de A passa; o valor de qualquer variável de ambiente não altera esse resultado.
- RF-40 [Unwanted]: Se a empresa não tiver segredo da API, então as rotas `/api/integrations/*` daquela empresa devem responder 404, como hoje (verified at `app/Http/Middleware/EnsureIntegrationSecret.php:23`).
  - AC: Com o segredo de A removido e o de B presente, as seis rotas respondem 404 em A e continuam respondendo em B.
- RF-41 [Ubiquitous]: O fuso de exibição deve ser uma configuração da empresa, com padrão `America/Sao_Paulo`; `App\Support\LocalTime` (verified at `app/Support/LocalTime.php:16`), o fuso do Filament (verified at `app/Providers/AppServiceProvider.php:112`) e o fuso da IA (verified at `app/Console/Commands/CloseSilentAiConversations.php:21` e `app/Http/Resources/Integrations/ConversationStateResource.php:69`) leem o fuso da empresa.
  - AC: Com A em `America/Sao_Paulo` e B em `America/Manaus`, o mesmo instante UTC é mostrado com horas diferentes no painel de A e no de B; o campo `now` do estado da conversa na API traz o deslocamento do fuso de cada empresa; uma empresa sem fuso gravado usa `America/Sao_Paulo`.
- RF-42 [Ubiquitous]: `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE` não devem mais ser lidos pelo código da aplicação; todas as outras chaves (`WHATSAPP_TOKEN`, as chaves de IA, `N8N_AI_NAME`, `AI_*`, `N8N_SIMULATION_WEBHOOK_URL`) continuam no `.env`, iguais para todas as empresas.
  - AC: Uma busca por `N8N_INTEGRATION_SECRET` e por `APP_DISPLAY_TIMEZONE` em `app/`, `config/`, `routes/`, `bootstrap/`, `database/`, `phpunit.xml` e `.env.example` devolve zero ocorrências; nenhuma tela de configurações é criada.

#### API `integrations/*` por empresa (item 12)

- RF-43 [Event-Driven]: Quando uma das seis rotas `/api/integrations/*` é chamada no subdomínio de uma empresa com o segredo daquela empresa no cabeçalho `X-Integration-Secret` (verified at `app/Http/Middleware/EnsureIntegrationSecret.php:26`), o sistema deve atender a chamada dentro daquela empresa.
  - AC: `POST /api/integrations/whatsapp/inbound` no subdomínio de A com o segredo de A cria contato, conversa e mensagem só no banco de A.
- RF-44 [Unwanted]: Se o segredo de uma empresa for usado no subdomínio de outra, então o sistema deve recusar com 401, como já recusa segredo errado hoje (verified at `app/Http/Middleware/EnsureIntegrationSecret.php:25-29`).
  - AC: O segredo de A no subdomínio de B responde 401 em cada uma das seis rotas e não grava nada em nenhum banco.
- RF-45 [Unwanted]: Se o id de conversa pedido não existir na empresa do subdomínio, então o sistema deve responder 404 com o corpo de hoje (`{"message":"Recurso não encontrado"}`, verified at `bootstrap/app.php:36-38`), mesmo que o id exista em outra empresa.
  - AC: Um id de conversa que existe só em A, chamado no subdomínio de B com o segredo de B, responde 404 nas quatro rotas de conversa; um id que existe nas duas devolve, em B, só os dados da conversa de B.
- RF-46 [Ubiquitous]: O formato das requisições e das respostas da API `integrations/*` não muda.
  - AC: Os testes existentes em `tests/Feature/Api/Integrations/` passam dentro de uma empresa sem mudança nas afirmações sobre corpo e código de resposta.

#### Chamada do sistema ao n8n (item 13)

- RF-47 [Ubiquitous]: A chamada do sistema ao n8n (`N8nClient::triggerReply` e `N8nClient::triggerSimulation`, verified at `app/Services/N8n/HttpN8nClient.php:21-29`) deve mandar no cabeçalho um segredo da plataforma, um só para todas as empresas, lido do `.env` por uma chave com nome próprio, diferente de `N8N_INTEGRATION_SECRET`; o segredo da API de uma empresa nunca é enviado ao n8n.
  - AC: Com segredo da plataforma `P` e segredos de empresa `A1` e `B1`, a chamada feita dentro de A e a feita dentro de B levam `P` no cabeçalho, e nem `A1` nem `B1` aparecem na requisição.
- RF-48 [Ubiquitous]: O corpo da chamada ao n8n deve levar o endereço da empresa (a base da URL do subdomínio, com esquema e host), além de `conversation_id` e `message_id`.
  - AC: A chamada feita dentro de A leva a base da URL do subdomínio de A, e a feita dentro de B a de B; `conversation_id` e `message_id` continuam presentes com os mesmos tipos.
- RF-49 [Ubiquitous]: `docs/api-n8n.md`, `docs/ia/workflow.md` e `docs/ia/workflow.json` devem ser atualizados para esse contrato (dois segredos distintos, endereço da empresa no corpo, API chamada no subdomínio da empresa); o teste que exige o prompt de `docs/ia/prompt.md` idêntico ao nó do `workflow.json` (verified at `tests/Feature/Docs/AiWorkflowJsonTest.php:86`) continua valendo.
  - AC: Os três documentos descrevem o cabeçalho com o segredo da plataforma, o campo do endereço da empresa e o uso desse endereço como base das chamadas à API; nenhum deles afirma que o segredo enviado ao n8n é o mesmo da API; `AiWorkflowJsonTest` passa.
  - No fluxo documentado, a base das chamadas à API é o endereço recebido no corpo quando a execução veio do sistema (Simulador, "Fazer a IA responder") e `Configuração.app_url` quando veio do webhook da Meta; a chamada a `whatsapp/inbound` usa sempre `Configuração.app_url`. O `app_url` passa a ser documentado como o subdomínio da única empresa com WhatsApp até a fase 2.
    - AC: No `workflow.json`, o nó que chama `/api/integrations/whatsapp/inbound` monta a URL só com `Configuração.app_url`; os demais nós que chamam `/api/integrations/*` montam a URL com o endereço do corpo quando ele existe e com `Configuração.app_url` quando não existe; `docs/ia/workflow.md` descreve essa regra e o significado do `app_url`.
  - `docs/ia/workflow.md` registra a limitação do fuso: o fluxo continua em `America/Sao_Paulo` até a fase 3 (o fuso do `workflow.json` não muda nesta fase).
    - AC: `docs/ia/workflow.md` contém a limitação; o `workflow.json` continua com `America/Sao_Paulo` nos mesmos lugares de hoje.
- RF-50 [Unwanted]: Nada deve ser publicado, lido ou alterado no n8n por esta fase.
  - AC: Nenhuma tarefa do plano executa `ai:publish-workflow` nem chama a API do n8n; a publicação do fluxo consta como passo entregue ao dono.
- RF-51 [State-Driven]: Enquanto o fluxo do n8n guardar o segredo de API de uma única empresa (até a fase 3), o Simulador e "Fazer a IA responder" funcionam para essa empresa; para as outras, a chamada do fluxo é recusada pela API (RF-44) e a tela mostra o aviso que já mostra hoje quando a IA não responde (`A IA não respondeu desta vez`, verified at `resources/views/livewire/simulator/simulation-thread.blade.php:54`).
  - AC: Nenhuma mensagem, tela ou estado novo é criado para esse caso; os testes existentes do Simulador e de `RequestAiReply` passam dentro de uma empresa sem mudança no que afirmam sobre a tela.
- RF-66 [Unwanted]: Se o segredo da plataforma estiver vazio, então a chamada ao n8n deve ser tratada como não configurada, do mesmo jeito que a URL vazia é tratada hoje (verified at `app/Providers/AppServiceProvider.php:70-74`): o Simulador e o botão "Fazer a IA responder" ficam desligados e nenhuma requisição sai para o n8n.
  - AC: Com `N8N_SIMULATION_WEBHOOK_URL` preenchida e o segredo da plataforma vazio, `N8nClient::isConfigured()` devolve falso, nenhuma requisição HTTP é enviada e as telas se comportam como hoje com a URL vazia; com os dois preenchidos, a chamada sai (RF-47).

#### Comando para mudar as configurações de uma empresa (item 14)

- RF-52 [Event-Driven]: Quando o comando de configurações pede um segredo novo da API para uma empresa, o sistema deve gerar o segredo, gravá-lo cifrado, mostrá-lo uma única vez no terminal e invalidar o antigo na hora.
  - AC: Logo depois do comando, a requisição com o segredo antigo responde 401 e com o novo passa; o segredo novo aparece só na saída desse comando.
- RF-53 [Event-Driven]: Quando o comando de configurações recebe um fuso de exibição válido para uma empresa, o sistema deve gravá-lo como o fuso daquela empresa.
  - AC: Depois de mudar A para `America/Manaus`, `LocalTime` dentro de A usa `America/Manaus` e dentro de B continua com o fuso de B.
- RF-54 [Unwanted]: Se o fuso informado não existir, ou se a empresa informada não existir, então o comando deve recusar, sem mudar nada, com código de saída diferente de 0.
  - AC: Com `Marte/Olympus` o fuso da empresa fica como estava e o comando termina com código diferente de 0; com um subdomínio inexistente o comando termina com código diferente de 0 e nenhuma configuração muda.

#### Endereço da empresa em links gerados (decisão do dono na revisão da SPEC)

- RF-67 [Ubiquitous]: Toda URL gerada dentro de uma empresa, seja em requisição, job, comando da agenda ou e-mail, deve apontar para o host da empresa: o esquema e a porta vêm de `APP_URL`, e o host é o subdomínio da empresa mais o domínio do produto (chave de configuração própria, RF-08). Vale para o link "abrir no Chat" do e-mail e do log de `ai:watch-replies` (verified at `app/Console/Commands/WatchAiReplies.php:42` e `resources/views/mail/ai-reply-failed.blade.php:10`) e para o endereço da empresa mandado ao n8n (RF-48) quando a chamada parte de job ou comando.
  - AC: Com A e B tendo, cada uma, uma conversa que `ai:watch-replies` marca, numa rodada da agenda o link do e-mail de A começa pela base da URL do subdomínio de A e o de B pela de B; nenhum dos dois aponta para o domínio central. Com `APP_URL` em `http` e porta 8000, os links gerados fora de requisição trazem `http` e a porta 8000. O endereço mandado ao n8n numa chamada feita fora de requisição dentro de A é a base da URL de A.

#### Desenvolvimento local e CI (item 15)

- RF-55 [State-Driven]: Enquanto a aplicação rodar no Sail, as empresas devem responder em `subdominio.localhost` e o domínio central em `localhost`.
  - AC: Com a configuração local, o host da empresa de exemplo é `<subdominio>.localhost` e `localhost` é tratado como domínio central (RF-11).
- RF-56 [State-Driven]: Enquanto `APP_ENV=local`, o `DemoSeeder` deve criar uma empresa de exemplo com o conteúdo de hoje (`admin@example.com` como Super Admin, verified at `database/seeders/DemoSeeder.php:47`, atendentes, contatos e conversas inventados) e uma segunda empresa de exemplo, menor, que também tem `admin@example.com` com a senha `password` como Super Admin (para a separação de sessão do RF-16 poder ser vista a olho); os subdomínios de exemplo são nomes neutros e inventados, à escolha de quem constrói; fora de `local` não cria nada.
  - AC: Depois do seeder em `local` existem exatamente 2 empresas de exemplo; a primeira tem os usuários e as conversas que o `DemoSeeder` cria hoje; a segunda tem `admin@example.com` como Super Admin, menos conversas que a primeira e nenhum registro da primeira; em outro ambiente o seeder não cria empresa. Todos os dados são inventados.
- RF-68 [Unwanted]: Se o banco de uma das empresas de exemplo já existir quando o `DemoSeeder` roda, então o seeder deve parar com uma mensagem clara, que diz o nome do banco e o que o dono deve fazer, sem apagar nem alterar nada.
  - AC: Com um banco pré-existente com o nome do banco de uma empresa de exemplo, o seeder termina com erro, a mensagem contém o nome do banco, o banco continua existindo com o conteúdo intacto e o código do seeder não contém `DROP DATABASE`.
- RF-57 [Ubiquitous]: `composer setup`, `.github/workflows/tests.yml`, `.env.example` e `phpunit.xml` devem ser ajustados para o banco central, os bancos de empresa e o Redis. No `.env.example`, a linha `DB_CONNECTION=sqlite` muda para PostgreSQL: o banco central é PostgreSQL.
  - AC: Num checkout limpo, o workflow do GitHub, com um serviço Redis, conclui `composer setup` e `composer ci:check` com sucesso; `.env.example` traz `DB_CONNECTION=pgsql`, a chave do domínio do produto, a chave do segredo da plataforma sem valor e o cache apontado para o Redis; `phpunit.xml` não traz mais `CACHE_STORE=array` (RF-69).
- RF-58 [Ubiquitous]: O plano deve entregar ao dono, por escrito, o comando para recriar o ambiente local depois da fase, já com os `DROP DATABASE` dos bancos das duas empresas de exemplo, para ele rodar; quem executa não o roda.
  - AC: O comando consta na entrega final, com os `DROP DATABASE` das duas empresas de exemplo pelos nomes exatos; nenhuma tarefa executa `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe` nem `DROP` fora do ambiente de teste.

#### Testes (item 16)

- RF-59 [Ubiquitous]: A suíte de hoje (196 arquivos de teste em `tests/`, contagem verificada em 2026-12-19) deve continuar provando o mesmo comportamento, rodando dentro de uma empresa; nenhum teste é apagado só para a suíte passar.
  - AC: Todo teste removido ou com afirmação enfraquecida aparece listado na entrega com o comportamento que deixou de existir (por exemplo, o canal único `atendimento`); a lista não contém nenhum teste cujo comportamento continua valendo.
- RF-60 [Ubiquitous]: Devem existir testes novos, cada um com duas empresas, provando que uma não enxerga a outra em cada um destes pontos: (1) consulta de contato; (2) consulta de conversa; (3) consulta de mensagem; (4) consulta de usuário; (5) consulta de papel; (6) arquivo no disco `s3`; (7) job em fila; (8) comando da agenda; (9) cache, inclusive o de permissões; (10) canal de tempo real, evento e autorização; (11) API `integrations/*`, segredo e id de conversa.
  - AC: Para cada um dos 11 pontos existe pelo menos 1 teste verde que cria dado em A e afirma a ausência dele em B (e, onde se aplica, no banco central).
- RF-61 [Ubiquitous]: Os bancos de empresa criados pelos testes devem usar um prefixo de nome exclusivo do ambiente de teste, diferente do prefixo de desenvolvimento e de produção, e os testes devem apagar os bancos que criaram. A limpeza só apaga bancos com esse prefixo e só roda depois de conferir que `APP_ENV` é `testing` e que o banco central conectado é o `testing`; sobras de uma rodada interrompida, com esse prefixo, podem ser apagadas no início da rodada seguinte. Nenhum outro banco é apagado por código de teste.
  - AC: Depois de uma rodada completa da suíte, a lista de bancos do PostgreSQL não tem nenhum banco com o prefixo de teste; um banco com o prefixo de desenvolvimento existente antes da rodada continua existindo depois dela; o código de limpeza recusa rodar quando `APP_ENV` não é `testing` e quando o banco central conectado não é o `testing`, e nos dois casos não apaga nada; um banco com o prefixo de teste deixado por uma rodada anterior não impede a rodada seguinte.
- RF-69 [Ubiquitous]: A suíte inteira deve rodar com o cache no Redis (`phpunit.xml` deixa de usar `CACHE_STORE=array`, verified at `phpunit.xml:25`), num banco ou prefixo do Redis exclusivo de teste; os testes nunca rodam `FLUSHALL`, nem `FLUSHDB` fora do banco exclusivo de teste.
  - AC: Durante a suíte, o armazenamento de cache em uso é o Redis; uma chave gravada no banco ou prefixo de desenvolvimento do Redis antes da rodada continua lá depois dela; uma busca por `flushall` em `tests/` devolve zero ocorrências, e toda limpeza de cache dos testes atinge só o banco ou prefixo de teste.

#### O que não muda

- RF-62 [Ubiquitous]: As regras de negócio continuam nas Actions e nenhuma Action ganha parâmetro de empresa; nenhuma página ou Resource novo entra no painel da empresa.
  - AC: Nenhuma assinatura de `handle()` em `app/Actions/` recebe empresa; a lista de páginas e Resources do painel é a mesma de antes da fase.
- RF-63 [Ubiquitous]: Super Admin continua sendo um papel dentro da empresa, com o `Gate::before` de hoje; não existe usuário de plataforma.
  - AC: O Super Admin de A não tem nenhum acesso a B (RF-14, RF-16); não existe tabela de usuários no banco central (RF-01).

#### Documentação do repositório (item 17)

- RF-64 [Event-Driven]: Quando a última tarefa da fase for executada, `CLAUDE.md`, `AGENTS.md` e `docs/agents/` devem ser atualizados à mão no que deixou de ser verdade: "uma empresa só", canal único `atendimento`, cache, chaves do `.env`, seeder e os comandos novos.
  - AC: Nenhum dos três traz mais as afirmações "para uma empresa só", "canal privado único `atendimento`", cache em banco de dados como padrão, `N8N_INTEGRATION_SECRET` ou `APP_DISPLAY_TIMEZONE` como chaves em uso; os comandos do CT-05 e do CT-06 e as duas empresas do seeder estão descritos.
- RF-65 [Unwanted]: As quatro regras absolutas do dono no `CLAUDE.md` (banco, produção, git, n8n) não devem ser alteradas; só a frase sobre o banco de teste ganha a menção aos bancos de empresa criados pelos testes.
  - AC: O diff da seção "Regras absolutas" do `CLAUDE.md` mostra mudança somente na frase sobre o banco de teste.

### UI Requirements

- UI-01 [Event-Driven]: Quando alguém abre `/` no domínio central, o sistema deve mostrar uma página simples com o nome do produto vindo de `config('app.name')`, sem link para painel, login ou cadastro.
  - AC: A resposta 200 contém o valor de `config('app.name')`; o nome do produto não está escrito à mão na view nem no teste; a página não tem formulário.
- UI-02 [Ubiquitous]: Nenhuma tela nova entra no painel da empresa e nenhuma tela existente muda de conteúdo, de layout ou de comportamento para a equipe.
  - AC: Os testes de tela existentes (`tests/Feature/Filament/`, `tests/Feature/Livewire/`, `tests/Feature/View/`) passam dentro de uma empresa sem mudança nas afirmações sobre o que é mostrado; `npm run build` conclui.
- UI-03 [Ubiquitous]: Os textos visíveis criados nesta fase ficam em português e chamam a unidade isolada de "empresa" (RF-07).
  - AC: A página do UI-01 e as saídas dos comandos estão em português e não contêm "tenant".

### Contracts

- CT-01 (endereços): empresa em `https://{subdominio}.{dominio-do-produto}`; domínio central em `https://{dominio-do-produto}`; no Sail, `{subdominio}.localhost` e `localhost`. `{subdominio}` segue RF-05 e RF-06. Respostas por host: empresa pronta → rotas de empresa; domínio central → `GET /` 200, `/admin` 404, rotas de empresa 404; subdomínio desconhecido ou de empresa não pronta → 404 em qualquer caminho. A rota de saúde `/up` (verified at `bootstrap/app.php:19`) continua respondendo no domínio central.
- CT-02 (API `integrations/*`, entrada): no host da empresa, as seis rotas de hoje, sem mudança de caminho, corpo ou resposta (verified at `routes/api.php:11-16`):
  - `POST /api/integrations/whatsapp/inbound`
  - `POST /api/integrations/ai-fallback`
  - `GET /api/integrations/conversations/{conversation}`
  - `POST /api/integrations/conversations/{conversation}/ai-messages`
  - `POST /api/integrations/conversations/{conversation}/handoff`
  - `POST /api/integrations/conversations/{conversation}/close`
  - Cabeçalho `X-Integration-Secret` com o segredo **da empresa do host**. Códigos: empresa sem segredo → 404; segredo ausente, errado ou de outra empresa → 401; conversa inexistente na empresa → 404 `{"message":"Recurso não encontrado"}`; Action recusada → 409; acima de 300 requisições por minuto por IP naquela empresa → 429.
- CT-03 (chamada ao n8n, saída): `POST` para o endereço de `N8N_SIMULATION_WEBHOOK_URL` (verified at `config/services.php:70`), JSON, com um cabeçalho que leva o **segredo da plataforma** e o corpo `conversation_id` (inteiro), `message_id` (inteiro) e um campo com o endereço da empresa (base da URL do subdomínio, por exemplo `https://acme.exemplo.test`). O nome da chave do `.env` do segredo da plataforma, o nome do cabeçalho e o nome do campo do endereço são escolha de quem constrói e ficam registrados em `docs/api-n8n.md`, `docs/ia/workflow.md` e `docs/ia/workflow.json`. Tempo limite: `N8N_SIMULATION_TIMEOUT`, como hoje. Com a URL ou o segredo da plataforma vazio, a chamada é "não configurada" e nada é enviado (RF-66). O endereço da empresa segue o RF-67 (esquema e porta de `APP_URL`), inclusive fora de requisição. No fluxo documentado, esse endereço é a base das chamadas à API quando a execução veio do sistema; a execução vinda do webhook da Meta e a chamada a `whatsapp/inbound` usam `Configuração.app_url` (RF-49).
- CT-04 (tempo real): um canal privado por empresa, cujo nome identifica a empresa de forma única (formato à escolha de quem constrói); nomes de evento inalterados: `conversation.changed`, `stages.changed`, `message.received`, `conversation.handed-off`, `conversation.closed-by-ai` (verified at `app/Events/*.php`, métodos `broadcastAs`). A autorização é pedida no host da empresa e responde 403 para canal de outra empresa. O canal `atendimento` sem empresa deixa de existir.
- CT-05 (comando de criar empresa): comando artisan, nome à escolha de quem constrói. Entradas: nome da empresa, subdomínio, nome da primeira pessoa, e-mail da primeira pessoa. Saída no sucesso (código 0): endereço da empresa, e-mail da primeira pessoa, senha gerada e segredo da API, os dois últimos mostrados só ali. Saída na recusa ou na falha (código diferente de 0): o campo recusado, ou o passo que falhou e o estado final da empresa ("desfeita" ou "não pronta"), ou o nome do banco pré-existente que impediu a criação (RF-20, RF-21). Rodado de novo com o subdomínio de uma empresa não pronta, limpa o que sobrou e cria do zero.
- CT-06 (comando de configurações da empresa): comando artisan, nome à escolha de quem constrói. Entradas: a empresa (pelo subdomínio) e uma ou as duas operações: gerar segredo novo da API; definir o fuso de exibição (identificador IANA válido). Saída: o segredo novo, mostrado só ali, e a confirmação do fuso; recusa com código diferente de 0 para fuso ou empresa inexistente (RF-52 a RF-54).
- CT-07 (configuração e ambiente): deixam de existir `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE`; entram uma chave para o domínio do produto e uma chave para o segredo da plataforma enviado ao n8n (nomes à escolha de quem constrói, presentes no `.env.example` sem valor secreto); o cache padrão passa a ser o Redis, também na suíte (RF-69); `DB_CONNECTION` do `.env.example` passa a PostgreSQL; `APP_URL` continua existindo e dá o esquema e a porta dos endereços de empresa (RF-67); os bancos de empresa do ambiente de teste têm prefixo de nome próprio (RF-61); as demais chaves continuam como estão.
- CT-08 (migrations): `migrate` aplica só as migrations centrais; `tenants:migrate` aplica as de empresa em todos os bancos de empresa e segue adiante quando uma falha (RF-03, RF-04).

### Non-Functional Requirements

- RNF-01 (portões): a suíte de testes passa inteira (0 falhas); `vendor/bin/phpstan analyse --no-progress` no nível 7 termina com 0 erros, sem `ignoreErrors` e sem baseline em `phpstan.neon`; `vendor/bin/pint --dirty --format agent` não aponta nenhum arquivo; `npm run build` conclui com código 0.
- RNF-02 (isolamento): 0 leituras cruzadas entre empresas nos 11 pontos do RF-60; cada ponto tem pelo menos 1 teste com duas empresas.
- RNF-03 (segredos): o segredo da API de cada empresa fica cifrado em repouso; a senha da primeira pessoa fica só como hash; os dois são mostrados exatamente 1 vez, no terminal; 0 ocorrências deles em log. Nenhum segredo real entra no repositório; o `.env.example` traz as chaves de integração sem valor.
- RNF-04 (duração da suíte): o arranjo dos testes de duas empresas (o PostgreSQL recusa `CREATE DATABASE` dentro de transação, e a suíte de hoje roda em `RefreshDatabase`) é escolha de quem constrói, com dois limites: os bancos de empresa de teste são criados uma vez por rodada, nunca por teste; e `vendor/bin/sail test --compact` leva no máximo 2 vezes a linha de base, medida na primeira tarefa do plano, na mesma máquina, antes de qualquer mudança (em 2026-12-19, cerca de 5 min 30 s com 2.239 testes, o que dá um teto de cerca de 11 min). Passar do teto reprova a fase.
  - AC: A linha de base medida está registrada na entrega da primeira tarefa; ao fim de cada fase do plano, a duração da suíte é menor ou igual a 2 vezes esse valor.
- RNF-05 (dados de exemplo): 0 dados reais no repositório; nomes, telefones, e-mails, endereços e links de seeders, testes e documentos são inventados (e-mails em `example.com`).
- RNF-06 (regras do repositório para quem executa): valem as regras absolutas do `CLAUDE.md` (banco, produção, git, n8n). Em especial: nunca `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe` nem `DROP` fora do banco de teste; recriar o banco local é do dono; criar bancos novos de empresa no ambiente de teste é permitido, com o prefixo exclusivo de teste, e os testes limpam só esses (RF-61); o Redis local do dono não é esvaziado pelos testes (RF-69); nenhum commit na `main`; nenhum `merge` ou `push` sem autorização escrita do dono no turno; nenhum acesso a produção; nenhum workflow do n8n lido ou alterado.
- RNF-07 (operação): 1 processo de worker atende todas as empresas; a falha de 1 empresa em migrations ou na agenda não interrompe as outras (RF-04, RF-26).
- RNF-08 (compatibilidade): o pacote é `stancl/tenancy` 3.x sobre Laravel 13, Filament 5 e Livewire 4; nenhum código da branch `spike/tenancy` é levado por merge.

## FLEXIBLE (Implementation Suggestions)

- **Nome no código.** `Tenant` (como no ensaio) ou `Company`; domínios pelo model de domínio do pacote. Na tela e nos textos, sempre "empresa".
- **Pastas de migrations.** As centrais em `database/migrations/` e as de empresa em `database/migrations/tenant/` (a pasta já existe vazia e fora do git na máquina do dono). Mover os arquivos de hoje para a pasta de empresa preserva o esquema consolidado; o `ConsolidatedSchemaTest` (`tests/Feature/Database/ConsolidatedSchemaTest.php`) lê `database_path('migrations')` e precisa acompanhar. As tabelas `cache` e `cache_locks` deixam de ter uso com o Redis: decidir se a migration sai ou vai para a pasta de empresa.
- **Sessão.** `SESSION_DRIVER=database` com a tabela `sessions` no banco da empresa (ela já nasce na migration de usuários) dá o isolamento do RF-16 sem código extra; sessão no Redis exigiria prefixo por empresa. Manter `SESSION_DOMAIN` vazio garante o cookie só do host (RF-15).
- **Identificação.** O ensaio pôs um middleware persistente no painel (`AdminPanelProvider`, `isPersistent: true`) que inicia a empresa pelo domínio e deixa passar os domínios centrais; na fase real, as rotas de empresa (web, API, Livewire, autorização do tempo real) entram num grupo com `InitializeTenancyByDomain` e `PreventAccessFromCentralDomains`, e a prioridade desses middlewares fica acima das demais.
- **Bootstrappers.** O ensaio ligou banco, arquivos e fila. Falta ligar o de cache (exige armazenamento com etiquetas: Redis em desenvolvimento, produção e na suíte, conforme o RF-69) e conferir se `Cache::add` dos avisos, o limitador e os bloqueios de `withoutOverlapping` ficam por empresa.
- **Cache de permissões.** O ensaio trocou a chave do `PermissionRegistrar` por empresa ao iniciar e ao encerrar a empresa (`spatie.permission.cache.tenant.<id>`) e limpou a coleção em memória; repetir o desenho.
- **Fila.** Conexão `database` presa à conexão central (`queue.connections.database.connection`), como no ensaio. Despachar dentro de um bloco, e não de uma arrow function, para o job ir à fila ainda dentro da empresa (armadilha anotada no ensaio).
- **Agenda.** `tenants:run` do pacote ou um laço próprio que entra em cada empresa pronta, captura a exceção por empresa e escreve no log com o subdomínio. Para as 03:00 por fuso, um agendamento por empresa (ou por fuso distinto) em vez de um único `->timezone(...)`. Decidir se `withoutOverlapping` passa a valer por empresa.
- **Arquivos.** O bootstrapper de arquivos do pacote acrescenta um sufixo por empresa à raiz do disco; conferir que o resultado fica abaixo de `Str::slug(config('app.name'))` e que `tests/Feature/Config/S3DiskTest.php` continua valendo. Os temporários de upload do Livewire seguem o disco padrão.
- **Configurações da empresa.** Uma tabela chave-valor no banco da empresa com cast cifrado para os segredos, lida por um serviço pequeno em `app/Support/`; o middleware `integration.secret` e `LocalTime::timezone()` passam a consultá-lo. O fuso do Filament hoje é fixado no boot do `AppServiceProvider`: precisa ser definido quando a empresa é iniciada. `config('app.display_timezone')` e `config('services.ai.timezone')` podem sair de `config/`.
- **Limitador.** Incluir a empresa na chave do `RateLimiter::for('integrations', ...)`.
- **Tempo real.** Nome do canal com o identificador da empresa (por exemplo `atendimento.<id>`), entregue às duas views por um helper; a classe de autorização do canal compara a empresa do canal com a empresa em que o usuário foi autenticado. Os eventos são `ShouldBroadcastNow`, então o nome do canal é resolvido ainda dentro da empresa.
- **Chamada ao n8n.** Sugestões de nomes: chave `N8N_PLATFORM_SECRET`, cabeçalho próprio (por exemplo `X-Platform-Secret`) para não confundir com o `X-Integration-Secret` da API, campo `tenant_url` ou `base_url`. O caso "sem segredo da plataforma" é o RF-66; `UnconfiguredN8nClient` já existe para isso. No `workflow.json`, o nó "Webhook Simulação" passa a usar uma credencial nova e os nós HTTP passam a montar a URL com o endereço recebido ou, na falta dele, com `Configuração.app_url` (regra do RF-49); criar as credenciais no n8n é do dono.
- **Endereço da empresa (RF-67).** Um helper único que monta a base da URL da empresa (esquema e porta de `APP_URL`, host do domínio da empresa) e que também força a raiz do gerador de URL quando a empresa é iniciada fora de uma requisição (worker e agenda).
- **Comando de criar empresa.** Desligar a criação automática do banco por evento do pacote e orquestrar os passos no comando ajuda a saber qual passo falhou. Desfazer inclui `DROP DATABASE` do banco recém-criado, feito pelo código da aplicação; quem executa a fase só exercita isso nos testes.
- **Testes.** O ensaio rodou fora de `tests/Feature` por causa do `RefreshDatabase`. Caminhos possíveis: a suíte de hoje dentro de uma empresa de teste criada uma vez por rodada, com transação na conexão da empresa; os testes de duas empresas num grupo à parte, com bancos criados uma vez por rodada e limpos ao final. Helpers de `tests/Pest.php` (`loginAs`, `integrationHeaders`) passam a assumir a empresa de teste. Para o RF-69, um número de banco do Redis ou um prefixo de cache só de teste, definido no `phpunit.xml`.
- **Nota para o planejador (ordem das fases do `ralph.sh`).** Mover as migrations para a pasta de empresa quebra a suíte inteira de uma vez, e a suíte é o portão entre as fases. A adaptação do `tests/Pest.php` (suíte dentro de uma empresa de teste) fica na mesma fase dessa mudança.
- **CI.** Serviço `redis` no workflow e permissão de `CREATE DATABASE` para o usuário de teste; `composer setup` roda `migrate` (central) e não precisa criar empresa.
- **Seeder.** Subdomínios de exemplo curtos e inventados (por exemplo `exemplo` e `exemplo2`); o `DemoSeederTest` acompanha.
- **`AGENTS.md` e `docs/agents/`** trazem o aviso de que são gerados pelo `/ai-context`; nesta fase a atualização é à mão, e uma rodada futura do `/ai-context` os regenera.

## Acceptance Criteria Summary

| ID | Criterion | Testable? |
|----|-----------|-----------|
| RF-01 | Banco central novo só tem empresas, domínios, `jobs`, `job_batches`, `failed_jobs` e o controle de migrations | Sim |
| RF-02 | Um banco por empresa; registro de A não existe em B nem no central | Sim |
| RF-03 | `migrate` só central; `tenants:migrate` aplica em todas as empresas | Sim |
| RF-04 | Falha de migration numa empresa não impede as outras | Sim |
| RF-05 | Subdomínio único, `a-z0-9-`, 3 a 40, sem hífen nas pontas | Sim |
| RF-06 | Seis subdomínios reservados recusados | Sim |
| RF-07 | Textos dizem "empresa" | Sim |
| RF-08 | Domínio do produto só em configuração | Sim |
| RF-09 | Painel, login, arquivos, Livewire, tempo real e API respondem dentro da empresa do host | Sim |
| RF-10 | `/` no subdomínio redireciona para `/admin`; visitante vai ao login da empresa | Sim |
| RF-11 | Domínio central: `/` 200, `/admin` 404 | Sim |
| RF-12 | Rotas de empresa no domínio central respondem 404 | Sim |
| RF-13 | Subdomínio desconhecido ou de empresa não pronta responde 404 | Sim |
| RF-14 | Usuário só entra pelo subdomínio da própria empresa | Sim |
| RF-15 | Cookie de sessão só do host | Sim |
| RF-16 | Sessão de A não abre o painel de B, mesmo com id ou e-mail iguais | Sim |
| RF-17 | Comando cria banco, esquema, modelo padrão, configurações e Super Admin | Sim |
| RF-18 | Senha e segredo gerados e mostrados uma vez | Sim |
| RF-19 | Primeira pessoa abre quadro, Chat e Marketing → Público com 200 | Sim |
| RF-20 | Recusa subdomínio inválido, reservado ou usado e e-mail inválido, sem criar nada | Sim |
| RF-21 | Falha num passo é desfeita; "não pronta" só se o desfazer falhar; nova execução limpa e recria; banco pré-existente nunca é apagado | Sim |
| RF-22 | Um worker, tabelas de fila no central | Sim |
| RF-23 | Job roda na empresa que o despachou | Sim |
| RF-24 | Jobs seguidos de empresas diferentes não se contaminam | Sim |
| RF-25 | Quatro comandos da agenda rodam por empresa | Sim |
| RF-26 | Falha numa empresa não impede as outras e vai ao log com a empresa | Sim |
| RF-27 | `contacts:harvest-emails` às 03:00 do fuso de cada empresa | Sim |
| RF-28 | Raiz do `s3` por empresa, abaixo da raiz do produto | Sim |
| RF-29 | Caminho forjado não lê, lista nem apaga arquivo de outra empresa | Sim |
| RF-30 | Temporários de upload separados | Sim |
| RF-31 | Cache padrão no Redis | Sim |
| RF-32 | Chaves de cache, permissões e avisos isolados | Sim |
| RF-33 | Limitador da API por empresa, 300/min por IP | Sim |
| RF-34 | Cinco eventos saem só no canal da empresa | Sim |
| RF-35 | Autorização do canal confere a empresa (403 para outra) | Sim |
| RF-36 | As duas telas escutam o canal da própria empresa | Sim |
| RF-37 | Um evento por conversa por transação, depois do commit; Reverb não quebra | Sim |
| RF-38 | Configurações no banco da empresa, segredos cifrados | Sim |
| RF-39 | Segredo da API por empresa, fora do `.env` | Sim |
| RF-40 | Sem segredo, as rotas da empresa respondem 404 | Sim |
| RF-41 | Fuso por empresa em `LocalTime`, Filament e IA; padrão `America/Sao_Paulo` | Sim |
| RF-42 | `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE` com zero ocorrências | Sim |
| RF-43 | API atende dentro da empresa do host | Sim |
| RF-44 | Segredo de A em B responde 401 | Sim |
| RF-45 | Id de conversa de outra empresa responde 404 | Sim |
| RF-46 | Formato da API inalterado | Sim |
| RF-47 | Chamada ao n8n usa o segredo da plataforma | Sim |
| RF-48 | Corpo leva o endereço da empresa | Sim |
| RF-49 | Três documentos atualizados; teste do prompt verde | Sim |
| RF-50 | Nada publicado no n8n | Sim (revisão do plano e do diff) |
| RF-51 | Sem tela nem mensagem nova para a empresa fora do n8n | Sim |
| RF-52 | Segredo novo mostrado uma vez; antigo inválido na hora | Sim |
| RF-53 | Fuso da empresa alterado pelo comando | Sim |
| RF-54 | Fuso ou empresa inexistente recusados | Sim |
| RF-55 | `subdominio.localhost` no Sail | Sim |
| RF-56 | `DemoSeeder` cria duas empresas só em `local` | Sim |
| RF-57 | `composer setup`, CI e `.env.example` ajustados | Sim |
| RF-58 | Comando de recriar o banco local entregue ao dono, não executado | Sim (revisão da entrega) |
| RF-59 | Suíte de hoje dentro de uma empresa; nenhum teste apagado só para passar | Sim (lista de testes removidos) |
| RF-60 | Testes com duas empresas nos 11 pontos | Sim |
| RF-61 | Testes limpam os bancos que criaram, só em teste | Sim |
| RF-62 | Nenhuma Action com parâmetro de empresa; nenhuma página nova | Sim |
| RF-63 | Super Admin é papel da empresa; sem usuário de plataforma | Sim |
| RF-64 | `CLAUDE.md`, `AGENTS.md` e `docs/agents/` atualizados | Sim (revisão do diff) |
| RF-65 | Regras absolutas intactas, salvo a frase do banco de teste | Sim (revisão do diff) |
| RF-66 | Sem segredo da plataforma, a chamada ao n8n é "não configurada" | Sim |
| RF-67 | URL gerada dentro de uma empresa aponta para o host dela, também em job, comando e e-mail | Sim |
| RF-68 | `DemoSeeder` recusa e avisa quando o banco de exemplo já existe, sem apagar nada | Sim |
| RF-69 | Suíte inteira com cache no Redis, em banco ou prefixo só de teste, sem esvaziar fora dele | Sim |
| UI-01 | Página central com o nome do produto | Sim |
| UI-02 | Nenhuma tela nova nem mudança visível; `npm run build` conclui | Sim |
| UI-03 | Textos novos em português, com "empresa" | Sim |
| RNF-01 | Suíte, PHPStan nível 7, Pint e build verdes | Sim |
| RNF-02 | Zero leitura cruzada nos 11 pontos | Sim |
| RNF-03 | Segredos cifrados, mostrados uma vez, fora do log | Sim |
| RNF-04 | Suíte em até 2 vezes a linha de base; bancos de teste criados uma vez por rodada | Sim |
| RNF-05 | Zero dado real | Sim (revisão do diff) |
| RNF-06 | Regras absolutas cumpridas por quem executa | Sim (revisão do histórico) |
| RNF-07 | Um worker; falha de uma empresa não para as outras | Sim |
| RNF-08 | `stancl/tenancy` 3.x; nada vindo por merge do ensaio | Sim |

## Distribution by Repo (if multi-repo)

| Repo | RFs | Contracts |
|------|-----|-----------|
| lara-ia-br (único) | RF-01 a RF-69, UI-01 a UI-03 | CT-01 a CT-08 |

O fluxo do n8n não é um repositório desta fase: o contrato novo fica descrito em `docs/api-n8n.md`, `docs/ia/workflow.md` e `docs/ia/workflow.json`, e publicar é do dono.
