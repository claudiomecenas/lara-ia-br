# Ordem das colunas na visão por time — Design

Data: 2026-11-21
Stack: a do projeto. Base: `feature/notas-e-times` em produção.

> **Estado:** desenho aceito pelo dono em 2026-11-21 (na conversa), com o reforço de que a ordem feita no computador vale no celular, nas colunas do time e nas etapas. Implementada na `feature/ordem-das-colunas-do-time` no mesmo dia, sem plano separado (mudança pequena); mergeada na `dev` e na `main` e enviada em 2026-11-21; deploy do dono pendente.

> **Mudança de 2026-11-21, depois do teste do dono em produção (`feature/mover-todas-as-colunas-do-time`):** todas as colunas se movem, também "Sem responsável" e a Bela, e a Bela fica por padrão logo depois de "Sem responsável". As duas colunas que não são pessoa guardam o lugar na tabela `team_board_columns` (chave e posição), na mesma sequência de `users.board_position`; a ordem inteira é lida por `App\Support\TeamBoardOrder::keys()` e gravada por `ReorderTeamColumns::handle(string $column, ?string $before)`, com chaves de coluna em vez de usuários. Onde este documento diz que as duas colunas são fixas, vale esta nota.

## Objetivo

Na página Atendimento, visão "Por time", arrastar a coluna de uma pessoa para mudar a ordem das colunas. A ordem é uma só, vale para todos os usuários, como a ordem das etapas na visão "Por etapas".

## Fora de escopo

- Ordem por pessoa (cada um com a sua): o dono quer a mesma para todos.
- Mover as colunas "Sem responsável" e da Bela.
- Usar essa ordem em outras listas (filtro por pessoa, janela de transferir, Usuários): continuam em ordem alfabética.
- Arrastar coluna no celular (abaixo de 1024px nada se arrasta; a faixa de nomes no topo segue a ordem gravada).
- Permissão própria para reordenar.

## Decisões

### Do dono (2026-11-21)

1. As colunas das pessoas na visão por time podem ser arrastadas.
2. A ordem é mantida para todos os usuários, como nas etapas.
3. A ordem feita no computador é a mesma no celular, na visão por time e na visão por etapas (nas etapas já era assim; ganhou teste).

### Minhas (o dono pode mudar)

1. **"Sem responsável" continua sempre a primeira e a Bela sempre a última.** Só as colunas de pessoas se movem, entre si.
2. **Qualquer pessoa da equipe arrasta**, como já é com as etapas (não há permissão para reordenar etapas).
3. **Arrasta-se pelo nome no topo da coluna**, só no computador, igual às etapas.
4. **Quem ainda não foi posicionado** (usuário novo, ou todos antes do primeiro arrasto) vem depois dos posicionados, em ordem alfabética. Antes de alguém arrastar, o quadro fica como hoje.
5. **A ordem é da pessoa, não da coluna visível:** fica guardada mesmo quando a pessoa some do quadro (sem conversa aberta e sem etapa) e vale quando ela volta.
6. **Os outros quadros abertos se atualizam na hora** (tempo real), como ao reordenar etapas.

## Modelo de dados

Migration `add_board_position_to_users_table`: `users.board_position`, inteiro nulo, sem valor inicial. Sem recuperação de dados.

`User`: `@property int|null $board_position`.

## Lógica

- `App\Actions\Atendimento\ReorderTeamColumns::handle(User $person, ?User $before): void` — numa transação, monta a ordem de todos os usuários (escopo `User::inBoardOrder()`: posicionados por `board_position`, depois os demais por nome), tira `$person`, coloca logo antes de `$before` (ou no fim, quando nulo) e regrava `board_position` de todos em sequência. Avisa os quadros por `Realtime::stagesChanged()` (o mesmo aviso da reordenação de etapas; a gravação é em massa e não passa pelo model).
- `Atendimento::teamColumns()` ordena as pessoas por `board_position` (nulos por último) e depois por nome.
- `Atendimento::reorderTeamColumns(int|string $personId, int|string $position)` — recebe do arrasto a pessoa e o índice entre **todas** as colunas desenhadas (o Livewire conta também as fixas); traduz o índice para "antes de quem" (a coluna naquele índice, sem contar a arrastada; solta sobre "Sem responsável" vira a primeira pessoa, sobre a Bela ou depois vira a última) e chama a Action. Regra de negócio fica na Action.

## Telas

`team-board.blade.php`: o contêiner das colunas ganha `wire:sort="reorderTeamColumns"`; cada coluna de pessoa é um item, com o nome como alça (`wire:sort:handle`, `cursor-grab` só de `lg` para cima). "Sem responsável" e a Bela ficam fora da ordenação. O arrasto de cartões entre colunas continua como está.

## Testes

- Action: move para o meio, para o começo e para o fim; quem não tinha posição passa a ter; pessoa fora do quadro mantém o lugar relativo; aviso em tempo real enviado.
- Página: colunas na ordem gravada; não posicionados depois, em ordem alfabética; "Sem responsável" primeiro e Bela por último sempre; a ordem gravada por uma pessoa aparece para outra; `reorderTeamColumns` com o índice visto; a faixa do celular na mesma ordem; a visão por etapas não muda.
- Tela: o nome da coluna de pessoa é alça de arrasto; "Sem responsável" e Bela não são itens.

## Critérios de conclusão

- Testes acima e os três portões verdes; `npm run build`.
- Deploy do dono: `php artisan migrate --force` e `npm run build`.
