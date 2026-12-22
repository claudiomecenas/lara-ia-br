# SPEC: fase-4-ia-por-empresa

## Metadata
- Source: developer description via /plan (`docs/superpowers/specs/2026-12-22-produto-saas-fase-4-descricao.md`, seções "Descrição (colar no `/plan`)", "Não mudar", "Fora desta fase", "Critérios de aceite" e "Chamadas minhas neste documento", aceitas pelo dono; contexto de produto em `docs/superpowers/specs/2026-12-18-produto-saas-roteiro-design.md`, seções "IA por empresa" e "Revisão de 2026-12-21", que prevalece onde as duas divergem)
- Service: lara-ia-br
- Tier: complete
- Version: 1.1
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md` (regras do dono em `CLAUDE.md`, seções "Regras absolutas", "Empresas" e "Padrões técnicos"); comportamento atual da IA em `docs/ia/workflow.md`, `docs/ia/prompt.md` e `docs/api-n8n.md`

## Context

Depois das fases 0 a 3, cada empresa tem o seu banco, o seu subdomínio, o seu WhatsApp e nasce pela tela do dono. **A IA de pré-atendimento, porém, ainda é uma só para a instalação**: o nome, o horário, o link de avaliações, as horas de silêncio e o aviso de "IA sem responder" vêm do `.env`; o prompt fica colado num nó do n8n e fala de uma escola inventada; e o n8n guarda o segredo da API, o token da Meta e as chaves dos modelos de **uma** empresa. Nas outras, a IA precisa ficar desligada na etapa.

Nesta fase **cada empresa configura a sua IA (segmento, estilo, funções, texto, horário, avisos) e um único fluxo do n8n atende todas, sem guardar nada de nenhuma empresa**: o produto monta o prompt, entrega uma chave de acesso curta a cada acionamento, entrega a mídia pela API, envia a resposta da IA pelo WhatsApp da empresa e mede o uso do mês contra um teto.

**Decisões já tomadas pelo dono (não são perguntas em aberto):**

- Um fluxo só, da plataforma, que recebe do produto tudo o que precisa a cada acionamento. Fluxo ou credencial por empresa no n8n e chamar o modelo direto do produto foram descartados.
- O produto monta o prompt; a parte fixa e protegida fica no repositório, com teste.
- Chave de acesso por acionamento, curta, presa à empresa e à conversa, guardada só como hash.
- A ordem da resposta muda: o produto grava, depois envia pela fila, com situação de entrega e reenvio.
- Persuasão só com fatos que a empresa cadastrou; segmentos de saúde e advocacia com restrições fixas.
- Teto mensal com padrão da plataforma, trocável por empresa pelo dono no painel da plataforma.
- Os textos dos segmentos em "rascunho" são escritos por quem implementa, genéricos e seguros; só o Delivery de comida é trabalhado a fundo e sai "testado".
- Publicar o fluxo no n8n não faz parte da execução: o arquivo é atualizado no repositório e publicado depois, a pedido do dono.

**Ponto de partida:** não existe empresa real. Nenhuma conversão de dados. As migrations centrais novas são aplicadas pelo dono.

**Regras de arquitetura que esta SPEC respeita (fonte entre parênteses):**

- Camadas: controller e página Filament só validam, autorizam e delegam; regra de negócio em `app/Actions/`, uma classe por operação, método `handle()`; Console é casca fina sobre Actions (`docs/agents/architecture.md`, "Layer responsibilities"; `CLAUDE.md`, padrão 1).
- As Actions são o contrato que a API do n8n e a IA chamam: não são reescritas para isso; mensagem enviada ao cliente só nasce por Action e sai por `DeliverWhatsappMessage` depois do commit (`CLAUDE.md`, padrão 1).
- Autorização só em policies, por permissão (`App\Enums\Permission`, lista fixa no código) e nível, nunca por nome de papel; a etapa da IA é marcada por `stages.handled_by_ai` (`CLAUDE.md`, padrão 2; `docs/agents/domain_rules.md`, "Papéis e permissões").
- Configurações da empresa na tabela `settings` do banco dela, lidas por `App\Support\TenantSettings`; nenhuma vem do `.env` (`CLAUDE.md`, "Empresas").
- O banco central guarda só o que é da plataforma; migration central em `database/migrations/`, de empresa em `database/migrations/tenant/` (`AGENTS.md`, "Empresas").
- Horário exibido e contador por mês pelo `App\Support\LocalTime`, no fuso da empresa (`CLAUDE.md`, padrão 4).
- Gravação de `Conversation` avisa as telas pelos observers; avisos à equipe saem só de `MessageReceived` e `ConversationHandedOff` (`CLAUDE.md`, padrão 5).
- Toda separação nova entre empresas ganha um teste em `tests/Tenancy` com as duas empresas `a` e `b` (`CLAUDE.md`, "Ambiente").
- Nada é lido, publicado ou alterado no n8n por quem executa; nenhum `tenants:*` ou `platform:*` no ambiente local (`CLAUDE.md`, regras absolutas 1 e 4).

**Achados no código que a fase precisa cobrir (verificados em 2026-12-22, branch `dev`, commit `ddb8bae`):**

| Hoje | Onde |
|---|---|
| Nome da IA de `services.n8n.ai_name` (`N8N_AI_NAME`, padrão `IA`); horário, link, silêncio, minutos e e-mails do aviso em `services.ai.*` | `config/services.php:65,84-95` |
| `services.n8n.ai_name` lido em 12 lugares (API, comandos, e-mails, quadro, simulador, menu, resumo) | `app/Http/Controllers/Api/Integrations/ConversationController.php:66`; `app/Http/Resources/Integrations/ConversationStateResource.php:64`; `app/Console/Commands/CloseSilentAiConversations.php:23`; `app/Providers/Filament/AdminPanelProvider.php:64`; `app/Filament/Pages/Atendimento.php:514`; `app/Filament/Pages/AiSimulator.php:33`; `app/Services/Ai/ClaudeConversationSummarizer.php:50`; `app/Mail/AiReplyFailedMail.php:25`; `app/Mail/AiFallbackAlertMail.php:29`; `app/Filament/Resources/Simulations/SimulationResource.php:41`; `app/Filament/Resources/Conversations/Tables/ConversationsTable.php:61`; `resources/views/livewire/simulator/simulation-thread.blade.php:52` |
| `services.ai.*` lido pela vigia, pelo fechamento por silêncio, pelos e-mails e pela API | `app/Models/Conversation.php:552`; `app/Actions/Atendimento/MarkAiReplyFailed.php:30`; `app/Console/Commands/CloseSilentAiConversations.php:21`; `app/Support/AiReplyAlertRecipients.php:16`; `app/Http/Resources/Integrations/ConversationStateResource.php:65-66` |
| Bloco `ai` do `GET /conversations/{id}` com `name`, `google_reviews_url`, `business_hours` do `.env`; sem prompt nem fuso | `app/Http/Resources/Integrations/ConversationStateResource.php:63-67` |
| Seis rotas de `/api/integrations`, todas atrás de `integration.secret` (`X-Integration-Secret`) | `routes/api.php:10-16`; `app/Http/Middleware/EnsureIntegrationSecret.php` |
| Acionamento do n8n com `conversation_id`, `message_id` e `company_url`, cabeçalho `X-Platform-Secret` | `app/Services/N8n/HttpN8nClient.php:45-50`; `app/Jobs/TriggerAiReply.php`; `app/Actions/Whatsapp/HandleMetaWebhook.php:104` |
| `RecordAiMessage` grava a resposta já enviada pelo n8n, com `wamid`, sem situação de entrega | `app/Actions/Atendimento/RecordAiMessage.php` |
| `DeliverWhatsappMessage` envia a mensagem com o nome em negrito na primeira linha (`signedText`) | `app/Jobs/DeliverWhatsappMessage.php` (método `signedText`) |
| `RetryMessageDelivery` só aceita mensagem `outbound` | `app/Actions/Atendimento/RetryMessageDelivery.php:31` |
| Avisos de entrega da Meta já se aplicam a qualquer mensagem com `delivery_status` | `app/Actions/Atendimento/RecordWhatsappStatuses.php:51` |
| Qualquer resposta da IA gravada zera `awaiting_reply_since`; a vigia só olha conversa com `awaiting_reply_since` | `app/Models/Conversation.php:660-676`, `550-560` |
| Conversa nova vai à etapa da IA, ou à primeira etapa humana | `app/Actions/Atendimento/ReceiveWhatsappMessage.php:169-174` |
| Destino da entrega: etapa marcada `receives_ai_handoff`, ou a primeira humana; nenhuma tela marca essa coluna (só `InitialContent` marca `ATENDIMENTO`) | `app/Models/Stage.php:143-147`; `app/Support/InitialContent.php:181-189` |
| Mídia guardada no `s3` por `ProcessInboundMedia` (PDF até 10 MB; imagem reduzida a 1024 px) | `app/Jobs/ProcessInboundMedia.php:34`; `app/Support/ImageCompressor.php:15` |
| O fluxo baixa a mídia da Meta e envia pela Meta com `Meta WhatsApp (Bearer)`; o prompt fica no nó "Modelo: prompt da IA (colar aqui)"; 11 nós usam `Atendimento (X-Integration-Secret)`; datas formatadas em `America/Sao_Paulo` | `docs/ia/workflow.json` (nós "Mídia: obter URL", "Mídia: baixar", "Enviar WhatsApp", "Modelo: prompt da IA (colar aqui)", "Montar pedido"); `docs/ia/workflow.md:179-181` |
| 9 permissões; `configurar_whatsapp` só no papel Administrador | `app/Enums/Permission.php`; `app/Enums/UserRole.php:44` |
| Conhecimento da IA: situações `testing`, `active`, `inactive`; até 30 em uso | `app/Enums/AiKnowledgeStatus.php`; `app/Models/AiKnowledge.php:42` |
| Alerta aos administradores por nível (`level >= Administrator`) | `app/Services/Ai/AiFallbackAlerter.php:32` |
| Lista de empresas da plataforma só de leitura; `TenantPolicy::update` nega | `app/Filament/Platform/Resources/Companies/Tables/CompaniesTable.php`; `app/Policies/TenantPolicy.php:30` |
| Banco central: `tenants`, `domains`, `whatsapp_number_owners`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `platform_users` | `database/migrations/` |
| Testes que fixam o fluxo de hoje (prompt colado idêntico ao `prompt.md`, nós de mídia da Meta, envio pela Meta, credencial da API, fuso de São Paulo) e o nome da IA vindo do `.env` | `tests/Feature/Docs/AiWorkflowJsonTest.php:111,210,238,429,510`; `tests/Feature/Config/AiNameTest.php` |
| Suíte: 295 arquivos PHP em `tests/` | contagem em 2026-12-22 |

**Leituras desta SPEC que o dono confirma ao aprovar (derivadas do texto ou de precedente no código, não de escolha livre):**

1. **Empresa nova nasce com a IA desligada** e com os valores de hoje do `.env` como padrão (nome `IA`, horário `em horário comercial`, sem link, 24 horas de silêncio, 5 minutos de aviso, sem e-mails), porque o tutorial termina em "ligar" depois de testar (RF-01, RF-08).
2. **Ligar a IA exige** um segmento escolhido, o texto da empresa preenchido, ao menos uma das duas funções desta fase ligada, as credenciais do WhatsApp gravadas e uma etapa ativa atendida pela IA (RF-06; as duas últimas por decisão do dono, Q-03).
3. **O Simulador funciona com a IA desligada** ("leva ao Simulador para testar antes de ligar"), mas não com o teto do mês atingido, porque a 100% "a IA para" (RF-09, RF-45).
4. **O produto entrega o prompt com as partes da empresa já preenchidas e os marcadores do turno (`{{knowledge}}`, `{{contact_name}}`, `{{ai_messages}}`, `{{now}}`, `{{previous}}`, `{{history}}`) mantidos** abaixo dos dois títulos de corte, para o fluxo preencher como hoje: o item 10 manda o fluxo formatar as datas no fuso da empresa, o que só faz sentido se o fluxo continua montando o histórico (RF-11, RF-12).
5. **Uma única etapa de destino** vale para toda transferência da IA (SDR, venda, limite, falha), porque a rota `handoff` tem um destino só (RF-25).
6. **A resposta da IA sai ao cliente sem o nome em negrito na primeira linha**, como o n8n envia hoje; a assinatura de `DeliverWhatsappMessage` continua só para a equipe (RF-34).
7. **Toda resposta da IA gravada conta no uso do mês, inclusive a do Simulador** (que também gasta o modelo); a repetição com o mesmo `wamid` ou com a mesma chave de acesso (resposta 200) não conta (RF-41, RF-38).
8. **O mês do uso é o mês do fuso de exibição da empresa**, como manda o padrão 4 do `CLAUDE.md` para contador por mês (RF-41).
9. **"Administradores"** são as pessoas com nível de Administrador ou acima, como no alerta de IA de reserva (`AiFallbackAlerter.php:32`) (RF-44).
10. **A transferência em massa** (sempre que a IA fica parada: desligada, teto atingido por uma gravação ou teto trocado para um valor menor ou igual ao uso) usa a `HandOffFromAi` sem mudança, com uma nota fixa; o aviso único é o e-mail e o sino do teto aos administradores; os eventos `ConversationHandedOff` por conversa que a própria Action dispara continuam (RF-07, RF-46). Conversas do Simulador não entram na transferência em massa.
11. **A chave de acesso abre as rotas de conversa só da sua conversa e a rota `ai-fallback` da sua empresa**; não abre `whatsapp/inbound`. A rota nova de mídia aceita só a chave, não o segredo da API (RF-28, RF-39).
12. **"Escolas de artes marciais, de música e de artes"** e os demais itens da lista do dono separados por ponto e vírgula são um segmento cada (RF-17).

As 12 leituras acima foram aprovadas pelo dono em 2026-12-22.

## Decisões do dono (2026-12-22)

- **Restrições de saúde e advocacia (RF-20).** Valem também para farmácia e drogaria (sem indicar remédio, dose ou substituição; encaminhar ao farmacêutico ou ao médico), clínica de estética e pet shop e clínica veterinária. As restrições são proibições gerais e curtas: saúde, sem diagnóstico nem orientação de tratamento, sem promessa de resultado, sem antes e depois, dado de saúde tratado como sensível (LGPD); advocacia, sem opinião sobre o caso, sem promessa de resultado, sem preço ou gratuidade como isca. **Observação do dono:** antes de vender para esses segmentos, o dono deve pedir revisão jurídica desses textos.
- **Validade da chave de acesso (RF-27):** 10 minutos.
- **"Fazer a IA responder" com envio falho (RF-37):** opção (a), reenviar a resposta já gravada; o fluxo não é chamado.
- **Teto mensal padrão (RF-42):** 3000 mensagens da IA por empresa.
- **Uma gravação por chave (Q-01, RF-38):** cada chave de acesso aceita uma gravação em `ai-messages`; a repetição com a mesma chave responde 200 com a mensagem já gravada, sem enviar e sem contar no uso.
- **Transferência em massa (Q-02, RF-07, RF-08, RF-44, RF-46, RF-49):** roda sempre que a IA fica parada (teto atingido por uma gravação, teto trocado para um valor menor ou igual ao uso, IA desligada); o `TriggerAiReply` com a IA parada numa conversa na etapa da IA transfere essa conversa, como rede de segurança; as marcas de aviso de 80% e 100% voltam a zero quando o teto muda.
- **Ligar a IA (Q-03, RF-06):** exige também as credenciais do WhatsApp gravadas e uma etapa ativa atendida pela IA, cada falta com a sua mensagem. O Simulador continua funcionando com a IA desligada (leitura 3), para a empresa testar enquanto a Meta libera o número. O `DemoSeeder` deixa a IA desligada, com o segmento escolhido.
- **Situação de entrega no histórico (Q-04, RF-37):** cada item `ai` do `history` traz a sua situação de entrega; a parte fixa manda não tratar como lida pelo cliente uma resposta com envio falho.
- **Limites dos campos (Q-05, RF-05):** nome da IA até 40 caracteres; texto da empresa até 6000; horário até 200; horas de silêncio de 1 a 720.
- **Conhecimento sugerido (Q-06, RF-21):** cria até o limite de itens em uso, pula os itens com o mesmo título de um já existente e diz quantos ficaram de fora.
- **Permissão nas empresas existentes (Q-07, RF-03):** sem migration nem conversão de dados; só as empresas novas recebem `configurar_ia` pelo `InitialContent`; nas empresas locais que já existem, a tela fica com o Super Admin pelo `Gate::before`.
- **Resposta velha recusada pelo produto (RF-59, pedido novo do dono):** o `ai-messages` recebe o `message_id` da mensagem do lead que a resposta atende (o do acionamento); se já existe na conversa uma mensagem do lead mais nova que ela, o produto recusa a gravação, e a execução mais nova responde tudo. O fluxo mantém o agrupamento e a nova conferência antes de gravar. Motivo: no sistema legado a IA espera um tempo e confere se o cliente mandou outra mensagem antes de responder, para não fugir do assunto.
- **Uma SPEC só, sem divisão 4a/4b.** O planejador põe o motor ("4a", ver "Tamanho da fase") nas primeiras fases do plano, para o dono poder parar o `ralph.sh` depois delas; o mapa 4a/4b fica como guia de ordem.

## AS IS — Estado atual

```mermaid
flowchart LR
  Meta["Meta"] -->|"POST /webhooks/whatsapp"| HMW["HandleMetaWebhook"]
  HMW --> TAR["TriggerAiReply"]
  Sim["AiSimulator e RequestAiReply"] --> N8C["HttpN8nClient"]
  TAR --> N8C
  N8C -->|"X-Platform-Secret<br/>conversation_id, message_id, company_url"| WF["Fluxo n8n<br/>prompt colado no nó"]
  WF -->|"X-Integration-Secret"| API["ConversationController<br/>EnsureIntegrationSecret"]
  API --> CSR["ConversationStateResource<br/>bloco ai do .env"]
  API --> RAM["RecordAiMessage<br/>grava depois do envio"]
  WF -->|"Meta WhatsApp Bearer"| Graph["Graph API da Meta<br/>baixa mídia e envia resposta"]
  Env[(".env<br/>N8N_AI_NAME, AI_*")] --> CSR
  Env --> Cmds["ai:close-silent, ai:watch-replies<br/>e-mails, quadro, menu"]
