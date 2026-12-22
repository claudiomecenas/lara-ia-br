# Registro de entrega: fase 4 (IA por empresa)

Diário de quem executa o plano (`PLAN.md`). Cada fase do `PHASES.md` acrescenta a sua parte.

## Linha de base

Medida na tarefa T01, em 2026-12-22, antes de qualquer mudança de código, na branch `feature/fase-4-ia-por-empresa` (commit `c9a3c22`, árvore limpa), com `vendor/bin/sail test --compact`.

| Medida | Valor |
|---|---|
| Resultado | verde: 3.288 passaram, 0 falharam |
| Testes | 3.288 |
| Afirmações | 15.657 |
| Duração informada pelo Pest | 846,7 s (14 min 7 s) |
| Duração de relógio do comando | 14 min 9 s (848,6 s) |
| Arquivos PHP em `tests/` | 295 (igual à contagem da SPEC) |
| `docs/ia/prompt.md` | 38.576 caracteres (contagem de caracteres Unicode, a mesma do `mb_strlen`) |

A última rodada registrada na fase 3 levou 542,25 s com 3.287 testes. A diferença de duração já existia antes desta fase e não foi investigada; a comparação das próximas fases é contra os 846,7 s medidos aqui.

## Duração por fase

| Fase | Testes | Duração da suíte | Diferença contra a linha de base |
|---|---|---|---|
| Linha de base (T01) | 3.288 | 846,7 s | — |
| Fase 1 (T01 a T04) | a preencher | a preencher com o portão 2 do ralph | a preencher |
| Fase 2 (T05 a T07) | a preencher | a preencher com o portão 2 do ralph | a preencher |

Nota da fase 1: a suíte inteira rodou uma vez na sessão, para a linha de base. Depois das mudanças ela **não** rodou de novo: a instrução do orquestrador (ralph) proíbe, porque o portão 2 dele a roda logo depois da sessão, antes do commit da fase; a duração sai de lá. Rodaram juntos os arquivos da fase e os que cobrem o código alterado (`tests/Feature/Config`, `Docs`, `Console` e `Api` inteiros, os de configuração, conversa, quadro, Simulador, resumo e sinos, e onze arquivos de `tests/Tenancy`, com `IsolationMatrixTest`, `WhatsappIsolationMatrixTest` e `ScheduleIsolationTest`): 692 testes, 4.904 afirmações, todos verdes em 152,8 s. PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0.

Decisões de construção da fase 1, além do plano:

- O `search-docs` do Boost não estava conectado (o servidor MCP não subiu). Nenhuma API nova do Filament ou do Livewire foi usada.
- `aiConfiguration()` lê todas as chaves numa consulta só e `setAiConfiguration()` grava todas num único `upsert`: entra tudo ou nada.
- Horas de silêncio e minutos do aviso gravados fora dos limites do RF-05 contam como ilegíveis e valem o padrão; nome e horário em branco também. Assim um `0` gravado por engano não fecha conversas em massa. Do estilo, só a parte ilegível volta ao padrão.
- Os campos de `AiConfiguration` são `enabled`, `name`, `segment`, `tone`, `address`, `emoji`, `length`, `functions`, `handoffStageId`, `companyText`, `businessHours`, `googleReviewsUrl`, `silenceHours`, `replyAlertMinutes` e `replyAlertEmails` (texto separado por vírgula). São também as chaves de `useAiConfiguration([...])`.
- `MessageFactory` e `DemoSeeder` também liam `services.n8n.ai_name` e passaram a ler a configuração da empresa. O `DemoSeeder` lê o nome dentro de cada empresa que cria, então as empresas de exemplo nascem com a IA chamada `IA`.
- A lista de conversas lê o nome da IA uma vez por tabela, e não uma vez por linha.
- `docs/`, `AGENTS.md` e `CLAUDE.md` ainda citam `N8N_AI_NAME`, `AI_*` e `services.n8n.ai_name`; o plano os atualiza em T22 e T24.

Nota da fase 2: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram juntos os arquivos da fase e os que cobrem o código alterado (`tests/Feature/Api`, `Config`, `Docs`, `Database`, `Http` e `Tenancy` inteiros, os do cliente do n8n e do acionamento, e os de `tests/Tenancy` sobre API, webhook, esquema, cache e as matrizes): 559 testes em 101,4 s, com 558 verdes. A única falha foi a auditoria de `RepositoryAuditTest.php`, que exige `Http::fake(` no arquivo que chama o n8n; `TriggerAiReplyTest.php` foi ajustado e os dois arquivos rodaram de novo, verdes. PHPStan com 0 erros e Pint sem ajuste.

Decisões de construção da fase 2, além do plano:

- O `search-docs` do Boost continua sem conexão. Nenhuma API que mude entre versões do Laravel foi usada.
- Requisição que traz `X-Ai-Access-Key` é julgada só pela chave: vazia ou inválida responde 401, mesmo com o segredo certo ao lado. Conversa que não existe também responde 401, e não 404.
- A chave vale também na empresa que não tem segredo da API; sem o cabeçalho, essa empresa continua respondendo 404.
- A chave tem FK para a conversa. Se a conversa for apagada entre o despacho do job e a chamada, a emissão falha com erro de banco e o n8n não é acionado (antes ele era chamado e recebia 404 da API).
- Até o dono rodar `tenants:migrate`, todo acionamento da IA nas empresas já criadas falha, porque a tabela `ai_access_keys` não existe nelas. A migration tem de ser aplicada junto do código.

