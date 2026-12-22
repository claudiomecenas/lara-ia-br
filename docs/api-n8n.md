# API para o n8n (workflow da IA)

Rotas que o workflow da IA chama no sistema, sempre no subdomínio da empresa. Base: `{endereço da empresa}/api/integrations`, por exemplo `https://acme.exemplo.test/api/integrations`; o domínio do produto sem subdomínio não atende a API. O contrato formal das rotas está em `.spec/features/fase-0-fundacao/openapi.yaml` e o da chamada no sentido contrário em `.spec/features/fase-1-empresas/openapi.yaml`; os nós do workflow, em `docs/ia/workflow.md`; o prompt, em `docs/ia/prompt.md`.

São seis rotas, e nenhuma outra:

| Método | Rota | Para quê |
|---|---|---|
| `POST` | `/whatsapp/inbound` | recebe o objeto `value` do webhook da Meta (o fluxo deixou de usar; ver abaixo) |
| `POST` | `/ai-fallback` | registra que o provedor principal de IA falhou |
| `GET` | `/conversations/{conversation}` | estado da conversa com o histórico |
| `POST` | `/conversations/{conversation}/ai-messages` | grava a resposta da IA |
| `POST` | `/conversations/{conversation}/handoff` | entrega a conversa da IA à equipe |
| `POST` | `/conversations/{conversation}/close` | a IA fecha a conversa |

`{conversation}` é o id numérico da conversa; as rotas de conversa aceitam também as simulações.

## Autenticação, limite e erros

Todas exigem o header `X-Integration-Secret` com o segredo da API da empresa do host, que é uma configuração da empresa, guardada cifrada no banco dela (middleware `integration.secret`; `App\Support\TenantSettings`). Esse segredo vale só neste sentido, do n8n para a API: o sistema nunca o manda ao n8n (ver "Dois segredos distintos"). Empresa sem segredo gravado responde 404 nas rotas; o segredo de uma empresa no subdomínio de outra responde 401. Limite: 300 requisições por minuto por IP, contado por empresa. Respostas sempre em JSON; erros trazem `message` em português.

| Código | Quando |
|---|---|
| 401 | header ausente ou segredo errado (`Segredo de integração inválido.`) |
| 404 | empresa sem segredo gravado, conversa inexistente nesta empresa, ou host sem empresa pronta |
| 409 | a operação não se aplica ao estado da conversa (fechada, com humano, sem etapa humana ativa, motivo indisponível) |
| 422 | corpo inválido (`message` + `errors`, por campo) |
| 429 | limite de requisições |

### Dois segredos distintos

| Segredo | Header | Sentido | Onde fica |
|---|---|---|---|
| da plataforma, um só para todas as empresas | `X-Platform-Secret` | o sistema chama o webhook do n8n | `N8N_PLATFORM_SECRET` no `.env` do sistema; no n8n, a credencial `Plataforma (X-Platform-Secret)` |
| da API da empresa | `X-Integration-Secret` | o n8n chama `/api/integrations/*` no subdomínio da empresa | no sistema, nas configurações da empresa (gerado na criação da empresa, pela tela "Nova empresa" do painel da plataforma ou por `tenants:create`, trocado por `tenants:settings <empresa> --new-secret`, mostrado uma única vez); no n8n, a credencial `Atendimento (X-Integration-Secret)` |

Um não serve no lugar do outro, e os dois devem ter valores diferentes. Quem conhece o segredo da plataforma só consegue pedir uma resposta da IA; não consegue ler nem gravar nada pela API.

## Fluxo esperado do workflow

