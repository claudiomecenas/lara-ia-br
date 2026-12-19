# Domínio do Lara Atende

Glossário dos conceitos do sistema e o ciclo de vida de uma conversa. As decisões detalhadas estão nos specs em `docs/superpowers/specs/`. Como o sistema se liga ao LaraTransfer, ao AppTransfer, ao n8n e à Meta está em `docs/ecossistema.md`.

## Glossário

**Contato.** Uma pessoa que escreve para a empresa, identificada pelo telefone no formato E.164 (`+5511999990000`). Um contato pode ter várias conversas ao longo do tempo.

**Etapa.** Uma coluna do Kanban, como SDR, Atendimento, Logística e Pós-venda. Etapas têm cor, ordem e podem ser desativadas. Uma etapa marcada como **atendida pela IA** é onde a IA conversa com o cliente sem intervenção humana. Hoje só o SDR tem essa marca.

**Conversa.** Um atendimento de um contato, da primeira mensagem ao fechamento. Fica em uma etapa, tem uma posição dentro dela, pode ter um atendente e guarda a prévia da última mensagem, o horário dela e a contagem de não lidas. Fechar é definitivo: a conversa fechada guarda motivo, resumo e quem fechou. Se o contato escreve de novo, ou a equipe clica em Reabrir, nasce outra conversa; as anteriores ficam encadeadas pelo contato e pela data e hora de abertura.

**Atendente.** O usuário responsável por uma conversa. Uma conversa sem atendente e fora da etapa da IA está **pendente**.

**Motivo de fechamento.** Cadastro (Contratou, Sem resposta, Preço, Fora da área, Duplicado, Outro…) escolhido ao fechar uma conversa, para medir o resultado dos atendimentos. Motivo inativo não aparece ao fechar, mas continua nas conversas antigas.

**Mensagem.** Um item do histórico de uma conversa. Há cinco tipos:

| tipo | quem escreve | como aparece |
|---|---|---|
| Cliente | o contato, pelo WhatsApp | balão à esquerda |
| Atendente | um usuário do sistema | balão à direita, com o nome |
| IA | a Bela, assistente do SDR | balão à direita, com selo "IA" |
| Nota interna | a IA ao transferir, ou a equipe | caixa de largura inteira, invisível para o cliente: amarela (equipe), azul (transferência) ou âmbar (Bela) |
| Evento | o sistema | linha centralizada, como "Ingrid aceitou o atendimento" |

Só mensagens de cliente, atendente e IA contam como atividade. Notas e eventos não alteram a prévia nem o horário da última mensagem.

**Bela.** A IA de atendimento. Atua só em etapas atendidas pela IA, como SDR, qualificando o lead e entregando-o à equipe com uma nota de resumo. Não fecha conversa nem escreve em conversa que está com um humano. Detalhes e limites em `docs/ecossistema.md`.

**Nota interna da equipe.** Recado que a equipe escreve pelo campo de mensagem, no modo nota, em conversa aberta. Aparece em amarelo, só a equipe vê, não conta como resposta ao cliente e não vai para o WhatsApp.

**Nota de transferência.** A nota opcional que acompanha uma transferência; aparece em azul logo depois do evento.

**Orientação para a Bela.** A nota da equipe escrita enquanto a conversa está com a Bela (marcada em `meta.for_ai`). Ela segue a orientação na próxima resposta, sem citar que foi orientada, e só naquele atendimento. As outras notas da equipe (escritas depois de assumir a conversa, e as de transferência) a Bela nunca lê, nem se a conversa voltar para ela.

**Pessoas nas etapas.** Cada etapa humana pode ter pessoas ligadas. A ligação só recorta a aba Pendentes de cada um e a lista da janela de transferir; todos continuam vendo e respondendo tudo. Etapa sem ninguém ligado vale para todos.

**Visão por time.** Segunda visão do quadro, com uma coluna por pessoa, "Sem responsável" e a Bela (só para olhar). Arrastar o cartão transfere o atendente.

