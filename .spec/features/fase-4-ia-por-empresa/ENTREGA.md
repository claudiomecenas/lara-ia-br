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
| Fase 1 (T01 a T04) | 3.336 | 844,3 s | -2,4 s |
| Fase 2 (T05 a T07) | 3.361 | 867,1 s | +20,4 s |
| Fase 3 (T08 a T10) | 3.416 | 877,4 s | +30,7 s |
| Fase 4 (T11 a T13) | 3.486 | 874,7 s | +28,0 s |
| Fase 5 (T14 a T16) | 3.588 | 939,2 s (segunda rodada) | +92,5 s |
| Fase 6 (T17 a T19) | 3.664 | 660,1 s (segunda rodada; a primeira, com 1 falha, levou 685,0 s, ver nota) | -186,6 s |
| Fase 7 (T20) | 3.695 | 718,6 s | -128,1 s |
| Fase 8 (T21 e T22) | 3.715 | 671,8 s | -174,9 s |
| Fase 9 (T23 e T24) | sem registro | sem registro: o log do portão 2 foi substituído na rodada seguinte do ralph | — |
| Fase 10 (T25 e T26) | 3.799 | 738,0 s | -108,7 s |
| Fase 11 (T27 e T28) | 3.827 | 669,9 s | -176,8 s |
| Fase 12 (T29 a T31) | 3.853 | 695,7 s | -151,0 s |

Os números das fases 1 a 8 e 10 a 12 são os do portão 2 do ralph (`.phases/logs/phase-NN.test-N.log`), todos verdes na rodada indicada. A duração varia de uma rodada para outra na mesma máquina: a queda a partir da fase 6 não foi investigada.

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

Nota da fase 3: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram juntos os arquivos da fase e os que cobrem o código alterado (`tests/Feature/Api`, `Config`, `Docs`, `Models`, `Jobs`, `Console`, `Livewire/Chat` e `Livewire/Simulator` inteiros, o sino de falhas, as Actions da fase e onze arquivos de `tests/Tenancy`, com as matrizes): 1.207 testes, 6.570 afirmações, todos verdes em 359,8 s. Depois dela entrou um ajuste pequeno no reenvio (não encerrar a espera aberta por uma falha mais nova), e só os arquivos que ele toca rodaram de novo, verdes. PHPStan com 0 erros, Pint sem ajuste pendente e `npm run build` com código 0.

Decisões de construção da fase 3, além do plano:

- O `search-docs` do Boost continua sem conexão. Nenhuma API nova do Livewire ou do Laravel foi usada.
- **Resposta que chega com `wamid`:** quem manda o id da Meta já enviou a mensagem. Ela é gravada como `sent`, sem `DeliverWhatsappMessage`. Como `pending`, ficaria presa (o job não envia mensagem que já tem `wamid`) e o reenvio a mandaria ao cliente em dobro. O fluxo novo não manda `wamid`.
- **Conversa inexistente** responde 404 antes de o corpo ser conferido, porque `message_id` só vale dentro de uma conversa. Antes, corpo inválido respondia 422 primeiro.
- `StaleAiReply` não vai ao log: é um fim esperado do fluxo.
- **Falha avisada depois pela Meta:** o RF-37 vale também para o aviso `failed` que chega pelo webhook, então `RecordWhatsappStatuses` restaura a espera como o job. O arquivo não estava na lista do plano.
- A espera só volta quando a resposta que falhou é a última da IA. Se o lead já esperava por ter escrito de novo, vale a espera mais antiga, e não a hora da falha.
- **Reenvio encerra a espera** que a falha abriu; sem isso a vigia avisaria de uma resposta já entregue. Continuam a espera pela equipe (conversa já transferida) e a de uma mensagem do lead, ou de outra resposta da IA, mais nova que a reenviada.
- "Fazer a IA responder" com a última resposta em falha reenvia essa resposta mesmo que o lead tenha escrito depois dela (letra do RF-37). O lead continua esperando, e o botão chama o fluxo no pedido seguinte, passados os 2 minutos de hoje.
- `awaitingAiReplyTooLong` não precisou de ajuste. As regras de espera ficaram em `Conversation::recordAiReplyFailure()` e `recordAiReplyRetry()`.
- A situação de entrega aparece por `resources/views/components/chat/delivery-status.blade.php`, e quem pode reenviar é decidido em `conversation-thread.blade.php`; `message.blade.php` e `ConversationThread.php` não mudaram.
- `docs/api-n8n.md` e o `workflow.json` ainda descrevem o contrato antigo; o plano os atualiza em T21 e T22. **Até o fluxo novo ser publicado, o fluxo atual recebe 422 em `ai-messages`, porque não manda `message_id`:** código e fluxo têm de entrar juntos.

Ponto para o dono decidir (não alterado, fora do escopo das tarefas): `ai:close-silent` fecha a conversa cuja última mensagem é da IA há mais que as horas de silêncio, mesmo quando essa resposta falhou no envio e o lead nunca a recebeu. A vigia avisa a equipe bem antes, mas, se ninguém agir, a conversa fecha como "Sem resposta".

Nota da fase 4: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram juntos os arquivos da fase e os que cobrem o código alterado (`tests/Feature/Api`, `Support/Ai`, `Docs` e `Config` inteiros e oito arquivos de `tests/Tenancy`, com `IsolationMatrixTest`): 421 testes, 3.629 afirmações, todos verdes em 75,4 s; `ConversationWithoutStageTest.php` rodou à parte, verde. PHPStan com 0 erros e Pint sem ajuste.

Decisões de construção da fase 4, além do plano:

- O `search-docs` do Boost continua sem conexão; `Storage::size` e `Storage::get` foram conferidos na documentação do Laravel pelo Context7.
- **Mídia:** caminho fora da pasta das mensagens e arquivo que sumiu do disco também respondem 404. Imagem sem tipo gravado responde 415.
- **Preço na parte fixa:** o prompt da escola proibia a IA de citar valor. Como a venda usa o Conhecimento, a IA agora pode citar valor, mas só o que estiver no Conhecimento ou no texto da empresa.
- **Avaliações sem link:** antes a IA falava das avaliações no Google mesmo sem link. Sem link, ela agora não fala delas, porque seria um depoimento não cadastrado (RF-14).
- **Exemplos de conversa:** saíram com a escola. Ficou só um exemplo do formato JSON.
- A parte fixa vale também sem nenhuma função ligada: a IA acolhe, entende e transfere. Segmento gravado que saiu do catálogo não acrescenta nada ao prompt.
- O prompt fala em "horário local da empresa", e não mais em horário de Brasília.

