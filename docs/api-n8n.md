# API para o n8n (workflow da Bela)

Rotas que o workflow da Bela chama no Lara Atende. Base: `{APP_URL}/api/integrations`. Todas exigem o header `X-Integration-Secret` com o valor de `N8N_INTEGRATION_SECRET` do `.env`; sem o segredo configurado no servidor, as rotas respondem 404. Limite: 300 requisições por minuto por IP. Respostas sempre em JSON; erros trazem `message` em português.

| Código | Quando |
|---|---|
| 401 | header ausente ou segredo errado |
| 404 | segredo não configurado no servidor, ou conversa inexistente |
| 409 | a operação não se aplica ao estado da conversa (fechada, com humano, sem etapa ativa) |
| 422 | corpo inválido (`message` + `errors`) |

Nós do workflow, ordem envio → gravação e como importar: `docs/bela/workflow.md`. Prompt da Bela: `docs/bela/prompt.md`.

## Fluxo esperado do workflow

1. A Meta chama o webhook do n8n. O n8n repassa o objeto `value` do webhook, sem alterar, para `POST /whatsapp/inbound`.
2. A Bela roda **só** para itens com `status` `recorded` e `conversation.with_ai = true`. Para `duplicate` (também com `with_ai = true`), só se o último item de `history` não for do tipo `ai`: a resposta anterior não chegou a ser gravada. A Meta entrega cada mensagem pelo menos uma vez e a reenvia quando o webhook demora, então `duplicate` é esperado e quase sempre já foi respondido.
3. **Agrupamento.** O lead costuma mandar várias mensagens seguidas. O n8n espera alguns segundos (`BELA_DEBOUNCE_SECONDS`, padrão 5) e consulta `GET /conversations/{id}`. Se o último item `inbound` do `history` tem `id` maior que o `message.id` desta execução, chegou mensagem mais nova: esta execução para, e a da mensagem mais nova responde a todas. Também para se a conversa não está mais com a IA (`with_ai = false`). Daqui em diante vale o `history` recém-consultado.
4. **Teto.** Com `ai_messages.remaining = 0`, o n8n não chama o modelo e transfere direto (`handoff` com a nota `Limite de mensagens atingido; ver histórico`). É rede de segurança: com 3 ou menos restantes, o prompt já manda a Bela fechar a coleta e transferir com despedida.
5. **Modelo.** O n8n monta o prompt com `contact_context`, `ai_messages`, `bela`, `now`, `previous` (resumos e a última conversa na íntegra) e `history` (a conversa atual inteira). Imagem e PDF da última leva do lead são baixados da Meta pelo `media_id` e anexados; áudio já vem transcrito no `body`. Não há memória no n8n: tudo vem destas respostas. O modelo devolve JSON com `reply`, `action` (`none`, `handoff`, `close`), `reason`, `summary` e `language`.
6. **Envio e gravação.** O n8n envia `reply` pela Meta e **só depois** grava em `POST /conversations/{id}/ai-messages`. Nessa ordem, um histórico que termina sem `ai` quer dizer que a resposta não foi entregue, e a regra do `duplicate` continua valendo.
7. **Ação.** `handoff`: `POST /conversations/{id}/handoff` com o resumo; a conversa sai da etapa da IA e vira pendente para a equipe. `close`: `POST /conversations/{id}/close` com o motivo e o resumo; a conversa fecha sem passar pela equipe e acende o sino no painel. `none`: a Bela espera a próxima mensagem.
8. **Reserva.** Se a Anthropic falha (5xx, 429, 401, saldo) e a reserva está ligada, o n8n repete na OpenAI e registra o incidente em `POST /ai-fallback`.
9. Itens com `with_ai = false` são só registrados; a equipe responde pelo painel. `ignored` (reação) e `invalid` (telefone não reconhecido) não exigem ação.

Lead que para de responder não recebe cobrança: o comando agendado `bela:close-silent` fecha a conversa depois de `BELA_SILENCE_HOURS` (ver abaixo).

## `POST /whatsapp/inbound`

Corpo: o objeto `value` do webhook da Meta. `messages`, `contacts`, `statuses` e `metadata` são opcionais. Cada item de `messages` precisa de `id` e `from`.