1. **O produto aciona o n8n.** A Meta entrega as mensagens e os avisos de entrega no webhook da própria empresa, no sistema (`/webhooks/whatsapp`, descrito abaixo e em `docs/envio-whatsapp.md`), e não fala mais com o n8n. Quando uma mensagem é gravada agora numa conversa aberta com a IA, o sistema chama o webhook do n8n (ver "No sentido contrário") com `conversation_id`, `message_id` e `company_url`, por um job em fila (`TriggerAiReply`) com até 3 tentativas, uma vez por conversa por lote, com a mensagem mais nova.
2. A IA roda **só** para mensagem gravada agora numa conversa com a IA. **Mensagem duplicada não aciona a IA de novo**: a Meta entrega cada mensagem pelo menos uma vez e a reenvia quando o webhook demora, e o reenvio volta como duplicado, sem chamar o n8n. Se a resposta anterior não chegou a ser gravada, a rede de segurança é a vigia `ai:watch-replies`, que avisa a equipe, e o botão "Fazer a IA responder" do Chat.
3. **Agrupamento.** O lead costuma mandar várias mensagens seguidas. O n8n espera alguns segundos (campo `debounce_seconds` do nó "Configuração", padrão 5) e consulta `GET /conversations/{conversation}`. Se o último item `inbound` do `history` tem `id` maior que o `message.id` desta execução, chegou mensagem mais nova: esta execução para, e a da mensagem mais nova responde a todas. Também para se a conversa não está mais com a IA (`with_ai = false`). Daqui em diante vale o `history` recém-consultado.
4. **Teto.** Com `ai_messages.remaining = 0`, o n8n não chama o modelo e entrega direto (`handoff` com a nota `Limite de mensagens atingido; ver histórico`). É rede de segurança: o prompt já manda a IA encerrar a coleta e entregar com despedida antes do teto.
5. **Modelo.** O n8n monta o prompt com `conversation`, `ai_messages`, `ai`, `knowledge`, `now`, `previous` (resumos e a última conversa na íntegra) e `history` (a conversa atual inteira). O nome do lead vem de `conversation.contact.name`, e "já conversou antes" vem de `previous`. Imagem e PDF da última leva do lead são baixados da Meta pelo `media_id` e anexados; áudio já vem transcrito no `body`. Não há memória no n8n: tudo vem destas respostas. O modelo devolve JSON com `reply`, `action` (`none`, `handoff`, `close`), `reason`, `summary` e `language`.
6. **Envio e gravação.** O n8n envia `reply` pela Meta e **só depois** grava em `POST /conversations/{conversation}/ai-messages`, com o `wamid` do envio. Nessa ordem, um histórico que termina sem `ai` quer dizer que a resposta não foi entregue.
7. **Ação.** `handoff`: `POST /conversations/{conversation}/handoff` com o resumo; a conversa sai da etapa da IA e fica pendente para a equipe. `close`: `POST /conversations/{conversation}/close` com o motivo e o resumo; a conversa fecha sem passar pela equipe e acende o sino no painel. `none`: a IA espera a próxima mensagem.
8. **IA de Fallback.** Se o provedor principal falha e a IA de Fallback está ligada no workflow, o n8n repete o pedido no outro provedor e registra o incidente em `POST /ai-fallback`.
9. Mensagem numa conversa que não está com a IA, recusada (telefone ou número não reconhecido) ou ignorada (reação) é só registrada pelo webhook da empresa, sem acionar o n8n; a equipe responde pelo painel.

Lead que para de responder não recebe cobrança: o comando agendado `ai:close-silent` fecha a conversa depois de `AI_SILENCE_HOURS` (ver abaixo).

## Webhook da empresa (a Meta chama o sistema)

Não é rota de `/api/integrations`: é o endereço em que a Meta entrega os eventos do WhatsApp de cada empresa, `https://{subdomínio}.{domínio do produto}/webhooks/whatsapp`, mostrado na tela Configurações → WhatsApp com o código de verificação da empresa. `GET` confere `hub.mode`, `hub.verify_token` e `hub.challenge` (200 com o desafio, 403 nos demais casos); `POST` recebe o envelope da Meta assinado em `X-Hub-Signature-256` com o segredo do aplicativo da empresa (401 com assinatura ausente ou errada, 404 sem segredo gravado, 200 depois de tratar o lote, 500 quando um item falha por erro inesperado, para a Meta reenviar). Cada `value` do envelope passa pelas mesmas regras de `POST /whatsapp/inbound` abaixo: mensagens, avisos de entrega, número não cadastrado recusado e idempotência pelo `wamid`. Não usa `X-Integration-Secret` nem o limite de 300 por minuto. Descrição completa em `docs/envio-whatsapp.md` (seção 3); contrato formal em `.spec/features/fase-2-whatsapp/openapi.yaml`.

## `POST /whatsapp/inbound`

**O fluxo deixou de usar esta rota.** Com o webhook da empresa, a Meta entrega as mensagens direto no sistema, e o workflow não chama mais o inbound. A rota continua existindo e respondendo do mesmo jeito, sem mudança de formato; ela não aciona a IA.

Corpo: o objeto `value` do webhook da Meta. `messages`, `contacts`, `statuses` e `metadata` são opcionais. Cada item de `messages` precisa de `id` (até 100 caracteres) e `from` (até 30); `type` é opcional (até 30).

