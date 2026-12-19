# Workflow da Bela no n8n

Como o n8n liga o número da Seu Transfer na Meta à Bela e ao Lara Atende. A API que ele chama está em `docs/api-n8n.md`; o prompt, em `docs/ia/prompt.md`. Decisões em `docs/superpowers/specs/2026-10-19-bela-sdr-design.md`, seção "n8n: workflow da Bela".

> **`workflow.json` é um ponto de partida, nunca executado.** O arquivo `docs/ia/workflow.json` implementa os nós abaixo para importar no n8n, mas foi escrito sem o número da Meta e sem rodar num n8n real. Depois de importar, confira cada nó, ligue as credenciais e teste com o roteiro do fim deste documento antes de ativar. A cópia que vale é sempre a do repositório: o que mudar no n8n volta para cá (exporte e substitua o arquivo).

## Visão geral

O n8n não tem memória. A cada mensagem do lead ele pergunta tudo ao Lara Atende (histórico, conversas anteriores, contexto do contato, teto, configuração da Bela), chama o modelo, envia a resposta pela Meta, grava a resposta no Lara Atende e executa a ação que o modelo pediu (seguir, transferir ou fechar).

```
Meta ─► Webhook ─► Inbound ─► Filtro ─► (por conversa) Agrupamento ─► Teto ─► Mídia ─► Modelo ─► Conferência ─► Envio ─► Gravação ─► Ação
                                                                                          └► Reserva + incidente
```

## Nós, em ordem

Os nomes entre aspas são os do `workflow.json`.

### 1. Webhook da Meta

- **"Webhook Meta (verificação)"**, `GET /webhook/bela-whatsapp`: a Meta confirma o endereço mandando `hub.mode=subscribe`, `hub.verify_token` e `hub.challenge`. **"Responder verificação"** devolve o `hub.challenge` com 200 quando o token confere com `WHATSAPP_VERIFY_TOKEN`, e 403 caso contrário.
- **"Webhook Meta (mensagens)"**, `POST /webhook/bela-whatsapp`: responde 200 na hora (a Meta reenvia quando o webhook demora) e segue em segundo plano.
- **"Extrair value"**: de cada `entry[].changes[]` com `field = messages`, pega o objeto `value` que tem `messages` ou `statuses`, de qualquer número. Quem recusa número não cadastrado é o Lara Atende (`invalid`, "Número não cadastrado"); os avisos de status (enviada, entregue, lida, falhou) seguem até o "Inbound", que atualiza as mensagens da equipe, e param no "Filtro", porque não trazem `results`.

### 2. Inbound

**"Inbound"**: `POST {lara_atende_url}/api/integrations/whatsapp/inbound` com o `value`, sem alterar. Idempotente pelo `wamid`, então repete até 3 vezes em erro.

### 3. Filtro

**"Filtro"**: de cada item de `results`, segue só se `status = recorded` e `conversation.with_ai = true`, ou `status = duplicate` com `with_ai = true` e o último item de `history` não é `ai` (a resposta anterior não chegou a ser gravada). Guarda `conversation_id`, `message.id` e o `wa_id` do lead (o `from` original da Meta, usado no envio). Se o mesmo webhook trouxer várias mensagens da mesma conversa, fica só a mais nova.

**"Um por vez"** processa uma conversa de cada vez; todo caminho termina voltando a ele.

### 3a. Agrupamento das mensagens picadas

**"Aguardar agrupamento"** espera `BELA_DEBOUNCE_SECONDS` (padrão 5). **"Consultar conversa"** chama `GET /conversations/{id}`. **"Decidir"** para a execução (rota `skip`) quando:

- a conversa não está mais com a IA (`with_ai = false`: alguém da equipe assumiu, ou fechou);
- o último item `inbound` do `history` tem `id` maior que o `message.id` desta execução: chegou mensagem mais nova, e a execução dela responde a todas;
- a última fala (fora notas) não é do lead: já foi respondida.

