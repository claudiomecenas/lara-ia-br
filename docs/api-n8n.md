# API para o n8n (workflow da IA)

Rotas que o workflow da IA chama no sistema, sempre no subdomínio da empresa. Base: `{endereço da empresa}/api/integrations`, por exemplo `https://acme.exemplo.test/api/integrations`; o domínio do produto sem subdomínio não atende a API. Um fluxo só do n8n atende todas as empresas e não guarda nada de nenhuma: o endereço, a chave de acesso, o prompt e a mídia vêm do sistema a cada acionamento. Este documento é o contrato; os nós do workflow estão em `docs/ia/workflow.md` e a montagem do prompt em `docs/ia/prompt.md`.

São sete rotas, e nenhuma outra:

| Método | Rota | Para quê |
|---|---|---|
| `POST` | `/whatsapp/inbound` | recebe o objeto `value` do webhook da Meta (o fluxo deixou de usar; ver abaixo) |
| `POST` | `/ai-fallback` | registra que o provedor principal de IA falhou |
| `GET` | `/conversations/{conversation}` | estado da conversa com o histórico, o prompt montado e o fuso |
| `GET` | `/conversations/{conversation}/messages/{message}/media` | entrega a imagem ou o PDF de uma mensagem |
| `POST` | `/conversations/{conversation}/ai-messages` | grava a resposta da IA, que o sistema então envia ao lead |
| `POST` | `/conversations/{conversation}/handoff` | entrega a conversa da IA à equipe |
| `POST` | `/conversations/{conversation}/close` | a IA fecha a conversa |

`{conversation}` é o id numérico da conversa; as rotas de conversa aceitam também as simulações.

## Autenticação, limite e erros

O fluxo se identifica pela **chave de acesso** do acionamento, no header `X-Ai-Access-Key`:

- O sistema gera uma chave nova a cada chamada ao n8n (cada tentativa do job tem a sua) e a manda no campo `access_key` do corpo (ver "No sentido contrário").
- Vale por **10 minutos** e abre as rotas abaixo **só da conversa** do acionamento; em outra conversa, ou no subdomínio de outra empresa, responde 401.
- O banco da empresa guarda só o hash dela. A chave não aparece em log, evento nem resposta da API.
- Cada chave grava **uma** resposta da IA (ver `ai-messages`).

| Rota | Chave de acesso | Segredo da API |
|---|---|---|
| `/ai-fallback`, `GET /conversations/{conversation}`, `ai-messages`, `handoff`, `close` | sim | sim |
| `GET .../messages/{message}/media` | sim | não |
| `/whatsapp/inbound` | não | sim |

O **segredo da API da empresa**, no header `X-Integration-Secret`, continua aceito onde a tabela diz, para integrações servidor a servidor; o fluxo da IA não o usa mais. É uma configuração da empresa, guardada cifrada no banco dela (`App\Support\TenantSettings`). Requisição que traz `X-Ai-Access-Key` é julgada só pela chave, mesmo com o segredo certo ao lado.

Limite: 300 requisições por minuto por IP, contado por empresa. Respostas em JSON, menos o arquivo da rota de mídia; erros trazem `message` em português.

| Código | Quando |
|---|---|
| 401 | chave ausente numa rota que só aceita chave, vencida, de outra conversa ou de outra empresa (`Chave de acesso inválida.`); sem o header da chave, segredo ausente ou errado (`Segredo de integração inválido.`) |
| 404 | conversa inexistente nesta empresa (com a chave, é 401), host sem empresa pronta ou, sem o header da chave, empresa sem segredo gravado |
| 409 | a operação não se aplica ao estado da conversa (fechada, com humano, sem etapa humana ativa, motivo indisponível) ou, com `reason`, a resposta ficou velha (só em `ai-messages`) |
| 422 | corpo inválido (`message` + `errors`, por campo) |
| 429 | limite de requisições |

### Dois segredos e uma chave

| O quê | Header | Sentido | Onde fica |
|---|---|---|---|
| segredo da plataforma, um só para todas as empresas | `X-Platform-Secret` | o sistema chama o webhook do n8n | `N8N_PLATFORM_SECRET` no `.env` do sistema; no n8n, a credencial `Plataforma (X-Platform-Secret)` |
| chave de acesso, uma por acionamento | `X-Ai-Access-Key` | o fluxo chama `/api/integrations/*` no subdomínio da empresa | só o hash, no banco da empresa; no n8n, só no corpo do acionamento |
| da API da empresa | `X-Integration-Secret` | outra integração chama `/api/integrations/*` no subdomínio da empresa | nas configurações da empresa (gerado na criação da empresa, pela tela "Nova empresa" do painel da plataforma ou por `tenants:create`, trocado por `tenants:settings <empresa> --new-secret`, mostrado uma única vez); não fica no n8n |

