# Phases: fase-2-whatsapp

Gerado por /plan a partir de PLAN.md — view executável para `./ralph.sh .spec/features/fase-2-whatsapp/PHASES.md`.

## Phase 1: Linha de base e dois pontos de operação

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada é lido, publicado ou alterado no n8n (`ai:publish-workflow` não é rodado); nenhuma chamada real à Meta.
- Dados de exemplo inventados (e-mails em `example.com`). Sem `ignoreErrors` nem baseline no PHPStan.
- Se o Redis ou o PostgreSQL não responderem, pare e registre em `.spec/features/fase-2-whatsapp/ENTREGA.md`; não contorne.
- Ao fim da fase, anote em `ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido, com o comportamento que deixou de existir.

- [ ] T01 — Medir a linha de base e abrir o registro de entrega
      Arquivos: `.spec/features/fase-2-whatsapp/ENTREGA.md` (novo)
      Mudança: antes de qualquer mudança de código, conferir `git branch --show-current` (deve ser `feature/fase-2-whatsapp`; se for `dev` ou `main`, parar e registrar), rodar `vendor/bin/sail test --compact` e registrar duração, número de testes e número de arquivos PHP em `tests/`. Criar as seções "Linha de base", "Duração por fase", "Testes alterados ou removidos" e "Passos do dono". Anotar a referência conhecida (2.682 testes em 733 s); nesta fase não há teto que reprove, só a comparação. Se a suíte já falhar, parar e registrar.
      Cobre: RNF-09, RNF-01
      Acceptance criteria: `ENTREGA.md` existe com as quatro seções e a "Linha de base" traz a duração medida, a contagem de testes e a contagem de arquivos de teste; nenhum arquivo de código foi alterado nesta tarefa.
      Testes: nenhum teste novo — a evidência é a seção "Linha de base" preenchida.
- [ ] T02 — `/up` responde 200 em qualquer host
      Arquivos: `app/Http/Middleware/IdentifyTenantByHost.php`, `tests/Tenancy/HostRoutingTest.php`
      Mudança: em `IdentifyTenantByHost`, quando o caminho é exatamente `/up`, encerrar a empresa se houver uma iniciada e seguir sem consultar a tabela de empresas e sem iniciar empresa, em qualquer host. Nenhum outro caminho ganha exceção.
      Cobre: RF-63, RF-65
      Acceptance criteria: `GET /up` responde 200 no domínio central, no host de uma empresa pronta, num subdomínio desconhecido e num host que não é do produto, sem empresa iniciada depois; `/` e `/admin` em subdomínio desconhecido continuam 404; em `HostRoutingTest.php` a única mudança em teste existente é a lista `pathsOfEverySurface()` sem `/up`.
      Testes: `tests/Tenancy/HostRoutingTest.php` — lista sem `/up` (listar em `ENTREGA.md`); teste novo dos quatro hosts com 200 e dos outros caminhos com 404.
- [ ] T03 — Validade das travas da agenda
      Arquivos: `routes/console.php`, `tests/Feature/Console/ScheduleTest.php`
      Mudança: `withoutOverlapping(5)` na entrada de `tenants:each ai:watch-replies` e `withoutOverlapping(15)` na entrada da colheita das 03:00. Frequências e comandos não mudam.
      Cobre: RF-64
      Acceptance criteria: `routes/console.php` declara 5 minutos na vigia e 15 na colheita; as expressões continuam `* * * * *` e `*/15 * * * *`; as afirmações existentes de `ScheduleTest.php` não mudam.
      Testes: `tests/Feature/Console/ScheduleTest.php` — afirmações novas: a trava da vigia expira em 5 minutos e a da colheita em 15.

## Phase 2: Permissão e configurações da empresa

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada é lido, publicado ou alterado no n8n; nenhuma chamada real à Meta.
- Nenhuma migration de empresa nova nesta fase: a permissão chega pelo conteúdo inicial. Nenhum token ou segredo em log, tela ou rastro de exceção (`#[SensitiveParameter]`).
- Dados de exemplo inventados. Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes da tabela "Nomes fixados pelo plano" do PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T04 — Permissão de configurações e policy
      Arquivos: `app/Enums/Permission.php`, `app/Enums/UserRole.php`, `app/Support/InitialContent.php`, `app/Policies/SettingPolicy.php` (novo), `tests/Feature/Policies/SettingPolicyTest.php` (novo), `tests/Feature/Support/InitialContentTest.php`, `tests/Feature/Enums/UserRoleTest.php`
      Mudança: caso `ConfigureWhatsapp = 'configurar_whatsapp'`, rótulo `Configurar a conta do WhatsApp da empresa`; entra em `UserRole::permissions()` de `Administrator` (o `SuperAdmin` recebe por `Permission::cases()`). `InitialContent::installConfigureWhatsappPermission()` no desenho de `installWhatsappPermission()`. `SettingPolicy::configureWhatsapp(User)` decide por permissão, nunca por nome de papel. Os oito valores de hoje não mudam.
      Cobre: RF-06, RF-07, RF-08, CT-06, RF-71
      Acceptance criteria: `Permission::cases()` tem 9 casos e os 8 antigos mantêm valor e papéis iniciais; `administrador` e `super_admin` têm a permissão nova e `gerente` e `atendente` não; `SettingPolicy` existe e não cita nome de papel; nenhum arquivo novo em `database/migrations/tenant/`.
      Testes: `tests/Feature/Policies/SettingPolicyTest.php` — Administrador e Super Admin passam; Gerente e Atendente não; papel de nível 15 com a permissão passa; quem tem só `gerenciar_whatsapp` não passa; instalar duas vezes não duplica. `InitialContentTest.php` e `UserRoleTest.php` — 9 permissões, as 8 antigas iguais.
- [ ] T05 — Credenciais do WhatsApp nas configurações da empresa
      Arquivos: `app/Support/TenantSettings.php`, `tests/Pest.php`, `tests/Feature/Support/TenantSettingsWhatsappTest.php` (novo), `tests/Tenancy/WhatsappCredentialsIsolationTest.php` (novo)
      Mudança: chaves `whatsapp_business_account_id`, `whatsapp_token`, `whatsapp_app_secret` e `whatsapp_verify_token`, com os métodos `whatsappBusinessAccountId()`, `whatsappToken()`, `whatsappAppSecret()`, `whatsappVerifyToken()` e os `set...()`. Token e segredo cifrados com `Crypt::encryptString`, lidos como `integrationSecret()` (valor ilegível conta como ausente), parâmetros com `#[SensitiveParameter]`. Sem cache. Fora de empresa, os quatro são ausentes. Helpers `useWhatsappToken()` e `useWhatsappAppSecret()` em `tests/Pest.php`.
      Cobre: RF-01, RF-02, CT-05, RF-66, RNF-03
      Acceptance criteria: os oito métodos existem em `TenantSettings`; o valor bruto das linhas do token e do segredo não contém o texto informado; a leitura em `b` do que foi salvo em `a` devolve ausente; `TenantSettings` não usa `Cache`.
      Testes: `TenantSettingsWhatsappTest.php` — três dados independentes; valor bruto cifrado; valor ilegível devolve nulo; fora de empresa, nulos e gravação recusada. `tests/Tenancy/WhatsappCredentialsIsolationTest.php` — "the credentials saved in a do not exist in b"; códigos de verificação independentes.