Se a última leva do lead tem áudio ainda com `Transcrevendo…`, volta a esperar (até 3 vezes) para a Bela ler a transcrição. Daqui para a frente, o workflow usa o `history` recém-consultado, não o do inbound.

### 4. Teto

Ainda em **"Decidir"**: com `ai_messages.remaining = 0`, não chama o modelo e vai a **"Handoff por limite"**, que transfere com a nota fixa `Limite de mensagens atingido; ver histórico`. É rede de segurança: o prompt já manda a Bela transferir com despedida quando `remaining` chega a 1.

### 5. Mídia

Quando a última leva do lead tem imagem ou documento: **"Mídia: listar"** (um item por `media_id`), **"Mídia: obter URL"** (`GET graph.facebook.com/{versão}/{media_id}` com o token da Meta, devolve a `url`), **"Mídia: baixar"** (`GET` na `url`, também com o token) e **"Mídia: anexar"** (imagem JPEG/PNG/GIF/WebP até 5 MB e PDF até 10 MB viram blocos base64 para a Anthropic e para a reserva). Falha no download não interrompe: a Bela vê a legenda no `history` e pede a informação por texto.

Áudio não é baixado: o Claude não ouve áudio, e o Lara Atende já transcreve (Gemini, OpenAI de reserva). Por isso a espera do passo 3a. (A spec previa baixar o áudio sem transcrição; isso só faria sentido com um modelo que ouve.)

### 6. Modelo

- **"Modelo: prompt da Bela (colar aqui)"**: nó Set com o campo `system_prompt`. **O prompt fica colado aqui**, copiado do bloco entre cercas de `docs/ia/prompt.md`. O `workflow.json` já vem com a versão do dia da exportação; a cada mudança no repositório, cole de novo.
- **"Montar pedido"**: troca `{{ai.name}}`, `{{ai.business_hours}}` e `{{ai.google_reviews_url}}` pelo bloco `ai` da API; corta o prompt em três, nos títulos `## Conhecimento ensinado pela equipe` e `## Dados desta conversa`; preenche `{{knowledge}}` com a lista `knowledge` da API (o que a equipe cadastrou em Conhecimento da Bela e está em vigor), um bloco `### título` por assunto, com a linha "Como os clientes chamam" quando há palavras-chave, ou `(nada cadastrado no momento)` quando a lista vem vazia ou a API ainda não a envia; formata `history` e `previous` em linhas `[dd/mm hh:mm] Autor: texto` no fuso de São Paulo; quando a mensagem traz `reply_to` (o que o lead citou ao usar a função de responder do WhatsApp; a API envia `id`, `type`, `author` e `excerpt`), o autor vira `Lead (respondendo a "trecho" de Bela|Equipe|Lead)`, com `ai` dando o nome da Bela, `team` dando `Equipe` e `lead` dando `Lead`, e aspas duplas do trecho trocadas por simples; sem `reply_to` (API antiga) a linha é a de sempre; nota da equipe (`type` `note` com `author` `team`, que a API só envia para a orientação escrita enquanto a conversa estava com a Bela) leva o rótulo `Orientação da equipe` e a nota da própria IA segue como `Nota interna` (sem `author`, como em código antigo, tudo continua `Nota interna`); preenche `{{contact_name}}` (o nome do contato no Lara Atende, lido de `conversation.contact.name`; `(sem nome)` quando vem vazio), `{{ai_messages}}`, `{{now}}` (com o dia da semana), `{{previous}}` (as conversas anteriores, a única fonte de quem já conversou) e `{{history}}`. Monta dois pedidos: o da Anthropic e o da reserva.
- **"Modelo Anthropic"**: `POST https://api.anthropic.com/v1/messages` com o campo `anthropic_model` do nó "Configuração" (padrão `claude-sonnet-5`, decisão 15 do dono), `anthropic-version: 2023-06-01`, `output_config.format` com o esquema JSON do turno (`reply`, `action`, `reason`, `summary`, `language`) e `output_config.effort: medium`. O `system` vai em três blocos: a parte fixa com `cache_control: ephemeral` (cache de prompt, já que ela se repete a cada mensagem), o conhecimento ensinado pela equipe, também com `cache_control` (muda só quando alguém mexe no cadastro, e mudar não derruba o cache da parte fixa), e a parte da conversa, sem cache. A mensagem do usuário leva os anexos e uma instrução curta.
- **"Validar resposta"**: lê o texto (ou `choices[0].message.content`, na reserva), faz `JSON.parse` e confere: `action` válida; `close` com `reason` em `price`, `disrespect` ou `other`; `handoff` e `close` com `summary`; `reply` até 4000 caracteres; `summary` até 4000 (`handoff`) ou 2000 (`close`). **"Resposta válida?"**: válida segue; inválida da primeira chamada repete uma vez em **"Modelo Anthropic (repetição)"**; inválida de novo (ou da reserva) vai a **"Handoff por falha da IA"**, que transfere com a nota `Falha da IA; ver histórico`.

