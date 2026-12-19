# Lara Atende no celular — Design (fase 9: uso pelo smartphone)

Data: 2026-11-10
Stack: a do projeto (Laravel 13, Filament 5, Livewire 4, Alpine, Tailwind 4 pelo tema `resources/css/filament/admin/theme.css`, Pest 4, Larastan 7). Nenhuma dependência nova.
Base: fases 1 a 8 na `main`, em produção.

> **Estado:** aprovada pelo dono em 2026-11-10 (brainstorm com protótipo e revisão de construtor no mesmo dia; decisões 15, 17 e 18 e o item Contatos da barra saíram da revisão). Plano em `docs/superpowers/plans/2026-11-10-mobile.md`. Implementada em `feature/mobile`, mergeada na `dev` e na `main` e enviada em 2026-11-10 por autorização do dono; o dono viu, aprovou ("ficou muito bom") e pediu um ajuste, feito e enviado no mesmo dia (9bbeaa1, `main` d7542d6): com a conversa na IA, "Iniciar atendimento" sai do cabeçalho do celular (já está na barra abaixo das mensagens) e os detalhes repetem o nome inteiro do contato. A tabela de ações do cabeçalho abaixo vale com essa exceção. Em produção desde 2026-11-10 (deploy do dono, `main` 0729f94). O roteiro num celular de verdade está sendo feito pelo dono, sem problemas até agora. Desvios da implementação: no computador "Mover de etapa" é um botão só com ícone (um quarto botão com texto espremia o nome do contato); o ⋮ do cartão abre um diálogo centrado no computador; o cabeçalho da etapa some no celular (a faixa já mostra nome, cor e contagem); o telefone nos detalhes da conversa é um link de ligação.

## Objetivo

A equipe vai passar muito tempo atendendo pelo smartphone. Hoje o painel só funciona bem no computador. Três problemas relatados pelo dono:

1. **Atendimento:** ao tentar rolar a tela para ver os atendimentos de baixo, o dedo arrasta o cartão.
2. **Atendimento:** não dá para ver o pipeline; a pessoa fica presa numa etapa só.
3. **Chat:** a conversa fica na lateral, fora da tela; não dá para ler nem responder.

Esta fase deixa o Lara Atende confortável numa tela de celular, com **navegação para todas as etapas e todos os recursos que um atendimento usa hoje**, sem mudar o que o computador mostra.

Sucesso: uma atendente faz um atendimento inteiro só com o celular e uma mão (achar a conversa, ler, ouvir áudio, responder, assumir, transferir, mover de etapa, fechar com motivo e resumo, consultar o histórico), sem rolagem lateral da página, sem zoom involuntário e sem arrastar nada por engano.

## Fora de escopo

- App instalável (PWA), notificação push com o navegador fechado, uso offline.
- Envio de anexo e de áudio pela equipe (continuam fora, como hoje).
- Reordenar etapas e reordenar cartões dentro da etapa pelo celular. Ficam só no computador.
- Gestos de deslizar em cima do cartão (ex.: deslizar para fechar).
- Layout próprio para tablet: abaixo de 1024px vale o layout de celular; de 1024px para cima, o de computador.
- Redesenho das telas no computador.
- Indicador de digitando e presença.

## Anti-objetivos (o que tornaria a fase um fracasso mesmo "funcionando")

- Qualquer mudança visível no computador além das três listadas em "Mudanças que também aparecem no computador".
- Uma ação de atendimento que exista no computador e não seja alcançável no celular.
- Regra de negócio nova em Blade, Livewire ou página Filament. Toda mudança de estado continua passando pelas Actions de `app/Actions/Atendimento/`.
- Duas implementações da mesma tela (uma "mobile" e uma "desktop" com markup duplicado e lógica divergente). É a mesma tela, responsiva.

## Decisões já tomadas

### Do dono (2026-11-10)

1. Atendimento no celular: **uma etapa por tela**, etapas em botões no topo com a contagem, deslizar para o lado troca de etapa (protótipo aprovado).
2. No celular, **mover cartão é pelo botão ⋮** ("Mover para…"), não arrastando (protótipo aprovado).
3. Chat no celular: **lista em tela cheia → toca → conversa em tela cheia com ← para voltar** (protótipo aprovado).
4. **Navegação para todas as etapas e todos os recursos de um atendimento** tem de estar garantida.

