# Ordenação das etapas — Design

Data: 2026-11-13
Stack: a do projeto. Base: `dev` com o "Trocar número" (main ce3e509).

> **Estado:** aprovada pelo dono em 2026-11-13. Plano em `docs/superpowers/plans/2026-11-13-ordenacao-das-etapas.md`. Implementada em `feature/ordenacao-das-etapas`, mergeada na `dev` e na `main` e enviada em 2026-11-13; deploy do dono pendente.

## Objetivo

No quadro (página Atendimento), cada etapa ganha no topo a escolha da ordem dos cartões. São três ordens:

- **Espera por resposta**, a padrão;
- **Mais recentes**;
- **Manual**, que é a ordem de arrasto de hoje.

A escolha é de cada pessoa, em cada etapa, e fica guardada.

**Por quê.** Hoje os cartões seguem só a ordem de arrasto. O cliente que escreveu e está esperando resposta pode ficar no meio da coluna, sem destaque. A equipe precisa ver primeiro quem espera há mais tempo, e cada atendente organiza o próprio quadro como trabalha melhor.

## Fora de escopo

- A ordem da lista do Chat (abas Ativos, Pendentes, Todas, Fechados).
- Filtros no quadro (por responsável, por número etc.).
- Uma ordem definida pelo gestor para toda a equipe.
- Mudar o que conta como "precisa de atenção" (o ponto vermelho e o destaque dos cartões).

## Decisões

### Do dono (2026-11-13)

1. **Três ordens por etapa:** "Espera por resposta", "Mais recentes" e "Manual".
2. **De início, toda etapa vem em "Espera por resposta"**, para todos.
3. **A escolha vale só para quem a fez, só naquela etapa**, e fica guardada: continua igual no dia seguinte, em outro computador e no celular.
4. **"Manual" é a ordem de arrasto que existe hoje.** A posição dos cartões continua uma só para todos: quem está em "Manual" vê a ordem que qualquer pessoa arrastou.
5. **"Espera por resposta":** em cima, os cartões em que a última mensagem é do cliente e ninguém respondeu depois, com quem espera há mais tempo primeiro. Embaixo, os outros, por mensagem mais recente.
6. **"Mais recentes":** a última mensagem mais nova em cima, venha ela do cliente, da equipe ou da Bela.
7. **Na etapa da Bela, a resposta dela conta como resposta.** Nota interna e evento não contam.
8. **O lead que a Bela transfere para a equipe entra esperando**, desde a hora da transferência, e por isso sobe para o topo de "Espera por resposta". A última mensagem da Bela antes de transferir não o tira de lá. O cartão continua com a marca que já existe para os transferidos pela Bela: contorno e fundo amarelos (`data-attention="handoff"`) enquanto ninguém o assume. O azul é do cartão com mensagem nova do cliente.
9. **Arrastar dentro de uma coluna que não está em "Manual" grava como ordem manual da coluna exatamente a ordem que a pessoa via**, com o cartão onde ela o soltou. A etapa passa para "Manual" só para quem arrastou. A ordem manual é uma só, então muda também para quem mais usa "Manual" naquela etapa, como acontece hoje com qualquer arrasto.

### Minhas (o dono pode mudar)

10. **Arrastar um cartão para cima ou para baixo dentro da mesma coluna passa aquela etapa para "Manual"**, só para quem arrastou, e o cartão fica onde foi solto (decisão 9). É assim que leio o "até que manual seja usada" do dono.
11. **Arrastar um cartão para outra etapa não muda a ordem de nenhuma das duas etapas.** Se a etapa de destino não está em "Manual" para quem arrastou, o cartão vai para o lugar que a ordem dela manda, e na ordem manual ele entra na posição 0, como pelo menu ⋮ (o índice em que foi solto não vale, porque é o da ordem que a pessoa via). Se o destino está em "Manual", vale o índice em que foi solto, como hoje. Mover pelo menu ⋮ (celular e computador) segue igual: o cartão entra na posição 0, que só aparece em "Manual".
12. **A espera é guardada na conversa**, numa coluna nova `conversations.awaiting_reply_since`, em vez de ser calculada pelas mensagens a cada atualização do quadro. Ela marca desde quando o cliente espera e fica nula quando ninguém espera. A regra:
    - uma mensagem do cliente marca a espera, se ela ainda não estava marcada (a segunda mensagem seguida não zera a contagem);
    - uma mensagem da equipe (texto, mídia, modelo de retomada) ou da Bela tira a marca;
    - a transferência da Bela para a equipe (`HandOffFromAi`) marca a espera com a hora da transferência, se ainda não estava marcada (decisão 8);
    - nota interna e evento não mexem nela.