### 7. Reserva

Erro do provedor na chamada à Anthropic (5xx, 429, 401, saldo, tempo esgotado) sai pela saída de erro do nó para **"Reserva ligada?"**:

- com `ai_fallback_enabled` = `true` no nó "Configuração", **"Modelo OpenAI (reserva)"** repete o pedido em `POST https://api.openai.com/v1/chat/completions` com o campo `openai_model` (e a credencial `OpenAI (Bearer)` no nó), o mesmo prompt e o mesmo esquema (`response_format: json_schema`). Se der certo, segue para "Validar resposta" e, em paralelo, **"Incidente: reserva usada"** chama `POST /api/integrations/ai-fallback` com `fallback_failed: false`. Se a reserva também falhar, **"Incidente: reserva falhou"** registra com `fallback_failed: true` e o fluxo vai a "Erro";
- com a reserva desligada, **"Incidente: sem reserva"** registra com `fallback_failed: true` e o fluxo vai a "Erro".

Não há estado de pausa: cada mensagem tenta a Anthropic primeiro. O Lara Atende grava o incidente no log e manda e-mail aos administradores no máximo uma vez por janela (`AI_FALLBACK_ALERT_EVERY_MINUTES`).

### 8. Envio, depois gravação

- **"Reconsultar conversa"**, **"Resposta ainda vale?"** e **"Enviar ou descartar"** (desde 2026-11-22): o modelo leva alguns segundos, e o lead pode mandar outra mensagem nesse meio-tempo. Antes de enviar, o workflow consulta a conversa de novo (`GET /conversations/{id}`, como "Consultar conversa") e descarta a resposta, voltando a "Um por vez" sem enviar, gravar nem executar a ação, quando há mensagem do lead com `id` maior que o `message_id` desta execução (a resposta não a leu) ou quando a conversa não está mais com a IA (a equipe assumiu ou fechou). A execução da mensagem nova responde a tudo: como a resposta descartada não é gravada, o "Decidir" dela vê o lead por último e chama o modelo. Antes disso, a resposta antiga era gravada e o "Decidir" da mensagem nova parava em "nada novo do lead para responder", e a mensagem nova ficava sem resposta (caso real de 2026-11-21: o lead escreveu "Um dia" e, sete segundos depois, "5 de dezembro"; a Bela perguntou "sábado 5 ou domingo 6?" e nunca leu a data). Sobra uma janela de menos de um segundo, entre a conferência e a gravação (o envio à Meta), em que o problema ainda pode acontecer.
- **"Tem resposta?"**: com `reply` vazio, pula para a ação.
- **"Enviar WhatsApp"**: `POST graph.facebook.com/{versão}/{phone_number_id}/messages`, onde o `phone_number_id` é o de `conversation.whatsapp` devolvido por "Consultar conversa" (o número pelo qual a conversa acontece) ou, se vier `null`, o `whatsapp_phone_number_id` do nó "Configuração", com `{ messaging_product: whatsapp, to: <wa_id>, type: text, text: { body: reply } }`. Sem repetição automática, para não mandar a mesma mensagem duas vezes.
- **"Gravar resposta"**: `POST /conversations/{id}/ai-messages` com o mesmo texto; repete até 3 vezes. Leva também `wamid`, o id da mensagem na Meta (`messages[0].id` da resposta de "Enviar WhatsApp"), para o Lara Atende reconhecer quando o cliente responder citando essa mensagem e para a repetição não gravar duas vezes (a repetida volta com 200 em vez de 201, e o nó trata qualquer 2xx como sucesso). A expressão fica vazia, nunca falha, quando não há id: é o caso da simulação, que não passa por "Enviar WhatsApp". A resposta traz `ai_messages` com `limit_reached`; a API nunca recusa por limite.