- **`metadata.phone_number_id`** diz por qual número da empresa a mensagem chegou. A conversa passa a ser desse número (as respostas saem por ele) e a janela de 24 horas dele é reaberta. Se o número não está cadastrado em "Números do WhatsApp", ou está inativo, o item volta `invalid` com `error: "Número não cadastrado: <id>"` e nada é gravado. Sem `metadata`, ou enquanto nenhum número estiver cadastrado, a mensagem é aceita e a conversa fica sem número (sai pelo padrão).
- **`messages[].context.id`** vem quando o cliente responde citando uma mensagem: é o `wamid` da citada. O sistema liga a citação só a uma mensagem com esse `wamid` numa conversa do mesmo contato; se não acha, grava sem citação.
- **`statuses`** (enviada, entregue, lida, falhou) atualizam a situação das mensagens que a equipe enviou pelo painel, achadas pelo `wamid`. Status de mensagem que o sistema não enviou (as da IA) é ignorado. Evento só com `statuses` responde `{ "results": [], "statuses_applied": N }`.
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
        { "id": 309, "type": "ai", "kind": "text", "body": "Olá! Como posso ajudar?", "author": null, "media_id": null, "reply_to": null, "created_at": "2026-10-15T17:03:10+00:00" },
        { "id": 310, "type": "inbound", "kind": "audio", "body": "Transcrevendo…", "author": null, "media_id": "MIDIA_EXEMPLO", "reply_to": { "id": 309, "type": "ai", "author": "ai", "excerpt": "Olá! Como posso ajudar?" }, "created_at": "2026-10-15T17:03:40+00:00" }
      ],
      "previous": [
        { "id": 31, "opened_at": "2026-08-01T12:00:00+00:00", "closed_at": "2026-08-02T15:00:00+00:00", "reason": "Contratou", "summary": "Pediu orçamento e fechou.", "messages": [ { "id": 120, "type": "inbound", "kind": "text", "body": "Bom dia", "author": null, "media_id": null, "reply_to": null, "created_at": "2026-08-01T12:00:00+00:00" } ] },
        { "id": 18, "opened_at": "2026-05-10T12:00:00+00:00", "closed_at": "2026-05-10T18:00:00+00:00", "reason": "Preço", "summary": "Achou o valor alto." }
      ],
      "has_more_previous": false,
      "ai_messages": { "sent": 1, "limit": 30, "remaining": 29 },
      "ai": { "name": "IA", "google_reviews_url": "https://example.com/avaliacoes", "business_hours": "de segunda a sábado, das 8h às 20h" },
      "knowledge": [],
      "now": "2026-10-15T14:03:42-03:00",
      "message": { "id": 310, "type": "inbound", "kind": "audio", "body": "Transcrevendo…", "author": null, "media_id": "MIDIA_EXEMPLO", "reply_to": null, "created_at": "2026-10-15T17:03:40+00:00" }
    },
    { "wamid": "wamid.EXEMPLO3", "status": "ignored" },
    { "wamid": "wamid.EXEMPLO4", "status": "invalid", "error": "Telefone não reconhecido: 123" }
  ],
  "statuses_applied": 0
}
```

- `status`: `recorded` (gravada agora), `duplicate` (mesmo `wamid` já gravado; devolve a conversa daquela mensagem, que pode já estar fechada, com `with_ai: false`, sem gravar de novo), `ignored` (reação), `invalid` (telefone que não normaliza ou número da empresa não cadastrado; traz `error`).
- `ignored` e `invalid` trazem só `wamid`, `status` (e `error`). Conversa fora da IA traz só `conversation` e `message`. Conversa aberta e com a IA traz também o estado com histórico: `history`, `previous`, `has_more_previous`, `ai_messages`, `ai`, `knowledge` e `now`.

### Bloco `conversation`

- `with_ai`: a conversa está aberta e na etapa atendida pela IA.
- `closed`: a conversa está fechada. `closing_reason`: o nome do motivo de fechamento (por exemplo `Preço`), ou `null` com a conversa aberta.
- `stage`: o nome da etapa; `null` em conversa fechada cuja etapa foi excluída.
- `returning`: o contato já teve conversa antes desta.
- `is_simulation`: `true` para conversas do Simulador da IA; o workflow não envia WhatsApp para elas.
- `whatsapp`: `{ "phone_number_id": "...", "label": "..." }`, o número da empresa pelo qual a conversa acontece (o da última mensagem do cliente, ou o padrão). O workflow envia a resposta da IA por esse `phone_number_id`. `null` em simulação e quando não há número ativo cadastrado; nesse caso o workflow usa o `whatsapp_phone_number_id` do nó "Configuração".
- `contact`: `id`, `name` e `phone` (canônico, E.164 com `+`).

### Mensagens (`history`, `previous[0].messages`, `message`)

Cada item tem `id`, `type`, `kind`, `body`, `author`, `media_id`, `reply_to` e `created_at`.

- `history`: as mensagens da conversa atual (`inbound`, `outbound`, `ai`, `note`; eventos não entram), da mais antiga para a mais nova, até o teto `N8N_HISTORY_MAX_MESSAGES` (padrão 500).
- `type` `note`: só as notas que a IA pode ler. `author` é `ai` para a nota da própria IA e `team` para a orientação que a equipe escreveu enquanto a conversa estava com a IA (só no `history` da conversa atual). As outras notas da equipe, as das transferências e os alertas do sistema nunca vêm. Nos outros tipos, `author` é `null`.
- `kind` por tipo da Meta: `text`, `audio` (`body` = transcrição quando já existe; antes disso, `Transcrevendo…`), `image` (`body` = legenda ou `[Imagem]`), `document` (legenda, nome do arquivo ou `[Documento]`), `sticker` (`[Figurinha]`), `location` (`Localização: nome, endereço (lat, long)`), `contacts` (uma linha `Contato: Nome, telefones` por contato de agenda, sem os e-mails), `unsupported` (`[Mensagem não suportada: tipo]`). `reaction` não grava.
- `media_id`: o id da mídia na Meta, ou `null`.
- `reply_to`: `null`, ou a mensagem citada: `id`, `type` (`inbound`, `outbound`, `ai`), `author` (`lead`, `team`, `ai`) e `excerpt` (até 140 caracteres). No bloco `message` avulso vem sempre `null`; a citação aparece no item correspondente do `history`.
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
  "now": "2026-10-19T14:32:00-03:00"
}
```