- **`metadata.phone_number_id`** diz por qual número da empresa a mensagem chegou. A conversa passa a ser desse número (as respostas saem por ele) e a janela de 24 horas é reaberta. Se o número não está cadastrado em "Números do WhatsApp", ou está inativo, o item volta `invalid` com `error: "Número não cadastrado: <id>"` e nada é gravado: a conta da Meta tem outros números. Sem `metadata`, ou enquanto nenhum número estiver cadastrado, a mensagem é aceita e a conversa fica sem número (sai pelo padrão).
- **`statuses`** (enviada, entregue, lida, falhou) atualizam a situação das mensagens que a equipe enviou pelo painel, achadas pelo `wamid`. Status de mensagem que o Lara Atende não enviou (as da Bela) é ignorado. Evento só com `statuses` responde `{ "results": [], "statuses_applied": N }`.
- **`statuses_applied`** vem sempre: quantas vezes uma mensagem mudou de situação neste evento.

Resposta `200`:

```json
{
  "results": [
    {
      "wamid": "wamid.HBgN...",
      "status": "recorded",
      "conversation": { "id": 42, "with_ai": true, "closed": false, "closing_reason": null, "stage": "SDR", "returning": false, "is_simulation": false, "contact": { "id": 7, "name": "Mariana", "phone": "+5511999990000" } },
      "message": { "id": 310, "type": "inbound", "kind": "audio", "body": "Transcrevendo…", "media_id": "1234567890", "created_at": "2026-10-15T17:03:40+00:00" },
      "history": [ { "id": 309, "type": "ai", "kind": "text", "body": "Oi! Sou a Bela...", "media_id": null, "created_at": "..." }, { "id": 310, "type": "inbound", "kind": "audio", "body": "Transcrevendo…", "media_id": "1234567890", "created_at": "..." } ],
      "previous": [
        { "id": 31, "opened_at": "...", "closed_at": "...", "reason": "Contratou", "summary": "Transfer executivo...", "messages": [ { "id": 120, "type": "inbound", "kind": "text", "body": "...", "media_id": null, "created_at": "..." } ] },
        { "id": 18, "opened_at": "...", "closed_at": "...", "reason": "Preço", "summary": "Pediu valor para..." }
      ],
      "has_more_previous": false,
      "contact_context": { "kind": "new", "lookup": "ok", "previous_conversations": 0, "client": null, "fetched_at": "2026-10-15T14:03:41-03:00" },
      "ai_messages": { "sent": 1, "limit": 30, "remaining": 29 },
      "bela": { "name": "Bela", "google_reviews_url": "https://exemplo.invalido/avaliacoes", "business_hours": "de segunda a sábado, das 8h às 20h" },
      "now": "2026-10-15T14:03:42-03:00"
    },
    { "wamid": "wamid.r1", "status": "ignored" },
    { "wamid": "wamid.bad", "status": "invalid", "error": "Telefone não reconhecido: 123" }
  ]
}
```

- `status`: `recorded` (gravada agora), `duplicate` (mesmo `wamid` já gravado; devolve a conversa daquela mensagem (que pode já estar fechada, com `with_ai: false`) sem gravar de novo), `ignored` (reação), `invalid` (telefone que não normaliza).
- `with_ai`: a conversa está aberta e na etapa atendida pela IA. Só então vêm `history`, `previous`, `has_more_previous`, `contact_context`, `ai_messages`, `bela`, `knowledge` e `now` (descritos em "Campos para a Bela", abaixo).
- `closed`: a conversa está fechada. `closing_reason`: o nome do motivo de fechamento (por exemplo `Preço`), ou `null` com a conversa aberta.
- `returning`: o contato já teve conversa antes desta.
- `is_simulation`: `true` para conversas do Simulador da Bela; o workflow não envia WhatsApp para elas.
- `whatsapp`: `{ "phone_number_id": "...", "label": "..." }`, o número da empresa pelo qual a conversa acontece (o do cliente, ou o padrão). O workflow envia a resposta da Bela por esse `phone_number_id`. `null` em simulação e quando não há número ativo cadastrado; nesse caso o workflow usa o id do nó "Configuração".
- `history`: todas as mensagens da conversa atual (`inbound`, `outbound`, `ai`, `note`; eventos não entram), da mais antiga para a mais nova, até o teto `N8N_HISTORY_MAX_MESSAGES` (padrão 500). Áudio traz o texto transcrito quando já existe; antes disso, `Transcrevendo…`. `media_id` é o id da mídia na Meta.
- `previous`: até três conversas anteriores, da mais recente para a mais antiga; a primeira com `messages` na íntegra, as outras só com `reason` e `summary`. `has_more_previous` indica se há outras.
- `kind` por tipo da Meta: `text`, `audio`, `image` (`body` = legenda ou `[Imagem]`), `document` (`body` = legenda, nome do arquivo ou `[Documento]`), `sticker` (`[Figurinha]`), `location` (`Localização: nome, endereço (lat, long)`), `unsupported` (`[Mensagem não suportada: tipo]`). `reaction` não grava.
- Telefone: `from` normalizado para E.164 com `+`, com o 9º dígito acrescentado quando falta. Nome: `contacts[].profile.name`; sem nome, o telefone formatado. Contato existente não tem o nome sobrescrito.