**Por que enviar antes de gravar.** A regra do `duplicate` depende disso: um histórico que termina sem mensagem `ai` quer dizer que a resposta não foi entregue ao lead, e a reentrega da Meta deve gerar a resposta de novo. Se o n8n gravasse antes e o envio falhasse, o histórico diria que o lead foi respondido sem ter sido. Na ordem envio → gravação, a única falha possível é o envio ter dado certo e a gravação não; por isso a gravação repete, e se ainda assim falhar, a execução termina em "Erro" para alguém olhar (o lead recebeu, mas o painel não mostra).

### 9. Ação

**"Ação"** lê `action`:

- `none`: fim; a Bela espera a próxima mensagem do lead;
- `handoff`: **"Transferir"**, `POST /conversations/{id}/handoff` com `summary`;
- `close`: **"Fechar"**, `POST /conversations/{id}/close` com `reason` e `summary`.

Um 409 aqui (alguém da equipe assumiu ou fechou no meio do caminho) é ignorado.

### 10. Erro

**"Erro"** (Stop and Error) recebe as falhas sem tratamento: os dois provedores fora, envio pela Meta recusado, gravação que não passou. A execução fica marcada como falha no histórico de execuções do n8n, com o id da conversa. Nada é mandado ao lead; a conversa continua na coluna da Bela e a equipe pode assumir pelo painel. Uma falha dessas interrompe também as outras conversas do mesmo webhook (raro: a Meta costuma mandar uma mensagem por chamada). Para ser avisado, configure um *error workflow* do n8n nas configurações do workflow.

### 11. Simulação

O Simulador da Bela (página "Simulador" do Lara Atende) testa a Bela sem a Meta. A mensagem do "lead" simulado entra no workflow no mesmo ponto das mensagens reais, de modo que agrupamento, "Decidir", teto, modelo, reserva, gravação, transferência e fechamento são exatamente os do WhatsApp:

- **"Webhook Simulação"**, `POST /webhook/bela-simulacao`: o Lara Atende chama com `{ "conversation_id": N, "message_id": M }` e o header `X-Integration-Secret` (contrato em `docs/api-n8n.md`). O nó exige autenticação por cabeçalho com a credencial `Lara Atende (X-Integration-Secret)`: header certo responde 200 na hora; errado ou ausente, o próprio n8n responde 403 e nada roda.
- **"Simulação: montar item"**: devolve `{ conversation_id, message_id, wa_id: null, status: "recorded" }`, o formato do "Filtro", e entra em **"Um por vez"**.
- **"É simulação?"**, entre "Tem resposta?" e "Enviar WhatsApp" (depois da conferência do passo 8, que vale também para a simulação): com `conversation.is_simulation = true` no `GET` de "Consultar conversa", pula o envio e vai direto a "Gravar resposta". A resposta aparece no simulador pelo tempo real do Lara Atende.

Fica de fora só o que é da Meta: recepção, inbound, filtro e mídia (o simulador manda só texto).

