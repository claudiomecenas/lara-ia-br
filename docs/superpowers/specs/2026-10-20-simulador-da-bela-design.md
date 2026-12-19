# Simulador da Bela — Design (fase 7)

Data: 2026-10-20
Stack: a do projeto (Laravel 13, Filament 5, Livewire 4, Pest 4, Larastan 7, Reverb). Fora do Lara Atende: n8n (workflow `Lara-Atende-Bela`, publicado pela API do n8n) e LaraTransfer-V2 (busca de clientes por nome).
Base: fase 6 (`docs/superpowers/specs/2026-10-19-bela-sdr-design.md`), na `main` e em produção desde 2026-10-20. Prompt em `docs/bela/prompt.md`; workflow em `docs/bela/workflow.md` e `workflow.json`.

> **Estado:** aprovada pelo dono em 2026-10-20 (brainstorm, revisão de construtor e ajustes no mesmo dia); implementada, mergeada na `dev` e na `main` e em produção em 2026-10-20, com o QA do dono na mesma noite (ver a atualização de 2026-10-20/21 em `docs/ecossistema.md`): simulação de lead novo funcionando de ponta a ponta; o select de "cliente da casa" ainda não, porque a rota `GET /api/clients?q=` do LaraTransfer-V2 (`feature/clients-search`) não foi publicada. Plano em `docs/superpowers/plans/2026-10-20-simulador-da-bela.md`. Revisão final de toda a branch feita em 2026-10-20: um achado Important corrigido (o `bela:abandon-simulations` passa a falhar com aviso quando o motivo "Outro" está indisponível) e os minors listados para o dono.
>
> **Implementada em 2026-10-20** em `feature/simulador-da-bela`, por subagentes com revisão a cada tarefa; suíte de 692 testes; aguardando o merge do dono. Desvios registrados: segredo errado responde 200 e a execução para no n8n (a spec previa 401); `Contact` tem o escopo local `real()`, não um global; a busca ignora acentos (decisão 7 do dono).

## Objetivo

Deixar o time de atendimento conversar com a Bela de dentro do Lara Atende, antes de o número da Meta existir, como se fosse o lead no WhatsApp: lead novo, lead que retorna ou cliente da casa (telefone real, escolhido por nome). A Bela se comporta exatamente como no WhatsApp, pelo mesmo workflow do n8n e pelo mesmo prompt. Cada simulação fica guardada, com a avaliação de quem testou, para a gestão medir o desempenho da Bela.

## Fora de escopo

- Anexos na simulação (imagem, PDF, áudio): primeira versão só texto. A leitura de mídia pela Bela depende do download pela Meta, que só existe com o número.
- Simular a Meta em si (webhook, assinatura, download de mídia): o simulador entra no workflow depois dessa parte.
- Editar o prompt pela tela. O prompt continua em `docs/bela/prompt.md`, colado no n8n.
- Apagar simulações. Ficam para sempre; se incomodar, vira fase futura.

## Decisões já tomadas

### Do dono (2026-10-20)

1. **Quem usa:** qualquer usuário do painel, de qualquer nível, começa uma simulação.
2. **Dois começos:** "lead novo" (sem telefone; a Bela recebe como `kind: new`) ou "cliente da casa", marcando a caixa e escolhendo o cliente num **select com busca por nome**, alimentado pelo LaraTransfer. A Bela então recebe o contexto real desse telefone (cliente, últimos transfers e conversas anteriores no Lara Atende) e se comporta como com o cliente de verdade.
3. **Comportamento idêntico ao WhatsApp:** o simulador passa pelo mesmo workflow do n8n e pelo mesmo prompt; nada de "modo de teste" no cérebro da Bela.
4. **Histórico guardado para a gestão:** toda simulação fica registrada e **todo mundo vê todas**.
5. **Avaliação ao fim de cada simulação:** quem testou responde se a Bela se comportou bem ou não, com comentário opcional (sugestão minha, aceita pelo dono).
6. **Acesso ao n8n:** URL e API key no `.env` local (`N8N_API_URL`, `N8N_API_KEY`), nunca no repositório. **Só o workflow `Lara-Atende-Bela` pode ser lido ou alterado; jamais os outros.** Credenciais com segredos (Anthropic, Meta, OpenAI, Lara Atende) são criadas pelo dono na tela do n8n.
7. **Busca sem acento:** a busca de cliente do simulador ignora acentos e maiúsculas (decisão de 2026-10-20), pela extensão `unaccent` do PostgreSQL.