Um não serve no lugar do outro. Quem conhece o segredo da plataforma só consegue pedir uma resposta da IA; não consegue ler nem gravar nada pela API.

## Fluxo esperado do workflow

1. **O produto aciona o n8n.** A Meta entrega as mensagens e os avisos de entrega no webhook da própria empresa, no sistema (`/webhooks/whatsapp`, descrito abaixo e em `docs/envio-whatsapp.md`), e não fala mais com o n8n. Quando uma mensagem é gravada agora numa conversa aberta com a IA, o sistema chama o webhook do n8n (ver "No sentido contrário") com `conversation_id`, `message_id`, `company_url` e `access_key`, por um job em fila (`TriggerAiReply`) com até 3 tentativas, uma vez por conversa por lote, com a mensagem mais nova. Com a IA da empresa parada (desligada ou no teto do mês), nada é acionado e a conversa vai para a equipe.
2. A IA roda **só** para mensagem gravada agora numa conversa com a IA. **Mensagem duplicada não aciona a IA de novo**: a Meta entrega cada mensagem pelo menos uma vez e a reenvia quando o webhook demora, e o reenvio volta como duplicado, sem chamar o n8n. Se a resposta anterior não chegou a ser gravada, a rede de segurança é a vigia `ai:watch-replies`, que avisa a equipe, e o botão "Fazer a IA responder" do Chat.
3. **Agrupamento.** O lead costuma mandar várias mensagens seguidas. O n8n espera alguns segundos (campo `debounce_seconds` do nó "Configuração", padrão 5) e consulta `GET /conversations/{conversation}`. Se o último item `inbound` do `history` tem `id` maior que o `message.id` desta execução, chegou mensagem mais nova: esta execução para, e a da mensagem mais nova responde a todas. Também para se a conversa não está mais com a IA (`with_ai = false`). Daqui em diante vale o `history` recém-consultado.
4. **Teto.** Com `ai_messages.remaining = 0`, o n8n não chama o modelo e entrega direto (`handoff` com a nota `Limite de mensagens atingido; ver histórico`). É rede de segurança: o prompt já manda a IA encerrar a coleta e entregar com despedida antes do teto.
5. **Modelo.** O prompt chega montado no campo `prompt` do `GET`, já com o nome da IA, o horário, o link e os textos da empresa. O n8n só preenche os dados do turno: `ai_messages`, `knowledge`, `now`, `previous` (resumos e a última conversa na íntegra) e `history` (a conversa atual inteira), com as datas no fuso de `timezone`. O nome do lead vem de `conversation.contact.name`, e "já conversou antes" vem de `previous`. Imagem e PDF da última leva do lead são lidos da rota de mídia pelo `id` da mensagem e anexados; áudio já vem transcrito no `body`. Não há memória no n8n: tudo vem destas respostas. O modelo devolve JSON com `reply`, `action` (`none`, `handoff`, `close`), `reason`, `summary` e `language`.
6. **Gravação e envio.** O n8n consulta a conversa de novo, descarta a resposta se o lead escreveu nesse meio-tempo e grava em `POST /conversations/{conversation}/ai-messages`, com o `message_id` do acionamento e os tokens gastos. **Quem envia ao lead é o sistema**, depois de gravar, com o token do WhatsApp da empresa; o n8n não fala com a Meta.
7. **Ação.** `handoff`: `POST /conversations/{conversation}/handoff` com o resumo; a conversa sai da etapa da IA e fica pendente para a equipe. `close`: `POST /conversations/{conversation}/close` com o motivo e o resumo; a conversa fecha sem passar pela equipe e acende o sino no painel. `none`: a IA espera a próxima mensagem.
8. **IA de Fallback.** Se o provedor principal falha e a IA de Fallback está ligada no workflow, o n8n repete o pedido no outro provedor e registra o incidente em `POST /ai-fallback`.
9. Mensagem numa conversa que não está com a IA, recusada (telefone ou número não reconhecido) ou ignorada (reação) é só registrada pelo webhook da empresa, sem acionar o n8n; a equipe responde pelo painel.

Lead que para de responder não recebe cobrança: o comando agendado `ai:close-silent` fecha a conversa depois das horas de silêncio configuradas pela empresa (ver abaixo).

## Webhook da empresa (a Meta chama o sistema)