Pendências para as próximas tarefas:

- **T21:** "Montar pedido" monta cada linha do `history` sem a situação de entrega. Para a regra da resposta não lida funcionar, a linha precisa trazer a marca de envio falho quando `delivery_status` for `failed`.
- **T14 (feito na fase 5):** o nome da IA e o horário também entram no prompt. A gravação deve recusar neles `{{...}}` e quebra de linha, como já recusa no texto da empresa; o montador não filtra.

Nota da fase 5: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram os arquivos da fase e os que cobrem o código alterado: `tests/Feature/Actions`, `Api`, `Jobs`, `Http`, `Support`, `Database`, `Docs`, `Config`, `Console`, `Models`, `Policies`, `Enums`, `Services` e `Broadcasting` inteiros, as telas do quadro, do Chat, do Simulador, de papéis, etapas, IA e WhatsApp, e quase todo o `tests/Tenancy`. As nove falhas da primeira rodada foram corrigidas (oito contagens de `settings` e um nome de constante que a auditoria do token proíbe) e esses arquivos rodaram de novo, verdes. Não rodaram: o restante de `tests/Feature/Filament` e `tests/Feature/Livewire`, `tests/Feature/View` e os testes do painel da plataforma. PHPStan com 0 erros e Pint sem ajuste. Nenhuma view mudou, então não houve `npm run build`.

Correção depois do portão 2 da fase 5: a primeira rodada da suíte inteira parou antes de rodar qualquer teste, porque `SaveAiSettingsTest.php` (novo) declarava a função `storedSettings()`, que já existe em `tests/Tenancy/TenantSettingsCommandTest.php`. A função nova passou a se chamar `aiCompanySettingsRows()`; o arquivo antigo não mudou. `pest --list-tests` carrega agora todos os arquivos juntos sem erro. Rodaram verdes os arquivos da fase e os que cobrem o código alterado (811 testes, 125 s) e o que tinha ficado de fora: `tests/Feature/Filament`, `Livewire`, `View`, `Tenancy` e `Rules`, `LocalTimeDisplayTest.php`, `tests/Unit` e os testes da plataforma em `tests/Tenancy` (1.174 testes, 420 s). PHPStan com 0 erros e Pint sem ajuste. A duração da suíte inteira continua a sair do portão 2.

Decisões de construção da fase 5, além do plano:

- O `search-docs` do Boost continua sem conexão. Nenhuma API que mude entre versões do Laravel foi usada.
- **Valores crus do formulário:** `AiConfiguration` só aceita enums e inteiros, então um estilo fora da lista não chega a `SaveAiSettings::handle()`. `SaveAiSettings::configurationFrom(array)` converte o que a tela manda, recusa no campo o que não cabe no tipo e mantém o gravado nos campos que não vieram. Não grava nada: T20 a usa para salvar e para a prévia. As chaves são os nomes dos campos de `AiConfiguration`, os mesmos do `field` da recusa.
- Os títulos de corte e `{{...}}` são recusados também no nome, no horário e no link, porque tudo isso entra no prompt. Os títulos são reconhecidos com outra caixa ou espaçamento. Textos são gravados sem espaço nas pontas.
- `TurnAiOn` recusa também o segmento que saiu do catálogo. As faltas de fora da configuração usam `field` próprio: `whatsapp` e `aiStage`.
- **Conversa fechada antes da transferência em massa:** o job lista as conversas quando começa. A que já estava fechada nem entra na lista e não vira falha no log; a que for fechada entre a lista e a vez dela vai ao log com o id. O job tem 3 tentativas, porque rodar de novo só pega o que ainda está com a IA.
- `Conversation::openWithAi()` (escopo novo) é a lista das conversas abertas, não simuladas e na etapa da IA; serve à contagem, ao job, à rede de segurança e à confirmação de desligar de T20.
- **IA parada e nenhuma etapa humana ativa:** a conversa nova entra na etapa da IA, para a mensagem do lead não se perder. O `TriggerAiReply` não chama o n8n e registra no log que não havia para onde transferir.
- `TriggerAiReply` confere a IA parada antes de conferir se o n8n está configurado.
- `Atendimento::move` não convertia a recusa em aviso e passou a converter; o Chat já convertia.

Ponto para o dono decidir (não alterado, porque a SPEC manda não mudar esse botão): "Fazer a IA responder" não confere se a IA está parada. Numa conversa que ainda esteja na etapa da IA nos segundos entre desligar e a transferência em massa, o botão chama o n8n.

Nota da fase 6: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram, em cinco partes, os arquivos da fase e os que cobrem o código alterado: em `tests/Tenancy`, os da IA, das empresas, da plataforma, do WhatsApp, do esquema central, da fila, da API e as matrizes; em `tests/Feature`, `Support`, `Policies`, `Config`, `Docs`, `Database`, `Jobs`, `Console`, `Actions`, `Api` e `Http` inteiros, os do Simulador, o sino novo e as telas do quadro. Foram 2.192 testes e 11.187 afirmações, todos verdes em 387,7 s. Não rodaram: o restante de `tests/Feature/Filament` e `tests/Feature/Livewire`, `tests/Feature/View` e os demais de `tests/Tenancy`. PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0 em T18 e T19.

Correção depois do portão 2: a suíte inteira teve 3.663 testes verdes e 1 falha, em `tests/Feature/Tenancy/CentralTablesTest.php`, que fixa as colunas de `tenants` e não conhecia `ai_monthly_cap`. Só o teste mudou; o código da fase ficou como estava. A suíte inteira não rodou de novo na sessão da correção: quem a roda é o portão 2.

Decisões de construção da fase 6, além do plano:

- O `search-docs` do Boost continua sem conexão. A ação de linha com formulário foi conferida na documentação do Filament 5 pelo Context7. A soma do uso é SQL direto do PostgreSQL (`insert ... on conflict do update ... returning`), porque o `upsert` do Laravel não devolve o total e exigiria uma leitura a mais.
- **Uma resposta que passa de 80% e chega a 100% de uma vez** (teto pequeno, ou teto trocado para um valor menor ou igual ao uso) grava as duas marcas e manda só o e-mail de 100%. O texto do plano, lido ao pé da letra, mandaria os dois juntos.
- As marcas, os e-mails e o despacho da transferência vão numa transação só do banco central, onde a fila também está. Se a fila falhar, as marcas voltam atrás e a resposta seguinte tenta de novo.
- **Falha ao contar o uso não chega ao n8n:** a resposta já está gravada e a caminho do cliente, então o erro vai só para o log e o `ai-messages` responde 201. Nesse caso raro, a mensagem fica sem contar.
- **Teto 0 é aceito** (a SPEC pede inteiro ≥ 0) e deixa a IA parada. `AI_MONTHLY_CAP_DEFAULT` sem valor, ou com um texto, vale 3000; `0` vale 0.
- Gravar de novo o mesmo teto não é troca: não zera as marcas nem avisa outra vez.
- Cada administrador recebe um e-mail separado, sem ver o endereço dos outros.
- "Administrador ou acima" ficou em `RoleHierarchy::isAdministratorOrAbove()` e `administratorsAndAbove()`, porque `SettingPolicy` não pode citar `UserRole` (`SettingPolicyTest.php`).
- A recusa do Simulador no teto fica no trait `ChecksMonthlyCap`, usado pelas duas Actions.
- `Trocar teto` só aparece em empresa pronta. O teto é limitado ao que a coluna guarda (2147483647).
- `tests/Pest.php` ganhou `setAiCap()` (previsto no plano) e `setAiUsage()`, que grava o uso do mês sem avaliar os limiares.

Passo do dono: as duas migrations centrais novas precisam ser aplicadas (`vendor/bin/sail artisan migrate`) antes de usar esta versão. Sem elas, conferir se a IA está parada dá erro: mensagem nova do lead, painel dos administradores e Simulador.

O ponto da fase 5 sobre "Fazer a IA responder" vale também para o teto: o botão não confere se a IA está parada.

Nota da fase 7: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram, em duas partes, o arquivo da fase e os que cobrem o código alterado ou varrem `app/Filament` e as views: a primeira teve 416 testes e 2 falhas, as duas listas fixas de telas descritas em "Testes alterados"; corrigidas, a segunda parte (com esses dois arquivos) teve 352 testes, todos verdes. PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0. A tela **não** foi conferida num navegador: só pelos testes.

Decisões de construção da fase 7, além do plano:

- O `search-docs` do Boost continua sem conexão. A ação com confirmação foi conferida na documentação do Filament 5 pelo Context7.
- Os limites não se repetem no formulário: quem valida é `SaveAiSettings`, e a recusa aparece no campo e numa notificação. As listas (segmento, funções, etapa) são conferidas também pelo Filament.
- "Ligar a IA" vale para o que está salvo, e a tela diz isso. O que falta aparece no campo quando é do formulário; credenciais do WhatsApp e etapa da IA só na notificação.
- A prévia sai pelo botão "Ver a prévia" e vive uma resposta só: some na ação seguinte, para nunca mostrar um texto que não é mais o do formulário.
- Segmento fora do catálogo ou etapa de destino que deixou de valer abrem como "não escolhido", que é como a IA já os trata. Salvar grava o campo vazio.
- "Desligar a IA" sempre pede confirmação, também sem conversa aberta com a IA.
- O uso do mês aparece para quem abre a tela (`configurar_ia`), mesmo num papel abaixo de Administrador, que não vê o sino.
- O link do Simulador só aparece para quem pode abri-lo.

Nota da fase 8: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram os arquivos da fase e os que cobrem o que mudou: `tests/Feature/Docs`, `Config`, `Api` e `Support/Ai` inteiros, `PublishAiWorkflowTest.php` e `TriggerAiReplyTest.php` (464 testes, 3.591 afirmações, todos verdes em 52,7 s). PHPStan com 0 erros e Pint sem ajuste. Nenhuma view mudou, então não houve `npm run build`.

Nada foi lido nem publicado no n8n, e **o fluxo novo nunca rodou num n8n de verdade**. Os nós de código ("Montar pedido", "Decidir", "Validar resposta") e as expressões de "Gravar resposta" e "Resposta velha?" foram executados à parte no Node, com dados inventados, e deram o esperado. O formato do erro que "Resposta velha?" lê foi conferido no código público do n8n (versão 1.100.0), não na instalação do dono: vale testar esse caso na publicação.

Decisões de construção da fase 8, além do plano:

- **`ai:publish-workflow` mudou, e não estava na lista de arquivos.** Ele copiava para cada nó a credencial que o nó de mesmo nome tem no n8n. Sem o ajuste, a publicação religaria `Atendimento (X-Integration-Secret)` aos nós da API. Agora nó sem credencial no arquivo é publicado sem nenhuma. O comando não foi rodado; só os testes, com o HTTP falso.
- **Tokens:** o fluxo soma todas as chamadas ao modelo da execução (a repetição também gasta). Na Anthropic, a entrada inclui o cache lido e gravado, como a OpenAI já conta. Turno que termina em "Handoff por falha da IA" não grava resposta, então os tokens dele não entram no uso.
- **Mídia:** o arquivo agora vem do sistema, que o baixa da Meta num job. Se o job ainda não terminou, a rota responde 404; o nó "Mídia: ler da API" tenta 3 vezes, com 3 s de intervalo, e depois segue sem o arquivo.
- **Recusa por resposta velha:** o nó novo "Resposta velha?" recebe a saída de erro de "Gravar resposta". Só `stale_reply` termina sem erro; a 409 sem `reason` (a equipe assumiu nesse instante) continua indo a "Erro".
- A linha da resposta da IA que falhou no envio leva `(envio falho)` no histórico do prompt, a pendência que a fase 4 deixou para T21.
- Os campos `whatsapp_phone_number_id` e `whatsapp_graph_version` saíram do nó "Configuração", porque nenhum nó os lê.
- O `timezone` das configurações do `workflow.json` continua `America/Sao_Paulo`: é o do próprio n8n, e nenhum nó depende dele.
- `docs/api-n8n.md` deixou de apontar para os `openapi.yaml` das fases 0 e 1 como contrato formal: eles descrevem o contrato antigo.