### Minhas, para o dono derrubar se não for isso

1. **Simulação é invisível para o resto do sistema.** Conversa simulada não aparece no Kanban, no Chat, no Resource "Conversas", no sino, nos contadores, não toca som nem notificação, não é fechada por silêncio e **não entra no histórico do contato real**: quando o cliente de verdade chamar, a Bela e a equipe não encontram a simulação. Mecanismo: coluna `conversations.is_simulation` com **escopo global** no model `Conversation` que esconde simulações de toda consulta; só o simulador, a página "Simulações" e a API de integração (que o n8n usa) olham sem o escopo. Prefiro escopo global a lembrar de filtrar em cada tela: esquecer um lugar vazaria uma simulação para o time.
2. **A conversa simulada é uma `Conversation` de verdade**, na etapa da Bela, com mensagens na tabela `messages` (`inbound` = quem testa escrevendo como lead, `ai` = Bela, `event` = transferência/fechamento). Assim a API de integração, o teto de mensagens, `handoff` e `close` funcionam sem código paralelo. O que muda é só a visibilidade e os avisos.
3. **Contato da simulação:** cada simulação cria um `Contact` próprio, com telefone sintético válido e único (`+55 11 90000-NNNN`, faixa reservada que não existe na telefonia), nome "Simulação" para lead novo ou o nome do cliente escolhido. O telefone real nunca vira o telefone do contato simulado: fica em `simulations.phone`, usado só para montar o contexto. Contatos sintéticos também ficam escondidos, por `contacts.is_simulation` com o mesmo escopo global.
4. **Contexto da Bela numa simulação "cliente da casa":** `contact_context` é capturado pelo telefone real (LaraTransfer: cliente e transfers) e `previous` (conversas anteriores no `GET /conversations/{id}`) vem do contato real do Lara Atende com aquele telefone, se existir, só conversas reais fechadas. Para "lead novo", `contact_context.kind = new` e `previous` vazio. A Bela não sabe que é simulação: o payload é idêntico.
5. **Como a mensagem chega ao n8n:** o Lara Atende grava a mensagem do "lead" e chama um webhook novo do workflow, `POST {N8N_SIMULATION_WEBHOOK_URL}` com `{ "conversation_id": N, "message_id": M }` e o cabeçalho `X-Integration-Secret` (o mesmo `N8N_INTEGRATION_SECRET`). No workflow, esse webhook entra **no mesmo ponto em que o "Filtro" entrega uma mensagem da Meta** (um nó "Simulação: montar item" produz o item no formato do "Filtro" e segue para "Um por vez"), de modo que agrupamento de mensagens picadas, "Decidir", teto, modelo, reserva, gravação, transferência e fechamento são exatamente os do WhatsApp. Pula só a parte da Meta (recepção, inbound, filtro) e a mídia. O nó "Enviar WhatsApp" é pulado quando `conversation.is_simulation` é `true` (o `GET` passa a devolver esse campo). Serviço `app/Services/N8n/` com interface, implementação HTTP, "não configurada" e fake, no padrão do projeto. Sem o webhook configurado, a página avisa e não deixa começar.
6. **A tela atualiza pelo Reverb:** a gravação da resposta da Bela dispara `ConversationChanged` como qualquer conversa; o simulador escuta o canal `atendimento` e recarrega a conversa aberta. **Mensagens picadas são permitidas**, como no WhatsApp: o testador pode mandar várias seguidas e a Bela responde uma vez (é assim que se testa o agrupamento). Enquanto a última mensagem do testador tem menos de 60 segundos e não há resposta, a tela mostra "Bela está digitando…"; passados 60 segundos, mostra "A Bela não respondeu desta vez (veja a execução no n8n)" e o testador pode escrever de novo, o que aciona o webhook outra vez, ou encerrar o teste. Nenhum bloqueio de envio.
7. **Transferência e fechamento na simulação:** `handoff` move a conversa para a etapa seguinte e `close` fecha com motivo, como sempre, mas **sem** `ConversationHandedOff`, `MessageReceived` e `ConversationClosedByAi` (os avisos à equipe). A tela mostra o desfecho, a nota de resumo e pede a avaliação. Uma simulação transferida ou fechada não aceita mais mensagens.
8. **Encerrar a qualquer hora:** o botão "Encerrar teste" fecha a conversa simulada (motivo "Outro", resumo "Simulação encerrada por <nome>") e pede a avaliação. Desfecho: `handoff`, `closed` (com o motivo da Bela) ou `abandoned`. **Simulação largada** (aba fechada sem encerrar): `/simulador` reabre a simulação aberta do usuário quando ele volta; uma simulação sem atividade há mais de 2 horas é marcada `abandoned` (e a conversa fechada) pelo comando horário `bela:abandon-simulations`, no scheduler ao lado do `bela:close-silent`. Abandonadas contam nos números da página "Simulações" como desfecho próprio.
9. **Avaliação:** `verdict` `ok` | `wrong`, `comment` opcional. Pode ser preenchida uma vez, depois do desfecho; depois só leitura. **Só quem testou avalia**; a gestão lê. Uma abandonada pelo comando fica sem avaliação.
10. **Página "Simulações":** tabela com data, quem testou, começo (lead novo / cliente, nome), mensagens da Bela, desfecho, avaliação; filtros por desfecho e avaliação; abrir mostra a conversa inteira e a nota. No topo, três números: simulações no período, % "comportou-se bem", média de mensagens da Bela. Todos veem todas (decisão 4 do dono). Sem excluir.
11. **Busca por nome:** o select "cliente da casa" procura em duas fontes e junta: os clientes do LaraTransfer (`GET /api/clients?q=`, novo parâmetro: nome ou telefone, mínimo 2 caracteres, até 20 resultados, sem paginação quando há `q`) e os contatos do próprio Lara Atende (nome ou telefone), rotulados "Cliente" e "Contato". É assim que um **lead que retorna** (já falou com a equipe, mas não é cliente) também pode ser simulado pelo select; o modo continua sendo `client` ("telefone real"). O Lara Atende consulta a cada digitação pelo `LaraTransferClient::searchClients(string $q)`. Se o LaraTransfer não responder, o select mostra só os contatos e deixa digitar o telefone à mão.
12. **Autorização:** policy `SimulationPolicy` com `viewAny`, `view` e `create` liberados para qualquer usuário autenticado; `update` (avaliar) só para quem testou; sem `delete`. Pelo padrão do projeto: nível, nunca nome de papel.
13. **Publicar o workflow pela API do n8n:** uma tarefa publica `docs/bela/workflow.json` (com os nós novos da simulação) no workflow `Lara-Atende-Bela` por `PUT /api/v1/workflows/{id}`, sem ativar. O `id` é informado pelo dono (não listamos workflows) e fica em `N8N_WORKFLOW_ID` no `.env` local. **Sem apagar o que o dono já configurou lá:** o comando faz `GET` antes, carrega as credenciais ligadas a cada nó (pelo nome do nó) e as mantém no `PUT`; nós novos ficam sem credencial até o dono ligar. O JSON do repositório continua sendo a fonte dos nós e das conexões.
14. **Teto de mensagens vale na simulação**, de propósito: é a forma de testar a despedida por limite.
15. **Sem anexos** na v1 (fora de escopo). O campo de mensagem é só texto, até 4000 caracteres.

