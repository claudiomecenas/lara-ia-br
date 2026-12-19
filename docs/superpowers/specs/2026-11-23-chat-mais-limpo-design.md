# Chat mais limpo — design

> **Estado:** desenho aprovado pelo dono em 2026-11-23, sobre a prancha interativa abaixo. Plano em `docs/superpowers/plans/2026-11-23-chat-mais-limpo.md`. Implementada na `feature/chat-mais-limpo`, mergeada na `dev` e na `main` e enviada em 2026-11-23 (main fc184e3). Falta o deploy do dono: `git pull` e `npm run build`, sem migration. Medido no navegador: as mensagens passaram de ~52% para 79% da altura do painel em 1440×900 (76% em 1280×800, 77% no celular). A revisão fresca achou três problemas, corrigidos antes do merge: a segunda linha do cabeçalho passava por baixo dos botões em coluna estreita com o selo do número (agora corta, e o telefone do número some primeiro abaixo de `xl`), os botões da barra de resposta ficavam menores que 44 px no celular (`lara-touch-actions`) e a pílula "Ver N conversas anteriores" fechava o painel já aberto (agora só abre). Ver "Pendências" no fim.

Proposta visual aprovada pelo dono em 2026-11-23 ("Gostei muito. Pode avançar."): prancha interativa no claude.ai, "Chat mais limpo" (https://claude.ai/artifact/MtC8GVP7FYpGk2KCdFBzMM), com os estados fora da janela, janela aberta, escrevendo nota, com a Bela e histórico aberto.

## Objetivo

Na conversa aberta do Chat, as mensagens ficam com pouco espaço. Na captura do dono (2026-11-23, tela de computador, ~830 px de painel), elas ocupam ~430 px, cerca de 52%. O resto vai para faixas empilhadas:

| faixa | altura |
|---|---|
| cabeçalho + faixa do número ("Principal · … · Trocar número · Fora da janela de 24 h") | ~92 px |
| "Histórico com este contato" + divisória "Conversa atual · aberta em …" | ~80 px |
| "Esta conversa é de Felipe. Ao responder, ela passa para você." | ~37 px |
| "Fora da janela de 24 horas…" + "Enviar mensagem de retomada" | ~60 px |
| rótulo "Nota interna: só a equipe vê" + campo amarelo de 64 px | ~110 px |

Quem procura um detalhe na conversa precisa rolar demais. O dono pediu "uma janela em geral bem mais clean e moderna, mantendo as funcionalidades existentes mas com usabilidade de ponta".

**Meta:** na mesma tela, as mensagens passam a ocupar **pelo menos ~75%** da altura do painel nos estados comuns. Na prancha, ~81%: cabeçalho de 60 px e barra de resposta de ~96 px.

## Fora de escopo

- Busca dentro da conversa. Seria útil para "buscar detalhes", mas é função nova; fica para outra fase.
- Mudar o que qualquer botão faz. Todas as Actions, modais, policies e regras do servidor ficam iguais; só a tela muda.
- A lista de conversas (`ConversationList`), o quadro (`Atendimento`), o Legado e o Simulador. O Simulador usa o mesmo `x-chat.composer` e recebe o novo campo sem mudança de comportamento (ver "Campo de mensagem").
- Indicador de digitando, presença, reações e responder citando uma mensagem.
- Mudanças no conteúdo das mensagens (texto, mídia, áudio, estado de entrega).

## Decisões já tomadas

- Opção **B, reorganizar** (escolhida pelo dono). A opção A, só compactar cada faixa no lugar, ficaria em ~65%.
- Os cinco pontos da prancha, aprovados como estão:
  1. número e janela viram selos no cabeçalho;
  2. o histórico sai do topo e abre num painel lateral;
  3. os avisos de baixo viram uma linha só, dentro da barra de resposta;
  4. "Responder" e "Nota interna" viram abas, e a nota fica em amarelo claro;
  5. balões agrupados, com o nome uma vez por sequência e hora e ✓ no canto.
- Nenhuma função some: trocar número, responder por outro número, retomada, nota, orientação para a Bela, "Fazer a Bela responder", "Iniciar atendimento", histórico completo com "Ver conversa completa"/"Carregar mais", anexos, áudio, emoji, mensagens rápidas, arrastar arquivo, colar imagem, tentar de novo a entrega.

## Abordagens consideradas

| | o que é | a favor | contra |
|---|---|---|---|
| A. Compactar | mesmas faixas, mesmo lugar; cada uma vira uma linha fina | pouca mudança, risco baixo | chega a ~65%; continua com quatro faixas empilhadas |
| **B. Reorganizar (escolhida)** | cabeçalho único com selos; histórico em painel lateral; avisos dentro da barra de resposta; abas Responder/Nota; balões agrupados | ~81%; visual moderno; o histórico fica ao lado da conversa atual, sem empurrá-la | mexe em mais marcação e nos testes de tela |
| C. Painel de detalhes à direita, fixo | número, janela, histórico e contexto do contato numa coluna sempre aberta | tudo à vista | rouba largura das mensagens o tempo todo; em telas de 1024–1366 px, com a lista à esquerda, fica apertado |

## Como fica

### 1. Cabeçalho (computador) — uma faixa de ~60 px

Esquerda: avatar (36 px), nome, selo da etapa (`stageBadgeColor()`/`stageLabel()`, como hoje). Na linha de baixo, separados por "·":

- telefone do contato;
- atendente (`assignee?->name ?? 'Sem atendente'`);
- **selo do número**, quando a faixa do número aparece hoje (`isWritable()`, `whatsappState !== 'off'`, `sendingNumber()` existe): "Principal (11) 9…". Se `switchNumberAction` ou `sendTemplateByOtherNumberAction` estiver visível, o selo é um botão que abre um menu com essas duas ações ("Trocar número", "Responder por outro número"), com os mesmos modais de hoje. Sem nenhuma das duas, é só texto;
- **selo da janela**: verde "Janela até dd/mm HH:mm" (`window_open`; texto encurtado de propósito, hoje é "Janela aberta até…") ou vermelho "Fora da janela de 24 h" (`window_closed`), sempre com texto, nunca só cor;
- conversa fechada: a `closureLine` toma o lugar dos dois selos, com a mesma cor de hoje quando foi a Bela que fechou;
- `contactContextLine`, quando existe: selo cinza no fim da linha, cortado com `title` mostrando o texto todo.

A linha de baixo **nunca quebra**: o que não cabe é cortado, nesta ordem: contexto do contato, depois o telefone do número no selo (fica só o rótulo "Principal").

Direita: **botão do histórico** (ícone de relógio com seta e contador `previousCount`; só aparece com `previousCount > 0`; `aria-label` "Histórico com este contato (N conversas anteriores)"; destacado quando aberto), uma divisória fina e as `HEADER_ACTIONS` como hoje (mover de etapa continua só com ícone).

A faixa do número (`data-whatsapp-bar`) deixa de existir, **no computador e no celular** (hoje ela aparece nos dois; no celular o conteúdo vai para os detalhes, item 5).

### 2. Área das mensagens

- Ocupa toda a altura entre o cabeçalho e a barra de resposta.
- O botão de abrir/fechar o histórico que hoje fica no topo da área (`contact-history`, "Histórico com este contato (N …)") **sai**: abrir é pelo botão do cabeçalho ou pela pílula "Ver N conversas anteriores"; fechar, pelo botão do painel ou de novo pelo do cabeçalho. O texto "Histórico com este contato" fica só no título do painel e no `aria-label` do botão do cabeçalho.
- **Início da conversa:** quando não há mensagens mais antigas para carregar (`hasOlderMessages` falso), a primeira coisa da rolagem é o botão-pílula "Ver N conversas anteriores" (se `previousCount > 0`, abre o painel do histórico) e a pílula "Conversa atual · aberta em dd/mm/aaaa às HH:mm" (se `previousCount > 0`, como a divisória de hoje). As duas rolam com as mensagens. A divisória fixa de hoje sai.
- Separador de data: continua, como pílula.
- **Balões agrupados.** Uma sequência é formada por mensagens seguidas do mesmo lado (cliente ou equipe/Bela), com o mesmo autor (`sender_name` e tipo; Bela e pessoa da equipe nunca se juntam), no mesmo dia, sem evento nem nota no meio e com até 10 minutos entre uma e outra *(minha decisão: 10 min, como os apps de mensagem costumam fazer)*. O nome do autor (lado da equipe) aparece só na primeira; o espaço entre balões da mesma sequência é ~2 px e entre sequências ~8 px; os cantos internos da sequência ficam menos arredondados. A regra fica em código PHP testável (ver "Lógica").
- Hora e estado de entrega (✓) vão para o canto de baixo à direita do balão, na mesma linha da última linha do texto quando couber (estilo WhatsApp), não numa linha própria.
- Selo "IA" da Bela, mídia, áudio e o aviso de falha de entrega com "Tentar de novo" continuam como hoje.
- **Notas** ficam compactas: cartão centralizado, até ~75% da largura, ícone de lápis, "Nota interna · Nome" (ou "Nota da transferência · Nome") na mesma linha do texto, hora pequena no fim. As três aparências de `noteLook()` continuam e passam a ter **tons claros**: amarelo claro para a equipe, azul claro para a transferência e âmbar claro para a Bela.
- Eventos: texto pequeno centralizado, sem fundo pesado.
- As mensagens arquivadas (histórico e Legado, `archived`) **não mudam**.

### 3. Histórico com este contato

- **Computador:** com `historyOpen`, um painel de ~22rem abre à **direita da área das mensagens**, entre o cabeçalho e a barra de resposta. De `xl` (1280 px) para cima ele fica **ao lado** e a conversa atual continua visível e rolável. Entre `lg` e `xl`, onde a coluna da conversa é estreita, o painel **cobre** a parte direita das mensagens (por cima, com sombra), sem espremê-las *(minha decisão: evita sobrar 250 px para as mensagens)*. O painel tem título "Histórico com este contato", botão fechar (`toggleHistory`) e, rolando, os mesmos cartões de hoje (`x-chat.history-card`, `contact-history`): resumo, "Ver conversa completa", "Carregar mensagens anteriores", "Carregar mais".
- **Celular:** como hoje, o histórico toma a área das mensagens. A diferença é que ele abre pelo botão no cabeçalho do celular (ver item 5) ou pela pílula na rolagem, em vez da faixa amarela fixa.
- É a mesma marcação nos dois tamanhos, só com classes `lg:` (regra do projeto).

### 4. Barra de resposta (o "dock")

A barra tem uma **linha de contexto** de ~28 px e, abaixo, o **campo**.

A linha de contexto mostra, à esquerda, as abas do campo (item "Campo de mensagem") e, à direita, os avisos, todos na mesma linha. Os textos do lado direito:

| situação | texto | ação |
|---|---|---|
| conversa de outra pessoa (`colleagueName()`) e janela aberta | "Conversa de Felipe · ao responder, passa para você" (ícone de pessoa) | — |
| conversa de outra pessoa e fora da janela | "Conversa de Felipe" | — |
| fora da janela (`window_closed`) | "Só mensagem de retomada aprovada" (vermelho) | botão primário pequeno "Enviar retomada" (`sendTemplateAction` com o rótulo do **botão** encurtado; título e textos do modal ficam como hoje) ou, sem modelos, "Nenhum modelo de mensagem cadastrado." |
| sem número (`no_number`) | "Cadastre um número do WhatsApp para responder." (vermelho) | — |
| com a Bela | "Com a Bela" e, se `hasAiReplyFailure()`, o selo vermelho "Sem resposta desde HHhMM" (mesma data de hoje; o texto longo "A Bela não respondeu desde …" vai no `title`) | "Fazer a Bela responder" (`requestAiReplyAction`, quando visível) e "Iniciar atendimento" (`takeOverAction`, quando visível) |
| fechada | "Conversa fechada", centralizado; sem campo | — |

A linha de contexto pode quebrar em duas linhas (computador e celular) quando não cabe, por exemplo com a Bela, selo de falha e dois botões numa coluna estreita; os botões nunca somem nem são cortados. A meta dos 75% é medida em 1440 px, onde cabe em uma.

O campo continua aparecendo nos mesmos casos de hoje: completo com a janela aberta ou o WhatsApp desligado; só de nota fora da janela ou com a Bela, quando `canNote`. Sem `canNote`, a barra mostra só a linha de contexto. O atributo `data-whatsapp-notice` passa para a linha de contexto, para os testes continuarem a encontrá-lo.

O `x-chat.window-notice` vira essa parte da linha de contexto ou some. A escolha é do construtor; o que importa é o texto e a ação acima.

### 5. Celular (abaixo de `lg`)

- O cabeçalho do celular continua como é (uma linha, com o menu "Mais ações"), mais um **botão do histórico** com contador ao lado das ações, quando `previousCount > 0`.
- **Comportamento novo no celular** *(minha decisão)*: hoje a faixa do número fica sempre visível; passa a estar nos detalhes que abrem ao tocar no nome (selo da janela, número, "Trocar número" e "Responder por outro número", quando visíveis). Fora da janela, a linha de contexto da barra já avisa; com a janela aberta, o horário de fechamento fica nos detalhes.
- A barra de resposta é a mesma do computador. As abas e os botões têm alvo de toque de 44 px (regra do tema), e o campo continua com 16 px de fonte. A linha de contexto pode quebrar em duas linhas no celular, mas nunca em três: os textos longos são cortados.
- Emoji continua só no computador.

## Campo de mensagem (`x-chat.composer`)

- **Abas no lugar do lápis.** Com `notes`, o botão de lápis (`data-note-toggle`) dá lugar a duas abas: "Responder" e "Nota interna". Elas ligam o mesmo `noteMode` (entangle), com `role="tab"`/`aria-selected`, e a nota continua desligando sozinha depois de enviar. Com `notesOnly`, aparece a aba "Nota interna" ativa (o `noteHint` encurtado: "Orientação para a Bela" na conversa da Bela). Um prop novo, `replyLocked` (texto do motivo ou nulo), faz aparecer antes dela a aba "Responder" **desabilitada**, com cadeado e o motivo no `title`. O Chat passa `replyLocked` só no campo só de nota fora da janela ("Fora da janela de 24 h: use Enviar retomada") e sem número ("Cadastre um número do WhatsApp para responder"); na conversa da Bela, não *(minha decisão: desabilitada em vez de escondida, para a pessoa entender por que não pode responder; com a Bela, responder é "Iniciar atendimento")*.
- A faixa amarela `data-note-hint` sai; o placeholder passa a dizer "Nota interna — só a equipe vê" (ou "Orientação para a Bela — só a equipe vê").
- **Uma caixa só.** Emoji e clipe ficam dentro da caixa, à esquerda; o texto fica no meio; raio, microfone ou enviar ficam à direita. A caixa começa com ~40 px de altura no computador (hoje são 64) e cresce com o texto até o máximo de hoje (`max-h-36`).
- Nota: fundo amarelo claro com borda amarela, e botão amarelo "Enviar nota". O amarelo forte de hoje sai.
- A linha de contexto entra no componente por um slot nomeado (por exemplo `context`), para as abas e os avisos ficarem na mesma linha. O Simulador não passa o slot.
- **Não muda:** o comportamento de Enter, colar, arrastar, a prévia de anexos, a gravação de áudio, o painel de mensagens rápidas e o de emoji (um painel por vez), `notesOnlyField`/`replyCarriedOver`, os `wire:key` `composer-full`/`composer-notes-only` e a regra de **nunca usar aspas duplas dentro do `x-data`**.
- O Simulador ganha o mesmo visual (abas no lugar do lápis), com o mesmo comportamento. O `SimulationThreadTest` é ajustado.

## Lógica

- **Agrupamento:** um método puro e testável que recebe a coleção de mensagens já carregada e devolve, por mensagem, se ela começa e se termina uma sequência. Pode ser um `#[Computed]` no `ConversationThread` ou uma classe em `app/Support/` *(escolha do construtor; prefiro `App\Support\MessageGroups`, que dá para testar sem Livewire)*. O critério está no item 2. O limite de 10 min fica numa constante.
- Nenhuma Action, policy, migration ou rota nova. `historyOpen`, `toggleHistory` e os métodos do histórico continuam com o mesmo nome.
- Datas mostradas continuam passando por `LocalTime`.

## Visual

- Mesmo tema do painel (Inter, cores do Filament, `primary`). Todas as cores novas têm a variante `dark:`.
- Nada de faixa colorida de largura total, exceto a área das mensagens. Os avisos são texto mais selo.
- `npm run build` depois de mudar as views (regra do projeto).

## Testes

Ajustar os testes de tela que dependem da marcação antiga e cobrir o novo:

- `ConversationThreadTest`: o aviso de colega passa a ser "Conversa de Felipe · ao responder, passa para você" (janela aberta) e "Conversa de Felipe" (fora). "Esta conversa está com a IA" passa a ser "Com a Bela", mais os botões.
- `WhatsappSendingTest`: selo da janela no cabeçalho ("Janela até …" / "Fora da janela de 24 h"); `data-whatsapp-notice` na linha de contexto com "Enviar retomada"; menu do número com "Trocar número" e "Responder por outro número" quando visíveis e selo só texto quando nenhum está; `no_number`.
- `ContactHistoryTest`: botão do histórico no cabeçalho só com `previousCount > 0`, com o contador; a pílula "Ver N conversas anteriores" e "Conversa atual · aberta em …" no início da rolagem; o painel aberto com os cartões; o `data-archived-message` como hoje.
- `ConversationNotesTest` e `SimulationThreadTest`: abas no lugar de `data-note-toggle` (atributos `data-note-tab="reply"`/`"note"`); a aba "Responder" desabilitada fora da janela; o campo só de nota com "Orientação para a Bela" na conversa da Bela; as três aparências de nota (`data-note`).
- `ConversationThreadMobileHeaderTest`: botão do histórico no cabeçalho do celular; número e janela nos detalhes; o teste que procura "Esta conversa está com a IA" depois dos cabeçalhos (linha ~68) passa a procurar "Com a Bela".
- `WhatsappSendingTest`: "Janela aberta até" vira "Janela até"; a ausência do botão de retomada com a Bela passa a olhar "Enviar retomada".
- **Novo** (`MessageGroupsTest` ou equivalente): sequência do mesmo autor; quebra por autor diferente, por lado, por Bela × equipe, por evento ou nota no meio, por dia e por mais de 10 min.
- `QuickMessagesViewTest` e `EmojiPickerViewTest` continuam verdes (aspas no `x-data`).
- Conferência no navegador (headless, ver memória `reference-headless-browser-check`), sem clicar em ação de conversa: medir a altura da área das mensagens nos estados fora da janela, janela aberta e com a Bela, em 1440×900 e 1280×800, com a lista aberta; e no celular, 390×844.

## Critérios de conclusão

- Na tela de 1440×900 com a lista aberta, a área das mensagens ocupa ≥ 75% da altura do painel do Chat nos estados janela aberta, fora da janela com nota e com a Bela.
- Todas as funções listadas em "Decisões já tomadas" funcionam como antes; nenhum teste de Action ou de comportamento muda.
- Celular sem rolagem horizontal, alvos de 44 px, histórico em tela cheia.
- Os três portões verdes (Pest, PHPStan nível 7, Pint) e `npm run build`.
- Revisão fresca do código antes de declarar pronto.

## Deixado ao construtor

- Componentes Blade novos ou edição dos atuais (por exemplo, um parcial `thread-dock` e um `thread-header-desktop`).
- O menu do selo do número: `x-filament-actions::group` ou dropdown do Filament com as duas ações. Tanto faz, desde que os modais sejam os de hoje.
- Os tons exatos das notas claras e dos selos, dentro da paleta do Filament e passando contraste 4.5:1.

## Pendências (2026-11-23)

**Do dono, depois do deploy** (não dá para ver no ambiente local, que não tem token do WhatsApp):

- uma conversa fora da janela: aba "Responder" bloqueada com cadeado, "Só mensagem de retomada aprovada" e o botão "Enviar retomada" na linha das abas;
- o cabeçalho com os selos do número e da janela num notebook (1280 px ou menos) com a lista aberta, e o menu do selo do número ("Trocar número", "Responder por outro número").

**Técnicas, menores, deixadas pela revisão:**

- `ConversationThread`: o docblock de `closureLine()` ficou em cima de `aiReplyFailedSince()`; `forgetComputed()` não limpa `messageGroups` nem `aiReplyFailedSince` (hoje só a view os lê).
- No celular, quem rolou as mensagens para cima volta ao topo depois de fechar o histórico; de `xl` para cima, abrir o painel estreita as mensagens sem voltar a fixar no fim.
- Na conversa da Bela com a falha e os dois botões, a linha de avisos pode ocupar três linhas num celular de 390 px (a spec pede no máximo duas).
- `MessageGroups` usa `diffInMinutes` com sinal: mensagens com `created_at` fora da ordem do `id` (importação) se juntariam.
- Contraste dos tons claros (notas, selos) não foi medido um a um; são pares padrão da paleta do Filament.