Pendência para T24 (fora dos arquivos de T22, não alterado): ainda descrevem o comportamento antigo

- `docs/envio-whatsapp.md`: linha 11 (a resposta da IA enviada pelo n8n e depois gravada), linha 35 (o token na credencial do n8n), linha 113 (o fluxo envia pelo número da conversa) e linha 115 ("Até a fase 3");
- `docs/dominio.md`: linha 3 (nome da IA de `services.n8n.ai_name`), linha 96 (`AI_REPLY_ALERT_*`) e linha 113 (a resposta sai pelo n8n);
- `docs/plataforma.md`: linha 72 (trocar a credencial da empresa no n8n depois de um segredo novo);
- `docs/agents/project_overview.md`: linha 54 (envio da resposta no n8n).

Ponto que já existia e não foi alterado: os três nós de incidente leem o status em `error.httpCode`. No n8n 1.100.0, a saída de erro do nó HTTP traz esse número em `error.statusCode`, então o incidente deve chegar sem o status. Conferir no primeiro teste real.

Nota da fase 9: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram juntos os arquivos da fase e os que cobrem o que mudou: `tests/Feature/Config` e `Docs` inteiros, as quatro matrizes e os nove arquivos que a matriz da IA cita (313 testes, 3.585 afirmações, todos verdes em 37,9 s). PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0. `pest --list-tests` carrega todos os arquivos juntos, sem nome de função repetido.

Decisões de construção da fase 9, além do plano:

- **Matriz:** cada teste precisa citar as duas empresas, pela propriedade (`$this->a`) ou por variável (`$this->{$nome}` com `'a'` e `'b'`). O ponto 2 aponta para o teste entre empresas; a recusa em outra conversa de `a` e a da chave vencida usam uma empresa só e ficam em `tests/Feature/Api/Integrations/AccessKeyAuthTest.php`. O ponto 1 prova nomes, textos e fusos; segmentos diferentes entram em T25, porque o catálogo só tem um.
- **Auditoria:** as buscas foram conferidas com arquivos temporários que violavam cada regra (todas acusaram) e apagados em seguida. Além do pedido, ela confere que só `RecordAiMessage` chama `AiUsageMeter::record` e que nenhuma resposta da API devolve a chave nem o hash.
- **Documentos fora da lista de arquivos de T24:** `docs/envio-whatsapp.md`, `docs/dominio.md` e `docs/plataforma.md` (a pendência anotada na fase 8) e `docs/agents/dependencies.md` e `coding_guidelines.md`, que também citavam o nome da IA do `.env`. O teste novo confere todos.
- `AGENTS.md` foi atualizado, mas **não é versionado** (`.gitignore`): a mudança existe só nesta máquina.
- O `git diff` da seção "Regras absolutas" do `CLAUDE.md` é vazio contra a `dev`. A regra 4 ainda cita as credenciais "Meta" e "segredo da integração" do workflow, que o fluxo novo não usa mais; só o dono altera essa seção.

Nota da fase 10: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram juntos os arquivos da fase e os que cobrem o que mudou: `tests/Feature/Support/Ai`, `Docs`, `Config` e `Actions/Ai` inteiros, a tela da IA, a configuração, o `GET` da conversa, `DemoSeederTest`, `AiPromptIsolationTest` e a matriz da IA (533 testes, 6.723 afirmações, todos verdes em 86,1 s). PHPStan com 0 erros e Pint sem ajuste. Nenhuma view mudou, então não houve `npm run build`.

Decisões de construção da fase 10, além do plano:

- **"Hospedagem por temporada" ficou sem o "(Airbnb)"** da lista do dono, porque a regra da fase proíbe marca nos textos. Os outros 39 nomes são os das duas listas.
- **"[completar]"** marca, no Conhecimento sugerido, o que só a empresa sabe. O prompt manda a IA tratar esse ponto como informação que ela não tem, para um item ativado sem preencher não virar fato.
- **Restrições:** cada segmento diz no catálogo quais leva (`Segment::$restrictions`). Entram logo depois do texto do segmento, com título próprio e a frase de que valem sempre. A empresa não as edita.
- Os sete segmentos de saúde e a advocacia sugerem só SDR, inclusive farmácia: a função de venda manda apresentar a opção que melhor atende a pessoa, o que bate de frente com não indicar remédio.
- Consultório médico, odontológico, psicologia e pet shop ganharam, nos cuidados do rascunho, o que fazer numa emergência: dizer que procure um serviço de emergência e transferir. Não estava na SPEC; entra na revisão jurídica.
- O catálogo é lido do disco uma vez por processo, porque agora monta 41 textos. Processo que fica de pé precisa reiniciar no deploy para ver um texto novo.
- **`DemoSeeder`:** `exemplo` ficou com "Outro segmento" e `exemplo2` com "Delivery de comida". O plano não fixa qual é qual; `exemplo` tem Conhecimento de móveis, que confundiria um pedido de comida. O nome e os contatos de `exemplo2` continuam os da loja de molduras.
- **"Testado" é a situação que a SPEC manda dar ao Delivery.** O texto dele ainda não passou por um modelo de verdade: vale testar no Simulador antes de vender.
- `docs/ia/prompt.md`, `CLAUDE.md` e `docs/agents/` ainda dizem que o catálogo só tem "Outro segmento"; o plano os atualiza em T30.

Nota da fase 11: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; a duração sai do portão 2 dele. Rodaram juntos os arquivos da fase e os que cobrem o que mudou: a tela da IA, `AiKnowledgeResourceTest` (sem mudança), `Actions/Ai`, `Support/Ai` e `Docs` inteiros, as duas auditorias, `AiPromptIsolationTest`, `AiSettingsIsolationTest` e `DemoSeederTest` (462 testes, 6.432 afirmações, todos verdes em 64,5 s). PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0 ao fim de cada tarefa. A tela não foi aberta num navegador.

