# Registro de entrega — fase 2 (WhatsApp por empresa)

Diário de quem executa o plano (`PLAN.md`). Cada fase do `PHASES.md` acrescenta a sua parte; a tarefa T34 fecha o arquivo.

## Linha de base

Medida na tarefa T01, em 2026-12-20, antes de qualquer mudança de código, na branch `feature/fase-2-whatsapp` (commit `c2cb592`, árvore limpa), com `vendor/bin/sail test --compact`.

| Medida | Valor |
|---|---|
| Resultado | verde: 2.682 passaram, 0 falharam |
| Testes | 2.682 |
| Afirmações | 11.871 |
| Duração informada pelo Pest | 706,2 s |
| Duração de relógio do comando | 11 min 49 s (709 s) |
| Arquivos PHP em `tests/` | 243 |

Referência conhecida antes desta medição: 2.682 testes em 733 s, já acima do teto de 670 s da fase 1. Nesta fase não há teto que reprove: a duração de cada fase é só comparada com esta linha de base (RNF-09).

## Duração por fase

| Fase | Testes | Duração da suíte | Diferença contra a linha de base |
|---|---|---|---|
| Linha de base (T01) | 2.682 | 706,2 s | — |
| Fase 1 (T01 a T03) | 2.690 esperados (saldo de +8: em `HostRoutingTest.php` os 2 testes novos somam 9 casos e `pathsOfEverySurface()` sem `/up` tira 2 casos de dataset; `ScheduleTest.php` ganha 1) | não medida dentro da sessão (ver nota) | a anotar a partir do portão 2 do ralph |
| Fase 2 (T04 a T06) | 2.760 esperados (saldo de +70: `SettingPolicyTest.php` 8, `InitialContentTest.php` +1, `UserRoleTest.php` +2, `TenantSettingsWhatsappTest.php` 25, `WhatsappCredentialsIsolationTest.php` 3, `SaveWhatsappCredentialsTest.php` 21, `WhatsappVerifyTokenTest.php` 10) | não medida dentro da sessão (ver nota) | a anotar a partir do portão 2 do ralph |
| Fase 3 (T07 a T09) | 2.795 esperados (saldo de +35: `TenantWhatsappCloudApiTest.php` 14, `WhatsappTokenAuditTest.php` 6, `WhatsappTokenIsolationTest.php` 11, `DeliverWhatsappMessageTest.php` +3, `ProcessInboundMediaTest.php` +1) | não medida dentro da sessão (ver nota) | a anotar a partir do portão 2 do ralph |
| Fase 4 (T10 e T11) | 2.826 esperados (saldo de +31: `MetaWebhookVerificationTest.php` 9, `MetaWebhookSignatureTest.php` 12, `MetaWebhookReceivingTest.php` 4, `WhatsappWebhookIsolationTest.php` 6) | não medida dentro da sessão (ver nota) | a anotar a partir do portão 2 do ralph |
| Fase 5 (T12 a T14) | 2.845 esperados (saldo de +19: `MetaWebhookReceivingTest.php` +12, sendo 5 testes e 7 casos do dataset de corpo estranho; `WhatsappWebhookIsolationTest.php` +1; `MetaWebhookFailureTest.php` 3; `MetaWebhookLimitsTest.php` 3) | não medida dentro da sessão (ver nota) | a anotar a partir do portão 2 do ralph |

Nota da fase 1: a suíte completa rodou uma vez nesta sessão, para a linha de base. Depois das mudanças rodaram só os arquivos tocados pela fase e os que cobrem o código alterado (`tests/Tenancy/HostRoutingTest.php`, `tests/Feature/Console/ScheduleTest.php`, `HarvestContactEmailsTest.php`, `WatchAiRepliesTest.php`, `tests/Tenancy/TimezoneIsolationTest.php`: 74 testes, todos verdes), mais PHPStan (0 erros) e Pint (sem ajuste). A instrução do orquestrador (ralph) proíbe rodar a suíte completa de novo dentro da sessão, porque o portão 2 dele a roda logo depois; a duração da suíte ao fim desta fase é a que o portão 2 informar e não está registrada aqui.