Não é rota de `/api/integrations`: é o endereço em que a Meta entrega os eventos do WhatsApp de cada empresa, `https://{subdomínio}.{domínio do produto}/webhooks/whatsapp`, mostrado na tela Configurações → WhatsApp com o código de verificação da empresa. `GET` confere `hub.mode`, `hub.verify_token` e `hub.challenge` (200 com o desafio, 403 nos demais casos); `POST` recebe o envelope da Meta assinado em `X-Hub-Signature-256` com o segredo do aplicativo da empresa (401 com assinatura ausente ou errada, 404 sem segredo gravado, 200 depois de tratar o lote, 500 quando um item falha por erro inesperado, para a Meta reenviar). Cada `value` do envelope passa pelas mesmas regras de `POST /whatsapp/inbound` abaixo: mensagens, avisos de entrega, número não cadastrado recusado e idempotência pelo `wamid`. Não usa a chave de acesso, o segredo da API nem o limite de 300 por minuto. Descrição completa em `docs/envio-whatsapp.md` (seção 3); contrato formal em `.spec/features/fase-2-whatsapp/openapi.yaml`.

## `POST /whatsapp/inbound`

**O fluxo deixou de usar esta rota.** Com o webhook da empresa, a Meta entrega as mensagens direto no sistema, e o workflow não chama mais o inbound. A rota continua existindo e respondendo do mesmo jeito, sem mudança de formato; ela não aciona a IA.

Corpo: o objeto `value` do webhook da Meta. `messages`, `contacts`, `statuses` e `metadata` são opcionais. Cada item de `messages` precisa de `id` (até 100 caracteres) e `from` (até 30); `type` é opcional (até 30).

- **`metadata.phone_number_id`** diz por qual número da empresa a mensagem chegou. A conversa passa a ser desse número (as respostas saem por ele) e a janela de 24 horas dele é reaberta. Se o número não está cadastrado em "Números do WhatsApp", ou está inativo, o item volta `invalid` com `error: "Número não cadastrado: <id>"` e nada é gravado. Sem `metadata`, ou enquanto nenhum número estiver cadastrado, a mensagem é aceita e a conversa fica sem número (sai pelo padrão).
- **`messages[].context.id`** vem quando o cliente responde citando uma mensagem: é o `wamid` da citada. O sistema liga a citação só a uma mensagem com esse `wamid` numa conversa do mesmo contato; se não acha, grava sem citação.
- **`statuses`** (enviada, entregue, lida, falhou) atualizam a situação das mensagens que o sistema enviou, da equipe e da IA, achadas pelo `wamid`. Status de mensagem que o sistema não enviou é ignorado. Evento só com `statuses` responde `{ "results": [], "statuses_applied": N }`.
- **`statuses_applied`** vem sempre: quantas vezes uma mensagem mudou de situação neste evento.

Resposta `200`:

```json
{
  "results": [
    {
      "wamid": "wamid.EXEMPLO2",
      "status": "recorded",
      "conversation": {
        "id": 42, "with_ai": true, "closed": false, "closing_reason": null, "stage": "SDR",
        "returning": true, "is_simulation": false,
        "whatsapp": { "phone_number_id": "ID_DO_NUMERO", "label": "Principal" },
        "contact": { "id": 7, "name": "Mariana Exemplo", "phone": "+5511900000000" }
      },
      "history": [
        { "id": 309, "type": "ai", "kind": "text", "body": "Olá! Como posso ajudar?", "author": null, "media_id": null, "reply_to": null, "delivery_status": "delivered", "created_at": "2026-10-15T17:03:10+00:00" },
        { "id": 310, "type": "inbound", "kind": "audio", "body": "Transcrevendo…", "author": null, "media_id": "MIDIA_EXEMPLO", "reply_to": { "id": 309, "type": "ai", "author": "ai", "excerpt": "Olá! Como posso ajudar?" }, "delivery_status": null, "created_at": "2026-10-15T17:03:40+00:00" }
      ],
      "previous": [
        { "id": 31, "opened_at": "2026-08-01T12:00:00+00:00", "closed_at": "2026-08-02T15:00:00+00:00", "reason": "Contratou", "summary": "Pediu orçamento e fechou.", "messages": [ { "id": 120, "type": "inbound", "kind": "text", "body": "Bom dia", "author": null, "media_id": null, "reply_to": null, "delivery_status": null, "created_at": "2026-08-01T12:00:00+00:00" } ] },
        { "id": 18, "opened_at": "2026-05-10T12:00:00+00:00", "closed_at": "2026-05-10T18:00:00+00:00", "reason": "Preço", "summary": "Achou o valor alto." }
      ],
      "has_more_previous": false,
      "ai_messages": { "sent": 1, "limit": 30, "remaining": 29 },
      "ai": { "name": "IA", "google_reviews_url": "https://example.com/avaliacoes", "business_hours": "de segunda a sábado, das 8h às 20h" },
      "knowledge": [],
      "prompt": "(o prompt montado; ver \"Campos para a IA\")",
      "now": "2026-10-15T14:03:42-03:00",
      "timezone": "America/Sao_Paulo",
      "message": { "id": 310, "type": "inbound", "kind": "audio", "body": "Transcrevendo…", "author": null, "media_id": "MIDIA_EXEMPLO", "reply_to": null, "delivery_status": null, "created_at": "2026-10-15T17:03:40+00:00" }
    },
    { "wamid": "wamid.EXEMPLO3", "status": "ignored" },
    { "wamid": "wamid.EXEMPLO4", "status": "invalid", "error": "Telefone não reconhecido: 123" }
  ],
  "statuses_applied": 0
}
```