## Modelo de dados

### `conversations` e `contacts`

- `conversations.is_simulation` boolean default false, índice. Escopo global `NotSimulated` em `Conversation`; `Conversation::withSimulations()` para quem precisa.
- `contacts.is_simulation` boolean default false. Em `Contact`, escopo local `real()` (não global), usado onde só contatos reais interessam.
- Nada mais muda nessas tabelas.

### `simulations` (nova)

| coluna | tipo | nota |
|---|---|---|
| id | bigint | |
| conversation_id | fk conversations, unique | a conversa simulada |
| user_id | fk users | quem testou |
| mode | string | `new` ou `client` |
| phone | string nullable | telefone real canônico, só em `client` |
| client_name | string nullable | nome do cliente escolhido |
| outcome | string nullable | `handoff`, `closed`, `abandoned`; null enquanto aberta |
| closing_reason | string nullable | motivo quando `closed` (texto do motivo) |
| ai_messages | smallint default 0 | mensagens da Bela ao encerrar |
| verdict | string nullable | `ok` ou `wrong` |
| comment | text nullable | |
| finished_at | timestamp nullable | |
| timestamps | | |

Model `Simulation` com enums `SimulationMode`, `SimulationOutcome`, `SimulationVerdict`.

### Configuração

`config/services.php`: `n8n.simulation_webhook_url` (`N8N_SIMULATION_WEBHOOK_URL`), `n8n.simulation_timeout` (`N8N_SIMULATION_TIMEOUT`, 5 s para a chamada HTTP; a resposta da Bela chega depois, pelo Reverb). `N8N_API_URL` e `N8N_API_KEY` **não** entram em `config/`: são usados só por um comando local (`bela:publish-workflow`) que lê `env()` diretamente e nunca roda em produção.