### Minhas, apresentadas ao dono e aceitas em bloco ("pode seguir")

5. **Corte em 1024px** (`lg` do Tailwind), o mesmo ponto em que o Filament troca o menu lateral fixo pela gaveta. Abaixo: celular. Acima: computador, como hoje.
6. **Barra fixa embaixo** no celular com Atendimento, Chat (com o contador de pendentes), Contatos e "Mais" (abre o menu completo do Filament).
7. **Ponto de alerta na etapa** que tem conversa pedindo atenção, visível mesmo estando em outra etapa.
8. **"Mover de etapa" também de dentro da conversa** (novidade: hoje só pelo quadro).
9. **Reordenar etapas só no computador.**
10. Cabeçalho da conversa enxuto que expande ao tocar; histórico recolhido que abre em tela cheia; campo de mensagem que cresce e não fica atrás do teclado.
11. Revisão das demais telas (Contatos, Conversas, Simulações, cadastros, perfil, login, Simulador) para caber no celular.

### Minhas, detalhes de construção (o dono pode derrubar)

12. Mover pelo ⋮ coloca a conversa **no topo** da etapa de destino (posição 0), para quem moveu ver onde foi parar.
13. O ⋮ do cartão aparece **também no computador** (ver abaixo), onde convive com o arrastar.
14. No celular, **Enter quebra linha** no campo de mensagem e o envio é pelo botão; no computador continua Enter envia e Shift+Enter quebra linha.
15. A barra de baixo **some enquanto uma conversa está aberta no Chat** no celular, para o campo de mensagem ficar junto ao teclado, como nos apps de mensagem; o ← devolve a barra. **No Simulador a barra fica sempre visível**: ele não tem lista para onde voltar, e a barra é a saída.
17. **A barra de cima do Filament continua visível** com a conversa aberta no celular (menu, sino, usuário). "Tela cheia" quer dizer a largura inteira e toda a altura entre a barra de cima e o fim da área visível: um painel no fluxo da página, não uma camada fixa por cima do painel.
18. **"Voltar" do navegador passa a percorrer as conversas abertas também no computador.** É consequência de usar o histórico do navegador para o ← do celular; fazer só no celular exigiria código próprio de histórico, sem ganho para a equipe.
16. No celular, o **título da página e os botões de cabeçalho** de Atendimento ("Nova etapa", "Gerenciar etapas") e do Chat ficam escondidos para ganhar altura. Etapas continuam alcançáveis por Mais → Etapas.

## Mudanças que também aparecem no computador

Só estas três:

- Cada cartão do quadro Atendimento ganha o botão ⋮ "Mover para…".
- O cabeçalho da conversa no Chat ganha a ação "Mover de etapa".
- No Chat, cada conversa selecionada vira uma entrada no histórico do navegador (decisão 18).

Todo o resto deve ficar igual de 1024px para cima. O critério de conclusão inclui conferir isso.

## Regras gerais do layout de celular

- **Sem rolagem lateral da página** em 360px de largura, em nenhuma tela do painel. Rolagem lateral só dentro de um componente que a pede de propósito (o quadro de etapas, as abas, uma tabela larga).
- **Alvo de toque mínimo de 44×44px** em tudo que é tocável nas telas de atendimento (cartões, ⋮, abas, botões de etapa, ←, enviar, itens de menu).
- **Campos de texto com fonte de 16px ou mais** abaixo de 1024px, para o iPhone não dar zoom ao focar.
- **Altura pela área visível de verdade**: usar `dvh` (com `vh` como reserva) em vez de `100vh`, para a barra do navegador e o teclado não cobrirem o campo de mensagem. Respeitar `env(safe-area-inset-bottom)` na barra de baixo e no campo de mensagem.
- Tema claro e escuro continuam funcionando.
- Classes responsivas do Tailwind sobre o mesmo markup (`lg:` para o computador). Depois de mexer em Blade ou classes: `npm run build`.

## Barra de navegação inferior

Componente Livewire de classe `App\Livewire\MobileNav`, renderizado por render hook do painel só para usuário autenticado, visível só abaixo de 1024px (`lg:hidden`), fixo no rodapé.