- `status`: `recorded` (gravada agora), `duplicate` (mesmo `wamid` já gravado; devolve a conversa daquela mensagem, que pode já estar fechada, com `with_ai: false`, sem gravar de novo), `ignored` (reação), `invalid` (telefone que não normaliza ou número da empresa não cadastrado; traz `error`).
- `ignored` e `invalid` trazem só `wamid`, `status` (e `error`). Conversa fora da IA traz só `conversation` e `message`. Conversa aberta e com a IA traz também o estado com histórico: `history`, `previous`, `has_more_previous`, `ai_messages`, `ai`, `prompt`, `knowledge`, `now` e `timezone`.

### Bloco `conversation`

- `with_ai`: a conversa está aberta e na etapa atendida pela IA.
- `closed`: a conversa está fechada. `closing_reason`: o nome do motivo de fechamento (por exemplo `Preço`), ou `null` com a conversa aberta.
- `stage`: o nome da etapa; `null` em conversa fechada cuja etapa foi excluída.
- `returning`: o contato já teve conversa antes desta.
- `is_simulation`: `true` para conversas do Simulador da IA; a resposta é só gravada, sem envio pelo WhatsApp.
- `whatsapp`: `{ "phone_number_id": "...", "label": "..." }`, o número da empresa pelo qual a conversa acontece (o da última mensagem do cliente, ou o padrão). É por ele que o sistema envia a resposta da IA; o fluxo não usa este campo. `null` em simulação e quando não há número ativo cadastrado.
- `contact`: `id`, `name` e `phone` (canônico, E.164 com `+`).

### Mensagens (`history`, `previous[0].messages`, `message`)

Cada item tem `id`, `type`, `kind`, `body`, `author`, `media_id`, `reply_to`, `delivery_status` e `created_at`.

- `history`: as mensagens da conversa atual (`inbound`, `outbound`, `ai`, `note`; eventos não entram), da mais antiga para a mais nova, até o teto `N8N_HISTORY_MAX_MESSAGES` (padrão 500).
- `type` `note`: só as notas que a IA pode ler. `author` é `ai` para a nota da própria IA e `team` para a orientação que a equipe escreveu enquanto a conversa estava com a IA (só no `history` da conversa atual). As outras notas da equipe, as das transferências e os alertas do sistema nunca vêm. Nos outros tipos, `author` é `null`.
- `kind` por tipo da Meta: `text`, `audio` (`body` = transcrição quando já existe; antes disso, `Transcrevendo…`), `image` (`body` = legenda ou `[Imagem]`), `document` (legenda, nome do arquivo ou `[Documento]`), `sticker` (`[Figurinha]`), `location` (`Localização: nome, endereço (lat, long)`), `contacts` (uma linha `Contato: Nome, telefones` por contato de agenda, sem os e-mails), `unsupported` (`[Mensagem não suportada: tipo]`). `reaction` não grava.
- `media_id`: o id da mídia na Meta, ou `null`. Serve só para saber que a mensagem tem arquivo; quem quer o arquivo usa o `id` da mensagem na rota de mídia.
- `reply_to`: `null`, ou a mensagem citada: `id`, `type` (`inbound`, `outbound`, `ai`), `author` (`lead`, `team`, `ai`) e `excerpt` (até 140 caracteres). No bloco `message` avulso vem sempre `null`; a citação aparece no item correspondente do `history`.
- `delivery_status`: nas mensagens `ai`, a situação do envio ao lead (`pending`, `sent`, `delivered`, `read` ou `failed`); `null` nas simulações, nas respostas antigas, que o sistema não enviava, e nos outros tipos. Resposta com `failed` não chegou ao lead: o fluxo marca a linha dela com `(envio falho)`, e o prompt manda não a tratar como lida.
- Telefone: `from` normalizado para E.164 com `+`, com o 9º dígito acrescentado quando falta. Nome: `contacts[].profile.name`; sem nome, o telefone formatado. Contato existente não tem o nome sobrescrito.

### Campos para a IA

Vêm em todo item do inbound com `with_ai = true` e sempre no `GET /conversations/{conversation}`.