Respostas 5xx ou 409 no inbound são seguras de repetir: a gravação é idempotente pelo `wamid`.

### Campos para a Bela

Vêm em todo item do inbound com `with_ai = true` e sempre no `GET /conversations/{id}`.

```json
{
  "contact_context": {
    "kind": "client",
    "lookup": "ok",
    "previous_conversations": 2,
    "client": {
      "name": "Mariana Exemplo",
      "since": "2025-03-10",
      "transfers_count": 4,
      "transfers": [
        {
          "date": "2026-09-12", "time": "05:30",
          "origin": "Hotel Fictício, Av. Exemplo, 1000", "destination": "Aeroporto de Guarulhos (GRU), Terminal 3",
          "pax": 2, "bags": 3, "stops": 0,
          "round_trip": true, "origin_back": "Aeroporto de Guarulhos (GRU)", "destination_back": "Hotel Fictício, Av. Exemplo, 1000",
          "car_type": "executivo", "transfer_type": "aeroporto", "situation": "completed"
        }
      ]
    },
    "fetched_at": "2026-10-19T14:31:58-03:00"
  },
  "ai_messages": { "sent": 4, "limit": 30, "remaining": 26 },
  "bela": {
    "name": "Bela",
    "google_reviews_url": "https://exemplo.invalido/avaliacoes",
    "business_hours": "de segunda a sábado, das 8h às 20h"
  },
  "knowledge": [
    { "title": "Festival de Exemplo", "keywords": "festival exemplo, FE", "content": "Festival de música no Autódromo de Interlagos, em São Paulo. Não pergunte onde é." }
  ],
  "now": "2026-10-19T14:32:00-03:00"
}
```

- `contact_context`: foto do contato tirada **uma vez, quando a conversa abre** (consulta ao LaraTransfer-V2 com tempo limite de `LARATRANSFER_API_TIMEOUT`, padrão 3 s), gravada na conversa e devolvida igual em todas as mensagens seguintes. `null` em conversas abertas antes da fase 6 ou pelo painel.
  - `kind`: `client` quando o LaraTransfer acha o telefone com ao menos um transfer não cancelado; senão `returning` quando o contato teve conversa anterior no Lara Atende; senão `new`.
  - `lookup`: `ok` (o LaraTransfer respondeu, achando ou não o telefone), `unavailable` (não respondeu ou deu erro; `kind` decidido só pelo Lara Atende) ou `unconfigured` (sem `LARATRANSFER_API_URL`). O `GET /conversations/{id}` tenta de novo, uma vez por chamada, só quando a foto está `unavailable`, e regrava se conseguir. Falha do LaraTransfer nunca impede a gravação da mensagem.
  - `previous_conversations`: quantas conversas anteriores o contato tem.
  - `client`: preenchido sempre que o LaraTransfer acha o telefone, mesmo com `kind` `returning` ou `new` (cliente cadastrado sem transfer, ou só com cancelados); `null` quando não acha, com `unavailable` e com `unconfigured`. `since` é a data de cadastro; `transfers_count` conta só os não cancelados; `transfers` traz até `LARATRANSFER_TRANSFERS_LIMIT` (padrão 10), do mais recente para o mais antigo, cancelados inclusos com a `situation`. Nunca há valores, forma de pagamento, observações internas, carro ou motorista.
  - `fetched_at`: quando a foto foi tirada.
