# Trocar o número da conversa — Design

Data: 2026-11-13
Stack: a do projeto. Base: `dev` com a fase 12 (virada do JetSales), "escolher o número da retomada" e "anexos pela equipe".

> **Estado:** aprovada pelo dono em 2026-11-13. Plano em `docs/superpowers/plans/2026-11-13-trocar-numero-da-conversa.md`. Implementada em `feature/trocar-numero-da-conversa`, mergeada na `dev` e na `main` e enviada em 2026-11-13; deploy do dono pendente.

## Objetivo

Quem atende escolhe por qual número do WhatsApp a conversa continua, a qualquer momento, e o painel mostra se a janela de 24 horas daquele número está aberta. Para isso, a janela passa a ser calculada **por número**, como a Meta faz.

**Por quê.** Desde a virada de 2026-11-12, o número Principal (+55 11 98992-3806) não envia nada: a conta está sem forma de pagamento (erro 131042). A equipe retoma pelo número Campanhas (+55 11 92742-2521), e o cliente responde por ele. Mas, quando o cliente volta a escrever pelo Principal, a conversa passa sozinha para o Principal e as respostas falham. Para voltar ao Campanhas, hoje só existe o atalho "Responder por outro número", que manda **outro modelo**. Isso acontece mesmo quando o cliente escreveu no Campanhas há poucas horas e a janela de lá ainda aceita texto livre. O painel não sabe disso porque guarda uma janela só por conversa e não registra por qual número cada mensagem chegou.

Caso real (print do dono, 2026-11-13): o cliente conversava pelo Campanhas; às 11:12 escreveu "Bom dia" pelo Principal; as duas respostas da equipe falharam; às 11:14 foi preciso mandar outra retomada pelo Campanhas, e a conversa ficou "Fora da janela de 24 h".

## Fora de escopo

- Fixar o número da conversa. Quando o cliente escreve por outro número, a conversa continua passando para ele, como hoje (decisão 2).
- Escolher o número ao iniciar a conversa (continua na janela de retomada).
- Recuperar o número das mensagens recebidas antes desta mudança (decisão 9).
- Mudanças no workflow da Bela, na API do n8n ou no Kanban.
- A forma de pagamento da conta `transferapiofc` (assunto do dono com a Meta).

## Decisões

### Do dono (2026-11-13)

1. **Um botão na faixa do número troca o número da conversa**, listando os números ativos com a situação da janela de cada um.
2. **A troca é manual e não fixa.** Se o cliente escrever de novo pelo Principal, a conversa passa para o Principal, como hoje, e o atendente troca de novo à mão.
3. **A janela de 24 horas é por número.** Ao trocar para um número em que o cliente escreveu há menos de 24 horas, a equipe responde em texto livre na hora, sem modelo.

### Minhas (o dono pode mudar)

4. **Cada mensagem recebida pelo WhatsApp grava o número por onde chegou**, numa coluna nova `messages.whatsapp_number_id` (nula, chave estrangeira para `whatsapp_numbers`, `nullOnDelete`). Mensagens da equipe, da Bela, eventos, simulação e legado ficam nulas.
5. **`conversations.last_inbound_at` passa a significar "última mensagem do cliente no número atual da conversa".** `whatsappWindowOpen()`, `whatsappWindowEndsAt()`, `ChecksWhatsappDelivery` e o envio da Bela continuam lendo essa coluna, sem mudança. Quem troca o número recalcula a coluna.
6. **A janela de um número é a do contato, não só a da conversa.** Conta a última mensagem recebida do contato por aquele número em qualquer conversa dele, porque a Meta conta por contato e número. Na prática, quase sempre é a conversa atual.
7. **A troca manual não toma a conversa.** O responsável e a etapa não mudam. Quem tomar a conversa é a próxima resposta, como já acontece.
8. **A retomada passa a usar a mesma regra.** Hoje, `SendTemplateMessage` zera `last_inbound_at` quando o modelo sai por outro número. Passa a gravar a janela daquele número (decisão 6). O modelo sai do mesmo jeito; a diferença é que, se a janela de lá já estiver aberta, a conversa segue em texto livre sem esperar a resposta do cliente.
9. **Sem recuperação do passado.** As mensagens recebidas antes do deploy ficam sem número. Até o cliente escrever de novo, a troca para um número diferente do atual aparece como "Fora da janela" e exige retomada, como hoje. Reconstruir o passado pelos eventos "Cliente passou a escrever pelo número…" exigiria casar texto de evento com rótulo de número; o ganho é de no máximo 24 horas.
10. **O botão aparece quando:** a conversa aceita mensagens, não é simulação, o WhatsApp está configurado (`whatsappState` diferente de `off` e `no_number`) e existe pelo menos um número ativo além do número atual. O botão aparece com a janela aberta e com a janela fechada.
11. **Nenhuma permissão nova.** Pode trocar quem pode responder a conversa no Chat.
12. **O atalho "Responder por outro número" continua.** Ele serve para quando a janela do outro número está fechada. A janela de troca diz isso: "Fora da janela: envie uma mensagem de retomada depois de trocar".

## Como fica

### Na tela (Chat)

Na faixa abaixo do cabeçalho (`data-whatsapp-bar`), ao lado de "Campanhas · +55 (11) 92742-2521", entra o link pequeno **"Trocar número"** (mesmo estilo do "Responder por outro número"). Ele abre uma janela:

