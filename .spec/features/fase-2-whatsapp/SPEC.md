# SPEC: fase-2-whatsapp

## Metadata
- Source: developer description via /plan (`docs/superpowers/specs/2026-12-20-produto-saas-fase-2-descricao.md`, seções "Descrição (colar no `/plan`)" e "Chamadas minhas neste documento"; contexto de produto em `docs/superpowers/specs/2026-12-18-produto-saas-roteiro-design.md`, seção "WhatsApp por empresa")
- Service: lara-ia-br
- Tier: complete
- Version: 1.1
- Architecture references: `AGENTS.md`, `docs/agents/architecture.md`, `docs/agents/domain_rules.md` (regras do dono em `CLAUDE.md`, seções "Empresas" e "Padrões técnicos")

## Context

Depois da fase 1 cada empresa tem o seu banco e o seu subdomínio, mas o WhatsApp ainda é um só: um `WHATSAPP_TOKEN` no `.env`, igual para todas as empresas, e as mensagens chegam por um webhook da Meta que aponta para o n8n, que as repassa ao sistema. Duas empresas reais não conseguem usar o WhatsApp ao mesmo tempo.

Nesta fase **o WhatsApp passa a ser de cada empresa**: ela informa as credenciais da própria conta da Meta numa tela de configurações, a Meta fala direto com o produto no subdomínio da empresa (com a assinatura conferida) e o envio da equipe sai com o token dela. As respostas da IA **continuam saindo pelo n8n** nesta fase.

**Decisões já tomadas pelo dono (não são perguntas em aberto):**

- A Meta fala direto com o produto; o n8n deixa de receber o webhook da Meta e passa a ser acionado só pelo produto. "Manter o n8n na frente" e "um aplicativo da Meta da plataforma" foram descartadas.
- As respostas da IA continuam saindo pelo n8n, com a credencial da Meta que o dono põe lá. Até a fase 3, a IA só responde de verdade para a empresa cujo token e cujo segredo da API estão no n8n; para as outras, a equipe atende normalmente.
- A rota `POST /api/integrations/whatsapp/inbound` continua existindo, sem mudança, embora o fluxo deixe de usá-la.
- O webhook grava dentro da requisição, sem pôr o lote numa fila.
- Cada empresa cria o próprio aplicativo na Meta: o segredo do aplicativo e o código de verificação são por empresa.
- A tela de configurações é guardada por uma permissão nova, dada a Administrador e Super Admin por padrão.
- "Buscar da Meta" só lê. O tutorial sai com o texto e o lugar das imagens; as capturas são do dono. A tabela central de números não tem tela nesta fase.
- Dois pontos da revisão da fase 1 entram nesta fase: a sonda `/up` e a validade da trava da colheita das 03:00 (RF-63 e RF-64).

**Decisões do dono na clarificação (versão 1.1):**

- Erro inesperado num item do lote responde 500 à Meta, depois de tratar os outros itens, para ela reenviar; recusado, ignorado, duplicado e corpo estranho continuam 200 (RF-21, RF-22, CT-02).
- Empresa sem IA no n8n: nenhuma configuração nova. O passo de operação fica documentado: desligar "atendida pela IA" na etapa, pela tela de Etapas de hoje, e as conversas novas vão direto para a equipe (RF-58).
- O acionamento da IA é um job em fila, com até 3 tentativas espaçadas; a vigia `ai:watch-replies` continua com as regras de hoje (RF-26, RF-30).
- `/up` responde 200 em qualquer host, antes da decisão por host (RF-63).
- A tela só troca credenciais, não as apaga (RF-04).
- Validade das travas da agenda: 15 minutos na colheita das 03:00 e 5 minutos em `ai:watch-replies` (RF-64).
- Modelo cujo cabeçalho ou botão exige variável ou mídia aparece como "não cadastrável" (RF-43).
- A marca do Chat para empresa sem token passa a ser `Não enviada: WhatsApp não configurado nesta empresa` (RF-33).

**Ponto de partida:** não existe instalação com dados nem empresa com WhatsApp ligado. Não há conversão: cada empresa informa as credenciais na tela.

**Regras de arquitetura que esta SPEC respeita (fonte entre parênteses):**

- Camadas: middleware cuida de empresa pelo host e de segredo; controllers fazem validação de forma, chamam a Action e serializam; telas (`app/Filament`, `app/Livewire`) não guardam regra de negócio; Actions guardam regra, transação, trava de linha e despacho de job depois do commit; jobs entregam à Meta e baixam mídia; Services são o cliente de cada integração atrás de interface (`docs/agents/architecture.md`, "Layer responsibilities").
- Regra de negócio fica em `app/Actions/`, uma classe por operação, método `handle()`; as Actions são o contrato que a API do n8n e a IA chamam. Nenhum `handle()` de `app/Actions/Atendimento` ou `app/Actions/Contacts` recebe empresa (`AGENTS.md`, "Convenções gerais"; `CLAUDE.md`, "Empresas").
- Autorização só em policies e no `Gate::before` do Super Admin, por permissão (`App\Enums\Permission`, lista fixa) e nível (`App\Support\RoleHierarchy`), nunca por nome de papel. Permissão nova entra em `App\Enums\Permission`, em `UserRole::permissions()` e num método de instalação de `InitialContent` (`docs/agents/domain_rules.md`, "Papéis e permissões").
- Integrações externas atrás de interface em `app/Services/<Nome>/`, com implementação real, "não configurada" e fake em `tests/Support/` (`AGENTS.md`).
- Nunca chamar `WhatsappCloudApi` de tela, controller ou Action de outro assunto; mensagem da equipe só nasce pelas Actions de envio, que despacham `DeliverWhatsappMessage` depois do commit (`AGENTS.md`, "Never in this repository"; `CLAUDE.md`, padrão 1).
- Configurações da empresa na tabela `settings` do banco dela, lidas por `App\Support\TenantSettings`, com segredo cifrado (`AGENTS.md`, "Empresas").
- Dentro de uma empresa só a fachada `Cache` e o helper `cache()` são separados por empresa; `Cache::store()`, `Cache::driver()` e `Cache::lock()` não (`CLAUDE.md`, "Empresas").
- Migration de tabela de negócio vai em `database/migrations/tenant/`; o banco central guarda só o que é da plataforma (`AGENTS.md`, "Empresas").
- Toda separação nova entre empresas ganha um teste em `tests/Tenancy` com as duas empresas (`CLAUDE.md`, "Ambiente").
- Tempo real pelos observers e por `App\Support\Realtime`, depois do commit; falha do Reverb não quebra a operação (`AGENTS.md`, "Dados e infraestrutura").
- Nome do produto de `config('app.name')`, nome da IA de `config('services.n8n.ai_name')` e domínio do produto de `config('tenancy.product_domain')`, nunca escritos à mão (`AGENTS.md`, "Never in this repository").

**Achados no código que a fase precisa cobrir (verificados em 2026-12-20, branch `dev`, commit `96abb5a`):**

| Hoje | Onde |
|---|---|
| Token único lido do `.env` | `config/services.php:39`; ligação do cliente em `app/Providers/AppServiceProvider.php:57-65`; `GraphWhatsappCloudApi` recebe o token no construtor (`app/Services/Whatsapp/GraphWhatsappCloudApi.php:18`) |
| `WHATSAPP_TOKEN` em arquivos versionados | `.env.example:78`; `phpunit.xml:50`; `tests/Feature/Config/EnvExampleTest.php:66`; `docs/api-n8n.md:286`; `docs/envio-whatsapp.md:13,26,36`; `docs/ia/workflow.md:143` |
| "Sem token" decide o que a equipe vê e o que as Actions fazem | `WhatsappCloudApi::isConfigured()` (`app/Services/Whatsapp/WhatsappCloudApi.php:12`), consultado em `app/Actions/Atendimento/SendAgentMessage.php:48`, `SendAgentMedia.php:133`, `SendTemplateMessage.php:47`, `SwitchConversationNumber.php:34` e `app/Livewire/Chat/ConversationThread.php:557` |
| Marca de mensagem não enviada | `Não enviada: WhatsApp desligado neste ambiente` (`resources/views/components/chat/delivery-status.blade.php:33`) |
| Entrada das mensagens só pelo n8n, com o segredo da API | `routes/api.php:11`; `app/Http/Controllers/Api/Integrations/WhatsappInboundController.php:23`; o corpo é o objeto `value` do webhook (`tests/Fixtures/meta/inbound-mixed.json`) |
| Actions de recebimento | `ReceiveWhatsappMessage::handle(InboundWhatsappMessage, ?string $phoneNumberId)` (`app/Actions/Atendimento/ReceiveWhatsappMessage.php:40`), que despacha `ProcessInboundMedia` (`:111`); `RecordWhatsappStatuses::handle(array)` (`app/Actions/Atendimento/RecordWhatsappStatuses.php:22`) |
| Aviso de número recusado | `RefusedWhatsappNumberAlerter::report()` (`app/Support/RefusedWhatsappNumberAlerter.php:22`) |
| Verificação do webhook e filtro por conversa feitos no n8n | `docs/ia/workflow.md:22` (403 quando o código não confere) e `docs/ia/workflow.md:32` (fica só a mensagem mais nova de cada conversa) |
| O produto só aciona o n8n no Simulador e em "Fazer a IA responder" | `N8nClient::triggerReply` (`app/Services/N8n/N8nClient.php:22`), chamado em `app/Actions/Atendimento/RequestAiReply.php:73`; `triggerSimulation` em `app/Actions/Atendimento/SendSimulatedLeadMessage.php:45`; corpo com `company_url` (`app/Services/N8n/HttpN8nClient.php:47`) |
| No fluxo, o caminho acionado pelo produto já passa pela mídia | Em `docs/ia/workflow.json`, "Decidir" → "Rota" → "Mídia: listar" fica no caminho comum e usa o `media_id` do histórico da API (`app/Http/Resources/Integrations/MessageResource.php:29`); a frase de `docs/ia/workflow.md:103` fala só do Simulador, que manda só texto |
| Números e modelos cadastrados à mão, sem Action | `app/Filament/Resources/WhatsappNumbers/Schemas/WhatsappNumberForm.php:42-49`; `app/Filament/Resources/WhatsappTemplates/Schemas/WhatsappTemplateForm.php:25-28`; guardados por `gerenciar_whatsapp` (`app/Policies/WhatsappRegistryPolicy.php:45-48`) |
| `phone_number_id` único só dentro do banco da empresa | `database/migrations/tenant/2026_12_19_100500_create_whatsapp_numbers_table.php:16` |
| Modelo pertence a um número; único por número, nome e idioma | `database/migrations/tenant/2026_12_19_100600_create_whatsapp_templates_table.php:14,26` |
| Lista fixa de 8 permissões; `gerenciar_whatsapp` só de Administrador para cima | `app/Enums/Permission.php:10-17`; `app/Enums/UserRole.php:44` |
| Configurações da empresa: só segredo da API e fuso | `app/Support/TenantSettings.php:20-22` |
| Grupos de navegação do painel: IA, Cadastros, Marketing | `app/Providers/Filament/AdminPanelProvider.php:61-66` |
| Limitador `integrations` (300/min por empresa e IP) aplicado a todo o grupo `api` | `bootstrap/app.php:48`; `app/Providers/AppServiceProvider.php:111` |
| `/up` responde 404 em host desconhecido, porque a decisão por host vem antes de tudo | `bootstrap/app.php:26,37`; `tests/Tenancy/HostRoutingTest.php:90` |
| Trava da colheita das 03:00 sem validade própria | `routes/console.php:23` |
| Testes da fase 1 que fixam "nenhuma página nova" | `tests/Feature/Config/RepositoryAuditTest.php:190,220` |
| Testes que fixam o fluxo com o webhook da Meta no n8n | `tests/Feature/Docs/AiWorkflowJsonTest.php:48,183,402,412` |