Decisões de construção da fase 11, além do plano:

- **Rascunho do texto da empresa:** o catálogo não tem esse campo (não está entre os sete do RF-17). O rascunho é um só para todos os segmentos, `resources/ai/company.md`, com o nome do ramo preenchido e "[completar]" no resto; em "Outro segmento" o ramo também fica em "[completar]". Sai por `Segment::companyTextDraft()`.
- **Parte fixa do prompt:** `fixed.md` ganhou uma linha que manda tratar "[completar]", no Conhecimento ou em "A empresa", como informação que a IA não tem. "Outro segmento" não tinha essa regra, e o molde dos rascunhos só falava do Conhecimento.
- **O rascunho sem preencher conta como texto escrito:** a IA pode ser ligada com ele, e trocar de segmento de novo pede confirmação.
- **Troca de segmento:** estilo e funções mudam na hora; a confirmação vale só para o texto. Cancelar mantém o texto e o segmento novo. Nada é salvo até "Salvar".
- **Conhecimento sugerido:** usa o segmento que está no formulário, salvo ou não. O título é comparado sem diferenciar maiúsculas, como na tela de Conhecimento, e conta também item inativo ou vencido. Os itens ficam sem autor, porque a Action só recebe o segmento.
- **`ai-settings.blade.php` não mudou:** o aviso de rascunho e o botão ficam no próprio formulário.
- O `search-docs` do Boost não estava conectado. As APIs do Filament foram conferidas na documentação 5.x pelo Context7 e no código instalado (5.12.7).

Nota da fase 12: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; quem a roda é o portão 2 dele, que a rodou logo depois, verde: 3.853 testes, 21.069 afirmações, 695,65 s (`.phases/logs/phase-12.test-1.log`). Depois dessa rodada só este arquivo mudou, para anotar os números. Na sessão rodaram juntos os arquivos da fase e os que cobrem o que mudou: `tests/Feature/Docs`, `Config`, `Support/Ai` e `Actions/Ai` inteiros, as telas da IA e dos dois tutoriais, o layout do painel, `SettingPolicyTest`, as quatro matrizes, `AiPromptIsolationTest` e `AiSettingsIsolationTest` (590 testes, 7.300 afirmações, todos verdes em 71,5 s). PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0 ao fim de T29 e em T31. A página não foi aberta num navegador.

Decisões de construção da fase 12, além do plano:

- **O tutorial não tem lugar para imagem**, ao contrário do da Meta: cada passo é feito no próprio sistema, então no lugar da imagem fica o botão que leva até lá.
- Os links dos passos 1, 2, 3 e 6 caem na seção certa de Configurações → IA. As seções ganharam âncora (`situacao`, `segmento`, `estilo`, `texto-da-empresa`).
- O link do Conhecimento e o do Simulador só aparecem para quem pode abrir a tela de destino. Um papel com `configurar_ia` e sem `ensinar_ia` vê o passo 4 sem link.
- O tutorial entrou no menu, no grupo Configurações, depois de "IA".
- `docs/agents/project_overview.md` e `architecture.md` também mudaram: não estavam na lista do plano, mas citavam o catálogo de um segmento só e a lista de páginas.
- `AGENTS.md` foi atualizado, mas continua fora do git (`.gitignore`): a mudança existe só nesta máquina.
- O `git diff` da seção "Regras absolutas" do `CLAUDE.md` é vazio contra a `dev`.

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

### Fase 3

Nenhum teste foi removido.

Com afirmação ou nome alterado:

- `tests/Feature/Api/Integrations/AiMessagesTest.php`: três casos contavam todas as mensagens da conversa; como agora existe a mensagem do lead que a resposta atende, contam só as do tipo `ai`. O que provam é o mesmo.
- `tests/Feature/Actions/RecordWhatsappStatusesTest.php`: o caso "leaves the AI messages without a delivery status" mudou só de nome; vale para as respostas que o n8n enviava, gravadas sem situação de entrega.

Só com a preparação trocada (mandam `message_id`), sem mudar o que afirmam: `AiMessageBudgetTest.php`, `SimulationVisibilityTest.php` e `AccessKeyAuthTest.php` em `tests/Feature/Api/Integrations`, e `tests/Tenancy/IntegrationsApiIsolationTest.php`. Não estavam na lista do plano.

Só com casos novos: `DeliverWhatsappMessageTest.php`, `RetryMessageDeliveryTest.php`, `RequestAiReplyTest.php`, `RequestAiReplyButtonTest.php`, `ConversationShowTest.php` e `WatchAiRepliesTest.php`. `RecordMessagesTest.php` e `ConversationAiReplyFailureTest.php` passaram sem mudança.

### Fase 4

Nenhum teste foi removido.

Com afirmação ou nome alterado:

- `tests/Feature/Api/Integrations/ConversationShowTest.php`: a lista exata de campos da resposta ganhou `prompt` e `timezone`. Os campos de antes continuam. Ganhou também casos novos.
- `tests/Feature/Docs/AiWorkflowJsonTest.php`: o teste de nomes proibidos varre também `resources/ai` e mudou de nome para dizer isso.

### Fase 5

Nenhum teste foi removido.

Com afirmação alterada, porque existe a permissão nova `configurar_ia`:

- `tests/Feature/Config/PlatformAuditTest.php`: os retratos das permissões e dos papéis Administrador e Super Admin ganharam `configurar_ia`.
- `tests/Feature/Support/InitialContentTest.php` e `tests/Feature/Enums/UserRoleTest.php`: afirmavam nove permissões e a lista exata delas; agora são dez. O plano previa que o primeiro passasse sem mudança, mas ele tem a lista e a contagem escritas à mão; o segundo não estava na lista do plano.

Com a contagem ajustada, porque todo teste de `tests/Feature` começa com `ai_enabled` gravado (deixam essa chave fora da conta; o que provam é o mesmo). Não estavam na lista do plano:

- `tests/Feature/Support/TenantSettingsTest.php`
- `tests/Feature/Support/TenantSettingsWhatsappTest.php`
- `tests/Feature/Actions/Whatsapp/SaveWhatsappCredentialsTest.php`

