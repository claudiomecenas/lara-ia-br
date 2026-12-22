# Domínio do sistema

Glossário dos conceitos do sistema de atendimento e o ciclo de vida de uma conversa. O nome do produto vem de `config('app.name')`; aqui ele é "o sistema". O nome que a IA mostra é o que a empresa grava em Configurações → IA; aqui ela é "a IA".

Documentos vizinhos: a API que o n8n chama em `docs/api-n8n.md`, o envio pela equipe em `docs/envio-whatsapp.md`, notas e quadro por time em `docs/notas-e-times.md`, o prompt e o workflow da IA em `docs/ia/`.

## Glossário

**Contato.** Uma pessoa que escreve para a empresa, identificada pelo telefone principal no formato E.164 (`+5511900000000`), sempre normalizado por `PhoneNormalizer`. Um contato pode ter várias conversas ao longo do tempo, mas só uma aberta. Além do principal, ele pode ter outros números (`contact_phones`: "Número antigo" ou "Outro número") e uma lista de e-mails (`contact_emails`); `contacts.email` é só o e-mail principal. A origem do contato é `whatsapp`, `manual` ou `simulation` (`ContactSource`).

**Etapa.** Uma coluna do quadro. O conteúdo inicial cria SDR, ATENDIMENTO, FOLLOW UP, LOGISTICA e POS-VENDA; a equipe cria, renomeia, reordena e desativa pelo cadastro. A etapa com `stages.handled_by_ai` é a **atendida pela IA** (no conteúdo inicial, SDR): nela a IA conversa com o cliente sem intervenção humana. A etapa com `stages.receives_ai_handoff` recebe o que a IA entrega à equipe (no conteúdo inicial, ATENDIMENTO). Nunca se decide nada pelo nome da etapa.

**Conversa.** Um atendimento de um contato, da primeira mensagem ao fechamento. Fica em uma etapa, tem uma posição dentro dela, pode ter um atendente e guarda a prévia da última mensagem, o horário dela, a contagem de não lidas e desde quando o cliente espera resposta (`awaiting_reply_since`). Fechar é definitivo: a conversa fechada guarda motivo, resumo e quem fechou. Se o contato escreve de novo, ou a equipe clica em Reabrir, nasce outra conversa; as anteriores ficam encadeadas pelo contato e pela data de abertura. Conversa aberta sempre tem etapa; a fechada pode ficar sem etapa, quando a etapa dela é excluída ("Sem etapa" na tela, `stage` nulo na API).

**Atendente.** O usuário responsável por uma conversa. Uma conversa aberta, sem atendente e fora da etapa da IA está **pendente**.

**Motivo de fechamento.** Cadastro (Contratou, Sem resposta, Preço, Desrespeito, Fora da área, Duplicado, Outro) escolhido ao fechar uma conversa, para medir o resultado dos atendimentos. Motivo inativo não aparece ao fechar, mas continua nas conversas antigas.

**Mensagem.** Um item do histórico de uma conversa. Há cinco tipos (`MessageType`):

| tipo | quem escreve | como aparece |
|---|---|---|
| Cliente (`inbound`) | o contato, pelo WhatsApp | balão à esquerda |
| Atendente (`outbound`) | um usuário do sistema | balão à direita, com o nome |
| IA (`ai`) | a IA | balão à direita, com o nome configurado da IA |
| Nota interna (`note`) | a IA ao transferir ou fechar, a equipe, ou o sistema num alerta | caixa de largura inteira, invisível para o cliente |
| Evento (`event`) | o sistema | linha centralizada, como "Fulana aceitou o atendimento" |

Só mensagens de cliente, atendente e IA contam como atividade. Notas e eventos não alteram a prévia nem o horário da última mensagem. O conteúdo de cada mensagem tem um formato (`MessageKind`): texto, áudio, imagem, documento, figurinha, localização, contato de agenda ou não suportada.

**A IA.** Atua só na etapa atendida pela IA: qualifica o lead e o entrega à equipe com uma nota de resumo, ou fecha a conversa nos casos previstos no prompt. Não escreve em conversa que está com um humano. O modelo roda num workflow do n8n (`docs/ia/workflow.md`), que fala com o sistema pela API de `docs/api-n8n.md`; o sistema não chama o modelo de atendimento por conta própria.

