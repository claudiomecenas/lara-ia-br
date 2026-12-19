# Notas internas, pessoas nas etapas e o quadro por time (passo a passo do dono)

Regras completas em `docs/superpowers/specs/2026-11-16-notas-e-times-design.md`.

> **Estado (2026-11-16):** fase na `main` (7637a87) e **em produção**: deploy feito pelo dono em 2026-11-16. A branch `feature/notas-e-times` foi apagada. O que falta confirmar e o que ficou anotado para depois está em "5. Pendências do dono" e "6. Pendências técnicas", no fim deste documento.

Este passo a passo é para o **dono**: o deploy roda na VPS, e o Claude Code não acessa produção. Todos os comandos abaixo são para você executar.

## O que muda para a equipe

- **Nota interna.** No campo de mensagem do Chat, o ícone acima do clipe liga o modo nota: o campo fica amarelo e o que se escreve só a equipe vê. A nota não vai para o cliente, não muda a espera por resposta e não toca som. Depois de enviar, o modo desliga sozinho. Com a conversa na Bela, o campo já vem no modo nota e vale como **orientação para a Bela**: ela segue na próxima vez que o cliente escrever, sem dizer que foi orientada. A nota escrita depois que alguém assume a conversa, e a nota de transferência, ficam só para a equipe: a Bela não as lê, nem se a conversa voltar para ela. Fora da janela de 24 horas também há o campo só de nota, abaixo do aviso vermelho. Conversa fechada e legado não aceitam nota.
- **Transferir** por etapa, por atendente ou pelos dois, com nota opcional (caixa azul na conversa). Só etapa deixa a conversa em Pendentes da etapa nova; só atendente troca a pessoa; os dois fazem as duas coisas. "Transferir" passa a aparecer também na conversa pendente. A conversa transferida entra esperando resposta.
- **Pessoas nas etapas.** Cada etapa humana pode ter as pessoas que cuidam dela. Isso só recorta a aba **Pendentes** (lista, número, som e notificação) e a lista da janela de transferir. Ninguém deixa de ver ou responder nada. Etapa sem ninguém ligado aparece para todos, e quem não está ligado a nenhuma etapa vê todos os pendentes.
- **Quadro por time.** A página Atendimento ganha a visão "Por time", com uma coluna por pessoa (e "Sem responsável" e a Bela, só para olhar). Arrastar o cartão para uma pessoa transfere; para "Sem responsável" devolve para Pendentes. Na visão "Por etapas" há o filtro por pessoa. A visão escolhida fica guardada por pessoa.

## 1. Deploy

Deploy de sempre da `main` com esta fase (nova versão em `releases/`), com:

```bash
git pull
php artisan migrate --force
npm ci && npm run build
php artisan optimize
php artisan queue:restart
```

As duas migrations só acrescentam: a tabela `stage_user` (pessoas nas etapas) e a coluna `users.board_settings` (visão do quadro). Nenhum dado existente muda.

Reinicie o Reverb do jeito que você já faz nos outros deploys (supervisor ou serviço do daemon na porta 8182).

Neste ponto, nada muda para a equipe: enquanto ninguém estiver ligado a uma etapa, todos continuam vendo todos os pendentes.

## 2. Workflow da Bela

**Só depois** que o código novo estiver no ar:

```bash
php artisan bela:publish-workflow
```

O workflow passa a ler quem escreveu cada nota. Até esse comando, a Bela trata as notas como hoje.

## 3. Ligar as pessoas às etapas

Faça por um dos dois lados:

- em **Etapas**, abra a etapa e preencha o campo **Pessoas**;
- em **Usuários**, abra o usuário e preencha o campo **Etapas**.

A etapa da Bela não oferece o campo. Gerente e administrador podem ficar sem etapa para continuar vendo todos os pendentes.

## 4. Roteiro de teste

1. **Nota amarela.** Numa conversa com atendente, clique no ícone acima do clipe, escreva uma nota e envie. Ela aparece em amarelo, de largura inteira, com "Nota interna · seu nome"; nada chega ao WhatsApp e o campo volta ao modo normal.
2. **Transferência com nota azul.** Em "Transferir", escolha só uma etapa, escreva uma nota e confirme: a conversa muda de etapa, fica sem responsável e a nota aparece em azul. Repita escolhendo só um atendente e depois etapa e atendente juntos.
3. **Pendentes por etapa.** Com uma pessoa ligada a uma etapa, entre com ela: Pendentes lista só as conversas pendentes daquela etapa (mais as das etapas sem ninguém ligado) e o número da aba bate com a lista.
4. **Quadro por time.** Em Atendimento, troque para "Por time", arraste um cartão para a coluna de outra pessoa (a conversa muda de atendente e a etapa fica) e depois para "Sem responsável" (volta a Pendentes). Recarregue a página: a visão escolhida continua.
5. **Filtro por pessoa.** Volte para "Por etapas" e use o filtro: "Todos", "Meus", "Sem responsável" e cada pessoa. O filtro volta a "Todos" a cada visita.
6. **Orientação à Bela.** No Simulador, com a Bela atendendo, use o ícone de nota para escrever uma orientação (por exemplo, "ofereça o horário da tarde"). Mande uma nova mensagem como lead: a resposta segue a orientação sem dizer que foi orientada.