## Lógica

### Actions (`app/Actions/Atendimento/`)

- `StartSimulation::handle(User $user, SimulationMode $mode, ?string $phone, ?string $clientName): Simulation`: cria o contato sintético (próximo número livre da faixa), a conversa na etapa da Bela com `is_simulation = true`, captura `contact_context` pelo telefone real (ou `kind: new`), cria a `Simulation`. Tudo numa transação. Sem evento de aviso.
- `SendSimulatedLeadMessage::handle(Simulation $simulation, string $body): Message`: lança `ConversationActionNotAllowed` se a simulação já terminou; grava `inbound` pela `RecordInboundMessage` (sem `MessageReceived`), chama o webhook do n8n com `conversation_id` e `message_id`; se o webhook falhar, grava um `event` "Não foi possível acionar a Bela" e lança a exceção para a tela.
- `FinishSimulation::handle(Simulation $simulation, User $user, SimulationOutcome $outcome, ?string $closingReason = null): Simulation`: registra desfecho e `ai_messages`; em `abandoned`, fecha a conversa (motivo "Outro"). Chamada pelo botão "Encerrar teste" e, automaticamente, por `HandOffFromAi` e `CloseConversationByAi` quando a conversa é simulação.
- `EvaluateSimulation::handle(Simulation $simulation, User $user, SimulationVerdict $verdict, ?string $comment): Simulation`: só uma vez, só com desfecho definido, só por quem testou.
- `AbandonStaleSimulations` (comando `bela:abandon-simulations`, horário): simulações abertas sem mensagem há mais de 2 horas → `FinishSimulation` com `abandoned`.
- `ContactContext::capture()` passa a aceitar o telefone a consultar (`capture(Conversation, ?string $phone = null)`), porque numa simulação o contato da conversa é sintético e o contexto vem do telefone real; o `GET` que reconsulta quando `unavailable` usa `simulations.phone` quando é simulação.

### Mudanças nas Actions existentes

- `HandOffFromAi`, `CloseConversationByAi`, `RecordInboundMessage` (ou quem envia `MessageReceived`): quando `conversation.is_simulation`, não enviam avisos (`Realtime::send`) e, nas duas primeiras, chamam `FinishSimulation`. `ConversationChanged` dos observers continua, é ele que atualiza a tela do simulador (as outras telas ignoram ids que não conhecem).
- `CloseSilentAiConversations`: já exclui simulações pelo escopo global; teste garante.
- `ReceiveWhatsappMessage`: inalterada; a Meta nunca entrega mensagem a contato sintético.

### API de integração

- `GET /conversations/{id}`: `conversation.is_simulation` (bool) no bloco `conversation`; `previous` vem do contato real quando é simulação `client`. Controller consulta `withSimulations()`.
- `ai-messages`, `handoff`, `close`: aceitam conversa simulada (consulta `withSimulations()`), sem outra diferença.

### LaraTransfer-V2