- Título: "Trocar o número da conversa"
- Texto: "As próximas mensagens da equipe saem pelo número escolhido. Se o cliente escrever por outro número, a conversa passa para ele."
- Campo **"Número"** (rádio), um item por número ativo diferente do atual, com o rótulo "Campanhas · +55 (11) 92742-2521" e a descrição:
  - janela aberta: "Janela aberta até 13/11 15:40" (horário de São Paulo, `LocalTime`);
  - janela fechada ou sem registro: "Fora da janela: envie uma mensagem de retomada depois de trocar".
  - janela fechada e o número sem modelo ativo: o item aparece desabilitado, com a descrição "Fora da janela e sem mensagem de retomada cadastrada". Sem isso, a conversa ficaria presa num número que não consegue falar com o cliente. A Action recusa o mesmo caso: "Este número não tem como falar com o cliente agora".
- Vem marcado o primeiro número com a janela aberta. Se nenhum tiver, vem marcado o primeiro da lista, em ordem de rótulo.
- Botão "Trocar".

Depois da troca, a faixa mostra o número novo e a situação da janela dele. No histórico entra o evento "{Nome} passou a conversa para o número {rótulo} ({telefone})". Se a janela estiver fechada, aparecem a faixa vermelha e o botão de retomada, como hoje. No celular é a mesma faixa e a mesma janela, com um markup só.

### Regras

**Novo método no model** `Conversation::lastInboundAtOn(WhatsappNumber $number): ?CarbonImmutable`. Devolve o `max(created_at)` das mensagens do tipo recebida (`MessageType::Inbound`) com aquele `whatsapp_number_id`, em todas as conversas do contato. É a mesma data que `WhatsappBackfill` usa. As conversas entram com `withLegacy()`, mas o legado não tem número e por isso não conta.

**Nova Action** `App\Actions\Atendimento\SwitchConversationNumber::handle(Conversation $conversation, User $user, WhatsappNumber $number): void`. Roda em `DB::transaction` com `LocksConversation`. Recusa com `ConversationActionNotAllowed` quando:

- o WhatsApp não está configurado: "WhatsApp não configurado neste ambiente";
- a conversa não aceita mensagens: "Esta conversa não aceita mensagens";
- é simulação: "Simulações não enviam mensagens pelo WhatsApp";
- o número está desativado: "Este número está desativado";
- o número já é o da conversa (`sendingNumber()`): "A conversa já está neste número".

Se nada disso se aplica, grava na conversa `whatsapp_number_id = número` e `last_inbound_at = lastInboundAtOn(número)` (que pode ser nulo) e registra o mesmo evento que a retomada por outro número já grava: "{Nome} passou a conversa para o número {rótulo} ({telefone})". O aviso de tempo real sai pelo observer, sem nada à mão.

**`ReceiveWhatsappMessage` / `RecordInboundMessage`:** a mensagem recebida grava `whatsapp_number_id` do número da entrada (`$number`). Quando a entrada chega sem `phone_number_id` reconhecido, grava nulo, e essa mensagem não abre a janela de nenhum número. Isso não acontece com as entradas reais da Meta. O resto não muda: `last_inbound_at = now()` e a conversa passa para o número do cliente, com o evento de hoje.

**`SendTemplateMessage`:** na troca de número, `last_inbound_at` passa de `null` para `lastInboundAtOn($number)` (decisão 8). O resto não muda.

**Componente** `ConversationThread`: nova ação `switchNumberAction` (link, `Size::ExtraSmall`), chamando a Action por `perform()`. O handler recebe o id do número e consulta com `findOrFail` entre os números ativos. Ao terminar, mostra a notificação "Conversa passada para o número {rótulo}".

### Banco

Uma migration: `messages.whatsapp_number_id`, nullable, `foreignId()->constrained('whatsapp_numbers')->nullOnDelete()`. Fica sem índice próprio: a consulta da decisão 6 filtra pelas conversas do contato, que já usam o índice `(conversation_id, id)`. Também fica sem backfill (decisão 9). `Message` ganha o campo no `#[Fillable]`, o `@property` e a relação `whatsappNumber()`.

## Testes

- `SwitchConversationNumber`: troca o número, grava o evento e recalcula a janela nos três casos: aberta (o cliente escreveu por aquele número há 2 h), fechada (há 30 h) e sem registro (nula). Também: conta mensagem de outra conversa do mesmo contato; ignora mensagem recebida por outro número; cada pré-condição violada lança e não muda nada; não muda o responsável nem a etapa.
- `ReceiveWhatsappMessage`: a mensagem recebida guarda o número da entrada.
- `SendTemplateMessage`: retomada por outro número com o cliente tendo escrito ali há 2 h deixa a janela aberta; sem registro, continua fechada (atualizar o teste que hoje espera `null`).
- Chat (Livewire): o link aparece com dois números ativos e some com um só, em simulação e sem WhatsApp configurado; a janela lista só os outros números ativos, com a descrição da janela de cada um; trocar para um número com a janela aberta libera o campo de texto livre; trocar para um com a janela fechada mostra a faixa de retomada.
- Cenário do print: o cliente escreve pelo Campanhas, depois pelo Principal (a conversa vai para o Principal), e o atendente troca para o Campanhas. A janela fica aberta e `SendAgentMessage` sai pelo Campanhas.

## Critérios de conclusão

- Os três portões verdes (suíte, PHPStan nível 7, Pint) e `npm run build` se mudou classe Tailwind.
- O roteiro do dono em `docs/envio-whatsapp.md` ganha o passo "trocar o número da conversa". Deploy: `php artisan migrate --force`, sem `.env` novo.
- Nota no `CLAUDE.md` (padrão do envio): "a conversa troca de número por `SwitchConversationNumber`; a janela é por número (`messages.whatsapp_number_id`)".