Só com a preparação trocada: `tests/Tenancy/WhatsappWebhookIsolationTest.php` liga a IA nas empresas (`turnAiOn()`), porque empresa nova nasce com ela desligada e um dos casos prova o acionamento. O item T16 pedia o arquivo sem mudança; vale a decisão 3 do plano, e nenhuma afirmação mudou.

Só com casos novos: `SettingPolicyTest.php`, `HandoffTest.php` e `TriggerAiReplyTest.php`. `ConsolidatedSchemaTest.php`, `ReceiveWhatsappMessageTest.php`, `MoveConversationTest.php` e `IntegrationsApiIsolationTest.php` passaram sem mudança.

### Fase 6

Nenhum teste foi removido.

Com afirmação ou nome alterado:

- `tests/Tenancy/CentralSchemaTest.php`: a lista das migrations centrais ganhou as duas novas (de seis para oito) e a das tabelas centrais ganhou `ai_usages`; nas empresas, `ai_usages` não pode existir. Ganhou também o par "escrito / some no seguinte" do uso e do teto.
- `tests/Tenancy/MigrateTenantsTest.php`: a lista das tabelas centrais ganhou `ai_usages`. Não estava na lista do plano.
- `tests/Feature/Tenancy/CentralTablesTest.php`: a lista das colunas de `tenants` ganhou `ai_monthly_cap`, que aceita nulo. Não estava na lista do plano; quem acusou foi o portão 2.
- `tests/Tenancy/CompanyListTest.php`: afirmava que a lista de empresas não tinha ação nenhuma; agora a única ação de linha é `Trocar teto`. Continua sem ações em massa, de cabeçalho e de lista vazia.

Só com casos novos: `StartSimulationTest.php`, `SendSimulatedLeadMessageTest.php` e `TenantPolicyTest.php`. `PlatformIsolationMatrixTest.php` não mudou.

### Fase 7

Nenhum teste foi removido. Dois tiveram a lista esperada mudada, porque o painel ganhou uma tela; nenhum dos dois estava na lista do plano:

- `tests/Feature/Config/RepositoryAuditTest.php`: a lista das páginas do painel ganhou `AiSettings`.
- `tests/Feature/Filament/WhatsappTutorialPageTest.php`: o grupo Configurações tinha `WhatsApp` e `Tutorial da Meta`; agora tem também `IA`.

### Fase 8

As linhas são as do arquivo antes desta fase.

`tests/Feature/Docs/AiWorkflowJsonTest.php`, com o comportamento que deixou de existir:

- linha 50 (entrada única): o nó "É simulação?" existia. Agora ele, o do prompt colado, os dois de mídia da Meta e "Enviar WhatsApp" não podem existir.
- linha 101 (pular o envio na simulação): o fluxo enviava pela Meta e desviava a simulação. Agora "Tem resposta?" vai direto a "Gravar resposta", para todas.
- linha 113 (cópia do prompt igual a `prompt.md`): o prompt ficava colado num nó. Agora o fluxo lê o campo `prompt` do `GET`.
- linha 123 (campos de "Configuração"): saíram os dois campos do WhatsApp.
- linha 144 (valores do bloco `ai`): o fluxo trocava `{{ai.*}}`. Agora o prompt chega com eles trocados.
- linhas 163, 262, 275 e 370 (textos do prompt): liam o nó do prompt; leem o prompt montado por `PromptBuilder`. As frases da linha 275 e da 370 passaram a ser as da parte fixa, porque as da escola saíram.
- linha 212 (os quatro nós de mídia): o fluxo pegava a URL e baixava da Meta com `Meta WhatsApp (Bearer)`. Agora lê a rota da API. O retrato de "Mídia: anexar" não mudou.
- linha 240 (envio pelo número da conversa): o fluxo não envia mais. No lugar, o teste das três credenciais.
- linhas 248, 319, 326, 351 e 359 (textos de `prompt.md`): o arquivo não tem mais o prompt; valem para o prompt montado. A 319 e a 326 procuram as frases da parte fixa.
- linha 334 (`wamid` na gravação): não há id da Meta antes de gravar. Agora confere `message_id` e tokens.
- linha 436 (segredo da API nos nós): os nós usavam `Atendimento (X-Integration-Secret)`. Agora mandam a chave de acesso, lida só do webhook, sem credencial.
- linha 467 (endereço dos nós da API): a lista ganhou "Mídia: ler da API".
- linha 517 (fuso fixo): "Montar pedido" usava `America/Sao_Paulo`. Agora usa o `timezone` da API.
- linha 549 (guia do fluxo): afirmava a IA de uma empresa só e o fuso fixo "até a fase 3". Agora afirma um fluxo para todas, a chave e o fuso da empresa.

Passaram sem mudança, entre outras, a linha 300 (nova conferência antes de gravar), a 286 (os três cortes) e a 528 (os dois segredos nos documentos). Três testes novos: a marca `(envio falho)`, os tokens dos dois provedores e o fim sem erro de `stale_reply`.

Fora da lista do plano:

- `tests/Feature/Console/PublishAiWorkflowTest.php`: três casos usavam `Atendimento (X-Integration-Secret)` e os nós da Meta como exemplo de credencial preservada, reaproveitada ou sem par; passaram a usar as da Anthropic, da OpenAI e da plataforma. Um caso novo prova que nó sem credencial é publicado sem nenhuma.
- `tests/Feature/Docs/WhatsappDocsTest.php`: a lista de rotas de `docs/api-n8n.md` tinha seis; agora tem sete, com a de mídia.

Novo: `tests/Feature/Docs/AiContractDocsTest.php`.

### Fase 9

Nenhum teste foi removido.

Com afirmação alterada:

- `tests/Feature/Docs/AgentDocsTest.php`, "the owner guide takes the WhatsApp of the company out of the scope still to come": afirmava que "IA por empresa" estava em "Fora de escopo" do `CLAUDE.md`. A IA por empresa existe agora, então essa afirmação saiu; um caso novo afirma o contrário.

O mesmo arquivo ganhou quatro testes novos (frases retiradas, frases novas, listas de tabelas centrais e o guia do dono). Os do aviso do `/ai-context` e das quatro regras passaram sem mudança.