13. **Mensagem da equipe que falhou na entrega conta como resposta.** O cartão já mostra a marca de falha (`withLastDelivery`), e a falha é outro problema. Se o dono quiser que a falha devolva o cartão para o topo, é uma linha a mais na regra do job de entrega.
14. **A escolha fica no usuário**, numa coluna nova `users.stage_sorts` (JSON, `{stage_id: "recent" | "manual"}`). Quem não aparece ali está em "Espera por resposta". Se a etapa for apagada, a chave sobra e é ignorada.
15. **A escolha é um seletor compacto no topo de cada coluna.** No computador fica no cabeçalho, ao lado do nome e do contador, fora da área que arrasta a etapa. No celular fica numa linha logo acima dos cartões da etapa que está na tela. É o mesmo markup nos dois, com classes `lg:`. O seletor mostra a ordem atual. O campo tem 16px no celular, como manda o tema, e o alvo de toque tem 44px.
16. **A ordem muda na hora em que o quadro atualiza.** Se o cliente escreve, o cartão sobe na próxima atualização em tempo real. Enquanto alguém arrasta, a atualização espera, como hoje.

## Como fica

### Dados

- **Migration 1:** `conversations.awaiting_reply_since` (`timestamp`, nula), com recuperação das conversas abertas, não simuladas e não legado. Para cada uma, procura a última mensagem do tipo `outbound` ou `ai`. Se existe mensagem `inbound` depois dela (ou qualquer `inbound`, se não há resposta nenhuma), grava o `created_at` da **primeira** `inbound` depois da resposta. Já a conversa transferida pela Bela (`handed_off_at` preenchido) sem mensagem `outbound` depois da transferência fica marcada com o menor valor entre `handed_off_at` e essa primeira `inbound`. A recuperação é uma única instrução SQL numa classe `App\Support\AwaitingReplyBackfill`, nos moldes de `WhatsappBackfill`, e não roda na suíte de testes, que a testa direto.
- **Migration 2:** `users.stage_sorts` (`json`, nula).
- **Enum** `App\Enums\StageSort` com `Awaiting = 'awaiting'` ("Espera por resposta"), `Recent = 'recent'` ("Mais recentes") e `Manual = 'manual'` ("Manual"), mais `label()` e `options()`.

### Regras

- **`Conversation::recordActivity(Message $message)`**, que já é chamada por toda mensagem que conta como atividade (cliente, equipe, Bela), passa a cuidar também de `awaiting_reply_since`, como na decisão 10.
  - Ela também é chamada uma segunda vez para a mesma mensagem recebida, quando a mídia termina de processar (`ProcessInboundMedia`). A regra "marca só se não estava marcada" torna isso inofensivo.
  - Quem grava conversa com mensagens fora desse caminho e deixa um cliente esperando precisa preencher a coluna. Isso vale para `PromoteLegacyConversations`, que já sabe quando "o cliente espera resposta", e para o `DemoSeeder`.
- **`User::stageSort(Stage|int $stage): StageSort`** devolve a escolha da pessoa naquela etapa.
- **Nova Action** `App\Actions\Atendimento\SetStageSort::handle(User $user, Stage $stage, StageSort $sort): void` grava a escolha. Escolher "Espera por resposta" remove a chave. É preferência pessoal: não trava conversa, não grava evento e não avisa ninguém em tempo real.
- **`Conversation::scopeOrdered`** (ordem manual) continua como está.
- **Página `Atendimento`:**
  - `stages()` carrega as conversas como hoje e, para cada etapa, ordena a coleção em PHP conforme `stageSort` do usuário logado.
  - **Espera por resposta:** primeiro as que têm `awaiting_reply_since`, por ela crescente. Depois as outras, por `last_message_at` decrescente (ou `opened_at`, quando nunca houve mensagem). O desempate é o `id`.
  - **Mais recentes:** `last_message_at` (ou `opened_at`) decrescente, desempate pelo `id`.
  - **Manual:** a coleção como vem do banco (`ordered()`).
