# Escolher o número da retomada — Design

Data: 2026-11-12
Stack: a do projeto. Base: fases 1 a 12 na `main` e em produção (envio pela equipe desde 2026-11-11; virada do JetSales feita em 2026-11-12).

> **Estado:** aprovada pelo dono em 2026-11-12. Plano em `docs/superpowers/plans/2026-11-12-escolher-numero-da-retomada.md`. Implementada em `feature/escolher-numero-da-retomada`, mergeada na `dev` e na `main` e enviada em 2026-11-12; deploy do dono pendente.

## Objetivo

Quem atende escolhe por qual número do WhatsApp sai a mensagem de retomada (o modelo aprovado na Meta), em vez de ela sair sempre pelo número da conversa.

**Por quê.** Desde a virada de 2026-11-12, a conta do número antigo (Principal, +55 11 98992-3806) está sem forma de pagamento e não envia modelos; só responde dentro da janela de 24 horas. O número Campanhas (+55 11 92742-2521) envia modelos normalmente. Hoje a conversa levada do JetSales ao quadro, e a iniciada pela equipe, saem pelo número padrão (o Principal), e a tela só oferece os modelos dele: 258 atendimentos do quadro estão fora da janela e não podem ser retomados. O time precisa poder retomar pelo Campanhas agora, e a escolha continua útil depois (campanhas, um número com problema na Meta).

## Fora de escopo

- Escolher o número para texto livre dentro da janela (a janela é de um número só: o que o cliente usou).
- Escolher o número ao abrir a conversa, antes da primeira mensagem (ver "Iniciar conversa").
- Restringir a escolha por papel, por etapa ou por pessoa; número preferido por atendente.
- Devolver a conversa ao número anterior por um botão. Ela volta sozinha quando o cliente escreve para aquele número (comportamento que já existe).
- A forma de pagamento e a moeda da conta `transferapiofc` (assunto da Meta, do dono).
- Qualquer mudança no workflow da Bela ou na API do n8n.

## Decisões

### Do dono (2026-11-12)

1. **Quem atende escolhe o número na hora de retomar.** Sem configuração prévia por conversa.
2. **A conversa passa a acontecer pelo número escolhido.** As próximas mensagens da equipe saem por ele. Só volta ao número anterior se o cliente escrever de novo para aquele número, como já acontece hoje quando o cliente troca de número.

### Minhas (o dono pode mudar)

3. **A escolha fica na própria janela "Mensagem de retomada"** do Chat, como primeiro campo, "Enviar pelo número". Não há tela nova.
4. **O campo só aparece quando há mais de um número ativo com modelo ativo.** Com um só, a janela fica como é hoje.
5. **Vem marcado o número da conversa** (`sendingNumber()`), se ele tiver modelo ativo; senão, o primeiro número ativo com modelo, em ordem de nome. O time troca à mão. Não escondo o Principal: a tela não sabe que a conta dele está sem pagamento, e esconder exigiria um cadastro a mais; se o modelo for por ele, falha como hoje e a pessoa manda de novo por outro.
6. **Qualquer pessoa que pode responder a conversa pode escolher o número.** Nenhuma permissão nova.
7. **Trocar de número fecha a janela de 24 horas da conversa.** A janela da Meta vale por número: o cliente ainda não escreveu para o número novo. A conversa fica "fora da janela" até ele responder ali.
8. **A troca fica registrada na conversa**, como evento: `{Nome} passou a conversa para o número {rótulo} ({telefone})`.
9. **O aviso de troca aparece sempre que o modelo vai sair por um número diferente do da conversa**, com o nome e o telefone do número, mesmo quando o campo "Enviar pelo número" está escondido (só um número tem modelo, e não é o da conversa). Ninguém troca a conversa de número sem ver.
10. **Conversa sem nenhum número de envio continua bloqueada.** Se o número da conversa está inativo e não há número padrão ativo, a tela segue mostrando "Cadastre um número do WhatsApp para responder", como hoje, mesmo que outro número ativo tenha modelo. É um canto raro (sempre há um padrão) e fica travado por um teste.
11. **"Tentar de novo" não troca a conversa de número.** Reenvia a mesma mensagem pelo número guardado nela. Mensagem de modelo anterior a esta mudança não tem número guardado e segue pelo número atual da conversa, como hoje.
12. **O modelo sai sempre pelo número a que pertence**, mesmo que a conversa mude de número entre a gravação e o envio (o cliente escreveu para outro número nesse meio segundo) e em "Tentar de novo".