Novos: `tests/Tenancy/AiIsolationMatrixTest.php` e `tests/Feature/Config/AiAuditTest.php`. As matrizes das fases 1 a 3 passaram sem mudança.

### Fase 10

Nenhum teste foi removido e nenhuma afirmação existente mudou. `tests/Tenancy/AiPromptIsolationTest.php` e `tests/Tenancy/DemoSeederTest.php` ganharam um teste cada.

Novos: `SegmentCatalogTest.php`, `DeliverySegmentTest.php` e `SegmentRestrictionsTest.php`, em `tests/Feature/Support/Ai/`.

### Fase 11

Nenhum teste foi removido e nenhum comportamento deixou de existir.

- `tests/Feature/Filament/AiSettingsPageTest.php`: a lista de seções ganhou "Estilo", a de valores inválidos ganhou o tom, e entraram os casos novos.
- `tests/Feature/Support/Ai/FixedPromptTest.php`: a lista de regras protegidas ganhou a do "[completar]".

Novo: `tests/Feature/Actions/Ai/CreateSuggestedKnowledgeTest.php`.

### Fase 12

Nenhum teste foi removido e nenhum comportamento deixou de existir. Dois tiveram a lista esperada mudada, porque o painel ganhou uma tela; não estavam na lista do plano:

- `tests/Feature/Config/RepositoryAuditTest.php`: a lista das páginas do painel ganhou `AiTutorial`.
- `tests/Feature/Filament/WhatsappTutorialPageTest.php`: o grupo Configurações ganhou "Tutorial da IA".

`tests/Feature/Config/AiAuditTest.php`, criado na fase 9, passou a auditar também a página e a view do tutorial. `AgentDocsTest.php` só ganhou casos; os do aviso do `/ai-context` e das quatro regras passaram sem mudança.

Novos: `tests/Feature/Filament/AiTutorialPageTest.php` e `tests/Feature/Support/Ai/PromptSizeTest.php`.

### Conferência contra a lista do RF-56

Feita em T31, com o `git diff dev` de `tests/`: 1 arquivo removido, `AiNameTest.php`, que está na lista da SPEC. Todo arquivo de teste modificado está citado nas fases acima.

- **Previstos na SPEC (RF-56), todos aconteceram:** `AiWorkflowJsonTest.php`, `AiNameTest.php`, `CentralSchemaTest.php`, a contagem de permissões (`PlatformAuditTest.php`, `InitialContentTest.php`, `UserRoleTest.php`), `CompanyListTest.php` e `AgentDocsTest.php`.
- **Previstos em "Open Questions" do plano, todos aconteceram:** `ConsolidatedSchemaTest.php`, o retrato das migrations em `PlatformAuditTest.php`, `ConversationAiClosureTest.php` e `AiMessagesTest.php` (`RecordMessagesTest.php` não precisou mudar).
- **Fora das duas listas, com afirmação, lista esperada ou nome mudado:**
  - tabela ou coluna central nova: `MigrateTenantsTest.php` e `CentralTablesTest.php`;
  - tela nova no painel: `RepositoryAuditTest.php` e `WhatsappTutorialPageTest.php`;
  - chave de acesso no acionamento: `N8nCallTest.php`, `N8nClientTest.php` e `WhatsappWebhookIsolationTest.php`;
  - campos novos do `GET` e rota de mídia: `ConversationShowTest.php` e `WhatsappDocsTest.php`;
  - configuração fora do `.env`: `TimezoneIsolationTest.php`, `ConversationResourceTest.php` e `ExportContactsPermissionTest.php`;
  - contagem de `settings` com a IA ligada: `TenantSettingsTest.php`, `TenantSettingsWhatsappTest.php` e `SaveWhatsappCredentialsTest.php`;
  - credenciais do fluxo: `PublishAiWorkflowTest.php`;
  - só o nome do teste: `RecordWhatsappStatusesTest.php`.

Os demais só trocaram a preparação ou ganharam casos. Apoio da suíte alterado: `tests/Pest.php` (helpers), `tests/Support/InTestTenant.php` (liga a IA em cada teste de `tests/Feature`, decisão 3 do plano) e `tests/Support/TestTenants.php` (limpa também `ai_usages` e o teto próprio entre os testes).

## Entrega final (fase 12)

As 12 fases (T01 a T31) estão implementadas na branch `feature/fase-4-ia-por-empresa`. A suíte inteira rodou verde no portão 2 da fase 12. Nenhum merge nem push foi feito.

| Portão | Resultado |
|---|---|
| Suíte inteira | verde na fase 12: 3.853 testes, 695,7 s; linha de base: 3.288 testes, 846,7 s. São 565 testes a mais e 151,0 s a menos |
| Testes que tangem a fase 12 | verdes: 590 |
| PHPStan nível 7 | 0 erros, sem `ignoreErrors` nem baseline |
| Pint | sem ajuste |
| `npm run build` | código 0 |

**Tamanho do prompt:** 29.124 caracteres no pior caso, contra o limite de 44.576 (seção "Tamanho do prompt").

**Não alterados (fora do `git diff dev`):** `HandOffFromAi.php`, `CloseConversationByAi.php`, `HandleMetaWebhook.php`, `IsolationMatrixTest.php`, `WhatsappIsolationMatrixTest.php` e `PlatformIsolationMatrixTest.php`. As três matrizes estão verdes. Nenhuma dependência mudou (`composer.*` e `package*.json` iguais aos da `dev`).

**Nada rodado no ambiente local nem no n8n:** a fase 12 não rodou `migrate`, `tenants:*`, `platform:*`, seeder nem `ai:publish-workflow`, e as notas das outras fases não registram nenhum deles. O `migrate:status`, só leitura, mostra as duas migrations centrais desta feature ainda pendentes no banco local. O fluxo mudou só em `docs/ia/workflow.json`.

**Conferir antes de usar:** o fluxo novo nunca rodou num n8n de verdade; as telas Configurações → IA e Tutorial da IA não foram abertas num navegador; o texto do Delivery de comida, "testado" no catálogo por decisão da SPEC, ainda não passou por um modelo de verdade.

**Para o dono decidir:** os dois pontos listados em "Entrega do motor", abaixo, continuam abertos.

