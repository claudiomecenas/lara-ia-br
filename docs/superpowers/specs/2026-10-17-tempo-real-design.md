# Tempo real com Reverb — Design (fase 5)

Data: 2026-10-17
Stack: Laravel 13, Filament 5.10, Livewire 4, Tailwind 4, PostgreSQL 18, Pest 4, Larastan (nível 7), nunomaduro/essentials. Novo: `laravel/reverb`, `laravel-echo`, `pusher-js`.
Base: fases 1 a 4 (specs anteriores em `docs/superpowers/specs/`). Produção na VPS CloudPrime desde 2026-10-17, ainda sem uso real.

> **Estado:** aprovada pelo dono em 2026-10-17 e implementada no mesmo dia na branch `feature/tempo-real` e mergeada na `dev` e na `main`. Em produção desde a mesma noite; o Kanban em tempo real foi verificado pelo dono com duas janelas, e os avisos de lead e de transferência aguardam o teste dele pela API (plano em `docs/superpowers/plans/2026-10-17-tempo-real.md`). Revisada por um construtor independente antes do plano; as dúvidas dele viraram as decisões 12 e 13 do dono e as decisões minhas 13 e 14. Suíte: 493 testes.

## Objetivo

O Lara Atende atende vendas pelo WhatsApp, muitas em fase de fechamento. Um lead que escreve e espera parece descaso. Hoje as telas se atualizam por polling: a conversa aberta a cada 5 s, a lista do Chat e o Kanban a cada 15 s, sem som nem aviso. Quem está com outra conversa aberta, ou em outra aba, pode demorar a perceber uma mensagem nova.

Esta fase troca o polling por eventos do Reverb. Tudo o que muda numa conversa aparece na hora para quem está com o painel aberto, e a chegada de mensagem e a transferência da Bela avisam a equipe com som, destaque, notificação do navegador e contador no título da aba. Cada usuário escolhe se quer ser avisado de todas as conversas ou só das suas.

## Fora de escopo

- Envio real pelo WhatsApp e a Bela ligada a um modelo de IA (fases próprias). Esta fase só garante que, quando a API do n8n gravar algo, a tela reflita na hora.
- Indicador de "digitando" e presença (quem está online). Pode vir depois.
- Push no celular, e-mail ou qualquer aviso fora do navegador.
- Mover a sugestão de resumo do fechamento para job (continua síncrona).
- Preferências por etapa, por horário ou por contato. Só existem as preferências listadas abaixo.

## Decisões já tomadas

### Do dono

1. **Tempo real em tudo o que for possível**, porque é atendimento de fechamento de venda. A Bela também: o que ela grava e a transferência que ela faz aparecem na hora.
2. **Mensagem nova:** a conversa aparece na hora na lista, com som e destaque.
3. **Transferência da Bela:** som e destaque próprios, diferentes dos de mensagem nova.
4. **Com o painel numa aba de trás:** notificação do navegador e contador de não lidas no título da aba.
5. **Preferência por usuário, não da equipe**: cada pessoa escolhe entre "todas as novas mensagens" e "só os meus atendimentos". Motivo: quando um atendente falta, o colega escolhe "todas" para ficar atento às conversas dele.
6. **"Só os meus atendimentos" inclui as conversas pendentes** (sem atendente fora da etapa da IA), inclusive as que a Bela acabou de transferir.
7. **A escolha "todas / só as minhas" vale para os três avisos juntos**: som, notificação do navegador e contador do título. Além dela, cada pessoa pode desligar o som e as notificações do navegador separadamente.
8. **Aba "Todas" no Chat**, ao lado de Ativos, Pendentes e Fechados: todas as conversas abertas de qualquer atendente, pela última mensagem.
9. **Clicar na notificação do navegador abre o Chat já com aquela conversa.**
10. **Responder a conversa de outro atendente a transfere automaticamente para quem respondeu**, no envio da primeira mensagem. Só abrir para ler não muda nada.
11. **Reverb com daemon próprio do Lara Atende**, separado do Reverb do AppTransfer, embora estejam na mesma VPS: são sites diferentes.
12. **Conversas com a Bela não avisam a equipe.** Elas aparecem e se movem na hora em todas as telas, mas não tocam som, não notificam, não entram no contador do título e não ganham o destaque de mensagem nova. O aviso da equipe começa na transferência. Na transferência, as mensagens da fase da Bela deixam de contar como não lidas (`unread_count` volta a zero); o resumo que a Bela grava cobre essa fase.
13. **A transferência automática ao responder vale para todos os papéis**, sem olhar a hierarquia: uma atendente que responde a conversa da gerente passa a conversa para si. O aviso antes do envio e o registro no histórico bastam; quem perdeu a conversa pode pedir de volta ou a gerente transfere.