```json
{
  "previous": [],
  "has_more_previous": false,
  "ai_messages": { "sent": 4, "limit": 30, "remaining": 26 },
  "ai": {
    "name": "IA",
    "google_reviews_url": "https://example.com/avaliacoes",
    "business_hours": "de segunda a sábado, das 8h às 20h"
  },
  "knowledge": [
    { "title": "Festival de Exemplo", "keywords": "festival exemplo, FE", "content": "Festival de música no Parque de Exemplo. Não pergunte onde é." }
  ],
  "prompt": "Você é IA, assistente virtual... ## Dados desta conversa ... {{history}}",
  "now": "2026-10-19T14:32:00-03:00",
  "timezone": "America/Sao_Paulo"
}
```

- `previous`: até três conversas anteriores fechadas do contato, da mais recente para a mais antiga; a primeira com `messages` na íntegra, as outras só com `reason` e `summary`. `has_more_previous` indica se há outras.
- `ai_messages`: `sent` conta as mensagens `ai` da conversa atual; `limit` é `N8N_AI_MESSAGE_LIMIT` (padrão 30); `remaining` = `limit - sent`, nunca negativo.
- `ai`: a configuração da IA da empresa, da tela Configurações → IA: `name` (padrão `IA`), `google_reviews_url` (`null` sem link) e `business_hours` (padrão `em horário comercial`). O fluxo só usa `name`, para assinar as linhas da IA no histórico; no prompt os três já vêm preenchidos.
- `prompt`: o prompt da empresa, montado pelo sistema a cada consulta (`App\Support\Ai\PromptBuilder`, descrito em `docs/ia/prompt.md`). Sobram nele só os seis marcadores do turno, que o fluxo preenche: `{{knowledge}}`, `{{contact_name}}`, `{{ai_messages}}`, `{{now}}`, `{{previous}}` e `{{history}}`.
- `knowledge`: o que a equipe ensinou em Cadastros → Conhecimento da IA e está em vigor (situação "Ativo" e dentro do "vale até", contado no dia do fuso da empresa), em ordem de título: `title`, `keywords` (como os clientes chamam o assunto; `null` se vazio) e `content`. Lista vazia quando não há nada. Conversa do Simulador recebe também os registros "Em teste"; conversa de verdade, nunca. No máximo 30 registros de até 1.000 caracteres. O workflow preenche com ela o `{{knowledge}}` do prompt.
- `now`: data e hora atuais no fuso de exibição da empresa (ISO 8601 com o deslocamento), para a IA entender "amanhã" e datas sem ano.
- `timezone`: o fuso de exibição da empresa (identificador IANA, padrão `America/Sao_Paulo`). É nele que o fluxo escreve as datas do histórico e o dia da semana.
- `message.id` é o que o n8n compara no agrupamento das mensagens picadas.

Respostas 5xx ou 409 no inbound são seguras de repetir: a gravação é idempotente pelo `wamid`.

## `GET /conversations/{conversation}`

Resposta `200` com `conversation`, `history`, `previous`, `has_more_previous`, `ai_messages`, `ai`, `prompt`, `knowledge`, `now` e `timezone`, no mesmo formato do inbound, sempre com o histórico (mesmo com humano ou fechada). É a consulta do agrupamento de mensagens picadas e serve para depurar. 404 se a conversa não existe (401 quando a chamada traz a chave de acesso, que só abre a conversa dela).

## `GET /conversations/{conversation}/messages/{message}/media`

Entrega o arquivo de uma mensagem da conversa, para o fluxo mandar ao modelo sem falar com a Meta. `{message}` é o `id` do item do `history`. Só aceita a chave de acesso.

Resposta `200` com os bytes do arquivo e o tipo dele em `Content-Type`. Aceita imagem JPEG, PNG, GIF ou WebP até 5 MB e PDF até 10 MB.

| Código | Quando |
|---|---|
| 401 | sem a chave de acesso, ou com uma vencida, de outra conversa ou de outra empresa |
| 404 | mensagem de outra conversa, sem arquivo, ou com o arquivo ainda não guardado: o sistema baixa a mídia da Meta por um job, então o fluxo tenta de novo por alguns segundos |
| 413 | arquivo acima do limite |
| 415 | tipo não aceito (áudio, por exemplo, que já vem transcrito no `body`) |

## `POST /conversations/{conversation}/ai-messages`

O sistema **grava e depois envia**: a resposta entra no histórico com `delivery_status` `pending` e, depois do commit, o job `DeliverWhatsappMessage` (fila `whatsapp`) a manda ao lead pelo WhatsApp da empresa, sem o nome da IA no texto. Simulação é só gravada. Corpo:

```json
{ "body": "texto", "message_id": 310, "input_tokens": 5120, "output_tokens": 180 }
```

