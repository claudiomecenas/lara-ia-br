# Guia para o Claude Code

Sistema de atendimento ao cliente por WhatsApp que serve várias empresas na mesma instalação: cada empresa tem o seu banco PostgreSQL e o seu subdomínio, e nenhuma enxerga a outra. O núcleo é um Kanban de conversas com um Chat; a primeira etapa é atendida por uma IA de pré-atendimento, orquestrada no n8n, que qualifica o lead e entrega à equipe. O nome do produto vem de `config('app.name')` (padrão `Lara.IA`) e o nome visível da IA é o que cada empresa grava em Configurações → IA, lido por `AiSettings::name()` (padrão `IA`): nenhum dos dois é escrito à mão em código, view ou teste.

`AGENTS.md` e `docs/agents/` descrevem o código como ele está (comandos, camadas, modelo de dados, contratos, regras de domínio); são gerados pelo `/ai-context`. Este arquivo guarda as regras do dono e os padrões que não podem ser quebrados. Visão do domínio em `docs/dominio.md`; contrato da API em `docs/api-n8n.md`; envio pelo WhatsApp em `docs/envio-whatsapp.md`; notas e times em `docs/notas-e-times.md`; painel da plataforma e primeira empresa em `docs/plataforma.md`; prompt e fluxo da IA em `docs/ia/`.

## ⛔ Regras absolutas (precedência máxima, definidas pelo dono)

Estas regras não admitem exceção, justificativa técnica, "só para verificar" nem autorização implícita. Ao dispatchar subagentes, **repassar estas regras no prompt**: eles não leem este arquivo por conta própria.

### 1. Banco de dados

- **NUNCA rodar comando que apague, recrie ou altere dados em massa**, em nenhum ambiente, inclusive o banco local do Sail. Isso inclui, sem se limitar a: `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` via tinker, MCP ou SQL direto, e `docker compose down -v` ou qualquer remoção de volume (`sail-pgsql`, `sail-redis`).
- Recriar o banco local (`migrate:fresh --seed`) é **para o dono rodar**. Se for preciso, escrever o comando e entregá-lo a ele.
- **Permitido:** leitura (`SELECT`, tinker só leitura), `migrate` para frente quando a tarefa pede uma migration nova, e a suíte de testes. O Pest recria o esquema no banco `testing` do `phpunit.xml` e nos bancos de empresa que a própria suíte cria e apaga (prefixo `teste_empresa_`); esses são os **únicos** lugares onde o esquema é recriado.

### 2. Servidores de produção

- **NUNCA acessar servidor de produção.** Só o dono roda comandos lá. Comandos de deploy, caches e filas em produção são escritos e entregues, nunca executados.

### 3. Git

- **Todo commit vai na `dev` ou numa `feature/*` criada a partir da `dev`. JAMAIS commitar na `main`**: nem código, nem docs, nem spec. Antes de qualquer `git commit`, conferir `git branch --show-current`; se for `main`, trocar primeiro.
- **NUNCA `git merge` e NUNCA `git push` (de nenhuma branch, para nenhum remote) sem autorização explícita e por escrito do dono no turno atual.** Autorizações de turnos anteriores não se acumulam; pedir de novo a cada rodada. Ao terminar uma implementação, **parar no último commit local e perguntar**.
- **A `main` só muda após o dono aprovar o merge por escrito.** Fluxo: `feature/* → dev → main`, com mensagem `Merge branch 'dev' into main: ...`. Nunca `feature/*` direto na `main`.
- **NUNCA comandos destrutivos de git:** `reset --hard`, `checkout --`/`restore` em arquivo que não foi você quem alterou, `clean -fd`, `branch -D`, `stash drop`, `push --force`, `rebase` ou `commit --amend` de commit já enviado ao remote.
- Leitura é livre: `status`, `log`, `diff`, `branch -vv`, `fetch`.
- Commits em inglês no estilo `feat:`, `fix:`, `docs:`, `chore:`, terminando com o trailer `Co-Authored-By` do modelo em uso. O `gh` não está autenticado nesta máquina; PRs são abertos pelo link do GitHub, pelo dono.