**Leituras desta SPEC que o dono confirma ao aprovar (derivadas do texto ou de precedente no código, não de escolha livre):**

1. Assinatura recusada no `POST` responde 401, como a API já responde a segredo errado (`app/Http/Middleware/EnsureIntegrationSecret.php`); código de verificação que não confere responde 403, como o fluxo faz hoje (`docs/ia/workflow.md:22`).
2. "Sempre 200 quando a assinatura confere" vale para item recusado, ignorado ou duplicado e para corpo que não é JSON ou não é do WhatsApp. Item que falha por erro inesperado do produto é outro caso, decidido pelo dono: os outros itens são tratados e a resposta é 500, para a Meta reenviar o lote; o que já foi gravado volta como duplicado (RF-22, CT-02).
3. Quando um lote traz várias mensagens da mesma conversa, o produto aciona o fluxo uma vez por conversa, com a mensagem mais nova, como o nó "Filtro" faz hoje (RF-27).
4. Como "a IA de pré-atendimento não muda", o fluxo documentado continua baixando imagem e PDF da Meta com a credencial do n8n. Os nós de mídia já estão no caminho comum, depois de "Decidir", e por isso já servem ao caminho acionado pelo produto: nenhum nó de mídia é religado, só saem os nós da Meta e o "Inbound" (RF-58).
5. O tutorial é guardado pela mesma permissão da tela de configurações (RF-55).
6. Número inativo continua ocupando o seu `phone_number_id` na tabela central: ela só muda em criar, trocar e apagar (RF-50).

## AS IS — Estado atual

```mermaid
flowchart LR
  Meta["Meta WhatsApp Cloud API"] -->|"webhook único"| N8N["n8n<br/>verificação, Inbound, Filtro"]
  N8N -->|"POST /api/integrations/whatsapp/inbound<br/>X-Integration-Secret da empresa"| Inbound["WhatsappInboundController"]
  Inbound --> Receber["ReceiveWhatsappMessage<br/>RecordWhatsappStatuses"]
  Receber --> DBE[("Banco da empresa")]
  Receber -->|"fila media"| Midia["ProcessInboundMedia"]
  Equipe["Equipe no Chat"] --> Envio["Actions de envio"]
  Envio --> DBE
  Envio -->|"fila whatsapp"| Entrega["DeliverWhatsappMessage"]
  Midia --> Api["WhatsappCloudApi"]
  Entrega --> Api
  Env[".env WHATSAPP_TOKEN<br/>um para todas as empresas"] --> Api
  Api -->|"Graph API"| Meta
  N8N -->|"resposta da IA<br/>credencial da Meta do n8n"| Meta
  Painel["Simulador e Fazer a IA responder"] -->|"triggerSimulation e triggerReply<br/>X-Platform-Secret + company_url"| N8N
  Cadastros["Números e Modelos de mensagens<br/>cadastro à mão"] --> DBE
```

Hoje a Meta fala com o n8n, que confere o código de verificação, repassa cada evento à API da empresa com o segredo dela e decide quando a IA responde. O envio da equipe e a baixa de mídia usam um token único do `.env`, e o `phone_number_id` só é único dentro do banco de cada empresa.

## TO BE — Estado proposto

```mermaid
flowchart LR
  Meta["Meta WhatsApp Cloud API"] -->|"GET de verificação e POST assinado<br/>no subdomínio da empresa"| NEW_Webhook["Webhook da Meta no produto (novo)<br/>código de verificação e X-Hub-Signature-256"]
  NEW_Webhook -->|"assinatura errada, ausente ou de outra empresa"| NEW_Recusa["401, nada gravado (novo)"]
  NEW_Webhook --> Receber["ReceiveWhatsappMessage<br/>RecordWhatsappStatuses"]
  Receber --> DBE[("Banco da empresa")]
  Receber -->|"fila media"| Midia["ProcessInboundMedia"]
  NEW_Webhook -->|"conversa com a IA, depois do commit<br/>job em fila, até 3 tentativas"| NEW_Acionar["Acionar a IA (novo)<br/>triggerReply com company_url"]
  NEW_Acionar --> N8N["n8n (alterado)<br/>sem webhook da Meta, só acionado pelo produto"]
  Painel["Simulador e Fazer a IA responder"] -->|"triggerSimulation e triggerReply"| N8N
  N8N -->|"resposta da IA<br/>credencial da Meta do n8n"| Meta
  N8N -.->|"rota mantida, sem uso pelo fluxo"| Inbound["WhatsappInboundController"]
  Equipe["Equipe no Chat"] --> Envio["Actions de envio"]
  Envio --> DBE
  Envio -->|"fila whatsapp"| Entrega["DeliverWhatsappMessage"]
  Midia --> Api["WhatsappCloudApi (alterado)<br/>token da empresa iniciada"]
  Entrega --> Api
  NEW_Cfg["Configurações da empresa (alterado)<br/>conta da Meta, token e segredo do aplicativo cifrados,<br/>código de verificação"] --> Api
  NEW_Cfg --> NEW_Webhook
  NEW_Tela["Configurações, WhatsApp (novo)<br/>Testar conexão, endereço e código para copiar"] --> NEW_Cfg
  NEW_Tela --> NEW_Tutorial["Tutorial da Meta (novo)"]
  NEW_Tela -->|"Testar conexão"| Api
  Cadastros["Números e Modelos de mensagens (alterado)<br/>Buscar da Meta"] --> Api
  Cadastros --> DBE
  Cadastros -->|"criar, trocar e apagar número"| NEW_Central[("Banco central (alterado)<br/>número da Meta para empresa")]
  Api -->|"Graph API"| Meta
```

Nós novos e alterados e os requisitos que os realizam: tela Configurações → WhatsApp e configurações da empresa (RF-01 a RF-11, UI-01 a UI-04, CT-05, CT-06); webhook da Meta no produto e a recusa (RF-12 a RF-24, CT-01, CT-02); acionar a IA (RF-25 a RF-30, CT-03); `WhatsappCloudApi` com o token da empresa (RF-31 a RF-36, CT-04, CT-07); "Testar conexão" (RF-37 a RF-39, UI-05); "Buscar da Meta" em Números e Modelos (RF-40 a RF-45, UI-06); tabela central número → empresa (RF-46 a RF-52, CT-08); tutorial (RF-53 a RF-55, UI-07); n8n sem o webhook da Meta, só nos documentos (RF-56 a RF-60). A rota `whatsapp/inbound` e as Actions aparecem sem mudança de contrato (RF-69 a RF-71, CT-09).

## Scope

- **In**:
  - Tela Configurações → WhatsApp no painel da empresa, com permissão nova (item 1).
  - Endereço de webhook e código de verificação por empresa, mostrados para copiar (item 2).
  - Rota pública do webhook da Meta no subdomínio da empresa: verificação e recebimento assinado (item 3).
  - Acionar o fluxo da IA quando uma mensagem recebida é gravada numa conversa que está com a IA (item 4).
  - `WhatsappCloudApi` com o token da empresa iniciada; `WHATSAPP_TOKEN` deixa de ser lido (item 5).
  - "Testar conexão" (item 6).
  - "Buscar da Meta" em Números e em Modelos de mensagens (item 7).
  - Tabela central número da Meta → empresa (item 8).
  - Tutorial da Meta dentro do painel, com lugar marcado para as imagens (item 9).
  - `docs/envio-whatsapp.md`, `docs/api-n8n.md`, `docs/ia/workflow.md`, `docs/ia/workflow.json` e `CLAUDE.md` atualizados (item 10).
  - Testes com duas empresas para cada separação nova (item 11).
  - Dois pontos da revisão da fase 1: sonda `/up` e validade da trava da colheita das 03:00; por decisão do dono, também a validade da trava de `ai:watch-replies`.
- **Out**:
  - Apagar o token ou o segredo do aplicativo pela tela (a tela só troca).
  - Chave por empresa para ligar ou desligar a IA (o passo de operação é desligar "atendida pela IA" na etapa, e fica só documentado).
  - Configurações → IA e nome da IA por empresa.
  - Envio das respostas da IA pelo produto e entrega de mídia ao fluxo pela API (fase 3).
  - Situação de entrega das mensagens da IA.
  - Painel do dono da plataforma e tela para ele ver a tabela de números.
  - Limites de números por plano; planos, cadastro público e cobrança.
  - Cadastro embutido da Meta.
  - Criar ou editar modelos na Meta pelo produto (só buscar os aprovados).
  - Mudar o fuso ou o segredo da API por tela.
  - As imagens do tutorial (são do dono).
  - Retirar a rota `POST /api/integrations/whatsapp/inbound` (fica para a fase 3).
  - Pôr o lote do webhook numa fila.
  - Publicar, ler ou alterar qualquer coisa no n8n; chamar a Meta de verdade.
  - `tenants:create` apagar o banco de uma empresa não pronta (fase 4).
  - Conversão de dados: não há instalação com WhatsApp ligado.
  - Mudança em: as Actions de envio e de recebimento e as suas regras (janela de 24 horas por número, retomada, troca de número, situação de entrega, nome de quem atende na mensagem), o Chat, o quadro, contatos, papéis e permissões existentes, a IA de pré-atendimento, o Simulador, a separação por empresa da fase 1, o formato da API `integrations/*`.
  - Limitação conhecida e aceita até a fase 3: a IA só responde de verdade para a empresa cujo token da Meta e cujo segredo da API estão no n8n; nas outras, o fluxo é acionado, a API recusa o segredo (401) e a equipe atende.
  - Limitação conhecida e aceita: `WHATSAPP_GRAPH_VERSION` e `WHATSAPP_MARKETING_COST_FACTOR` continuam no `.env`, iguais para todas as empresas.

## RIGID (Non-Negotiable)

Vocabulário: **empresa** é a unidade isolada da fase 1; **credenciais do WhatsApp** são o identificador da conta do WhatsApp na Meta, o token de acesso e o segredo do aplicativo; **código de verificação** é o texto que a Meta devolve no `hub.verify_token`; **webhook da empresa** é a rota pública nova, no subdomínio dela; **com a IA** é a conversa aberta cuja etapa tem `handled_by_ai`; **permissão de configurações** é a permissão nova do RF-06.

### Functional Requirements

#### Configurações → WhatsApp: credenciais (item 1)

- RF-01 [Ubiquitous]: Cada empresa deve guardar, nas configurações do banco dela, o identificador da conta do WhatsApp na Meta, o token de acesso e o segredo do aplicativo; os três são independentes (cada um pode estar preenchido ou não).
  - AC: Depois de salvar os três em A, a leitura dentro de A devolve os três valores e a leitura dentro de B devolve os três ausentes.
