# Notas internas, pessoas nas etapas e o quadro por time — Design

Data: 2026-11-16
Stack: a do projeto. Base: `dev` com o Chat sem título (838793d).

> **Estado:** aprovada pelo dono em 2026-11-16. Plano em `docs/superpowers/plans/2026-11-16-notas-e-times.md`. Implementada em `feature/notas-e-times`, mergeada na `dev` e na `main` (7637a87) e em produção desde 2026-11-16 (deploy do dono). Branch apagada. Pendências do dono e técnicas em `docs/notas-e-times.md`, seções 5 e 6.

## Objetivo

Quatro mudanças que se apoiam umas nas outras:

1. **Pessoas ligadas a etapas.** Cada etapa de atendimento humano passa a ter as pessoas que cuidam dela. A ligação serve só para duas coisas: a lista de Pendentes de cada um e a transferência. Não limita nada: todos continuam vendo todas as etapas e podem responder qualquer conversa.
2. **Transferir por etapa, por atendente ou pelos dois**, com uma nota opcional que aparece na conversa como caixa azul.
3. **Nota interna escrita pela equipe** no campo de mensagem do Chat, que aparece na conversa como caixa amarela de sinalização, de largura inteira. Com a conversa na Bela, a nota é uma orientação que ela segue naquele atendimento.
4. **O quadro por time.** A página Atendimento ganha uma segunda visão, com uma coluna por pessoa, e na visão por etapas um filtro por pessoa.

**Por quê.** A equipe vinha do JetSales, onde havia departamentos e notas internas. Hoje a transferência só troca a pessoa, sem contexto: quem recebe precisa ler a conversa inteira ou perguntar por fora. Não há como deixar um recado para o colega nem orientar a Bela no meio de um atendimento. E o gestor não enxerga a carga de cada pessoa sem abrir etapa por etapa.

## Fora de escopo

- Limitar o que cada pessoa vê ou responde pela etapa (permissão por etapa).
- A nota da equipe fazer a Bela falar na hora. Ela usa a orientação na próxima vez que o cliente escrever.
- Nota com anexo, áudio ou imagem; editar ou apagar nota.
- Avisar com som ou notificação quem recebeu uma transferência, e mencionar colegas na nota.
- Devolver uma conversa para a etapa da Bela pela transferência.
- Arrastar na visão por time para mudar de etapa, e ordem manual nessa visão.
- Ligar pessoas à etapa da Bela.
- Distribuição automática de pendentes entre as pessoas da etapa.

## Decisões

### Do dono (2026-11-14 a 2026-11-16)

1. **"Departamento" é a etapa do quadro.** Não há cadastro novo de departamentos.
2. **Usuários são ligados a etapas.** A ligação serve apenas para a lista de Pendentes e para a transferência. Todos veem todas as etapas e respondem sem precisar mover a conversa.
3. **Pendentes mostra, para quem tem etapa, só as conversas pendentes das etapas dela.** O resto ela vê pelo quadro. Não há filtro "todas" na aba.
4. **Transferir por etapa, por atendente ou pelos dois.**
5. **Ao transferir, uma nota opcional**, que aparece na conversa em **azul**.
6. **A equipe escreve notas internas pelo campo de mensagem.** A pessoa muda o campo para o modo nota por um **ícone acima do ícone de anexar**; o campo fica amarelo para sinalizar a mudança.
7. **A nota aparece no corpo da conversa como caixa de texto que toma a largura toda do chat, em amarelo de sinalização** (amarelo forte, não o âmbar claro de hoje).
8. **Nota pode ser escrita em qualquer situação da conversa aberta**: com a Bela, em Pendentes, com outro atendente, fora da janela de 24 horas.
9. **A nota não conta como resposta ao cliente**: não muda a espera por resposta, não muda o trecho do cartão, não dispara som nem notificação.
10. **A equipe orienta a Bela por nota.** A Bela trata a nota da equipe como orientação para ela, segue sem citar que foi orientada, e a orientação vale só para aquele atendimento.
11. **O quadro lista os cartões por etapas e por time**, as duas visões.
12. **Na visão por etapas há um filtro por pessoa.**
13. **Na visão por time, arrastar o cartão transfere o atendente.** Arrastar para "Sem responsável" devolve para Pendentes; a etapa não muda pelo arrasto; o arrasto não pede nota.
14. **Conversas com a Bela ficam numa coluna própria na visão por time, só para olhar.** Não se arrasta de lá nem para lá.
15. **A visão por time tem as mesmas opções de ordenação das etapas, menos a Manual**: "Espera por resposta" e "Mais recentes".
16. **No celular nada se arrasta**: a visão por time mostra uma pessoa por tela e a transferência é pelo ⋮ do cartão.

