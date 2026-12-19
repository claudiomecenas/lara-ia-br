# Notas internas, pessoas nas etapas e o quadro por time

Como funcionam as notas internas, a transferência com nota, a ligação de pessoas às etapas e a visão por time do quadro. Os conceitos gerais estão em `docs/dominio.md`.

## Nota interna

A nota é uma mensagem do tipo "Nota interna" (`MessageType::Note`): só a equipe vê, não vai para o WhatsApp, não conta como atividade, não mexe na espera por resposta (`awaiting_reply_since`) e não toca som.

- **Como se escreve.** O campo de mensagem do Chat tem as abas "Responder" e "Nota interna" (`data-note-tab`, no `x-chat.composer`). Na aba de nota o campo muda de cor e o que se escreve vira nota; depois de enviar, o campo volta para "Responder" sozinho. Onde não dá para responder ao cliente (conversa com a IA, fora da janela de 24 horas, sem número cadastrado) aparece o campo só de nota, com a aba "Responder" desabilitada e o motivo.
- **Regra no código.** A equipe só escreve nota pela Action `AddConversationNote` (até 2.000 caracteres; nota vazia é recusada). Conversa fechada não aceita nota. Nada disso é decidido em tela.
- **Quem escreveu.** `meta.note` marca a origem: `team` (nota da equipe) ou `transfer` (nota que acompanha uma transferência). Nunca se decide por `user_id`. A nota sem essa marca é a da IA, gravada quando ela entrega ou fecha a conversa.
- **Aparência** (`Message::noteLook()`): amarela para a equipe, azul para a transferência, âmbar para a IA e vermelha para os alertas do sistema (`email_alert` e `phone_alert`).

### Orientação para a IA

A nota da equipe escrita enquanto a conversa está com a IA é gravada com `meta.for_ai` e vale como orientação: a IA a recebe no histórico (campo `author: team` da API, ver `docs/api-n8n.md`) e a segue na próxima vez que o cliente escrever, sem dizer que foi orientada. A nota não faz a IA falar na hora.

A IA lê só essas orientações, e só as da conversa atual (`Message::isAiGuidance()`). A nota escrita depois que alguém assume a conversa, a nota da transferência e os alertas ficam só para a equipe: a IA não os lê, nem se a conversa voltar para ela (`ConversationStateResource` os deixa fora da resposta).

## Transferência

`TransferConversation::handle($conversation, $actor, $target, $stage, $note)` troca a etapa, o atendente ou os dois, com nota opcional:

- só etapa: a conversa fica sem responsável, em Pendentes da etapa nova;
- só atendente: troca a pessoa e a etapa fica;
- os dois: faz as duas coisas.

O evento gravado cita a etapa quando ela muda. A nota, quando há, aparece em azul logo depois do evento. A conversa transferida entra esperando resposta. "Transferir" aparece também na conversa pendente. Quem recebe a transferência não ouve som nem recebe notificação.

## Pessoas nas etapas

Cada etapa humana pode ter as pessoas que cuidam dela, no pivô `stage_user`. A ligação se edita pelos dois lados:

- em **Etapas**, abra a etapa e preencha o campo **Pessoas**;
- em **Usuários**, abra o usuário e preencha o campo **Etapas**.

A etapa da IA não oferece o campo.

A ligação só recorta três coisas: a aba **Pendentes** do Chat (lista e número), os avisos de pendente (som e notificação) e a lista da janela de transferir. Ninguém deixa de ver ou responder nada. Etapa sem ninguém ligado aparece para todos, e quem não está ligado a nenhuma etapa vê todos os pendentes; por isso gerente e administrador podem ficar sem etapa.

No código, o recorte é `Conversation::pendingFor($user)` e a contagem é `PendingCounter::count($user)`. Não se conta pendente de outro jeito.

## Quadro por time

A página Atendimento tem duas visões (`BoardView`): "Por etapas" e "Por time". A escolhida fica guardada por pessoa em `users.board_settings`, gravada por `SetBoardSettings`.