- `ai_messages`: `sent` conta as mensagens `ai` da conversa atual; `limit` é `N8N_AI_MESSAGE_LIMIT` (padrão 30); `remaining` = `limit - sent`, nunca negativo.
- `bela`: configuração da Bela vinda do `.env`: `name` (`N8N_AI_NAME`), `google_reviews_url` (`BELA_GOOGLE_REVIEWS_URL`, `null` se vazio) e `business_hours` (`BELA_BUSINESS_HOURS`, padrão `em horário comercial`). O prompt não tem nada disso fixo.
- `knowledge`: o que a equipe ensinou à Bela em Cadastros → Conhecimento da Bela e está em vigor (situação "Ativo" e dentro do "vale até", contado no dia de São Paulo), em ordem de título: `title`, `keywords` (como os clientes chamam o assunto; `null` se vazio) e `content`. Lista vazia quando não há nada. Conversa do Simulador recebe também os registros "Em teste"; conversa de verdade, nunca. No máximo 30 registros de até 1.000 caracteres. O workflow preenche com ela o `{{knowledge}}` do prompt.
- `now`: data e hora atuais em São Paulo (ISO 8601 com `-03:00`), para a Bela entender "amanhã" e datas sem ano.
- `message.id` é o que o n8n compara no agrupamento das mensagens picadas.

## `POST /conversations/{id}/ai-messages`

Corpo: `{ "body": "texto" }` (obrigatório, até 4000 caracteres). Grava a resposta da IA com o nome de `N8N_AI_NAME` (padrão `Bela`). Resposta `201`:

```json
{
  "message": { "id": 311, "type": "ai", "kind": "text", "body": "texto", "media_id": null, "created_at": "2026-10-15T17:04:00+00:00" },
  "ai_messages": { "sent": 5, "limit": 30, "remaining": 25, "limit_reached": false }
}
```

`ai_messages` já conta a mensagem gravada; `limit_reached` é `true` quando `sent >= limit`. **O limite nunca gera 409**: a mensagem já foi entregue ao lead quando o n8n a grava, e recusá-la quebraria a regra do `duplicate`. Quem trava é o n8n, que não chama o modelo com `remaining = 0`.

409 só se a conversa está fechada ou fora da etapa da IA.

## `POST /conversations/{id}/handoff`

Corpo: `{ "summary": "texto" }` (obrigatório, até 4000 caracteres). Move a conversa para a etapa que recebe as transferências da IA (`stages.receives_ai_handoff`, hoje ATENDIMENTO; sem etapa marcada e ativa, a primeira etapa humana ativa), sem atendente, com o resumo como nota interna. Resposta `200`:

```json
{ "conversation": { "id": 42, "with_ai": false, "closed": false, "closing_reason": null, "stage": "ATENDIMENTO", "returning": false, "is_simulation": false, "contact": { "id": 7, "name": "Mariana", "phone": "+5511999990000" } } }
```

409 se a conversa está fechada, já está com humano ou não há etapa humana ativa.

## `POST /conversations/{id}/close`

A Bela encerra a conversa sem passar pela equipe: lead que insistiu em preço baixo depois da defesa de valor, ou que ofendeu de novo depois do aviso. Corpo:

```json
{ "reason": "price", "summary": "Lead: Carlos (retornando) | Idioma: português\n...\nMotivo: insistiu em preço baixo após a defesa de valor" }
```

- `reason` (obrigatório): `price`, `disrespect` ou `other`. O Lara Atende traduz a chave para o motivo de fechamento cadastrado pelo nome (`config/services.php`, `n8n.closing_reasons`: `Preço`, `Desrespeito`, `Outro`); se a equipe renomear um motivo, muda-se a configuração, não o workflow. `no_reply` é reservado ao comando `bela:close-silent` e responde 422 pela API.
- `summary` (obrigatório, até 2000 caracteres): a nota de resumo, gravada como resumo do fechamento e como nota interna com o nome da IA.