| item | destino | observação |
|---|---|---|
| Atendimento | página `Atendimento` | |
| Chat | página `Chat` | selo com o número de conversas pendentes (mesma consulta de `ConversationList::counts['pendentes']`, reaproveitada, não copiada); vermelho quando > 0 |
| Contatos | lista de `ContactResource` | protegido por `can('viewAny', Contact::class)`; hoje a policy libera para todos, então aparece sempre. Nenhuma permissão nova |
| Mais | abre a gaveta do menu lateral do Filament | dá acesso a tudo: Conversas, Simulador, Simulações, cadastros, perfil |

- O item da página atual fica destacado.
- O selo de pendentes atualiza em tempo real pelo canal `atendimento` (`.conversation.changed`) e na reconexão (`lara-realtime-reconnected`), como a lista do Chat.
- O conteúdo das páginas ganha folga embaixo do tamanho da barra, para nada ficar escondido atrás dela.
- A barra some quando há conversa aberta no Chat (decisão 15); no Simulador fica sempre visível. Como fazer (classe no `body`, evento, store do Alpine) fica com quem constrói.
- O sino das fechadas pela Bela e o menu do usuário continuam na barra de cima do Filament.

## Atendimento (quadro) no celular

Mesma página `App\Filament\Pages\Atendimento`, mesma view.

**Faixa de etapas (nova, só no celular).** Fixa no topo do quadro, com rolagem lateral própria. Um botão por etapa ativa, na ordem do quadro: nome, contagem de conversas abertas e a cor da etapa. O botão da etapa visível fica destacado e é trazido para dentro da faixa quando a etapa muda. Etapa com pelo menos uma conversa em que `needsAttention()` é verdadeiro mostra um ponto de alerta. Tocar num botão leva à etapa.

**Colunas.** Abaixo de 1024px cada coluna ocupa a largura inteira da tela, com encaixe (`scroll-snap`) ao deslizar para o lado; de 1024px para cima, as colunas de largura fixa lado a lado de hoje. A rolagem vertical é da lista de cartões da etapa. A etapa visível se mantém quando o quadro é atualizado pelo tempo real (um `refreshBoard` não pode jogar a pessoa de volta para a primeira etapa).

**Arrastar.** Abaixo de 1024px, tocar e mover o dedo sobre um cartão ou sobre o cabeçalho da etapa **só rola**; nenhum arrasto começa. De 1024px para cima, o arrastar de cartões e de etapas continua exatamente como hoje. Como desligar o `wire:sort` no celular fica com quem constrói; o que não pode é duplicar o quadro em dois markups.

**Cartão.** Tocar no cartão abre a conversa no Chat (como hoje). Cada cartão ganha um botão ⋮ que **não** navega: abre "Mover {nome do contato} para…", uma lista com todas as etapas ativas menos a atual, cada uma com sua cor, e "Cancelar". No celular a lista sobe de baixo (folha inferior); no computador pode ser um menu suspenso. Escolher uma etapa chama um método novo da página que usa `MoveConversation` com posição 0, mostra a notificação "{nome} movida para {etapa}" (a mesma de hoje) e mantém a pessoa na etapa em que estava.

O `<a>` que hoje envolve o cartão inteiro precisa ser reorganizado para o ⋮ não ficar dentro do link.

Quem pode mover: as mesmas pessoas que hoje podem arrastar (não há regra nova de permissão).

## Chat no celular

Mesma página `App\Filament\Pages\Chat`, mesmos componentes `ConversationList` e `ConversationThread`.

**Lista ↔ conversa.** Abaixo de 1024px aparece um painel por vez: sem conversa selecionada, a lista em tela cheia; com conversa selecionada, a conversa em tela cheia. De 1024px para cima, os dois lado a lado, como hoje. A lista continua montada enquanto a conversa está aberta (só escondida), para a aba, a busca e a posição da rolagem estarem como a pessoa deixou ao voltar.

**Voltar.** A conversa ganha um botão ← (só no celular) que limpa a conversa selecionada e mostra a lista. O botão "voltar" do navegador/Android faz o mesmo: selecionar uma conversa passa a criar uma entrada no histórico do navegador (`#[Url(history: true)]` no `conversationId`). Links diretos (`/admin/chat?conversa=123`, vindos do quadro) abrem direto na conversa, e o ← leva à lista.

**Cabeçalho da conversa no celular.**
- Linha única: ←, inicial, nome do contato e, embaixo, "etapa · atendente"; à direita, as ações.
- Tocar no nome expande um bloco com o que hoje está nas outras linhas: telefone, linha de fechamento, contexto do LaraTransfer (inteiro, com quebra de linha, não cortado) e o selo da etapa.
- No computador o cabeçalho continua como hoje, só com a ação nova.

