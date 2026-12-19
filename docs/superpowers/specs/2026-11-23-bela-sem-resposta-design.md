# A Bela sem responder — design

Estado: aguardando aprovação do dono.

## Objetivo

Entre 22/11/2026 12h34 e 23/11/2026 11h49 (UTC), 31 leads escreveram para a Bela e não receberam resposta: o nó novo "Reconsultar conversa" do n8n ficou com a credencial errada e a execução morria em silêncio, sem transferência e sem aviso. Ninguém soube por quase um dia.

Quando a Bela deixar um lead sem resposta, por qualquer motivo, o time precisa saber e poder agir:

1. um e-mail para uma lista de endereços escolhida pelo dono (hoje: o dele e o do agendamento);
2. um aviso no sino do painel;
3. no Chat, na conversa que está com a Bela, o botão **"Fazer a Bela responder"**, que pede ao n8n uma nova resposta depois que o problema foi resolvido.

A conversa **continua com a Bela** (decisão do dono, 2026-11-23): um defeito nosso não tira o lead da etapa nem o põe na fila da equipe. O time decide entre o botão e "Iniciar atendimento".

## Fora de escopo

- Descobrir o motivo da falha. O aviso diz que a Bela não respondeu, não por quê; o motivo continua na execução do n8n.
- O n8n avisar a falha na hora (saída de erro em cada nó). Foi a opção B, adiada pelo dono.
- Mudar a falha do próprio modelo (Anthropic fora do ar, sem saldo): continua transferindo para a equipe pelo "Handoff por falha da IA", com o e-mail de incidente de hoje.
- Marca de falha no cartão do quadro. Pode vir depois.
- Conversas do Simulador (o escopo `NotSimulated` já as tira).
- Qualquer mudança no workflow do n8n (o botão usa a entrada que já existe).

## Decisões já tomadas

- Abordagem A: o Lara Atende vigia; não depende de o n8n perceber a própria falha. B (o n8n avisa) e C (as duas) ficaram de fora.
- A conversa fica com a Bela, marcada.
- Limite de **5 minutos** de espera do lead, conferido **a cada minuto** (o dono pediu 30, depois deixou a decisão comigo, 2026-11-23). Motivo: o caminho normal da Bela leva segundos (agrupamento de 5 s, até 3 esperas pela transcrição de áudio, modelo, repetição); 5 minutos já é muito além disso, e cada minuto a mais é um lead esperando. A consulta é pequena (conversas abertas na etapa da IA, com índice), então rodar a cada minuto não pesa. O número fica no `.env` para ajuste sem deploy de código.
- E-mail para endereços do `.env`, nunca do repositório (regra do projeto: nenhum e-mail real no código).

## Abordagens consideradas

| | como percebe | a favor | contra |
|---|---|---|---|
| **A (escolhida)** | tarefa agendada procura conversas com a Bela em que o lead espera há mais de 5 min | pega qualquer causa, inclusive as que ninguém previu (o caso de 22/11 era um nó sem saída de erro) | aviso atrasado; sem o motivo |
| B | cada nó do n8n que pode falhar chama o Lara Atende | imediato, com o motivo | só pega onde a saída de erro foi ligada; teria perdido o caso de 22/11 |
| C | as duas | completa | mais peças, principalmente no n8n |

## Modelo de dados

Migration nova em `conversations`:

| coluna | tipo | uso |
|---|---|---|
| `ai_reply_failed_at` | `timestamp` nulo | quando a vigia marcou a falha; nulo = sem falha pendente |
| `ai_reply_requested_at` | `timestamp` nulo | último pedido de "Fazer a Bela responder" (trava cliques repetidos) |

Índice em `ai_reply_failed_at`. PHPDoc `@property` e casts `immutable_datetime` no model; fora do `#[Fillable]` (só Actions e a vigia gravam, por `forceFill`).

## Lógica

### O que é "a Bela não respondeu"

Uma conversa conta quando, ao mesmo tempo:

- está aberta, numa etapa com `handled_by_ai` (`Conversation::isHandledByAi()`), não é simulação nem legado (escopos globais);
- `awaiting_reply_since` não é nulo e é anterior a `agora − 5 min` (o lead escreveu e nem a Bela nem a equipe responderam desde então; `recordActivity` já mantém o campo);
- `awaiting_reply_since` é posterior a `agora − 24 h`. Serve só para a primeira execução não marcar de uma vez conversas antigas paradas na etapa da Bela (o `bela:close-silent` não cuida delas: ele só fecha quem parou de responder à Bela, nunca quem espera a Bela);
- `ai_reply_failed_at` é nulo (ainda não avisada);
- `ai_reply_requested_at` é nulo ou anterior a `agora − 5 min` (depois de um pedido pelo botão, a Bela tem os mesmos 5 minutos para responder).