### Minhas (o dono pode mudar)

17. **Quem não está ligado a nenhuma etapa vê todos os pendentes**, como hoje. Serve para gerente e administrador, e garante que nada muda no dia do deploy, antes de alguém cadastrar as ligações.
18. **O contador de Pendentes e os avisos seguem a mesma regra da lista.** O número na aba, na barra do celular e no título do navegador, e o som e a notificação de mensagem em conversa pendente, valem só para as etapas da pessoa. O aviso da transferência da Bela ("a Bela transferiu…") também: toca para quem é da etapa de destino e para quem não tem etapa. Conversa que já é da pessoa avisa sempre, em qualquer etapa. **Quem escolheu no perfil "Todas as novas mensagens" continua ouvindo e contando tudo**, de qualquer etapa: foi um pedido explícito dela, e a regra das etapas só recorta a parte "pendentes" de quem está em "Só os meus atendimentos" (o padrão). A lista e o número da aba Pendentes seguem as etapas nos dois casos.
19. **Pendente em etapa sem ninguém ligado aparece para todos.** Sem isso, uma etapa esquecida no cadastro esconderia clientes esperando.
20. **A ligação é editada pelos dois lados**: campo "Pessoas" no formulário da etapa e campo "Etapas" no formulário do usuário, com as permissões que cada formulário já exige. A etapa da Bela não oferece o campo.
21. **Regras da janela "Transferir":**
    - dois campos, "Etapa" e "Atendente", os dois opcionais, mas pelo menos um preenchido;
    - "Etapa" lista as etapas ativas de atendimento humano, menos a atual;
    - com etapa escolhida, "Atendente" lista só as pessoas daquela etapa; se a etapa não tem ninguém ligado, lista todos. Sem etapa escolhida, lista todos menos o responsável atual;
    - **só etapa:** a conversa muda de etapa e fica sem responsável, em Pendentes da etapa nova;
    - **só atendente:** troca a pessoa, fica na etapa;
    - **os dois:** muda de etapa e já chega com a pessoa;
    - a conversa que muda de etapa entra no topo da ordem manual (posição 0), como pelo ⋮.
22. **"Transferir" passa a aparecer também na conversa pendente** (hoje só aparece quando há responsável), porque mandar um pendente para outra etapa é o caso mais comum. Conversa com a Bela continua sem transferir: primeiro alguém a assume.
23. **Quem transfere para outra etapa sem escolher pessoa não precisa ser o responsável.** Qualquer pessoa da equipe transfere, como hoje.
24. **A conversa transferida entra esperando resposta** se já não estava, desde a hora da transferência, como acontece com o lead transferido pela Bela. Assim ela sobe para o topo de "Espera por resposta" de quem recebeu. Vale para a transferência pela janela e para o arrasto até a coluna de uma pessoa. Devolver para "Sem responsável" não marca a espera (`ReturnConversation` não muda, e o botão "Retornar" do Chat segue igual). Assumir a conversa de um colega ao responder (`RecordsTeamMessage`) continua como hoje: passa a usar a assinatura nova, e a espera é limpa pela própria resposta.
25. **O evento da conversa cita a etapa quando ela muda**: "Atendimento transferido de Aliah para Ingrid, em LOGISTICA", "Aliah transferiu a conversa para LOGISTICA" (só etapa). A nota azul vem logo depois do evento.
26. **A nota é a mensagem do tipo "Nota interna" que já existe**, sem tipo novo nem coluna nova. A nota de transferência leva a marca `meta.note = "transfer"`; a cor sai dela. Um tipo novo obrigaria a revisar todo lugar que já trata nota (resumo ao fechar, simulador, API da Bela) sem ganho.
27. **Três aparências de nota no Chat:**
    - nota da equipe: amarelo de sinalização, título "Nota interna · Nome";
    - nota de transferência: azul, título "Nota da transferência · Nome";
    - nota da Bela (resumo ao transferir ou ao fechar): fica como hoje, âmbar claro, para não se confundir com recado da equipe.
    No histórico de conversas anteriores, todas ficam apagadas como hoje, com uma faixa fina da cor na lateral.