**O mesmo webhook serve ao botão "Fazer a Bela responder"** do Chat (desde 2026-11-23): numa conversa real com a Bela em que o lead espera resposta, o Lara Atende chama `POST /webhook/bela-simulacao` com a conversa e a última mensagem do lead (`N8nClient::triggerReply`). O caminho é o normal; como a conversa não é simulação, "É simulação?" segue para o envio pela Meta, que usa o telefone do contato (o `wa_id` vem nulo). O botão nasceu da pane de 22/11, quando o nó "Reconsultar conversa" ficou com a credencial errada e 31 leads ficaram sem resposta; quem avisa a falha é o próprio Lara Atende (`ai:watch-replies`), não o workflow.

Configuração:

- no n8n, a credencial `Lara Atende (X-Integration-Secret)` ligada ao nó "Webhook Simulação" (a mesma dos outros nós; valor = `N8N_INTEGRATION_SECRET` do Lara Atende);
- no `.env` do Lara Atende, `N8N_SIMULATION_WEBHOOK_URL` com a URL de **produção** do webhook (`https://SEU-N8N/webhook/bela-simulacao`; a URL de teste do n8n só vale com o editor aberto). Vazia, o simulador avisa e não deixa começar.

Segredo errado: o n8n responde 403, o Lara Atende grava na conversa o evento "Não foi possível acionar a Bela: … HTTP 403" e avisa na tela do simulador.

### Publicar o workflow pelo terminal: `ai:publish-workflow`

Comando **local** do Lara Atende que envia este `workflow.json` ao n8n pela API pública, no lugar de importar o arquivo à mão. Lê quatro variáveis direto do `.env` local (de propósito fora de `config/`), que nunca vão para o servidor:

| Variável | Uso |
|---|---|
| `N8N_API_URL` | base da API pública do n8n, com `/api/v1` (ex.: `https://SEU-N8N/api/v1`) |
| `N8N_API_KEY` | chave da API do n8n (*Settings* → *n8n API*); o comando nunca a imprime |
| `N8N_WORKFLOW_ID` | id do workflow no n8n |
| `N8N_WORKFLOW_NAME` | nome exato desse workflow no n8n; sem ela o comando recusa antes de chamar o n8n |

O que ele faz: recusa em `APP_ENV=production`; lê o workflow pelo id e **para sem alterar nada** se o nome não for exatamente o de `N8N_WORKFLOW_NAME` (o único workflow do n8n que este projeto pode tocar); copia, para cada nó do arquivo, as credenciais escolhidas no n8n para o nó de mesmo nome; envia `name`, `nodes`, `connections` e `settings`. Não ativa o workflow: depois de publicar, ligue as credenciais dos nós novos (se houver) e ative pelo n8n.

```bash
vendor/bin/sail artisan ai:publish-workflow
```

## Variáveis e credenciais

Segredos ficam em **credenciais** do n8n (tipo *Header Auth*), nunca em nó de código nem no JSON. O `workflow.json` referencia as credenciais só pelo nome; ao importar, o n8n pede para escolher ou criar cada uma.

| Credencial (nome no JSON) | Header | Valor |
|---|---|---|
| `Lara Atende (X-Integration-Secret)` | `X-Integration-Secret` | o `N8N_INTEGRATION_SECRET` do `.env` do Lara Atende |
| `Meta WhatsApp (Bearer)` | `Authorization` | `Bearer <WHATSAPP_TOKEN>` (token permanente do usuário de sistema da Meta) |
| `Anthropic (x-api-key)` | `x-api-key` | `ANTHROPIC_API_KEY` |
| `OpenAI (Bearer)` | `Authorization` | `Bearer <OPENAI_API_KEY>` |

Configurações sem segredo ficam no nó **"Configuração"** (Set), logo depois dos webhooks: abra o nó no n8n e edite os valores; os outros nós leem `$('Configuração').first().json.<campo>`. Nada de variável de ambiente (o dono não tem acesso ao servidor do n8n, e o recurso Variables é pago). O `ai:publish-workflow` preserva o que foi digitado nesse nó.

