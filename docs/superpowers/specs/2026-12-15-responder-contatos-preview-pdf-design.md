# Responder mensagem, contato de agenda e preview de PDF — Design

Data: 2026-12-15
Stack: a do projeto. Base: `dev` em 3da7862 (união de contatos em produção desde 2026-12-11).
Branch: `feature/responder-contatos-preview-pdf`.

> **Estado:** desenho aprovado pelo dono em 2026-12-15 (na conversa). Plano em `docs/superpowers/plans/2026-12-15-responder-contatos-preview-pdf.md`. Implementada na `feature/responder-contatos-preview-pdf`; revisão final feita em 2026-12-15 e correções aplicadas. Mergeada na `dev` e na `main` em 2026-12-15 (main `d281182`), workflow publicado no mesmo dia. Pendente: deploy do dono (ver `docs/estado.md`).

## Objetivo

Três ajustes do Chat, pedidos pelo dono em 2026-12-15, para a equipe trabalhar como no WhatsApp:

1. **Responder uma mensagem.** A equipe escolhe uma mensagem da conversa e responde citando-a; o cliente vê a citação no WhatsApp. Quando o cliente responde citando uma mensagem, o balão dele mostra o trecho citado. Vale também para as mensagens da Bela.
2. **Contato de agenda.** Quando o cliente compartilha um contato da agenda, o Chat mostra um cartão com nome e números, no lugar de "[Mensagem não suportada: contacts]".
3. **Preview de PDF.** A primeira página do PDF aparece como miniatura na fila de anexos (antes de enviar) e no balão (PDF enviado e recebido).

## Fora de escopo

- Citar em nota interna, em retomada por modelo e em mensagem rápida enviada direto pelo "Enviar" do raio.
- A Bela citar mensagens ao responder (ela só passa a **ler** o que o lead citou).
- Citar mensagem sem identificador da Meta: notas, eventos, legado do JetSales, conversas de simulação e mensagens da Bela anteriores a esta fase.
- Situação de entrega (✓✓) das mensagens da Bela: continua como hoje, sem situação. É assunto da spec `2026-11-12-entrega-das-mensagens-da-bela`.
- Reações (continuam ignoradas), encaminhar mensagem, apagar ou editar mensagem.
- Criar contato ou abrir conversa a partir do cartão de contato; enviar contato de agenda pela equipe.
- Recuperar as mensagens já gravadas como "não suportada": o conteúdo não foi guardado.
- Preview de outros documentos (Word, planilha): a equipe só envia PDF e o sistema só guarda PDF recebido.
- Navegar pelas páginas do PDF dentro do Chat: a miniatura é só a primeira página; o clique abre o arquivo, como hoje.
- Miniatura do PDF gerada no servidor (abordagem B, descartada).

## O que não pode acontecer

- Uma mensagem da equipe deixar de sair, ou sair duas vezes, por causa da citação. A citação é um enfeite da entrega: se a Meta não a aceitar, a mensagem sai sem ela.
- Citar mensagem de outra conversa ou de outro contato por um id forjado no navegador.
- E-mail de um contato compartilhado ser colhido como e-mail do cliente (`HarvestEmailsFromConversation` lê o `body` das mensagens do cliente).
- A biblioteca de PDF sair de CDN, ou ser baixada por quem nunca vê um PDF.
- Uma conversa com muitos PDFs baixar todos ao abrir: só o que entra na tela é desenhado.
- O `<img>` dos balões deixar de ser a única imagem da conversa (testes do Chat contam com isso): as miniaturas novas são fundo de `div`, como a miniatura de imagem da fila de anexos.
- Lazy loading: `nunomaduro/essentials` lança. Toda consulta que desenha mensagens carrega a citada junto.
- Regra de negócio em tela: quem valida e grava a citação são as Actions.

## Abordagens

**Citação**

1. **Referência à mensagem citada (escolhida).** Coluna `messages.reply_to_message_id`. O balão lê a citada na hora de desenhar: o trecho acompanha a transcrição do áudio que chega depois, e o clique leva até a original.
2. Cópia do texto citado em `meta`. Descartada: perde o clique e fica desatualizada (áudio citado antes da transcrição).

**Preview do PDF**

1. **Desenhar no navegador com `pdfjs-dist` (escolhida).** Entra no nosso build, carregada só quando há PDF na tela. Nada a instalar na VPS, nada novo no S3 nem no banco (só uma rota nova que entrega o PDF pela aplicação); vale para os PDFs antigos.
2. Miniatura gerada no servidor e guardada no S3. Descartada: pede Ghostscript ou Imagick na VPS e no Sail, job, coluna e uma rodada para os PDFs antigos.