**Ações.** Todas as que existem hoje continuam, com as mesmas regras de visibilidade: Iniciar atendimento (assumir da IA), Aceitar, Retornar, Transferir, Fechar, Reabrir. Mais a nova:

- **Mover de etapa** (`moveStageAction` no `ConversationThread`): visível quando a conversa está aberta. Modal com a lista de etapas ativas menos a atual; confirma, chama `MoveConversation` com posição 0 e notifica "Conversa movida para {etapa}". Sem regra de permissão nova, igual ao quadro.

No celular, o cabeçalho mostra no máximo **um botão com texto**, que é a ação principal do momento, e um ⋮ com as demais ações visíveis:

| situação da conversa | botão principal | no ⋮ |
|---|---|---|
| aberta, com a IA | Iniciar atendimento | Mover de etapa |
| pendente | Aceitar | Mover de etapa |
| ativa com atendente | Fechar | Transferir, Retornar, Mover de etapa |
| fechada | Reabrir | — |

No computador as ações continuam todas visíveis em linha, com "Mover de etapa" acrescentada.

Os modais de Transferir, Fechar (motivo, resumo com a sugestão da IA) e Mover de etapa precisam funcionar bem no celular: caber na tela, rolar por dentro, botões alcançáveis com o teclado aberto.

**Histórico do contato.** No celular a faixa "Histórico com este contato (N conversas anteriores)" fica recolhida e ocupa uma linha. Ao abrir, o histórico toma a área inteira das mensagens (não os 45% de hoje), com a própria faixa servindo de botão para fechar. A faixa "Conversa atual · aberta em…" continua. No computador, como hoje.

**Mensagens.** Balões com até ~85% da largura no celular (75% no computador, como hoje). Imagem, player de áudio, documento e transcrição nunca passam da largura do balão; nome de arquivo e link longos quebram linha. O player de áudio tem controles tocáveis (44px).

**Campo de mensagem.**
- Uma linha no começo, cresce com o texto até cerca de 5 linhas e depois rola por dentro.
- Fonte de 16px no celular.
- Botão de enviar só com o ícone no celular (com `aria-label`), 44px.
- Enter no celular quebra linha (decisão 14). A distinção é por tipo de ponteiro (`pointer: coarse`), não por largura.
- Fica sempre visível acima do teclado; ao focar, a conversa continua no fim.
- Os avisos "Esta conversa é de {colega}…", "Conversa fechada" e "Esta conversa está com a IA" continuam, ajustados para caber.

**Lista de conversas.** Já cabe; ajustar altura dos alvos (abas, filtro "Fechadas pela Bela", busca com fonte de 16px).

## Simulador da Bela

`SimulationThread` recebe o mesmo tratamento da conversa: altura pela área visível (descontando a barra de baixo, que aqui não some), campo de mensagem igual ao do Chat (16px, cresce, Enter quebra linha no celular), balões e ações cabendo em 360px. `StartSimulationForm` precisa caber e ser preenchível no celular. Reaproveitar o que for criado para o Chat (componente Blade ou trecho de Alpine comum) em vez de copiar.

## Demais telas do painel

Passar por cada uma em 360px e corrigir o que quebrar. O Filament já é responsivo; o trabalho aqui é revisão e ajuste, não redesenho.

- **Contatos:** os cartões de contadores empilham (1 ou 2 por linha); a tabela mostra no celular só o essencial (nome, telefone, UF) e esconde as colunas secundárias abaixo de `md`/`lg`, que continuam disponíveis no computador; filtros e busca usáveis; formulário de edição em uma coluna.
- **Conversas, Simulações (lista e visualização), Etapas, Motivos de fechamento, Usuários, Papéis:** mesma revisão; colunas secundárias escondidas no celular quando a tabela não couber.
- **Perfil** (com as preferências de aviso) e **login / redefinição de senha.**
- **Avisos em tempo real** (`realtime-alerts`) e notificações do Filament: não podem cobrir o campo de mensagem nem a barra de baixo.
- **Sino das fechadas pela Bela:** alcançável e tocável na barra de cima.

Quais colunas esconder em cada tabela fica com quem constrói, pelo critério "o que identifica a linha fica; o resto some no celular".

## Regras de negócio e dados