```

Hoje o fluxo do n8n guarda o segredo da API e o token da Meta de uma única empresa, cola o prompt num nó, baixa a mídia e envia a resposta pela Meta, e só depois grava a resposta no produto. Nome, horário, link, silêncio e aviso da IA vêm do `.env`, iguais para todas as empresas.

## TO BE — Estado proposto

```mermaid
flowchart LR
  Meta["Meta"] -->|"POST /webhooks/whatsapp"| HMW["HandleMetaWebhook"]
  HMW --> TAR["TriggerAiReply (alterado)<br/>não aciona com IA desligada ou teto"]
  Sim["AiSimulator e RequestAiReply"] --> N8C["HttpN8nClient (alterado)<br/>corpo leva a chave de acesso"]
  TAR --> N8C
  N8C --> NEW_Key[("Chaves de acesso (novo)<br/>só hash, empresa e conversa, vencem")]
  N8C -->|"X-Platform-Secret<br/>chave no corpo"| WF["Fluxo n8n (alterado)<br/>sem segredo da API, sem token da Meta, sem prompt"]
  WF -->|"chave de acesso"| API["Rotas integrations (alterado)<br/>aceitam a chave"]
  API --> NEW_Prompt["Montagem do prompt (novo)<br/>fixa, segmento, empresa, estilo, funções"]
  NEW_Prompt --> NEW_Cat["Catálogo de segmentos (novo)<br/>no código"]
  API --> NEW_Media["Rota de mídia (novo)<br/>arquivo do s3"]
  API --> RAM["RecordAiMessage (alterado)<br/>grava, soma uso, despacha envio"]
  RAM --> DWM["DeliverWhatsappMessage (alterado)<br/>token da empresa"]
  DWM --> Graph["Graph API da Meta"]
  RAM --> NEW_Usage[("Uso do mês (novo)<br/>banco central")]
  NEW_Usage --> NEW_Cap["Teto e transferência em massa (novo)"]
  NEW_Screen["Configurações IA (novo)<br/>configurar_ia"] --> TS[("TenantSettings (alterado)<br/>configuração da IA")]
  TS --> NEW_Prompt
  TS --> Cmds["ai:close-silent, ai:watch-replies (alterado)<br/>leem da empresa"]
  NEW_Plat["Lista de empresas (alterado)<br/>teto por empresa"] --> NEW_Cap