**Contato de agenda:** um caminho só, um tipo novo de mensagem (`MessageKind::Contacts`) com os dados em `meta`.

## Parte 1 — Responder uma mensagem

### Modelo de dados

Migration nova (só para frente):

- `messages.reply_to_message_id`: `foreignId` nulo para `messages`, `nullOnDelete`, com índice.

`Message`: `reply_to_message_id` no `#[Fillable]` e no PHPDoc; relação `replyTo(): BelongsTo` (a própria `Message`). Como os models são estritos, quem cria mensagem lida na mesma requisição passa a coluna explicitamente (os `create` existentes listam todas as colunas; acrescentar `'reply_to_message_id' => null` onde for o caso).

`Message::isQuotable(): bool`: tipo `Inbound`, `Outbound` ou `Ai`, com `wamid` preenchido. É a única definição de "dá para citar".

`App\Support\MessageQuote` (classe pequena, sem banco): dado uma `Message`, entrega `author` e `excerpt` para o trecho.

- `author`: mensagem do cliente → nome do contato; da equipe ou da Bela → `sender_name`.
- `excerpt` por tipo: texto → o `body` em uma linha, até 140 caracteres com reticências; imagem → "Imagem" mais a legenda quando há; áudio → "Áudio" mais a transcrição quando pronta; documento → "Documento: nome-do-arquivo"; contato → o `body` ("Contato: Fulano"); figurinha e localização → o `body`.

### Cliente cita (recebimento)

- `InboundWhatsappMessage` ganha `replyToWamid` (`?string`), lido de `context.id` do item da Meta. `context` sem `id` (mensagem encaminhada traz só `forwarded`) dá nulo. O `value` chega do n8n sem alteração, então nada muda no workflow para isto.
- `RecordInboundMessage` resolve a citada: `Message` com esse `wamid` cuja conversa é **do mesmo contato** (a atual ou uma anterior). Achou → grava `reply_to_message_id`. Não achou (legado, Bela antiga, mensagem de outro sistema) → grava a mensagem normal, sem citação. Nunca falha por causa disso.
- A resposta do cliente a um botão de modelo (`type: button`) também traz `context.id`: passa pela mesma regra e mostra o modelo citado.

### Equipe cita (envio)

- `SendAgentMessage::handle($conversation, $user, $body, ?int $replyToMessageId = null)`.
- `SendAgentMedia::handle(...)` e o caminho do áudio ganham o mesmo parâmetro opcional; com vários arquivos, a citação vai só na **primeira** mensagem. `handleStored` (mensagem rápida) não cita.
- Validação, dentro da transação e com a conversa travada: a citada existe, é **desta conversa** e `isQuotable()`. Senão, `ConversationActionNotAllowed('Não é possível responder a esta mensagem.')`, e nada é gravado.
- `RecordsTeamMessage::recordTeamMessage` recebe o id e grava a coluna.
- `WhatsappCloudApi::sendText` e `sendMedia` ganham `?string $replyToWamid = null` no fim; a implementação da Graph acrescenta `context: { message_id: <wamid> }` ao corpo quando vem. O fake de `tests/Support` guarda o valor para os testes; a implementação "não configurada" não muda de comportamento.
- `DeliverWhatsappMessage` carrega `replyTo` e passa `replyTo?->wamid`. "Tentar de novo" (`RetryMessageDelivery`) mantém a citação, porque ela está na coluna. Modelo (`sendTemplate`) nunca leva citação.
- O nome em negrito na primeira linha do texto continua como hoje.
- **Citação que a Meta não aceita (decisão minha):** pelo que a documentação da Meta descreve, ela ignora a citação quando a mensagem citada tem mais de 30 dias ou não é daquela conversa com aquele número (por exemplo, depois de "Trocar número"), e a mensagem sai normal, sem o trecho. Isso não foi conferido para todos os casos, então a entrega não depende disso: quando um envio **com citação** é **recusado de forma confirmada** pela Meta (`WhatsappSendFailed` que não é `transient` nem `unconfirmed`, ou seja, a Meta respondeu com erro e a mensagem com certeza não saiu), o job tenta **uma vez, na mesma execução, sem a citação**. Deu certo: mensagem enviada, com `meta.delivery.reply_dropped = true`. Falhou de novo: vale o motivo da segunda tentativa, como hoje. Falha `transient` ou `unconfirmed` segue exatamente o caminho de hoje (nunca reenvia o que pode ter saído). A coluna `reply_to_message_id` não é apagada: o painel continua mostrando a que a pessoa respondeu; "Tentar de novo" de uma mensagem com `reply_dropped` já sai sem citação. Não há regra a mais por número.