Nota da fase 2: pela mesma instrução do orquestrador, a suíte completa não rodou dentro da sessão. Rodaram juntos os arquivos criados pela fase e os que cobrem o código alterado (`tests/Feature/Policies`, `tests/Feature/Enums`, `InitialContentTest.php`, `TenantSettingsTest.php`, `TenantSettingsWhatsappTest.php`, `RoleHierarchyTest.php`, `tests/Feature/Actions/Whatsapp`, `ConsolidatedSchemaTest.php`, `RepositoryAuditTest.php`, `RoleResourceTest.php`, `WhatsappNumberResourceTest.php` e, em `tests/Tenancy`, `WhatsappCredentialsIsolationTest.php`, `SettingsIsolationTest.php`, `CreateTenantTest.php`, `CreateTenantCommandTest.php`, `TenantSettingsCommandTest.php`, `CacheIsolationTest.php`, `IsolationMatrixTest.php`): 265 testes, 1.993 afirmações, todos verdes em 43,6 s. PHPStan com 0 erros e Pint sem ajuste. Nenhum teste novo cria banco. A duração da suíte ao fim desta fase é a que o portão 2 informar.

Decisão de construção da fase 2, além do plano: os quatro `set...()` novos de `TenantSettings` recusam texto vazio com `InvalidArgumentException` (a mensagem cita só a chave, nunca o valor). Assim não existe caminho, nem por engano de quem chama, que apague ou esvazie uma credencial (RF-04). `SaveWhatsappCredentials` tira os espaços das pontas dos três valores e grava os três numa transação só.

Nota da fase 3: pela mesma instrução do orquestrador, a suíte completa não rodou dentro da sessão. Rodaram juntos os arquivos criados pela fase e os que cobrem o código alterado: `tests/Feature/Services`, `tests/Feature/Config`, `tests/Feature/Jobs`, `tests/Feature/Actions`, `tests/Feature/Livewire/Chat`, `tests/Feature/Support` e, em `tests/Tenancy`, `WhatsappTokenIsolationTest.php`, `WhatsappCredentialsIsolationTest.php`, `QueueIsolationTest.php`, `FilesIsolationTest.php`, `IsolationMatrixTest.php` e `SettingsIsolationTest.php` (1.387 testes, 5.705 afirmações, todos verdes em 228,7 s); depois `tests/Feature/Api`, `tests/Feature/Docs`, `tests/Feature/Http` e `tests/Feature/View` (230 testes, 1.570 afirmações, todos verdes em 23,2 s). PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0. Nenhum teste novo cria banco. A duração da suíte ao fim desta fase é a que o portão 2 informar.

Decisões de construção da fase 3, além do plano:

- A constante da chave do token em `TenantSettings` (criada na fase 2 com o mesmo nome da variável de ambiente que sai) passou a se chamar `WHATSAPP_ACCESS_TOKEN`. O valor (`whatsapp_token`, a chave gravada na tabela `settings`) não mudou, nenhum dado gravado muda e nenhum teste a usava pelo nome. Sem isso a busca do RF-34 em `app/` não chegaria a zero.
- `TenantWhatsappCloudApi` não tem nenhuma propriedade: lê o token e a versão da Graph API a cada chamada. Os dois jobs não precisaram de mudança (T08): o cliente injetado no `handle()` já lê o token da empresa do job na execução.
- Recusa do token (RF-36 e o teste pedido no plano, "motivo em português"): quando a Meta responde 401, o texto que vira exceção em `GraphWhatsappCloudApi` passa a ser `A Meta recusou o token de acesso desta empresa (Configurações → WhatsApp): <motivo da Meta>`, com o token trocado por `***`. Nas outras respostas o motivo da Meta segue como era, só com a limpeza do token. A limpeza vale também para falha de conexão; nesse caso, se o texto da falha original trouxer o token, ela deixa de ir como exceção anterior (para não chegar ao log por esse caminho).
- O texto de `UnconfiguredWhatsappCloudApi` ficou numa constante (`MESSAGE`). As mensagens `WhatsApp não configurado neste ambiente` de `SendTemplateMessage` e `SwitchConversationNumber` não foram tocadas: não estão no escopo de T07 a T09.
- Fora dos lugares da busca do RF-34, o nome da variável antiga e a marca antiga do Chat continuam em documentos (`CLAUDE.md`, `docs/envio-whatsapp.md` e outros de `docs/`): ficam para a tarefa de documentos do plano.