### Minhas, para o dono derrubar se não for isso

1. **Aviso antes de responder conversa alheia.** Acima do campo de mensagem, numa conversa de outro atendente: "Esta conversa é de Aliah. Ao responder, ela passa para você."
2. **Polling de reserva.** Enquanto o navegador está conectado ao Reverb, não há polling. Se a conexão cair, as telas voltam a se atualizar a cada 15 s até reconectar, e ao reconectar se atualizam uma vez na hora. Assim uma queda do daemon não deixa ninguém sem mensagens.
3. **O destaque aparece para todos; a preferência controla só os avisos** (som, notificação e contador). Quem abre a lista vê qualquer conversa com mensagem nova destacada, como hoje vê o número de não lidas.
4. **Quando o destaque some.** Mensagem nova: enquanto a conversa tiver mensagens não lidas (`unread_count > 0`), ou seja, até alguém abrir a conversa. Transferência da Bela: até alguém aceitar a conversa.
5. **Os sons são gerados no navegador** (Web Audio API), sem arquivo de áudio: um toque curto para mensagem e um de dois tons, mais longo, para transferência. Evita licença de arquivo e pesa zero.
6. **Preferências na página de perfil do Filament**, aberta pelo menu do usuário. A página também deixa a pessoa trocar o próprio nome e a própria senha (com a senha atual), o que ajuda a trocar as senhas padrão. O e-mail fica só para leitura: quem muda e-mail é o administrador, em Usuários.
7. **Padrões de um usuário novo:** "só os meus atendimentos", som ligado, notificações do navegador ligadas (o navegador ainda pede permissão uma vez).
8. **Um canal privado para a equipe**, `atendimento`, autorizado para qualquer usuário que acessa o painel. Hoje todo usuário do painel já vê todas as conversas no Kanban; o canal não abre informação nova.
9. **Falha do Reverb nunca quebra uma operação.** Se o envio do evento falhar, o erro vai para o log e a Action termina normalmente. Isso importa principalmente para a API do n8n: a mensagem do lead tem de ser gravada mesmo com o Reverb fora do ar.
10. **Eventos enviados na hora** (`ShouldBroadcastNow`) e **só depois do commit** da transação, para a tela nunca buscar um estado que ainda não foi gravado. Não passam pela fila, para não depender do worker nem somar atraso.
11. **O som exige um clique antes.** Navegadores bloqueiam áudio até a pessoa interagir com a página. Enquanto o som estiver bloqueado, um aviso discreto no topo diz "Clique em qualquer lugar para ativar o som dos avisos". O aviso some no primeiro clique.
12. **Porta do Reverb do Lara Atende: 8182.** O Reverb do AppTransfer usa 8181 na mesma VPS.
13. **A aba "Todas" mostra todas as conversas abertas**: com atendente, pendentes e as que estão com a Bela.
14. **Edição de conversa pelo Resource do Filament também avisa as telas.** O formulário de conversa grava etapa, atendente e não lidas direto, sem Action. Depois de salvar, ele dispara `ConversationChanged` e, se a conversa ganhou atendente, zera `handed_off_at`.

## Modelo de dados

### `users`, colunas novas