- RF-02 [Ubiquitous]: O token de acesso e o segredo do aplicativo devem ficar cifrados em repouso na tabela `settings` do banco da empresa (verified at `database/migrations/tenant/2026_12_19_101700_create_settings_table.php`).
  - AC: O valor bruto das duas linhas no banco de A é diferente do texto informado e não o contém; só a aplicação, com a chave dela, lê o texto; um valor que a chave não consegue ler conta como ausente, como já acontece com o segredo da API (verified at `app/Support/TenantSettings.php:20`).
- RF-03 [Event-Driven]: Quando uma pessoa com a permissão de configurações salva um token ou um segredo do aplicativo novos, o sistema deve substituir o valor guardado, que passa a valer na leitura seguinte, sem reinício de worker.
  - AC: Depois de trocar o token de A de `T1` para `T2`, o próximo envio de A leva `T2` e nenhuma chamada leva `T1`; depois de trocar o segredo do aplicativo, um `POST` assinado com o segredo antigo responde 401 e com o novo responde 200.
- RF-04 [Unwanted]: Se a tela for salva com o campo do token ou do segredo do aplicativo vazio, então o sistema deve manter o valor já guardado.
  - AC: Com token e segredo salvos, salvar a tela mudando só o identificador da conta deixa o token e o segredo como estavam.
  - Decisão do dono: a tela só troca credenciais; ela não tem ação de apagar o token nem o segredo do aplicativo nesta fase.
  - AC: A tela não tem ação de remover token ou segredo; nenhum caminho da tela deixa uma credencial já salva como ausente.
- RF-05 [Ubiquitous]: O token de acesso e o segredo do aplicativo nunca devem voltar ao navegador nem aparecer em log, em resposta HTTP, em notificação, em mensagem de erro ou em rastro de exceção.
  - AC: Com token `tok-teste-123` e segredo `seg-teste-456` salvos em A: o HTML da tela e o estado do componente enviado ao navegador não contêm nenhum dos dois; depois de exercitar salvar, "Testar conexão" com erro da Meta, envio com falha, webhook com assinatura errada e uma exceção forçada em cada um desses caminhos, o conteúdo do log da suíte não contém nenhum dos dois.
- RF-06 [Ubiquitous]: A tela Configurações → WhatsApp, o tutorial (RF-53) e as operações de salvar credenciais, trocar o código de verificação e "Testar conexão" devem ser guardados por uma permissão nova da lista fixa `App\Enums\Permission` (verified at `app/Enums/Permission.php:8`), diferente de `gerenciar_whatsapp` (verified at `app/Enums/Permission.php:14`), que continua guardando Números e Modelos de mensagens.
  - AC: A lista fixa passa de 8 para 9 permissões; uma pessoa sem a permissão nova recebe 403 na tela e no tutorial e não vê os itens no menu, mesmo tendo `gerenciar_whatsapp`; uma pessoa com a permissão nova e sem `gerenciar_whatsapp` abre a tela e não abre Números do WhatsApp.
- RF-07 [Ubiquitous]: A permissão de configurações deve ser dada, no conteúdo inicial de toda empresa criada, aos papéis de sistema de nível Administrador ou acima, e a nenhum papel de nível menor.
  - AC: Numa empresa recém-criada, `administrador` e `super_admin` têm a permissão; `gerente` e `atendente` não têm.
- RF-08 [Ubiquitous]: A decisão de quem pode salvar, trocar o código e testar deve ficar em policy, por permissão, e a gravação das credenciais em Action; a página só chama as duas.
  - AC: Um papel criado pela empresa, de nível 15 e com a permissão de configurações marcada, abre a tela e salva; o papel `gerente` sem a permissão não abre; chamar a operação de salvar sem passar pela página, autenticado sem a permissão, é recusado.

#### Endereço de webhook e código de verificação (item 2)

- RF-09 [Ubiquitous]: A tela deve mostrar o endereço de webhook da empresa, no subdomínio dela, montado com o esquema e a porta de `APP_URL` e o domínio do produto da configuração, como toda URL de empresa (verified at `app/Support/TenantUrl.php:27`).
  - AC: Em A a tela mostra um endereço que começa pela base da URL de A e em B pela base da URL de B; o endereço mostrado é exatamente o da rota do CT-01; o domínio do produto não está escrito à mão na view nem no teste.
- RF-10 [Ubiquitous]: Cada empresa deve ter um código de verificação gerado pelo produto, nunca digitado pela pessoa, mostrado na tela para copiar.
  - AC: Ao abrir a tela pela primeira vez numa empresa sem código, um código é gerado e mostrado; abrir a tela de novo mostra o mesmo código; os códigos de A e de B são diferentes.
- RF-11 [Event-Driven]: Quando uma pessoa com a permissão de configurações pede um código de verificação novo, o sistema deve gerar outro código, mostrá-lo e invalidar o antigo na hora.
  - AC: Logo depois da troca em A, a verificação da Meta com o código antigo responde 403 e com o novo responde 200 com o desafio; o código de B não muda.

#### Webhook da Meta: verificação (item 3)

- RF-12 [Event-Driven]: Quando a Meta chama o webhook da empresa com `GET`, `hub.mode=subscribe`, `hub.verify_token` igual ao código de verificação da empresa do host e `hub.challenge`, o sistema deve responder 200 com o valor de `hub.challenge` como corpo, sem mais nada.
  - AC: No host de A, com o código de A e `hub.challenge=1158201444`, a resposta é 200 e o corpo é exatamente `1158201444`.
- RF-13 [Unwanted]: Se o `hub.verify_token` estiver ausente ou for diferente do código da empresa do host, ou se `hub.mode` não for `subscribe`, ou se a empresa não tiver código, então o sistema deve responder 403 sem devolver o desafio.
  - AC: No host de B, a verificação com o código de A responde 403 e o corpo não contém o desafio; o mesmo para código ausente, código errado, `hub.mode` diferente de `subscribe` e empresa sem código gravado.
- RF-14 [Ubiquitous]: O webhook da empresa deve ser uma rota pública, sem sessão e sem o segredo da API, fora do prefixo `integrations` (verified at `routes/api.php:10`), que só responde no host de uma empresa pronta.
  - AC: A rota responde sem cookie e sem `X-Integration-Secret`; o caminho dela não começa por `/api/integrations/`; no domínio central e num subdomínio desconhecido ou de empresa não pronta, `GET` e `POST` nela respondem 404.

#### Webhook da Meta: recebimento (item 3)

- RF-15 [Event-Driven]: Quando chega um `POST` no webhook da empresa, o sistema deve conferir o cabeçalho `X-Hub-Signature-256` contra o HMAC-SHA256 do corpo bruto, byte a byte como chegou, com o segredo do aplicativo da empresa do host, antes de ler o conteúdo e antes de qualquer gravação.
  - AC: Um corpo assinado com o segredo de A, enviado ao host de A, é aceito; o mesmo corpo com um espaço a mais, mantendo a assinatura original, é recusado.
- RF-16 [Unwanted]: Se a assinatura estiver ausente, mal formada, errada ou feita com o segredo de outra empresa, então o sistema deve responder 401 e não gravar nada.
  - AC: Para cada um dos quatro casos, a resposta é 401 e, depois dela, a contagem de contatos, conversas e mensagens de A e de B é a mesma de antes, nenhum job foi despachado, nenhum e-mail foi posto em fila e o fluxo da IA não foi acionado. O caso "outra empresa" é: corpo assinado com o segredo de A, enviado ao host de B.
- RF-17 [Unwanted]: Se a empresa do host não tiver segredo do aplicativo configurado, então o `POST` no webhook dela deve responder 404, com ou sem assinatura.
  - AC: Com A sem segredo do aplicativo (estado montado pelo teste direto nas configurações) e o de B presente, o `POST` em A responde 404 e não grava nada; em B continua respondendo 200 para corpo bem assinado.
- RF-18 [Event-Driven]: Quando a assinatura confere, o sistema deve gravar cada mensagem do lote pela Action `ReceiveWhatsappMessage` (verified at `app/Actions/Atendimento/ReceiveWhatsappMessage.php:40`), com o `phone_number_id` do evento, e aplicar os avisos de entrega pela Action `RecordWhatsappStatuses` (verified at `app/Actions/Atendimento/RecordWhatsappStatuses.php:22`), dentro da empresa do host, sem mudar nenhuma das duas.
  - AC: O conteúdo de `tests/Fixtures/meta/inbound-mixed.json`, posto no envelope da Meta e assinado com o segredo de A, cria em A os mesmos contatos, conversas e mensagens que o mesmo conteúdo cria hoje por `POST /api/integrations/whatsapp/inbound`; um aviso `delivered` de uma mensagem enviada por A avança a situação dela em A.
- RF-19 [Ubiquitous]: O envelope da Meta pode trazer várias entradas e várias mudanças; o sistema deve tratar todas as mudanças de mensagens do lote, na ordem em que vieram.
  - AC: Um lote com 2 entradas, cada uma com 1 mudança de mensagens e 1 mensagem, grava as 2 mensagens; um lote com 1 mudança de outro campo e 1 de mensagens grava só a de mensagens e responde 200.
- RF-20 [Ubiquitous]: As regras de recebimento de hoje continuam valendo no webhook: idempotência pelo id da Meta; número desconhecido ou inativo recusado com aviso por `RefusedWhatsappNumberAlerter` (verified at `app/Support/RefusedWhatsappNumberAlerter.php:22`); enquanto a empresa não tem nenhum número cadastrado, tudo é aceito; mídia baixada por `ProcessInboundMedia` (verified at `app/Actions/Atendimento/ReceiveWhatsappMessage.php:111`); reação ignorada.
  - AC: O mesmo lote enviado duas vezes deixa 1 mensagem por id da Meta; um lote com `phone_number_id` que a empresa não cadastrou, numa empresa com número cadastrado, não cria conversa, registra a recusa no log e põe em fila 1 e-mail aos Administradores; uma mensagem de imagem despacha 1 job `ProcessInboundMedia` na empresa do host.
- RF-21 [Ubiquitous]: Quando a assinatura confere e nenhum item falha por erro inesperado (RF-22), a resposta deve ser 200, mesmo que um item do lote seja recusado (número não cadastrado, telefone não reconhecido), ignorado ou duplicado, e mesmo que o corpo não seja JSON ou não seja um evento do WhatsApp.
  - AC: Um lote com 1 mensagem válida, 1 de número não cadastrado e 1 duplicada responde 200 e grava só a válida; um corpo `nao-e-json` bem assinado responde 200 e não grava nada; um evento bem assinado de outro produto da Meta responde 200 e não grava nada.
- RF-22 [Unwanted]: Se, com a assinatura conferida, um item do lote (mensagem ou aviso de entrega) falhar por erro inesperado do produto, então o sistema deve seguir com os outros itens do lote, registrar a falha no log com o id da Meta do item, sem o conteúdo da mensagem, e responder 500 no fim, para a Meta reenviar o lote; no reenvio, o que já foi gravado volta como duplicado e não é gravado nem aciona a IA de novo.
  - AC: Num lote de 2 mensagens em que a primeira lança uma exceção forçada, a segunda é gravada, a resposta é 500 e existe 1 linha de log de erro com o id da Meta da primeira e sem o texto dela; reenviado o mesmo lote sem a falha, a resposta é 200, a primeira é gravada, a segunda continua 1 só e a IA não é acionada de novo pela segunda; o corpo da resposta 500 não traz rastro de exceção nem conteúdo de mensagem.