- [ ] T06 — Actions de salvar credenciais e do código de verificação
      Arquivos: `app/Actions/Whatsapp/SaveWhatsappCredentials.php` (novo), `app/Actions/Whatsapp/EnsureWhatsappVerifyToken.php` (novo), `app/Actions/Whatsapp/RotateWhatsappVerifyToken.php` (novo), `app/Actions/Whatsapp/WhatsappActionNotAllowed.php` (novo), `tests/Feature/Actions/Whatsapp/SaveWhatsappCredentialsTest.php` (novo), `tests/Feature/Actions/Whatsapp/WhatsappVerifyTokenTest.php` (novo)
      Mudança: `SaveWhatsappCredentials::handle(string $businessAccountId, ?string $token, ?string $appSecret)` grava a conta (só dígitos, até 40; senão `WhatsappActionNotAllowed`) e substitui token e segredo só quando vieram preenchidos; nada apaga credencial. `EnsureWhatsappVerifyToken::handle()` devolve o código gravado ou gera um de 40 caracteres. `RotateWhatsappVerifyToken::handle()` gera outro e grava. Nenhuma recebe empresa nem decide autorização; nada vai ao log.
      Cobre: RF-03, RF-04, RF-08, RF-10, RF-11, RF-68
      Acceptance criteria: as três Actions existem em `app/Actions/Whatsapp/` com `handle()` sem parâmetro de empresa; salvar com token e segredo vazios mantém os guardados; nenhum método remove credencial; `Ensure` é idempotente e `Rotate` devolve código diferente do anterior.
      Testes: `SaveWhatsappCredentialsTest.php` — salva os três; vazio mantém; troca de `T1` para `T2` vale na leitura seguinte; conta com letra é recusada sem mudar nada. `WhatsappVerifyTokenTest.php` — gera 40 caracteres; repete o mesmo; `Rotate` troca e o antigo some.

## Phase 3: Token da empresa no envio

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host. `npm run build` (no host) ao fim de T09, que muda uma view.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env` (a linha `WHATSAPP_TOKEN` do `.env` local é tirada pelo dono); nunca acessar produção; nada no n8n; nenhuma chamada real à Meta: `graph.facebook.com` só em `Http::fake`.
- As assinaturas de `WhatsappCloudApi` e de `handle()` das Actions de envio e de recebimento não mudam. Filas, tentativas e esperas de `DeliverWhatsappMessage` e `ProcessInboundMedia` não mudam.
- Dados de exemplo inventados (token de teste `tok-teste-123`). Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T07 — Cliente da Meta com o token da empresa iniciada; `WHATSAPP_TOKEN` sai
      Arquivos: `app/Services/Whatsapp/TenantWhatsappCloudApi.php` (novo), `app/Services/Whatsapp/GraphWhatsappCloudApi.php`, `app/Services/Whatsapp/UnconfiguredWhatsappCloudApi.php`, `app/Providers/AppServiceProvider.php`, `config/services.php`, `.env.example`, `phpunit.xml`, `tests/Feature/Services/TenantWhatsappCloudApiTest.php` (novo), `tests/Feature/Services/WhatsappCloudApiTest.php`, `tests/Feature/Config/EnvExampleTest.php`, `tests/Feature/Config/WhatsappTokenAuditTest.php` (novo)
      Mudança: `TenantWhatsappCloudApi` implementa `WhatsappCloudApi` sem guardar token: a cada chamada lê `TenantSettings::whatsappToken()` e delega a `GraphWhatsappCloudApi` (token e `services.whatsapp.graph_version`) ou a `UnconfiguredWhatsappCloudApi`; `isConfigured()` responde pela empresa iniciada. O `AppServiceProvider` liga a interface a ele. O token no construtor de `GraphWhatsappCloudApi` ganha `#[SensitiveParameter]`. Os textos de `UnconfiguredWhatsappCloudApi` passam a `WhatsApp não configurado nesta empresa (Configurações → WhatsApp)`. `config/services.php` perde a chave `token`; `.env.example` e `phpunit.xml` perdem `WHATSAPP_TOKEN`. Adaptar `WhatsappCloudApiTest` e `EnvExampleTest` na mesma tarefa.
      Cobre: RF-31, RF-33, RF-34, RF-35, CT-07, CT-10, RF-65
      Acceptance criteria: a busca pelo nome da variável do token e por `services.whatsapp.token` em `app/`, `config/`, `routes/`, `bootstrap/`, `database/`, `tests/`, `phpunit.xml` e `.env.example` devolve zero; `graph_version` e `marketing_cost_factor` continuam em `config/services.php`; a interface `WhatsappCloudApi` não mudou; os testes existentes do comportamento "sem token" passam sem mudança de afirmação.
      Testes: `TenantWhatsappCloudApiTest.php` — as cinco operações levam o `Bearer` da empresa; sem token nada sai; trocar o token entre duas chamadas da mesma instância muda o cabeçalho. `WhatsappCloudApiTest.php` — token por `useWhatsappToken()` e ligação pelo cliente por empresa (listar em `ENTREGA.md`). `EnvExampleTest.php` — a chave sai da lista (listar). `WhatsappTokenAuditTest.php` — as buscas com zero ocorrências (termos por concatenação) e a variável no ambiente sem efeito.
- [ ] T08 — Jobs com o token da empresa que os despachou
      Arquivos: `tests/Tenancy/WhatsappTokenIsolationTest.php` (novo), `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`, `tests/Feature/Jobs/ProcessInboundMediaTest.php`, `app/Jobs/DeliverWhatsappMessage.php` e `app/Jobs/ProcessInboundMedia.php` (só se algum teste falhar)
      Mudança: provar que os dois jobs usam o token da empresa do job, lido na execução. Se um teste falhar, corrigir no job (resolver o cliente dentro do `handle()`), sem mudar fila, tentativas nem esperas.
      Cobre: RF-32, RF-03, RNF-05, RF-66
      Acceptance criteria: no mesmo worker, um job de `a` seguido de um de `b` leva o token de `a` e depois o de `b`; um job despachado antes da troca do token e executado depois leva o token novo; `$tries` e `$backoff` dos dois jobs são os de hoje (3; 10 e 60).
      Testes: `tests/Tenancy/WhatsappTokenIsolationTest.php` — "each company sends with its own token, also in a queued job" (cinco operações em dataset, worker com dois jobs, troca de token, `a` sem token não despacha e `b` despacha). Um caso novo em cada arquivo de `tests/Feature/Jobs`: o job leva o `Bearer` da empresa.
- [ ] T09 — Marca do Chat e recusa do token sem expor o token
      Arquivos: `resources/views/components/chat/delivery-status.blade.php`, `tests/Feature/Livewire/Chat/WhatsappSendingTest.php`, `app/Services/Whatsapp/GraphWhatsappCloudApi.php`, `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`, `tests/Feature/Config/WhatsappTokenAuditTest.php`
      Mudança: a marca passa a `Não enviada: WhatsApp não configurado nesta empresa`. Em `GraphWhatsappCloudApi`, o texto de erro que vira `WhatsappSendFailed` ou `WhatsappMediaUnavailable` troca qualquer ocorrência do token por `***`. O `ConversationThread` não muda. `npm run build` ao fim.
      Cobre: RF-33, RF-36, RF-05, UI-08
      Acceptance criteria: o texto `WhatsApp desligado neste ambiente` tem zero ocorrências em `resources/` e `tests/`; em `WhatsappSendingTest.php` só o texto da marca mudou; com a Meta respondendo 401, a mensagem termina `failed` com motivo em português sem o token; `npm run build` conclui com código 0.
      Testes: `WhatsappSendingTest.php` — texto novo da marca (listar em `ENTREGA.md`). `WhatsappTokenAuditTest.php` — texto antigo ausente. `DeliverWhatsappMessageTest.php` — resposta falsa 401 que repete o token: motivo gravado e log sem o token.