| Campo | Uso |
|---|---|
| `lara_atende_url` | URL base do Lara Atende, sem barra no fim (ex.: `https://atende.exemplo.invalido`) |
| `bela_debounce_seconds` | espera do agrupamento, em segundos (padrão 5) |
| `whatsapp_phone_number_id` | id do número principal na Meta: reserva do envio quando o Lara Atende não informa o número da conversa |
| `whatsapp_graph_version` | versão da Graph API (padrão `v23.0`, a mesma do Lara Atende) |
| `whatsapp_verify_token` | texto combinado com a Meta na verificação do webhook; fica no nó **"Configuração (verificação)"**, no caminho do webhook de verificação (um "Respond to Webhook" não pode ser alcançável pelos webhooks que respondem na hora, regra do n8n) |
| `anthropic_model` | modelo principal (padrão `claude-sonnet-5`) |
| `openai_model` | modelo da reserva, o mesmo do Agente do AppTransfer |
| `ai_fallback_enabled` | `true` liga a reserva |

O nó **"Entrada?"**, logo depois de "Configuração", separa mensagens da Meta de simulação (`body.conversation_id`); a verificação da Meta tem caminho próprio.

## Como importar e o que ajustar

1. No n8n: *Workflows* → *Import from File* → `docs/ia/workflow.json`. O workflow entra desativado, com o nome `Atendimento-IA` (se renomear no n8n, ponha o mesmo nome em `N8N_WORKFLOW_NAME`). Para atualizar um workflow já importado, use `ai:publish-workflow` (seção "Publicar o workflow pelo terminal"), que preserva as credenciais.
2. Crie as quatro credenciais da tabela e escolha cada uma nos nós HTTP que pedirem (os nós com credencial faltando ficam marcados).
3. Abra o nó "Configuração" e preencha os campos (ao menos `lara_atende_url`).
4. Confira o nó "Modelo: prompt da Bela (colar aqui)": o texto tem que ser igual ao bloco de `docs/ia/prompt.md` aprovado pelo dono.
5. Na Meta (app do número da Bela, produto WhatsApp → Configuration): URL de callback `https://<n8n>/webhook/bela-whatsapp`, token de verificação igual ao campo `whatsapp_verify_token` do nó "Configuração (verificação)", e assinatura do campo `messages`.
6. Ajustes prováveis depois do primeiro teste real:
   - o formato das chaves `hub.*` no nó de verificação (o nó já aceita tanto a chave `hub.mode` quanto o objeto `hub: { mode }`);
   - o objeto de erro na saída de erro dos nós HTTP (os incidentes leem `error.message` e `error.httpCode`);
   - a referência `$('Nó').first()` dentro do laço "Um por vez", se a versão do n8n não pegar a rodada atual;
   - a validação da assinatura `X-Hub-Signature-256` da Meta (não implementada; recomendada antes de abrir em produção, com o segredo do app numa credencial);
   - o envio quando a Meta recusar o `wa_id` (o nó usa o `from` original do webhook, que é o formato que a Meta espera).
7. Ative o workflow só depois do roteiro de teste abaixo.

## Roteiro de teste

Com o número de teste da Meta e o Lara Atende de homologação (ou local, exposto por túnel):

1. Verificação do webhook na Meta (200 com o challenge; token errado dá 403).
2. Lead novo do começo à transferência: a conversa sai da coluna da Bela com a nota no formato do prompt.
3. Três mensagens seguidas em poucos segundos: uma resposta só.
4. Lead que recusa o preço: fechada com o motivo "Preço", selo na aba Fechados e o sino acende.
5. Desrespeito duas vezes: fechada com "Desrespeito".
6. Foto de voucher e PDF de bilhete: a Bela confirma o que leu.
7. Áudio: a resposta usa a transcrição.
8. `N8N_AI_MESSAGE_LIMIT` baixo (por exemplo 3) no Lara Atende: a Bela transfere com despedida antes do fim.
9. Anthropic com chave errada e `ai_fallback_enabled` = `true` em "Configuração": responde pela OpenAI e o incidente aparece no log do Lara Atende (e no e-mail, com `MAIL_*` e o worker da fila).
10. Reentrega da Meta (`duplicate`) de uma mensagem já respondida: nada é reenviado.