```

Nós novos e alterados e os requisitos que os realizam: tela Configurações → IA e `TenantSettings` (RF-01 a RF-10, UI-01 a UI-04, CT-01); montagem do prompt e catálogo (RF-11 a RF-26, CT-02, CT-03); chave de acesso, `HttpN8nClient` e rotas (RF-27 a RF-33, CT-04, CT-05); `RecordAiMessage` e `DeliverWhatsappMessage` (RF-34 a RF-38, RF-59, CT-06); rota de mídia (RF-39 a RF-40, CT-07); uso do mês, teto e lista de empresas (RF-41 a RF-49, UI-05, UI-06, CT-08, CT-09); fluxo do n8n (RF-50, RF-51); comandos agendados (RF-04).

## Scope

- **In**:
  - Resposta velha recusada pelo produto quando o lead já mandou mensagem mais nova (RF-59, pedido do dono).
  - Tela Configurações → IA por empresa, com permissão nova `configurar_ia`, gravada em `TenantSettings` por Actions próprias; os seis valores do `.env` passam a ser da empresa (item 1).
  - Prompt montado pelo produto, com parte fixa e protegida, entregue pelo `GET /conversations/{id}` (item 2).
  - Catálogo de segmentos fixo no código, Delivery de comida "testado" e os demais "rascunho", mais "Outro segmento" (item 3).
  - Estilo de conversa (item 4) e funções SDR e venda na conversa, com etapa de destino; as demais funções "em breve" (item 5).
  - Chave de acesso por acionamento (item 6).
  - Resposta da IA gravada e enviada pelo produto (item 7).
  - Rota de mídia para o fluxo (item 8).
  - Medidor de uso do mês e teto mensal, com campo de teto na lista de empresas da plataforma (item 9).
  - `docs/ia/workflow.json` e `docs/ia/workflow.md` atualizados, sem publicar (item 10).
  - Tutorial da IA dentro do produto (item 11).
  - `CLAUDE.md` e `docs/` atualizados, sem tocar nas regras absolutas (item 12).
  - Testes com duas empresas (item 13).
- **Out**:
  - "Minha própria chave", escolha de provedor e modelo, camada de provedores no fluxo (fase 8).
  - Catálogo de produtos (fase 5); agendamento (fase 6); follow-up e pós-venda (fase 7).
  - Planos e cobrança; edição do catálogo de segmentos por tela.
  - Publicar o fluxo no n8n, criar ou trocar credenciais do n8n, ou qualquer leitura do n8n durante a execução.
  - Mudança em: recebimento pelo webhook da empresa; `TriggerAiReply` além do corpo do acionamento e da recusa e transferência com a IA parada (RF-08); as ações `handoff` e `close` e as suas rotas; Conhecimento da IA, Simulador, sinos atuais, "Fazer a IA responder" (salvo RF-37); resumo ao fechar e transcrição de áudio (continuam com as chaves da plataforma no `.env`); separação por empresa das fases 1 a 3; painel da plataforma, salvo o campo de teto na lista.
  - Teto de mensagens por conversa (`N8N_AI_MESSAGE_LIMIT`), que continua como está.
  - Mostrar o uso do mês na lista de empresas da plataforma.

## RIGID (Non-Negotiable)

Vocabulário: **configuração da IA** é o conjunto de valores da IA de uma empresa guardado em `TenantSettings`; **IA parada** quer dizer IA desligada pela empresa ou teto do mês atingido; **chave de acesso** é a chave curta do item 6; **parte fixa** é o trecho do prompt do produto que a empresa não edita; **uso do mês** é a linha da tabela central de uso daquela empresa naquele mês.

### Functional Requirements

#### Configurações → IA (item 1)

- RF-01 [Ubiquitous]: A configuração da IA de cada empresa deve ficar na tabela `settings` do banco dela, lida e gravada por `App\Support\TenantSettings` (verified at `app/Support/TenantSettings.php:19`), com os campos: IA ligada; nome da IA; segmento; estilo (tom, tratamento, emoji, tamanho); funções ligadas; etapa de destino; texto da empresa; horário do atendimento humano; link de avaliações; horas de silêncio; minutos até o aviso de "IA sem responder"; e-mails do aviso. Sem valor gravado, vale o padrão: desligada, nome `IA`, horário `em horário comercial`, sem link, 24 horas, 5 minutos, sem e-mails (verified at `config/services.php:65,86-94`).
  - AC: Numa empresa recém-criada, `TenantSettings` devolve os padrões acima; depois de gravar outros valores em `a`, `b` continua devolvendo os padrões; fora de empresa a leitura devolve os padrões e a gravação lança erro.
- RF-02 [Ubiquitous]: A gravação da configuração da IA deve ficar em Actions de `app/Actions/` (uma por operação: salvar a configuração, ligar, desligar), com uma exceção própria de pré-condição convertida em notificação pela tela; a página Filament não grava `settings` direto.
  - AC: A página só chama Actions; cada Action tem testes do efeito e de cada pré-condição violada; nenhuma classe em `app/Filament/` escreve no model `Setting`.
- RF-03 [Ubiquitous]: Deve existir a permissão nova `configurar_ia`, no papel de sistema Administrador por padrão (como `configurar_whatsapp`, verified at `app/Enums/UserRole.php:44`), instalada só nas empresas novas pelo `InitialContent`; nenhuma migration nem conversão de dados leva a permissão às empresas que já existem, onde a tela fica com o Super Admin pelo `Gate::before` (decisão do dono, Q-07); a tela, as suas Actions e o tutorial são autorizados por policy com essa permissão.
  - AC: `App\Enums\Permission` passa a ter 10 casos, com `configurar_ia` e rótulo em português; numa empresa criada depois da mudança, um Administrador abre a tela; um Super Admin abre a tela sem a permissão gravada no papel; nenhuma migration nova grava `configurar_ia`; um Gerente e um Atendente recebem 403 na tela e no tutorial; um papel não de sistema com a permissão abre a tela; nenhuma policy decide pelo nome do papel.
- RF-04 [Ubiquitous]: `N8N_AI_NAME`, `AI_BUSINESS_HOURS`, `AI_GOOGLE_REVIEWS_URL`, `AI_SILENCE_HOURS`, `AI_REPLY_ALERT_MINUTES` e `AI_REPLY_ALERT_EMAILS` devem deixar de existir em `config/` e no `.env.example`; todo lugar que lia `services.n8n.ai_name` ou `services.ai.*` (achados acima) passa a ler a configuração da IA da empresa iniciada, inclusive `ai:close-silent`, `ai:watch-replies`, os e-mails de aviso, o resumo ao fechar, o quadro, o menu e o Simulador.
  - AC: Busca em `app/`, `config/`, `resources/` e `routes/` não encontra `services.n8n.ai_name` nem `services.ai.`; o `.env.example` não tem as seis chaves; com `a` em 1 hora de silêncio e `b` em 48 horas, `tenants:each ai:close-silent` na suíte fecha a conversa calada há 2 horas em `a` e não a de `b`; com `a` em 2 minutos e `b` em 30, a vigia marca em `a` a conversa que espera há 3 minutos e não a de `b`; o e-mail da vigia de `a` vai só aos e-mails de `a`.
- RF-05 [Unwanted]: Se um valor da configuração for inválido, então a gravação deve ser recusada com mensagem em português no campo, sem gravar nada. Regras (limites fixos no código, decisão do dono, Q-05): nome da IA de 1 a 40 caracteres, sem `*`; texto da empresa até 6000 caracteres; horário até 200 caracteres; link vazio ou URL `https`; horas de silêncio inteiro de 1 a 720; minutos do aviso inteiro de 1 a 1439 (a vigia só olha esperas de menos de um dia, verified at `app/Models/Conversation.php:557`); e-mails do aviso vazios ou uma lista de e-mails válidos; segmento do catálogo; estilo com valores das listas do RF-22; etapa de destino ativa e não atendida pela IA.
  - AC: Para cada regra, um valor no limite é aceito e um valor além do limite é recusado com erro no campo e `settings` sem mudança: nome com 40 aceito e 41 recusado; texto da empresa com 6000 aceito e 6001 recusado; horário com 200 aceito e 201 recusado; silêncio 1 e 720 aceitos, 0 e 721 recusados.
- RF-06 [Unwanted]: Se a empresa tentar ligar a IA sem segmento escolhido, sem texto da empresa, sem nenhuma das funções SDR e venda ligada, sem as credenciais do WhatsApp gravadas (Configurações → WhatsApp) ou sem nenhuma etapa ativa com `handled_by_ai`, então ligar deve ser recusado com a mensagem do que falta e a IA continua desligada. O Simulador não depende de nenhuma dessas condições além do que o RF-09 diz (decisão do dono, Q-03).
  - AC: Cada uma das cinco faltas recusa o ligar com mensagem própria; com as cinco preenchidas, ligar grava a IA ligada; com a IA desligada e sem credenciais do WhatsApp, o Simulador funciona.
- RF-07 [Event-Driven]: Quando a empresa desliga a IA, o sistema deve transferir à equipe, por um job em fila que chama `HandOffFromAi` (verified at `app/Actions/Atendimento/HandOffFromAi.php:30`) em cada uma, as conversas abertas e não simuladas que estão na etapa da IA, com uma nota fixa que diz que a IA foi desligada; uma conversa que falhar não impede as outras.
  - AC: Com 3 conversas abertas com a IA e 1 simulação em `a`, desligar deixa as 3 na etapa de destino, sem atendente, com a nota fixa, e a simulação aberta; com uma delas fechada entre o despacho e a execução, as outras 2 são transferidas e a falha vai ao log com o id; nada muda em `b`.
- RF-08 [State-Driven]: Enquanto a IA da empresa estiver parada, conversa nova deve entrar na primeira etapa humana ativa (verified at `app/Models/Stage.php:134`), `TriggerAiReply` não deve chamar o n8n e a transferência manual de uma conversa para a etapa da IA deve ser recusada com mensagem em português. Como rede de segurança, o `TriggerAiReply` que encontra a IA parada numa conversa aberta, não simulada e na etapa da IA transfere essa conversa à equipe por `HandOffFromAi`, com a nota fixa do motivo (IA desligada ou teto atingido) (decisão do dono, Q-02).
  - AC: Com a IA de `a` desligada, uma mensagem de um contato novo pelo webhook cria a conversa na primeira etapa humana e não despacha chamada ao n8n (fake do `N8nClient` sem chamadas); transferir uma conversa para a etapa da IA lança a exceção de pré-condição; um `TriggerAiReply` executado com a IA de `a` parada numa conversa aberta na etapa da IA não chama o n8n e deixa a conversa na etapa de destino com a nota fixa; com a IA de `b` ligada, a mesma mensagem em `b` entra na etapa da IA e aciona o n8n.
- RF-09 [State-Driven]: Enquanto a IA estiver desligada e o teto do mês não estiver atingido, o Simulador deve continuar funcionando com a configuração gravada, para testar antes de ligar.
  - AC: Com a IA de `a` desligada, começar uma simulação e mandar uma mensagem aciona o n8n e o `GET` da simulação devolve o prompt montado com o texto gravado de `a`.
- RF-10 [Ubiquitous]: A tela deve mostrar a prévia do prompt final montado (RF-11) com a configuração atual do formulário, sem gravar, e um link para o Simulador.
  - AC: Trocar o nome da IA no formulário e pedir a prévia mostra o nome novo no texto; `settings` não muda até salvar; o link leva à página do Simulador.

#### O prompt montado pelo produto (item 2)

- RF-11 [Ubiquitous]: O produto deve montar o prompt da empresa a partir de partes, nesta ordem: parte fixa; parte do segmento; parte da empresa (texto da empresa); estilo; funções ligadas; e, por último, os títulos de corte `## Conhecimento ensinado pela equipe` e `## Dados desta conversa` (verified at `docs/ia/prompt.md:279,283`) com os marcadores do turno abaixo deles. O nome da IA, o horário e o link (ou `(sem link configurado)`) já vêm substituídos.
  - AC: O prompt montado contém cada parte uma vez, na ordem; cada título de corte aparece numa única linha e uma única vez, o de Conhecimento antes do de Dados; não sobra `{{ai.name}}`, `{{ai.business_hours}}` nem `{{ai.google_reviews_url}}`; sobram exatamente os marcadores `{{knowledge}}`, `{{contact_name}}`, `{{ai_messages}}`, `{{now}}`, `{{previous}}` e `{{history}}`, todos abaixo do primeiro título.