- `body` (obrigatório, até 4.000 caracteres): a resposta da IA, gravada com o nome que a empresa deu à IA.
- `message_id` (obrigatório): a mensagem do lead que a resposta atende, a mesma do acionamento. Se não é uma mensagem do lead desta conversa, 422.
- `input_tokens` e `output_tokens` (opcionais, inteiros a partir de 0): os tokens gastos no turno, para o uso do mês. O fluxo soma todas as chamadas ao modelo daquela execução; na Anthropic, a entrada inclui o que foi lido e gravado no cache.
- `wamid` (opcional, até 100 caracteres): só para quem já entregou a mensagem por conta própria. A resposta é gravada como enviada e o sistema não a envia de novo. O fluxo da IA não manda este campo.

Resposta `201` quando grava uma mensagem nova:

```json
{
  "message": { "id": 311, "type": "ai", "kind": "text", "body": "texto", "author": null, "media_id": null, "reply_to": null, "delivery_status": "pending", "created_at": "2026-10-15T17:04:00+00:00" },
  "ai_messages": { "sent": 5, "limit": 30, "remaining": 25, "limit_reached": false }
}
```

Resposta `200`, com o mesmo formato, quando a chamada é uma repetição: a **mesma chave de acesso** já gravou uma resposta, ou o `wamid` já é de uma mensagem da IA desta conversa. Devolve a mensagem que já existe, mesmo que o `body` seja outro, sem gravar, enviar nem contar de novo. Por isso repetir depois de uma falha é seguro. `wamid` já usado por qualquer outra mensagem (outra conversa ou outro tipo) grava a resposta sem ele.

Há duas recusas com 409, e o campo `reason` as distingue:

- **Resposta velha.** O lead já mandou outra mensagem depois da `message_id`. Nada é gravado, enviado nem contado; a execução da mensagem mais nova responde a tudo, e o fluxo termina esta sem erro.

  ```json
  { "message": "O lead já mandou uma mensagem mais nova", "reason": "stale_reply" }
  ```

- **A conversa saiu da IA** (fechada ou fora da etapa da IA): só `message`, sem `reason`.

`ai_messages` já conta a mensagem gravada; `limit_reached` é `true` quando `sent >= limit`. **Nenhum teto gera 409**, nem o da conversa nem o do mês: quem trava o da conversa é o n8n, que não chama o modelo com `remaining = 0`; no teto do mês, é o sistema que deixa de acionar o n8n. A resposta que chega ao teto do mês ainda sai, e em seguida as conversas da IA passam para a equipe.

Se o envio falhar, a mensagem fica com `delivery_status` `failed` e o lead volta a contar como à espera: a vigia avisa a equipe, e o "Fazer a IA responder" do Chat reenvia essa resposta em vez de pedir outra.

## `POST /conversations/{conversation}/handoff`

Corpo: `{ "summary": "texto" }` (obrigatório, até 4.000 caracteres). Move a conversa para a etapa de destino escolhida em Configurações → IA (sem ela, ou inativa, a etapa marcada com `stages.receives_ai_handoff`; sem nenhuma das duas, a primeira etapa humana ativa), sem atendente, com o resumo como nota interna da IA. A conversa entra esperando resposta. Resposta `200`, só com o bloco `conversation`:

```json
{ "conversation": { "id": 42, "with_ai": false, "closed": false, "closing_reason": null, "stage": "ATENDIMENTO", "returning": false, "is_simulation": false, "whatsapp": { "phone_number_id": "ID_DO_NUMERO", "label": "Principal" }, "contact": { "id": 7, "name": "Mariana Exemplo", "phone": "+5511900000000" } } }
```

409 se a conversa está fechada, já está com humano ou não há etapa humana ativa.

## `POST /conversations/{conversation}/close`

A IA encerra a conversa sem passar pela equipe, nos casos que o prompt prevê. Corpo:

```json
{ "reason": "price", "summary": "Lead: Carlos Exemplo | Idioma: português\nMotivo: insistiu em preço baixo depois da explicação do valor" }
```

- `reason` (obrigatório): `price`, `disrespect` ou `other`. O sistema traduz a chave para o motivo de fechamento cadastrado pelo nome (`config/services.php`, `n8n.closing_reasons`: `Preço`, `Desrespeito`, `Outro`); se a equipe renomear um motivo, muda-se a configuração, não o workflow. `no_reply` é reservado ao comando `ai:close-silent` e responde 422 pela API.
- `summary` (obrigatório, até 2.000 caracteres): gravado como resumo do fechamento e como nota interna com o nome da IA.

Resposta `200`, só com o bloco `conversation`:

```json
{ "conversation": { "id": 42, "with_ai": false, "closed": true, "closing_reason": "Preço", "stage": "SDR", "returning": false, "is_simulation": false, "whatsapp": { "phone_number_id": "ID_DO_NUMERO", "label": "Principal" }, "contact": { "id": 7, "name": "Mariana Exemplo", "phone": "+5511900000000" } } }
```

A conversa fica marcada como fechada pela IA: aparece com selo e destaque na aba Fechados do Chat e acende o sino do painel até alguém da equipe abri-la.

