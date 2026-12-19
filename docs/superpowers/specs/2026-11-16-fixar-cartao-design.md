# Fixar cartão no quadro — Design

Data: 2026-11-16
Stack: a do projeto. Base: `feature/ordenacao-das-etapas` e `feature/notas-e-times` em produção.

> **Estado:** desenho aprovado pelo dono em 2026-11-16 (na conversa). Plano em `docs/superpowers/plans/2026-11-16-fixar-cartao.md`. Implementada na `feature/fixar-cartao`, mergeada na `dev` e na `main` e enviada em 2026-11-16; deploy do dono pendente.

> **Mudança de 2026-11-20 (pedido do dono, `feature/fixar-no-chat`):** a lista do Chat deixou de ser fora de escopo. O cartão do Chat tem o mesmo alfinete do quadro e os fixados ficam no topo das abas Ativos, Pendentes e Todas (entre eles, a mais recente primeiro). Fechados não tem alfinete. Onde este documento diz que o Chat só mostra a marca, vale esta nota.

## Objetivo

Qualquer pessoa da equipe fixa um cartão do quadro. O cartão fixado fica no topo da coluna para o time todo, na visão por etapas e na visão por time, seja qual for a ordem escolhida por cada pessoa.

## Fora de escopo

- Limite de quantidade de fixados (o dono quer sem limite).
- Fixado por pessoa (cada um com os seus).
- Mudar a ordem da lista do Chat; lá só aparece a marca de fixada.
- A Bela saber do fixado; aviso a alguém quando um cartão é fixado.
- Permissão própria para fixar; prazo para o fixado vencer.

## Abordagens

1. **Marca na conversa (escolhida).** `conversations.pinned_at` e `pinned_by_user_id`, gravados por Actions; a ordenação do quadro põe os fixados na frente. Vale para todos por construção, acompanha a conversa quando ela muda de etapa ou de pessoa e usa o tempo real que já existe.
2. **Guardar por pessoa (`users.board_settings`).** Descartada: o dono quer o fixado para o time todo.
3. **Reaproveitar a ordem manual (`position`).** Descartada: nas ordens "Espera por resposta" e "Mais recentes" a posição manual não vale, e o cartão sairia do topo.

## Decisões

### Do dono (2026-11-16)

1. O fixado vale para o time todo.
2. Sem limite: podem ser fixados quantos quiserem.
3. **Só quem fixou pode desafixar.**
4. Fixar e desafixar é por **ícone** no cartão (não por item de menu).
5. Vale na visão por etapas e na visão por time.

### Minhas, apresentadas ao dono e não contestadas

1. Qualquer pessoa da equipe fixa.
2. Os fixados ficam no topo da coluna nas três ordens e nas duas visões; entre eles vale a ordem que a pessoa escolheu para a coluna.
3. Mudar de etapa ou de atendente não solta: o cartão aparece no topo da coluna nova.
4. Fechar a conversa solta o fixado. Conversa fechada não reabre (reabrir cria outra), então a nova nasce sem fixar.
5. Na ordem Manual os fixados continuam em cima: um cartão comum solto entre os fixados fica logo abaixo deles; um fixado solto entre os comuns volta ao grupo de cima.
6. O histórico da conversa registra "Fulano fixou a conversa" e "Fulano desafixou a conversa".

### Minhas, novas (o dono pode mudar)

1. **Quem fixou saiu ou não pode mexer:** o Super Admin também desafixa (regra geral do `Gate::before`), e se o usuário que fixou for excluído (`pinned_by_user_id` nulo) qualquer pessoa desafixa. Sem isso um cartão poderia ficar preso para sempre.
2. O Heroicons não tem alfinete: o ícone é um SVG próprio (`x-icons.pin`), contorno quando não fixado e cheio quando fixado.
3. O cartão fixado leva o ícone cheio e uma borda de destaque (`ring-2` âmbar) quando não há outro destaque (mensagem nova ou transferência têm prioridade na cor; o ícone cheio aparece sempre).
4. Cartão fixado por outra pessoa: ícone cheio sem clique, com o texto "Fixada por Fulano". Fixado por mim: "Desafixar". Não fixado: "Fixar".
5. Cartões da coluna da Bela (as duas visões) também podem ser fixados.
6. O ícone fica na faixa da direita do cartão, acima do ⋮, com alvo de 44px; mesmo markup no celular.
7. Tocar no alfinete de um cartão fixado por outra pessoa mostra o aviso "Fixada por Fulano · Só quem fixou pode desafixar." (no celular não há dica ao passar o mouse).
8. Arrastar dentro de uma coluna Manual que tem fixado grava a ordem vista como ordem manual: o cartão fixado passa a ser o primeiro da ordem manual e, depois de desafixado, continua no topo até alguém arrastar.
9. O ícone diz o que faz ("Fixar" ou "Desafixar"): com o quadro desatualizado, o clique nunca vira a ação contrária; a pessoa recebe "A conversa já está fixada" ou "A conversa não está fixada".