**Nota interna.** A aparência vem de `Message::noteLook()`: amarela para a nota da equipe (`meta.note = team`), azul para a nota que acompanha uma transferência (`transfer`), âmbar para a nota da IA e vermelha para os alertas do sistema (`email_alert`, `phone_alert`). A equipe só escreve nota pela Action `AddConversationNote`. Detalhes em `docs/notas-e-times.md`.

**Orientação para a IA.** A nota da equipe escrita enquanto a conversa está com a IA (marcada em `meta.for_ai`). A IA segue a orientação na próxima resposta, sem citar que foi orientada, e só naquele atendimento. As outras notas da equipe e os alertas ela nunca lê.

**Conhecimento.** O que a equipe ensina à IA sobre campanhas, eventos e temporadas (`ai_knowledge`, em Cadastros → Conhecimento da IA, permissão `ensinar_ia`). Nasce "Em teste" (só o Simulador recebe), passa a "Ativo" e pode ter "vale até". O que está em vigor (`AiKnowledge::inForce()`) vai para a IA na mensagem seguinte.

**Mensagem rápida.** Texto pronto do time todo, com até 5 imagens (`quick_messages`), usado pelo raio do campo de mensagem do Chat.

**Pessoas nas etapas.** Cada etapa humana pode ter pessoas ligadas (`stage_user`). A ligação só recorta a aba Pendentes de cada um e a lista da janela de transferir; todos continuam vendo e respondendo tudo. Etapa sem ninguém ligado vale para todos.

**Visão por time.** Segunda visão do quadro, com uma coluna por pessoa, "Sem responsável" e a coluna da IA. Arrastar o cartão troca o atendente.

**Papel.** Conjunto de permissões com um nível. Os quatro papéis de sistema são Atendente (10), Gerente (20), Administrador (30) e Super Admin (40) (`UserRole`); o administrador pode criar outros na tela **Papéis**. Um usuário pode ter mais de um; vale o nível mais alto. As permissões são fixas no código (`Permission`): excluir registros, gerenciar usuários, ver papéis, gerenciar papéis, gerenciar WhatsApp, ensinar a IA, exportar contatos e unir contatos. Quem não tem a permissão não vê o botão nem o menu. Um usuário só edita, exclui ou atribui papéis a quem está no seu nível ou abaixo (`RoleHierarchy`), e nunca altera os próprios papéis nem exclui a si mesmo. O Super Admin passa por cima de tudo.

## Onde cada tela entra

- **Atendimento** (`/admin/atendimento`) é o quadro e a entrada do painel. Mostra as conversas abertas, agrupadas por etapa. Arrastar move a conversa; clicar abre o Chat. A visão "Por time" agrupa por atendente, e na visão por etapas há o filtro por pessoa. Cada pessoa escolhe a ordem de cada coluna: espera por resposta, mais recentes ou manual (`StageSort`). Cartão fixado fica no topo para o time todo.
- **Chat** (`/admin/chat`) é onde se conversa. A aba **Ativos** lista as conversas abertas do usuário logado, **Pendentes** as abertas sem atendente que já saíram da IA (recortadas pelas etapas da pessoa), **Todas** as abertas e **Fechados** os leads com conversa encerrada. O histórico do contato abre pelo botão com contador no cabeçalho, ou pela pílula "Ver N conversas anteriores" no começo da rolagem. O painel do cliente (ícone no cabeçalho) mostra o cadastro, os e-mails, os outros números e a união com outro contato.
- **Dashboard** (`/admin/dashboard`) é a página dos números.
- **Simulador da IA** (`/admin/simulador`) e **Simulações** (`/admin/simulacoes`): ver "Simulação", abaixo.
- **Marketing → Público** (`/admin/marketing/publico`) lista os contatos reais com filtros e exporta os e-mails em CSV (permissão `exportar_contatos`).
- **Cadastros** são as telas administrativas: etapas, motivos de fechamento, contatos, conversas, usuários, papéis, mensagens rápidas, conhecimento da IA, números do WhatsApp e modelos de mensagens.

## Ciclo de vida de uma conversa

```
                 mensagem do cliente
                        │
                        ▼
              ┌───────────────────┐
              │     com a IA      │──── a IA fecha (motivo + resumo) ───┐
              └───────────────────┘                                     │
          a IA entrega │        │ atendente clica                       │
          com resumo   │        │ "Iniciar atendimento"                 │
                       ▼        ▼                                       │
              ┌───────────┐  ┌───────────────────┐                      │
              │ pendente  │─►│   com atendente   │                      │
              └───────────┘  └───────────────────┘                      │
                 ▲   aceitar,      │   ▲   transferir                   │
                 │   responder     │   │   (etapa, atendente ou ambos)  │
                 └── retornar ─────┘   │                                │
                                       │ fechar (motivo + resumo)       │
                                       ▼                                ▼
              ┌──────────────────────────────────────────────────────────┐
              │                  fechada (definitivo)                    │
              └──────────────────────────────────────────────────────────┘
                 cliente escreve outra vez → nova conversa na etapa da IA
                 equipe clica "Reabrir"    → nova conversa pendente
```