## Entrega do motor (fase 9)

Retrato do fim da fase 9; o estado final está na seção acima.

O motor (fases 1 a 9, T01 a T24) está implementado na branch `feature/fase-4-ia-por-empresa`, e a execução pode parar aqui. Falta só o portão 2 da fase 9, que roda depois desta sessão.

**O que funciona:** cada empresa configura, testa no Simulador, liga e desliga a sua IA em Configurações → IA; um fluxo só do n8n atende todas, com uma chave de acesso por acionamento; o sistema monta o prompt, entrega a mídia, grava e envia a resposta, mede o uso do mês e para a IA no teto.

**O que fica para as fases 10 a 12:** os 40 segmentos (hoje só "Outro segmento"), os campos de estilo na tela, o Conhecimento sugerido e o tutorial da IA.

**Duração da suíte:** linha de base 846,7 s com 3.288 testes; última rodada inteira (fase 8) 671,8 s com 3.715 testes, verde. A da fase 9 entra na tabela "Duração por fase".

**Testes alterados até aqui:** lista completa, por fase, em "Testes alterados ou removidos". Um arquivo foi removido, `tests/Feature/Config/AiNameTest.php`, porque o nome da IA deixou de vir do `.env`.

**Não alterados (`git diff dev` vazio):** `HandOffFromAi.php`, `CloseConversationByAi.php`, `HandleMetaWebhook.php` e as matrizes `IsolationMatrixTest.php`, `WhatsappIsolationMatrixTest.php` e `PlatformIsolationMatrixTest.php`.

**Conferir antes de usar:**

- O fluxo novo nunca rodou num n8n de verdade, e a tela Configurações → IA não foi aberta num navegador.
- Código, migrations e fluxo entram juntos: sem as migrations o acionamento da IA falha, e o fluxo antigo não funciona contra a API nova.

**Para o dono decidir** (detalhes nas notas das fases 3 e 5):

- `ai:close-silent` fecha como "Sem resposta" a conversa cuja última resposta da IA falhou no envio, se ninguém agir.
- "Fazer a IA responder" não confere se a IA está parada.

Os passos do dono estão na seção "Passos do dono", no fim deste arquivo.

## Tamanho do prompt (RNF-04)

Base: `docs/ia/prompt.md` tinha 38.576 caracteres em 2026-12-22, antes de ser reescrito em T22. O teto do RNF-04 é esse número mais o limite do texto da empresa (6.000), ou seja, 44.576 caracteres.

Medido em T30: o maior prompt do catálogo é o de **Delivery de comida**, com **29.124 caracteres**, 15.452 abaixo do teto. O segundo é o de Psicologia, com 27.262; o menor, o de "Outro segmento", com 25.271. A medida é o pior caso: texto da empresa com 6.000 caracteres, nome com 40, horário com 200, as duas funções ligadas e a combinação mais longa de estilo, sem link de avaliações. O Conhecimento e os dados da conversa, que o fluxo acrescenta, não entram. Quem confere o teto é `tests/Feature/Support/Ai/PromptSizeTest.php`.

## Passos do dono

Copiados do `PLAN.md`. Nenhum desses comandos foi rodado por quem executou.

Antes do `ralph.sh`:

1. Criar a branch a partir da `dev`: `git switch dev && git switch -c feature/fase-4-ia-por-empresa`. Versionar a pasta `.spec/features/fase-4-ia-por-empresa/` nela, se quiser o plano no histórico.
2. Conferir que os containers do Sail estão de pé (`pgsql` e `redis`).
3. Rodar `./ralph.sh .spec/features/fase-4-ia-por-empresa/PHASES.md --to 9` para só o motor, ou sem `--to` para tudo.

Depois da execução, no ambiente local:

4. Aplicar as duas migrations centrais novas: `vendor/bin/sail artisan migrate`.
5. Aplicar a migration de empresa nova (`ai_access_keys`) nas empresas locais: `vendor/bin/sail artisan tenants:migrate`.
6. `npm run build`.
7. Em cada empresa local, abrir Configurações → IA com o Super Admin (as empresas locais não têm `configurar_ia` no papel Administrador, decisão Q-07), escolher o segmento, escrever o texto, testar no Simulador. Ligar exige as credenciais do WhatsApp gravadas.
8. Publicar o fluxo novo no n8n quando quiser testar a IA de verdade: pedir ao Claude Code `ai:publish-workflow` no turno (regra absoluta 4) e depois retirar do n8n as credenciais `Atendimento (X-Integration-Secret)` e `Meta WhatsApp (Bearer)`, como descreve `docs/ia/workflow.md`.

Em produção (só o dono):

9. `php artisan migrate --force` e `php artisan tenants:migrate`; opcionalmente `AI_MONTHLY_CAP_DEFAULT` no `.env` (sem valor: 3000); retirar do `.env` de produção `N8N_AI_NAME` e as cinco `AI_*` que saíram.
10. Publicar o fluxo novo antes de ligar a IA em qualquer empresa (o fluxo antigo não funciona contra a API nova).
11. Antes de vender para saúde, farmácia, estética, pet e advocacia: revisão jurídica dos textos de `resources/ai/restrictions/`.

## Correções depois do ralph (verificação)

Feitas na verificação, cada uma com teste que falhou antes:

- `5dc1c36`: a transferência em massa não transfere nada se a IA já voltou a responder; com a IA ligada, salvar não pode esvaziar segmento, texto da empresa ou funções. `HandOffOpenAiConversationsTest.php` e o caso "accepts the limits of each field" de `SaveAiSettingsTest.php` passaram a desligar a IA na preparação; um caso de `AiSettingsPageTest.php` também.
- `b530ba4`: "Criar o Conhecimento sugerido" exige também `ensinar_ia`, grava quem criou e toma uma trava consultiva, para dois pedidos ao mesmo tempo não quebrarem no título único nem passarem do limite.
- Decisões do dono (2026-12-22) sobre os pontos abertos: "Fazer a IA responder" com a IA parada só reenvia a resposta que falhou e não chama o n8n; `OpenConversation` recusa abrir conversa na etapa da IA com ela parada; `ai:close-silent` não fecha a conversa cuja última resposta da IA está com envio falho ou pendente.
