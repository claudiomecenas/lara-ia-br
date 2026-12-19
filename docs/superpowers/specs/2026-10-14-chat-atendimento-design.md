# Chat de Atendimento — Design (fase 2: conversa, mensagens e papéis)

Data: 2026-10-14
Stack: Laravel 13, Filament 5.10, Livewire 4.4, Tailwind 4, PostgreSQL, Pest 4, Larastan (nível 7), nunomaduro/essentials.
Base: fase 1 (`docs/superpowers/specs/2026-10-13-kanban-atendimento-design.md`) e os ajustes de layout da branch `feature/painel-layout`.

> **Estado:** implementado em 2026-10-14 e mergeado na `main` no mesmo dia (`a78525d`). Visão geral do domínio em `docs/dominio.md`. Nenhuma fase posterior alterou este desenho até agora.

## Objetivo

Uma página "Chat" no painel onde a equipe vê e responde conversas. À esquerda, abas Ativos, Pendentes e Fechados com busca. À direita, a conversa aberta, com histórico, ações e campo de envio. Clicar num card do Kanban abre a conversa no Chat. Referência visual: tela de atendimento do JetSales.

A fase também introduz papéis de usuário (Atendente, Gerente, Administrador) e dados de exemplo realistas para o ambiente local.

## Contexto do produto (fases futuras, não construídas aqui)

1. O cliente escreve do WhatsApp dele para o número da empresa, que usa a API oficial do WhatsApp.
2. A Meta entrega mensagens recebidas e avisos de entrega e leitura num único webhook, que é um workflow do n8n.
3. O n8n repassa cada mensagem ao Lara Atende por uma API. O Lara Atende responde se a conversa está com a IA ou com um humano. O n8n só aciona a IA no primeiro caso.
4. A IA atende na etapa SDR. Ao terminar, transfere a conversa para Atendimento com uma nota de resumo.
5. Respostas humanas saem do Laravel direto para a API da Meta, por fila, sem passar pelo n8n. Mensagens livres só valem até 24 horas após a última mensagem do cliente.

Esta fase entrega as Actions que a API e a IA vão chamar, no formato final, para que nada seja reescrito.

## Fora de escopo (fase 2)

- API para o n8n e qualquer chamada à Meta. O envio do atendente só grava no sistema.
- Regra das 24 horas e modelos aprovados.
- Anexos, imagens, áudio, emojis por seletor.
- Avisos de entregue e lido.
- Busca dentro do texto das mensagens.
- Regras de permissão por papel. Todo usuário autenticado continua podendo tudo.
- Broadcasting em tempo real. A atualização continua por polling.

## Decisões já tomadas

- Página Filament própria com dois componentes Livewire: lista e conversa. A conversa aberta fica na URL.
- Regras de negócio em Actions de `app/Actions/Atendimento`, uma por operação.
- Etapa da IA marcada por um campo na etapa, não pelo nome.
- Papéis com `spatie/laravel-permission`. Um usuário pode ter vários papéis.
- Código em inglês, rótulos em português. Pint, PHPStan nível 7 e Pest verdes em toda tarefa.
- Dados de exemplo inventados. Nenhum dado pessoal real entra no repositório.

## Modelo de dados

### `stages` — novo campo

| campo | tipo | regra |
|---|---|---|
| `handled_by_ai` | boolean | padrão `false` |

O `StageSeeder` cria SDR com `handled_by_ai = true`. O campo aparece como toggle "Atendida pela IA" no cadastro de Etapas e como coluna booleana na tabela.

"Primeira etapa humana" é a primeira etapa ativa, na ordem, com `handled_by_ai = false`. Se não existir, as Actions que precisam dela falham com a mensagem "Nenhuma etapa de atendimento humano ativa".

### `messages` — nova tabela

| campo | tipo | regra |
|---|---|---|
| `id` | bigint | |
| `conversation_id` | FK `conversations` | `cascadeOnDelete` |
| `type` | string | valor do enum `MessageType` |
| `user_id` | FK `users`, nulo | `nullOnDelete`; preenchido só em `Outbound` |
| `sender_name` | string, nulo | nome exibido no balão |
| `body` | text | |
| `created_at`, `updated_at` | timestamps | |

Índice em (`conversation_id`, `id`).