## Phase 4: Webhook da empresa: verificação e recebimento assinado

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-2-whatsapp/openapi.yaml` — contrato do webhook da empresa (CT-01 e CT-02)

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada no n8n; nenhuma chamada real à Meta: os testes montam e assinam o corpo localmente.
- `ReceiveWhatsappMessage`, `RecordWhatsappStatuses` e a rota `POST /api/integrations/whatsapp/inbound` não mudam. O controller é casca fina: a regra fica no middleware (assinatura) e nas Actions de `app/Actions/Whatsapp/`.
- Dados de exemplo inventados (segredo de teste `seg-teste-456`). Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T10 — Rota do webhook da empresa e verificação da Meta
      Arquivos: `bootstrap/app.php`, `app/Http/Controllers/Webhooks/MetaWhatsappWebhookController.php` (novo), `app/Actions/Whatsapp/ConfirmMetaWebhookSubscription.php` (novo), `tests/Feature/Http/MetaWebhookVerificationTest.php` (novo), `tests/Tenancy/WhatsappWebhookIsolationTest.php` (novo)
      Mudança: `GET /webhooks/whatsapp` (nome `webhooks.whatsapp`) no `then:` de `bootstrap/app.php`, com o middleware `tenant`, fora dos grupos `web` e `api`. O método `verify` lê `hub_mode`, `hub_verify_token` e `hub_challenge`, chama `ConfirmMetaWebhookSubscription::handle(?string $mode, ?string $token): bool` (comparação por `hash_equals` com `TenantSettings::whatsappVerifyToken()`) e responde 200 com o desafio em `text/plain` ou 403 com corpo vazio.
      Cobre: RF-12, RF-13, RF-14, RF-11, CT-01, RNF-03, RF-66
      Acceptance criteria: com o código da empresa e `hub.challenge=1158201444` a resposta é 200 e o corpo é exatamente `1158201444`; código ausente, errado, de outra empresa, modo diferente de `subscribe` e empresa sem código respondem 403 sem o desafio; a rota responde sem cookie e sem `X-Integration-Secret`, não começa por `/api/integrations/` e responde 404 no domínio central e em subdomínio desconhecido.
      Testes: `MetaWebhookVerificationTest.php` — sucesso, dataset das recusas, código trocado por `RotateWhatsappVerifyToken`, rota pública fora de `integrations`. `tests/Tenancy/WhatsappWebhookIsolationTest.php` — "the verification code of a is not valid on b"; 404 no domínio central e em subdomínio desconhecido.
- [ ] T11 — Recebimento assinado: assinatura sobre o corpo bruto e gravação pelas Actions de hoje
      Arquivos: `app/Http/Middleware/VerifyMetaSignature.php` (novo), `bootstrap/app.php`, `app/Http/Controllers/Webhooks/MetaWhatsappWebhookController.php`, `app/Actions/Whatsapp/HandleMetaWebhook.php` (novo), `app/Support/MetaWebhookOutcome.php` (novo), `tests/Pest.php`, `tests/Feature/Http/MetaWebhookSignatureTest.php` (novo), `tests/Feature/Http/MetaWebhookReceivingTest.php` (novo), `tests/Tenancy/WhatsappWebhookIsolationTest.php`
      Mudança: `POST /webhooks/whatsapp` com `tenant` e `meta.signature`. `VerifyMetaSignature`: sem segredo do aplicativo responde 404; cabeçalho `X-Hub-Signature-256` fora de `sha256=` mais 64 hexadecimais, ou diferente do HMAC-SHA256 de `$request->getContent()` por `hash_equals`, responde 401 com corpo vazio, antes de ler o conteúdo. `receive` entrega o corpo bruto a `HandleMetaWebhook::handle(string $rawBody): MetaWebhookOutcome` e responde 200 com corpo vazio. A Action percorre `entry[].changes[]` na ordem, trata só `field = messages`, monta `InboundWhatsappMessage::fromMeta` e chama `ReceiveWhatsappMessage` por mensagem e `RecordWhatsappStatuses` para os avisos, como `WhatsappInboundController`. Helpers `metaWebhookEnvelope()` e `signedMetaPost()` em `tests/Pest.php`.
      Cobre: RF-15, RF-16, RF-17, RF-18, RF-19, RF-14, RF-03, CT-02, RNF-03, RF-66
      Acceptance criteria: corpo assinado com o segredo da empresa do host responde 200; o mesmo corpo com um espaço a mais responde 401; assinatura ausente, mal formada, errada ou do segredo de outra empresa responde 401 sem gravar, sem job, sem e-mail e sem acionar a IA; empresa sem segredo responde 404; a fixture `inbound-mixed.json` no envelope grava o mesmo que pela rota `integrations/whatsapp/inbound`; o diff não altera `app/Actions/Atendimento/`.
      Testes: `MetaWebhookSignatureTest.php` — aceite, espaço a mais, dataset das recusas com contagens iguais, 404 sem segredo, troca do segredo. `MetaWebhookReceivingTest.php` — fixture igual à rota antiga, aviso `delivered`, 2 entradas, mudança de outro campo. `tests/Tenancy/WhatsappWebhookIsolationTest.php` — "a webhook signed with the secret of a is refused on the host of b"; "a message received in a does not show up in b"; "a delivery status received in a does not change the message of b with the same Meta id".

## Phase 5: Webhook: regras do lote e resposta à Meta

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-2-whatsapp/openapi.yaml` — contrato do webhook da empresa (CT-02, respostas 200, 401, 404 e 500)

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada no n8n; nenhuma chamada real à Meta.
- `ReceiveWhatsappMessage` e `RecordWhatsappStatuses` não mudam. O log de falha leva só o id da Meta do item, nunca o conteúdo da mensagem. O lote não vai para fila: a gravação é dentro da requisição.
- Dados de exemplo inventados. Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T12 — Regras de recebimento de hoje valendo no webhook; 200 para item recusado e corpo estranho
      Arquivos: `app/Actions/Whatsapp/HandleMetaWebhook.php`, `tests/Feature/Http/MetaWebhookReceivingTest.php`, `tests/Tenancy/WhatsappWebhookIsolationTest.php`
      Mudança: corpo que não é JSON, JSON que não é objeto, `object` diferente de `whatsapp_business_account` e envelope sem `entry` não gravam nada e respondem 200; item recusado, ignorado ou duplicado não muda a resposta. A recusa de número continua por `RefusedWhatsappNumberAlerter` e a mídia por `ProcessInboundMedia`, chamados por `ReceiveWhatsappMessage` como hoje.
      Cobre: RF-20, RF-21, RF-66
      Acceptance criteria: o mesmo lote duas vezes deixa 1 mensagem por id da Meta; lote de número não cadastrado, em empresa com número, não cria conversa, registra a recusa e põe 1 e-mail em fila; mensagem de imagem despacha 1 `ProcessInboundMedia`; lote com 1 válida, 1 recusada e 1 duplicada responde 200 e grava só a válida; `nao-e-json` bem assinado responde 200 sem gravar.
      Testes: `MetaWebhookReceivingTest.php` — idempotência, número recusado, imagem, reação, lote misto, corpo estranho (dataset). `tests/Tenancy/WhatsappWebhookIsolationTest.php` — "media received in a stays only under the files root of a".
- [ ] T13 — Erro inesperado num item: segue o lote, registra e responde 500
      Arquivos: `app/Actions/Whatsapp/HandleMetaWebhook.php`, `app/Http/Controllers/Webhooks/MetaWhatsappWebhookController.php`, `tests/Feature/Http/MetaWebhookFailureTest.php` (novo)
      Mudança: cada mensagem e cada aviso de entrega tratado num `try` próprio (os avisos vão a `RecordWhatsappStatuses::handle()` um a um). Um `Throwable` inesperado vira `Log::error` com o id da Meta do item e a classe da exceção, sem o conteúdo; o lote segue e o resultado marca `failed`. O controller responde 500 com corpo vazio quando `failed`, sem deixar a exceção subir.
      Cobre: RF-22, CT-02, RF-05
      Acceptance criteria: num lote de 2 mensagens em que a primeira lança, a segunda é gravada, a resposta é 500 com corpo vazio e há 1 linha de log de erro com o id da primeira e sem o texto dela; reenviado sem a falha, a resposta é 200, a primeira é gravada e a segunda continua 1 só.
      Testes: `MetaWebhookFailureTest.php` — os dois cenários acima (com um `ReceiveWhatsappMessage` de teste trocado no container) e um aviso de entrega que lança sem impedir o seguinte.
- [ ] T14 — Webhook fora do limitador e sem chamada externa antes da resposta
      Arquivos: `tests/Feature/Http/MetaWebhookLimitsTest.php` (novo), `bootstrap/app.php` (só se algum teste falhar)
      Mudança: provar que a rota não herda o limitador `integrations` e que nada externo é chamado dentro da requisição. Nenhum código novo é esperado.
      Cobre: RF-23, RF-24, RNF-04
      Acceptance criteria: 301 `POST` bem assinados do mesmo IP no mesmo minuto respondem todos 200; a 301ª requisição a uma rota `integrations/*` responde 429; num lote com texto, imagem e número recusado nenhuma requisição HTTP sai antes da resposta, a mídia está na fila `media` e o e-mail de recusa em fila.
      Testes: `MetaWebhookLimitsTest.php` — os três cenários, com corpo mínimo no teste das 301 requisições, `Queue::fake` e `Http::fake`.

