# Histórico do Contato — Design (fase 3a: fechamento definitivo, resumo e histórico encadeado)

Data: 2026-10-15
Stack: Laravel 13, Filament 5.10, Livewire 4.4, Tailwind 4, PostgreSQL, Pest 4, Larastan (nível 7), nunomaduro/essentials.
Base: fases 1 e 2 (`docs/superpowers/specs/2026-10-13-kanban-atendimento-design.md`, `docs/superpowers/specs/2026-10-14-chat-atendimento-design.md`). Esta spec vem **antes** da API para o n8n (`docs/superpowers/specs/2026-10-15-api-n8n-design.md`), que depende do modelo de conversa definido aqui.

> **Estado:** implementado em 2026-10-15 e mergeado na `dev` e na `main` em 2026-10-16. Além do previsto aqui, a mesma branch entregou: badge "Novo" / "Voltou · N" nos cards, dados de exemplo mais ricos, logo e cor azul do painel, favicon e notificação ao mover card de etapa.

## Objetivo

Mudar o ciclo de vida da conversa para que cada atendimento seja um registro próprio, do primeiro contato ao fechamento, e para que a equipe e a Bela tenham o contexto de tudo que já aconteceu com aquele contato. Ao fechar, o atendente escolhe um **motivo de fechamento** (cadastrável, para medir) e confirma um **resumo**, sugerido pela IA e editável. Ao atender um contato que já teve conversas, o Chat mostra a última conversa anterior na íntegra, o resumo das duas anteriores a ela, e permite expandir qualquer uma e carregar mais.

## Fora de escopo (fase 3a)

- Painel ou relatório de métricas por motivo. Nesta fase, só coluna e filtro na listagem de Conversas.
- Editar motivo ou resumo depois de fechar.
- Excluir ou arquivar conversa antiga.
- Migração de dados de produção: não existe produção. O banco local é recriado pelo dono com `migrate:fresh --seed`.
- API para o n8n, mídia e transcrição (spec seguinte). Tempo real com Reverb (spec posterior).

## Decisões já tomadas

- **Fechar é definitivo.** Conversa fechada não recebe mensagem, não muda de etapa e não volta a abrir.
- **Mensagem nova de contato sem conversa aberta cria outra conversa**, na etapa atendida pela IA. Isso substitui a reabertura automática pelo cliente que existe hoje.
- **"Reabrir" pela equipe também cria uma conversa nova**, na primeira etapa humana ativa, pendente. O registro antigo não muda.
- **Sem ponteiro entre conversas.** O encadeamento é por contato e por **data e hora de abertura** (`opened_at`, timestamp). Duas conversas do mesmo contato no mesmo dia ficam na ordem da hora.
- **Resumo: a IA sugere e o atendente edita.** Modelo barato e configurável; padrão Claude Haiku 5.5 (`claude-haiku-5-5`) pelo SDK oficial `anthropic-ai/sdk`, que o central já usa. Sem chave ou com falha, o atendente escreve do zero.
- **Motivos de fechamento são cadastro**, com CRUD no painel, para medir.
- O resumo do fechamento é da conversa inteira. É diferente da nota que a Bela deixa ao transferir, que resume só a qualificação e continua existindo.
- Etapas nunca são identificadas pelo nome no código: a da IA é a marcada com `handled_by_ai`, a humana é a primeira ativa sem a marca.

## Modelo de dados

### `closing_reasons` — nova tabela

| coluna | tipo | uso |
|---|---|---|
| `id` | bigint | |
| `name` | string 80, único | rótulo mostrado no fechamento e nas listagens |
| `position` | unsigned int, padrão 0 | ordem no select |
| `is_active` | boolean, padrão true | inativo não aparece no fechamento; conversas antigas continuam apontando para ele |
| `timestamps` | | |

Model `ClosingReason` com `#[Fillable]`, scopes `active()` e `ordered()`, relação `conversations()`. Factory. Seeder `ClosingReasonSeeder`, chamado pelo `DatabaseSeeder`, com: Contratou, Sem resposta, Preço, Fora da área, Duplicado, Outro. O seeder usa `firstOrCreate` por nome, como o `StageSeeder`.

### `conversations` — colunas novas

| coluna | tipo | uso |
|---|---|---|
| `closing_reason_id` | FK nula para `closing_reasons`, `restrictOnDelete` | obrigatória quando `closed_at` não é nulo (regra na Action, não no banco) |
| `summary` | text, nulo | resumo confirmado pelo atendente ao fechar |
| `closed_by_user_id` | FK nula para `users`, `nullOnDelete` | quem fechou |

Model `Conversation`: `@property` novos, relações `closingReason()` e `closedBy()`, scope `forContact(Contact $contact)` e método estático `previousOf(Conversation $conversation)` que devolve as conversas do mesmo contato com `opened_at` anterior, da mais recente para a mais antiga. `isOpen()` continua `closed_at === null`.