Enum `App\Enums\MessageType` (string-backed):

| caso | valor | rótulo | exibição |
|---|---|---|---|
| `Inbound` | `inbound` | Cliente | balão à esquerda |
| `Outbound` | `outbound` | Atendente | balão à direita, com `sender_name` |
| `Ai` | `ai` | IA | balão à direita, com `sender_name` e selo "IA" |
| `Note` | `note` | Nota interna | bloco amarelo, largura total |
| `Event` | `event` | Evento | texto pequeno centralizado |

`MessageType::countsAsActivity()` retorna `true` para `Inbound`, `Outbound` e `Ai`. Só esses tipos atualizam a prévia e o horário da última mensagem da conversa.

### Models

- `Message`: `conversation()`, `author()` (BelongsTo User via `user_id`), cast de `type` para `MessageType`.
- `Conversation`: `messages()` HasMany. Novos scopes `assignedTo(User)`, `pending()` (aberta, sem atendente, etapa com `handled_by_ai = false`), `closed()`. Novos métodos `isPending()`, `isHandledByAi()`, `isWritable()` (aberta e fora da etapa da IA).
- `Stage`: scope `humanHandled()` e método estático `firstHumanStage(): ?Stage`.
- `User`: trait `HasRoles`.

### Papéis

Enum `App\Enums\UserRole` (string-backed) com `Attendant = 'atendente'`, `Manager = 'gerente'`, `Administrator = 'administrador'` e `label()` em português. Os papéis são criados pelo `RoleSeeder`, idempotente, chamado pelo `DatabaseSeeder` em qualquer ambiente.

Nenhuma regra de acesso depende do papel nesta fase.

## Lógica de domínio (Actions)

Todas ficam em `app/Actions/Atendimento`, rodam em transação quando escrevem mais de uma linha, e lançam `App\Exceptions\Atendimento\ConversationActionNotAllowed` (estende `DomainException`, mensagem em português) quando a operação não vale para o estado atual. A interface captura essa exceção e mostra uma notificação de erro.

Eventos gravados são mensagens `Event` sem `user_id`.

| Action | assinatura | pré-condição | efeito | evento gravado |
|---|---|---|---|---|
| `RecordInboundMessage` | `handle(Conversation, string $body): Message` | nenhuma | grava `Inbound`, atualiza prévia e horário, soma 1 em não lidas. Se a conversa estava fechada, reabre sem atendente | "Conversa reaberta pelo cliente", só quando reabre |
| `RecordAiMessage` | `handle(Conversation, string $body, string $aiName): Message` | aberta e na etapa da IA | grava `Ai` com `sender_name = $aiName`, atualiza prévia e horário | nenhum |
| `HandOffFromAi` | `handle(Conversation, string $summary, string $aiName): void` | aberta e na etapa da IA | move para a primeira etapa humana sem atendente, grava `Note` com o resumo e `sender_name = $aiName` | "{IA} transferiu a conversa para {etapa}" |
| `SendAgentMessage` | `handle(Conversation, User, string $body): Message` | `isWritable()` | se pendente, atribui ao usuário; grava `Outbound`, atualiza prévia e horário, zera não lidas | "{usuário} aceitou o atendimento", só quando estava pendente |
| `AcceptConversation` | `handle(Conversation, User): void` | `isPending()` | atribui ao usuário | "{usuário} aceitou o atendimento" |
| `TakeOverFromAi` | `handle(Conversation, User): void` | aberta e na etapa da IA | atribui ao usuário e move para a primeira etapa humana | "{usuário} iniciou o atendimento humano" |
| `ReturnConversation` | `handle(Conversation, User $actor): void` | aberta e com atendente | remove o atendente | "{ator} devolveu a conversa para Pendentes" |
| `TransferConversation` | `handle(Conversation, User $target): void` | `isWritable()` e alvo diferente do atual | atribui ao alvo | "Atendimento transferido de {atual} para {alvo}" ou "Atendimento atribuído a {alvo}" se não havia atendente |
| `CloseConversation` | `handle(Conversation, User $actor): void` | aberta | preenche `closed_at` | "{ator} fechou a conversa" |
| `ReopenConversation` | `handle(Conversation, User $actor): void` | fechada | limpa `closed_at` e o atendente | "{ator} reabriu a conversa" |
| `MarkConversationAsRead` | `handle(Conversation): void` | nenhuma | zera não lidas | nenhum |