| Código | Quando |
|---|---|
| 409 | conversa fechada ou fora da etapa da IA; motivo inexistente ou inativo no cadastro |
| 422 | `reason` fora da lista (inclusive `no_reply`), `summary` vazio ou longo demais |

## `POST /ai-fallback`

O n8n registra que o provedor principal de IA falhou e a IA de Fallback entrou (ou também falhou):

```json
{ "feature": "ai", "provider": "anthropic", "reason": "HTTP 529: overloaded", "status": 529, "paused": false, "fallback_failed": false, "fallback_reason": null }
```

| Campo | Regra |
|---|---|
| `feature` | obrigatório, até 60 caracteres (o workflow manda `ai`) |
| `provider` | obrigatório, até 60 caracteres: o provedor que falhou |
| `reason` | obrigatório, até 1.000 caracteres |
| `status` | opcional, código HTTP entre 100 e 599 |
| `paused` | obrigatório, booleano: se o provedor foi pausado (o workflow não pausa provedor: manda `false`) |
| `fallback_failed` | obrigatório, booleano: a IA de Fallback também falhou (ou está desligada) |
| `fallback_reason` | opcional, até 1.000 caracteres |

Resposta `202`: `{ "message": "Incidente registrado" }`. O sistema grava no log e manda e-mail aos usuários com nível de Administrador ou acima, no máximo um por janela de `AI_FALLBACK_ALERT_EVERY_MINUTES` (padrão 60) por tipo de incidente (`feature` + `provider` + se a IA de Fallback falhou). Sem `MAIL_*` configurado, fica só o log; o e-mail sai pela fila, então precisa do worker. 422 com corpo inválido.

## No sentido contrário: o webhook do n8n que o sistema chama

Não é rota do sistema: é o único ponto em que o sistema chama o workflow, e a única entrada do workflow. Ao gravar uma mensagem nova do cliente pelo webhook da empresa numa conversa com a IA (pelo job `TriggerAiReply`, fila `default`, até 3 tentativas com 10 s e 30 s de intervalo), ao gravar a mensagem do "lead" no Simulador da IA, e no botão "Fazer a IA responder" do Chat, o sistema faz uma chamada HTTP `POST` para o endereço de `N8N_SIMULATION_WEBHOOK_URL` (o webhook `ia-simulacao` do workflow, por exemplo `https://SEU-N8N/webhook/ia-simulacao`), com o header `X-Platform-Secret` (o segredo da plataforma, de `N8N_PLATFORM_SECRET`) e o corpo:

```json
{ "conversation_id": 42, "message_id": 1001, "company_url": "https://acme.exemplo.test", "access_key": "CHAVE_DE_EXEMPLO" }
```

- `conversation_id` e `message_id`: ids no banco da empresa.
- `company_url`: o endereço da empresa em que a chamada nasceu, isto é, a base da URL do subdomínio dela, com esquema e host e sem barra no fim. O esquema e a porta vêm de `APP_URL` e o host é o subdomínio mais o domínio do produto, também quando a chamada parte de job ou comando. O workflow usa esse endereço como base das chamadas a `/api/integrations/*` daquela execução.
- `access_key`: a chave de acesso desta chamada, para o header `X-Ai-Access-Key`. Vale 10 minutos e só para `conversation_id`. O n8n guarda o corpo no histórico de execuções, onde a chave continua visível depois de vencida.

O segredo da API de uma empresa nunca aparece nessa requisição, nem em header nem no corpo. Com `N8N_SIMULATION_WEBHOOK_URL` ou `N8N_PLATFORM_SECRET` vazio a chamada é "não configurada": nada é enviado, o simulador avisa e não deixa começar, o botão "Fazer a IA responder" não aparece e a mensagem que chega pelo webhook da empresa é só gravada.

O nó do webhook confere o header com a credencial `Plataforma (X-Platform-Secret)` (errado → 403) e segue pelo caminho normal: agrupamento, `GET /conversations/{conversation}`, teto, modelo, gravação e ação. A simulação segue o mesmo caminho: a resposta gravada por `POST /conversations/{conversation}/ai-messages` aparece na tela do simulador, e o sistema não a envia pelo WhatsApp. Tempo limite da chamada: `N8N_SIMULATION_TIMEOUT` (padrão 5 s); falha grava um evento na conversa e avisa na tela. No código, é `N8nClient::triggerSimulation` e `N8nClient::triggerReply`. Detalhes dos nós em `docs/ia/workflow.md`, seção "Simulação".

Cada empresa liga e desliga a sua IA em Configurações → IA. Com ela desligada, ou no teto do mês, as conversas novas entram direto na equipe e o n8n não é chamado para elas.

## Comandos agendados ligados à IA

