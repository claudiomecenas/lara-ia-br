# Kanban de Atendimento — Design (fase 1: board)

Data: 2026-10-13
Stack: Laravel 13, Filament 5.10, Livewire 4.4, Tailwind 4, PostgreSQL, Pest 4, Larastan (nível 7), nunomaduro/essentials.

> **Atualizado pela fase 2** (`2026-10-14-chat-atendimento-design.md`): a tabela `stages` ganhou `handled_by_ai`; conversas agora têm mensagens e os estados pendente/com a IA; fechar e reabrir passaram a gravar eventos e a remover o atendente ao reabrir; o card do Kanban abre o Chat ao clicar. Este documento descreve a fase 1 como foi desenhada.

## Objetivo

Página customizada do Filament com um Kanban de conversas de atendimento. Cada coluna é uma etapa (departamento) e cada card é uma conversa com um contato. Atendentes arrastam conversas entre etapas e reordenam colunas. Etapas são gerenciáveis (criar, renomear, colorir, ativar/desativar, reordenar).

Esta fase entrega apenas o board e os cadastros de apoio. Serve de base para fases futuras: mensagens, integração com a API oficial do WhatsApp e IA de atendimento atuando na etapa SDR.

## Fora de escopo (fase 1)

- Mensagens e painel de chat.
- WhatsApp, IA, broadcasting em tempo real.
- Permissões por departamento ou filtro "minhas conversas". Todo usuário autenticado vê tudo.
- Chat interno entre atendentes.

## Decisões já tomadas

- Página customizada do Filament + `wire:sort` nativo do Livewire 4 (sem dependência JS de drag-and-drop e sem plugin de Kanban).
- Resources padrão do Filament para Etapas, Contatos e Conversas.
- Tema Tailwind customizado do painel para compilar as classes da view do board.
- Código em inglês; rótulos de interface em português.
- Essentials ativo: models estritos (sem lazy loading, `$fillable` explícito, sem acesso a atributos inexistentes), datas `CarbonImmutable`, eager loading automático de relações.
- Qualidade: Pint, PHPStan nível 7 e Pest verdes em toda tarefa.

## Modelo de dados

### `stages` (etapas)

| coluna      | tipo              | notas                                  |
|-------------|-------------------|----------------------------------------|
| id          | bigint            |                                        |
| name        | string(100)       | obrigatório                            |
| color       | string(7)         | hex `#RRGGBB`, obrigatório             |
| position    | unsigned int      | ordem da coluna, começa em 0           |
| is_active   | boolean           | default true; inativa some do board    |
| timestamps  |                   |                                        |

Índice em `position`. Seeder `StageSeeder` cria, nesta ordem: SDR, ATENDIMENTO, LOGISTICA, POS-VENDA, cada uma com uma cor distinta. O seeder é idempotente (usa `firstOrCreate` por nome).

### `contacts`

| coluna      | tipo         | notas                                         |
|-------------|--------------|-----------------------------------------------|
| id          | bigint       |                                               |
| name        | string(150)  | obrigatório                                   |
| phone       | string(20)   | único, formato E.164 (`+5511999999999`)       |
| timestamps  |              |                                               |

O telefone será a chave de ligação com o WhatsApp.

### `conversations`

| coluna               | tipo          | notas                                               |
|----------------------|---------------|-----------------------------------------------------|
| id                   | bigint        |                                                     |
| contact_id           | FK contacts   | obrigatório, `cascadeOnDelete`                      |
| stage_id             | FK stages     | obrigatório, `restrictOnDelete`                     |
| assigned_user_id     | FK users      | nullable, `nullOnDelete`                            |
| position             | unsigned int  | ordem dentro da etapa, começa em 0                  |
| last_message_preview | string(255)   | nullable                                            |
| last_message_at      | timestamp     | nullable                                            |
| unread_count         | unsigned int  | default 0                                           |
| opened_at            | timestamp     | obrigatório; default agora ao criar                 |
| closed_at            | timestamp     | nullable; board mostra apenas `closed_at IS NULL`   |
| timestamps           |               |                                                     |