### 4. n8n

- **Só um workflow pode ser lido ou alterado: o que tem o nome guardado em `N8N_WORKFLOW_NAME`.** Nunca listar, ler, editar nem ativar outro workflow do n8n. O comando `ai:publish-workflow` recusa sem essa variável e recusa quando o nome do workflow remoto é outro; essa trava não se contorna.
- `N8N_API_URL`, `N8N_API_KEY`, `N8N_WORKFLOW_ID` e `N8N_WORKFLOW_NAME` ficam só no `.env` local, nunca no repositório, nunca ecoados na saída.
- As credenciais que o workflow de `N8N_WORKFLOW_NAME` usa (provedores de IA, Meta, segredo da plataforma, segredo da integração) podem ser criadas ou trocadas pelo Claude Code pela API do n8n, **só quando o dono pede no turno atual** e sem ecoar nenhum valor na saída, em log ou em commit. Nenhuma outra credencial do n8n é listada, lida, alterada ou apagada. Execução sem supervisão (`ralph.sh`) nunca toca o n8n. Decisão do dono em 2026-12-20: o produto vai passar a criar no n8n, sozinho, o que a IA de cada empresa precisa.

## Empresas

A separação por empresa é feita pelo pacote `stancl/tenancy` 3.x, com um banco por empresa e identificação pelo subdomínio. No código a empresa é `App\Models\Tenant`; em tela, saída de comando e mensagem a palavra é sempre "empresa".