28. **O modo nota desliga sozinho depois de enviar.** Evita mandar ao cliente o que era nota, e o contrário. No modo nota o campo mostra "Nota interna: só a equipe vê" e esconde o clipe e o microfone; anexos já escolhidos impedem de ligar o modo.
29. **Onde não havia campo de mensagem, aparece o campo só de nota.** Com a conversa na Bela, o campo fica já no modo nota, com o texto "Orientação para a Bela: só a equipe vê", acima da barra "Iniciar atendimento". Fora da janela de 24 horas hoje também não há campo (o aviso vermelho com o botão da retomada toma o lugar): ali aparece o mesmo campo só de nota, com o texto "Nota interna: só a equipe vê", logo abaixo do aviso.
30. **Conversa fechada e legado não aceitam nota.** O dono respondeu "em qualquer situação" à lista que excluía essas duas; mantenho a exclusão, porque conversa fechada é registro e o legado é só leitura. Simulação aceita nota: o campo do Simulador ganha o mesmo ícone de nota, porque a conversa simulada não aparece no Chat e é ali que o dono testa a orientação à Bela.
31. **A nota grava `user_id` e `sender_name` de quem escreveu**, tem no máximo 2.000 caracteres e não pode ser vazia.
32. **A Bela lê as notas da equipe só da conversa atual.** A API passa a dizer de quem é cada nota e tira as notas da equipe das conversas anteriores do contato. As notas de resumo da própria Bela continuam indo, como hoje.
33. **Nota escrita depois que a conversa saiu da Bela não é orientação para ela**, porque ela já não atende. Se a conversa for reaberta e voltar para a Bela, é outra conversa, e as notas antigas não vão (decisão 32).
34. **A nota de transferência e a nota comum entram no resumo sugerido ao fechar**, como as notas já entram hoje.
35. **Colunas da visão por time**, nesta ordem: "Sem responsável", depois uma coluna por pessoa em ordem alfabética, e por último a coluna da Bela (com o nome dela). Aparece coluna para quem tem conversa aberta ou está ligado a alguma etapa; quem não tem nem uma coisa nem outra não ocupa espaço.
36. **Na visão por time o cartão mostra a etapa** (nome com a cor dela), no lugar em que a visão por etapas mostra o responsável.
37. **A ordem na visão por time é uma escolha só para a visão inteira**, não por coluna: um seletor ao lado do seletor de visão, com "Espera por resposta" (padrão) e "Mais recentes". Colunas de pessoa são muitas e mudam; guardar uma ordem por coluna seria configuração demais.
38. **A visão escolhida e a ordem da visão por time ficam guardadas por pessoa** (`users.board_settings`), como a ordem das etapas. O filtro por pessoa não é guardado: volta para "Todos" a cada visita, para ninguém achar que o quadro está vazio no dia seguinte.
39. **O filtro por pessoa** tem "Todos", "Meus", "Sem responsável" e cada pessoa com conversa aberta. Só existe na visão por etapas. Com filtro ligado, o contador de cada coluna mostra o que está na tela, e o arrasto continua valendo (a ordem manual gravada é a da coluna inteira, com os cartões escondidos mantendo o lugar relativo).
40. **Arrasto na visão por time:**
    - para a coluna de uma pessoa: `TransferConversation` (evento "Atendimento transferido de X para Y" ou "Atendimento atribuído a Y");
    - para "Sem responsável": `ReturnConversation` ("Fulano devolveu a conversa para Pendentes");
    - soltar na mesma coluna não faz nada;
    - a coluna da Bela não recebe nem solta cartão.