`GET /api/clients?q=mar`: quando `q` tem 2+ caracteres, devolve até 20 clientes com nome ou telefone contendo `q` (case-insensitive), no mesmo formato de `toSyncArray()`, sem paginação (`data` só). Sem `q`, comportamento atual. Teste: busca por parte do nome, por dígitos do telefone, `q` de 1 caractere ignorado, limite 20.

Lado Lara Atende: `LaraTransferClient::searchClients(string $q): array<int, array{name: string, phone: string}>` nas quatro implementações; telefone devolvido já canônico pelo `PhoneNormalizer` (descartar os que não normalizam).

### n8n (`docs/bela/workflow.md` e `workflow.json`)

Nós novos: **"Webhook Simulação"** (`POST /webhook/bela-simulacao`, com autenticação por cabeçalho do próprio nó pela credencial `Lara Atende (X-Integration-Secret)`: header errado recebe 403 do n8n; ajuste de 2026-10-20, o dono não tem acesso ao ambiente do n8n para variáveis) → **"Simulação: montar item"** (produz `{ conversation_id, message_id, wa_id: null }` no formato que o "Filtro" entrega) → **"Um por vez"**, o mesmo ponto das mensagens da Meta. "Mídia: listar" devolve vazio para simulação. Em **"Enviar WhatsApp"**: condição antes, **"É simulação?"**, que pula o envio e vai direto a "Gravar resposta" quando `conversation.is_simulation`. "Decidir" (teto, `remaining = 0`) continua valendo. Documentar a variável `N8N_SIMULATION_WEBHOOK_URL` do Lara Atende (a URL de produção desse webhook).

Comando local `bela:publish-workflow`: lê o `id` de `N8N_WORKFLOW_ID` no `.env` (informado pelo dono em 2026-10-20, junto com `N8N_API_URL` e `N8N_API_KEY`), lê `docs/bela/workflow.json`, faz `GET /api/v1/workflows/{id}` e confere que o nome é `Lara-Atende-Bela` (nome diferente aborta sem alterar nada), copia para cada nó do JSON as `credentials` que o nó de mesmo nome tem no n8n, faz `PUT` com `name`, `nodes`, `connections` e `settings`, não ativa. Só roda com `N8N_API_URL` e `N8N_API_KEY` no `.env`; em `APP_ENV=production` recusa. Testado com HTTP fake.

## Telas

### "Simulador da Bela" (`app/Filament/Pages/BelaSimulator.php`, rota `/simulador`)

- **Começo:** cartão com duas opções: "Lead novo" ou "Cliente da casa" (checkbox) + select com busca por nome nas duas fontes (mínimo 2 letras, mostra "Nome · (11) 9xxxx-xxxx · Cliente|Contato", valor = telefone canônico) e, abaixo, "ou digite o telefone". Se o usuário já tem uma simulação aberta, a página abre nela. Botão "Começar". Sem webhook configurado: aviso e botão desabilitado.
- **Conversa:** o mesmo visual do Chat (bolhas, hora), o testador escreve à direita como "Lead", a Bela à esquerda. Campo de texto + Enter envia; continua liberado enquanto "Bela está digitando…" (mensagens picadas). Barra lateral com o que o WhatsApp não mostra: `kind` do contexto, contador `ai_messages` (enviadas/limite), etapa atual, e, quando houver, a ação e a nota de resumo da Bela.
- **Fim:** ao transferir ou fechar, a conversa trava, aparece o desfecho e o formulário de avaliação (Sim / Não + comentário). Botão "Encerrar teste" sempre visível enquanto aberta. Depois de avaliar: "Nova simulação" e link para "Simulações".
- Lógica em `app/Livewire/Simulator/` (componentes de classe), nenhum model em propriedade pública; ids e `findOrFail`.

### "Simulações" (`app/Filament/Resources/Simulations/`)

Resource só de leitura: tabela (data, testador, começo, mensagens da Bela, desfecho, avaliação, comentário resumido), filtros (desfecho, avaliação, testador, período), página de visualização com a conversa completa (reaproveitando a listagem de mensagens do Chat em modo leitura) e a nota. Cabeçalho com os três números da decisão 10. Menu: grupo "Bela", itens "Simulador" e "Simulações".