- **Dois bancos.** O banco central guarda só o que é da plataforma: `tenants`, `domains`, `whatsapp_number_owners` (de qual empresa é cada id de número da Meta), `platform_users` (as pessoas da plataforma), `ai_usages` (o uso da IA de cada empresa por mês), `sessions` (só as sessões do domínio central), `jobs`, `job_batches` e `failed_jobs`. Cada empresa tem um banco próprio (prefixo `TENANT_DB_PREFIX`, padrão `empresa_`, mais o subdomínio com `-` trocado por `_`) com as tabelas de negócio, `ai_access_keys` (as chaves de acesso da IA), `sessions` e `settings`. O teto mensal da IA de uma empresa fica em `tenants.ai_monthly_cap`. A pessoa da plataforma não é papel nem pertence a empresa nenhuma; Super Admin continua sendo um papel dentro da empresa.
- **Duas pastas de migrations.** As centrais ficam em `database/migrations/` e são aplicadas por `migrate`; as de empresa ficam em `database/migrations/tenant/` e são aplicadas por `tenants:migrate`, em cada empresa pronta, sem parar quando uma falha. Migration de tabela de negócio vai sempre para a pasta de empresa.
- **Endereço.** A empresa responde em `subdominio.dominio-do-produto`; o domínio do produto vem de `config('tenancy.product_domain')` (`PRODUCT_DOMAIN`; sem valor, o host de `APP_URL`) e nunca é escrito à mão em código, rota, view ou teste. No Sail: `subdominio.localhost`. O domínio central mostra uma página simples em `/` e o painel da plataforma em `/plataforma`, e não tem `/admin`; subdomínio desconhecido ou de empresa não pronta responde 404 em qualquer caminho, salvo `/up` (saúde), que responde em qualquer host sem procurar empresa.
- **Identificação.** `IdentifyTenantByHost` (middleware global) inicia a empresa pelo host; `EnsureTenant` (apelido `tenant`) guarda o painel das empresas, o grupo `api` e cada rota de empresa, que o declara; o grupo `web` não decide empresa, porque a rota de atualização do Livewire serve também ao domínio central, então **rota de empresa nova em `web` sempre leva `tenant`**. `EnsureCentral` (apelido `central`) é o contrário: 404 com empresa iniciada, e guarda o painel da plataforma. `BindSessionToTenant` marca a sessão com a empresa ou, no domínio central, com `@central`; sessão com a marca de outro lado não vale. URL gerada fora de requisição (job, agenda, e-mail) sai no host da empresa por `App\Support\TenantUrl`.
- **O que segue a empresa iniciada:** banco, cache (Redis, com etiqueta por empresa), arquivos (raiz própria nos discos `s3` e `local`) e fila (o job leva a empresa de quem o despachou; um worker só atende todas). Só o que passa pela fachada `Cache` ou pelo helper `cache()` é separado: dentro de uma empresa não usar `Cache::store()`, `Cache::driver()`, `Cache::lock()` nem repositório de cache injetado.
- **Painel da plataforma.** Segundo painel Filament (`platform`, `PlatformPanelProvider`), em `/plataforma`, só no domínio central, com guarda `platform` (model `App\Models\PlatformUser`), sessão na tabela central `sessions` e segundo fator obrigatório por aplicativo autenticador. Não tem cadastro, recuperação de senha, perfil, "lembrar de mim" nem código de recuperação. Tem duas telas: **Nova empresa**, que cria a empresa dentro da requisição e mostra a senha e o segredo da API uma única vez (nunca em propriedade pública, sessão, notificação ou log), e **Empresas**, a lista, em que a única mudança possível é a ação "Trocar teto" (o teto mensal da IA, por `App\Actions\Platform\SetCompanyAiCap`). A tela Nova empresa chama `App\Actions\Platform\CreateCompany`, que toma uma trava por subdomínio (15 minutos) em volta de `CreateTenant`: é o único `Cache::lock` do código, tomado só fora de empresa. Autorização por `TenantPolicy`. As regras ficam em `app/Actions/Platform/`, com `PlatformActionNotAllowed`. Passo a passo do dono em `docs/plataforma.md`.
- **Configurações da empresa.** Ficam na tabela `settings` do banco dela, lidas por `App\Support\TenantSettings`: o segredo da API `integrations/*` (cifrado), o fuso de exibição (padrão `America/Sao_Paulo`), as da IA (ver "IA da empresa") e as quatro do WhatsApp (identificador da conta, token de acesso e segredo do aplicativo, os dois cifrados, e o código de verificação do webhook, gerado pelo produto). Nenhuma vem do `.env`. As do WhatsApp são gravadas pela tela **Configurações → WhatsApp** (permissão `configurar_whatsapp`), que mostra o endereço do webhook e o código, tem "Testar conexão" e aponta para o tutorial **Configurações → Tutorial da Meta**; o token e o segredo nunca são mostrados de volta. A chamada do sistema ao n8n usa outro segredo, o da plataforma (`N8N_PLATFORM_SECRET`, cabeçalho `X-Platform-Secret`), e leva o endereço da empresa em `company_url` e a chave de acesso em `access_key`.
- **WhatsApp da empresa.** A Meta fala direto com o produto, no webhook de cada empresa (`/webhooks/whatsapp` no subdomínio dela, fora dos grupos `web` e `api`): `GET` confere o código de verificação; `POST` só passa por `VerifyMetaSignature` (HMAC-SHA256 do corpo bruto com o segredo do aplicativo da empresa; sem segredo, 404; assinatura errada, 401) e é gravado por `HandleMetaWebhook` com as mesmas Actions de recebimento. Mensagem nova numa conversa com a IA despacha o job `TriggerAiReply` (fila `default`, 3 tentativas), que aciona o n8n; mensagem duplicada não aciona de novo. O envio da equipe e o da IA usam o token da empresa, lido a cada chamada (`TenantWhatsappCloudApi`); empresa sem token não envia nada. Um id de número da Meta pertence a uma só empresa: `App\Support\WhatsappNumberRegistry` grava o dono na tabela central `whatsapp_number_owners`. O webhook recusa o evento de um número que essa tabela dá a outra empresa. A rota `integrations/whatsapp/inbound` continua, mas o fluxo do n8n deixou de usá-la.
- **Comandos.** `tenants:create {name} {subdomain} {admin_name} {admin_email}` cria a empresa pronta (banco, esquema, conteúdo inicial, configurações e a primeira pessoa como Super Admin) e mostra uma única vez a senha gerada e o segredo da API; `tenants:settings {subdomain} --new-secret --timezone=` troca o segredo e o fuso; `tenants:each {comando}` roda um comando dentro de cada empresa pronta (é como a agenda roda); `tenants:migrate` aplica as migrations de empresa. `platform:user {name} {email}` cria uma pessoa da plataforma e mostra a senha uma única vez; `platform:user-reset {email} --new-password --reset-2fa` gera senha nova, zera o autenticador ou os dois, e encerra as sessões dela. Os dois primeiros `tenants:*` são casca fina sobre as Actions de `app/Actions/Tenants/`, e os dois `platform:*` sobre as de `app/Actions/Platform/`. **Nenhum deles é rodado pelo Claude Code no ambiente local nem em produção:** são escritos e entregues ao dono; só a suíte os exercita.
- **Nenhuma Action de `app/Actions/Atendimento` ou `app/Actions/Contacts` recebe empresa:** dentro de um banco o código continua enxergando só os dados daquela empresa. `tests/Feature/Config/RepositoryAuditTest.php` confere.
- **IA da empresa.** Um fluxo só do n8n atende todas as empresas e não guarda nada de nenhuma. A configuração (ligada ou não, nome, segmento, estilo, funções, etapa de destino, texto da empresa, horário, link de avaliações, silêncio e avisos) fica em `settings`, é gravada pela tela **Configurações → IA** (permissão `configurar_ia`) através das Actions de `app/Actions/Ai/` (`SaveAiSettings`, `TurnAiOn`, `TurnAiOff`; recusa em `AiSettingsActionNotAllowed`) e lida por `AiSettings`. Empresa nova nasce com a IA desligada; ligar exige segmento, texto, uma função, credenciais do WhatsApp e etapa da IA. O prompt é montado pelo sistema (`App\Support\Ai\PromptBuilder`, textos em `resources/ai/`) e entregue no `GET` da conversa. O passo a passo para a empresa é a página **Configurações → Tutorial da IA** (`AiTutorial`, mesma permissão). Cada acionamento leva uma **chave de acesso** nova, que o fluxo devolve em `X-Ai-Access-Key`: vale 10 minutos, abre só a conversa dela, grava uma resposta só, e o banco da empresa guarda apenas o hash (`ai_access_keys`); ela nunca vai a log, evento ou resposta da API. A imagem e o PDF saem por `GET /api/integrations/conversations/{conversation}/messages/{message}/media`, que só aceita a chave. A resposta da IA o sistema **grava e depois envia**: `RecordAiMessage` grava e `DeliverWhatsappMessage` manda com o token da empresa; se o lead já escreveu de novo, a gravação é recusada com 409 e `reason: stale_reply`.
- **Catálogo de segmentos.** Lista fixa no código (`App\Support\Ai\SegmentCatalog`, textos em `resources/ai/segments.php`): 41 segmentos, todos em `rascunho`, menos "Delivery de comida", `testado`. O `id` de um segmento nunca muda, porque é o que a empresa grava; mudar um texto muda o prompt de todas as empresas do segmento. Escolher um segmento preenche na tela estilo, funções e rascunho do texto da empresa, sem salvar nada; `CreateSuggestedKnowledge` cria o Conhecimento sugerido, sempre em teste. Os sete segmentos de saúde e a advocacia levam restrições fixas (`resources/ai/restrictions/`), que a empresa não edita: antes de vender para eles, o dono pede revisão jurídica desses textos. Só as funções SDR e venda podem ser ligadas; agendamento, follow-up, fechamento com gatilhos e pós-venda aparecem na tela como "em breve", sem efeito no prompt.
- **Uso e teto da IA.** `AiUsageMeter` soma mensagens e tokens por empresa e mês em `ai_usages`; só `RecordAiMessage` conta. O teto é `tenants.ai_monthly_cap` ou, sem valor, o padrão da plataforma (`AI_MONTHLY_CAP_DEFAULT`, 3000). Em 80% e em 100% os administradores da empresa recebem e-mail, e o painel deles mostra o sino do uso. **IA parada** (desligada ou no teto, `AiAvailability`): o job `HandOffOpenAiConversations` transfere em massa à equipe as conversas abertas com a IA, as novas entram direto na equipe, o n8n não é acionado e nenhuma conversa volta à etapa da IA. O teto nunca recusa operação da equipe nem uma resposta já pedida; o Simulador funciona com a IA desligada, mas não no teto. Os 9 pontos de separação da IA estão fixados em `tests/Tenancy/AiIsolationMatrixTest.php`.
- **Limites até as próximas fases:** as chaves dos modelos são da plataforma, iguais para todas as empresas: as que respondem ao lead ficam nas credenciais do n8n, e as do resumo e da transcrição, no `.env`, com `N8N_SIMULATION_WEBHOOK_URL`, `N8N_AI_MESSAGE_LIMIT` e `AI_FALLBACK_ALERT_EVERY_MINUTES`.