**Papel.** Conjunto de permissões com um nível. Os quatro papéis de sistema são Atendente (10), Gerente (20), Administrador (30) e Super Admin (40); o administrador pode criar outros na tela **Papéis**. Um usuário pode ter mais de um; vale o nível mais alto. As permissões são fixas no código: excluir registros, gerenciar usuários, ver papéis, gerenciar papéis. Quem não tem a permissão não vê o botão nem o menu. Um usuário só edita, exclui ou atribui papéis a quem está no seu nível ou abaixo, e nunca altera os próprios papéis nem exclui a si mesmo. O Super Admin passa por cima de tudo.

## Onde cada tela entra

- **Atendimento** (`/admin/atendimento`) é o Kanban. Mostra as conversas abertas, agrupadas por etapa. Arrastar move a conversa de etapa; clicar abre o Chat. A visão "Por time" agrupa por atendente, e na visão por etapas há o filtro por pessoa.
- **Chat** (`/admin/chat`) é onde se conversa. A aba **Ativos** lista as conversas abertas do usuário logado. **Pendentes** lista as abertas sem atendente que já saíram da IA. **Fechados** lista as encerradas. Acima da conversa, o bloco **Histórico com este contato** mostra a última conversa anterior na íntegra, o resumo das duas anteriores a ela, e permite expandir qualquer uma e carregar mais.
- **Cadastros** são as telas administrativas de etapas, motivos de fechamento, contatos, conversas e usuários.

## Ciclo de vida de uma conversa

```
                 mensagem do cliente
                        │
                        ▼
              ┌───────────────────┐
              │  com a IA (SDR)   │
              └───────────────────┘
          IA transfere │        │ atendente clica
          com resumo   │        │ "Iniciar atendimento"
                       ▼        ▼
              ┌───────────┐  ┌───────────────────┐
              │ pendente  │─►│   com atendente   │
              └───────────┘  └───────────────────┘
                 ▲   aceitar,      │   ▲   transferir
                 │   responder     │   │   (troca o atendente)
                 └── retornar ─────┘   │
                                       │ fechar (motivo + resumo)
                                       ▼
              ┌────────────────────────────────┐
              │     fechada (definitivo)       │
              └────────────────────────────────┘
                 cliente escreve de novo → nova conversa em SDR
                 equipe clica "Reabrir"  → nova conversa pendente
```

Regras que valem em todas as transições:

- Cada operação trava a linha da conversa no banco. Se dois atendentes aceitam a mesma conversa ao mesmo tempo, o segundo recebe um aviso.
- Responder uma conversa pendente a aceita automaticamente para quem respondeu.
- Fechar exige motivo e resumo. A IA sugere o resumo (Claude Haiku, quando há chave configurada) e o atendente edita. Reabrir, pela equipe, abre uma conversa nova, pendente na primeira etapa humana; mensagem nova do cliente abre uma conversa nova na etapa da IA. A conversa fechada nunca muda.
- Enquanto a conversa está com a IA, o campo de envio fica escondido. Para falar com o cliente, o atendente clica em "Iniciar atendimento", e a conversa vai para a etapa que recebe as transferências da IA (campo `stages.receives_ai_handoff`, hoje ATENDIMENTO; sem etapa marcada e ativa, a primeira etapa humana ativa).
- Toda transição grava um evento no histórico, com o nome de quem agiu.

As regras vivem em `app/Actions/Atendimento/`, uma classe por operação. São elas que a API para o n8n vai chamar na próxima fase.

## Simulação

Uma simulação é um teste da Bela feito por alguém da equipe, pelo "Simulador da Bela" (`/admin/simulador`), passando pelo mesmo workflow do n8n e pelo mesmo prompt do WhatsApp. Cada simulação tem uma conversa (`is_simulation`) e um contato sintéticos, e um registro em `simulations` com o modo (lead novo ou cliente da casa, com o telefone real só em `simulations.phone`), quem testou e o desfecho.

- **Invisível à operação:** o Kanban, o Chat, o sino, o histórico do contato, a busca e `bela:close-silent` não enxergam conversas nem contatos de simulação (escopo global `NotSimulated` em `Conversation`; `Contact::real()`). A API do n8n as atende normalmente, e a Bela recebe o contexto do telefone real.
- **Sem avisos à equipe:** mensagem, transferência e fechamento de uma simulação não geram som, notificação nem contador.
- **Desfechos:** `handoff` (a Bela transferiu), `closed` (a Bela fechou) e `abandoned` (sem atividade há 2 horas, por `bela:abandon-simulations`, ou "Encerrar teste"). Terminada, a simulação não aceita mais mensagens.
- **Avaliação:** só quem testou diz se a Bela se comportou bem ou não (`ok`/`wrong`), com comentário opcional.
- **Histórico para a gestão:** o Resource "Simulações" (`/admin/simulacoes`) lista todas, para todos os usuários, com a transcrição e três números.