Resposta `200`:

```json
{ "conversation": { "id": 42, "with_ai": false, "closed": true, "closing_reason": "Preço", "stage": "SDR", "returning": false, "is_simulation": false, "contact": { "id": 7, "name": "Mariana", "phone": "+5511999990000" } } }
```

A conversa fica marcada como fechada pela Bela: aparece com selo e destaque na aba Fechados do Chat e acende o sino do painel até alguém da equipe abri-la.

| Código | Quando |
|---|---|
| 409 | conversa fechada ou fora da etapa da IA; motivo inexistente ou inativo no cadastro |
| 422 | `reason` fora da lista (inclusive `no_reply`), `summary` vazio ou longo demais |

## `GET /conversations/{id}`

Resposta `200` com `conversation`, `history`, `previous`, `has_more_previous`, `contact_context`, `ai_messages`, `bela`, `knowledge` e `now`, no mesmo formato do inbound, sempre com o histórico (mesmo com humano). É a consulta do agrupamento de mensagens picadas e serve para depurar. Quando o `contact_context` gravado está `unavailable`, tenta o LaraTransfer de novo antes de responder. O bloco `conversation` traz `is_simulation` (bool): `true` para conversas do Simulador da Bela; o workflow não envia WhatsApp para elas. Todos os endpoints `/conversations/{id}` aceitam conversas simuladas.

## `POST /ai-fallback`

O n8n registra que a IA principal falhou e a reserva entrou (ou também falhou). Mesmos campos do central do AppTransfer:

```json
{ "feature": "bela", "provider": "anthropic", "reason": "HTTP 529: overloaded", "status": 529, "paused": false, "fallback_failed": false, "fallback_reason": null }
```

| Campo | Regra |
|---|---|
| `feature` | obrigatório, até 60 caracteres (a Bela manda `bela`) |
| `provider` | obrigatório, até 60 caracteres: o provedor que falhou |
| `reason` | obrigatório, até 1000 caracteres |
| `status` | opcional, código HTTP entre 100 e 599 |
| `paused` | obrigatório, booleano (a Bela não pausa provedor: manda sempre `false`) |
| `fallback_failed` | obrigatório, booleano: a reserva também falhou (ou está desligada) |
| `fallback_reason` | opcional, até 1000 caracteres |

Resposta `202`: `{ "message": "Incidente registrado" }`. O Lara Atende grava no log e manda e-mail aos usuários com nível de Administrador ou acima, no máximo um por janela de `AI_FALLBACK_ALERT_EVERY_MINUTES` (padrão 60) por tipo de incidente (`feature` + `provider` + se a reserva falhou). Sem `MAIL_*` configurado, fica só o log; o e-mail sai pela fila, então precisa do worker. 422 com corpo inválido.

## Webhook de simulação (chamado pelo Lara Atende)

Único caminho no sentido contrário: o Simulador da Bela chama o workflow. Ao gravar a mensagem do "lead" simulado, o Lara Atende faz `POST {N8N_SIMULATION_WEBHOOK_URL}` (o webhook `bela-simulacao` do workflow, por exemplo `https://SEU-N8N/webhook/bela-simulacao`) com o header `X-Integration-Secret` (o mesmo `N8N_INTEGRATION_SECRET`) e o corpo:

```json
{ "conversation_id": 42, "message_id": 1001 }
```

O nó do webhook confere o header com a credencial `Lara Atende (X-Integration-Secret)` (errado → 403), monta o mesmo item que o "Filtro" entrega para uma mensagem da Meta e segue pelo mesmo caminho: agrupamento, `GET /conversations/{id}`, teto, modelo, gravação e ação. Como `conversation.is_simulation` vem `true`, o envio pelo WhatsApp é pulado. A resposta da Bela chega à tela do simulador pelo `POST /conversations/{id}/ai-messages`, como sempre. Tempo limite da chamada: `N8N_SIMULATION_TIMEOUT` (padrão 5 s); falha grava um evento na conversa e avisa na tela. Detalhes dos nós em `docs/bela/workflow.md`, seção "Simulação".

## Fechamento por silêncio: `bela:close-silent`