## Ambiente

- O PostgreSQL roda só no Docker (Sail). O host não resolve `pgsql`. Tudo que toca o banco vai com `vendor/bin/sail`: `sail artisan migrate`, `sail artisan make:*`, `sail test --compact`, `sail artisan tinker`.
- O cache fica no Redis do Sail (`CACHE_STORE=redis`); a sessão fica em banco, na tabela `sessions` de cada empresa (no domínio central, na do banco central), com `SESSION_DOMAIN` vazio (o cookie vale só para o host).
- npm e git rodam no host. Pint e PHPStan rodam pelo Sail (`vendor/bin/sail bin pint`, `vendor/bin/sail bin phpstan`), como todo comando PHP.
- O painel usa um tema Tailwind customizado (`resources/css/filament/admin/theme.css`). Mudou view Blade ou classe Tailwind em `app/`, `resources/views/filament/`, `resources/views/livewire/` ou `resources/views/components/`? Rode `npm run build`.
- As migrations de empresa são um esquema inicial consolidado (um arquivo por tabela); a última chama `App\Support\InitialContent::install()`, que instala etapas, motivos de fechamento, permissões e papéis de sistema e **não cria usuário**. O `DemoSeeder` (só em `APP_ENV=local`) cria duas empresas de exemplo: `exemplo` (banco `empresa_exemplo`), com `admin@example.com` (Super Admin, senha `password`), atendentes de exemplo em `example.com` e contatos e conversas inventados, e `exemplo2` (banco `empresa_exemplo2`), menor, também com `admin@example.com` e `password`. Elas abrem em `exemplo.localhost` e `exemplo2.localhost`. Se o banco de uma delas já existe, o seeder para com uma mensagem e não apaga nada.
- O MCP `laravel-boost` roda pelo Sail (`vendor/bin/sail artisan boost:mcp`, em `.mcp.json`), então precisa dos containers de pé. Para consultar dados, use `database-query` do Boost ou `sail artisan tinker --execute '...'`, sempre só com leitura.
- Fila local: `vendor/bin/sail artisan queue:work --queue=whatsapp,media,default` (envio pela equipe e pela IA, mídia do WhatsApp, acionamento da IA e transferência em massa). Não há token do WhatsApp no `.env`: as empresas de exemplo nascem sem credenciais em Configurações → WhatsApp, então nada é enviado de verdade daqui.
- Agenda (`routes/console.php`): toda entrada passa por `tenants:each`, que roda o comando dentro de cada empresa pronta e segue adiante quando uma falha (a falha vai ao log com o subdomínio). `ai:close-silent` e `ai:abandon-simulations` de hora em hora, `ai:watch-replies` a cada minuto e `contacts:harvest-emails --open` às 03:00 do fuso de cada empresa (a entrada roda a cada 15 minutos com `--local-time=03:00`). As travas contra sobreposição vencem em minutos (5 para a vigia, 15 para a colheita), não no dia padrão.
- Testes: `tests/Feature` roda dentro da empresa de teste `principal` (trait `Tests\Support\InTestTenant`, transação por teste); `tests/Tenancy` roda com duas empresas, `a` e `b` (trait `Tests\Support\TwoTenants`, helpers `inTenant()`, `tenantUrl()` e `centralUrl()`). Os bancos de empresa da suíte têm o prefixo `teste_empresa_`, são criados uma vez por rodada e apagados no fim, sempre atrás da guarda de `Tests\Support\TestTenants` (`APP_ENV=testing`, banco central `testing`, prefixo de teste). A suíte usa o Redis num banco só de teste e o esvazia só por `Tests\Support\TestCache::flush()`. Toda separação nova entre empresas ganha um teste em `tests/Tenancy` com as duas empresas.