### Bela

- `AiMessageRequest` aceita `wamid` opcional (`nullable`, `string`, `max:100`). `RecordAiMessage::handle($conversation, $body, $aiName, ?string $wamid = null)` grava.
- **Repetição sem duplicar (decisão minha):** o nó "Gravar resposta" repete até 3 vezes. Com `wamid`, se já existe mensagem com ele nesta conversa, a Action devolve a existente e a API responde 200 com o mesmo corpo, sem gravar outra nem contar atividade de novo. `wamid` que já existe em outra conversa: grava a mensagem sem `wamid` (nunca quebra a gravação da resposta da Bela, o lead já a recebeu).
- `RecordWhatsappStatuses` já ignora mensagem sem `delivery_status`; as da Bela continuam sem situação. Um teste novo fixa isso.
- `MessageResource` (API do n8n) ganha `reply_to`: nulo, ou `{ id, type, author, excerpt }` da citada (pelo `MessageQuote`; `author` aqui é `lead`, `team` ou `ai`). `ConversationStateResource::history` carrega `replyTo` junto; como `history()` também monta as mensagens da conversa anterior em `previous`, o `reply_to` aparece lá do mesmo jeito (o lead que cita um orçamento de uma conversa fechada é o caso em que a citação mais importa), e o "Montar pedido" formata os dois igual. Citação que aponta para nota de alerta ou para mensagem que a Bela não lê não existe (nota não é citável).
- Workflow `Lara-Atende-Bela` (`docs/bela/workflow.json` e `docs/bela/workflow.md`):
  - "Gravar resposta" manda também `wamid`, o `messages[0].id` da resposta de "Enviar WhatsApp" (vazio ou ausente quando não houver; o Lara Atende aceita os dois).
  - "Montar pedido": linha do histórico com citação vira `[dd/mm hh:mm] Lead (respondendo a "<trecho>" de <Bela|Equipe|Lead>): texto`. Sem `reply_to` (API antiga), a linha fica como hoje.
  - `docs/bela/prompt.md`: uma frase na seção que explica o histórico, dizendo o que significa "respondendo a". Os dois títulos de corte continuam aparecendo uma vez só.
- Ordem de publicação livre: a API antiga ignora o campo `wamid` e o workflow novo tolera a falta de `reply_to`. Publicação pelo `bela:publish-workflow` (só o workflow `Lara-Atende-Bela`), depois dos testes, com o aviso ao dono.
- Simulador: as conversas simuladas não têm `wamid`; nada muda lá.

### Tela (Chat)

Balão com citação (`data-reply-quote`), dentro do balão, acima do conteúdo:

```
┌──────────────────────────────────────┐
│ ▌ Maria Souza                        │
│ ▌ Vocês fazem transfer de Guarulhos… │
│ Fazemos sim! Para qual data?   14:02 ✓✓│
└──────────────────────────────────────┘
```

- Barra colorida à esquerda, autor em negrito, trecho em até duas linhas (`line-clamp-2`), tom mais claro que o balão. Parcial novo `livewire.chat.reply-quote`, usado nos balões do cliente, da equipe e da Bela, também nas conversas anteriores (versão compacta e apagada, como o resto do histórico).
- Clique no trecho: se a citada está na tela, rola até ela e pisca o balão por um instante; se não está (mais antiga que o carregado, ou de conversa anterior), nada acontece. Cada balão ganha `id="message-{id}"` para isso.
- Citada apagada (coluna nula) → balão sem trecho.

Botão "Responder" (`data-reply-button`):

- Aparece só em mensagem `isQuotable()`, da conversa atual, e só quando o campo completo de resposta está na tela (conversa aberta, com a equipe, janela aberta, número configurado). Com a Bela, fora da janela ou em conversa fechada, não há botão.
- Computador: seta ao lado do balão, visível ao passar o mouse ou com foco de teclado.
- **Celular (decisão minha, diferente do que eu disse na conversa):** tocar no balão mostra a seta; tocar fora esconde. O toque longo fica livre para copiar texto, que a equipe usa. Alvo de 44px.
- O clique não vai ao servidor: avisa o campo por evento do navegador (`chat-reply`, com id, autor e trecho lidos de atributos `data-` do balão) e foca o campo.