## 5. Pendências do dono

Depois do deploy de 2026-11-16, falta confirmar:

1. **Workflow da Bela publicado** (`php artisan bela:publish-workflow`, passo 2). Sem ele o painel funciona normalmente, mas a Bela trata a orientação como uma nota qualquer: lê como contexto e não sabe que é uma instrução para ela.
2. **Pessoas ligadas às etapas** (passo 3). Enquanto ninguém estiver ligado, Pendentes e os avisos continuam iguais para todos.
3. **Roteiro de teste** (passo 4), inteiro.
4. **O que não foi conferido no navegador antes do merge**, porque exigiria gravar no banco local. Tudo tem teste automático, menos os dois últimos itens:
   - as notas amarela e azul com conteúdo de verdade, na conversa e no histórico de conversas anteriores;
   - um arrasto real na visão por time, e um arrasto com o filtro por pessoa ligado;
   - a nota no Simulador e a Bela seguindo a orientação sem citá-la (comportamento do modelo: só se vê testando);
   - **os avisos de pendente por etapa** (som e notificação): a decisão de tocar roda no navegador e não tem teste automático. Teste com duas pessoas em etapas diferentes e um lead escrevendo numa conversa pendente de cada etapa;
   - **o tema escuro**, em especial a faixa colorida na lateral das notas do histórico.

Se algo sair diferente do esperado, traga a tela: a correção entra como `fix:`.

## 6. Pendências técnicas

Anotadas nas revisões da fase e deixadas para depois por decisão do Claude Code (nenhuma impede o uso). As duas primeiras são as que alguém pode perceber:

1. **Histórico da Bela com muitas notas.** O limite de mensagens do histórico (`services.n8n.history_max_messages`) é aplicado antes de tirar as notas que a Bela não lê, então uma conversa com muitas notas internas entrega a ela menos mensagens que o limite (`ConversationStateResource::history`).
2. **Cartão apagado por outra pessoa.** Arrastar, na visão por time, um cartão que acabou de ser apagado mostra a tela de erro 404, como o arrasto entre etapas já faz (`Atendimento::transferByDrag` usa `findOrFail`).
3. **Resposta que virou nota e foi reescrita.** Quando uma resposta ao cliente cai no campo só de nota porque a tela mudou, a marca fica no campo, não no texto: se a pessoa apagar e escrever uma nota de propósito, o primeiro envio ainda é recusado com a mensagem da resposta, e se o campo completo voltar o texto volta como resposta. Nada é enviado sem um envio explícito (`ConversationThread::rendering`, `replyCarriedOver`).
4. **Quadro desatualizado.** Arrastar um cartão dentro da própria coluna, na visão por time, quando ele já mudou de pessoa no banco, transfere de volta para a coluna em que foi solto. A atualização em tempo real deixa a janela curta.
5. **Transferência sem aviso.** Quem recebe uma transferência não ouve som nem recebe notificação, e a conversa transferida só para a etapa entra em Pendentes sem destaque (fora de escopo da fase; ver a spec).
6. **Etapa que vira da Bela** mantém as pessoas ligadas no banco. Não tem efeito (pendente nunca está na etapa da Bela) e a ligação volta a valer se a etapa voltar a ser humana.
7. **Limpezas de código**, sem efeito na tela: a condição "etapas da pessoa ou etapa sem ninguém" escrita duas vezes (`Conversation::pendingFor` e `AttentionCounter`); o filtro "nota da equipe" repetido em quatro lugares do Simulador; `TransferConversation` valida o tamanho da nota por último (depende do rollback, que está testado) e lê os campos da etapa sem reler dentro da transação; `Atendimento::transferToColumn` carrega `contact` sem usar; `MessageReceived::for` faz uma consulta a mais por mensagem recebida; o índice de `stage_user` começa por `stage_id`.

## 7. Como a fase foi feita

Spec e plano aprovados pelo dono em 2026-11-16. As 15 tarefas do plano foram implementadas por subagentes, uma por vez, cada uma com um revisor independente; depois uma revisão da branch inteira, sem o contexto da implementação, e uma rodada única de correções com re-revisão. Suíte ao fim: 1.571 testes. Decisões tomadas durante a implementação estão na spec, itens 42 a 46.