41. **No celular, o ⋮ do cartão na visão por time oferece "Transferir para…"** com a lista de pessoas e "Sem responsável". A faixa do topo mostra as pessoas no lugar das etapas.
42. **Quando a etapa muda e o atendente continua o mesmo**, o evento é "{quem transferiu} transferiu a conversa para {ETAPA}, com {atendente}".
43. **Resposta levada para o campo só de nota por uma mudança de tela** mostra um aviso vermelho, e o primeiro envio é recusado, para que o que era resposta ao cliente não vire nota por engano.
44. **Arrasto bem-sucedido na visão por time** mostra a mesma confirmação do Chat.
45. **A visão por time conta só as conversas em etapas ativas.**
46. **A Bela lê só a orientação: a nota da equipe escrita enquanto a conversa estava com ela** (revisão final, 2026-11-16; ajusta as decisões 26, 32 e 33). Ao gravar a nota da equipe numa conversa atendida pela IA, `AddConversationNote` acrescenta `meta.for_ai = true` (`Message::isAiGuidance()`). Na API, `author` é `team` só para essa orientação e `ai` para as notas da própria Bela; as outras notas da equipe (escritas depois de assumir, em etapa humana, e toda nota de transferência) ficam fora do `history` da conversa atual e de `previous`. A orientação vai só no `history` da conversa atual, nunca em `previous`. Assim, a conversa que volta para a etapa da Bela (pelo ⋮ ou pelo arrasto) não expõe a ela recados que a equipe escreveu para si mesma. No Chat e no Simulador nada muda: toda nota da equipe continua amarela e a de transferência azul.

## Como fica

### Dados

- **Migration 1:** tabela `stage_user` (`stage_id`, `user_id`, únicos em par, apagados em cascata pelos dois lados). Sem dados iniciais: começa vazia, e por isso ninguém perde pendente no deploy (decisão 17).
- **Migration 2:** `users.board_settings` (`json`, nula): `{"view": "team", "team_sort": "recent"}`. Ausente quer dizer visão por etapas e "Espera por resposta".
- Nenhuma mudança em `messages`: a nota usa `type = note`, `kind = text`, `user_id`, `sender_name`, `body` e `meta` (`{"note": "transfer"}` na de transferência, `{"note": "team"}` na comum da equipe, nulo nas da Bela). A marca, e não o `user_id`, diz que a nota é da equipe: se o usuário for apagado, a nota não passa a parecer da Bela.

### Models

- `Stage::users()` e `User::stages()` (`belongsToMany`). `User::stageIds()` devolve a lista de ids (vazia = sem etapa).
- `Conversation::pendingFor(User)` (escopo): `pending()` e, se a pessoa tem etapas, só as conversas cuja etapa é uma das dela **ou** não tem ninguém ligado (decisão 19).
- `Message::isTransferNote()` e `Message::isTeamNote()` (nota com `meta.note` `team` ou `transfer`).
- `App\Enums\BoardView` (`stages`, `team`); `User::boardView()` e `User::teamSort()` (devolve `StageSort::Awaiting` ou `Recent`).

### Actions (`app/Actions/Atendimento/`)

- **`AddConversationNote`** — `handle(Conversation, User $author, string $body): Message`. Trava a conversa; recusa conversa fechada ou legado e corpo vazio ou longo demais (`ConversationActionNotAllowed`); grava a nota. Não chama `recordActivity`, não despacha entrega, não envia `MessageReceived`. O observer da conversa não dispara (só a mensagem é gravada), então chama `Realtime::conversationChanged()` para as telas abertas mostrarem a nota.
- **`TransferConversation`** — a assinatura passa a `handle(Conversation, User $actor, ?User $target = null, ?Stage $stage = null, ?string $note = null)`. Regras:
  - conversa precisa ser gravável (`isWritable()`);
  - sem `target` e sem `stage`: recusa ("Escolha a etapa, o atendente ou os dois");
  - `stage` igual à atual é tratado como não informado; `stage` da Bela ou inativa: recusa;
  - só `target` igual ao responsável atual: recusa, como hoje;
  - muda a etapa por `MoveConversation` (posição 0) e o responsável (o `target`, ou ninguém quando só a etapa foi escolhida);
  - marca `awaiting_reply_since` se estava nulo (decisão 24);
  - grava o evento (decisão 25) e, se houver nota, a nota com `meta.note = transfer`, do `actor`;
  - `target` fora das pessoas da etapa é aceito: a lista da janela é uma ajuda, não uma trava (decisão 2: a ligação não limita nada).