- RF-12 [Ubiquitous]: O `GET /api/integrations/conversations/{conversation}` (verified at `routes/api.php:13`) deve entregar o prompt montado da empresa do host e o fuso de exibição da empresa, além do que entrega hoje; o bloco `ai` passa a trazer os valores da empresa.
  - AC: Com `a` e `b` de segmentos, nomes e textos diferentes, o `GET` de uma conversa de `a` traz o nome e o texto de `a` e não os de `b`, e vice-versa; o campo do fuso traz o fuso de `TenantSettings::displayTimezone()`; os campos de hoje continuam com os mesmos nomes e formatos.
- RF-13 [Ubiquitous]: A parte fixa deve conter, sem a empresa poder editar: o formato da resposta em JSON (`reply`, `action`, `reason`, `summary`, `language`); as ações `none`, `handoff` e `close` com os motivos `price`, `disrespect` e `other`; as regras de transferência com despedida; o limite de mensagens por conversa; o tratamento de desrespeito; a nota de resumo para a equipe; a regra de persuasão só com fatos cadastrados; o uso do Conhecimento como única fonte de fatos da empresa; a regra de não tratar como lida pelo cliente uma resposta da IA do `history` com envio falho (decisão do dono, Q-04).
  - AC: Um teste confere a presença de cada um desses trechos na parte fixa; nenhum campo da tela altera a parte fixa; um texto da empresa que contenha um título de corte é recusado (RF-15).
- RF-14 [Ubiquitous]: A regra de persuasão da parte fixa deve dizer que a IA só usa promoção, prazo, vaga, desconto ou depoimento que esteja no Conhecimento ou no texto da empresa, e nunca inventa escassez, desconto nem depoimento.
  - AC: A parte fixa contém essa regra em todas as combinações de segmento, estilo e funções (teste percorre o catálogo inteiro).
- RF-15 [Unwanted]: Se o texto da empresa contiver um dos dois títulos de corte, um marcador `{{...}}` do prompt ou passar do tamanho fixo, então a gravação deve ser recusada no campo.
  - AC: Texto com `## Dados desta conversa`, com `{{history}}` ou com um caractere além do limite é recusado e não gravado.
- RF-16 [Ubiquitous]: O prompt de hoje, que fala de uma escola inventada (verified at `docs/ia/prompt.md:19`), deixa de ser o prompt do fluxo: o conteúdo de negócio dele sai da parte fixa, e o que é regra geral (formato, ações, transferência, limite, desrespeito, nota) passa à parte fixa.
  - AC: A parte fixa não contém "Escola Exemplo" nem regra própria de escola; o teste de nomes proibidos de `tests/Feature/Docs/AiWorkflowJsonTest.php:403` continua verde para os documentos e para o código do prompt.

#### Catálogo de segmentos (item 3)

- RF-17 [Ubiquitous]: O catálogo de segmentos deve ser uma lista fixa no código, versionada, com os 21 segmentos da lista do dono, os 19 sugeridos no roteiro ("Revisão de 2026-12-21") e "Outro segmento", genérico (41 ao todo). Cada um traz: nome; prompt do segmento; estilo sugerido; funções sugeridas; perguntas de qualificação; itens iniciais de Conhecimento sugeridos; situação "rascunho" ou "testado".
  - AC: O catálogo tem 41 entradas com nomes únicos, todas com os sete campos preenchidos (itens de Conhecimento podem ser lista vazia só em "Outro segmento"); os 40 nomes da lista do dono e do roteiro estão presentes.
- RF-18 [Ubiquitous]: Só o "Delivery de comida" deve sair como "testado"; todos os outros, inclusive "Outro segmento", como "rascunho".
  - AC: Exatamente 1 entrada com situação "testado", e é "Delivery de comida".
- RF-19 [Ubiquitous]: O prompt do Delivery de comida deve conduzir o pedido com itens, quantidade, observações, endereço ou retirada e forma de pagamento, e transferir à equipe com o pedido resumido para conferência e preparo.
  - AC: O prompt do segmento cita os cinco dados do pedido e a transferência com o pedido resumido; as perguntas de qualificação do segmento cobrem os cinco dados.
- RF-20 [Ubiquitous]: Os segmentos de saúde e advocacia devem acrescentar ao prompt restrições fixas, curtas e gerais, que a empresa não edita (decisão do dono):
  - **Saúde** (consultório médico, consultório odontológico, psicologia, nutrição, farmácia e drogaria, clínica de estética, pet shop e clínica veterinária): sem diagnóstico nem orientação de tratamento; sem promessa de resultado; sem antes e depois; dado de saúde tratado como dado sensível (LGPD).
  - **Farmácia e drogaria**, além das de saúde: não indicar remédio, dose nem substituição; encaminhar ao farmacêutico ou ao médico.
  - **Advocacia**: sem opinião sobre o caso; sem promessa de resultado; sem preço nem gratuidade como isca.
  - Antes de vender para esses segmentos, o dono deve pedir revisão jurídica desses textos (observação do dono; não é tarefa da execução).
  - AC: O prompt montado para cada um dos sete segmentos de saúde contém as quatro restrições de saúde; o de farmácia e drogaria contém também a de remédio, dose e substituição com o encaminhamento; o de advocacia contém as três de advocacia; o prompt de "Delivery de comida" não contém nenhuma delas; o estilo sugerido de advocacia, consultório médico, consultório odontológico, psicologia e nutrição é formal e sem emoji.
- RF-21 [Event-Driven]: Quando a pessoa escolhe um segmento, a tela deve preencher estilo, funções e o rascunho do texto da empresa com o sugerido, tudo editável; trocar de segmento com texto da empresa já escrito pede confirmação antes de substituir o texto; a tela oferece criar os itens de Conhecimento sugeridos do segmento em Conhecimento da IA, com a situação "Em teste".
    Criar os itens sugeridos cria até o limite de itens em uso, pula os que têm o mesmo título de um item já existente e diz quantos ficaram de fora (decisão do dono, Q-06).
  - AC: Escolher "Delivery de comida" num formulário vazio preenche os três; trocar para outro segmento com texto escrito abre a confirmação e, cancelando, o texto fica; criar os sugeridos grava-os como `testing` sem mexer nos que já existem e sem passar de `AiKnowledge::IN_USE_LIMIT` em uso (verified at `app/Models/AiKnowledge.php:42`); com um item de mesmo título já existente, ele não é duplicado; com espaço para menos itens que os sugeridos, a notificação diz quantos ficaram de fora.

#### Estilo de conversa (item 4)

- RF-22 [Ubiquitous]: O estilo deve ter tom (formal; profissional e cordial; descontraído), tratamento ("você" ou "senhor/senhora"), emoji (nunca, pouco, à vontade) e tamanho das respostas (curtas, médias), sugerido pelo segmento e editável, e virar um trecho do prompt.
  - AC: Cada valor das quatro listas produz um trecho diferente no prompt montado; um valor fora das listas é recusado (RF-05).

#### Funções da IA (item 5)

- RF-23 [Ubiquitous]: As funções desta fase são SDR e venda na conversa; cada uma ligada acrescenta o seu trecho ao prompt; as duas podem estar ligadas juntas.
  - AC: O prompt com só SDR tem o trecho de SDR e não o de venda; com só venda, o inverso; com as duas, os dois.
- RF-24 [Ubiquitous]: O trecho de venda deve mandar apresentar, tirar dúvida, contornar objeção e conduzir ao fechamento usando só o que está no Conhecimento da empresa, e, ao fechar, transferir com o pedido resumido.
  - AC: O trecho de venda cita o Conhecimento como única fonte e a transferência com o pedido resumido.
- RF-25 [Event-Driven]: Quando a IA transfere uma conversa (pela rota `handoff`, verified at `routes/api.php:15`), a conversa deve ir para a etapa de destino escolhida na tela; sem escolha válida, vale a regra de hoje (etapa marcada, ou a primeira humana, verified at `app/Models/Stage.php:143-147`).
  - AC: Com a etapa `FOLLOW UP` escolhida em `a`, o `handoff` de uma conversa de `a` a leva a `FOLLOW UP`; em `b`, sem escolha, a mesma chamada leva a `ATENDIMENTO`; escolher uma etapa atendida pela IA ou inativa é recusado.
- RF-26 [Ubiquitous]: Agendamento, follow-up, fechamento de vendas com gatilhos e pós-venda aparecem na tela como "em breve", desligadas, sem poderem ser ligadas e sem efeito no prompt; toda empresa tem todas as funções disponíveis (sem plano).
  - AC: A tela mostra as quatro com o rótulo "em breve" e o controle desabilitado; um envio forjado que tente ligá-las é recusado e o prompt não muda.

#### Chave de acesso por acionamento (item 6)

- RF-27 [Event-Driven]: Quando o produto aciona o fluxo (`TriggerAiReply`, Simulador e "Fazer a IA responder", todos por `N8nClient`, verified at `app/Services/N8n/N8nClient.php`), ele deve gerar uma chave de acesso aleatória, presa à empresa e à conversa do acionamento, com vencimento, guardada só como hash, e mandá-la no corpo do acionamento junto de `conversation_id`, `message_id` e `company_url`. A validade é fixa no código: 10 minutos (decisão do dono).
  - AC: O corpo do acionamento tem a chave; o valor guardado é diferente da chave e não a contém; duas chamadas seguidas geram chaves diferentes; o cabeçalho `X-Platform-Secret` continua igual; a chave responde 200 aos 9 minutos e 59 segundos e 401 aos 10 minutos e 1 segundo (tempo avançado no teste).
- RF-28 [Ubiquitous]: As rotas de conversa de `/api/integrations` (`GET` da conversa, `ai-messages`, `handoff`, `close`, a rota nova de mídia) e `ai-fallback` devem aceitar a chave de acesso num cabeçalho próprio, no lugar do segredo da API; a chave só abre as rotas de conversa da sua conversa e não abre `whatsapp/inbound`. O segredo da API (`X-Integration-Secret`) continua valendo nas rotas de hoje.
  - AC: Com a chave da conversa 1 de `a`: o `GET` da conversa 1 em `a` responde 200; o `GET` da conversa 2 de `a` responde 401; `ai-fallback` em `a` responde 202; `whatsapp/inbound` em `a` responde 401; com `X-Integration-Secret` certo, todas as rotas de hoje respondem como antes.