## Phase 6: Acionar a IA depois de receber

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-2-whatsapp/openapi.yaml` — chamada ao n8n (CT-03, seção `webhooks`)

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; o n8n nunca é chamado de verdade (só `FakeN8nClient` e sonda HTTP falsa); nada é lido, publicado ou alterado no n8n; nenhuma chamada real à Meta.
- O formato da chamada ao n8n não muda. `RequestAiReply`, `ai:watch-replies` e a rota `integrations/whatsapp/inbound` não mudam. O acionamento não grava evento nem altera campo da conversa.
- Intervalos fixados: `TriggerAiReply` com 3 tentativas e esperas de 10 s e 30 s, na fila `default`.
- Dados de exemplo inventados. Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T15 — Job que aciona a IA
      Arquivos: `app/Jobs/TriggerAiReply.php` (novo), `tests/Feature/Jobs/TriggerAiReplyTest.php` (novo), `tests/Support/FakeN8nClient.php`
      Mudança: `TriggerAiReply(int $conversationId, int $messageId)`, fila `default`, `$tries = 3`, `$backoff = [10, 30]`. `handle(N8nClient $n8n)` não faz nada quando `isConfigured()` é falso; senão chama `triggerReply()` e deixa `N8nUnavailable` subir. `failed()` registra `Log::error` com o id da conversa e o da mensagem, sem conteúdo. O job não lê nem grava a conversa. `FakeN8nClient` ganha `failingTimes(int)`.
      Cobre: RF-26, RNF-05, CT-03
      Acceptance criteria: o job declara 3 tentativas, esperas `[10, 30]` e a fila `default`; não configurado, 0 chamadas; a falha final deixa 1 linha de log com o id da conversa e sem texto de mensagem; a conversa não ganha evento nem campo alterado.
      Testes: `TriggerAiReplyTest.php` — valores declarados; 1 chamada com os dois ids; não configurado; `N8nUnavailable` sobe; `failed()` registra e não toca a conversa.
- [ ] T16 — O webhook despacha o acionamento, uma vez por conversa
      Arquivos: `app/Actions/Whatsapp/HandleMetaWebhook.php`, `tests/Feature/Http/MetaWebhookAiTriggerTest.php` (novo), `tests/Tenancy/WhatsappWebhookIsolationTest.php`, `tests/Feature/Api/Integrations/InboundTest.php`
      Mudança: em `HandleMetaWebhook`, para cada resultado `recorded` cuja conversa está aberta e com a IA, guardar o id da mensagem por conversa (a mais nova substitui). No fim do lote, com `N8nClient::isConfigured()` verdadeiro, despachar um `TriggerAiReply` por conversa, com `afterCommit`. Duplicada, recusada, ignorada, conversa da equipe e aviso de entrega não entram. `WhatsappInboundController` não muda.
      Cobre: RF-25, RF-27, RF-28, RF-29, RF-26, RF-69, RF-66
      Acceptance criteria: 1 mensagem para conversa com a IA põe 1 job na fila e nenhuma chamada ao n8n sai dentro da requisição; 3 mensagens da mesma conversa produzem 1 job com o id da terceira; o mesmo lote duas vezes produz 1 job no total; conversa da equipe, número recusado, reação e lote só de avisos produzem 0; cliente não configurado: lote gravado, 200 e nada despachado; a rota `integrations/whatsapp/inbound` produz 0 chamadas; a chamada de `a` leva o `company_url` de `a`.
      Testes: `MetaWebhookAiTriggerTest.php` — os cenários acima e as tentativas pelo worker (aceita na terceira; sem quarta, mensagem mantida, falha no log). `InboundTest.php` — caso novo com 0 chamadas. `tests/Tenancy/WhatsappWebhookIsolationTest.php` — "the AI trigger of a carries the address of a".
- [ ] T17 — Nenhuma regra nova na conversa; a vigia continua valendo
      Arquivos: `tests/Feature/Console/WatchAiRepliesTest.php`, `tests/Feature/Http/MetaWebhookAiTriggerTest.php`
      Mudança: só testes: o acionamento automático não cria evento nem altera campo da conversa, e `ai:watch-replies` marca a conversa com as regras de hoje depois de um acionamento que falhou nas 3 tentativas.
      Cobre: RF-30
      Acceptance criteria: depois das 3 falhas, a conversa tem os mesmos eventos e campos de antes; passado `services.ai.reply_alert_minutes`, a vigia marca a conversa; os testes existentes da vigia e de `RequestAiReply` passam sem mudança.
      Testes: `MetaWebhookAiTriggerTest.php` — conversa intacta depois das falhas. `WatchAiRepliesTest.php` — caso novo da vigia marcando.

## Phase 7: Tabela central de números

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. A migration central nova NÃO é aplicada no ambiente local por quem executa (`sail artisan migrate` é passo do dono): a suíte a aplica no banco `testing`. Não rodar `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`, atrás da guarda de `Tests\Support\TestTenants`; a limpeza da tabela central nova entra em `TestTenants::cleanCentral()`, atrás da mesma guarda.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada no n8n; nenhuma chamada real à Meta.
- A migration fica em `database/migrations/` (central), nunca em `database/migrations/tenant/`. Nenhum `handle()` recebe empresa: a empresa vem de `tenant()` dentro de `WhatsappNumberRegistry`. A mensagem de recusa não diz de qual empresa é o número. Antes de usar um gancho do Filament, confira pelo `search-docs`.
- Dados de exemplo inventados. Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T18 — Tabela central número da Meta → empresa
      Arquivos: `database/migrations/2026_12_21_000100_create_whatsapp_number_owners_table.php` (novo), `app/Models/WhatsappNumberOwner.php` (novo), `app/Support/WhatsappNumberRegistry.php` (novo), `tests/Support/TestTenants.php`, `tests/Tenancy/CentralSchemaTest.php`, `tests/Feature/Support/WhatsappNumberRegistryTest.php` (novo)
      Mudança: tabela `whatsapp_number_owners` (`phone_number_id` texto de 40 único, `tenant_id` com chave estrangeira para `tenants` e exclusão em cascata, datas). `WhatsappNumberOwner` na conexão central. `WhatsappNumberRegistry`: `claim()` insere e, na violação do índice único por outra empresa, lança `WhatsappActionNotAllowed` com `TAKEN` (`Este número do WhatsApp já está cadastrado em outra empresa.`), sem consulta prévia; `release()` apaga só a linha da empresa iniciada; `isTakenByAnother()` para o formulário. `TestTenants::cleanCentral()` passa a esvaziar a tabela.
      Cobre: RF-46, CT-08, RF-49, RF-52
      Acceptance criteria: a migration está em `database/migrations/` e não em `tenant/`; o banco central lista `whatsapp_number_owners` e os bancos de `a` e `b` não; uma segunda linha com o mesmo `phone_number_id` é recusada pelo banco; a mensagem `TAKEN` não contém id, nome nem subdomínio de empresa.
      Testes: `tests/Tenancy/CentralSchemaTest.php` — quatro migrations centrais e a tabela nova na lista (listar em `ENTREGA.md`). `WhatsappNumberRegistryTest.php` — `claim`, índice único, recusa com `TAKEN`, `release` só da própria empresa, tabela vazia entre testes.
- [ ] T19 — Actions de cadastrar, trocar e apagar número
      Arquivos: `app/Actions/Whatsapp/RegisterWhatsappNumber.php` (novo), `app/Actions/Whatsapp/UpdateWhatsappNumber.php` (novo), `app/Actions/Whatsapp/DeleteWhatsappNumber.php` (novo), `tests/Feature/Actions/Whatsapp/RegisterWhatsappNumberTest.php` (novo), `tests/Feature/Actions/Whatsapp/UpdateWhatsappNumberTest.php` (novo), `tests/Feature/Actions/Whatsapp/DeleteWhatsappNumberTest.php` (novo)
      Mudança: as três gravam a linha central primeiro, numa transação da conexão central, e a da empresa dentro dela: se a da empresa falha, a central é desfeita; se a central falha, a da empresa nem começa. `Register` reivindica e cria; `Update` reivindica o id novo e libera o antigo quando o `phone_number_id` muda (mudar só `is_active` não toca a central); `Delete` recusa número em uso, apaga e libera. Telefone pelo mutator do model. Nenhuma recebe empresa.
      Cobre: RF-47, RF-48, RF-49, RF-50, RF-51, RF-68
      Acceptance criteria: cadastrar grava 1 número e 1 linha central da empresa iniciada; id de outra empresa é recusado com `TAKEN` e nada é gravado; trocar de `N1` para `N2` libera `N1` e registra `N2`; desativar não libera; apagar libera; forçando a falha de cada uma das duas gravações não sobra `WhatsappNumber` nem linha central.
      Testes: os três arquivos — efeito e cada recusa acima, inclusive a linha central criada para outra empresa depois de qualquer validação e o número em uso que não é apagado.
- [ ] T20 — Números do WhatsApp gravam pelas Actions
      Arquivos: `app/Filament/Resources/WhatsappNumbers/Pages/CreateWhatsappNumber.php`, `app/Filament/Resources/WhatsappNumbers/Pages/EditWhatsappNumber.php`, `app/Filament/Resources/WhatsappNumbers/Tables/WhatsappNumbersTable.php`, `app/Filament/Resources/WhatsappNumbers/Schemas/WhatsappNumberForm.php`, `tests/Feature/Filament/WhatsappNumberResourceTest.php`, `tests/Tenancy/WhatsappNumberOwnershipTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php`
      Mudança: criar e editar gravam por `RegisterWhatsappNumber` e `UpdateWhatsappNumber`; a exclusão da página de edição e a exclusão em massa por `DeleteWhatsappNumber`; `WhatsappActionNotAllowed` vira notificação de erro. O campo `phone_number_id` ganha uma regra com `WhatsappNumberRegistry::isTakenByAnother()` que mostra `TAKEN`; campos e validações de hoje ficam. Nenhuma página lê a tabela central para exibir.
      Cobre: RF-47, RF-48, RF-50, RF-45, RF-52, RNF-08, RF-66
      Acceptance criteria: criar pelo formulário grava a linha central; editar o id troca a linha; apagar pela página e em massa libera; id de outra empresa mostra `TAKEN` e não cria; os testes existentes de `WhatsappNumberResourceTest.php` passam sem mudança de afirmação; em `app/`, fora de `app/Actions/Whatsapp/`, ninguém cria nem apaga `WhatsappNumber`.
      Testes: `WhatsappNumberResourceTest.php` — casos novos de criar, editar, apagar, exclusão em massa e recusa. `tests/Tenancy/WhatsappNumberOwnershipTest.php` — "a number of a cannot be registered in b" (recusa, troca de id, desativado, apagado). `RepositoryAuditTest.php` — auditoria nova da gravação de números.

## Phase 8: Leituras da Meta e teste de conexão

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-2-whatsapp/openapi-meta.yaml` — leituras do produto na Graph API da Meta (CT-04)

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada no n8n. NENHUMA chamada real à Meta: `graph.facebook.com` só em `Http::fake`; os nomes de campo podem ser conferidos na documentação pública, nunca chamando a API.
- Só leitura na Meta: toda requisição nova é `GET`. O token nunca aparece em mensagem de erro, log ou exceção. O serviço não acessa tabela de negócio.
- Dados de exemplo inventados (conta `200000000000001`, números `1000000000000NN`). Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T21 — Leituras da conta da Meta atrás de interface
      Arquivos: `app/Services/Whatsapp/WhatsappAccountApi.php` (novo), `app/Services/Whatsapp/GraphWhatsappAccountApi.php` (novo), `app/Services/Whatsapp/UnconfiguredWhatsappAccountApi.php` (novo), `app/Services/Whatsapp/TenantWhatsappAccountApi.php` (novo), `app/Services/Whatsapp/MetaPhoneNumber.php` (novo), `app/Services/Whatsapp/MetaTemplate.php` (novo), `app/Services/Whatsapp/WhatsappAccountUnavailable.php` (novo), `app/Enums/WhatsappAccountFailure.php` (novo), `app/Providers/AppServiceProvider.php`, `tests/Support/FakeWhatsappAccountApi.php` (novo), `tests/Feature/Services/WhatsappAccountApiTest.php` (novo)
      Mudança: interface com `missing()`, `phoneNumbers()` e `messageTemplates()`. A implementação real faz `GET {conta}/phone_numbers` e `GET {conta}/message_templates` com `Bearer` e a versão de `services.whatsapp.graph_version`, páginas de 100, seguindo `paging.next` até 10 páginas e só no host `graph.facebook.com`. Erros viram `WhatsappAccountUnavailable` com o motivo (`InvalidToken`, `AccountNotFound`, `AccessDenied`, `Unreachable`, `Other`) e o texto da Meta com o token trocado por `***`. `TenantWhatsappAccountApi` lê token e conta de `TenantSettings` a cada chamada e delega.
      Cobre: CT-04, CT-07, RF-45, RF-67, RF-38, RF-44
      Acceptance criteria: as leituras ficam atrás de `WhatsappAccountApi`, com implementação real, "não configurada" e fake em `tests/Support/`; toda requisição registrada nos testes é `GET`; `paging.next` de outro host não é seguido e a décima primeira página não é pedida; a mensagem da exceção nunca contém o token.
      Testes: `WhatsappAccountApiTest.php` — `Bearer` e versão; duas páginas juntadas; limites da paginação; dataset dos erros (401 ou 190, 404 ou 100, 403 ou 10 e 200, conexão e 5xx); token ausente da mensagem; sem token ou sem conta nenhuma requisição sai.