| coluna | tipo | padrão | uso |
|---|---|---|---|
| `notify_scope` | string | `mine` | `all` ou `mine` (enum `App\Enums\NotifyScope`, rótulos "Todas as novas mensagens" e "Só os meus atendimentos") |
| `sound_enabled` | boolean | `true` | toca som nos avisos |
| `browser_notifications_enabled` | boolean | `true` | mostra notificação do navegador |

### `conversations`, coluna nova

| coluna | tipo | uso |
|---|---|---|
| `handed_off_at` | timestamp, nulo | gravado por `HandOffFromAi`; zerado quando a conversa ganha atendente (aceitar, transferir, responder) ou é fechada. Marca o destaque "Transferida pela Bela". |

## Eventos de broadcast

Pasta nova `app/Events/`. Todos no canal privado `atendimento`, com `broadcastAs` curto e payload pequeno (ids e o necessário para o aviso). A tela, ao receber, consulta o banco de novo pelos componentes Livewire; o payload não substitui a consulta.

| evento | quando | payload |
|---|---|---|
| `ConversationChanged` | qualquer mudança de uma conversa: etapa, posição, atendente, abertura, fechamento, reabertura, leitura, mídia ou transcrição pronta | `conversation_id`, `stage_id`, `assigned_user_id`, `closed` |
| `MessageReceived` | mensagem do lead gravada | `conversation_id`, `assigned_user_id`, `pending`, `contact_name`, `preview` |
| `ConversationHandedOff` | a Bela transferiu | `conversation_id`, `contact_name`, `stage_name`, `ai_name` |
| `StagesChanged` | etapas reordenadas, criadas, editadas ou excluídas | nenhum |

Mensagens da Bela e da equipe disparam só `ConversationChanged`: atualizam as telas na hora, mas não avisam ninguém. Só a mensagem do lead e a transferência da Bela avisam.

### Onde cada evento é disparado

Nota do plano (2026-10-17): `ConversationChanged` e `StagesChanged` saem de observers nos models `Conversation` e `Stage` (salvar e excluir), com um disparo por conversa por transação. Isso cobre de uma vez as Actions, os cadastros do Filament e a ação "Nova etapa". `MessageReceived` e `ConversationHandedOff` continuam explícitos nas Actions. Os pontos que gravam sem passar pelo model (`ReorderStages`, por `update` em massa, e o job de mídia, que só grava a mensagem) chamam o disparo à mão. A lista abaixo diz o efeito esperado; o mecanismo é o do plano.

Nas Actions de `app/Actions/Atendimento/`, depois do commit, porque elas são o contrato que a tela, a API do n8n e a Bela usam:

- `RecordInboundMessage` (e por consequência `ReceiveWhatsappMessage`): `ConversationChanged` sempre; `MessageReceived` só quando a conversa não está na etapa da IA (decisão 12 do dono).
- `HandOffFromAi`: `ConversationHandedOff` e `ConversationChanged`. Além de gravar `handed_off_at`, zera `unread_count`.
- `RecordAiMessage`, `SendAgentMessage`, `AcceptConversation`, `TransferConversation`, `ReturnConversation`, `TakeOverFromAi`, `MoveConversation`, `OpenConversation`, `CloseConversation`, `ReopenConversation`, `MarkConversationAsRead`: `ConversationChanged`.
- `ReorderStages`: `StagesChanged`.
- Job `ProcessInboundMedia`, ao gravar mídia, transcrição ou desistência: `ConversationChanged`.
- Criação, edição e exclusão de conversa e de etapa pelos Resources do Filament, e a ação "Nova etapa" do Kanban (`app/Filament/Pages/Atendimento.php`, que cria a etapa direto): `ConversationChanged` ou `StagesChanged`. Esses caminhos não passam por Action; o disparo fica onde a gravação acontece.
- `MarkConversationAsRead` e `MoveConversation` hoje não abrem transação própria. "Depois do commit" vale para a transação de quem as chama; sem transação em volta, o evento sai na hora (`DB::afterCommit` já se comporta assim).

Uma Action que chama outra (por exemplo `SendAgentMessage` aceitando uma pendente) pode disparar mais de um `ConversationChanged` para a mesma conversa; a tela tolera isso.