- RF-29 [Unwanted]: Se a chave de acesso for de outra empresa, de outra conversa, estiver vencida ou não existir, então a resposta deve ser 401 com mensagem em português, sem nada gravado.
  - AC: A chave de `a` no host de `b` responde 401 (mesmo com uma conversa de mesmo id em `b`); a chave depois do vencimento (tempo avançado no teste) responde 401; uma chave inventada responde 401; em cada caso, nenhuma mensagem, nota ou evento é gravado.
- RF-30 [Ubiquitous]: A chave de acesso não deve ir a log, a evento da conversa nem à resposta da API, e as chaves vencidas devem ser apagadas por uma limpeza automática.
  - AC: Um teste com `MessageLogged` confere que a chave não aparece em nenhuma linha de log, inclusive na falha do acionamento; depois da limpeza, nenhuma chave vencida há mais que a validade continua guardada.
- RF-31 [Ubiquitous]: O fluxo do repositório deixa de usar o segredo da API: nenhum nó do `docs/ia/workflow.json` usa a credencial `Atendimento (X-Integration-Secret)`, e todo nó que chama `/api/integrations/*` manda a chave lida do corpo do nó "Webhook Simulação".
  - AC: Busca no `workflow.json` não encontra `Atendimento (X-Integration-Secret)` nem `X-Integration-Secret`; os nós de API leem a chave só de `$('Webhook Simulação')`.
- RF-32 [Ubiquitous]: Os limites de hoje da API (300 requisições por minuto por IP, contado por empresa) continuam valendo também com a chave.
  - AC: A 301ª requisição no mesmo minuto com chave válida responde 429.
- RF-33 [Unwanted]: Se o acionamento falhar, então a chave daquele acionamento não deve ser reaproveitada: cada tentativa do `TriggerAiReply` gera a sua.
  - AC: Com o n8n falhando duas vezes e aceitando na terceira, as três tentativas mandam três chaves diferentes.

#### A resposta da IA enviada pelo produto (item 7)

- RF-34 [Event-Driven]: Quando o fluxo grava a resposta em `POST /conversations/{conversation}/ai-messages` (verified at `routes/api.php:14`) numa conversa real, o sistema deve gravá-la com a situação de entrega pendente e, depois do commit, despachar `DeliverWhatsappMessage` (verified at `app/Jobs/DeliverWhatsappMessage.php`), que a envia pelo token da empresa e pelo número da conversa, sem o nome em negrito na primeira linha.
  - AC: Depois do `POST`, a mensagem `ai` existe com entrega pendente e um job `DeliverWhatsappMessage` está na fila `whatsapp`; executado o job com o fake da Meta, o texto enviado é igual ao `body` e a mensagem passa a `sent` com o `wamid` da Meta; o envio usa o token de `a`, nunca o de `b`.
- RF-35 [Unwanted]: Se a conversa for do Simulador, então a resposta deve ser gravada sem situação de entrega e nada é enviado.
  - AC: O `POST` numa simulação grava a mensagem com situação de entrega nula e nenhum job `DeliverWhatsappMessage` é despachado.
- RF-36 [Ubiquitous]: A resposta da IA enviada pelo produto deve ter situação de entrega, avisos da Meta (enviada, entregue, lida, falhou) aplicados e reenvio pela equipe, como as mensagens da equipe; `RetryMessageDelivery` (verified at `app/Actions/Atendimento/RetryMessageDelivery.php:31`) passa a aceitar também mensagem `ai` com falha ou presa.
  - AC: Um aviso `delivered` da Meta com o `wamid` da resposta muda a situação dela; uma resposta com falha pode ser reenviada pela Action e volta a pendente; uma mensagem `inbound` continua recusada pelo reenvio.
- RF-37 [State-Driven]: Enquanto a última resposta da IA de uma conversa aberta com a IA estiver com envio falho, a conversa deve contar como "lead esperando a IA" para a vigia `ai:watch-replies` e para o "Fazer a IA responder", contando o tempo da falha. Nesse caso, "Fazer a IA responder" reenvia a resposta já gravada (pelo mesmo caminho do reenvio do RF-36) e não chama o fluxo (decisão do dono, opção a). Cada item `ai` do `history` do `GET` da conversa traz a sua situação de entrega (decisão do dono, Q-04).
  - AC: Com a resposta da IA em `failed` há mais que os minutos do aviso, a vigia marca a conversa; o botão "Fazer a IA responder" aparece nela; acioná-lo põe a resposta gravada de volta em pendente com um novo `DeliverWhatsappMessage` na fila e o fake do `N8nClient` sem chamadas; o `history` mostra a situação `failed` no item da resposta; com a resposta `sent`, nada disso acontece.
- RF-38 [Ubiquitous]: O corpo do `ai-messages` deve aceitar, opcionalmente, os tokens gastos informados pelo fluxo; o `wamid` deixa de ser mandado pelo fluxo, mas a idempotência por `wamid` de hoje continua valendo para quem o mandar. Cada chave de acesso aceita uma só gravação: a repetição com a mesma chave responde 200 com a mensagem já gravada, sem gravar, sem enviar e sem contar no uso (decisão do dono, Q-01).
  - AC: `POST` com tokens válidos responde 201 e soma os tokens no uso do mês (RF-41); tokens negativos ou não inteiros respondem 422; o `POST` repetido com o mesmo `wamid` continua respondendo 200 sem gravar de novo; um segundo `POST` com a mesma chave e outro `body` responde 200 com a mensagem do primeiro, sem nova mensagem, sem novo `DeliverWhatsappMessage` e sem mudar o uso do mês.
- RF-59 [Unwanted]: Se o `ai-messages` receber uma resposta cujo `message_id` (a mensagem do lead que ela atende, a mesma do acionamento) já tem, na mesma conversa, uma mensagem do lead mais nova, então o produto deve recusar a gravação com um código de resposta próprio, que o fluxo distingue da 409 de hoje (por exemplo 409 com um motivo próprio no corpo), registrado em `docs/api-n8n.md`: nada é gravado, nada é enviado e nada conta no uso; a execução acionada pela mensagem mais nova responde tudo. O `message_id` passa a ser obrigatório no corpo; um `message_id` que não é mensagem do lead daquela conversa responde 422. A repetição com a mesma chave (RF-38) é conferida antes. O fluxo mantém o agrupamento e a nova conferência antes de gravar (decisão do dono, pedido novo).
  - AC: Numa conversa real com as mensagens do lead M1 e M2 (M2 mais nova), o `POST` com `message_id` = M1 responde o código de recusa, sem mensagem `ai` nova, sem `DeliverWhatsappMessage` na fila e com o uso do mês sem mudança; o `POST` com `message_id` = M2 responde 201; o mesmo vale numa simulação; `message_id` de outra conversa ou de uma mensagem da equipe responde 422; sem `message_id`, 422; em `tests/Tenancy`, uma mensagem do lead mais nova numa conversa de `b` não faz recusar a resposta de uma conversa de `a`, e vice-versa.

#### Mídia entregue ao fluxo pela API (item 8)

- RF-39 [Ubiquitous]: Deve existir uma rota nova em `/api/integrations`, autenticada só pela chave de acesso, que entrega ao fluxo o arquivo de imagem ou PDF de uma mensagem da conversa da chave, lido do disco `s3` da empresa (verified at `app/Models/Message.php:64`), com os limites de hoje do fluxo: imagem JPEG, PNG, GIF ou WebP até 5 MB e PDF até 10 MB (verified at `docs/ia/workflow.md:57`).
  - AC: Com a chave da conversa 1 de `a`, a imagem de uma mensagem da conversa 1 sai com o tipo e os bytes guardados; com `X-Integration-Secret` certo e sem chave, a rota responde 401.
- RF-40 [Unwanted]: Se a mensagem for de outra conversa ou de outra empresa, não tiver arquivo guardado, for áudio ou outro tipo, ou o arquivo passar do limite, então a rota deve responder com um código 4xx documentado e sem os bytes do arquivo.
  - AC: Mensagem de outra conversa de `a` responde 404; a chave de `b` pedindo a mídia de `a` no host de `a` responde 401; mensagem ainda sem `media_path` responde 404; áudio responde 4xx; PDF de 10 MB + 1 byte responde 4xx; nenhuma dessas respostas tem o conteúdo do arquivo.

#### Medidor de uso e teto mensal (item 9)

- RF-41 [Event-Driven]: Quando uma resposta da IA é gravada como nova (resposta 201 do `ai-messages`), real ou simulada, o sistema deve somar 1 mensagem e os tokens informados ao uso do mês da empresa, numa tabela do banco central, com o mês contado no fuso de exibição da empresa.
  - AC: Duas respostas gravadas em `a` deixam o uso de `a` no mês em 2 mensagens e a soma dos tokens; o uso de `b` continua 0; a repetição com o mesmo `wamid` ou com a mesma chave (200) não soma; a recusa do RF-59 não soma; uma resposta gravada às 02:30 UTC do dia 1º soma no mês anterior com o fuso `America/Sao_Paulo`.
- RF-42 [Ubiquitous]: O teto mensal de mensagens da IA deve ter um valor padrão da plataforma em `config/` e, por empresa, um valor opcional no banco central que o dono troca no painel da plataforma; sem valor da empresa, vale o padrão. O padrão da plataforma é 3000 mensagens da IA por mês (decisão do dono).
  - AC: Sem valor da empresa nem variável de ambiente, o teto de `a` é 3000; com 50 gravado para `a`, o teto de `a` é 50 e o de `b` continua o do config.
- RF-43 [Ubiquitous]: A soma do uso deve ser correta com respostas simultâneas da mesma empresa.
  - AC: 20 gravações concorrentes simuladas no teste resultam em exatamente 20 mensagens no uso do mês.
- RF-44 [Event-Driven]: Quando o uso do mês da empresa chega a 80% e a 100% do teto, o sistema deve avisar os administradores da empresa (nível de Administrador ou acima, verified at `app/Services/Ai/AiFallbackAlerter.php:32`) por e-mail em fila e por um sino no painel, uma vez por limiar por mês. Quando o teto da empresa muda, as marcas de aviso de 80% e 100% do mês voltam a zero (decisão do dono, Q-02).
  - AC: Com teto 10 em `a`, a 8ª resposta põe 1 e-mail na fila para cada administrador de `a` e acende o sino para eles; a 9ª não manda outro; a 10ª manda o de 100%; um Atendente não vê o sino; nada vai aos administradores de `b`; com o teto trocado para 20 no mesmo mês, a 16ª resposta manda de novo o aviso de 80%.