- **`moveConversation`:**
  - **Mesma etapa, que não está em "Manual" para quem arrastou:** a página monta a lista de ids na ordem que a pessoa via, com o cartão no índice em que foi solto, e grava essa sequência como `position` (0..n) da coluna. Isso pede uma Action nova, `App\Actions\Atendimento\ReorderStageConversations::handle(Stage $stage, array $conversationIds): void`, numa transação, que ignora ids que não são conversas abertas daquela etapa e põe no fim as conversas abertas da etapa que faltarem na lista. Depois chama `SetStageSort(..., Manual)` (decisões 9 e 10).
  - **Mesma etapa, já em "Manual":** como hoje.
  - **Entre etapas:** `MoveConversation` com o índice solto se o destino está em "Manual" para quem arrastou, senão com a posição 0. A ordem escolhida das etapas não muda (decisão 11).
- **`HandOffFromAi`:** marca `awaiting_reply_since` com a hora da transferência, se estiver nula (decisão 8).
- **Novo método** `setStageSort(int|string $stageId, string $sort)` na página. Ele busca a etapa ativa com `findOrFail`, valida o valor pelo enum e chama a Action.

## Testes

- **`recordActivity` e a espera:**
  - a mensagem do cliente marca a espera;
  - a segunda seguida mantém a hora da primeira;
  - a resposta da equipe tira a marca, assim como a da Bela e o modelo de retomada;
  - nota interna e evento não mexem nela;
  - a transferência da Bela marca a espera mesmo depois da última mensagem dela, e o cartão transferido fica no topo de "Espera por resposta" com `data-attention="handoff"`;
  - a mídia processada depois não muda a hora.
- **`AwaitingReplyBackfill`:**
  - a conversa com o cliente esperando ganha a hora da primeira mensagem dele depois da última resposta;
  - a conversa respondida fica nula;
  - a conversa sem resposta nenhuma fica com a primeira mensagem do cliente;
  - a conversa transferida pela Bela e ainda não respondida pela equipe fica marcada;
  - fechada, simulação e legado ficam de fora.
- **`PromoteLegacyConversations`:** a conversa levada ao quadro com o cliente esperando ganha a marca.
- **`SetStageSort`:** grava, troca e volta ao padrão removendo a chave; não mexe na escolha de outra pessoa nem na de outra etapa.
- **Página Atendimento (Livewire):**
  - sem escolha, a etapa vem em "Espera por resposta", na ordem da decisão 5;
  - "Mais recentes" ordena pela última mensagem;
  - "Manual" segue `position`;
  - duas pessoas, cada uma com a sua ordem na mesma etapa, veem ordens diferentes;
  - arrastar dentro da coluna passa a etapa para "Manual" só para quem arrastou, e a coluna fica na ordem que ele via, com o cartão onde foi solto;
  - `ReorderStageConversations` ignora id de outra etapa e de conversa fechada, e mantém no fim as que faltarem;
  - arrastar para outra etapa não muda a ordem de nenhuma das duas;
  - o seletor mostra a ordem atual de cada etapa;
  - um valor inválido em `setStageSort` não grava nada.

## Critérios de conclusão

- Os três portões verdes, mais `npm run build`, porque o cabeçalho das colunas ganha markup.
- Deploy: `php artisan migrate --force` (as duas colunas e a recuperação da espera) e `npm run build`.
- `CLAUDE.md`: uma linha em "Padrões adotados" ("a ordem dos cartões no quadro é por pessoa e por etapa, em `users.stage_sorts`; a espera por resposta é `conversations.awaiting_reply_since`, mantida por `recordActivity`") e a linha da branch na tabela "Estado atual".