Regras que valem em todas as transições:

- Cada operação trava a linha da conversa no banco (`LocksConversation`, dentro de `DB::transaction`). Se dois atendentes aceitam a mesma conversa ao mesmo tempo, o segundo recebe um aviso (`ConversationActionNotAllowed`, que a tela converte em notificação).
- Responder uma conversa pendente a aceita automaticamente para quem respondeu.
- Fechar exige motivo e resumo. O sistema sugere o resumo (`SuggestConversationSummary`, quando há `ANTHROPIC_API_KEY`) e o atendente edita. Reabrir, pela equipe, abre uma conversa nova, pendente na primeira etapa humana ativa; mensagem nova do cliente abre uma conversa nova na etapa da IA. A conversa fechada nunca muda.
- Enquanto a conversa está com a IA, a equipe só escreve nota. Para falar com o cliente, o atendente clica em "Iniciar atendimento" (`TakeOverFromAi`), e a conversa vai para a etapa de destino escolhida em Configurações → IA (sem ela, a marcada em `stages.receives_ai_handoff`; sem nenhuma das duas ativa, a primeira etapa humana ativa).
- A conversa que a IA fecha por conta própria acende um sino no painel até alguém da equipe abri-la (`AiClosuresBell`). O fechamento por silêncio do lead (`ai:close-silent`) não acende. Com a IA parada, nenhuma conversa nova é aberta à mão na etapa da IA (`OpenConversation`), como já não se move para ela.
- Toda transição grava um evento no histórico, com o nome de quem agiu.

As regras vivem em `app/Actions/Atendimento/`, uma classe por operação com o método `handle()`. São as mesmas Actions que o painel e a API do n8n chamam.

## A IA sem responder

Quem vigia é o sistema, não o n8n. O comando `ai:watch-replies` (a cada minuto) marca as conversas abertas na etapa da IA em que o lead espera há mais que os minutos do aviso, de Configurações → IA (padrão 5), e menos de 24 horas (`Conversation::awaitingAiReplyTooLong()`, Action `MarkAiReplyFailed`). A conversa continua com a IA; a marca (`conversations.ai_reply_failed_at`) acende o sino vermelho (`AiReplyFailuresBell`) e, se a empresa gravou e-mails para o aviso, manda um e-mail por execução (`AiReplyFailedMail`). No Chat, o botão "Fazer a IA responder" (`RequestAiReply`) limpa a marca e chama o n8n por `N8nClient::triggerReply`; se a última resposta da IA falhou no envio, reenvia essa resposta em vez de chamar o n8n. Com a IA parada (desligada ou no teto do mês), o botão só reenvia: não chama o n8n e avisa que a equipe responde. O fechamento por silêncio (`ai:close-silent`) não fecha a conversa cuja última resposta da IA falhou ou ainda não saiu, porque o silêncio não é do lead.

## Simulação

Uma simulação é um teste da IA feito por alguém da equipe, pelo "Simulador da IA", passando pelo mesmo workflow do n8n e pelo mesmo prompt do WhatsApp. Cada simulação tem uma conversa (`is_simulation`) e um contato sintéticos, e um registro em `simulations` com o modo (`new`, lead novo, ou `client`, alguém que já conversou, com o telefone real guardado só em `simulations.phone`), quem testou e o desfecho.

- **Invisível à operação:** o quadro, o Chat, os sinos, o histórico do contato, a busca e o `ai:close-silent` não enxergam conversas nem contatos de simulação (escopo global `NotSimulated` em `Conversation`; `Contact::real()`). A API do n8n as atende normalmente; no modo `client`, as conversas anteriores entregues à IA são as do telefone real (`Conversation::realPreviousOf()`).
- **Sem avisos à equipe:** mensagem, entrega e fechamento de uma simulação não geram som, notificação nem contador, e nada sai pelo WhatsApp.
- **Desfechos** (`SimulationOutcome`): `handoff` (a IA entregou), `closed` (a IA fechou) e `abandoned` (sem atividade há 2 horas, por `ai:abandon-simulations`, ou "Encerrar teste"). Terminada, a simulação não aceita mais mensagens.
- **Avaliação:** só quem testou diz se a IA se comportou bem ou não (`ok`/`wrong`), com comentário opcional.
- **Histórico para a gestão:** o cadastro "Simulações" lista todas, com a transcrição.