Campo (`x-chat.composer`, só com `attachments`, ou seja, só o campo completo do Chat):

```
┌ Respondendo a Maria Souza                  ✕ ┐
│ Vocês fazem transfer de Guarulhos para…      │
└──────────────────────────────────────────────┘
[ 😊 📎  Digite uma mensagem…            ⚡ 🎤 ]
```

- Faixa `data-reply-preview` acima do campo (acima da fila de anexos), com X; Esc também cancela quando nenhum painel (emoji, mensagens rápidas) está aberto.
- O id vai ao servidor junto do envio: propriedade `replyingToId` no `ConversationThread` (`?int`), usada por `send`, `sendAttachments` e `sendVoice` e limpa depois de enviar com sucesso; trocar de conversa limpa. A aba "Nota interna" esconde a faixa e a nota não cita; voltando para "Responder", a faixa volta.
- Regra das aspas duplas dentro do `x-data` do campo continua valendo (o `QuickMessagesViewTest` confere).
- `ConversationThread::messages`, `previousMessages` e o que mais desenha balões carregam `replyTo` (e o contato da conversa já está à mão para o nome).

### Testes

- `InboundWhatsappMessageTest`: `context.id` vira `replyToWamid`; `context` só com `forwarded` dá nulo.
- `RecordInboundMessage`/`ReceiveWhatsappMessageTest`: citada da mesma conversa; de conversa anterior do mesmo contato; `wamid` desconhecido; `wamid` de mensagem de **outro contato** (não liga).
- `SendAgentMessage` e `SendAgentMedia`: grava a coluna; recusa citada de outra conversa, nota, evento e mensagem sem `wamid`; com vários arquivos só a primeira cita; nada gravado na recusa.
- `DeliverWhatsappMessage`: o fake recebe o `wamid` da citada em texto, mídia e áudio; modelo não leva; nova tentativa mantém. Recusa confirmada de envio com citação → segunda chamada sem citação, mensagem enviada e `reply_dropped`; as duas recusadas → falha com o segundo motivo; falha `transient` e `unconfirmed` com citação → uma chamada só, como hoje; recusa de envio sem citação → uma chamada só.
- `GraphWhatsappCloudApi` (Http fake): `context.message_id` no corpo só quando vem.
- API do n8n: `ai-messages` com `wamid` grava; repetido devolve a mesma mensagem (uma só no banco, 200); sem `wamid` como hoje; status da Meta para `wamid` da Bela não muda nada; `history` traz `reply_to`.
- Chat (Livewire): balão com `data-reply-quote`; botão só em mensagem citável e só com o campo completo; `send` com `replyingToId` chama a Action com o id e limpa; modo nota não cita; id forjado de outra conversa vira notificação de recusa.
- Teste de docs do workflow/prompt: "Gravar resposta" manda `wamid`; "Montar pedido" trata `reply_to`; títulos de corte uma vez só.

## Parte 2 — Contato de agenda

### Recebimento

- `MessageKind::Contacts = 'contacts'`, rótulo "Contato"; não baixa mídia. A coluna `messages.kind` é `string(20)`: sem migration.
- `InboundWhatsappMessage::fromMeta`: `type: contacts` traz `contacts` como **lista** no item (o `$payload` de hoje espera objeto; tratar a lista). Para cada contato, guarda em `meta.contacts[]`:
  - `name`: `name.formatted_name`, senão primeiro e último nome, senão "Contato sem nome"; até 150 caracteres;
  - `organization`: `org.company`, quando há; até 150;
  - `phones[]`: `{ phone, label }`, com `phone` do campo `phone` (ou `+wa_id` quando só ele vem) e `label` de `type` (CELL, WORK, HOME…) traduzido quando conhecido ("Celular", "Trabalho", "Casa"), senão omitido;
  - `emails[]`: lista de endereços (`emails[].email`).
  - Tetos (decisão minha): até 10 contatos por mensagem, 10 telefones e 5 e-mails por contato; o que passa é cortado.