- RF-23 [Ubiquitous]: Um `POST` bem assinado nunca deve ser recusado pelo limitador de 300 requisições por minuto da API `integrations/*` (verified at `app/Providers/AppServiceProvider.php:111` e `bootstrap/app.php:48`).
  - AC: 301 requisições bem assinadas do mesmo IP ao webhook de A, dentro do mesmo minuto, respondem todas 200; o limitador de `integrations/*` continua respondendo 429 na 301ª requisição às rotas dele.
- RF-24 [Ubiquitous]: A resposta à Meta não deve esperar nenhuma chamada a serviço externo (Meta, n8n, provedor de transcrição, servidor de e-mail).
  - AC: Com as respostas HTTP falsas da suíte, durante o tratamento de um lote com texto, imagem e uma conversa com a IA, nenhuma requisição a esses serviços é feita antes de a resposta 200 ser devolvida; a baixa de mídia está na fila `media`, o e-mail de recusa está em fila e o acionamento da IA está num job em fila (RF-26). O aviso de tempo real ao Reverb não entra nessa conta: é da própria instalação e sai como hoje.

#### Acionar a IA depois de receber (item 4)

- RF-25 [Event-Driven]: Quando uma mensagem recebida pelo webhook é gravada (resultado `recorded`) numa conversa aberta que está com a IA, o sistema deve acionar o fluxo por `N8nClient::triggerReply` (verified at `app/Services/N8n/N8nClient.php:22`), com o id da conversa, o id da mensagem e o endereço da empresa do host.
  - AC: Depois de um lote com 1 mensagem para uma conversa com a IA em A, o cliente falso do n8n registra exatamente 1 chamada, com o `conversation_id` e o `message_id` gravados em A e `company_url` igual à base da URL de A; nenhuma chamada leva o endereço de B.
- RF-26 [Ubiquitous]: O acionamento deve ser um job em fila, despachado depois do commit da mensagem, executado dentro da empresa que o despachou, com até 3 tentativas espaçadas; a resposta à Meta não espera por ele. Os intervalos entre as tentativas são definidos no plano e ficam registrados nele.
  - AC: O webhook responde 200 com o job de acionamento em fila e sem nenhuma chamada ao n8n feita dentro da requisição; com o cliente do n8n lançando `N8nUnavailable` nas 2 primeiras tentativas e aceitando a terceira, o fluxo recebe 1 chamada aceita; com `N8nUnavailable` nas 3, não há quarta tentativa, a falha fica no log com o id da conversa e sem o conteúdo da mensagem, e nenhuma gravação da mensagem é desfeita; o job declara 3 tentativas e os intervalos registrados no plano.
- RF-27 [Ubiquitous]: Quando um lote traz mais de uma mensagem gravada para a mesma conversa, o sistema deve acionar o fluxo uma vez por conversa, com a mensagem mais nova, como o nó "Filtro" do fluxo faz hoje (verified at `docs/ia/workflow.md:32`).
  - AC: Um lote com 3 mensagens da mesma conversa com a IA produz 1 chamada, com o id da terceira; um lote com mensagens de 2 conversas com a IA produz 2 chamadas.
- RF-28 [Unwanted]: Se a mensagem for duplicada, recusada ou ignorada, ou se a conversa não estiver com a IA, então o sistema não deve acionar o fluxo.
  - AC: O mesmo lote enviado duas vezes produz 1 chamada no total; uma mensagem para uma conversa em etapa da equipe, um número não cadastrado e uma reação produzem 0 chamadas; um lote só com avisos de entrega produz 0 chamadas.
- RF-29 [Unwanted]: Se a chamada ao n8n não estiver configurada (URL ou segredo da plataforma vazio), então nada deve ser enviado e o recebimento não deve mudar em nada.
  - AC: Com `N8nClient::isConfigured()` falso, o lote é gravado, a resposta é 200 e nenhuma requisição sai.
- RF-30 [Ubiquitous]: O acionamento automático não deve criar regra nova na conversa: o agrupamento de mensagens picadas, o teto de mensagens e o descarte de resposta atrasada continuam no fluxo, e a vigia `ai:watch-replies` continua marcando, com as regras de hoje, a conversa em que a IA não respondeu, inclusive quando as 3 tentativas de acionamento falharam.
  - AC: Depois de um acionamento que falhou nas 3 tentativas, a conversa não tem evento novo nem campo alterado pelo acionamento; passado o prazo de `services.ai.reply_alert_minutes`, `ai:watch-replies` marca a conversa como hoje; os testes existentes de `RequestAiReply` e da vigia passam sem mudança no que afirmam.

#### Envio com o token da empresa (item 5)

- RF-31 [Ubiquitous]: Toda chamada de `WhatsappCloudApi` (verified at `app/Services/Whatsapp/WhatsappCloudApi.php:22,32,41,50,60`) deve usar o token da empresa iniciada no momento da chamada: envio de texto, de modelo e de mídia, envio de arquivo à Meta e baixa de mídia.
  - AC: Com A com o token `TA` e B com o token `TB`, cada uma das cinco operações, feita dentro de A, leva `TA` no cabeçalho `Authorization` e, feita dentro de B, leva `TB`; nenhuma requisição de A leva `TB` nem o contrário.
- RF-32 [Event-Driven]: Quando um job `DeliverWhatsappMessage` ou `ProcessInboundMedia` (verified at `app/Jobs/DeliverWhatsappMessage.php:66` e `app/Jobs/ProcessInboundMedia.php:58`) é executado, ele deve usar o token da empresa que o despachou, lido na hora da execução.
  - AC: No mesmo processo de worker, um job de A seguido de um job de B leva `TA` no primeiro e `TB` no segundo; um job de A despachado antes de uma troca de token e executado depois dela leva o token novo.
- RF-33 [State-Driven]: Enquanto a empresa não tiver token, ela deve se comportar como o ambiente sem token de hoje: a mensagem da equipe fica gravada sem situação de entrega, nenhum job de entrega é despachado e nada sai para a Meta. A marca no Chat muda de texto, por decisão do dono: de `Não enviada: WhatsApp desligado neste ambiente` (verified at `resources/views/components/chat/delivery-status.blade.php:33`) para `Não enviada: WhatsApp não configurado nesta empresa`.
  - AC: Com A sem token e B com token, `SendAgentMessage` em A grava a mensagem sem situação de entrega, não despacha `DeliverWhatsappMessage` e o Chat de A mostra `Não enviada: WhatsApp não configurado nesta empresa`; em B a mesma operação grava `pending` e despacha o job; o texto antigo não aparece mais em `resources/` nem em `tests/`; os testes existentes do comportamento "sem token" passam sem mudança no que afirmam, salvo o texto da marca (verified at `tests/Feature/Livewire/Chat/WhatsappSendingTest.php:165`, listado no RF-65).
- RF-34 [Ubiquitous]: `WHATSAPP_TOKEN` não deve mais ser lido pelo código da aplicação nem definido pela suíte.
  - AC: Uma busca por `WHATSAPP_TOKEN` em `app/`, `config/`, `routes/`, `bootstrap/`, `database/`, `tests/`, `phpunit.xml` e `.env.example` devolve zero ocorrências; uma busca por `services.whatsapp.token` nos mesmos lugares devolve zero ocorrências; definir a variável no ambiente não muda o comportamento de nenhuma empresa.
- RF-35 [Ubiquitous]: `WHATSAPP_GRAPH_VERSION` e `WHATSAPP_MARKETING_COST_FACTOR` (verified at `config/services.php:42-43`) continuam sendo configuração da instalação, iguais para todas as empresas.
  - AC: As duas chaves continuam lidas de `config/services.php`; os testes existentes do aviso de custo de Marketing passam sem mudança.
- RF-36 [Unwanted]: Se a Meta recusar o token de uma empresa num envio, então a mensagem deve falhar com o motivo da Meta, como hoje, sem que o token apareça no motivo gravado nem no log.
  - AC: Com a resposta falsa da Meta `401` para o token de A, a mensagem de A termina `failed` com um motivo em português que não contém o token; a mesma operação em B, com o token de B aceito, termina `sent`.

#### "Testar conexão" (item 6)

- RF-37 [Event-Driven]: Quando uma pessoa com a permissão de configurações aciona "Testar conexão", o sistema deve chamar a Meta com as credenciais salvas da empresa e dizer, em português: se o token vale; se ele enxerga a conta informada; e quais números essa conta tem, cada um com o número de telefone e o id dele na Meta.
  - AC: Com a resposta falsa da Meta trazendo 2 números da conta, a tela mostra que o token vale, que a conta foi encontrada e os 2 números com telefone e id; nada é gravado em Números do WhatsApp nem na tabela central.
- RF-38 [Unwanted]: Se a Meta recusar o token, não achar a conta, negar o acesso à conta ou estiver inacessível, então a tela deve mostrar o motivo em português, com o texto de erro que a Meta devolveu quando houver, sem expor o token.
  - AC: Para cada um dos quatro casos existe um teste com resposta HTTP falsa em que a tela mostra uma mensagem diferente e em português; nenhuma delas contém o token; a falha não lança exceção para a tela.
- RF-39 [Unwanted]: Se faltar o token ou o identificador da conta, então "Testar conexão" não deve chamar a Meta e deve dizer qual dado falta.
  - AC: Sem token, e depois sem identificador da conta, a ação não faz nenhuma requisição e mostra o nome do campo que falta.

#### "Buscar da Meta" em Números e em Modelos de mensagens (item 7)

- RF-40 [Event-Driven]: Quando uma pessoa com `gerenciar_whatsapp` aciona "Buscar da Meta" em Números do WhatsApp, o sistema deve listar os números da conta da Meta da empresa e deixar a pessoa escolher quais cadastrar, sem digitar o id nem o telefone.
  - AC: Com a resposta falsa trazendo 3 números, a lista mostra os 3; escolher 1 cria 1 `WhatsappNumber` com o `phone_number_id` e o telefone canônico vindos da Meta; os outros 2 não são criados.
- RF-41 [Ubiquitous]: Na lista de "Buscar da Meta" de números, o que já está cadastrado na empresa deve aparecer marcado como cadastrado e não pode ser cadastrado de novo; um número que pertence a outra empresa é recusado ao cadastrar, com a mensagem do RF-48.
  - AC: Um número já cadastrado em A aparece marcado e não é escolhível; escolher um número que a tabela central aponta para B não cria nada em A e mostra a mensagem do RF-48.
- RF-42 [Event-Driven]: Quando uma pessoa com `gerenciar_whatsapp` aciona "Buscar da Meta" em Modelos de mensagens, o sistema deve listar só os modelos aprovados da conta, cada um com nome, idioma, categoria e corpo, e deixar a pessoa escolher quais cadastrar e por qual número cadastrado cada um sai.
  - AC: Com a resposta falsa trazendo 2 modelos aprovados, 1 pendente e 1 recusado, a lista mostra só os 2 aprovados com os quatro dados; escolher 1 e um número cria 1 `WhatsappTemplate` com nome, idioma, categoria e corpo iguais aos da Meta, ligado ao número escolhido (o modelo pertence a um número, verified at `database/migrations/tenant/2026_12_19_100600_create_whatsapp_templates_table.php:14`).