## Como fica

### Na tela (Chat, conversa fora da janela)

A faixa vermelha "Fora da janela de 24 horas…" e o botão que abre a janela de retomada continuam. O botão aparece quando **algum número ativo** tem modelo ativo (hoje: quando o número da conversa tem). O texto "Nenhum modelo de mensagem cadastrado para este número" vira "Nenhum modelo de mensagem cadastrado" e só aparece quando nenhum número ativo tem modelo.

Na janela de retomada, de cima para baixo:

1. **Enviar pelo número** (novo): um botão por número, com rótulo e telefone, por exemplo `Principal · +55 (11) 98992-3806` e `Campanhas · +55 (11) 92742-2521`. Aparece conforme a decisão 4.
2. **Categoria** (Utilidade / Marketing, com o aviso de custo no Marketing): como hoje, mas mostrando os modelos do número marcado. Ao trocar de número, a categoria volta para a padrão daquele número (Utilidade, ou Marketing se ele só tiver Marketing) e o primeiro modelo fica marcado.
3. **Modelo**: os textos como o cliente vai receber, do número e da categoria marcados.

Quando o modelo vai sair por um número diferente do número atual da conversa, uma linha de aviso no topo da janela (sob o campo, quando ele aparece): "A conversa passa a acontecer pelo número {rótulo} ({telefone}). O cliente vai receber a mensagem de um número diferente do que ele usou." (decisão 9).

Depois do envio, a faixa abaixo do cabeçalho da conversa mostra o número novo, e a linha de evento aparece na conversa. No celular é a mesma janela, com os mesmos campos empilhados (regra de um markup só).

### Iniciar conversa

Nada muda em `StartConversationWithContact`: a conversa nova abre sem número, fora da janela, e a primeira mensagem é uma retomada. É nessa mesma janela que a pessoa escolhe o número. Assim, "iniciar conversa por outro número" já fica atendido sem um segundo lugar para escolher.

### Regras (Action `SendTemplateMessage`)

A assinatura não muda: `handle(Conversation, User, WhatsappTemplate)`. O número é o do modelo.

- Sai a recusa "Este modelo não é do número desta conversa".
- Entra: o número do modelo precisa estar ativo, senão `ConversationActionNotAllowed('O número deste modelo está desativado')`.
- As outras pré-condições ficam como estão (WhatsApp configurado, conversa aceita mensagens, não é simulação, modelo ativo, existe número de envio).
- Se o número do modelo é diferente de `sendingNumber()` da conversa, na mesma transação e com a linha travada:
  - `whatsapp_number_id` da conversa passa a ser o do modelo;
  - `last_inbound_at` vira `null` (decisão 7);
  - grava o evento da decisão 8.
- Se é o mesmo número, nada disso acontece: o comportamento é o de hoje, inclusive para conversa sem número próprio que sai pelo padrão (ela continua sem número próprio).
- A mensagem gravada guarda o número em `meta.template.whatsapp_number_id`.

### Entrega (`DeliverWhatsappMessage`)

Para mensagem de modelo com `meta.template.whatsapp_number_id`, o job envia pelo número guardado, se ele ainda estiver ativo; se foi desativado, a mensagem falha com o motivo que já existe para "sem número ativo". Mensagem de modelo antiga, sem esse campo, e texto livre seguem por `sendingNumber()`, como hoje.

### O que não muda