## Testes (Pest, Feature)

- Escopo global: `Conversation::query()` e `Contact::query()` não devolvem simulações; `withSimulations()` devolve; Kanban (`Atendimento`), Chat (`ConversationList`), sino (`AiClosureCounter`), `bela:close-silent`, `previousOf` e o Resource "Conversas" ignoram simulações.
- `StartSimulation`: lead novo (contexto `new`, contato sintético único, conversa na etapa da Bela, `is_simulation`); cliente (contexto capturado pelo telefone real com o fake do LaraTransfer; `previous` do contato real no `GET`); dois começos seguidos geram telefones sintéticos diferentes; sem etapa da Bela ativa → `ConversationActionNotAllowed`.
- `SendSimulatedLeadMessage`: grava `inbound`, chama o fake do n8n com `conversation_id`, `message_id` e o segredo, sem `MessageReceived`; duas mensagens seguidas são aceitas; simulação terminada → exceção; webhook falhou → `event` gravado e exceção.
- `bela:abandon-simulations`: marca `abandoned` só as abertas sem mensagem há mais de 2 horas; `/simulador` reabre a simulação aberta do usuário.
- `ContactContext::capture()` com telefone explícito: simulação `client` consulta o telefone real, não o sintético.
- `FinishSimulation` e `EvaluateSimulation`: cada pré-condição; `handoff` e `close` pela API em conversa simulada terminam a simulação com o desfecho certo e sem avisos (`Event::fake` confirma ausência de `ConversationHandedOff`/`ConversationClosedByAi`); teto de mensagens aplicado.
- API: `GET` devolve `is_simulation` e `previous` do contato real; `ai-messages`/`handoff`/`close` aceitam a simulada.
- Telas: página do simulador abre para Atendente; começa, envia, mostra "digitando", recebe a resposta (gravada pelo fake), trava ao transferir, avalia; página "Simulações" lista para Atendente e Gerente, filtra, abre; números do cabeçalho.
- `LaraTransferClient::searchClients` nas implementações HTTP (Http::fake), não configurada (vazio) e fake.
- `bela:publish-workflow`: recusa em produção, recusa sem chave, aborta se o nome não for `Lara-Atende-Bela`, mantém as credenciais dos nós existentes e faz `PUT` com o JSON (Http::fake).
- LaraTransfer-V2: os testes de `q` descritos acima.

## Critérios de conclusão

- Atendente começa uma simulação de lead novo e de cliente da casa (com busca por nome), conversa com a Bela pelo workflow real, vê transferência e fechamento, avalia; nada disso aparece no Kanban, no Chat, no sino nem no histórico do cliente real.
- Página "Simulações" com todas as simulações, filtros, conversa completa e os três números.
- Workflow `Lara-Atende-Bela` publicado no n8n com os nós da simulação, inativo, pronto para o dono criar as credenciais e ativar.
- `GET /api/clients?q=` no LaraTransfer-V2 na `main`.
- Suíte verde, PHPStan 0, Pint limpo nos dois repositórios; docs (`api-n8n.md`, `bela/workflow.md`, README, CLAUDE.md, ecossistema) atualizadas.

## Deixado para quem implementa

- Formato exato da faixa de telefone sintético e como achar o próximo livre (contador ou `max`+1 com retry em colisão).
- Como a página do simulador escuta o Reverb (mesmo mecanismo do Chat, filtrando pelo id da conversa).
- Layout dos cartões e da barra lateral, dentro do tema atual.
- Mensagens de erro em português.

## Produção (o dono executa; comandos escritos e entregues)

- `.env`: `N8N_SIMULATION_WEBHOOK_URL`; nada de `N8N_API_*` em produção. O scheduler já roda; `bela:abandon-simulations` entra nele sozinho.
- No n8n, depois do `bela:publish-workflow`: criar as credenciais, preencher o nó "Configuração" e ativar o workflow.
- LaraTransfer-V2: deploy da `main` com o `q`.
- Lara Atende: `php artisan migrate --force && php artisan optimize && php artisan queue:restart && php artisan reverb:restart`.