Escopo novo no model, `#[Scope] awaitingAiReplyTooLong()`, com os limites vindos de `config('services.bela.reply_alert_minutes')` (padrão 5, `BELA_REPLY_ALERT_MINUTES`) e da janela de 24 h.

**Uma marca por espera; o lead escrevendo de novo não reavisa.** Uma vez marcada, a conversa só é avisada de novo se alguém pedir a resposta pelo botão e a Bela continuar calada (ver o botão). Escolha minha: o e-mail diz "este lead está sem resposta"; repetir a cada mensagem nova do mesmo lead só faria barulho.

**A marca não expira** (escolha minha): passadas 24 horas, a janela fecha e o botão some, mas o lead continua sem resposta e continua no sino até alguém iniciar o atendimento (e retomar por modelo) ou fechar a conversa. É exatamente o que o time precisa ver. Numa pane longa, o sino acumula: é o retrato real de quantos leads ficaram para trás.

### A vigia: `bela:watch-replies`

Comando agendado a cada minuto em `routes/console.php` (`->everyMinute()->withoutOverlapping()`). Em cada execução:

1. busca as conversas do escopo acima;
2. para cada uma, pela Action `MarkAiReplyFailed` (trava a linha, confere de novo as condições dentro da transação, grava `ai_reply_failed_at = now()`, registra o evento "A Bela não respondeu ao lead há mais de 5 minutos"); conversa que mudou no meio é pulada;
3. se marcou ao menos uma, envia **um só e-mail** com a lista das conversas marcadas nesta execução (nome do contato, telefone, desde quando o lead espera, link para a conversa no Chat). Uma pane geral gera um e-mail por execução, não um por lead. Conversas que voltam a ser marcadas depois de um pedido pelo botão sem resposta aparecem no e-mail com "(depois de um pedido de resposta)".

Conferir a cada minuto com limite de 5 deixa o aviso entre 5 e 6 minutos depois da mensagem. A consulta é pequena (conversas abertas na etapa da IA).

### Quando a marca some

`ai_reply_failed_at` volta a nulo quando a espera do lead acaba: em `Conversation::recordActivity`, toda vez que `awaiting_reply_since` vira nulo (resposta da Bela, mensagem da equipe), e quando a conversa sai da Bela (`TakeOverFromAi`, `HandOffFromAi`, transferência, fechamento). Para não espalhar a regra, ela fica num lugar só: no `saving` do model, como o fixado que se solta ao fechar: se a conversa não espera resposta, ou não está aberta, ou não está numa etapa da IA, `ai_reply_failed_at` = nulo.

### O e-mail

`App\Mail\AiReplyFailedMail` (fila `default`, como `AiFallbackAlertMail`; na VPS o processo `queue-worker` atende `media,default`, conferido pelo dono em 2026-11-23), view `mail.ai-reply-failed`. Destinatários em `config('services.bela.reply_alert_emails')`, lido de `BELA_REPLY_ALERT_EMAILS` (lista separada por vírgula, espaços ignorados, endereços inválidos descartados). Lista vazia: nada de e-mail, só o sino e o log. Erro no envio é reportado, nunca lançado (como `AiFallbackAlerter`). Assunto: "A Bela não respondeu a N lead(s)". Horários em São Paulo (`LocalTime`).

### O sino

Hoje o sino (`AiClosuresBell`) é só um link para o Chat, que aparece com conversas fechadas pela Bela sem revisão. Ao lado dele entra um componente novo (`AiReplyFailuresBell`, Livewire), só quando há falha pendente; a lista que se abre é tela nova, não existe hoje:

```
 [⚠ 3]  [🔔 2]
  │        └─ fechadas pela Bela (como hoje)
  └─ a Bela não respondeu (vermelho)
```

- contagem por `App\Support\AiReplyFailureCounter::count()` (conversas com `ai_reply_failed_at` não nulo), global, igual para todos;
- clicar abre uma lista curta (até 10, mais antiga primeiro, e "ver todas no quadro" quando há mais): nome do contato e "esperando há 47 min"; cada item abre a conversa no Chat;
- atualiza pelo tempo real que já existe (`.conversation.changed`): marcar e desmarcar gravam a conversa, e o observer avisa as telas;
- som e notificação do navegador: não; o aviso é o ícone e o e-mail.

### O botão "Fazer a Bela responder"

No Chat, numa conversa com a Bela, na barra abaixo das mensagens, ao lado de "Iniciar atendimento" (no computador e no celular). Aparece quando:

- a conversa está aberta e com a Bela;
- o lead espera resposta (`awaiting_reply_since` não nulo);
- a janela do WhatsApp do número da conversa está aberta (`whatsappWindowOpen()`).

Não depende da marca de falha: o time pode pedir antes dos 5 minutos, se perceber o problema.

Clicar chama `ConversationThread::requestAiReply()`, que passa pela Action **`RequestAiReply::handle($conversation, $actor)`**:

1. trava a linha; lança `ConversationActionNotAllowed` quando a conversa fechou, saiu da Bela, o lead não espera resposta, a janela fechou, ou houve pedido há menos de 2 minutos (`ai_reply_requested_at`: "A Bela já foi chamada; aguarde um pouco");
2. acha a última mensagem do lead (`type` inbound) da conversa;
3. grava `ai_reply_requested_at = now()`, limpa `ai_reply_failed_at` (a conversa sai do sino enquanto a Bela tenta) e o evento "Fulano pediu que a Bela respondesse";
4. depois do commit, chama o n8n pelo `N8nClient`, com `triggerReply($conversationId, $messageId)` (método novo; a implementação HTTP usa a mesma URL e o mesmo segredo da simulação, porque a entrada do n8n é a mesma); `N8nUnavailable` vira a notificação "Não foi possível chamar a Bela agora". Não configurado: o botão não aparece.

Permissão: todo usuário do painel pode pedir, como "Iniciar atendimento", que hoje só confere se a conversa está aberta e com a Bela (`ConversationThread.php`, sem policy). Fica como método novo `ConversationPolicy::requestAiReply` que devolve verdadeiro, para a regra ter um lugar se um dia mudar. A interface converte a exceção em notificação, como as outras ações.

No n8n, o pedido entra pelo "Webhook Simulação" e segue o caminho normal: "Um por vez", "Decidir", modelo, "Reconsultar conversa", envio pela Meta (o `wa_id` nulo faz o envio usar o telefone do contato, que já é o caminho de reserva do nó) e gravação. A resposta grava a mensagem da Bela e a espera acaba. Se a Bela continuar calada, 5 minutos depois do pedido a vigia marca de novo: volta ao sino e sai outro e-mail, e o time sabe que o botão não resolveu.

O envio por esse caminho usa o telefone canônico do contato (com o 9º dígito), não o `wa_id` que a Meta mandou. Para alguns números antigos eles diferem; é o mesmo caminho de reserva que o nó já tem, mas o teste do dono deve usar uma conversa real.

## Telas

- **Sino** (barra do topo, todas as páginas): segundo ícone e lista, descritos acima.
- **Chat**: botão "Fazer a Bela responder" na barra da conversa com a Bela; enquanto há falha, uma faixa vermelha acima da barra: "A Bela não respondeu desde 10h12. Peça uma nova resposta ou inicie o atendimento."
- **E-mail**: lista das conversas e link de cada uma.

## Configuração (`.env`)

| chave | padrão | uso |
|---|---|---|
| `BELA_REPLY_ALERT_MINUTES` | 5 | espera do lead que conta como falha |
| `BELA_REPLY_ALERT_EMAILS` | vazio | destinatários do e-mail, separados por vírgula |

O `N8N_SIMULATION_WEBHOOK_URL` já existente passa a servir também ao botão (o comentário em `config/services.php` e o `.env.example` dizem isso).

## Deploy (dono)

1. `php artisan migrate --force` e `npm run build`.
2. No `.env` de produção: `BELA_REPLY_ALERT_EMAILS` com os dois endereços.
3. Nada a criar no servidor: o processo `scheduler` (`schedule:work`) já roda e passa a disparar a vigia a cada minuto; o `queue-worker` (`media,default`) entrega o e-mail. Depois do deploy, `php artisan queue:restart` para os workers lerem o código novo.
4. `MAIL_*` de produção certo (o mesmo do e-mail de incidente da IA).

## Testes

- `MarkAiReplyFailed`: marca, grava o evento; recusa conversa fechada, fora da Bela, sem espera, já marcada.
- `bela:watch-replies`: marca só quem passou dos 5 min e está dentro das 24 h; ignora simulação e legado; um e-mail com todas as marcadas da execução; sem destinatários, sem e-mail; segunda execução não marca de novo nem reenvia; nova mensagem do lead não reavisa; marca de novo 5 min depois de um pedido pelo botão sem resposta, e não antes; agendado a cada minuto.
- Marca some: mensagem da Bela, mensagem da equipe, "Iniciar atendimento", transferência, fechamento.
- `RequestAiReply`: chama o n8n com a última mensagem do lead depois do commit, grava evento e limpa a marca; recusa cada pré-condição (fechada, fora da Bela, sem espera, janela fechada, pedido há menos de 2 min); n8n indisponível vira notificação.
- Sino: contagem, lista, link; some sem falha.
- Chat: botão aparece e some conforme as condições; faixa vermelha com a falha.
- Config: lista de e-mails com espaços e inválidos.

## Critérios de conclusão

- Os três portões verdes.
- Revisão fresca do código.
- `docs/bela/workflow.md` (seção da simulação) diz que o webhook serve também ao botão.
- `CLAUDE.md` ganha o parágrafo da regra ("A Bela sem responder") nos padrões adotados.