- RF-45 [State-Driven]: Enquanto o uso do mês estiver no teto ou acima, a IA da empresa deve ficar parada (RF-08) e o Simulador deve recusar começar e mandar mensagem, com mensagem em português que cita o teto; o atendimento humano (enviar, receber, transferir, fechar, reenviar) nunca é bloqueado pelo teto.
  - AC: Com `a` no teto, conversa nova vai à primeira etapa humana, o n8n não é chamado, o Simulador recusa; a equipe de `a` envia uma mensagem e ela é despachada normalmente; `b`, abaixo do teto, segue com a IA.
- RF-46 [Event-Driven]: Sempre que a IA da empresa fica parada, o sistema deve despachar uma vez o job de transferência em massa do RF-07: quando uma gravação faz o uso do mês chegar a 100% e quando o dono troca o teto para um valor menor ou igual ao uso do mês (nota fixa de teto mensal atingido), e quando a empresa desliga a IA (RF-07, nota de IA desligada) (decisão do dono, Q-02).
  - AC: A 10ª resposta com teto 10 despacha o job uma vez; as conversas abertas e não simuladas com a IA de `a` vão à etapa de destino com a nota do teto; a 11ª resposta (gravação em voo, aceita) não despacha de novo; com uso 5, trocar o teto de `a` para 5 (ou 3) despacha o job uma vez e trocá-lo para 6 não despacha; nada é despachado em `b`.
- RF-47 [Ubiquitous]: O `ai-messages` nunca recusa gravar por causa do teto mensal (como já não recusa pelo teto por conversa, verified at `docs/api-n8n.md:184`); o teto por conversa (`N8N_AI_MESSAGE_LIMIT`) continua como está.
  - AC: Com `a` acima do teto, o `POST` de uma resposta em voo responde 201 e soma; o bloco `ai_messages` continua com `sent`, `limit` e `remaining` por conversa.
- RF-48 [Event-Driven]: Quando um mês novo começa no fuso da empresa ou o dono sobe o teto acima do uso, a IA volta a valer para conversas novas, sem religar nada; as conversas já transferidas continuam com a equipe.
  - AC: Com `a` no teto em 31/01, no dia 1º seguinte (tempo avançado no teste) conversa nova entra na etapa da IA; com o teto subido para o dobro no mesmo mês, também; as conversas transferidas continuam na etapa de destino.
- RF-49 [Event-Driven]: Quando o dono troca o teto de uma empresa na lista de empresas do painel da plataforma, o sistema deve gravar o valor no banco central por uma Action, com autorização na `TenantPolicy` (verified at `app/Policies/TenantPolicy.php:30`), aceitando inteiro ≥ 0 ou vazio (volta ao padrão); a troca zera as marcas de aviso do mês (RF-44) e, quando o teto novo fica menor ou igual ao uso do mês, despacha a transferência em massa (RF-46); a lista continua sem editar nome, subdomínio, suspender ou apagar.
  - AC: A pessoa da plataforma troca o teto de `a` para 50 e ele vale em `a`; `-1` e `abc` são recusados no campo; vazio volta ao padrão; a lista não ganha outras ações; nenhuma consulta é feita fora da conexão central ao renderizar a lista.

#### Fluxo do n8n atualizado, só o arquivo (item 10)

- RF-50 [Ubiquitous]: `docs/ia/workflow.json` deve: receber a chave no corpo do acionamento e usá-la em todo nó de API; ler o prompt montado do `GET` da conversa (sem o nó "Modelo: prompt da IA (colar aqui)"); ler a mídia pela rota nova (sem "Mídia: obter URL" e "Mídia: baixar" da Meta); não enviar nada pela Meta (sem "Enviar WhatsApp" e sem "É simulação?" como desvio de envio); mandar os tokens gastos e o `message_id` do acionamento ao gravar a resposta, e encerrar sem erro quando a gravação é recusada por resposta velha (RF-59), mantendo o agrupamento e a nova conferência de hoje; formatar datas no fuso da empresa vindo da API. Credenciais que ficam: `Plataforma (X-Platform-Secret)`, `Anthropic (x-api-key)` e `OpenAI (Bearer)`.
  - AC: O `workflow.json` é JSON válido, com nomes e ids únicos e toda conexão com destino; não tem nó com credencial `Meta WhatsApp (Bearer)` nem `Atendimento (X-Integration-Secret)`; não tem URL `graph.facebook.com`; não tem o nó do prompt colado; o nó "Gravar resposta" manda os tokens e o `message_id` lido de `$('Webhook Simulação')`, e a recusa por resposta velha leva a um fim sem erro; "Montar pedido" usa o fuso da resposta da API e não `America/Sao_Paulo` fixo; as credenciais referenciadas são exatamente as três.
- RF-51 [Ubiquitous]: Publicar o fluxo no n8n não faz parte da execução: nenhum comando, teste ou tarefa chama o n8n; `docs/ia/workflow.md` descreve os passos de publicação e de troca de credenciais que o dono faz depois.
  - AC: A suíte roda com o HTTP do n8n falso e nenhuma requisição real; `docs/ia/workflow.md` tem a seção de publicação com a retirada das credenciais `Atendimento (X-Integration-Secret)` e `Meta WhatsApp (Bearer)` do n8n como passo do dono.

#### Tutorial da IA (item 11)

- RF-52 [Ubiquitous]: Deve existir o Tutorial da IA dentro do produto, como o da Meta (verified at `app/Filament/Pages/WhatsappTutorial.php:18`), com os passos: escolher o segmento, ajustar o estilo, escrever o texto da empresa, cadastrar o Conhecimento, testar no Simulador, ligar; autorizado por `configurar_ia` e ligado à tela da IA.
  - AC: A página mostra os seis passos na ordem; a tela da IA tem um link para ela; sem `configurar_ia`, 403; os textos não têm dado real.

#### Documentos (item 12)

- RF-53 [Event-Driven]: Quando a última tarefa da fase for executada, `CLAUDE.md` deve ser atualizado nos fatos que mudaram (o nome da IA vindo de `config('services.n8n.ai_name')`, o item "Limites até as próximas fases", a IA de uma empresa só, o item "IA por empresa" de "Fora de escopo"), sem tocar nas quatro regras absolutas; `AGENTS.md` e `docs/agents/` deixam de afirmar a IA única, mantendo o aviso do `/ai-context`.
  - AC: `CLAUDE.md` não diz mais que a IA responde só pela empresa cujas credenciais estão no n8n nem que o nome vem de `services.n8n.ai_name`; o diff da seção "Regras absolutas" é vazio; `tests/Feature/Docs/AgentDocsTest.php` continua passando.
- RF-54 [Ubiquitous]: `docs/api-n8n.md`, `docs/ia/workflow.md` e `docs/ia/prompt.md` devem descrever o novo contrato: a chave de acesso, o prompt e o fuso no `GET`, a rota de mídia, os tokens e o `message_id` no `ai-messages`, a gravação única por chave, a recusa de resposta velha (RF-59), o envio pelo produto e a ordem gravar-depois-enviar; `docs/ia/prompt.md` passa a descrever a parte fixa e o catálogo; as seções "Limitação até a fase 3" e "Limitação do fuso" saem.
  - AC: Os três documentos citam a chave e a rota de mídia; nenhum diz que o n8n envia pela Meta, que o prompt é colado no n8n ou que o bloco `ai` vem do `.env`; nenhum tem domínio, telefone ou e-mail real.

#### Testes com duas empresas (item 13)

- RF-55 [Ubiquitous]: Devem existir testes em `tests/Tenancy`, com `a` e `b`, provando: (1) segmentos, nomes e textos diferentes dão prompts diferentes pela API (RF-12); (2) a chave de `a` não vale em `b`, nem em outra conversa de `a`, nem vencida (RF-29); (3) o uso de `a` não soma em `b` (RF-41); (4) o teto de `a` para só a IA de `a` (RF-45); (5) a mídia de `a` não sai pela chave de `b` (RF-40); (6) desligar a IA em `a` não mexe em `b` (RF-07, RF-08); (7) os comandos agendados leem a configuração de cada empresa (RF-04); (8) a resposta da IA de `a` sai pelo token de `a` (RF-34); (9) a recusa de resposta velha de `a` não depende das mensagens de `b`, e vice-versa (RF-59).
  - AC: Para cada um dos 9 pontos existe pelo menos 1 teste verde em `tests/Tenancy` que usa `a` e `b`.
- RF-56 [Ubiquitous]: A suíte de hoje (295 arquivos PHP em `tests/`) deve continuar provando o mesmo comportamento; nenhum teste é apagado só para a suíte passar.
  - AC: Todo teste removido ou com afirmação mudada aparece listado na entrega com o comportamento que deixou de existir. A lista esperada tem só: as afirmações de `tests/Feature/Docs/AiWorkflowJsonTest.php` sobre o prompt colado, os nós de mídia da Meta, o envio pela Meta, a credencial da API, o `wamid` do envio e o fuso fixo (linhas 111, 142, 210, 238, 332, 429, 510, 521, 542); `tests/Feature/Config/AiNameTest.php` (nome do `.env`); a lista de tabelas centrais de `tests/Tenancy/CentralSchemaTest.php`; a contagem de permissões; as afirmações da lista de empresas só de leitura (fase 3, RF-32 dela) que passam a admitir o campo de teto; e afirmações de `tests/Feature/Docs/AgentDocsTest.php` que fixem a IA única, se houver.

#### O que não muda

- RF-57 [Ubiquitous]: O recebimento pelo webhook da empresa, as Actions `HandOffFromAi` e `CloseConversationByAi` e as rotas `handoff` e `close`, Conhecimento da IA, os sinos de hoje, o resumo ao fechar e a transcrição (com as chaves da plataforma no `.env`) não mudam de comportamento, salvo o destino escolhido (RF-25) e o nome da IA lido da empresa.
  - AC: Os testes dessas Actions, rotas e jobs passam sem mudança no que afirmam, salvo a origem do nome da IA.
- RF-58 [Ubiquitous]: A separação por empresa das fases 1 a 3 e o painel da plataforma (salvo o campo de teto) não mudam.
  - AC: Os pontos de `tests/Tenancy/IsolationMatrixTest.php`, `WhatsappIsolationMatrixTest.php` e `PlatformIsolationMatrixTest.php` continuam verdes.

### UI Requirements

- UI-01 [Ubiquitous]: A tela Configurações → IA deve ficar no mesmo grupo de Configurações da tela do WhatsApp, com seções: situação (ligada ou desligada, uso do mês); identidade (nome); segmento (lista com "rascunho" ao lado do nome dos segmentos em rascunho e o aviso para testar no Simulador); estilo; funções (as quatro "em breve" desabilitadas) e etapa de destino; texto da empresa (com contador de caracteres e limite); atendimento humano (horário, link); avisos (horas de silêncio, minutos, e-mails); prévia do prompt; links para o Simulador e o tutorial.
  - AC: A tela renderiza as nove seções; um segmento em rascunho mostra o texto "rascunho" ao lado do nome e o aviso; o Delivery de comida não mostra "rascunho".