Comando agendado no Lara Atende, a cada hora (`routes/console.php`). Fecha com o motivo "Sem resposta" (chave `no_reply`) as conversas abertas na etapa da IA em que a última mensagem é da Bela e o lead está calado há mais de `BELA_SILENCE_HOURS` (padrão 24). O resumo é automático (`Lead parou de responder em 19/10 14:32 após 5 mensagens da Bela. Último assunto: ...`) e o fechamento **não** acende o sino. Conversa em que o lead escreveu por último e a Bela não respondeu (n8n fora do ar) não é fechada: fica na coluna da Bela para a equipe assumir. Se o lead escrever depois, abre conversa nova e a Bela o recebe como retornando. Precisa do scheduler do Laravel rodando (ver `README.md`).

## Mídia e transcrição

Áudio, imagem e PDF (este até 10 MB) são baixados da Meta por um job na fila `media` e guardados no disco `s3`, dentro da pasta `lara-atende/` do bucket. Imagens são reduzidas para JPEG com o lado maior em até 1024 px (até ~300 KB), como no AppTransfer; áudio e PDF são guardados como chegam. O áudio é transcrito (Gemini; OpenAI de reserva) e o `body` passa a ser o texto; sem fala, `Áudio sem fala reconhecível`; falha, `Não foi possível transcrever o áudio`. Documento que não é PDF ou passa de 10 MB vira `[Documento não suportado]`. A Bela lê a transcrição; o n8n espera o `Transcrevendo…` virar texto (ver `docs/bela/workflow.md`).

Rodar a fila: `vendor/bin/sail artisan queue:work --queue=media,default`.

## Variáveis do `.env`

| Variável | Uso |
|---|---|
| `N8N_INTEGRATION_SECRET` | segredo do header; vazio desliga as rotas |
| `N8N_AI_NAME` | nome da IA (padrão `Bela`) |
| `N8N_HISTORY_MAX_MESSAGES` | teto do histórico (padrão 500) |
| `N8N_AI_MESSAGE_LIMIT` | máximo de mensagens da Bela por conversa (padrão 30) |
| `N8N_SIMULATION_WEBHOOK_URL` | URL de produção do webhook `bela-simulacao` do workflow (ex.: `https://SEU-N8N/webhook/bela-simulacao`); vazia, o simulador avisa e não deixa começar |
| `N8N_SIMULATION_TIMEOUT` | tempo limite da chamada ao webhook de simulação, em segundos (padrão 5) |
| `BELA_GOOGLE_REVIEWS_URL` | link das avaliações no Google que a Bela manda na objeção de preço; fica só no `.env` |
| `BELA_BUSINESS_HOURS` | texto do horário do atendimento humano (ex.: `de segunda a sábado, das 8h às 20h`; padrão `em horário comercial`) |
| `BELA_SILENCE_HOURS` | horas de silêncio do lead até `bela:close-silent` fechar a conversa (padrão 24) |
| `LARATRANSFER_API_URL`, `LARATRANSFER_API_TOKEN` | endpoint de leitura de clientes e transfers do LaraTransfer-V2 e o token Sanctum do usuário de integração; URL vazia desliga a consulta (`lookup: unconfigured`) |
| `LARATRANSFER_API_TIMEOUT` | tempo limite da consulta, em segundos (padrão 3) |
| `LARATRANSFER_TRANSFERS_LIMIT` | quantos transfers recentes trazer (padrão 10) |
| `AI_FALLBACK_ALERT_EVERY_MINUTES` | janela entre e-mails do mesmo tipo de incidente de IA (padrão 60) |
| `MAIL_*` | SMTP do e-mail de incidente; sem ele, só o log |
| `WHATSAPP_TOKEN`, `WHATSAPP_GRAPH_VERSION` | Cloud API da Meta (download de mídia e envio das respostas da equipe; os números são cadastrados no painel) |
| `GEMINI_API_KEY`, `GEMINI_TRANSCRIPTION_MODEL` | transcrição principal |
| `OPENAI_API_KEY`, `OPENAI_TRANSCRIPTION_MODEL` | transcrição de reserva |
| `AWS_*` | disco `s3` da mídia; tudo fica na pasta `lara-atende/` do bucket (raiz fixa em `config/filesystems.php`) |