## Lógica

### Transferência automática ao responder (`SendAgentMessage`)

Dentro da transação, depois de travar a linha:

- Conversa pendente: aceita para quem respondeu (como hoje).
- Conversa com outro atendente, de qualquer papel ou nível: transfere para quem respondeu, pela mesma regra de `TransferConversation`, gravando o evento "Atendimento transferido de Aliah para Ingrid".
- Conversa de quem respondeu: nada muda.

Depois grava a mensagem como hoje. Testes cobrem os três casos.

### Quem é avisado

O filtro roda no navegador de cada usuário, com as preferências dele já carregadas na página:

- `notify_scope = all`: avisa de toda `MessageReceived` e toda `ConversationHandedOff`.
- `notify_scope = mine`: avisa quando `assigned_user_id` é o próprio usuário ou quando a conversa está pendente. Transferência da Bela sempre cai em pendente, então sempre avisa.
- Quem enviou a ação nunca é avisado dela mesma (não se aplica hoje, porque só o lead e a Bela geram avisos, mas o filtro já ignora eventos causados pelo próprio usuário).

Para cada aviso que passa no filtro:

- **Som**, se `sound_enabled` e o navegador permitir: toque de mensagem ou de transferência.
- **Notificação do navegador**, se `browser_notifications_enabled`, a permissão foi concedida e a aba **não** está visível. Título: nome do contato. Corpo: a prévia da mensagem, ou "Transferida pela Bela para Atendimento". Clique: foca a aba e abre o Chat com `?conversa={id}`.
- **Contador no título da aba**: "(3) Lara Atende" em qualquer página do painel. O número é a quantidade de conversas abertas, fora da etapa da IA, com mensagens não lidas dentro do escopo do usuário (todas, ou as dele mais as pendentes), mais as transferidas pela Bela ainda não aceitas. Atualiza a cada evento e ao carregar a página; some quando chega a zero.

### Componente global de avisos

Um componente montado em todas as páginas do painel (por render hook do Filament no fim do `body`) que:

- assina o canal `atendimento` pelo Echo;
- aplica o filtro e dispara som e notificação;
- mantém o contador do título;
- mostra o aviso de "Clique para ativar o som" enquanto o áudio estiver bloqueado;
- liga e desliga o polling de reserva das telas conforme o estado da conexão.

### Telas

- **Lista do Chat**: recarrega ao receber `ConversationChanged`. Nova aba "Todas" com todas as abertas, ordenadas pela última mensagem, com contador. Cartão com mensagem não lida, fora da etapa da IA, ganha destaque visual (além da bolinha de não lidas que já existe); cartão de conversa com `handed_off_at` ganha destaque próprio, de outra cor, com o selo "Transferida pela Bela".
- **Conversa aberta**: recarrega mensagens e cabeçalho ao receber `ConversationChanged` da conversa aberta; a conversa aberta é marcada como lida como hoje. Some o `wire:poll.5s`. Mostra o aviso de conversa alheia (decisão minha 1).
- **Kanban**: recarrega ao receber `ConversationChanged` ou `StagesChanged`, mas não durante um arraste (o mecanismo atual de suspender o polling no arraste vale para os eventos). Os mesmos destaques do cartão do Chat.
- **Perfil** (`->profile()` no painel, página própria em `app/Filament/Pages/Auth/` ou `app/Filament/Auth/`): nome, e-mail só leitura, troca de senha com a senha atual, seção "Avisos" com as três preferências e um botão "Permitir notificações do navegador" que pede a permissão e mostra o estado atual (permitidas, bloqueadas, ainda não pedidas).

## Infraestrutura

### Código