- [ ] T22 — Action "Testar conexão"
      Arquivos: `app/Actions/Whatsapp/TestWhatsappConnection.php` (novo), `app/Support/WhatsappConnectionReport.php` (novo), `tests/Feature/Actions/Whatsapp/TestWhatsappConnectionTest.php` (novo)
      Mudança: `TestWhatsappConnection::handle(): WhatsappConnectionReport` usa `WhatsappAccountApi`: sem token ou sem conta, não chama a Meta e nomeia o campo que falta; em sucesso, diz que o token vale, que a conta foi encontrada e lista os números (telefone e id); em falha, uma mensagem em português por motivo, com o texto da Meta quando houver. Nunca lança para quem chama; nunca grava números nem linha central.
      Cobre: RF-37, RF-38, RF-39, RF-68
      Acceptance criteria: com 2 números no fake, o relatório traz sucesso e 2 linhas, e as contagens de `WhatsappNumber` e de linhas centrais não mudam; os quatro motivos produzem quatro mensagens diferentes em português, sem o token; sem token ou sem conta o fake não é chamado.
      Testes: `TestWhatsappConnectionTest.php` — sucesso, dataset dos quatro erros, campo que falta, falha do serviço sem exceção.

## Phase 9: Tela Configurações → WhatsApp e tutorial

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host. `npm run build` (no host) ao fim de cada tarefa que muda view ou classe Tailwind.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada no n8n; nenhuma chamada real à Meta. Ao conferir no navegador, não clique em ação que grave no banco local.
- A página não guarda regra: autoriza pela `SettingPolicy` e chama Actions; não chama `WhatsappCloudApi` nem `WhatsappAccountApi`; nenhum model em propriedade pública. Token e segredo nunca voltam ao navegador. Um markup só, com corte em `lg`. Nada de CDN. Nenhuma captura de tela real no repositório. Textos em português, com "empresa"; nome do produto só por `config('app.name')`. Antes de usar uma API do Filament, confira pelo `search-docs`.
- Dados de exemplo inventados (`tok-teste-123`, `seg-teste-456`). Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T23 — Tela Configurações → WhatsApp: credenciais, endereço e código
      Arquivos: `app/Filament/Pages/WhatsappSettings.php` (novo), `resources/views/filament/pages/whatsapp-settings.blade.php` (novo), `app/Providers/Filament/AdminPanelProvider.php`, `tests/Feature/Filament/WhatsappSettingsPageTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php`
      Mudança: grupo de navegação `Configurações` e a página `WhatsappSettings` (slug `configuracoes/whatsapp`, rótulo `WhatsApp`). `canAccess()` pela `SettingPolicy`; salvar e gerar código chamam `$this->authorize('configureWhatsapp', Setting::class)` antes da Action. Três campos: conta (preenchida do banco), token e segredo do aplicativo como senha, sem revelar, sempre vazios ao abrir e de volta a vazio depois de salvar; "preenchido" ou "não preenchido" ao lado de cada um. Salvar chama `SaveWhatsappCredentials`. Endereço de webhook (`route('webhooks.whatsapp')`) e código (`EnsureWhatsappVerifyToken` no `mount`) em campos só de leitura com botão de copiar. "Gerar novo código" com confirmação e aviso, chamando `RotateWhatsappVerifyToken`. `npm run build` ao fim.
      Cobre: RF-06, RF-08, RF-09, RF-10, RF-11, RF-04, RF-05, UI-01, UI-02, UI-03, UI-04, UI-08, RNF-08
      Acceptance criteria: Administrador vê o grupo "Configurações" com "WhatsApp"; Gerente e Atendente não veem e recebem 403, mesmo com `gerenciar_whatsapp`; chamar salvar ou trocar o código sem a permissão é recusado; com credenciais salvas, o HTML e o estado do componente não contêm o token nem o segredo e mostram "preenchido"; salvar só a conta mantém token e segredo; não há ação de remover credencial; o endereço mostrado é o de `route('webhooks.whatsapp')` no host da empresa; "Gerar novo código" só troca depois da confirmação; `npm run build` conclui com código 0.
      Testes: `WhatsappSettingsPageTest.php` — menu e 403 por papel, papel de nível 15, chamadas diretas recusadas, segredos fora do HTML e do estado, "preenchido" e "não preenchido", manter ao salvar vazio, endereço e código, confirmação, textos sem "tenant" nem "inquilino", nenhum recurso de outro domínio. `RepositoryAuditTest.php` — a lista de páginas ganha `WhatsappSettings` (listar em `ENTREGA.md`).