Nota da fase 4: pela mesma instrução do orquestrador, a suíte completa não rodou dentro da sessão. Rodaram juntos os arquivos criados pela fase e os que cobrem o código alterado (`bootstrap/app.php`, `tests/Pest.php`, a rota antiga de recebimento): `tests/Feature/Http`, `tests/Feature/Api/Integrations`, `tests/Feature/Config`, `tests/Feature/Actions/Whatsapp` e, em `tests/Tenancy`, `WhatsappWebhookIsolationTest.php`, `HostRoutingTest.php`, `SessionIsolationTest.php`, `FilesIsolationTest.php`, `IntegrationsApiIsolationTest.php` e `IsolationMatrixTest.php` (363 testes, 2.456 afirmações, todos verdes em 95,3 s). PHPStan com 0 erros e Pint sem ajuste. Nenhum teste novo cria banco. A duração da suíte ao fim desta fase é a que o portão 2 informar.

Decisões de construção da fase 4, além do plano:

- O `POST` do webhook é registrado com o mesmo caminho e sem nome próprio: `route('webhooks.whatsapp')` serve aos dois métodos, como pede o plano. A ordem dos middlewares é `tenant` e depois `meta.signature`, então o domínio central e o subdomínio desconhecido respondem 404 antes de qualquer leitura de configuração.
- `VerifyMetaSignature` aceita o hexadecimal da assinatura em maiúsculas ou minúsculas (o padrão do `openapi.yaml` é `[0-9a-fA-F]{64}`) e o compara em minúsculas com `hash_equals`. Empresa sem segredo do aplicativo responde pelo `abort(404)`, a mesma página de 404 de qualquer rota de empresa fora do `api/*`.
- `ConfirmMetaWebhookSubscription` trata código vazio como ausente e marca o parâmetro do código com `#[SensitiveParameter]`.
- `HandleMetaWebhook` já descarta, sem gravar, corpo que não é JSON, JSON que não é objeto, `object` diferente de `whatsapp_business_account` e envelope sem `entry`; os testes dessas regras são os da T12, na fase seguinte. `MetaWebhookOutcome` já tem os dois campos do plano (`failed` e `triggeredConversations`), por enquanto sempre `false` e vazio: quem os preenche são a T13 e a T15.
- Nos testes, uma conversa nova grava também a mensagem de sistema da abertura (sem id da Meta). Por isso as contagens de isolamento olham só as mensagens com `wamid`; a comparação com a rota antiga compara todas, inclusive essa.

Nota da fase 5: pela mesma instrução do orquestrador, a suíte completa não rodou dentro da sessão. Rodaram juntos os arquivos criados pela fase e os que cobrem o código alterado (`HandleMetaWebhook`, o controller do webhook e a rota): `tests/Feature/Http`, `tests/Feature/Api/Integrations`, `tests/Feature/Actions/ReceiveWhatsappMessageTest.php`, `tests/Feature/Config`, `tests/Feature/Actions/Whatsapp` e, em `tests/Tenancy`, `WhatsappWebhookIsolationTest.php`, `IntegrationsApiIsolationTest.php`, `FilesIsolationTest.php`, `IsolationMatrixTest.php` e `HostRoutingTest.php` (413 testes, 2.835 afirmações, todos verdes em 100,9 s). PHPStan com 0 erros e Pint sem ajuste. Nenhum teste novo cria banco. A duração da suíte ao fim desta fase é a que o portão 2 informar.

Decisões de construção da fase 5, além do plano:

- T12 e T14 não pediram código: as regras do lote já estavam na `HandleMetaWebhook` desde a fase 4 e a rota já estava fora do grupo `api`. Os testes novos passaram de primeira. Para conferir que eles pegam uma regressão, foram feitas duas mutações temporárias, desfeitas logo depois: sem a conferência de `object`, o caso "evento de outro produto da Meta" falha; com `throttle:integrations` na rota do webhook, o teste das 301 requisições falha.
- O dataset de corpo estranho tem 7 casos: não é JSON, corpo vazio, JSON texto, JSON lista, `object` de outro produto, envelope sem `entry` e `entry` que não é lista de objetos.
- A linha de log da falha (T13) é `Webhook da Meta: item do lote falhou por erro inesperado` (constante `HandleMetaWebhook::FAILURE_LOG`), com o contexto `meta_id` e `exception_class`. A mensagem da exceção fica de fora, porque pode trazer o conteúdo. A falha não vai a `report()`, pelo mesmo motivo.
- Os avisos de entrega vão a `RecordWhatsappStatuses::handle()` um por chamada, cada um no seu `try`. `RecordWhatsappStatuses` e `ReceiveWhatsappMessage` não mudaram.
- As duas classes de teste que falham de propósito (`ReceiveWhatsappMessageFailingOnOneId` e `RecordWhatsappStatusesFailingOnOneId`) estão no próprio `MetaWebhookFailureTest.php`, estendem as Actions reais e são postas no contêiner por `app()->instance`.
- No teste de isolamento da mídia, a mídia é um documento PDF e não uma imagem, para o arquivo gravado ser byte a byte o que o fake da Meta devolve, sem passar pela compressão de imagem. A raiz da empresa é montada no próprio teste, porque a função `companyRoot()` de `FilesIsolationTest.php` não existe quando o arquivo roda sozinho.

## Testes alterados ou removidos

Todo teste existente alterado ou removido, com o comportamento que deixou de existir (RF-65).

| Tarefa | Teste | Mudança | Comportamento que deixou de existir |
|---|---|---|---|
| T02 | `tests/Tenancy/HostRoutingTest.php`, lista `pathsOfEverySurface()` (alimenta "a subdomain of no company answers 404 on every path" e "the subdomain of a company that is not ready answers 404 on every path") | a lista deixou de trazer `/up` (e o comentário dela passou a dizer que a sonda é a exceção); nenhuma afirmação mudou | `/up` respondia 404 em subdomínio desconhecido e no subdomínio de empresa não pronta; agora responde 200 em qualquer host, sem empresa iniciada (RF-63) |
| T04 | `tests/Feature/Support/InitialContentTest.php`, "creates permissions and system roles with their permissions" | a lista esperada de nomes de permissão ganhou `configurar_whatsapp` (9 nomes em vez de 8) | o conteúdo inicial instalava 8 permissões; agora instala 9 (RF-07, CT-06). Os 8 nomes antigos continuam na lista, iguais |
| T04 | `tests/Feature/Support/InitialContentTest.php`, "is idempotent" | a contagem de permissões depois de instalar duas vezes passou de 8 para 9 | o mesmo: havia 8 permissões instaladas |
| T04 | `tests/Feature/Enums/UserRoleTest.php`, "maps labels, levels and initial permissions" | a lista esperada de `UserRole::Administrator->permissions()` ganhou `Permission::ConfigureWhatsapp` no fim; as outras afirmações não mudaram | o Administrador começava com 8 permissões; agora começa com 9. Gerente e Atendente não mudaram |
| T07 | `tests/Feature/Services/WhatsappCloudApiTest.php`, `beforeEach` | deixou de definir o token pela configuração da instalação; só a versão da Graph API continua definida ali. Os testes do arquivo usam o cliente construído à mão com o token `meta-token`, como antes | o token vinha de uma chave de configuração da instalação, lida do `.env` |
| T07 | `tests/Feature/Services/WhatsappCloudApiTest.php`, "binds the unconfigured client without a token and the graph client with one", agora "binds the client of the company: unconfigured without a token and the graph one with a token" | o token passa a ser gravado por `useWhatsappToken()`; a ligação afirmada é `TenantWhatsappCloudApi` nos dois casos; sem token continua afirmando que a baixa falha de forma permanente (e agora também que nada sai); com token afirma que a chamada sai com o `Bearer` da empresa | o contêiner devolvia `UnconfiguredWhatsappCloudApi` ou `GraphWhatsappCloudApi` conforme o token do ambiente, decidido na hora de resolver; agora devolve sempre o cliente por empresa, que decide a cada chamada |
| T07 | `tests/Feature/Config/EnvExampleTest.php`, "no integration key of the env example has a value" | a chave do token do WhatsApp saiu da lista de chaves de integração esperadas no `.env.example` | o `.env.example` trazia a chave do token do WhatsApp, sem valor; agora não traz (CT-10) |
| T09 | `tests/Feature/Livewire/Chat/WhatsappSendingTest.php`, "keeps the field and marks the messages as not sent while WhatsApp is off" | só o texto esperado da marca mudou, para `Não enviada: WhatsApp não configurado nesta empresa` | a marca dizia que o WhatsApp estava desligado no ambiente (RF-33) |