- RF-43 [Ubiquitous]: O modelo cadastrado por "Buscar da Meta" deve obedecer às mesmas regras do cadastro à mão (verified at `app/Filament/Resources/WhatsappTemplates/Schemas/WhatsappTemplateForm.php:36-47,66-84`): único por número, nome e idioma; só as variáveis `{{1}}` e `{{2}}`; as marcas "usa o nome do contato" e "usa o nome de quem atende" seguem as variáveis do corpo. Modelo que não cabe nessas regras ou cuja categoria o cadastro não conhece aparece na lista como não cadastrável, com o motivo. O mesmo vale para o modelo cujo cabeçalho ou cujo botão exige variável ou mídia, porque o envio de hoje só manda as variáveis do corpo (verified at `app/Services/Whatsapp/GraphWhatsappCloudApi.php:33-40`); cabeçalho de texto fixo, rodapé e botão fixo não impedem o cadastro.
  - AC: Um modelo aprovado com cabeçalho de imagem, um com variável no cabeçalho e um com botão de endereço com variável aparecem como não cadastráveis, cada um com o motivo, e não são criados; um modelo com cabeçalho de texto fixo, rodapé e botão de resposta rápida fixo é criado com o corpo da Meta.
  - AC: Um modelo aprovado com `{{3}}` no corpo aparece como não cadastrável com o motivo e não é criado; um modelo com `{{1}}` é criado com "usa o nome do contato" ligado; um modelo já cadastrado para o mesmo número, nome e idioma não é criado de novo.
- RF-44 [Unwanted]: Se a empresa não tiver token ou identificador da conta, ou se a Meta devolver erro, então "Buscar da Meta" deve dizer o motivo em português, sem expor o token, e não criar nada.
  - AC: Sem token, a ação não faz requisição e aponta para Configurações → WhatsApp; com erro falso da Meta, mostra o motivo e a contagem de números e de modelos não muda.
- RF-45 [Ubiquitous]: O cadastro à mão de números e de modelos continua possível, com os formulários e as validações de hoje, e "Buscar da Meta" só lê: nada é criado nem alterado na Meta.
  - AC: Os testes existentes dos dois Resources passam sem mudança no que afirmam; nos testes de "Buscar da Meta", toda requisição falsa registrada para a Meta é de leitura (`GET`).

#### Número da Meta → empresa, no banco central (item 8)

- RF-46 [Ubiquitous]: O banco central deve ter uma tabela que guarda, para cada `phone_number_id`, a empresa dona dele; um `phone_number_id` aparece no máximo uma vez.
  - AC: A tabela existe no banco central depois de `migrate`, não existe em banco de empresa, e uma segunda linha com o mesmo `phone_number_id` é recusada pelo próprio banco; `tests/Tenancy/CentralSchemaTest.php` passa a listar essa tabela.
- RF-47 [Event-Driven]: Quando um número é cadastrado numa empresa, por qualquer caminho (formulário, "Buscar da Meta"), o sistema deve registrar o `phone_number_id` dele na tabela central com aquela empresa.
  - AC: Depois de cadastrar um número em A pelos dois caminhos, a tabela central tem 1 linha por número, apontando para A.
- RF-48 [Unwanted]: Se o `phone_number_id` já for de outra empresa, então o cadastro ou a troca deve ser recusado, com uma mensagem clara em português que não diz de qual empresa é, e nada deve ser gravado.
  - AC: Com o número `N` cadastrado em A, cadastrar `N` em B é recusado; a mensagem não contém o nome, o subdomínio nem o id de A; B continua sem `WhatsappNumber` de `N` e a linha central continua apontando para A. Vale para o formulário, para a edição e para "Buscar da Meta".
- RF-49 [Unwanted]: Se duas empresas tentarem cadastrar o mesmo `phone_number_id` ao mesmo tempo, então só uma deve conseguir.
  - AC: Com a linha central de `N` criada para A entre a validação e a gravação de B, a gravação de B falha com a mensagem do RF-48 e B fica sem o número.
- RF-50 [Event-Driven]: Quando o `phone_number_id` de um número é trocado, ou o número é apagado, a tabela central deve acompanhar: a troca libera o id antigo e registra o novo; apagar libera o id. Desativar um número não libera nada.
  - AC: Depois de trocar o id do número de A de `N1` para `N2`, `N1` pode ser cadastrado em B e `N2` não pode; depois de apagar o número em A (inclusive pela exclusão em massa), `N2` pode ser cadastrado em B; com o número de A só desativado, B continua recusada.
- RF-51 [Unwanted]: Se a gravação do número na empresa falhar, então a linha central correspondente não deve ficar; se a gravação central falhar, o número não deve ficar na empresa.
  - AC: Forçando a falha de cada uma das duas gravações, depois da operação não existe `WhatsappNumber` do id em A nem linha central do id.
- RF-52 [Ubiquitous]: A tabela central serve de diagnóstico para o dono e não tem tela nesta fase; ela não é usada para decidir de que empresa é uma mensagem recebida (quem decide é o host) e nenhuma Action de `app/Actions/Atendimento` ou `app/Actions/Contacts` passa a receber empresa.
  - AC: Nenhuma página ou Resource lê a tabela central; `tests/Feature/Config/RepositoryAuditTest.php` (verified at linhas 144 e 175) continua passando sem mudança nas afirmações sobre parâmetro de empresa.

#### Tutorial da Meta (item 9)

- RF-53 [Ubiquitous]: O painel da empresa deve ter uma página de tutorial, em português, com estes oito passos, nesta ordem: criar a conta de desenvolvedor; verificar a empresa; criar o aplicativo; gerar o token permanente do usuário de sistema; registrar o número; colar o webhook e o código de verificação; assinar os eventos de mensagens; criar o modelo de retomada.
  - AC: A página responde 200 para quem tem a permissão de configurações e traz os oito passos na ordem, cada um com título e texto.
- RF-54 [Ubiquitous]: Cada passo do tutorial deve ter um lugar marcado para a imagem dele; nenhuma captura de tela de conta real entra no repositório nesta fase.
  - AC: A página tem 8 lugares de imagem identificáveis, um por passo; o diff da fase não acrescenta nenhum arquivo de imagem de captura de tela.
- RF-55 [Ubiquitous]: O tutorial e a tela Configurações → WhatsApp devem estar ligados nos dois sentidos, e o tutorial é guardado pela mesma permissão da tela (RF-06).
  - AC: A tela tem um link para o tutorial e o tutorial tem um link para a tela; quem não tem a permissão de configurações recebe 403 no tutorial.

#### Documentos e fluxo (item 10)

- RF-56 [Ubiquitous]: `docs/envio-whatsapp.md` deve ser atualizado: o token, a conta e o segredo do aplicativo são informados na tela de cada empresa; não há mais `WHATSAPP_TOKEN` no `.env` do servidor (verified at `docs/envio-whatsapp.md:13,26,36`); os avisos de entrega chegam pelo webhook da empresa, não mais repassados pelo n8n (verified at `docs/envio-whatsapp.md:91`).
  - AC: O documento não instrui a pôr `WHATSAPP_TOKEN` no `.env`, descreve a tela, o webhook da empresa e "Testar conexão", e não afirma que o n8n repassa os avisos de entrega.
- RF-57 [Ubiquitous]: `docs/api-n8n.md` deve ser atualizado: o fluxo esperado começa com o produto acionando o n8n, não com a Meta chamando o n8n (verified at `docs/api-n8n.md:39-41`); `POST /whatsapp/inbound` continua documentada, sem mudança de formato, com a nota de que o fluxo deixou de usá-la; a linha de `WHATSAPP_TOKEN` sai da tabela de variáveis (verified at `docs/api-n8n.md:286`); o documento descreve o webhook da empresa (CT-01 e CT-02) ou aponta para onde ele está descrito.
  - AC: As quatro mudanças estão no documento; o formato de requisição e de resposta das seis rotas `integrations/*` descrito nele não muda.
- RF-58 [Ubiquitous]: `docs/ia/workflow.md` e `docs/ia/workflow.json` devem ser atualizados para o fluxo sem o webhook da Meta: saem os nós de verificação e de recebimento da Meta e o nó "Inbound" (verified at `docs/ia/workflow.json`, nós "Webhook Meta (verificação)", "Webhook Meta (mensagens)" e "Inbound"); a única entrada é o webhook que confere o segredo da plataforma; toda chamada à API usa o endereço recebido no corpo (`company_url`); o agrupamento, o teto e o descarte de resposta atrasada ficam como estão; os nós de mídia ficam onde estão, no caminho comum depois de "Decidir" (verified at `docs/ia/workflow.json`, ligação "Rota" → "Mídia: listar"), lendo imagem e PDF da Meta com a credencial do n8n pelo `media_id` do histórico (verified at `app/Http/Resources/Integrations/MessageResource.php:29`): nenhum nó de mídia é religado, e a simulação continua sem mídia porque só manda texto; o envio da resposta da IA continua pela credencial da Meta do n8n. `docs/ia/workflow.md` deve trazer também o passo de operação para a empresa cujas credenciais não estão no n8n: desligar "atendida pela IA" na etapa, pela tela de Etapas de hoje, para as conversas novas irem direto à primeira etapa da equipe; nenhuma configuração nova é criada para isso.
  - AC: No `workflow.json` não existe nó de webhook da Meta nem nó que chame `/api/integrations/whatsapp/inbound`; nenhum nó lê um endereço de API de campo de configuração; os nós de mídia e as ligações entre eles e "Rota" são os mesmos de antes; `docs/ia/workflow.md` descreve essas regras, a limitação "a IA responde só para a empresa cujas credenciais estão no n8n, até a fase 3", o passo de operação de desligar "atendida pela IA" na etapa nas outras empresas, o acionamento por job com até 3 tentativas e o fato de que mensagem duplicada não aciona a IA de novo (a rede de segurança é `ai:watch-replies` e "Fazer a IA responder").
- RF-59 [Ubiquitous]: O teste que exige o prompt de `docs/ia/prompt.md` idêntico ao nó do `workflow.json` (verified at `tests/Feature/Docs/AiWorkflowJsonTest.php:86`) continua valendo; o prompt não muda nesta fase.
  - AC: O teste passa sem mudança; `docs/ia/prompt.md` não aparece no diff da fase.
- RF-60 [Unwanted]: Nada deve ser publicado, lido ou alterado no n8n por esta fase, e nenhuma chamada deve ser feita à Meta de verdade.
  - AC: Nenhuma tarefa do plano executa `ai:publish-workflow`, chama a API do n8n ou chama `graph.facebook.com`; a publicação do fluxo e a criação das credenciais constam como passos entregues ao dono.
- RF-61 [Event-Driven]: Quando a última tarefa da fase for executada, `CLAUDE.md` deve ser atualizado nos fatos que mudaram (WhatsApp por empresa, a tela de configurações, o webhook da empresa, a tabela central de números, o `.env` sem `WHATSAPP_TOKEN`, o item "WhatsApp por empresa" e "telas de configurações" em "Fora de escopo"), sem tocar nas quatro regras absolutas.
  - AC: O `CLAUDE.md` não afirma mais que `WHATSAPP_TOKEN` continua no `.env` igual para todas as empresas; o diff da seção "Regras absolutas" é vazio; `tests/Feature/Docs/AgentDocsTest.php` (verified at linha 205) continua passando.