## Modelo de dados

Migration `add_pin_to_conversations_table`:

- `pinned_at` timestamp nulo;
- `pinned_by_user_id` FK nula para `users`, `nullOnDelete`.

Sem índice (o quadro já carrega todas as abertas) e sem recuperação de dados.

`Conversation`: `@property`, cast de `pinned_at`, relação `pinnedBy()`, `isPinned(): bool` (aberta e com `pinned_at`). No `saving` que já existe: quando `closed_at` passa a ter valor, `pinned_at` e `pinned_by_user_id` viram nulos (um lugar só para todos os caminhos de fechamento).

## Lógica

- `App\Actions\Atendimento\PinConversation::handle(Conversation $conversation, User $actor): void` — trava a linha (`LocksConversation`), exige conversa aberta ("A conversa já está fechada") e não fixada ("A conversa já está fixada"), grava `pinned_at = now()` e `pinned_by_user_id`, registra o evento "{nome} fixou a conversa".
- `App\Actions\Atendimento\UnpinConversation::handle(Conversation $conversation, User $actor): void` — trava, exige fixada ("A conversa não está fixada") e `$actor->can('unpin', $conversation)` ("Só quem fixou pode desafixar"), limpa as duas colunas, registra "{nome} desafixou a conversa".
- `ConversationPolicy::unpin(User $user, Conversation $conversation): bool` — verdadeiro quando `pinned_by_user_id` é o do usuário ou é nulo. O Super Admin passa pelo `Gate::before`.
- Fixar não conta como atividade: não mexe em `awaiting_reply_since`, `last_message_at` nem `unread_count`. O aviso em tempo real sai pelo observer de `Conversation`, como toda gravação.
- `Atendimento::sortConversations()` passa a pôr os fixados na frente depois de ordenar (partição estável), para as três ordens. Serve às duas visões, que já passam por ele.
- Arrasto (`moveConversation`): com fixado na coluna, a ordem vista deixa de ser a ordem manual crua. Dentro da mesma etapa, coluna Manual com algum fixado usa o caminho da "ordem vista" (`ReorderStageConversations` com a lista vista), sem trocar a ordem da pessoa. Vindo de outra etapa para coluna Manual, o índice visto é convertido para a posição na ordem manual (antes do cartão visto naquele índice, como `fullIndex` já faz com o filtro por pessoa). `mergeHidden` continua valendo com o filtro por pessoa.
- Página `Atendimento`: `togglePin(int|string $conversationId): void` chama a Action certa e converte `ConversationActionNotAllowed` em notificação (`refuse`).

## Telas

```
┌───────────────────────────────┬────┐
│ (A) Ana Exemplo         14:02 │ 📌 │  ← alfinete: contorno = fixar, cheio = fixada
│     Última mensagem…          │ ⋮  │
│ ⏱ 2h 10m  Novo      Atendente │    │
└───────────────────────────────┴────┘
```

Mesma faixa nas duas visões. Na lista do Chat (mesmo cartão, sem botões) a conversa fixada mostra só o ícone cheio ao lado do horário.

## Testes

- Actions: efeito, evento gravado e cada pré-condição violada (fechada, já fixada, não fixada, outra pessoa tentando desafixar, Super Admin desafixando, quem fixou excluído); fixar não mexe em espera, atividade nem não lidas; fechar (pela equipe e pela Bela) solta.
- Ordem: fixados no topo em "Espera por resposta", "Mais recentes" e "Manual"; entre fixados vale a ordem da coluna; cada pessoa vê os mesmos fixados; visão por time com fixados no topo de cada coluna; fixado acompanha a mudança de etapa e a transferência.
- Arrasto na Manual com fixados: comum solto no índice 0 fica logo abaixo dos fixados; fixado solto no fim continua em cima; cartão vindo de outra etapa cai antes do cartão visto no índice; com filtro por pessoa a ordem dos escondidos se mantém.
- Tela: ícone com os três estados (`data-pin="off|mine|other"`), `togglePin` fixa e desafixa, recusa vira notificação; o cartão do Chat mostra a marca e não mostra botão.

## Critérios de conclusão

- Testes acima e os três portões verdes; `npm run build` (classes novas no cartão).
- Deploy do dono: `php artisan migrate --force` e `npm run build`.