- UI-02 [Event-Driven]: Quando a pessoa desliga a IA com conversas abertas com ela, a tela deve pedir confirmação dizendo quantas conversas serão transferidas à equipe.
  - AC: Com 3 conversas abertas com a IA, a confirmação cita 3; cancelar não desliga.
- UI-03 [Ubiquitous]: Os textos novos ficam em português, chamam a unidade de "empresa", não escrevem à mão o nome do produto nem o nome da IA (sempre lidos de `config('app.name')` e da configuração da empresa) e nunca "tenant" nem "inquilino".
  - AC: Nenhum texto novo em view, página, e-mail ou notificação contém "tenant" nem "inquilino"; com o nome da IA de `a` trocado para `Lia Inventada`, o menu, a coluna do quadro, o Simulador e as notas da IA de `a` mostram `Lia Inventada`.
- UI-04 [Ubiquitous]: As telas novas seguem o corte único em `lg` (`CLAUDE.md`, padrão 6): mesmo markup, alvo de toque de 44px, campo de texto com 16px; usam o build local, sem CDN.
  - AC: Nenhuma tela nova tem versão separada para celular; `npm run build` conclui com código 0; o HTML das telas novas não referencia script nem estilo de outro domínio.
- UI-05 [State-Driven]: Enquanto o uso do mês estiver a 80% ou mais do teto, a tela da IA e o sino dos administradores devem mostrar o uso (mensagens usadas, teto e percentual); no teto, a tela diz que a IA está parada até o mês seguinte ou até o dono subir o teto, e que a equipe continua atendendo.
  - AC: Com 8 de 10, a tela mostra "8 de 10" e 80%; com 10 de 10, mostra o aviso de IA parada; abaixo de 80%, o sino não aparece.
- UI-06 [Ubiquitous]: A lista de empresas do painel da plataforma deve mostrar o teto de cada empresa (o próprio ou "padrão" com o valor do config) e permitir trocá-lo, com o mesmo corte em `lg`.
  - AC: A coluna mostra "padrão (N)" sem valor próprio e o número com valor próprio; a troca funciona no celular e no computador.
- UI-07 [Ubiquitous]: O reenvio de uma resposta da IA com falha aparece no Chat como o das mensagens da equipe.
  - AC: Uma resposta da IA em `failed` mostra a situação e a ação de reenviar para quem pode reenviar mensagens da equipe.

### Contracts

- CT-01 (configuração da IA em `TenantSettings`): chaves novas na tabela `settings` de cada empresa, com leitores e gravadores em `TenantSettings`; valores e padrões do RF-01; nenhum segredo; nomes das chaves à escolha de quem constrói.
- CT-02 (catálogo de segmentos): estrutura no código, versionada, com os sete campos do RF-17 por segmento e um identificador estável (o que fica gravado em `TenantSettings`); trocar o texto de um segmento no código muda o prompt das empresas desse segmento na próxima chamada.
- CT-03 (`GET /api/integrations/conversations/{conversation}`): resposta de hoje mais dois campos de topo, o prompt montado (texto, RF-11) e o fuso de exibição da empresa (identificador IANA); bloco `ai` com os valores da empresa; cada item `ai` do `history` ganha a sua situação de entrega (RF-37). Nomes dos campos à escolha de quem constrói, registrados em `docs/api-n8n.md`.
- CT-04 (acionamento do n8n): `POST` ao `N8N_SIMULATION_WEBHOOK_URL` com `X-Platform-Secret` e corpo `{ conversation_id, message_id, company_url, <chave de acesso> }`. O nome do campo da chave é à escolha de quem constrói, registrado em `docs/api-n8n.md` e usado no `workflow.json`.
- CT-05 (autenticação por chave): cabeçalho próprio (nome à escolha, registrado em `docs/api-n8n.md`), aceito nas rotas do RF-28; respostas 401 dos RF-28 e RF-29 com `message` em português; segredo da API continua aceito nas rotas de hoje. A chave é guardada só como hash, com empresa, conversa e vencimento.
- CT-06 (`POST /api/integrations/conversations/{conversation}/ai-messages`): corpo `{ body, message_id, wamid?, <tokens>? }`, com `message_id` obrigatório (a mensagem do lead que a resposta atende, RF-59) e tokens como inteiros ≥ 0 de entrada e de saída (nomes à escolha, registrados em `docs/api-n8n.md`); 201 como hoje; 200 como hoje e também para a repetição com a mesma chave de acesso, com a mensagem já gravada (RF-38); 409 como hoje; código próprio de recusa por resposta velha, distinguível da 409 de hoje (RF-59); 422 para tokens inválidos e para `message_id` ausente ou que não é mensagem do lead da conversa.
- CT-07 (rota de mídia): `GET` em `/api/integrations/conversations/{conversation}/...` (caminho à escolha, registrado em `docs/api-n8n.md`) identificando a mensagem pelo `id` do `history`; resposta 200 com o arquivo e o tipo; 401 sem chave válida; 404 para mensagem de outra conversa ou sem arquivo; 4xx documentado para tipo não aceito ou acima do limite.
- CT-08 (tabela central de uso): migration em `database/migrations/`; colunas: empresa (id da `tenants`), mês (ano e mês), mensagens, tokens de entrada, tokens de saída, marcas de aviso de 80% e 100% enviados, datas; único por empresa e mês. Nome à escolha.
- CT-09 (teto mensal): chave de config com o padrão da plataforma, 3000 quando a variável de ambiente não tem valor (variável nova no `.env.example`, sem valor) e um valor opcional por empresa no banco central (coluna em `tenants` ou tabela própria, à escolha), nulo = padrão.
- CT-10 (permissão): `App\Enums\Permission::ConfigureAi` com valor `configurar_ia` (nome do caso à escolha), no papel Administrador por padrão.

### Non-Functional Requirements

- RNF-01 (portões): a suíte passa inteira (0 falhas); `vendor/bin/sail bin phpstan analyse --no-progress` no nível 7 termina com 0 erros, sem `ignoreErrors` e sem baseline; `vendor/bin/sail bin pint --dirty --format agent` não aponta nenhum arquivo; `npm run build` conclui com código 0.
- RNF-02 (isolamento): 0 prompts, chaves, mídias, usos, tetos, envios ou configurações que cruzem entre `a` e `b` nos 9 pontos do RF-55; os pontos das matrizes das fases 1 a 3 continuam verdes.
- RNF-03 (segredos): a chave de acesso aparece só no corpo do acionamento e é guardada só como hash; 0 ocorrências da chave em log, evento ou resposta da API; o fluxo do repositório tem 0 referências ao segredo da API e ao token da Meta; nenhum segredo real entra no repositório.
- RNF-04 (custo do prompt): o texto da empresa, o nome e o horário têm limite fixo no código; o prompt montado do segmento mais longo do catálogo, com o texto da empresa no limite, mede no máximo o tamanho de hoje do `docs/ia/prompt.md` mais o limite do texto da empresa (medido em caracteres na suíte e registrado na entrega).
- RNF-05 (atendimento humano): 0 operações da equipe recusadas por causa do teto ou da IA desligada (RF-45).
- RNF-06 (dados de exemplo): 0 dados reais no repositório; nomes, e-mails em `example.com`, textos de segmento, links e telefones de testes e documentos são inventados; os textos dos segmentos em "rascunho" são genéricos e não citam empresa real.
- RNF-07 (regras do repositório para quem executa): valem as regras absolutas do `CLAUDE.md`. Em especial: nada é lido, publicado ou alterado no n8n; nenhum `tenants:*` ou `platform:*` no ambiente local; nenhum `migrate:fresh`, `refresh`, `reset`, `rollback`, `db:wipe` nem `DROP` fora dos bancos de teste; as migrations centrais novas são aplicadas pelo dono; nenhum commit na `main`; nenhum `merge` ou `push` sem autorização escrita do dono no turno; o `.env` não é lido.
- RNF-08 (camadas): 0 regras de negócio em página Filament, componente Livewire, controller ou comando; 0 decisões de autorização por nome de papel.
- RNF-09 (duração da suíte): os bancos de empresa de teste continuam criados uma vez por rodada; a linha de base de `vendor/bin/sail test --compact` é medida na primeira tarefa do plano e registrada na entrega, com a duração final.
- RNF-10 (validade da chave): a chave vence no prazo fixo de 10 minutos do RF-27; 100% das chamadas com chave vencida respondem 401.

## FLEXIBLE (Implementation Suggestions)