## Entrada e envio pelo WhatsApp

1. O cliente escreve do WhatsApp dele para um número da empresa, que usa a API oficial da Meta.
2. A Meta entrega a mensagem no webhook da própria empresa (`/webhooks/whatsapp`, no subdomínio dela), assinado com o segredo do aplicativo da empresa; o sistema grava a mensagem.
3. Se a conversa está com a IA, o sistema aciona o n8n (job `TriggerAiReply`); com a equipe, não aciona nada.
4. O n8n entrega a resposta da IA ao sistema, que a grava e depois envia. A resposta da equipe e a da IA saem do sistema direto para a Cloud API da Meta, por um job em fila (`DeliverWhatsappMessage`, fila `whatsapp`).

- **Número da conversa.** A empresa pode ter mais de um número (`whatsapp_numbers`), todos atendidos pela IA e pela equipe. A conversa é do número pelo qual o cliente escreveu por último; sem número, sai pelo padrão (`Conversation::sendingNumber()`).
- **Janela de 24 horas.** A Meta só aceita texto livre até 24 horas depois da última mensagem do cliente, contadas por número (`Conversation::lastInboundAtOn()`, `whatsappWindowOpen()`). Fora dela, só uma **mensagem de retomada**: um modelo aprovado na Meta e cadastrado no painel (`whatsapp_templates`).
- **Situação de entrega** de cada mensagem da equipe (`DeliveryStatus`): enviando, enviada, entregue, lida ou falhou, com o motivo em português. Os avisos da Meta chegam pelo mesmo webhook da empresa e só fazem a situação avançar.
- **Número não cadastrado é recusado:** o que chega por um número que não está em `whatsapp_numbers`, ou está inativo, não vira conversa.
- **Mídia.** Áudio, imagem e PDF do cliente são baixados por `ProcessInboundMedia` (fila `media`) e guardados no disco `s3`; o áudio é transcrito. A equipe envia nota de voz, imagens e PDF (`SendAgentMedia`).
- **Sem token** (empresa sem token do WhatsApp gravado em Configurações → WhatsApp, como as do ambiente local e as dos testes), nada é enviado: a mensagem fica só gravada e o Chat diz isso.
- Simulação e nota interna nunca enviam.

## Contatos: e-mails, números e união

- **E-mails.** A lista muda só pelas Actions de `app/Actions/Contacts/` (`AddContactEmail`, `RemoveContactEmail`, `MakeContactEmailPrimary`, `FixContactEmailTypo`, `ReviewContactEmailAlert`). O sistema também colhe e-mails das mensagens do cliente (`HarvestEmailsFromConversation`, na entrega da IA à equipe, nas transferências e todo dia às 03:00 pelo `contacts:harvest-emails --open`). Suspeita de erro de digitação e e-mail que já é de outro contato viram alerta (`ContactEmailAlert`), com nota vermelha na conversa e o sino `EmailAlertsBell`.
- **Outros números.** `ChangeContactPhone` troca o principal e guarda o antigo (aberta a quem pode editar o contato; o formulário de Contatos salva por ela o telefone que mudou); `AddContactPhone` e `RemoveContactPhone` cuidam dos outros. Quando uma conversa abre por um número que está nos outros números de outro contato, o sistema grava a nota vermelha `phone_alert`.
- **União.** `MergeContacts` junta dois contatos que são a mesma pessoa: as conversas, os e-mails e os números vão para quem fica, e o absorvido é apagado de vez, com a fotografia em `contact_merges`. Não há desfazer. Pede a permissão `unir_contatos`.
- **Lixeira.** `TrashContact` manda o contato para a lixeira; contato na lixeira não é editado até ser restaurado.

## Tempo e tempo real

O banco e a aplicação ficam em UTC; o que a pessoa lê está no fuso de exibição da empresa (configuração da empresa, padrão São Paulo), sempre por `App\Support\LocalTime`. As telas se atualizam pelo canal privado da empresa, `atendimento.{id da empresa}` (Reverb): toda gravação de conversa ou etapa avisa depois do commit (`App\Support\Realtime`), e falha do tempo real nunca quebra a operação.