- `previous`: até três conversas anteriores fechadas do contato, da mais recente para a mais antiga; a primeira com `messages` na íntegra, as outras só com `reason` e `summary`. `has_more_previous` indica se há outras.
- `ai_messages`: `sent` conta as mensagens `ai` da conversa atual; `limit` é `N8N_AI_MESSAGE_LIMIT` (padrão 30); `remaining` = `limit - sent`, nunca negativo.
- `ai`: configuração da IA vinda do `.env`: `name` (`N8N_AI_NAME`, padrão `IA`), `google_reviews_url` (`AI_GOOGLE_REVIEWS_URL`, `null` se vazio) e `business_hours` (`AI_BUSINESS_HOURS`, padrão `em horário comercial`). O prompt não tem nada disso fixo.
- `knowledge`: o que a equipe ensinou em Cadastros → Conhecimento da IA e está em vigor (situação "Ativo" e dentro do "vale até", contado no dia de São Paulo), em ordem de título: `title`, `keywords` (como os clientes chamam o assunto; `null` se vazio) e `content`. Lista vazia quando não há nada. Conversa do Simulador recebe também os registros "Em teste"; conversa de verdade, nunca. No máximo 30 registros de até 1.000 caracteres. O workflow preenche com ela o `{{knowledge}}` do prompt.
- `now`: data e hora atuais no fuso de exibição da empresa, padrão São Paulo (ISO 8601 com o deslocamento), para a IA entender "amanhã" e datas sem ano.
- `message.id` é o que o n8n compara no agrupamento das mensagens picadas.

Respostas 5xx ou 409 no inbound são seguras de repetir: a gravação é idempotente pelo `wamid`.

## `GET /conversations/{conversation}`

Resposta `200` com `conversation`, `history`, `previous`, `has_more_previous`, `ai_messages`, `ai`, `knowledge` e `now`, no mesmo formato do inbound, sempre com o histórico (mesmo com humano ou fechada). É a consulta do agrupamento de mensagens picadas e serve para depurar. 404 se a conversa não existe.

## `POST /conversations/{conversation}/ai-messages`

Corpo:

```json
{ "body": "texto", "wamid": "wamid.EXEMPLO5" }
```