- **`SetBoardSettings`** — `handle(User, ?BoardView $view, ?StageSort $teamSort)`, nos moldes de `SetStageSort`; recusa `Manual` como ordem do time.
- **`SyncStageUsers`** não é necessária: os formulários do Filament gravam a relação. Depois de salvar, chamam `Realtime::stagesChanged()` para os contadores de quem está com o painel aberto se ajustarem.
- `ReturnConversation` e `MoveConversation` não mudam.

### Pendentes e avisos

- `PendingCounter::count()` passa a `count(User)` e usa `pendingFor`. Os três lugares que o chamam (aba do Chat, `MobileNav`, e onde mais houver) passam a pessoa.
- `ConversationList`: a aba Pendentes usa `pendingFor`. As outras abas não mudam.
- `AttentionCounter`: a parte "sem responsável" passa a respeitar as etapas da pessoa, do mesmo jeito.
- `MessageReceived` e `ConversationHandedOff` ganham `stage_id` e `stage_has_people` no que enviam. O navegador recebe as etapas da pessoa pelo `RealtimeAlerts` e decide: conversa pendente (ou recém-transferida pela Bela) avisa se a pessoa não tem etapa, se a etapa é dela, ou se a etapa não tem ninguém. O canal continua um só (`atendimento`).

### Chat

- **Campo de mensagem (`x-chat.composer`)**: propriedade nova `notes` (o Chat e o Simulador passam). Um ícone de nota acima do clipe liga e desliga `noteMode` (estado do Alpine, espelhado em `$wire.noteMode`). Ligado: fundo e contorno amarelos de sinalização no campo, faixa "Nota interna: só a equipe vê", clipe e microfone escondidos, botão de enviar amarelo. Alvo de toque de 44px e campo com 16px no celular, como manda o tema. Com a propriedade `notesOnly`, o campo nasce no modo nota e sem o ícone para desligar (conversa com a Bela).
- **`ConversationThread`**: `send()` chama `AddConversationNote` quando `noteMode` está ligado, e desliga o modo depois. `canNote()` (conversa aberta, não legado) decide se o ícone aparece; a view mostra o campo `notesOnly` quando a conversa não é gravável mas aceita nota.
- **`message.blade.php`**: o caso `Note` escolhe entre as três aparências (decisão 27). A caixa já ocupa a largura toda.
- **Transferir**: `transferAction` com os dois selects e o campo "Nota (opcional)", visível em toda conversa gravável (decisão 22). O select "Atendente" refaz as opções quando a etapa muda. Em `HEADER_ACTIONS` e na ação principal do celular nada muda de lugar.

### Bela

- **API** (`ConversationStateResource`, `MessageResource`): cada mensagem do `history` ganha `author` nas notas: `team` para a orientação (`isAiGuidance()`, nota da equipe escrita enquanto a conversa estava com a Bela) ou `ai` para a nota da própria Bela. As outras notas da equipe não vão, nem na conversa atual nem nas anteriores; a orientação vai só na conversa atual, nunca em `previous[0].messages` (decisão 46).
- **Workflow** (`docs/bela/workflow.json`, nó que monta o histórico): nota com `author = team` vira a linha `Orientação da equipe: texto`; a da Bela continua `Nota interna`.
- **Prompt** (`docs/bela/prompt.md`): em "history", o autor novo `Orientação da equipe` e a regra: é uma instrução de alguém da equipe para você neste atendimento; siga-a a partir da próxima resposta; nunca a cite, nunca diga que foi orientada nem que há uma equipe acompanhando; a mais recente vale sobre as anteriores; ela não muda o que você não pode fazer (preço, orçamento, confirmar reserva) nem as regras de desrespeito.
- Publicar no n8n é pelo `bela:publish-workflow`, só o workflow `Lara-Atende-Bela`, depois do deploy do código (o campo `author` precisa existir antes; sem ele o workflow trata toda nota como hoje).
- **Simulador** (`SimulationThread`): o campo recebe `notes` e envia a nota por `AddConversationNote`; a conversa simulada mostra as notas da equipe (hoje esconde toda nota). Os dois lugares que mostram a "nota da Bela" pegando a última nota (`SimulationThread::context()` e `SimulationInfolist`) passam a pegar a última nota que não é da equipe, para a nota da equipe não aparecer como dela.