- `composer require laravel/reverb`; `php artisan install:broadcasting` com Reverb (gera `config/broadcasting.php`, `config/reverb.php`, `routes/channels.php`, `resources/js/echo.js`).
- O painel passa a carregar o JS com Echo (hoje carrega só o tema). O caminho é do construtor: `viteTheme` mais um asset registrado, ou o `config/filament.php` em `broadcasting.echo`.
- `routes/channels.php`: canal `atendimento` autorizado para usuário autenticado que acessa o painel.
- `phpunit.xml` mantém `BROADCAST_CONNECTION=null`. Os testes usam `Event::fake` para provar o disparo.
- `.env.example` ganha as variáveis abaixo, com valores vazios.

### Produção (o dono executa; comandos escritos e entregues)

`.env` da VPS:

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=lara-atende
REVERB_APP_KEY=           # gerar
REVERB_APP_SECRET=        # gerar
REVERB_HOST=atende.laratransfer.com.br
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8182
```

- Sem variáveis `VITE_*`: o painel cria o Echo pela configuração do Filament (`config/filament.php`, `broadcasting.echo`), lida das variáveis `REVERB_*` em tempo de execução. Mudar o `.env` pede só `php artisan optimize`, sem novo build.
- Daemon novo na CloudPrime, criado pelo dono no painel: `php artisan reverb:start`, com host e porta vindos de `REVERB_SERVER_HOST` e `REVERB_SERVER_PORT` (decisão do dono, 2026-10-17), 1 processo, usuário `www-data`, auto start e auto restart.
- Nginx do site: repassar `/app` e `/apps` para `127.0.0.1:8182` com upgrade de WebSocket. O bloco exato vai no README.
- Depois de cada deploy: `php artisan reverb:restart` além do `queue:restart`.

## Testes

- **Eventos por Action**: cada Action listada dispara o evento esperado com o payload certo; nenhuma dispara antes do commit (teste com uma transação que falha não envia nada).
- **Falha do Reverb**: com o broadcaster lançando exceção, `RecordInboundMessage` grava a mensagem e não lança.
- **`SendAgentMessage`**: pendente aceita para quem respondeu; de outro atendente transfere e grava o evento de transferência; própria não muda o atendente.
- **`HandOffFromAi`** grava `handed_off_at` e zera `unread_count`; aceitar, transferir, responder e fechar zeram `handed_off_at`.
- **Etapa da IA**: mensagem do lead numa conversa com a Bela dispara `ConversationChanged` e não dispara `MessageReceived`; essas conversas não entram no contador do título nem ganham destaque de não lida.
- **Canal**: usuário autenticado é autorizado em `atendimento`; visitante não.
- **Chat**: aba "Todas" lista abertas de qualquer atendente e não lista fechadas; os destaques aparecem conforme `unread_count` e `handed_off_at`; aviso de conversa alheia aparece só em conversa de outro atendente.
- **Perfil**: salva as três preferências; troca a senha com a senha atual certa e recusa a errada; o e-mail não muda pela página.
- **Contador do título**: o cálculo do escopo (todas ou minhas mais pendentes mais transferidas) num método testável do servidor.
- Som, notificação do navegador e reconexão são JavaScript: teste manual no navegador, roteiro no plano.

## Critérios de conclusão

- Duas janelas logadas com usuários diferentes: uma mensagem gravada pela API do n8n aparece nas duas em menos de 1 s, com som e destaque conforme a preferência de cada uma.
- A transferência da Bela toca o som próprio e mostra o destaque próprio.
- Com a aba em segundo plano, chega a notificação do navegador, e o clique abre a conversa.
- O título da aba mostra o contador certo em qualquer página do painel.
- Responder a conversa de outro atendente a transfere e registra no histórico.
- Com o daemon do Reverb parado, nada quebra: a API grava, as telas voltam a atualizar a cada 15 s.
- Os três portões verdes; README com variáveis, daemon e bloco do Nginx.

## Deixado para quem implementa

- Nome exato dos componentes, das classes de evento e do componente global de avisos.
- Como o painel carrega o Echo.
- O desenho exato dos destaques (cores dentro da paleta do painel) e dos sons, respeitando: dois sons distinguíveis e o de transferência mais marcante.
- Se o filtro de "quem é avisado" usa o payload ou consulta o servidor, desde que o aviso saia em menos de 1 s.