- RF-62 [Ubiquitous]: `AGENTS.md` e `docs/agents/` devem deixar de afirmar o que deixou de ser verdade (token único no `.env`, entrada só pelo n8n), mantendo o aviso de que são gerados pelo `/ai-context`.
  - AC: Nenhum dos dois afirma que sem `WHATSAPP_TOKEN` nada é enviado nem que a Meta fala com o n8n; o teste do aviso do `/ai-context` (verified at `tests/Feature/Docs/AgentDocsTest.php:149`) continua passando.

#### Operação: dois pontos da revisão da fase 1

- RF-63 [Ubiquitous]: A sonda de saúde `/up` (verified at `bootstrap/app.php:26`) deve responder 200 em qualquer host, antes da decisão por host, para poder ser usada por um monitor que não conhece o subdomínio de nenhuma empresa. É a única exceção ao contrato da fase 1 ("subdomínio desconhecido responde 404 em qualquer caminho").
  - AC: `GET /up` responde 200 no domínio central, no host de uma empresa pronta, num subdomínio desconhecido e num host que não é do produto, sem abrir banco de empresa; todo outro caminho em host desconhecido continua 404; em `tests/Tenancy/HostRoutingTest.php` só muda a lista de caminhos que respondem 404 (verified at linha 90), que deixa de trazer `/up`.
- RF-64 [Ubiquitous]: As travas que impedem duas execuções ao mesmo tempo na agenda devem ter validade curta e explícita, de modo que uma execução interrompida não bloqueie as seguintes por um dia: 15 minutos na colheita das 03:00 (verified at `routes/console.php:23`) e 5 minutos em `ai:watch-replies` (verified at `routes/console.php:17`).
  - AC: A entrada da colheita declara a trava com validade de 15 minutos e a de `ai:watch-replies` com validade de 5 minutos; um teste lê a agenda e confere os dois valores; a frequência das duas entradas não muda.

#### Testes (item 11)

- RF-65 [Ubiquitous]: A suíte de hoje (243 arquivos PHP em `tests/`, contagem verificada em 2026-12-20) deve continuar provando o mesmo comportamento; nenhum teste é apagado só para a suíte passar.
  - AC: Todo teste removido ou com afirmação mudada aparece listado na entrega com o comportamento que deixou de existir. A lista esperada tem só: os dois testes de "nenhuma página nova" da fase 1 (verified at `tests/Feature/Config/RepositoryAuditTest.php:190,220`), que passam a listar as páginas novas; os testes do fluxo com o webhook da Meta no n8n (verified at `tests/Feature/Docs/AiWorkflowJsonTest.php:48,183,402,412`); os testes que definem o token por configuração (verified at `tests/Feature/Services/WhatsappCloudApiTest.php:12`) e a lista de chaves do `.env.example` (verified at `tests/Feature/Config/EnvExampleTest.php:66`); o teste do esquema central (RF-46); a lista de caminhos de `tests/Tenancy/HostRoutingTest.php:90`, que deixa de trazer `/up` (RF-63); e o texto da marca do Chat em `tests/Feature/Livewire/Chat/WhatsappSendingTest.php:165` (RF-33).
- RF-66 [Ubiquitous]: Devem existir testes novos em `tests/Tenancy`, cada um com as duas empresas, provando: (1) webhook assinado com o segredo de `a` é recusado no host de `b`; (2) o código de verificação de `a` não vale em `b`; (3) mensagem recebida em `a` não aparece em `b`; (4) aviso de entrega recebido em `a` não altera mensagem de `b` com o mesmo id da Meta; (5) mídia recebida em `a` fica só na raiz de arquivos de `a`; (6) o envio de cada empresa usa o token dela, inclusive em job na fila; (7) um número de `a` não pode ser cadastrado em `b`; (8) as credenciais salvas em `a` não existem em `b`; (9) o acionamento da IA de `a` leva o endereço de `a`.
  - AC: Para cada um dos 9 pontos existe pelo menos 1 teste verde em `tests/Tenancy` que usa `a` e `b`.
- RF-67 [Unwanted]: Nenhum teste deve chamar a Meta nem o n8n de verdade.
  - AC: Os testes usam `FakeWhatsappCloudApi`, `FakeN8nClient` (verified at `tests/Support/`) e respostas HTTP falsas; com as requisições HTTP soltas bloqueadas (verified at `AGENTS.md`, `nunomaduro/essentials`), a suíte passa sem acesso à rede externa.
- RF-68 [Ubiquitous]: Toda operação nova que é Action tem suíte cobrindo o efeito e cada pré-condição violada, como as Actions de hoje (`AGENTS.md`, "Testes").
  - AC: Para salvar credenciais, trocar o código de verificação, testar a conexão, cadastrar da Meta (número e modelo) e registrar, trocar e liberar número na tabela central existe um teste do efeito e um teste por recusa descrita nesta SPEC.

#### O que não muda

- RF-69 [Ubiquitous]: A rota `POST /api/integrations/whatsapp/inbound` (verified at `routes/api.php:11`) continua existindo, com o mesmo segredo, o mesmo corpo e a mesma resposta, e não aciona o fluxo da IA.
  - AC: Os testes existentes em `tests/Feature/Api/Integrations/` passam sem mudança nas afirmações; uma mensagem gravada por essa rota numa conversa com a IA produz 0 chamadas ao n8n.
- RF-70 [Ubiquitous]: As Actions de envio e de recebimento e as suas regras não mudam: janela de 24 horas por número, retomada, troca de número, situação de entrega, nome de quem atende na mensagem; a assinatura de `handle()` de `ReceiveWhatsappMessage`, `RecordWhatsappStatuses`, `SendAgentMessage`, `SendAgentMedia`, `SendTemplateMessage`, `RetryMessageDelivery` e `SwitchConversationNumber` fica como está.
  - AC: Os testes existentes dessas Actions passam sem mudança no que afirmam; o diff da fase não altera a assinatura de `handle()` de nenhuma delas.
- RF-71 [Ubiquitous]: O Chat, o quadro, contatos, papéis e permissões existentes, a IA de pré-atendimento, o Simulador e a separação por empresa da fase 1 não mudam.
  - AC: As 8 permissões de hoje continuam com os mesmos valores e os mesmos papéis iniciais; os 11 pontos de `tests/Tenancy/IsolationMatrixTest.php` continuam verdes; os testes existentes de `tests/Feature/Livewire/`, `tests/Feature/Filament/` e `tests/Feature/View/` passam sem mudança no que afirmam, salvo os listados no RF-65.

### UI Requirements

- UI-01 [Ubiquitous]: O painel da empresa deve ganhar a entrada Configurações → WhatsApp no menu, visível só para quem tem a permissão de configurações.
  - AC: O menu de um Administrador mostra o grupo "Configurações" com o item "WhatsApp"; o menu de um Gerente e o de um Atendente não mostram o grupo.
- UI-02 [Ubiquitous]: A tela deve ter três campos: identificador da conta do WhatsApp na Meta, token de acesso e segredo do aplicativo. O token e o segredo são campos de senha que abrem sempre vazios; ao lado de cada um a tela diz "preenchido" ou "não preenchido".
  - AC: Com as credenciais salvas, a tela renderizada mostra o identificador da conta, os dois campos de segredo vazios e a marca "preenchido" em cada um; sem credenciais, mostra "não preenchido".
- UI-03 [Ubiquitous]: A tela deve mostrar o endereço de webhook e o código de verificação em campos só de leitura, cada um com um botão de copiar, e uma ação "Gerar novo código" que pede confirmação e avisa que o código antigo deixa de valer na Meta.
  - AC: Os dois valores estão no HTML em campos só de leitura com ação de copiar; "Gerar novo código" só troca o código depois da confirmação.
- UI-04 [Ubiquitous]: Os textos da tela, do tutorial e das mensagens ficam em português, chamam a unidade isolada de "empresa" e não trazem o nome do produto escrito à mão.
  - AC: Nenhum texto novo contém "tenant" ou "inquilino"; onde o nome do produto aparece, ele vem de `config('app.name')`, e o teste não o escreve à mão.
- UI-05 [Event-Driven]: Quando "Testar conexão" termina, a tela deve mostrar o resultado na própria página: sucesso com a lista de números (telefone e id) ou falha com o motivo.
  - AC: Depois da ação, o resultado está visível na tela sem recarregar; a lista traz uma linha por número devolvido pela Meta.
- UI-06 [Ubiquitous]: "Buscar da Meta" deve ser uma ação no cabeçalho da lista de Números do WhatsApp e da lista de Modelos de mensagens, ao lado de "Criar", que abre a lista do que existe na Meta com seleção por item.
  - AC: As duas listas mostram a ação para quem tem `gerenciar_whatsapp`; a janela aberta traz uma linha por item devolvido, com a marca de "já cadastrado" ou de "não cadastrável" e o motivo quando for o caso.
- UI-07 [Ubiquitous]: O tutorial deve ser uma página do painel, no mesmo markup para celular e computador, com um corte só em `lg` (`CLAUDE.md`, padrão 6), e mostrar no passo do webhook o endereço e o código de verificação da própria empresa.
  - AC: A página não tem versão separada para celular; no passo "colar o webhook e o código de verificação" aparecem o endereço e o código da empresa do host.
- UI-08 [Ubiquitous]: As telas novas usam o tema do painel e o build local; nenhuma biblioteca vem de CDN.
  - AC: `npm run build` conclui com código 0; o HTML das páginas novas não referencia script ou folha de estilo de outro domínio.

### Contracts