## Portões antes de todo commit

```bash
vendor/bin/sail test --compact
vendor/bin/sail bin phpstan analyse --no-progress   # nível 7, zero erros, sem ignores nem baseline
vendor/bin/sail bin pint --dirty --format agent
```

## Como trabalhamos (fluxo de uma fase)

1. **Brainstorm** com o dono: entender o que ele quer, levantar opções, registrar as decisões.
2. **Spec** aprovada pelo dono antes de qualquer feature nova (`.spec/features/<nome>/SPEC.md`), com escopo, fora de escopo, requisitos e critérios de aceite. Correções pequenas (`fix:`) podem ir direto.
3. **Plano** (`.spec/features/<nome>/PLAN.md`), tarefa por tarefa, cada uma com os testes que a provam.
4. **Branch** `feature/<nome>` a partir da `dev`, uma por vez.
5. **TDD** por tarefa: o teste falha antes da implementação. Cada tarefa termina com os três portões verdes.
6. **Revisão**: ao terminar o plano, pedir uma revisão fresca do código (subagente sem o contexto da implementação) antes de declarar pronto.
7. **Parar** no último commit local, relatar o estado e perguntar ao dono sobre merge e push.

Dados de exemplo são sempre inventados: nenhum CPF, telefone, e-mail, endereço ou link real entra no repositório. O que é segredo fica só no `.env` (chaves de IA, segredo do n8n) ou cifrado nas configurações da empresa (token e segredo do aplicativo da Meta); o `.env.example` traz as chaves de integração sem valor.