- **Nenhuma migration.** Nenhuma mudança de modelo.
- **Nenhuma Action nova.** Mover pelo ⋮ e pela conversa usa `MoveConversation` como está (ela já ignora conversa fechada).
- Tempo real: mover continua avisando as telas pelo observer de `Conversation`, como hoje. Nenhum aviso novo à equipe.
- Nenhum model em propriedade pública de Livewire; os métodos novos recebem ids e consultam com `findOrFail`.

## Testes

Pest, Feature, com factories e os helpers de login.

- **Atendimento:** o método novo de mover por menu troca a etapa, põe na posição 0, resequencia a origem, notifica e recusa etapa inativa ou inexistente; a página renderiza um botão por etapa ativa com a contagem; etapa com conversa que precisa de atenção sai marcada e as outras não; cada cartão renderiza o controle de mover com as etapas menos a atual.
- **ConversationThread:** `moveStage` visível só com conversa aberta; move, notifica e grava o que a Action grava; não lista a etapa atual; as ações existentes continuam com a mesma visibilidade (os testes atuais continuam verdes sem serem afrouxados).
- **Chat (página):** selecionar define a conversa; voltar limpa; a view marca qual painel está ativo no celular para cada estado (com e sem conversa).
- **MobileNav:** renderiza para usuário autenticado os quatro itens; o selo mostra a contagem de pendentes e não conta conversas de simulação; atualiza ao receber o evento.
- **Simulador:** os testes atuais continuam verdes.

O que é visual (encaixe das colunas, arrasto desligado, teclado, zoom, alvos de toque) não se prova em teste de Feature. Se quem constrói tiver um navegador automatizado à mão, confere em 360×740 e 390×844; de qualquer forma, a prova final é o roteiro abaixo, feito pelo dono num celular de verdade.

## Roteiro de conferência no celular (dono)

1. Entrar pelo celular. A barra de baixo aparece com Atendimento, Chat, Contatos e Mais.
2. Atendimento: rolar para cima e para baixo numa etapa cheia sem arrastar cartão; deslizar para o lado por todas as etapas; tocar em cada botão de etapa; conferir contagens e o ponto de alerta.
3. ⋮ de um cartão → mover para outra etapa → a notificação aparece e o cartão está no topo da etapa de destino.
4. Tocar num cartão → abre a conversa em tela cheia → ← volta para a lista do Chat; o "voltar" do aparelho também.
5. Chat: trocar de aba, buscar, abrir uma conversa, voltar e encontrar a lista como estava.
6. Na conversa: ler, ouvir um áudio, abrir uma imagem e um documento, abrir e fechar o histórico, expandir o cabeçalho.
7. Digitar uma mensagem longa (o campo cresce, sem zoom, o teclado não cobre), enviar.
8. Iniciar atendimento / Aceitar, Transferir, Retornar, Mover de etapa, Fechar com motivo e resumo, Reabrir.
9. Mais → Contatos, Conversas, Simulador, perfil: nada com rolagem lateral da página.
10. No computador: tudo como antes, mais o ⋮ no cartão, "Mover de etapa" na conversa e o "voltar" do navegador percorrendo as conversas abertas; arrastar cartão e etapa continua funcionando.

## Critérios de conclusão

- Os três problemas do "Objetivo" resolvidos no roteiro acima.
- Toda ação de atendimento do computador alcançável no celular.
- Nenhuma tela do painel com rolagem lateral da página em 360px.
- Computador sem mudança além das três listadas.
- Os três portões verdes (`sail test --compact`, PHPStan nível 7 sem ignores, Pint) e `npm run build` feito.
- Revisão fresca do código por subagente antes de declarar pronto.
- Parar no último commit local da `feature/mobile` e perguntar ao dono sobre merge e push.

## Deixado para quem constrói

- Como desligar o arrasto abaixo de 1024px sem duplicar o quadro.
- Como a faixa de etapas acompanha a etapa visível e a preserva entre atualizações.
- Folha inferior, menu suspenso e grupo de ações: componentes do Filament ou Alpine próprio.
- Como a barra de baixo fica sabendo que há conversa aberta.
- Como o campo de mensagem cresce e como o código comum é compartilhado entre Chat e Simulador.
- Quais colunas somem no celular em cada tabela.
- Ícones, espaçamentos e textos auxiliares, seguindo o visual atual do painel.