- **Colunas.** Uma por pessoa, mais "Sem responsável" e a coluna da IA. A ordem das colunas é uma só para todos e todas se movem, arrastando pelo nome, só no computador (`ReorderTeamColumns`, lida por `TeamBoardOrder::keys()`; as pessoas guardam o lugar em `users.board_position` e as outras duas colunas em `team_board_columns`). Enquanto ninguém arrasta: "Sem responsável", a IA, depois as pessoas por nome; quem chega depois entra no fim.
- **Arrastar o cartão.** Para a coluna de uma pessoa, transfere o atendente (`TransferConversation`) e a etapa fica; para "Sem responsável", devolve para Pendentes (`ReturnConversation`). A coluna da IA é só para olhar: conversa com a IA não sai dela por arrasto, e nada é solto nela ("Conversas com a IA não são transferidas por aqui").
- **Celular.** Abaixo de `lg` nada se arrasta: a mesma troca é feita pelo menu do cartão. A ordem das colunas é a mesma.
- **Filtro por pessoa.** Na visão "Por etapas" há o filtro "Todos", "Meus", "Sem responsável" e cada pessoa. O filtro não é guardado: volta a "Todos" a cada visita.
- **Cartão fixado.** Fica no topo da coluna nas duas visões; ver `PinConversation` e `UnpinConversation`.

## Roteiro de teste

Use dados de exemplo. Cada passo grava no banco do ambiente em que for feito.

1. **Nota amarela.** Numa conversa com atendente, abra a aba "Nota interna", escreva e envie. A nota aparece em amarelo, de largura inteira, com o nome de quem escreveu; nada chega ao WhatsApp e o campo volta para "Responder".
2. **Transferência com nota azul.** Em "Transferir", escolha só uma etapa, escreva uma nota e confirme: a conversa muda de etapa, fica sem responsável e a nota aparece em azul. Repita escolhendo só um atendente e depois etapa e atendente juntos.
3. **Pendentes por etapa.** Com uma pessoa ligada a uma etapa, entre com ela: Pendentes lista só as conversas pendentes daquela etapa (mais as das etapas sem ninguém ligado) e o número da aba bate com a lista.
4. **Quadro por time.** Em Atendimento, troque para "Por time", arraste um cartão para a coluna de outra pessoa (a conversa muda de atendente e a etapa fica) e depois para "Sem responsável" (volta a Pendentes). Recarregue a página: a visão escolhida continua.
5. **Filtro por pessoa.** Volte para "Por etapas" e use o filtro: "Todos", "Meus", "Sem responsável" e cada pessoa.
6. **Orientação para a IA.** No Simulador da IA, com a IA atendendo, escreva uma nota com uma orientação (por exemplo, "ofereça o horário da tarde"). Mande uma nova mensagem como lead: a resposta segue a orientação sem dizer que foi orientada.
7. **Avisos de pendente por etapa.** Com duas pessoas em etapas diferentes e um lead escrevendo numa conversa pendente de cada etapa, cada pessoa ouve só o aviso da sua. A decisão de tocar roda no navegador e não tem teste automático.

## Limites conhecidos

1. **Histórico da IA com muitas notas.** O teto de mensagens do histórico (`services.n8n.history_max_messages`) é aplicado antes de tirar as notas que a IA não lê, então uma conversa com muitas notas internas entrega a ela menos mensagens que o teto (`ConversationStateResource::history`).
2. **Cartão apagado por outra pessoa.** Arrastar, na visão por time, um cartão que acabou de ser apagado mostra a tela de erro 404 (`Atendimento::transferToColumn` usa `findOrFail`).
3. **Resposta que virou nota.** Quando uma resposta ao cliente cai no campo só de nota porque a tela mudou, a marca fica no campo, não no texto (`ConversationThread::rendering`, `replyCarriedOver`): o primeiro envio é recusado com a mensagem da resposta, e se o campo completo voltar o texto volta como resposta. Nada é enviado sem um envio explícito.
4. **Quadro desatualizado.** Arrastar um cartão dentro da própria coluna, na visão por time, quando ele já mudou de pessoa no banco, transfere de volta para a coluna em que foi solto. A atualização em tempo real deixa essa janela curta.
5. **Etapa que passa a ser da IA** mantém as pessoas ligadas no banco. Não tem efeito (pendente nunca está na etapa da IA) e a ligação volta a valer se a etapa voltar a ser humana.

Fora de escopo: nota com anexo, editar ou apagar nota, aviso a quem recebe a transferência, a nota fazer a IA falar na hora e permissões por etapa.