## Padrões técnicos

Convenções gerais (código em inglês e textos em português, models estritos com `#[Fillable]` e `@property`, Resources do Filament, testes Feature com Pest e factories, integrações atrás de interface em `app/Services/<Nome>/`) estão em `AGENTS.md` e `docs/agents/coding_guidelines.md`. Os oito padrões abaixo são os que mais quebram quando esquecidos.

### 1. As Actions são o contrato

Regra de negócio fica em `app/Actions/`, uma classe por operação, método `handle()`. Operação que muda o estado de uma conversa trava a linha com o trait `LocksConversation` dentro de `DB::transaction` e lança `ConversationActionNotAllowed` quando não se aplica; contato segue o mesmo desenho com `LocksContact` e `ContactActionNotAllowed`. A interface converte a exceção em notificação e a API em 409. **As Actions são o contrato que a API do n8n e a IA chamam**: não as reescreva para isso, e não coloque regra de negócio em componente Livewire, página Filament ou controller. Mensagem da equipe só nasce pelas Actions de envio (`SendAgentMessage`, `SendAgentMedia`, `SendTemplateMessage`, `RetryMessageDelivery`), que despacham `DeliverWhatsappMessage` depois do commit; nunca chamar `WhatsappCloudApi` de tela, controller ou Action de outro assunto. A resposta da IA só nasce por `RecordAiMessage`, que despacha o mesmo job. O WhatsApp da empresa segue o mesmo desenho em `app/Actions/Whatsapp/` (credenciais, código de verificação, webhook, "Testar conexão", "Buscar da Meta" e cadastro, edição e exclusão de número, que passam pela tabela central), com `WhatsappActionNotAllowed`; as leituras da conta na Meta ficam atrás de `WhatsappAccountApi` e nunca são chamadas de tela, controller ou Livewire. Nenhum model em propriedade pública de componente Livewire: handlers recebem ids e consultam com `findOrFail`. Toda Action tem uma suíte cobrindo o efeito, o evento gravado e cada pré-condição violada.