Mover de etapa reutiliza `MoveConversation` da fase 1, posicionando no fim da etapa de destino.

A prévia é o corpo truncado em 120 caracteres com `Str::limit`.

A ação "Fechar/Reabrir" da tabela de Conversas passa a chamar `CloseConversation` e `ReopenConversation`, para gravar os eventos.

## Página Chat

### Classe

`App\Filament\Pages\Chat`, slug `chat`, rótulo "Chat", ícone `Heroicon::OutlinedChatBubbleOvalLeftEllipsis`, `navigationSort` 2. Propriedade `#[Url(as: 'conversa')] public ?int $conversationId`. Ouve o evento Livewire `conversation-selected` e atualiza a propriedade.

A view ocupa a altura útil da tela e divide em duas colunas: lista com cerca de 380px e conversa no restante.

### Componente `App\Livewire\Chat\ConversationList`

- Recebe `selectedConversationId` como propriedade reativa.
- `#[Url(as: 'aba')] public string $tab = 'ativos'`, com valores `ativos`, `pendentes` e `fechados`. Valor desconhecido volta para `ativos`.
- `public string $search = ''`, filtrando nome ou telefone do contato, com `wire:model.live.debounce.400ms`.
- Abas com contador. Ativos: abertas atribuídas ao usuário logado. Pendentes: scope `pending()`, contador em vermelho quando maior que zero. Fechados: scope `closed()`, sem contador.
- Ordenação por última atividade, mais recente primeiro. Fechados limitado às 50 mais recentes.
- Card no estilo do Kanban, com destaque na conversa selecionada. Clicar dispara `conversation-selected` com o id.
- `wire:poll.15s`.

### Componente `App\Livewire\Chat\ConversationThread`

- Recebe `conversationId` como propriedade. A página o renderiza com `wire:key` pelo id, para trocar de conversa sem estado residual. Sem id, mostra o aviso "Selecione uma conversa na lista".
- Id inexistente mostra o mesmo aviso, sem erro 500.
- Ao montar, chama `MarkConversationAsRead`.
- Cabeçalho com inicial, nome, telefone, selo da etapa na cor dela e nome do atendente ou "Sem atendente".
- Ações do cabeçalho, como Filament Actions do componente:

| estado | ações |
|---|---|
| aberta e na etapa da IA | "Iniciar atendimento" |
| pendente | "Aceitar" |
| aberta, com atendente, fora da IA | "Fechar", "Retornar", "Transferir" |
| fechada | "Reabrir" |

  "Transferir" abre um modal com select de usuários, excluindo o atendente atual. "Fechar" pede confirmação.

- Histórico em ordem cronológica, separador de data quando o dia muda (`d/m/Y`) e horário `H:i` em cada balão. Visual por tipo conforme a tabela do enum.
- Mensagens anteriores, carregadas em páginas:
  - Ao abrir, mostra as 50 mensagens mais recentes. `public int $messageLimit = 50`.
  - Quando existem mais, aparece no topo do histórico o botão "Carregar mensagens anteriores". Ele também é acionado sozinho quando fica visível ao rolar para cima, via `x-intersect` do Alpine.
  - Cada carga soma 50 ao limite, no método `loadOlderMessages()`. Sem mensagens anteriores, o botão some.
  - A posição de leitura é preservada: a tela não pula para o fim nem para o topo depois da carga.
  - O polling respeita o limite atual, então as mensagens já carregadas continuam visíveis.
- Rola até o fim ao abrir e quando chega mensagem nova no fim, via Alpine. Carregar mensagens anteriores não dispara essa rolagem.
- Campo de envio no rodapé, só quando `isWritable()`. Validação: obrigatório, até 4000 caracteres. Enter envia, Shift+Enter quebra linha. Após enviar, o campo é limpo.
- No lugar do campo: "Conversa fechada" quando fechada, e "Esta conversa está com a IA" com o botão "Iniciar atendimento" quando na etapa da IA.
- `wire:poll.5s`.
- Após qualquer ação, dispara `conversation-updated`, que a lista ouve para se atualizar.

### Kanban