Rodam no sistema (`routes/console.php`) e precisam do scheduler do Laravel:

- **`ai:close-silent`**, a cada hora. Fecha com o motivo "Sem resposta" (chave `no_reply`) as conversas abertas na etapa da IA em que a última mensagem é da IA e o lead está calado há mais que as horas de silêncio da empresa (Configurações → IA, padrão 24). O resumo é automático (`Lead parou de responder em 19/10 14:32 após 5 mensagens da IA. Último assunto: ...`) e o fechamento **não** acende o sino. Conversa em que o lead escreveu por último e a IA não respondeu não é fechada: fica com a IA para a equipe assumir. Se o lead escrever depois, abre conversa nova e a IA o recebe como alguém que retorna.
- **`ai:watch-replies`**, a cada minuto. Marca e avisa as conversas em que o lead espera resposta da IA há mais que os minutos do aviso da empresa (Configurações → IA, padrão 5). A conversa continua com a IA.
- **`ai:abandon-simulations`**, a cada hora. Encerra como abandonadas as simulações sem atividade há mais de 2 horas.

## Mídia e transcrição

Áudio, imagem e PDF (este até 10 MB) são baixados da Meta por um job na fila `media` (`ProcessInboundMedia`) e guardados no disco `s3`, dentro da pasta do bucket que leva o nome do produto (`Str::slug(config('app.name'))`). Imagens são reduzidas para JPEG com o lado maior em até 1024 px (até cerca de 300 KB); áudio e PDF são guardados como chegam. O áudio é transcrito (Gemini; OpenAI de reserva) e o `body` passa a ser o texto; sem fala, `Áudio sem fala reconhecível`; falha, `Não foi possível transcrever o áudio`. Documento que não é PDF ou passa de 10 MB vira `[Documento não suportado]`. A IA lê a transcrição; o n8n espera o `Transcrevendo…` virar texto (ver `docs/ia/workflow.md`).

Rodar as filas: `vendor/bin/sail artisan queue:work --queue=whatsapp,media,default`.

## Variáveis do `.env`

O segredo da API (`X-Integration-Secret`) e o fuso de exibição não são variáveis do `.env`: são configurações de cada empresa, trocadas por `tenants:settings`. As credenciais do WhatsApp também são da empresa, informadas na tela Configurações → WhatsApp.

`N8N_AI_NAME`, `AI_BUSINESS_HOURS`, `AI_GOOGLE_REVIEWS_URL`, `AI_SILENCE_HOURS`, `AI_REPLY_ALERT_MINUTES` e `AI_REPLY_ALERT_EMAILS` deixaram de existir: nome, horário, link, horas de silêncio, minutos e e-mails do aviso são de cada empresa, em Configurações → IA. As chaves dos modelos que respondem ao lead ficam nas credenciais do n8n.

| Variável | Uso |
|---|---|
| `N8N_PLATFORM_SECRET` | segredo da plataforma, um só para todas as empresas, que o sistema manda ao n8n no header `X-Platform-Secret`; vazio, o simulador avisa e não deixa começar, e o botão "Fazer a IA responder" não aparece |
| `N8N_HISTORY_MAX_MESSAGES` | teto do histórico (padrão 500) |
| `N8N_AI_MESSAGE_LIMIT` | máximo de mensagens da IA por conversa (padrão 30) |
| `N8N_SIMULATION_WEBHOOK_URL` | URL de produção do webhook `ia-simulacao` do workflow (ex.: `https://SEU-N8N/webhook/ia-simulacao`); vazia, o simulador avisa e não deixa começar, e o botão "Fazer a IA responder" não aparece |
| `N8N_SIMULATION_TIMEOUT` | tempo limite da chamada ao webhook, em segundos (padrão 5) |
| `AI_MONTHLY_CAP_DEFAULT` | teto mensal de mensagens da IA das empresas sem teto próprio (padrão 3000); o de cada empresa é trocado na lista de empresas do painel da plataforma |
| `AI_FALLBACK_ALERT_EVERY_MINUTES` | janela entre e-mails do mesmo tipo de incidente de IA (padrão 60) |
| `MAIL_*` | SMTP dos e-mails de aviso; sem ele, só o log |
| `WHATSAPP_GRAPH_VERSION` | versão da Graph API da Meta, igual para todas as empresas (o token, a conta e o segredo do aplicativo são de cada empresa, informados em Configurações → WhatsApp; os números são cadastrados no painel) |
| `GEMINI_API_KEY`, `GEMINI_TRANSCRIPTION_MODEL` | transcrição principal |
| `OPENAI_API_KEY`, `OPENAI_TRANSCRIPTION_MODEL` | transcrição de reserva |
| `AWS_*` | disco `s3` da mídia; tudo fica na pasta com o nome do produto (raiz em `config/filesystems.php`) |