- [ ] T24 — "Testar conexão" na tela
      Arquivos: `app/Filament/Pages/WhatsappSettings.php`, `resources/views/filament/pages/whatsapp-settings.blade.php`, `tests/Feature/Filament/WhatsappSettingsPageTest.php`
      Mudança: ação "Testar conexão" que autoriza pela policy, chama `TestWhatsappConnection` e guarda o relatório numa propriedade de dados simples; a view mostra na própria página, sem recarregar, o sucesso com uma linha por número (telefone e id) ou a falha com o motivo. `npm run build` ao fim.
      Cobre: UI-05, RF-37, RF-38, RF-39, RF-06, RNF-08
      Acceptance criteria: com 2 números no fake, a tela mostra token válido, conta encontrada e 2 linhas; cada um dos quatro erros mostra a sua mensagem, sem o token; sem token, mostra o campo que falta e o fake não é chamado; a página não referencia `WhatsappAccountApi` nem `WhatsappCloudApi`.
      Testes: `WhatsappSettingsPageTest.php` — sucesso, quatro erros, campo que falta, ação recusada sem a permissão.
- [ ] T25 — Tutorial da Meta
      Arquivos: `app/Filament/Pages/WhatsappTutorial.php` (novo), `resources/views/filament/pages/whatsapp-tutorial.blade.php` (novo), `resources/views/filament/pages/whatsapp-settings.blade.php`, `tests/Feature/Filament/WhatsappTutorialPageTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php`
      Mudança: página `WhatsappTutorial` (slug `configuracoes/whatsapp/tutorial`, rótulo `Tutorial da Meta`) no grupo `Configurações`, guardada pela mesma policy, com os oito passos na ordem da SPEC, cada um com título, texto e um lugar de imagem (`data-tutorial-image="N"`, sem arquivo). No passo 6 aparecem o endereço de webhook e o código da própria empresa. Links nos dois sentidos entre a tela e o tutorial. Um markup só, com classes `lg:`. `npm run build` ao fim.
      Cobre: RF-53, RF-54, RF-55, UI-04, UI-07, UI-08, RF-06
      Acceptance criteria: 200 para quem tem a permissão e 403 para quem não tem; os oito títulos na ordem; 8 lugares de imagem; o passo 6 mostra o endereço e o código da empresa; a tela aponta para o tutorial e o tutorial para a tela; nenhum arquivo de imagem novo no diff; o nome do produto não está escrito à mão.
      Testes: `WhatsappTutorialPageTest.php` — os critérios acima. `RepositoryAuditTest.php` — a lista de páginas ganha `WhatsappTutorial` (listar em `ENTREGA.md`).
- [ ] T26 — Token e segredo fora de log, resposta e rastro
      Arquivos: `tests/Feature/Config/WhatsappSecretsLeakTest.php` (novo); correções nos arquivos das fases 2 a 9 se algo vazar
      Mudança: teste que liga um ouvinte de `MessageLogged`, junta mensagem, contexto e o rastro de toda exceção reportada, e exercita com `tok-teste-123` e `seg-teste-456`: salvar pela tela; "Testar conexão" com erro da Meta; envio com falha; webhook com assinatura errada; e uma exceção forçada em cada um. O que vazar é corrigido na origem.
      Cobre: RF-05, RNF-03
      Acceptance criteria: nos cinco caminhos, o log capturado, o corpo das respostas HTTP, as notificações e o `delivery_error` gravado não contêm nenhum dos dois valores; o rastro de uma exceção lançada dentro de `TenantSettings::setWhatsappToken()` e de `VerifyMetaSignature` não traz o valor do parâmetro.
      Testes: `WhatsappSecretsLeakTest.php` — os cinco caminhos e os dois rastros.