- `body` (obrigatório, até 4.000 caracteres): a resposta da IA, gravada com o nome de `N8N_AI_NAME`.
- `wamid` (opcional, até 100 caracteres): o id que a Meta devolveu no envio. Serve para o cliente poder citar a mensagem depois e para a gravação ser idempotente.

Resposta `201` quando grava uma mensagem nova:

```json
{
  "message": { "id": 311, "type": "ai", "kind": "text", "body": "texto", "author": null, "media_id": null, "reply_to": null, "created_at": "2026-10-15T17:04:00+00:00" },
  "ai_messages": { "sent": 5, "limit": 30, "remaining": 25, "limit_reached": false }
}
```

Resposta `200`, com o mesmo formato, quando o `wamid` já é de uma mensagem da IA desta conversa: devolve a existente, sem gravar de novo nem contar atividade. `wamid` já usado por qualquer outra mensagem (outra conversa ou outro tipo) grava a resposta sem ele.

`ai_messages` já conta a mensagem gravada; `limit_reached` é `true` quando `sent >= limit`. **O limite nunca gera 409**: a mensagem já foi entregue ao lead quando o n8n a grava, e recusá-la quebraria a regra do `duplicate`. Quem trava é o n8n, que não chama o modelo com `remaining = 0`.

409 só se a conversa está fechada ou fora da etapa da IA.

## `POST /conversations/{conversation}/handoff`