### Quadro (página `Atendimento`)

- No topo, um seletor "Por etapas | Por time". Ao lado, na visão por etapas, o filtro por pessoa; na visão por time, o seletor de ordem.
- **Por etapas**: tudo como hoje; `stages()` aplica o filtro por pessoa às conversas de cada etapa.
- **Por time**: `teamColumns()` monta as colunas (decisão 35) e ordena cada uma por `sortConversations` com a ordem do time. O markup das colunas e dos cartões é o mesmo das etapas, com o cabeçalho mostrando o nome da pessoa e o contador; as colunas não se arrastam.
- `transferByDrag(conversationId, columnKey)`: `columnKey` é o id da pessoa ou `unassigned`; chama as Actions da decisão 40 e converte `ConversationActionNotAllowed` em notificação, como `moveConversation` faz hoje. A coluna da Bela fica fora do grupo de arrasto.
- Celular: a faixa do topo mostra as pessoas; o ⋮ do cartão chama `transferByDrag` com a pessoa escolhida.
- `npm run build` depois das views.

## Testes

- **`AddConversationNote`**: grava a nota com autor; não muda `awaiting_reply_since`, `last_message_*` nem `unread_count`; não despacha `DeliverWhatsappMessage`; não envia `MessageReceived`; avisa as telas; funciona com a Bela, pendente, com outro atendente e fora da janela; recusa fechada, legado, vazia e longa.
- **`TransferConversation`**: só etapa (muda etapa, fica sem responsável, posição 0); só atendente; os dois; nota azul gravada com `meta.note`; sem nota não grava nota; texto do evento em cada caso; marca a espera; recusa: nada escolhido, etapa da Bela, etapa inativa, mesmo responsável, conversa com a Bela, conversa fechada.
- **Pendentes**: `pendingFor` para pessoa sem etapa, com etapa, e etapa sem ninguém; aba do Chat, `PendingCounter`, `MobileNav` e `AttentionCounter` seguem a regra; as outras abas e o quadro não mudam.
- **Avisos**: `MessageReceived` e `ConversationHandedOff` levam `stage_id` e `stage_has_people`; `AttentionCounter` nas quatro combinações (com e sem etapa, "Todas" e "Só os meus").
- **Simulador**: nota da equipe gravada e mostrada; a "nota da Bela" continua sendo a dela.
- **Cadastros**: o formulário da etapa e o do usuário gravam a ligação; a etapa da Bela não oferece o campo.
- **Chat**: enviar com o modo nota grava nota e nada sai pelo WhatsApp (fake da Meta sem chamadas); o modo desliga depois; o campo só de nota aparece na conversa com a Bela e fora da janela de 24 horas; não aparece em conversa fechada; as três aparências (`data-note="team" | "transfer" | "ai"`); a janela de transferir lista as pessoas da etapa escolhida.
- **API da Bela**: `author` nas notas; notas da equipe fora de `previous`; notas da Bela continuam.
- **Workflow e prompt**: os testes de `docs/bela` continuam verdes; o prompt cita `Orientação da equipe`.
- **Quadro**: colunas da visão por time e a ordem delas; ordenação nas duas opções; `SetBoardSettings` guarda e recusa Manual; `transferByDrag` para pessoa, para "Sem responsável", na mesma coluna e envolvendo a Bela; filtro por pessoa na visão por etapas.

## Critérios de conclusão

- Os três portões verdes (suíte, PHPStan nível 7, Pint).
- Conferido no navegador, no computador e em largura de celular: campo amarelo, as três notas, a janela de transferir, a visão por time e o filtro. Sem clicar em ação que mude o banco local além do necessário, e avisando o dono do que foi criado.
- Revisão fresca do código por um subagente antes de declarar pronto.
- Roteiro do dono para o deploy: `php artisan migrate --force`, `npm ci` e `npm run build`, publicar o workflow, cadastrar as pessoas nas etapas, e testar no Simulador uma orientação à Bela.