## Phase 10: Buscar da Meta

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-2-whatsapp/openapi-meta.yaml` — números e modelos da conta na Graph API da Meta (CT-04)

Regras desta execução (do dono; sem exceção):
- TDD por tarefa: escreva o teste primeiro e veja-o falhar; durante o ciclo rode só o arquivo da tarefa (`vendor/bin/sail test --compact <arquivo>`).
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host. `npm run build` (no host) ao fim de cada tarefa que muda view ou classe Tailwind.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada no n8n; nenhuma chamada real à Meta (os testes usam `FakeWhatsappAccountApi`).
- "Buscar da Meta" só lê: nada é criado nem alterado na Meta. As páginas só chamam Actions; número importado é criado por `RegisterWhatsappNumber`. O cadastro à mão e as validações dos dois formulários ficam como estão. Telefone sempre por `PhoneNormalizer`. Antes de usar uma API do Filament, confira pelo `search-docs`.
- Dados de exemplo inventados (nomes de modelo, telefones e ids). Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T27 — "Buscar da Meta" em Números do WhatsApp
      Arquivos: `app/Actions/Whatsapp/ListMetaPhoneNumbers.php` (novo), `app/Actions/Whatsapp/ImportMetaPhoneNumbers.php` (novo), `app/Filament/Resources/WhatsappNumbers/Pages/ListWhatsappNumbers.php`, `tests/Feature/Actions/Whatsapp/ImportMetaPhoneNumbersTest.php` (novo), `tests/Feature/Filament/WhatsappNumberResourceTest.php`
      Mudança: `ListMetaPhoneNumbers::handle()` devolve, por número da conta, id, telefone e a marca (cadastrável, "já cadastrado" ou "não cadastrável" com o motivo); sem token ou conta, ou com erro da Meta, lança `WhatsappActionNotAllowed` com o motivo em português (sem token: aponta para Configurações → WhatsApp, sem chamar a Meta). `ImportMetaPhoneNumbers::handle(array $phoneNumberIds): int` busca de novo, ignora o que não veio da Meta e o já cadastrado, e cria cada escolhido por `RegisterWhatsappNumber` (nome inicial: o telefone formatado); id de outra empresa interrompe com `TAKEN`. Ação de cabeçalho "Buscar da Meta" ao lado de "Criar", para quem tem `gerenciar_whatsapp`, com uma linha por número e seleção por item. `npm run build` ao fim.
      Cobre: RF-40, RF-41, RF-44, RF-45, RF-47, RF-48, UI-06, RF-68, RNF-08
      Acceptance criteria: com 3 números no fake a lista mostra os 3; escolher 1 cria 1 `WhatsappNumber` com o id e o telefone canônico da Meta e 1 linha central, e os outros 2 não são criados; o já cadastrado aparece marcado e não é escolhível; o número de outra empresa não é criado e mostra `TAKEN`; sem token nenhuma leitura é feita e a mensagem aponta para a tela; com erro, as contagens não mudam.
      Testes: `ImportMetaPhoneNumbersTest.php` — lista, criação de 1 entre 3, já cadastrado, de outra empresa, sem token, erro. `WhatsappNumberResourceTest.php` — a ação aparece para quem tem `gerenciar_whatsapp`, a janela traz as linhas e as marcas, os testes existentes passam sem mudança.
- [ ] T28 — Modelos importáveis: regra e Actions
      Arquivos: `app/Support/MetaTemplateEligibility.php` (novo), `app/Models/WhatsappTemplate.php`, `app/Filament/Resources/WhatsappTemplates/Schemas/WhatsappTemplateForm.php`, `app/Actions/Whatsapp/ListMetaTemplates.php` (novo), `app/Actions/Whatsapp/ImportMetaTemplates.php` (novo), `tests/Unit/Support/MetaTemplateEligibilityTest.php` (novo), `tests/Feature/Actions/Whatsapp/ImportMetaTemplatesTest.php` (novo)
      Mudança: a expressão que recusa variável diferente de `{{1}}` e `{{2}}` vira constante de `WhatsappTemplate`, usada pelo formulário (comportamento idêntico) e por `MetaTemplateEligibility`, que devolve os dados do cadastro (nome, idioma, categoria, corpo do `BODY`, marcas de `{{1}}` e `{{2}}`) ou o motivo em português: categoria desconhecida; variável fora de `{{1}}` e `{{2}}`; `{{2}}` sem `{{1}}`; nome, idioma ou corpo fora dos limites do cadastro; cabeçalho com `format` diferente de `TEXT` ou com `{{`; botão de endereço com `{{` e botão de código. `ListMetaTemplates::handle()` devolve só os aprovados com a marca. `ImportMetaTemplates::handle(array $templates, int $whatsappNumberId): int` busca de novo e cria os escolhidos cadastráveis que ainda não existem para o mesmo número, nome e idioma.
      Cobre: RF-42, RF-43, RF-44, RF-68
      Acceptance criteria: cabeçalho de imagem, variável no cabeçalho, botão de endereço com variável e `{{3}}` no corpo são não cadastráveis, cada um com o motivo, e não são criados; cabeçalho de texto fixo com rodapé e botão de resposta rápida é criado com o corpo da Meta; `{{1}}` liga "usa o nome do contato"; com 2 aprovados, 1 pendente e 1 recusado a lista traz só os 2; o modelo já cadastrado não é criado de novo; os testes existentes de `WhatsappTemplateResourceTest.php` passam sem mudança.
      Testes: `MetaTemplateEligibilityTest.php` (unitário, dataset) — cada motivo e os casos cadastráveis. `ImportMetaTemplatesTest.php` — só aprovados, criação ligada ao número, não cadastrável à força, duplicado, sem token, erro.
- [ ] T29 — "Buscar da Meta" em Modelos de mensagens
      Arquivos: `app/Filament/Resources/WhatsappTemplates/Pages/ListWhatsappTemplates.php`, `tests/Feature/Filament/WhatsappTemplateResourceTest.php`
      Mudança: ação de cabeçalho "Buscar da Meta" ao lado de "Criar", para quem tem `gerenciar_whatsapp`: janela com uma linha por modelo aprovado (nome, idioma, categoria, corpo), a marca de "já cadastrado" ou "não cadastrável" com o motivo, seleção por item e a escolha do número por onde saem. A página só chama `ListMetaTemplates` e `ImportMetaTemplates`; sem número cadastrado, pede para cadastrar um antes. `npm run build` ao fim.
      Cobre: UI-06, RF-42, RF-43, RF-45, RNF-08
      Acceptance criteria: a ação aparece para quem tem `gerenciar_whatsapp` e não para quem não tem; a janela traz uma linha por item devolvido com as marcas e os motivos; escolher 1 modelo e 1 número cria o modelo; o fake só registra leituras; os testes existentes do Resource passam sem mudança.
      Testes: `WhatsappTemplateResourceTest.php` — casos novos de visibilidade, lista com marcas, criação e só leitura.

## Phase 11: Matriz de isolamento e auditoria

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail, verdes ao fim da tarefa e antes do commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local: só a suíte os exercita.
- Só código de teste apaga banco, e só os de prefixo `teste_empresa_`; o Redis só é esvaziado por `Tests\Support\TestCache::flush()`.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção; nada no n8n; nenhuma chamada real à Meta.
- `tests/Tenancy/IsolationMatrixTest.php` (os 11 pontos da fase 1) não é alterado. Se um ponto não tiver prova, escreva o teste que falta em `tests/Tenancy`, com `a` e `b`; não afrouxe a matriz.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido.

- [ ] T30 — Matriz dos 9 pontos e auditoria do que não muda
      Arquivos: `tests/Tenancy/WhatsappIsolationMatrixTest.php` (novo), `tests/Feature/Config/RepositoryAuditTest.php`
      Mudança: `WhatsappIsolationMatrixTest.php` fixa, para cada um dos 9 pontos do RF-66, o arquivo de `tests/Tenancy` e o nome do teste que o prova, no desenho de `IsolationMatrixTest.php`, com nomes de função próprios. `RepositoryAuditTest.php` ganha: nenhuma referência a `WhatsappAccountApi` em `app/Filament`, `app/Livewire` e `app/Http`; `WhatsappCloudApi` nesses lugares só na consulta `isConfigured()` de `ConversationThread`; a assinatura de `handle()` das sete Actions do RF-70 igual à de hoje; as 8 permissões antigas com os mesmos valores; nenhum teste chama a Meta ou o n8n sem resposta falsa.
      Cobre: RF-66, RNF-02, RNF-08, RF-52, RF-67, RF-70, RF-71
      Acceptance criteria: cada um dos 9 pontos tem pelo menos 1 teste verde em `tests/Tenancy` que usa `$this->a` e `$this->b`, e a matriz falha se um deles sumir ou for pulado; os 11 pontos de `IsolationMatrixTest.php` continuam verdes sem mudança no arquivo; as auditorias novas passam.
      Testes: `tests/Tenancy/WhatsappIsolationMatrixTest.php` e `tests/Feature/Config/RepositoryAuditTest.php`.

## Phase 12: Documentos e fluxo

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos
3. `.spec/features/fase-2-whatsapp/openapi.yaml` — webhook da empresa e chamada ao n8n, para os documentos descreverem o mesmo contrato

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`; nenhum comando destrutivo de git.
- Nunca ler o `.env`; nunca acessar produção. NADA é lido, listado, publicado ou alterado no n8n: `ai:publish-workflow` não é rodado e a API do n8n não é chamada; o `workflow.json` é editado só como arquivo. Nenhuma chamada real à Meta.
- `docs/ia/prompt.md` e o nó do prompt não mudam. Os quatro nós de mídia do `workflow.json` e as ligações deles com "Rota" ficam byte a byte como estão. O formato das seis rotas `integrations/*` descrito em `docs/api-n8n.md` não muda.
- Dados de exemplo inventados; nenhum segredo, token, telefone ou endereço real nos documentos.
- Ao fim da fase, anote em `.spec/features/fase-2-whatsapp/ENTREGA.md` a duração da suíte e todo teste existente alterado ou removido, com o comportamento que deixou de existir.

- [ ] T31 — `docs/envio-whatsapp.md`, `docs/api-n8n.md` e `docs/dominio.md`
      Arquivos: `docs/envio-whatsapp.md`, `docs/api-n8n.md`, `docs/dominio.md`, `tests/Feature/Docs/WhatsappDocsTest.php` (novo)
      Mudança: `docs/envio-whatsapp.md` — credenciais informadas na tela de cada empresa; sem a variável do token no `.env`; a tela, o webhook `/webhooks/whatsapp`, "Testar conexão" e "Buscar da Meta"; avisos de entrega pelo webhook da empresa; marca nova do Chat. `docs/api-n8n.md` — o fluxo começa com o produto acionando o n8n; `POST /whatsapp/inbound` continua descrita, sem mudança de formato, com a nota de que o fluxo deixou de usá-la; sai a linha do token da tabela de variáveis; entra o webhook da empresa ou o apontamento para onde está descrito; duplicada não aciona a IA de novo. `docs/dominio.md` — só a frase da linha 120 sobre "sem token".
      Cobre: RF-56, RF-57, CT-01, RNF-06
      Acceptance criteria: `docs/envio-whatsapp.md` não instrui a pôr o token no `.env`, descreve a tela, o webhook da empresa e "Testar conexão" e não afirma que o n8n repassa os avisos de entrega; `docs/api-n8n.md` traz as quatro mudanças e os mesmos caminhos e formatos das seis rotas; o caminho `/webhooks/whatsapp` está registrado em documento.
      Testes: `tests/Feature/Docs/WhatsappDocsTest.php` — as afirmações acima sobre os três documentos (o nome da variável montado por concatenação).
- [ ] T32 — Fluxo do n8n sem o webhook da Meta (só nos documentos)
      Arquivos: `docs/ia/workflow.json`, `docs/ia/workflow.md`, `tests/Feature/Docs/AiWorkflowJsonTest.php`
      Mudança: no `workflow.json` saem "Webhook Meta (verificação)", "Webhook Meta (mensagens)", "Inbound" e os nós que só existiam para eles ("Configuração (verificação)", "Responder verificação", "Extrair value", "Filtro"), com as ligações; a única entrada é o webhook que confere o segredo da plataforma; "Configuração" perde `app_url` e toda chamada à API usa o `company_url` do corpo; nós de mídia, agrupamento, teto e descarte de resposta atrasada ficam como estão; a credencial `Meta WhatsApp (Bearer)` continua. `docs/ia/workflow.md` descreve essas regras, a limitação até a fase 3, o passo de operação de desligar "atendida pela IA" na etapa, o acionamento por job com até 3 tentativas (10 s e 30 s) e que duplicada não aciona a IA de novo.
      Cobre: RF-58, RF-59, RF-60
      Acceptance criteria: no `workflow.json` não existe nó de webhook da Meta nem nó que chame `/api/integrations/whatsapp/inbound`; nenhum nó lê endereço de API de campo de configuração; os quatro nós de mídia e as ligações com "Rota" são os mesmos de antes; o JSON continua válido, com nomes e ids únicos e todo alvo de ligação presente; `docs/ia/prompt.md` não aparece no diff; `docs/ia/workflow.md` traz a limitação, o passo de operação, o job com 3 tentativas e a regra da duplicada.
      Testes: `AiWorkflowJsonTest.php` — os testes das linhas 48, 183, 402 e 412 com as afirmações novas e o retrato dos nós de mídia; os das linhas 96, 383, 428, 448, 473 e 494 ajustados só no necessário (cada teste alterado listado em `ENTREGA.md`); o teste do prompt sem mudança.

## Phase 13: Documentação de agentes e entrega

Antes de implementar, leia:
1. `.spec/features/fase-2-whatsapp/SPEC.md` — requisitos RIGID que esta fase cobre
2. `.spec/features/fase-2-whatsapp/PLAN.md` — decomposição completa, dependências e riscos

Regras desta execução (do dono; sem exceção):
- Portões pelo Sail, verdes ao fim de cada tarefa e antes de todo commit: `vendor/bin/sail test --compact`; `vendor/bin/sail bin phpstan analyse --no-progress`; `vendor/bin/sail bin pint --dirty --format agent`. Nunca PHP no host. `npm run build` (no host) uma última vez.
- Nunca rodar `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` por tinker, MCP ou SQL direto, nem `docker compose down -v`. Não rodar `sail artisan migrate`, `tenants:create`, `tenants:settings`, `tenants:each`, `tenants:migrate` nem seeder no ambiente local.
- Os "Passos do dono" são escritos em `ENTREGA.md` para ele rodar; nenhum deles é executado aqui, inclusive `sail artisan migrate`, os `DROP DATABASE` das empresas de exemplo, o `migrate:fresh --seed` e a publicação do fluxo.
- No `CLAUDE.md`, a seção "Regras absolutas" não é tocada: confira o `git diff` antes do commit; qualquer linha alterada nela reprova a tarefa.
- Commit só na branch `feature/fase-2-whatsapp`; nunca `merge`, nunca `push`, nunca na `main`. Pare no último commit local.
- Nunca ler o `.env`; nunca acessar produção; nada no n8n; nenhuma chamada real à Meta.
- Sem `ignoreErrors` nem baseline no PHPStan. Use os nomes fixados no PLAN.md.

- [ ] T33 — `CLAUDE.md`, `AGENTS.md` e `docs/agents/`
      Arquivos: `CLAUDE.md`, `AGENTS.md`, `docs/agents/project_overview.md`, `docs/agents/architecture.md`, `docs/agents/tech_stack.md`, `docs/agents/domain_rules.md`, `docs/agents/api_contracts.md`, `docs/agents/data_model.md`, `docs/agents/dependencies.md`, `docs/agents/coding_guidelines.md`, `tests/Feature/Docs/AgentDocsTest.php`
      Mudança: atualizar à mão o que deixou de ser verdade (token único no `.env`, entrada das mensagens só pelo n8n, banco central com cinco tabelas, oito permissões, três grupos de navegação) e descrever as configurações novas da empresa, a tela e o tutorial, a permissão `configurar_whatsapp`, o webhook `/webhooks/whatsapp`, o job `TriggerAiReply`, a tabela central `whatsapp_number_owners`, as Actions de `app/Actions/Whatsapp/`, `/up` em qualquer host e as travas de 5 e 15 minutos. No `CLAUDE.md`: "Empresas", "Ambiente", padrão 1 e "Fora de escopo" (saem "WhatsApp por empresa" e a tela de configurações do WhatsApp). `docs/agents/` e `AGENTS.md` mantêm o aviso do `/ai-context`.
      Cobre: RF-61, RF-62
      Acceptance criteria: o `CLAUDE.md` não afirma que o token continua no `.env` igual para todas as empresas; o `git diff` da seção "Regras absolutas" é vazio; `AGENTS.md` e `docs/agents/` não afirmam que sem o token do `.env` nada é enviado nem que a Meta fala com o n8n; os testes das linhas 149 e 205 de `AgentDocsTest.php` passam sem mudança.
      Testes: `tests/Feature/Docs/AgentDocsTest.php` — casos novos: afirmações vencidas ausentes e a tela, o webhook da empresa e a tabela central presentes nos três conjuntos.
- [ ] T34 — Entrega final ao dono
      Arquivos: `.spec/features/fase-2-whatsapp/ENTREGA.md`
      Mudança: fechar `ENTREGA.md` com a duração final da suíte contra a linha de base de T01, a lista completa de testes alterados ou removidos com o comportamento que deixou de existir (conferida contra a lista do RF-65), os "Passos do dono" copiados do PLAN.md (branch, `.env` sem o token, `sail artisan migrate`, recriação do ambiente local, credenciais na tela, publicação do fluxo e produção) e a confirmação de que nada foi publicado ou lido no n8n, de que a Meta não foi chamada e de que nenhuma captura de tela entrou no diff. Rodar os três portões e `npm run build` uma última vez e parar no último commit local.
      Cobre: RF-65, RF-60, RNF-01, RNF-06, RNF-07, RNF-09, UI-08
      Acceptance criteria: `ENTREGA.md` traz a duração final ao lado da linha de base, a lista de testes alterados e os "Passos do dono" completos; os três portões e `npm run build` passam; nenhum comando dos "Passos do dono" foi executado; nenhum `merge` nem `push` foi feito.
      Testes: os três portões e `npm run build` verdes; conferência do conteúdo de `ENTREGA.md`.