- `body`: uma linha por contato, `Contato: Fulano de Tal, +55 (11) 98888-0000, +55 (11) 3333-0000`. **Sem os e-mails** (ficam só em `meta`), para a colheita de e-mails não tomá-los como do cliente. Telefone exibido por `PhoneNormalizer::format` quando normaliza; senão como veio. Sem telefone: `Contato: Fulano de Tal`.
- Lista vazia ou malformada: `body` "[Contato]" e `meta.contacts` vazio; nunca cai em "não suportada".
- O número compartilhado **não** vira contato do Lara Atende nem passa por `Contact::phone`: é só texto dentro da mensagem.
- A Bela lê o `body` como qualquer texto, pelo histórico de hoje; nada a mudar no workflow para isto.
- Lista do Chat, cartão do quadro e aviso de mensagem nova usam o `body`, como hoje.

### Tela

Balão do cliente com um cartão por contato (`data-contact-card`), no parcial `livewire.chat.media-body`:

```
┌─────────────────────────────────┐
│ (👤) Fulano de Tal              │
│      Empresa Exemplo            │
│ ─────────────────────────────── │
│ +55 (11) 98888-0000  Celular ⧉ │
│ +55 (11) 3333-0000   Trabalho ⧉ │
│ fulano@exemplo.com.br         ⧉ │
└─────────────────────────────────┘
```

- O botão ⧉ copia o número (em dígitos com `+`, pronto para colar na busca ou em "Nova conversa") ou o e-mail, e mostra "Copiado" por um instante. Só navegador, nada vai ao servidor.
- Nas conversas anteriores (histórico compacto) aparece só o `body`.
- Como citação, o trecho é o `body` da primeira linha.

### Testes

- `InboundWhatsappMessageTest`: um contato com dois telefones e e-mail; vários contatos; só `wa_id`; sem nome; lista vazia; tetos; `body` sem e-mail.
- `ReceiveWhatsappMessageTest`: grava `kind = contacts` com `meta.contacts`; não despacha download de mídia; não cria `Contact` para o número compartilhado.
- `HarvestEmailsFromConversation`: mensagem de contato com e-mail em `meta` não colhe nada.
- View: cartão com nome, telefones formatados, e-mail e botões de copiar; histórico compacto só com o texto.
- Os testes atuais que usam `contacts` como exemplo de "não suportada" trocam para outro tipo (por exemplo `interactive`).

## Parte 3 — Preview de PDF

### Biblioteca

- `pdfjs-dist` no `package.json`, versão fixa. Entrada nova do Vite `resources/js/chat-pdf.js`, carregada pelo painel junto do gravador e do emoji, pequena: define `window.laraPdf` e só importa a biblioteca (`import()` dinâmico) e o worker (arquivo do próprio build, por `?url`) na primeira miniatura pedida. Nada de CDN, inclusive mapas de caracteres e fontes padrão: a miniatura não precisa deles; se um PDF precisar e ficar sem alguma letra, aceita-se.
- `window.laraPdf.thumbnail(source, { width })`: `source` é um `File`/`Blob` (fila de anexos) ou um endereço (balão). Desenha a página 1 num `canvas` fora da tela, na largura pedida (levando em conta a densidade da tela, com teto de 2x), e devolve `{ url, pages }`, com `url` de um `blob:` JPEG. Libera o documento depois de desenhar. Guarda o resultado num `Map` por endereço (balão), para o redesenho do Livewire não baixar de novo; a fila de anexos libera o `blob:` quando o item sai.
- Falha (PDF com senha, corrompido, rede) rejeita a promessa; quem chama deixa o ícone de hoje. Nunca mostra erro à pessoa.
- Na implementação, conferir a API atual da `pdfjs-dist` na documentação (Context7) antes de escrever.

### Fila de anexos (antes de enviar)

- Item PDF: começa com o ícone vermelho de hoje; pronta a miniatura, o quadradinho passa a mostrar a primeira página (mesmo `div` de fundo das imagens). A linha de baixo passa a "3 páginas · 1,2 MB" (singular "1 página"); sem miniatura, só o tamanho, como hoje.
- O envio não espera a miniatura.

### Balão