O card passa a ser um link para `Chat::getUrl(['conversa' => $id])`. O arraste continua funcionando. A distinção entre clique e arraste é verificada manualmente no navegador.

## Cadastro de Usuários

`UserResource` no grupo "Cadastros", ícone `Heroicon::OutlinedUserGroup`.

- Tabela: nome, e-mail, papéis como selos, ordenação por nome.
- Formulário: nome, e-mail único, senha obrigatória ao criar e opcional ao editar (só altera quando preenchida, gravada com hash), papéis em `CheckboxList` a partir de `UserRole`.
- Exclusão bloqueada para o próprio usuário logado, com notificação.

## Dados de exemplo

`DemoSeeder`, chamado pelo `DatabaseSeeder` só quando `app()->environment('local')`. Idempotente: não duplica usuários nem conversas ao rodar de novo.

Usuários, todos com senha `password`:

| nome | e-mail | papéis |
|---|---|---|
| Aliah da Seu Transfer | aliah@seutransfer.com.br | Atendente |
| Ingrid da Seu Transfer | ingrid@seutransfer.com.br | Atendente |
| Felipe COO da Seu Transfer | felipe@seutransfer.com.br | Gerente |
| Claudio CEO da Seu Transfer | mecenas@seutransfer.com.br | Gerente, Administrador |

O usuário local existente (claudio@penseon.com.br) não é alterado.

Seis conversas fictícias de contratação de transfer, com contatos, telefones, e-mails, endereços, documentos e links inventados:

| tema | estado final |
|---|---|
| GP de Fórmula 1 em Interlagos | Logística, atribuída, com histórico completo: IA "Bela", nota de resumo, transferência para humano, orçamento, pagamento e transferência entre atendentes |
| Transfer para aeroporto | SDR, com a IA ainda atendendo |
| Casamento | Atendimento, pendente, logo após a transferência da IA |
| Show em estádio | Atendimento, atribuída, com não lidas |
| Carro "à disposição" por um dia | Pós-venda, atribuída |
| Viagem intermunicipal | fechada |

As conversas são montadas chamando as Actions desta fase, para que prévias, não lidas e eventos fiquem coerentes, com datas de mensagem ajustadas para simular dias diferentes.

## Testes (Pest, Feature)

- Models: `MessageType::countsAsActivity()`; scopes `assignedTo`, `pending`, `closed`; `isPending`, `isHandledByAi`, `isWritable`; `Stage::firstHumanStage()` ignorando inativas e etapas da IA.
- Uma suíte por Action cobrindo o efeito, o evento gravado e cada pré-condição violada lançando `ConversationActionNotAllowed`. Inclui: inbound em conversa fechada reabre; envio em pendente aceita; transferir para o mesmo atendente falha; ações que precisam da primeira etapa humana falham sem ela.
- `ChatPageTest`: exige autenticação; renderiza com e sem `conversa` na URL; id inexistente mostra o aviso.
- `ConversationListTest`: cada aba mostra só as conversas certas; contadores; busca por nome e por telefone; aba inválida volta para Ativos; clicar dispara `conversation-selected`.
- `ConversationThreadTest`: abrir zera não lidas; mostra só as 50 mais recentes; `loadOlderMessages()` traz as 50 anteriores; botão ausente quando não há mais mensagens; cada ação do cabeçalho aparece só no estado certo e chama a Action; enviar grava e limpa o campo; campo ausente em fechada e na etapa da IA; validação de vazio e de tamanho; exceção de domínio vira notificação.
- `AtendimentoPageTest`: card contém o link para o Chat.
- `ConversationResourceTest`: Fechar e Reabrir gravam eventos.
- `StageResourceTest`: toggle "Atendida pela IA".
- `UserResourceTest`: listar, criar com papéis, editar sem trocar a senha, bloqueio de autoexclusão.
- `RoleSeederTest` e `DemoSeederTest`: idempotência; usuários e papéis esperados; demo não roda fora de `local`.

## Critérios de conclusão

- `php artisan test --compact` verde.
- `vendor/bin/pint --dirty` sem pendências.
- `vendor/bin/phpstan analyse` com zero erros no nível 7.
- `npm run build` sem erros.
- Após `migrate:fresh --seed` local, `/admin/chat` mostra as conversas de exemplo nas abas certas e o Kanban abre o Chat ao clicar num card.