Índice composto em `(stage_id, position)`.

### Models e relações

- `Stage`: `hasMany(Conversation)`; scope `active()`; scope `ordered()` (por `position`).
- `Contact`: `hasMany(Conversation)`; accessor `initial` (primeira letra do nome, maiúscula).
- `Conversation`: `belongsTo(Contact)`, `belongsTo(Stage)`, `belongsTo(User, 'assigned_user_id')` como `assignee`; scope `open()`; scope `ordered()`.
- Todos com `$fillable`, `casts()` (datas e booleanos) e PHPDoc de propriedades e relações para o Larastan.
- Factories para `Stage`, `Contact` e `Conversation`. Estado `closed()` na factory de conversa.

## Lógica de domínio

Duas classes de ação em `app/Actions/Atendimento/` (criadas com `make:class`), ambas transacionais:

### `MoveConversation`

Entrada: `Conversation`, `Stage` destino, posição inteira (índice zero-based no destino).

1. Se a etapa de origem for diferente do destino, renumera as conversas abertas da origem sequencialmente, sem a conversa movida.
2. Insere a conversa na posição pedida dentro da lista ordenada de conversas abertas do destino e renumera todas sequencialmente.
3. Atualiza `stage_id` e `position` da conversa.

Posição acima do tamanho da lista coloca no fim. Conversa fechada não é movida (o board não a exibe).

### `ReorderStages`

Entrada: `Stage`, posição inteira (índice zero-based entre as etapas ativas, que é o que o board exibe). Reinsere a etapa na posição pedida dentro da lista ordenada de etapas ativas e renumera essas de 0 a n-1; as etapas inativas são renumeradas em seguida (n, n+1, ...), preservando a ordem relativa entre elas. Reordenar uma etapa inativa via board não acontece (ela não é exibida); o `StageResource` reordena a lista completa pelo mecanismo nativo do Filament.

### Posicionamento ao criar

Conversa nova recebe `position = max(position) + 1` dentro da etapa. Etapa nova recebe `position = max(position) + 1`. Isso vale tanto para a criação via Resource quanto via ação do board. Implementado nos próprios models (`creating`), para que seeders, factories e Resources compartilhem a regra.

## Página do board

### Classe

`App\Filament\Pages\Atendimento` (página customizada): rota `/admin/atendimento`, item de navegação "Atendimento" com ícone de chat, ordem 1 no menu. View `resources/views/filament/pages/atendimento.blade.php`.

### Dados

Propriedade computada `stages`: etapas ativas ordenadas, com `conversations` abertas ordenadas e `contact` e `assignee` carregados numa única consulta. Nenhum model em propriedade pública (segurança do Livewire); os handlers recebem ids e consultam com `findOrFail`.

### Layout

- Cabeçalho da página com título "Atendimento" e ações: "Nova etapa" (modal com nome e cor) e "Gerenciar etapas" (link para `StageResource`).
- Área do board com rolagem horizontal; cada coluna tem largura fixa (~20rem), altura até o fim da viewport e rolagem vertical própria para os cards.
- Cabeçalho da coluna: barra superior na cor da etapa, nome, badge com a contagem de conversas e um handle de arrastar.
- Coluna vazia mostra um placeholder "Nenhuma conversa".

### Card

Inspirado na tela "Ao Vivo" da referência (JetSales):

- Círculo com a inicial do contato.
- Nome do contato (truncado em uma linha) e horário: `HH:mm` se `last_message_at` (ou `opened_at`, quando nulo) for hoje; `dd/mm/yyyy` caso contrário.
- Prévia da última mensagem em uma linha truncada; "Sem mensagens" quando nula.
- Badge com tempo em aberto desde `opened_at` no formato `23h 44m` (ou `3d 2h` acima de 24h).
- Bolinha vermelha com `unread_count` quando maior que zero.
- Rodapé com o nome do atendente ou "Sem atendente".

### Drag-and-drop