Nenhum teste foi removido na fase 2, na fase 3, na fase 4 nem na fase 5. Na fase 5 nenhuma afirmação de teste existente mudou: em `tests/Feature/Http/MetaWebhookReceivingTest.php` o helper `metaTextValue()` ganhou o parâmetro opcional `$phoneNumberId` (padrão igual ao valor fixo de antes, então os 4 testes da fase 4 continuam iguais), e no mesmo arquivo e em `tests/Tenancy/WhatsappWebhookIsolationTest.php` só entraram testes novos. Na fase 4 nenhum teste existente mudou: `tests/Pest.php` só ganhou os helpers `metaWebhookEnvelope()` e `signedMetaPost()`. Em `tests/Feature/Jobs/DeliverWhatsappMessageTest.php` e `tests/Feature/Jobs/ProcessInboundMediaTest.php` só entraram casos novos; os existentes não mudaram.

## Passos do dono

Comandos e ajustes que só o dono roda. Nenhum deles foi executado por quem implementa. A lista completa está na seção "Passos do dono" do `PLAN.md` e é copiada para cá na tarefa T34; as fases anotam aqui o que for aparecendo.

- Fase 1 (T01 a T03): nenhum passo do dono. Não há migration nova nem variável nova no `.env`.
- Fase 2 (T04 a T06): nenhum comando para rodar agora. Não há migration nova nem variável nova no `.env`. Um ponto para o dono decidir, já previsto nas "Open Questions" do `PLAN.md`: a permissão `configurar_whatsapp` chega pelo conteúdo inicial só às empresas criadas daqui em diante. Numa empresa que já existe (as de exemplo do ambiente local, até o dono recriar o banco, e qualquer uma criada antes do deploy), o papel Administrador fica sem ela; o Super Admin continua passando pelo `Gate::before`. Nessas empresas a permissão nem aparece na tela de papéis, porque a linha dela ainda não existe no banco. `InitialContent::installConfigureWhatsappPermission()` existe e é idempotente, mas nenhum comando a chama: instalar em empresas existentes pediria um comando pequeno rodado por `tenants:each`, sem requisito nesta SPEC.
- Fase 3 (T07 a T09): nenhum comando para rodar agora e nenhuma migration nova. Dois ajustes do dono: (1) tirar a linha do token do WhatsApp do `.env` local e, no deploy, do `.env` de produção (ela deixou de ser lida; deixá-la não muda nada, só confunde); (2) depois do deploy desta fase, nenhuma empresa envia nem baixa mídia até ter o token gravado nas configurações dela. Enquanto a tela Configurações → WhatsApp não existe (fases seguintes do plano), o único caminho de gravação é a Action `SaveWhatsappCredentials`; por isso esta fase não deve ir para produção sozinha.
- Fase 4 (T10 e T11): nenhum comando para rodar agora, nenhuma migration nova e nenhuma variável nova no `.env`. O endereço do webhook de cada empresa passa a existir em `https://<subdomínio>.<domínio do produto>/webhooks/whatsapp`; ele só aceita eventos depois que o segredo do aplicativo da empresa estiver gravado (até lá responde 404) e só confirma a assinatura na Meta com o código de verificação dela. Enquanto a tela Configurações → WhatsApp não existe, nada aponta a Meta para esse endereço: o fluxo pelo n8n continua como está.
- Fase 5 (T12 a T14): nenhum comando para rodar agora, nenhuma migration nova e nenhuma variável nova no `.env`. Mudança de comportamento: um item do lote com erro inesperado agora faz o webhook responder 500, e a Meta reenvia o lote. No log aparece `Webhook da Meta: item do lote falhou por erro inesperado`, com o id da Meta do item e a classe da exceção. Muitas linhas assim seguidas indicam um defeito no produto, não na Meta.