- Documento com `media_mime = application/pdf` e arquivo já disponível: acima do nome, uma área `data-pdf-preview` de largura fixa (`w-56`, proporção 4:3, mostrando o topo da primeira página, como no WhatsApp), com `wire:ignore`, fundo cinza e o ícone enquanto carrega. O conjunto inteiro (prévia e nome) é o link que abre o PDF em outra aba, como hoje.
- Só desenha quando a área entra na tela (`x-intersect`, que o Chat já usa).
- **Endereço da prévia (decisão minha):** a rota `media.show` de hoje redireciona para o endereço assinado do S3, e o bucket não tem CORS para o painel, então o `fetch` da biblioteca falharia. A prévia usa uma rota nova do próprio Lara Atende, `media.preview` (`GET /media/{message}/preview`, middleware `auth`, como a `media.show`), que entrega o arquivo pela aplicação, no molde do `QuickMessageImageController`: só mensagem com mídia, do tipo documento e `media_mime = application/pdf` (senão 404), `Cache-Control: private, max-age=86400` para o navegador não baixar de novo. O link que abre o PDF continua sendo `media.show`. É o padrão de upload do `CLAUDE.md` ("a prévia aponta para uma rota do próprio Lara Atende"). Custo: até 10 MB por PDF passam pelo PHP na primeira vez que cada pessoa vê aquele balão.
- Vale para PDF do cliente e da equipe, no computador e no celular. Nas conversas anteriores (histórico compacto) continua só o link.
- PDF "recebendo…" ou que não baixou continua com o texto de hoje.

### Testes

- Rota `media.preview`: entrega o PDF com login; 404 para imagem, áudio, documento sem arquivo e mensagem inexistente; visitante sem login é mandado ao login.
- View: balão de PDF com `data-pdf-preview` e o endereço de `media.preview`; documento que não é PDF sem a área; histórico compacto sem a área; nenhuma `<img>` nova.
- `ChatPdfScriptTest`, no molde do `ChatEmojiScriptTest` (confere pelo texto do script): `import()` dinâmico, worker do build, nenhum endereço de CDN, cache por endereço.
- `vite.config.js` com a entrada nova e o painel carregando-a (teste do provider, como o do emoji).
- Conferência no navegador sem interface (puppeteer, receita da memória do projeto), sem clicar em botão de ação de conversa: miniatura na fila ao escolher um PDF de exemplo inventado e no balão de um PDF já existente no banco local.

## Documentação

- `CLAUDE.md`: um item em "Padrões adotados" para cada parte (citação, contato de agenda, preview de PDF) e a retirada do que deixou de ser fora de escopo.
- `docs/envio-whatsapp.md`: `context.message_id` no envio.
- `docs/bela/workflow.md`, `workflow.json`, `prompt.md`: como acima.
- `docs/estado.md`: a fase, o que o dono confere e o deploy.

## Deploy (o dono roda)

- `migrate` (uma coluna nova), `npm run build`, reinício das filas. Nenhuma variável nova no `.env`, nada a instalar na VPS.
- Workflow publicado no n8n por mim, do ambiente local, com a chave que o dono passou em 2026-12-15.

## Critérios de conclusão

- Os três portões verdes (`sail test --compact`, PHPStan nível 7, Pint).
- Equipe responde citando texto, imagem, áudio e mensagem da Bela nova; o cliente vê a citação no WhatsApp (teste do dono em produção).
- Cliente cita mensagem nossa e o balão mostra o trecho.
- Contato de agenda chega como cartão, com copiar funcionando.
- PDF mostra a primeira página na fila de anexos e no balão; PDF com senha continua abrindo pelo link.
- Revisão fresca do código antes de declarar pronto.

## Decisões minhas para o dono conferir

1. No celular, tocar no balão mostra a seta de responder (eu tinha dito toque longo; o toque longo fica para copiar texto).
2. Citação que a Meta não aceita (mais de 30 dias, ou depois de trocar o número da conversa) sai como mensagem normal, sem aviso à equipe; se a Meta recusar o envio por causa dela, o sistema reenvia na hora sem a citação. No painel a citação continua aparecendo.
3. A gravação da resposta da Bela passa a não duplicar quando o n8n repete o envio do mesmo identificador.
4. Os e-mails de um contato compartilhado aparecem no cartão, mas nunca entram na lista de e-mails do cliente.
5. Tetos do contato compartilhado: 10 contatos, 10 telefones e 5 e-mails cada.
6. As conversas anteriores (histórico compacto) mostram a citação, mas não o cartão de contato nem a miniatura do PDF.
7. A miniatura do PDF mostra também o número de páginas na fila de anexos.
8. A miniatura do balão baixa o PDF por uma rota nova do próprio Lara Atende (o S3 não aceita esse tipo de leitura vinda do painel); o arquivo fica no cache do navegador por um dia.
9. A Bela lê a citação também nas mensagens da conversa anterior, não só na atual.