- Cards: cada lista de coluna tem `wire:sort="moveConversation" wire:sort:group="conversations" wire:sort:group-id="{stage id}"`; cada card tem `wire:key` e `wire:sort:item="{conversation id}"`. Handler: `moveConversation(int $conversationId, int $position, int $stageId)` chama `MoveConversation`.
- Colunas: o contêiner do board tem `wire:sort="reorderStages"`; cada coluna tem `wire:sort:item="{stage id}"` e `wire:sort:handle` no cabeçalho. Handler: `reorderStages(int $stageId, int $position)` chama `ReorderStages`.
- Ids inexistentes resultam em 404 (`findOrFail`). Após cada handler a propriedade computada é descartada para a view refletir o novo estado.

### Atualização periódica

`wire:poll.15s` no contêiner do board.

## Resources (grupo de navegação "Cadastros")

### `StageResource` (Etapas)

- Formulário: nome (obrigatório, máx. 100), cor (`ColorPicker`, hex, obrigatório), ativa (`Toggle`, default true).
- Tabela: nome, cor (`ColorColumn`), ativa (ícone), contagem de conversas abertas. Reordenável por arrastar pelo campo `position`.
- Exclusão bloqueada quando há conversas na etapa (validação na ação de excluir, com notificação).

### `ContactResource` (Contatos)

- Formulário: nome, telefone (obrigatório, único, regex E.164).
- Tabela: nome, telefone, quantidade de conversas; busca por nome e telefone.

### `ConversationResource` (Conversas)

- Formulário: contato (`Select` pesquisável com `createOptionForm` para nome e telefone), etapa (`Select`, apenas ativas), atendente (`Select` de usuários, opcional), prévia da última mensagem (`Textarea`, máx. 255), não lidas (inteiro ≥ 0).
- Tabela: contato, etapa (badge na cor), atendente, última atividade, não lidas, estado (aberta/fechada). Filtros por etapa, atendente e estado. Ação de linha "Fechar" / "Reabrir" (define ou limpa `closed_at`). Ordenação padrão por `last_message_at` desc.

## Tema do painel

1. `php artisan make:filament-theme admin` gera `resources/css/filament/admin/theme.css`.
2. Adicionar o arquivo às entradas do Vite (`vite.config.*`).
3. `->viteTheme('resources/css/filament/admin/theme.css')` no `AdminPanelProvider`.
4. O `theme.css` inclui `@source` para `resources/views/filament/**` para que as classes Tailwind da view do board sejam compiladas.
5. `npm run build` após o setup. Cor primária permanece Amber.

Usar componentes Blade do Filament onde existirem (`x-filament::badge`, `x-filament::avatar`, `x-filament::button`, `x-filament::section`); Tailwind apenas para o grid, colunas e card.

## Testes (Pest, Feature)

- `AtendimentoPageTest`: página exige autenticação; renderiza etapas ativas na ordem e omite inativas; cards aparecem na coluna certa; conversas fechadas não aparecem; `moveConversation` entre colunas atualiza etapa e renumera origem e destino; `moveConversation` dentro da mesma coluna reordena; `reorderStages` renumera; ação "Nova etapa" cria na última posição; id inexistente retorna 404.
- `MoveConversationTest` e `ReorderStagesTest` (unitários das ações): cobrem posição além do fim, mesma etapa, etapa diferente.
- `StageSeederTest`: cria as quatro etapas na ordem e é idempotente.
- `StageResourceTest`, `ContactResourceTest`, `ConversationResourceTest`: listar, criar e editar via helpers do Filament; validação de telefone único; bloqueio de exclusão de etapa com conversas; ação fechar/reabrir.
- Testes usam factories; banco de testes conforme `phpunit.xml` existente.

## Critérios de conclusão

- `php artisan test --compact` verde.
- `vendor/bin/pint --dirty` sem alterações pendentes.
- `vendor/bin/phpstan analyse` com zero erros no nível 7.
- `npm run build` sem erros e board visível em `/admin/atendimento` com as quatro etapas do seeder.