### 2. Policies por permissão

Autorização só em policies (`app/Policies/`) e no `Gate::before` do Super Admin em `AppServiceProvider`. As policies checam permissões (`App\Enums\Permission`, lista fixa no código) e a hierarquia por nível (`App\Support\RoleHierarchy`); **nunca decidir por nome de papel**. Os papéis são dados (`App\Models\Role`, colunas `label`, `level`, `is_system`); `App\Enums\UserRole` lista só os papéis de sistema e suas permissões iniciais. Do mesmo jeito, a etapa atendida pela IA é marcada por `stages.handled_by_ai`, nunca pelo nome da etapa. Nos testes, `loginAs(UserRole)` e os helpers `loginAsAttendant/Manager/Administrator/SuperAdmin()` de `tests/Pest.php` instalam papéis e permissões.

### 3. Telefone canônico

Telefone de contato é sempre canônico (E.164 com `+`, 9º dígito aplicado): o mutator de `Contact::phone` normaliza qualquer entrada e lança `InvalidArgumentException` quando não dá; formulários validam com `App\Rules\CanonicalPhone` (formato e unicidade pelo canônico). Nunca gravar telefone sem passar por `App\Support\PhoneNormalizer`. O principal fica em `contacts.phone`; os outros números em `contact_phones`, que mudam só pelas Actions de `app/Actions/Contacts/` sobre `App\Support\ContactPhones`.

### 4. Horário por `LocalTime`

O banco e a aplicação ficam em UTC (`app.timezone`); o que a pessoa lê é o fuso de exibição da empresa (`TenantSettings::displayTimezone()`, padrão `America/Sao_Paulo`, trocado por `tenants:settings`). Toda data mostrada em Blade, model ou texto passa por `App\Support\LocalTime` (`of`, `format`, `now`); nunca `->format()` direto numa coluna de data para exibir. O Filament segue o mesmo fuso por `FilamentTimezone::set`, definido no `TenancyServiceProvider` quando a empresa é iniciada, mas coluna só de data (`->date()`) precisa do fuso passado à mão. Filtro por dia e contador por mês usam o dia local convertido para UTC (`LocalTime::dayStart`/`dayEnd`, `->utc()` antes de ir para a consulta). Não mudar `app.timezone`: deslocaria os dados já gravados.

### 5. Tempo real pelos observers

Toda gravação de `Conversation` e `Stage` avisa as telas pelos observers (`ConversationChanged`, `StagesChanged`), um evento por conversa por transação, depois do commit, via `App\Support\Realtime`. Avisos à equipe (som, notificação, contador) saem só de `MessageReceived` e `ConversationHandedOff`, enviados nas Actions por `Realtime::send`. Gravação que não passa pelo model (update em massa, job que só mexe na mensagem) chama `Realtime::conversationChanged()`/`stagesChanged()` à mão. Falha do Reverb nunca quebra a operação. Um canal privado por empresa, `atendimento.{id da empresa}`: o nome vem sempre de `App\Support\TenantChannel` (nos componentes Livewire, pelo trait `ListensOnTenantChannel`), nunca escrito à mão, e a autorização confere a empresa.

### 6. Um corte de layout em `lg`