- A entrada do WhatsApp: a conversa continua indo para o número pelo qual o cliente escreveu por último, com o evento "Cliente passou a escrever pelo número…".
- Texto livre, janela, situação de entrega, `RetryMessageDelivery` (reenvia a mesma mensagem; com a regra da entrega, pelo número do modelo).
- A Bela: conversa na etapa da IA não aceita mensagem da equipe, nem retomada (`isWritable()`); é preciso "Iniciar atendimento" antes, como hoje. O workflow continua enviando pelo número que a consulta da conversa devolve.

### Ajuste de 2026-11-12, à noite: responder por outro número com a janela aberta

Pedido do dono depois do primeiro uso: o número antigo passou a recusar também texto livre dentro da janela ("Problema de pagamento na conta do WhatsApp"), e com a janela aberta a tela só mostrava o campo de texto, sem caminho para o outro número.

- Na faixa do número, quando a janela está aberta e **outro** número ativo tem modelo ativo, aparece o atalho "Responder por outro número" (ação `sendTemplateByOtherNumber`).
- Abre a mesma janela de retomada, com o título "Responder por outro número", sem o número da conversa entre as opções; com um só outro número, o campo fica escondido e o aviso de troca aparece.
- Envia mesmo com a janela aberta (a recusa "O cliente acabou de escrever" vale só para a janela de retomada comum). O efeito é o da decisão 7: a conversa passa para o outro número e a janela fecha até o cliente responder ali.
- Nenhuma mudança na Action, no job nem no modelo de dados.

## Modelo de dados

Sem migration. Usa `conversations.whatsapp_number_id`, `conversations.last_inbound_at` e o `meta` da mensagem.

## Testes

Suíte da Action (`SendTemplateMessage`), acrescentando:

- modelo de outro número ativo: a conversa passa para ele, a janela fecha, o evento é gravado com quem enviou, a mensagem guarda o número e o job é despachado;
- modelo do mesmo número: nenhum evento, `whatsapp_number_id` e `last_inbound_at` intactos (inclusive conversa sem número próprio com modelo do padrão);
- modelo de número desativado: recusa, nada gravado;
- as recusas que já existem continuam cobertas.

Job de entrega:

- modelo com número guardado sai por ele mesmo que a conversa já esteja em outro número;
- número guardado desativado: falha com o motivo de sem número ativo;
- "Tentar de novo" num modelo com número guardado: sai por ele, sem mudar o número da conversa nem gravar evento;
- modelo sem número guardado e texto livre: por `sendingNumber()`.

Componente do Chat (Livewire):

- com dois números com modelo, o campo aparece, vem marcado o número da conversa, e trocar o número troca os modelos listados;
- com um número só, o campo não aparece;
- conversa cujo número não tem modelo, mas um único outro tem: o botão de retomada aparece, o campo fica escondido e o aviso de troca aparece com o nome desse número;
- conversa cujo número não tem modelo, mas dois outros têm: o campo aparece com o primeiro em ordem de nome marcado, e o aviso de troca;
- conversa sem número de envio (número próprio inativo e nenhum padrão ativo): segue o aviso "Cadastre um número…", sem botão, mesmo com modelo em outro número;
- nenhum número com modelo: o aviso sem botão;
- enviar por outro número chama a Action e a faixa do cabeçalho passa a mostrar o número novo.

Entrada do WhatsApp: depois de uma retomada por outro número, a resposta do cliente por esse número abre a janela sem evento de troca; a resposta pelo número anterior devolve a conversa a ele, com o evento que já existe.

## Critérios de conclusão

- Numa conversa do quadro fora da janela, com o Principal como padrão, a pessoa abre a retomada, marca Campanhas, envia, e o cliente recebe pelo Campanhas; a conversa mostra o Campanhas na faixa e o evento da troca.
- O cliente responde pelo Campanhas e a conversa segue em texto livre por ele.
- O cliente escreve para o Principal e a conversa volta para ele.
- Com um número só cadastrado, a tela é idêntica à de hoje.
- Os três portões verdes; `npm run build` se alguma view ou classe Tailwind mudar.