- CT-01 (webhook da empresa, verificação): `GET` numa rota pública no host da empresa, `https://{subdominio}.{dominio-do-produto}/{caminho}`; o caminho é escolha de quem constrói, não começa por `/api/integrations/` e fica registrado em `docs/api-n8n.md` ou `docs/envio-whatsapp.md`. Parâmetros de consulta da Meta: `hub.mode`, `hub.verify_token`, `hub.challenge`. Respostas: 200 com o corpo igual a `hub.challenge` quando `hub.mode=subscribe` e `hub.verify_token` é o código da empresa do host; 403 nos demais casos; 404 no domínio central e em host sem empresa pronta.
- CT-02 (webhook da empresa, recebimento): `POST` na mesma rota, corpo JSON no envelope da Meta (objeto com `entry[]`, cada entrada com `changes[]`, cada mudança com `field` e `value`; o `value` de mensagens é o objeto que `POST /api/integrations/whatsapp/inbound` recebe hoje, com `metadata.phone_number_id`, `contacts`, `messages` e `statuses`). Cabeçalho `X-Hub-Signature-256: sha256=<HMAC-SHA256 em hexadecimal do corpo bruto, com o segredo do aplicativo da empresa do host>`. Respostas: 200 quando a assinatura confere e nenhum item falha por erro inesperado, inclusive com item recusado, ignorado ou duplicado e com corpo que não é JSON ou não é do WhatsApp (RF-21), sem corpo que a Meta precise ler; 500 quando a assinatura confere e algum item falha por erro inesperado do produto, depois de tratados os outros itens, sem rastro de exceção no corpo, para a Meta reenviar o lote (RF-22); 401 para assinatura ausente, mal formada, errada ou de outra empresa; 404 para empresa sem segredo do aplicativo, domínio central e host sem empresa pronta. Sem sessão, sem `X-Integration-Secret`, fora do limitador de `integrations/*` (RF-23).
- CT-03 (chamada ao n8n, saída): a mesma de hoje (verified at `app/Services/N8n/HttpN8nClient.php:15,47`): `POST` para `N8N_SIMULATION_WEBHOOK_URL`, cabeçalho `X-Platform-Secret`, corpo `conversation_id` (inteiro), `message_id` (inteiro) e `company_url` (base da URL da empresa). Muda só quem a origina: além do Simulador e de "Fazer a IA responder", o webhook da empresa, por job em fila com até 3 tentativas (RF-25 a RF-29). O formato não muda.
- CT-04 (chamadas à Meta, saída): toda chamada leva `Authorization: Bearer <token da empresa iniciada>` e a versão da Graph API de `WHATSAPP_GRAPH_VERSION`. Além das cinco operações de hoje (CT-07), entram duas leituras: os números da conta do WhatsApp da empresa (telefone e id de cada um) e os modelos de mensagem da conta (nome, idioma, categoria, situação, corpo e o que o cabeçalho e os botões exigem, para o RF-43), das quais só os aprovados são oferecidos. Nenhuma chamada nova grava na Meta.
- CT-05 (configurações da empresa): a tabela `settings` do banco da empresa ganha quatro dados: identificador da conta do WhatsApp; token de acesso (cifrado); segredo do aplicativo (cifrado); código de verificação. Os nomes das chaves são escolha de quem constrói. Lidos pelo mesmo ponto que lê o segredo da API e o fuso (`App\Support\TenantSettings`, verified at `app/Support/TenantSettings.php:18`). Fora de uma empresa, os quatro são ausentes.
- CT-06 (permissão): um caso novo em `App\Enums\Permission`, com rótulo em português; valor e nome à escolha de quem constrói; presente em `UserRole::permissions()` de `Administrator` e, por `Permission::cases()`, de `SuperAdmin` (verified at `app/Enums/UserRole.php:39-46`); instalado pelo conteúdo inicial (verified at `app/Support/InitialContent.php:52`).
- CT-07 (interface `WhatsappCloudApi`): as cinco operações de hoje (`sendText`, `sendTemplate`, `downloadMedia`, `uploadMedia`, `sendMedia`) e `isConfigured()` mantêm assinatura e significado (verified at `app/Services/Whatsapp/WhatsappCloudApi.php:12-60`); `isConfigured()` passa a responder pela empresa iniciada (tem token ou não). As leituras novas (testar conexão, listar números, listar modelos) ficam atrás de interface em `app/Services/Whatsapp/`, com implementação real, "não configurada" e fake em `tests/Support/`.
- CT-08 (tabela central número → empresa): no banco central, uma linha por `phone_number_id` (texto de até 40 caracteres, só dígitos, como em `whatsapp_numbers`, verified at `database/migrations/tenant/2026_12_19_100500_create_whatsapp_numbers_table.php:16`), única, com a empresa dona (referência a `tenants`) e as datas de criação e de alteração. Migration em `database/migrations/` (central). Nome da tabela à escolha de quem constrói. O banco central passa a ter: `tenants`, `domains`, `jobs`, `job_batches`, `failed_jobs`, essa tabela e o controle de migrations.
- CT-09 (API `integrations/*`, entrada): as seis rotas de hoje, sem mudança de caminho, cabeçalho, corpo ou resposta (verified at `routes/api.php:11-16`).
- CT-10 (configuração e ambiente): deixa de existir `WHATSAPP_TOKEN` (em `config/services.php`, `.env.example` e `phpunit.xml`); continuam `WHATSAPP_GRAPH_VERSION` e `WHATSAPP_MARKETING_COST_FACTOR`; nenhuma chave nova de `.env` é exigida por esta fase.

### Non-Functional Requirements

- RNF-01 (portões): a suíte de testes passa inteira (0 falhas); `vendor/bin/sail bin phpstan analyse --no-progress` no nível 7 termina com 0 erros, sem `ignoreErrors` e sem baseline em `phpstan.neon`; `vendor/bin/sail bin pint --dirty --format agent` não aponta nenhum arquivo; `npm run build` conclui com código 0.
- RNF-02 (isolamento): 0 leituras ou gravações cruzadas entre empresas nos 9 pontos do RF-66; cada ponto tem pelo menos 1 teste com duas empresas em `tests/Tenancy`; os 11 pontos da fase 1 continuam verdes.
- RNF-03 (segredos): o token de acesso e o segredo do aplicativo ficam cifrados em repouso; 0 ocorrências deles em tela, resposta HTTP, log, notificação, motivo de falha gravado e rastro de exceção (RF-05); a comparação da assinatura e a do código de verificação são feitas em tempo constante; nenhum segredo real entra no repositório e o `.env.example` continua com as chaves de integração sem valor.
- RNF-04 (resposta à Meta): entre a chegada de um `POST` no webhook e a resposta, o sistema faz 0 chamadas a serviço externo (Meta, n8n, provedor de transcrição, servidor de e-mail) e não espera nenhum job (RF-24); o aviso de tempo real ao Reverb, que é da própria instalação, fica fora dessa conta e sai como hoje; a gravação acontece dentro da requisição, por decisão do dono. Nenhum limite em milissegundos foi definido para esta fase: se a Meta reclamar de demora no piloto, o lote vai para fila numa fase posterior.
- RNF-05 (fila): 1 processo de worker atende os jobs de todas as empresas, cada job com o token da empresa que o despachou (RF-32); as filas, as tentativas e as esperas dos jobs de hoje não mudam (`whatsapp` e `media`, 3 tentativas, 10 s e 60 s); entra um job novo, o de acionar a IA, com até 3 tentativas (RF-26), numa fila que o worker de hoje já atende.
- RNF-06 (dados de exemplo): 0 dados reais no repositório; tokens, segredos, ids de conta, ids de número, telefones, nomes de modelo e e-mails de testes, seeders e documentos são inventados (e-mails em `example.com`).
- RNF-07 (regras do repositório para quem executa): valem as regras absolutas do `CLAUDE.md` (banco, produção, git, n8n). Em especial: nenhum `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe` nem `DROP` fora dos bancos de teste; `tenants:create`, `tenants:settings`, `tenants:each` e `tenants:migrate` não são rodados no ambiente local, só exercitados pela suíte; nenhum commit na `main`; nenhum `merge` ou `push` sem autorização escrita do dono no turno; nenhum acesso a produção; nenhum workflow do n8n lido, publicado ou alterado; nenhuma chamada à Meta de verdade; o `.env` não é lido.
- RNF-08 (camadas): 0 chamadas a `WhatsappCloudApi` ou às leituras novas da Meta feitas direto de página Filament, componente Livewire ou controller; a tela e o controller do webhook chamam Actions (`AGENTS.md`, "Never in this repository"; `docs/agents/architecture.md`, "Layer responsibilities").
- RNF-09 (duração da suíte): os bancos de empresa de teste continuam criados uma vez por rodada, nunca por teste; a linha de base de `vendor/bin/sail test --compact` é medida na primeira tarefa do plano, na mesma máquina, antes de qualquer mudança, e fica registrada na entrega, para a duração final poder ser comparada.

## FLEXIBLE (Implementation Suggestions)

- **Nomes.** Permissão: caso `ConfigureWhatsapp` com valor `configurar_whatsapp` e rótulo "Configurar a conta do WhatsApp da empresa". Chaves de `settings`: `whatsapp_business_account_id`, `whatsapp_token`, `whatsapp_app_secret`, `whatsapp_verify_token`. Tabela central: `whatsapp_number_owners` (`phone_number_id` único, `tenant_id` com chave estrangeira para `tenants`).
- **Caminho do webhook.** Sugestão: `/webhooks/whatsapp`, registrado fora do grupo `api` (o grupo inteiro leva o limitador `integrations`, `bootstrap/app.php:48`), com `EnsureTenant` e sem sessão nem CSRF. O PHP troca o ponto dos parâmetros `hub.mode`, `hub.verify_token` e `hub.challenge` por sublinhado ao ler a consulta: ler `hub_mode` ou a string de consulta bruta.
- **Assinatura.** Um middleware próprio (irmão de `EnsureIntegrationSecret`) que lê `$request->getContent()`, calcula o HMAC e compara com `hash_equals`; o segredo entra em parâmetro `#[SensitiveParameter]`, como `TenantSettings::setIntegrationSecret` já faz.
- **Controller do webhook.** Casca fina sobre uma Action nova fora de `Atendimento/` (por exemplo `app/Actions/Whatsapp/HandleMetaWebhook`), que percorre `entry[].changes[]`, monta `InboundWhatsappMessage::fromMeta` como o `WhatsappInboundController` faz, chama `ReceiveWhatsappMessage` e `RecordWhatsappStatuses` e devolve as conversas a acionar. O `WhatsappInboundRequest` não serve direto (valida o `value` solto); a leitura do envelope pode reaproveitar os mesmos acessores.
- **Acionar a IA.** Um job em fila (decisão do dono, RF-26), com `$tries = 3` e `backoff` registrado no plano, resolvendo `N8nClient` dentro da empresa; convém que a soma das esperas fique abaixo de `services.ai.reply_alert_minutes` (5 minutos), para as tentativas acabarem antes de a vigia marcar a conversa. `HttpN8nClient` já lê `TenantUrl::base()` na hora da chamada. Não reutilizar `RequestAiReply`: ela exige ator, grava evento e mexe em `ai_reply_requested_at`.
- **Token por empresa.** A ligação de `WhatsappCloudApi` no `AppServiceProvider` (linhas 57-65) é resolvida uma vez por instância injetada; uma Action ou um job que vive mais do que a empresa não pode guardar o cliente com o token antigo. Caminhos: o cliente lê `TenantSettings` a cada chamada (como `HttpN8nClient` lê o endereço), ou a ligação vira `scoped` e é descartada quando a empresa muda no `TenancyServiceProvider`. `TenantSettings` lê o banco a cada chamada e não usa cache: manter assim para o segredo não ir ao Redis.
- **Textos de "sem token".** As mensagens de `UnconfiguredWhatsappCloudApi` citam `services.whatsapp.token` (linha 20): trocar pela indicação da tela. A marca do Chat muda para o texto do RF-33.
- **Leituras da Meta.** `GET /{conta}/phone_numbers` (campos `id`, `display_phone_number`, `verified_name`) e `GET /{conta}/message_templates` (campos `name`, `language`, `category`, `status`, `components`; o corpo é o componente `BODY`). Uma interface à parte (por exemplo `WhatsappAccountApi`) evita engordar `WhatsappCloudApi` e o `FakeWhatsappCloudApi`. Paginação da Meta: seguir `paging.next` até o fim ou até um teto registrado no plano.
- **Categoria.** `WhatsappTemplateCategory` conhece Utilidade e Marketing; modelo de autenticação da Meta cai em "não cadastrável" (RF-43).
- **Tela.** Página Filament em `app/Filament/Pages/` (por exemplo `WhatsappSettings`) num grupo de navegação novo "Configurações" em `AdminPanelProvider`; tutorial em outra página do mesmo grupo ou fora do menu, com link. Campos de segredo com `->password()` e sem `->revealable()`, sem preencher o estado a partir do banco. Nenhum model em propriedade pública.
- **Tabela central.** Hoje `WhatsappNumber` é gravado direto pelo Resource, sem Action. Para o RF-47 valer em qualquer caminho: Actions novas (por exemplo em `app/Actions/Whatsapp/`) chamadas pelas páginas de criar, editar e apagar e por "Buscar da Meta", ou observer do model. A gravação central e a da empresa ficam em conexões diferentes: gravar a linha central primeiro, dentro de uma transação central, e desfazê-la se a da empresa falhar (RF-51). A exclusão em massa (`WhatsappNumbersTable.php:38`) também precisa liberar.
- **Testes e banco central.** `tests/Feature` roda numa transação só na conexão da empresa; linhas gravadas na tabela central por um teste ficam para o seguinte. Limpar a tabela central entre testes ou abrir transação também na conexão central. A fábrica de números gera ids aleatórios (`WhatsappNumberFactory.php:21`): com o registro central, dois testes podem colidir se a tabela não for limpa.
- **Permissão em bancos já existentes.** As migrations de empresa são um esquema consolidado e os bancos de teste nascem a cada rodada. Os bancos locais do dono (`empresa_exemplo`, `empresa_exemplo2`) já existem: ou o plano entrega ao dono o comando de recriar o ambiente local, ou acrescenta um método de instalação em `InitialContent` chamado por uma migration de empresa nova, para frente. Decidir no plano e registrar.
- **`/up`.** Deixar `IdentifyTenantByHost` passar quando o caminho é o da sonda, sem iniciar empresa (RF-63).
- **Travas da agenda.** `withoutOverlapping(15)` na entrada de `routes/console.php:23` e `withoutOverlapping(5)` na de `routes/console.php:17` (RF-64).
- **Cabeçalho e botões do modelo.** Em `components` da Meta: `HEADER` com `format` diferente de `TEXT` ou com `{{n}}` no texto, e `BUTTONS` com botão de endereço com `{{n}}` ou de código, caem em "não cadastrável" (RF-43).
- **Documentos.** No `workflow.json`, o nó "Configuração" perde `app_url` e os campos de verificação; a credencial `Meta WhatsApp (Bearer)` continua para os nós de mídia e de envio. `AiWorkflowJsonTest` ganha as afirmações novas no lugar das do nó "Inbound".
- **Nota para o planejador (ordem das fases do `ralph.sh`).** Tirar `WHATSAPP_TOKEN` da configuração quebra `WhatsappCloudApiTest` e `EnvExampleTest` de uma vez: a troca da ligação do cliente e a adaptação desses testes ficam na mesma fase. A tabela central e as Actions de número vêm antes de "Buscar da Meta".