Um corte só, `lg` (1024px). Abaixo dele vale o layout de celular; de `lg` para cima, o de computador. É sempre o mesmo markup com classes `lg:`, nunca duas versões da tela. Páginas de tela cheia no celular levam a classe `lara-fullbleed` na raiz e medem a altura com `--lara-chrome-h` em `dvh`. Abaixo de `lg` nada se arrasta: mover de etapa é por menu. Alvo de toque de 44px e campo de texto com 16px (regra global no tema). Ao conferir no navegador, nunca clicar em botão de ação de conversa: muda o banco local.

### 7. Upload com `preventFilePathTampering`

Todo `FileUpload` do Filament leva `preventFilePathTampering()` (sem ele, um caminho forjado no Livewire entra no registro e o sistema passa a servir ou apagar qualquer arquivo do bucket); quem serve ou apaga o arquivo confere também a pasta (como `QuickMessage::isImagePath`). Imagem passa pelo `ImageCompressor` no `saveUploadedFileUsing` antes de ir ao S3. A prévia de arquivo já salvo aponta para uma rota da própria aplicação (`getUploadedFileUsing`), nunca para o endereço assinado do S3. Arquivo que sai do registro é apagado por observer depois do commit. Tudo vai pelo disco `s3` com caminho relativo: a raiz do disco é derivada do nome do produto (`Str::slug(config('app.name'))` em `config/filesystems.php`) e, dentro de uma empresa, ganha `empresas/<empresa>` abaixo dela; nunca é escrita à mão nem gravada por outro disco. Quem serve mídia de mensagem confere `Message::isMediaPath()`.

### 8. Aspas duplas no `x-data` do campo

**Dentro do `x-data` do campo do Chat (`x-chat.composer`) e do parcial de emoji (`x-chat.emoji-picker`), que são atributos HTML entre aspas duplas, nunca usar aspas duplas, nem em comentário**: cortam o atributo e quebram o campo inteiro. Os testes `QuickMessagesViewTest` e `EmojiPickerViewTest` conferem. As bibliotecas do campo (emoji, PDF, gravador) saem sempre do nosso build, nunca de CDN.

## Fora de escopo até nova fase

Qualquer funcionalidade nova sem spec aprovada. A chave de IA da própria empresa e a escolha de modelo, as funções da IA além de SDR e venda (as "em breve"), a edição do catálogo de segmentos pela tela, o catálogo de produtos, as demais telas de configurações da empresa, apagar credencial do WhatsApp pela tela, cadastro embutido da Meta, o restante do painel do dono da plataforma (editar, suspender ou apagar empresa, planos, tela de uso e acesso de suporte), cadastro público e cobrança são fases futuras do produto, descritas em `docs/superpowers/specs/`.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `vendor/bin/sail composer show --direct` to list direct dependencies with versions, or `vendor/bin/sail composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev` or `vendor/bin/sail composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `vendor/bin/sail artisan route:list`). Use `vendor/bin/sail artisan list` to discover available commands and `vendor/bin/sail artisan [command] --help` to check parameters.
- Inspect routes with `vendor/bin/sail artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `vendor/bin/sail artisan config:show app.name`, `vendor/bin/sail artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `vendor/bin/sail artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `vendor/bin/sail artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== sail rules ===

# Laravel Sail

- This project runs inside Laravel Sail's Docker containers. You MUST execute all commands through Sail.
- Start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`.
- Open the application in the browser by running `vendor/bin/sail open`.
- Always prefix PHP, Artisan, Composer, and Node commands with `vendor/bin/sail`. Examples:
    - Run Artisan Commands: `vendor/bin/sail artisan migrate`
    - Install Composer packages: `vendor/bin/sail composer install`
    - Execute Node commands: `vendor/bin/sail npm run dev`
    - Execute PHP scripts: `vendor/bin/sail php [script]`
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `vendor/bin/sail artisan list` and check their parameters with `vendor/bin/sail artisan [command] --help`.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `vendor/bin/sail artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/sail bin pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test --format agent`, simply run `vendor/bin/sail bin pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `vendor/bin/sail artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `vendor/bin/sail artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/sail bin pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