Corpo: `{ "summary": "texto" }` (obrigatório, até 4.000 caracteres). Move a conversa para a etapa que recebe as entregas da IA (`stages.receives_ai_handoff`; sem etapa marcada e ativa, a primeira etapa humana ativa), sem atendente, com o resumo como nota interna da IA. A conversa entra esperando resposta. Resposta `200`, só com o bloco `conversation`:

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
{ "conversation_id": 42, "message_id": 1001, "company_url": "https://acme.exemplo.test" }
```

- `conversation_id` e `message_id`: ids no banco da empresa.
- `company_url`: o endereço da empresa em que a chamada nasceu, isto é, a base da URL do subdomínio dela, com esquema e host e sem barra no fim. O esquema e a porta vêm de `APP_URL` e o host é o subdomínio mais o domínio do produto, também quando a chamada parte de job ou comando. O workflow usa esse endereço como base das chamadas a `/api/integrations/*` daquela execução.

O segredo da API de uma empresa nunca aparece nessa requisição, nem em header nem no corpo. Com `N8N_SIMULATION_WEBHOOK_URL` ou `N8N_PLATFORM_SECRET` vazio a chamada é "não configurada": nada é enviado, o simulador avisa e não deixa começar, o botão "Fazer a IA responder" não aparece e a mensagem que chega pelo webhook da empresa é só gravada.

O nó do webhook confere o header com a credencial `Plataforma (X-Platform-Secret)` (errado → 403) e segue pelo caminho normal: agrupamento, `GET /conversations/{conversation}`, teto, modelo, gravação e ação. Quando `conversation.is_simulation` vem `true`, o envio pelo WhatsApp é pulado, e a resposta da IA chega à tela do simulador pelo `POST /conversations/{conversation}/ai-messages`. Tempo limite da chamada: `N8N_SIMULATION_TIMEOUT` (padrão 5 s); falha grava um evento na conversa e avisa na tela. No código, é `N8nClient::triggerSimulation` e `N8nClient::triggerReply`. Detalhes dos nós em `docs/ia/workflow.md`, seção "Simulação".

Enquanto o workflow guardar o segredo da API de uma única empresa (até a fase 3), o Simulador, o "Fazer a IA responder" e a resposta automática às mensagens do webhook funcionam só para essa empresa. Nas outras, o passo de operação é desligar "atendida pela IA" na etapa (tela de Etapas), para as conversas novas irem direto à equipe (ver `docs/ia/workflow.md`). Se ficar ligado, o workflow chama a API no endereço certo, a API recusa o segredo (401) e a tela mostra o aviso de sempre, "A IA não respondeu desta vez".

## Comandos agendados ligados à IA

Rodam no sistema (`routes/console.php`) e precisam do scheduler do Laravel:

- **`ai:close-silent`**, a cada hora. Fecha com o motivo "Sem resposta" (chave `no_reply`) as conversas abertas na etapa da IA em que a última mensagem é da IA e o lead está calado há mais de `AI_SILENCE_HOURS` (padrão 24). O resumo é automático (`Lead parou de responder em 19/10 14:32 após 5 mensagens da IA. Último assunto: ...`) e o fechamento **não** acende o sino. Conversa em que o lead escreveu por último e a IA não respondeu não é fechada: fica com a IA para a equipe assumir. Se o lead escrever depois, abre conversa nova e a IA o recebe como alguém que retorna.
- **`ai:watch-replies`**, a cada minuto. Marca e avisa as conversas em que o lead espera resposta da IA há mais de `AI_REPLY_ALERT_MINUTES` (padrão 5). A conversa continua com a IA.
- **`ai:abandon-simulations`**, a cada hora. Encerra como abandonadas as simulações sem atividade há mais de 2 horas.

## Mídia e transcrição

Áudio, imagem e PDF (este até 10 MB) são baixados da Meta por um job na fila `media` (`ProcessInboundMedia`) e guardados no disco `s3`, dentro da pasta do bucket que leva o nome do produto (`Str::slug(config('app.name'))`). Imagens são reduzidas para JPEG com o lado maior em até 1024 px (até cerca de 300 KB); áudio e PDF são guardados como chegam. O áudio é transcrito (Gemini; OpenAI de reserva) e o `body` passa a ser o texto; sem fala, `Áudio sem fala reconhecível`; falha, `Não foi possível transcrever o áudio`. Documento que não é PDF ou passa de 10 MB vira `[Documento não suportado]`. A IA lê a transcrição; o n8n espera o `Transcrevendo…` virar texto (ver `docs/ia/workflow.md`).

Rodar as filas: `vendor/bin/sail artisan queue:work --queue=whatsapp,media,default`.

## Variáveis do `.env`

O segredo da API (`X-Integration-Secret`) e o fuso de exibição não são variáveis do `.env`: são configurações de cada empresa, trocadas por `tenants:settings`. As credenciais do WhatsApp também são da empresa, informadas na tela Configurações → WhatsApp.

| Variável | Uso |
|---|---|
| `N8N_PLATFORM_SECRET` | segredo da plataforma, um só para todas as empresas, que o sistema manda ao n8n no header `X-Platform-Secret`; vazio, o simulador avisa e não deixa começar, e o botão "Fazer a IA responder" não aparece |
| `N8N_AI_NAME` | nome da IA (padrão `IA`) |
| `N8N_HISTORY_MAX_MESSAGES` | teto do histórico (padrão 500) |
| `N8N_AI_MESSAGE_LIMIT` | máximo de mensagens da IA por conversa (padrão 30) |
| `N8N_SIMULATION_WEBHOOK_URL` | URL de produção do webhook `ia-simulacao` do workflow (ex.: `https://SEU-N8N/webhook/ia-simulacao`); vazia, o simulador avisa e não deixa começar, e o botão "Fazer a IA responder" não aparece |
| `N8N_SIMULATION_TIMEOUT` | tempo limite da chamada ao webhook, em segundos (padrão 5) |
| `AI_GOOGLE_REVIEWS_URL` | link das avaliações no Google que a IA pode mandar ao lead; fica só no `.env` |
| `AI_BUSINESS_HOURS` | texto do horário do atendimento humano (ex.: `de segunda a sábado, das 8h às 20h`; padrão `em horário comercial`) |
| `AI_SILENCE_HOURS` | horas de silêncio do lead até `ai:close-silent` fechar a conversa (padrão 24) |
| `AI_REPLY_ALERT_MINUTES` | minutos de espera do lead até o aviso de IA sem responder (padrão 5) |
| `AI_REPLY_ALERT_EMAILS` | quem recebe o e-mail desse aviso, separados por vírgula; vazio, só o sino |
| `AI_FALLBACK_ALERT_EVERY_MINUTES` | janela entre e-mails do mesmo tipo de incidente de IA (padrão 60) |
| `MAIL_*` | SMTP dos e-mails de aviso; sem ele, só o log |
| `WHATSAPP_GRAPH_VERSION` | versão da Graph API da Meta, igual para todas as empresas (o token, a conta e o segredo do aplicativo são de cada empresa, informados em Configurações → WhatsApp; os números são cadastrados no painel) |
| `GEMINI_API_KEY`, `GEMINI_TRANSCRIPTION_MODEL` | transcrição principal |
| `OPENAI_API_KEY`, `OPENAI_TRANSCRIPTION_MODEL` | transcrição de reserva |
| `AWS_*` | disco `s3` da mídia; tudo fica na pasta com o nome do produto (raiz em `config/filesystems.php`) |