- **Nomes.** Actions em `app/Actions/Ai/` (`SaveAiSettings`, `TurnAiOn`, `TurnAiOff`, `CreateSuggestedKnowledge`) com `AiSettingsActionNotAllowed`; página `app/Filament/Pages/AiSettings.php` e `AiTutorial.php`, ao lado de `WhatsappSettings`; `App\Support\AiSettings` como fachada tipada sobre `TenantSettings` (um valor por chave, ou uma chave JSON `ai_settings`); catálogo em `app/Support/Ai/SegmentCatalog.php` com um `readonly class Segment`; montador `App\Support\Ai\PromptBuilder` com a parte fixa num arquivo de texto versionado em `resources/ai/fixed.md` e os segmentos em `resources/ai/segments/*.md`.
- **Etapa de destino.** Reaproveitar `stages.receives_ai_handoff`: a Action de salvar marca a etapa escolhida e desmarca as outras, numa transação; `Stage::aiHandoffStage()` já a respeita. Evita mudar `HandOffFromAi`.
- **IA parada.** Um ponto único (`App\Support\AiAvailability::isStopped()`) consultado por `ReceiveWhatsappMessage::stageForNewConversation`, `HandleMetaWebhook` (antes de despachar), `TransferConversation`, `StartSimulation` e `SendSimulatedLeadMessage`.
- **Chave de acesso.** Tabela de empresa `ai_access_keys` (hash SHA-256, `conversation_id`, `expires_at`), que já isola por banco; ou cache com etiqueta da empresa (só pela fachada `Cache`, `CLAUDE.md`). Middleware novo `integration.access` que aceita a chave ou o segredo conforme a rota; o `{conversation}` da rota é comparado com o da chave. Limpeza pela agenda via `tenants:each` (por exemplo `ai:prune-access-keys` de hora em hora) ou `Prunable`. Cabeçalho sugerido: `X-Ai-Access-Key`; campo do corpo: `access_key`.
- **`N8nClient`.** Gerar a chave dentro de `HttpN8nClient::post`, no momento da chamada, para cada tentativa ganhar a sua (RF-33).
- **Envio da IA.** `RecordAiMessage` grava `delivery_status = pending` quando a conversa não é simulação e despacha `DeliverWhatsappMessage` com `afterCommit`; `signedText` devolve o corpo puro quando `type === Ai`. A vigia: um escopo que considera `awaiting_reply_since` restaurado quando o envio da IA falha (gravar `awaiting_reply_since` = momento da falha no `markFailed` de mensagem `ai`), mantendo a regra "qualquer resposta zera".
- **Uso e teto.** `App\Models\AiUsage` com `use CentralConnection`; soma com `INSERT ... ON CONFLICT DO UPDATE SET messages = messages + 1` para o RF-43; marcas de aviso gravadas na mesma linha com `UPDATE ... WHERE warned_80_at IS NULL` para mandar uma vez; teto por empresa numa coluna `ai_monthly_cap` em `tenants` (lembrar de `getCustomColumns`); config `services.ai_usage.default_monthly_cap` com `AI_MONTHLY_CAP_DEFAULT`. Job `HandOffOpenAiConversations` na fila `default`, levando a empresa como todo job.
- **Sino do teto.** Componente Livewire irmão de `AiReplyFailuresBell`, visível por policy de nível Administrador, lendo o uso do mês do banco central.
- **Lista da plataforma.** `TextInputColumn` ou ação de linha "Trocar teto" com policy `updateCap`; atualizar o teste de "sem ações de linha" da fase 3 para admitir só esta.
- **Tokens.** Anthropic devolve `usage.input_tokens`, `usage.output_tokens` (e de cache); OpenAI `usage.prompt_tokens`, `completion_tokens`: o nó "Validar resposta" normaliza para dois números.
- **Segmentos em rascunho.** Um molde comum (apresentar, entender a necessidade com as perguntas de qualificação, transferir) e só as perguntas e os itens de Conhecimento específicos por segmento; Delivery de comida escrito à parte, com exemplos de turno.
- **Testes.** `tests/Tenancy` com `TwoTenants`; fake do `N8nClient` capturando o corpo; `Http::fake` para a Meta; `travelTo` para o vencimento da chave e a virada do mês; `DB::table` central limpo entre testes como em `CentralSchemaTest`. Os testes de `tests/Feature` que dependem da IA ligada ligam-na no `beforeEach` (empresa nova nasce desligada).
- **DemoSeeder.** Deixar a IA das empresas `exemplo` e `exemplo2` desligada, com segmentos diferentes já escolhidos, para o dono testar no Simulador no local (decisão do dono, Q-03).
- **Resposta velha (RF-59).** Comparar pela ordem das mensagens `inbound` da conversa (id ou data de criação) dentro da mesma transação que grava; a conferência da chave repetida (RF-38) vem antes.
- **Ordem para o planejador.** (1) `TenantSettings` da IA e troca das leituras do `.env` (RF-01, RF-04), que mexe em muitos testes de uma vez; (2) chave de acesso e middleware; (3) envio pelo produto; (4) mídia; (5) prompt e catálogo; (6) tela, estilo, funções; (7) uso e teto; (8) fluxo e docs. Os itens 1 a 4 e 7 formam o "4a" das "Chamadas minhas"; 5 e 6 mais tutorial, o "4b". Por decisão do dono, o "4a" vai nas primeiras fases do plano, para o dono poder parar o `ralph.sh` depois delas; a RF-59 entra junto do envio pelo produto (3).

## Acceptance Criteria Summary

| ID | Criterion | Testable? |
|----|-----------|-----------|
| RF-01 | Configuração da IA em `TenantSettings`, com padrões | Sim |
| RF-02 | Gravação por Actions, não pela página | Sim |
| RF-03 | Permissão `configurar_ia` no Administrador; policy | Sim |
| RF-04 | Seis chaves saem do `.env`; tudo lê da empresa | Sim |
| RF-05 | Validação por campo com limites fixos | Sim |
| RF-06 | Ligar exige segmento, texto, função, credenciais do WhatsApp e etapa da IA | Sim |
| RF-07 | Desligar transfere as abertas com a IA por job | Sim |
| RF-08 | IA parada: conversa nova à equipe, sem acionar | Sim |
| RF-09 | Simulador funciona com a IA desligada | Sim |
| RF-10 | Prévia do prompt sem gravar; link ao Simulador | Sim |
| RF-11 | Prompt em partes, títulos de corte, marcadores do turno | Sim |
| RF-12 | `GET` entrega prompt e fuso da empresa | Sim |
| RF-13 | Parte fixa com os trechos protegidos | Sim |
| RF-14 | Persuasão só com fatos cadastrados | Sim |
| RF-15 | Texto da empresa sem títulos, marcadores ou excesso | Sim |
| RF-16 | Prompt da escola sai; regras gerais na parte fixa | Sim |
| RF-17 | Catálogo com 41 segmentos e sete campos | Sim |
| RF-18 | Só Delivery de comida "testado" | Sim |
| RF-19 | Delivery conduz o pedido e transfere resumido | Sim |
| RF-20 | Restrições de saúde (7 segmentos, mais farmácia) e advocacia | Sim |
| RF-21 | Escolher segmento preenche; troca confirma; Conhecimento sugerido | Sim |
| RF-22 | Estilo em quatro listas vira trecho | Sim |
| RF-23 | SDR e venda, juntas ou separadas | Sim |
| RF-24 | Venda só com o Conhecimento; transfere resumido | Sim |
| RF-25 | Transferência na etapa de destino | Sim |
| RF-26 | Funções "em breve" desabilitadas | Sim |
| RF-27 | Chave por acionamento, hash, no corpo, 10 minutos | Sim |
| RF-28 | Rotas aceitam a chave; escopo da conversa | Sim |
| RF-29 | Chave de outra empresa, conversa ou vencida: 401 | Sim |
| RF-30 | Chave fora de log; limpeza das vencidas | Sim |
| RF-31 | Fluxo sem segredo da API | Sim |
| RF-32 | Limite de requisições também com chave | Sim |
| RF-33 | Uma chave por tentativa | Sim |
| RF-34 | Produto grava e envia a resposta da IA | Sim |
| RF-35 | Simulação não envia | Sim |
| RF-36 | Situação de entrega, avisos e reenvio da IA | Sim |
| RF-37 | Envio falho conta como lead esperando; botão reenvia; situação no `history` | Sim |
| RF-38 | Tokens no `ai-messages`; idempotência mantida; uma gravação por chave | Sim |
| RF-39 | Rota de mídia pela chave, com limites | Sim |
| RF-40 | Mídia de fora, ausente ou grande recusada | Sim |
| RF-41 | Uso do mês no banco central, fuso da empresa | Sim |
| RF-42 | Teto padrão 3000 em config e por empresa | Sim |
| RF-43 | Soma correta com concorrência | Sim |
| RF-44 | Avisos de 80% e 100% uma vez por mês | Sim |
| RF-45 | No teto a IA para; equipe nunca bloqueada | Sim |
| RF-46 | Transferência em massa sempre que a IA para, uma vez | Sim |
| RF-47 | `ai-messages` nunca recusa pelo teto | Sim |
| RF-48 | Mês novo ou teto maior: IA volta | Sim |
| RF-49 | Dono troca o teto na lista, por Action e policy | Sim |
| RF-50 | `workflow.json` sem Meta, sem segredo, sem prompt colado | Sim |
| RF-51 | Nada publicado no n8n; passo do dono documentado | Sim |
| RF-52 | Tutorial da IA com seis passos | Sim |
| RF-53 | `CLAUDE.md`, `AGENTS.md`, `docs/agents/` atualizados | Sim (revisão do diff) |
| RF-54 | `api-n8n.md`, `workflow.md`, `prompt.md` atualizados | Sim |
| RF-55 | Testes com duas empresas nos 9 pontos | Sim |
| RF-56 | Suíte de hoje mantida; mudanças listadas | Sim (lista de testes mudados) |
| RF-57 | Webhook, handoff, close, Conhecimento, sinos intactos | Sim |
| RF-58 | Separação das fases 1 a 3 intacta | Sim |
| RF-59 | Resposta velha recusada quando o lead mandou mensagem mais nova | Sim |
| UI-01 | Tela da IA com nove seções; "rascunho" visível | Sim |
| UI-02 | Confirmação ao desligar com a contagem | Sim |
| UI-03 | Português, "empresa", nomes lidos da configuração | Sim |
| UI-04 | Corte em `lg`, build local | Sim |
| UI-05 | Uso a 80% e aviso de IA parada | Sim |
| UI-06 | Teto na lista da plataforma | Sim |
| UI-07 | Reenvio da resposta da IA no Chat | Sim |
| RNF-01 | Suíte, PHPStan nível 7, Pint e build verdes | Sim |
| RNF-02 | Zero cruzamento nos 9 pontos | Sim |
| RNF-03 | Chave só no acionamento; fluxo sem segredos | Sim |
| RNF-04 | Tamanho do prompt limitado e medido | Sim (registro na entrega) |
| RNF-05 | Equipe nunca bloqueada | Sim |
| RNF-06 | Zero dado real | Sim (revisão do diff) |
| RNF-07 | Regras absolutas cumpridas | Sim (revisão do histórico) |
| RNF-08 | Nenhuma regra em página, controller ou comando | Sim |
| RNF-09 | Bancos de teste uma vez por rodada; duração registrada | Sim |
| RNF-10 | Chave vencida sempre 401 | Sim |

Marcadores em aberto: 0. Os quatro marcadores da versão 1.0 (RF-20, RF-27, RF-37, RF-42) e as perguntas Q-01 a Q-07 foram resolvidos pelo dono em 2026-12-22 (ver "Decisões do dono (2026-12-22)").

**Tamanho da fase.** São 59 RFs, 7 UIs e 10 RNFs: no limite de uma rodada do `ralph.sh`. O dono decidiu manter uma SPEC só; o mapa abaixo serve de guia de ordem ao planejador, que põe o "4a" nas primeiras fases do plano para o dono poder parar o `ralph.sh` depois delas: **4a (motor)** RF-01 a RF-12 (com a parte fixa mínima e "Outro segmento"), RF-25, RF-27 a RF-49, RF-50 a RF-51, RF-53 a RF-59, UI-01 a UI-07 sem segmento, estilo e funções; **4b (catálogo)** RF-13 a RF-24, RF-26, RF-52 e o restante da UI-01.

## Distribution by Repo (if multi-repo)

| Repo | RFs | Contracts |
|------|-----|-----------|
| lara-ia-br (único) | RF-01 a RF-59, UI-01 a UI-07 | CT-01 a CT-10 |

O `docs/ia/workflow.json` é atualizado neste repositório; a publicação no n8n, a retirada das credenciais `Atendimento (X-Integration-Secret)` e `Meta WhatsApp (Bearer)` do n8n e a aplicação das migrations centrais são passos do dono, depois do merge.