## Acceptance Criteria Summary

| ID | Criterion | Testable? |
|----|-----------|-----------|
| RF-01 | Três credenciais por empresa, independentes, ausentes na outra empresa | Sim |
| RF-02 | Token e segredo do aplicativo cifrados em `settings` | Sim |
| RF-03 | Trocar credencial vale na leitura seguinte | Sim |
| RF-04 | Campo de segredo vazio mantém o valor guardado; a tela não apaga credencial | Sim |
| RF-05 | Token e segredo fora de tela, log, resposta e rastro | Sim |
| RF-06 | Permissão nova guarda a tela, o tutorial e as operações | Sim |
| RF-07 | Permissão dada a Administrador e Super Admin no conteúdo inicial | Sim |
| RF-08 | Decisão em policy, gravação em Action | Sim |
| RF-09 | Endereço de webhook da empresa na tela | Sim |
| RF-10 | Código de verificação gerado pelo produto, um por empresa | Sim |
| RF-11 | Código novo invalida o antigo na hora | Sim |
| RF-12 | Verificação responde o desafio com o código da empresa do host | Sim |
| RF-13 | Código ausente, errado ou de outra empresa: 403 | Sim |
| RF-14 | Rota pública, fora de `integrations/*`, só em host de empresa pronta | Sim |
| RF-15 | Assinatura conferida sobre o corpo bruto, antes de gravar | Sim |
| RF-16 | Assinatura ausente, mal formada, errada ou de outra empresa: 401 e nada gravado | Sim |
| RF-17 | Empresa sem segredo do aplicativo: 404 | Sim |
| RF-18 | Gravação pelas Actions de hoje, dentro da empresa do host | Sim |
| RF-19 | Todas as entradas e mudanças de mensagens do lote são tratadas | Sim |
| RF-20 | Idempotência, número recusado com aviso, mídia por job, reação ignorada | Sim |
| RF-21 | 200 mesmo com item recusado, ignorado ou duplicado e com corpo estranho | Sim |
| RF-22 | Item com erro inesperado: os outros são tratados, log e 500 para a Meta reenviar | Sim |
| RF-23 | Webhook fora do limitador de 300/min | Sim |
| RF-24 | Nenhuma chamada externa antes da resposta | Sim |
| RF-25 | Mensagem gravada em conversa com a IA aciona o fluxo com o endereço da empresa | Sim |
| RF-26 | Acionamento por job em fila depois do commit, até 3 tentativas; falha não desfaz nada | Sim |
| RF-27 | Um acionamento por conversa por lote, com a mensagem mais nova | Sim |
| RF-28 | Duplicada, recusada, ignorada ou fora da IA não aciona | Sim |
| RF-29 | n8n não configurado: nada sai, recebimento igual | Sim |
| RF-30 | Sem regra nova na conversa; vigia continua valendo | Sim |
| RF-31 | As cinco operações usam o token da empresa iniciada | Sim |
| RF-32 | Job usa o token da empresa que o despachou | Sim |
| RF-33 | Empresa sem token não envia; marca "WhatsApp não configurado nesta empresa" | Sim |
| RF-34 | `WHATSAPP_TOKEN` com zero ocorrências | Sim |
| RF-35 | Versão da Graph API e fator de custo continuam da instalação | Sim |
| RF-36 | Token recusado: falha com motivo, sem o token | Sim |
| RF-37 | "Testar conexão" diz token, conta e números | Sim |
| RF-38 | Erro da Meta com motivo em português, sem o token | Sim |
| RF-39 | Sem token ou conta, não chama a Meta | Sim |
| RF-40 | "Buscar da Meta" lista e cadastra números escolhidos | Sim |
| RF-41 | Já cadastrado marcado; de outra empresa recusado | Sim |
| RF-42 | Lista só modelos aprovados, com idioma, categoria e corpo | Sim |
| RF-43 | Modelo importado segue as regras do cadastro à mão; cabeçalho ou botão com variável ou mídia não é cadastrável | Sim |
| RF-44 | Sem credencial ou com erro da Meta, nada é criado | Sim |
| RF-45 | Cadastro à mão continua; "Buscar da Meta" só lê | Sim |
| RF-46 | Tabela central com `phone_number_id` único | Sim |
| RF-47 | Cadastrar número registra na tabela central | Sim |
| RF-48 | Número de outra empresa recusado, sem dizer de quem é | Sim |
| RF-49 | Cadastro simultâneo: só uma empresa consegue | Sim |
| RF-50 | Trocar e apagar acompanham; desativar não libera | Sim |
| RF-51 | Falha numa das duas gravações não deixa sobra | Sim |
| RF-52 | Tabela sem tela; Actions sem parâmetro de empresa | Sim |
| RF-53 | Tutorial com os oito passos, na ordem | Sim |
| RF-54 | Um lugar de imagem por passo; nenhuma captura real | Sim |
| RF-55 | Tutorial e tela ligados; mesma permissão | Sim |
| RF-56 | `docs/envio-whatsapp.md` atualizado | Sim (revisão do diff) |
| RF-57 | `docs/api-n8n.md` atualizado | Sim (revisão do diff) |
| RF-58 | Fluxo sem webhook da Meta, nós de mídia intactos, passo de operação documentado | Sim |
| RF-59 | Teste do prompt verde; prompt intacto | Sim |
| RF-60 | Nada publicado no n8n; nenhuma chamada real à Meta | Sim (revisão do plano e do diff) |
| RF-61 | `CLAUDE.md` atualizado, regras absolutas intactas | Sim (revisão do diff) |
| RF-62 | `AGENTS.md` e `docs/agents/` sem afirmações vencidas | Sim |
| RF-63 | `/up` responde 200 em qualquer host | Sim |
| RF-64 | Travas com validade explícita: 15 min na colheita, 5 min na vigia | Sim |
| RF-65 | Suíte de hoje mantida; mudanças listadas | Sim (lista de testes mudados) |
| RF-66 | Testes com duas empresas nos 9 pontos | Sim |
| RF-67 | Nenhum teste chama a Meta ou o n8n | Sim |
| RF-68 | Toda Action nova com suíte de efeito e recusas | Sim |
| RF-69 | `whatsapp/inbound` intacta e sem acionar a IA | Sim |
| RF-70 | Actions de envio e recebimento com a mesma assinatura e regras | Sim |
| RF-71 | Chat, quadro, contatos, papéis, IA, Simulador e isolamento da fase 1 intactos | Sim |
| UI-01 | Menu Configurações → WhatsApp só para quem tem a permissão | Sim |
| UI-02 | Três campos; segredos sempre vazios com marca de preenchido | Sim |
| UI-03 | Endereço e código para copiar; "Gerar novo código" com confirmação | Sim |
| UI-04 | Textos em português, com "empresa", sem nome do produto à mão | Sim |
| UI-05 | Resultado de "Testar conexão" na própria página | Sim |
| UI-06 | "Buscar da Meta" no cabeçalho das duas listas | Sim |
| UI-07 | Tutorial num markup só, com endereço e código da empresa | Sim |
| UI-08 | Tema do painel, build local, sem CDN | Sim |
| RNF-01 | Suíte, PHPStan nível 7, Pint e build verdes | Sim |
| RNF-02 | Zero cruzamento nos 9 pontos novos e nos 11 da fase 1 | Sim |
| RNF-03 | Segredos cifrados, fora de tela e log, comparação em tempo constante | Sim |
| RNF-04 | Zero chamada a serviço externo antes da resposta à Meta (Reverb fora da conta) | Sim |
| RNF-05 | Um worker; job com o token da empresa dele | Sim |
| RNF-06 | Zero dado real | Sim (revisão do diff) |
| RNF-07 | Regras absolutas cumpridas por quem executa | Sim (revisão do histórico) |
| RNF-08 | Nenhuma chamada à Meta direto de tela ou controller | Sim |
| RNF-09 | Bancos de teste uma vez por rodada; linha de base registrada | Sim |

Marcadores em aberto: 0 (os três da versão 1.0, em RF-04, RF-63 e RF-64, foram resolvidos pelo dono na versão 1.1).

## Distribution by Repo (if multi-repo)

| Repo | RFs | Contracts |
|------|-----|-----------|
| lara-ia-br (único) | RF-01 a RF-71, UI-01 a UI-08 | CT-01 a CT-10 |

O fluxo do n8n não é um repositório desta fase: o contrato novo fica descrito em `docs/api-n8n.md`, `docs/ia/workflow.md` e `docs/ia/workflow.json`, e publicar é do dono. A conta e o aplicativo da Meta de cada empresa são criados pela própria empresa, guiada pelo tutorial.