## Envio pelo WhatsApp

A resposta que a equipe escreve no Chat sai pelo WhatsApp, direto do Lara Atende para a Cloud API da Meta, por um job em fila (`whatsapp`). A Bela continua enviando pelo n8n.

- **Número da conversa.** A empresa tem mais de um número (`whatsapp_numbers`), todos atendidos pela Bela e pela equipe. A conversa é do número pelo qual o cliente escreveu por último; sem número, sai pelo padrão (`Conversation::sendingNumber()`). Continua existindo uma só conversa aberta por contato.
- **Janela de 24 horas.** A Meta só aceita texto livre até 24 horas depois da última mensagem do cliente (`last_inbound_at`). Fora dela, só uma **mensagem de retomada**: um modelo aprovado na Meta e cadastrado no painel (`whatsapp_templates`).
- **Situação de entrega** de cada mensagem da equipe (`delivery_status`): enviando, enviada, entregue, lida ou falhou, com o motivo em português. Os avisos da Meta chegam pelo mesmo `POST /whatsapp/inbound` e só fazem a situação avançar.
- **Número não cadastrado é recusado:** a conta da Meta tem números de outros produtos, e o que chega por eles não vira lead.
- **Sem token** (`WHATSAPP_TOKEN` vazio, como no ambiente local e nos testes), nada é enviado: a mensagem fica só gravada e o Chat diz isso.
- Simulação, legado e nota interna nunca enviam. A equipe ainda não envia mídia.

## Legado do JetSales

Os atendimentos e as mensagens que a Seu Transfer tinha no JetSales, importados por `legacy:import-jetsales`. Cada atendimento é uma conversa com `is_legacy` verdadeiro: um arquivo, sempre fechado, que guarda a etapa e o responsável mapeados e a situação que tinha no JetSales (`jetsales_status`).

- O escopo global `NotLegacy` esconde o legado de toda consulta. Quadro, Chat, contadores, avisos, Resource de Conversas e comandos nunca o enxergam.
- O legado aparece em dois lugares: no histórico do contato dentro do Chat (cartão roxo "Legado · JetSales", todo o legado do contato, qualquer que seja a data) e no menu Legado, só de leitura, para quem tem a permissão `ver_legado`.
- Cada atendimento conta como uma conversa anterior: o contato é "que retorna" no cartão e para a Bela. A Bela não recebe o texto do legado.
- As mensagens são só texto; mídia vira uma linha como `[Imagem]`. O autor vem da assinatura que o JetSales punha no começo da mensagem.
- Nada no legado pode ser respondido, reaberto, movido ou fechado.
- **Virada:** `legacy:promote-open` tira do legado os atendimentos que estavam abertos (ou pendentes) no JetSales no último backup e tiveram mensagem nos últimos 15 dias (os da etapa LOGISTICA vão todos) e os põe no quadro, na etapa e com o responsável, com as mensagens dentro da conversa e o evento "Atendimento trazido do JetSales". Na etapa da IA entram sem responsável; quem espera resposta entra como não lido. Contato que já tem conversa aberta fica com ela, e o atendimento dele continua no legado. Conversa levada ao quadro nunca mais é tocada pela importação.

## Integração planejada

1. O cliente escreve do WhatsApp dele para o número da empresa, que usa a API oficial da Meta.
2. A Meta entrega a mensagem num webhook do n8n.
3. O n8n registra a mensagem no Lara Atende pela API. A resposta diz se a conversa está com a IA ou com um humano, e o n8n só aciona a Bela no primeiro caso.
4. Respostas de atendentes saem do Laravel direto para a Meta, por fila, sem passar pelo n8n.

Nada disso está construído ainda. Hoje, as mensagens do cliente e da Bela entram apenas pelo `DemoSeeder` e pelos testes. O detalhamento, o que já existe nos sistemas irmãos e as decisões em aberto estão em `docs/ecossistema.md`.