Índice `(contact_id, opened_at)` em `conversations`.

### `messages`

Sem mudança nesta spec.

## Lógica de domínio (Actions)

### `CloseConversation` (muda)

`handle(Conversation $conversation, User $actor, ClosingReason $reason, string $summary): void`

- Lança `ConversationActionNotAllowed` se já fechada ("A conversa já está fechada") ou se o motivo está inativo ("Motivo de fechamento inativo").
- `summary` é obrigatório, sem espaços nas pontas, até 2000 caracteres; vazio lança `ConversationActionNotAllowed('Informe o resumo do atendimento')`.
- Grava `closed_at`, `closing_reason_id`, `summary`, `closed_by_user_id`.
- Evento: "{nome} fechou a conversa: {motivo}".

### `ReopenConversation` (muda de significado)

`handle(Conversation $closed, User $actor): Conversation`

- Lança `ConversationActionNotAllowed` se a conversa recebida está aberta ("A conversa ainda está aberta") ou se o contato já tem outra conversa aberta ("O contato já tem uma conversa aberta"; a interface leva o atendente a ela).
- Cria uma conversa nova para o mesmo contato em `Stage::firstHumanStage()` (sem etapa humana ativa, `ConversationActionNotAllowed`), sem atendente, `opened_at` agora, `position` ao final da etapa.
- Evento na conversa nova: "{nome} reabriu o atendimento". A conversa antiga não recebe nada.
- Devolve a conversa nova; o Chat a abre.

### `RecordInboundMessage` (muda)

Deixa de reabrir conversa fechada. Em conversa fechada lança `ConversationActionNotAllowed('A conversa está fechada')`. Quem decide criar uma conversa nova é a camada de recepção (a API, na spec seguinte; o `DemoSeeder` e os testes criam direto).

### `OpenConversation` (nova)

`handle(Contact $contact, Stage $stage): Conversation`. Cria a conversa com `opened_at` agora e `position` ao final da etapa, e grava o evento "Conversa aberta". Lança `ConversationActionNotAllowed` se o contato já tem conversa aberta. `ReopenConversation` e a API da spec seguinte usam esta Action; o que hoje está espalhado em seeder e testes passa a chamá-la.

### `SuggestConversationSummary` (nova)

`handle(Conversation $conversation): ?string`. Monta o texto da conversa (mensagens de cliente, atendente e IA e notas internas, com autor e hora, sem eventos) e chama o `ConversationSummarizer`. Devolve `null` quando o serviço não está configurado ou falha; nunca lança para a interface. Conversa sem mensagens devolve `null` sem chamar o modelo.

### Interface `App\Services\Ai\ConversationSummarizer`

`summarize(string $transcript): string`. Lança `SummaryUnavailable` em qualquer falha.

- `ClaudeConversationSummarizer`: `anthropic-ai/sdk`, modelo de `services.anthropic.summary_model` (padrão `claude-haiku-5-5`), `maxTokens` 600, timeout 20 s. Prompt de sistema fixo, em português: resumir o atendimento em até cinco linhas cobrindo demanda (serviço, datas, trajeto, pessoas), decisão ou situação final e pendências; sem inventar dados ausentes.
- `NullConversationSummarizer`: ligada quando não há `ANTHROPIC_API_KEY`; lança `SummaryUnavailable`.
- `FakeConversationSummarizer` nos testes, devolvendo texto fixo ou lançando.

## Telas

### Modal "Fechar conversa" (Chat)

A ação `close` de `ConversationThread` ganha formulário:

- **Motivo**: select obrigatório com os motivos ativos em ordem.
- **Resumo**: textarea obrigatória, até 2000 caracteres. Ao abrir o modal, o campo é preenchido pela sugestão: o componente chama `SuggestConversationSummary` no `mountUsing`/ao montar o formulário, com estado "Gerando sugestão…" enquanto espera. Sugestão nula deixa o campo vazio com a mensagem "Não foi possível gerar a sugestão; escreva o resumo." O atendente edita livremente.
- Confirmar chama `CloseConversation`. Erros de domínio viram notificação, como hoje.

A chamada ao modelo é síncrona na requisição do Livewire, limitada pelo timeout de 20 s. É o único ponto em que o painel espera por IA; se virar incômodo, a spec seguinte de tempo real pode movê-la para job com evento.

### "Reabrir" (Chat, aba Fechados)

Continua visível em conversa fechada. Ao confirmar, chama o novo `ReopenConversation` e abre a conversa criada. Se o contato já tem conversa aberta, notifica e abre essa.

### Bloco "Histórico com este contato" (Chat)

No topo de `ConversationThread`, antes das mensagens da conversa atual, só quando o contato tem pelo menos uma conversa anterior à aberta:

- Cabeçalho recolhível "Histórico com este contato (N conversas anteriores)", recolhido por padrão.
- Expandido, lista em ordem da mais recente para a mais antiga:
  - **Última conversa anterior**: cabeçalho com abertura, fechamento, motivo e resumo; abaixo, as mensagens na íntegra, com o mesmo partial `message.blade.php` da conversa atual.
  - **Duas anteriores a ela**: só cabeçalho com datas, motivo e resumo, e o botão "Ver conversa completa", que carrega as mensagens sob demanda (`wire:click` com o id, `findOrFail`, sem model em propriedade pública).
  - **"Carregar mais"**: traz as próximas duas, no mesmo formato de resumo, enquanto `previousOf` tiver mais.
- O componente guarda só ids e flags (`expandedConversationIds`, `loadedPreviousCount`), nunca models.

Conversa fechada aberta pela aba Fechados mostra o mesmo bloco com as conversas anteriores a ela.

### CRUD de Motivos de Fechamento

`app/Filament/Resources/ClosingReasons/` nos moldes de `Stages`: listagem com nome, posição e ativo, formulário com os três campos, item de menu "Motivos de fechamento" no grupo Cadastros. Sem exclusão quando há conversas apontando (o `restrictOnDelete` vira notificação).

### Listagem de Conversas (Filament)

Colunas "Motivo" e "Fechada por", filtro por motivo. Resumo visível na página de visualização da conversa.

### Kanban

Sem mudança: só conversas abertas aparecem, e uma conversa nova entra como qualquer outra.

## Dados de exemplo

`DemoSeeder` passa a abrir conversas por `OpenConversation` e a fechar por `CloseConversation` com motivo e resumo. Um contato ("Mariana", telefone inventado) ganha três conversas fechadas em datas e horas diferentes, com resumos distintos, e uma aberta em ATENDIMENTO, para a equipe ver o bloco de histórico com "última íntegra, dois resumos, carregar mais" funcionando sem IA configurada.

## Documentação

`docs/dominio.md`: novo diagrama do ciclo de vida (fechada é terminal; cliente escreve de novo ou equipe reabre cria conversa nova), definição de Motivo de Fechamento e do bloco de histórico. `docs/ecossistema.md` e `CLAUDE.md` atualizados ao fim da fase.

## Testes (Pest, Feature)

- `tests/Feature/Actions/CloseConversationTest`: fecha com motivo e resumo e grava os três campos e o evento com o motivo; recusa já fechada; recusa motivo inativo; recusa resumo vazio e acima de 2000.
- `tests/Feature/Actions/ReopenConversationTest`: cria conversa nova na primeira etapa humana, pendente, com evento; a antiga não muda; recusa conversa aberta; recusa contato com outra conversa aberta; sem etapa humana ativa, 409.
- `tests/Feature/Actions/OpenConversationTest`: cria com posição ao final; recusa contato com conversa aberta.
- `tests/Feature/Actions/RecordMessagesTest` (ajuste): mensagem do cliente em conversa fechada é recusada; não reabre.
- `tests/Feature/Actions/SuggestConversationSummaryTest`: transcrição montada com autores e sem eventos; devolve o texto do serviço falso; devolve nulo em falha; devolve nulo sem mensagens.
- `tests/Feature/Models/ConversationTest`: `previousOf` ordena por `opened_at` decrescente, inclusive duas no mesmo dia; ignora outros contatos.
- `tests/Feature/Livewire/Chat/CloseConversationModalTest`: campo preenchido com a sugestão; campo vazio com aviso quando a sugestão falha; fechamento grava; motivo inativo não aparece.
- `tests/Feature/Livewire/Chat/ContactHistoryTest`: bloco ausente com uma conversa; presente com última íntegra e dois resumos; "Ver conversa completa" carrega mensagens; "Carregar mais" traz mais duas; some quando acabam.
- `tests/Feature/Filament/ClosingReasonResourceTest`: listar, criar, editar, bloquear exclusão com conversas.
- `tests/Feature/Filament/ConversationResourceTest` (ajuste): colunas e filtro por motivo.
- Seeder: `DemoSeeder` roda e deixa o contato de exemplo com três conversas fechadas e uma aberta.

## Critérios de conclusão

- Três portões verdes (`sail test --compact`, PHPStan nível 7 sem erros, Pint).
- Fechar uma conversa no Chat exige motivo e resumo, com sugestão vinda do modelo quando há chave e sem quebrar quando não há.
- Reabrir e mensagem nova de contato conhecido criam conversa nova; a antiga permanece intacta.
- Bloco de histórico funciona com os dados do `DemoSeeder`.
- CRUD de motivos no painel; filtro por motivo na listagem de Conversas.
- `docs/dominio.md` atualizado.
- Branch `feature/historico-do-contato` parada no último commit local, aguardando o dono para merge e push.