## Testes alterados ou removidos

### Fase 1

Removido:

- `tests/Feature/Config/AiNameTest.php` (1 teste, 3 casos): provava que `N8N_AI_NAME` ausente, vazio ou só com espaços valia `IA`. A variável deixou de existir (RF-04). O padrão `IA`, inclusive com o nome em branco, passou a ser provado por `tests/Feature/Support/TenantSettingsAiTest.php`.

Com afirmação alterada:

- `tests/Feature/Models/ConversationAiClosureTest.php`: afirmava `config('services.ai.silence_hours')` igual a 24; a chave deixou de existir e ele afirma o mesmo 24 em `AiConfiguration::defaults()`.
- `tests/Tenancy/TimezoneIsolationTest.php`: afirmava que o bloco `ai` de `config/services.php` não tinha `timezone`; o bloco inteiro saiu e ele afirma que `ai` não existe. Não estava na lista do plano.
- `tests/Feature/Filament/ConversationResourceTest.php` e `tests/Feature/Policies/ExportContactsPermissionTest.php`: o valor esperado do nome da IA vem de `AiSettings::name()`, e não de `config()`. Não estavam na lista do plano.

Só com a preparação trocada (`config([...])` por `useAiConfiguration([...])`), sem mudar o que afirmam:

- `tests/Feature/Actions/MarkAiReplyFailedTest.php`
- `tests/Feature/Actions/RequestAiReplyTest.php`
- `tests/Feature/Actions/SuggestConversationSummaryTest.php`
- `tests/Feature/Api/Integrations/AiFallbackTest.php`
- `tests/Feature/Api/Integrations/AiMessageBudgetTest.php`
- `tests/Feature/Api/Integrations/AiMessagesTest.php`
- `tests/Feature/Api/Integrations/CloseByAiTest.php`
- `tests/Feature/Api/Integrations/ConversationShowTest.php`
- `tests/Feature/Api/Integrations/HandoffTest.php`
- `tests/Feature/Api/Integrations/InboundTest.php`
- `tests/Feature/Api/Integrations/SimulationVisibilityTest.php`
- `tests/Feature/Console/WatchAiRepliesTest.php` (o caso "sem valor", que era `null` na config, virou texto vazio, que é como a empresa grava "sem e-mails")
- `tests/Feature/Filament/AiKnowledgeResourceTest.php`
- `tests/Feature/Filament/AiSimulatorPageTest.php`
- `tests/Feature/Filament/AtendimentoTeamViewTest.php` (não estava na lista do plano)
- `tests/Feature/Livewire/AiReplyFailuresBellTest.php`
- `tests/Feature/Livewire/Chat/RequestAiReplyButtonTest.php`
- `tests/Feature/Livewire/Simulator/SimulationThreadTest.php`
- `tests/Feature/Models/ConversationAiReplyFailureTest.php`
- `tests/Tenancy/DemoSeederTest.php` (as empresas só existem depois do seeder, então o nome é gravado por um ouvinte do teste sempre que uma empresa é iniciada)
- `tests/Tenancy/IntegrationsApiIsolationTest.php`
- `tests/Tenancy/TenantLinksTest.php`

### Fase 2

Nenhum teste foi removido.

Com afirmação alterada:

- `tests/Feature/Database/ConsolidatedSchemaTest.php`: a lista de tabelas de empresa ganhou `ai_access_keys`.
- `tests/Feature/Config/PlatformAuditTest.php`: o retrato das migrations de empresa ganhou `2026_12_19_101800_create_ai_access_keys_table.php`.
- `tests/Tenancy/N8nCallTest.php`, `tests/Feature/Services/N8nClientTest.php` e `tests/Tenancy/WhatsappWebhookIsolationTest.php`: afirmavam que o corpo do acionamento tinha só `conversation_id`, `message_id` e `company_url`; agora ele tem também `access_key`. Os dois primeiros usavam ids de conversa inventados e passaram a criar a conversa, porque a chave é presa a ela. Os dois últimos não estavam na lista do plano.

Só com casos novos: `tests/Feature/Jobs/TriggerAiReplyTest.php`. `tests/Pest.php` ganhou o helper `aiAccessKeyFor()`. `SecretTest.php` e `IntegrationsApiIsolationTest.php` passaram sem mudança.

## Entrega do motor (fase 9)

A preencher em T24.

## Tamanho do prompt (RNF-04)

Base: `docs/ia/prompt.md` tinha 38.576 caracteres em 2026-12-22, antes de ser reescrito em T22. O teto do RNF-04 é esse número mais o limite do texto da empresa (6.000), ou seja, 44.576 caracteres. A medida do prompt montado entra em T30.

## Passos do dono

A preencher em T24 e T31, a partir de "Passos do dono" do `PLAN.md`. Nenhum desses comandos é rodado por quem executa.
