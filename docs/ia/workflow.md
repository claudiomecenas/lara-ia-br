# Workflow da IA no n8n

Como o n8n liga o número da empresa na Meta ao modelo de IA e ao sistema de atendimento (daqui em diante, "o sistema"). A API que ele chama, no subdomínio da empresa, está em `docs/api-n8n.md`; o prompt, em `docs/ia/prompt.md`.

> **`workflow.json` é um ponto de partida, nunca executado.** O arquivo `docs/ia/workflow.json` implementa os nós abaixo para importar no n8n, mas foi escrito sem o número da Meta e sem rodar num n8n real. Depois de importar, confira cada nó, ligue as credenciais e teste com o roteiro do fim deste documento antes de ativar. A cópia que vale é sempre a do repositório: o que mudar no n8n volta para cá (exporte e substitua o arquivo).

## Visão geral

O n8n não tem memória. A cada mensagem do lead ele pergunta tudo ao sistema (histórico, conversas anteriores, teto, configuração da IA), chama o modelo, envia a resposta pela Meta, grava a resposta no sistema e executa a ação que o modelo pediu (seguir, transferir ou fechar).

```
Meta ─► Webhook ─► Inbound ─► Filtro ─► (por conversa) Agrupamento ─► Teto ─► Mídia ─► Modelo ─► Conferência ─► Envio ─► Gravação ─► Ação
                                                                                          └► IA de Fallback + incidente
```

## Nós, em ordem

Os nomes entre aspas são os do `workflow.json`.

### 1. Webhook da Meta

- **"Webhook Meta (verificação)"**, `GET /webhook/ia-whatsapp`: a Meta confirma o endereço mandando `hub.mode=subscribe`, `hub.verify_token` e `hub.challenge`. **"Responder verificação"** devolve o `hub.challenge` com 200 quando o token confere com `WHATSAPP_VERIFY_TOKEN`, e 403 caso contrário.
- **"Webhook Meta (mensagens)"**, `POST /webhook/ia-whatsapp`: responde 200 na hora (a Meta reenvia quando o webhook demora) e segue em segundo plano.
- **"Extrair value"**: de cada `entry[].changes[]` com `field = messages`, pega o objeto `value` que tem `messages` ou `statuses`, de qualquer número. Quem recusa número não cadastrado é o sistema (`invalid`, "Número não cadastrado"); os avisos de status (enviada, entregue, lida, falhou) seguem até o "Inbound", que atualiza as mensagens da equipe, e param no "Filtro", porque não trazem `results`.

### 2. Inbound

**"Inbound"**: `POST {app_url}/api/integrations/whatsapp/inbound` com o `value`, sem alterar. A URL deste nó é montada só com `Configuração.app_url`: a Meta não diz de que empresa é a mensagem (ver "Endereço da API em cada nó"). Idempotente pelo `wamid`, então repete até 3 vezes em erro.

### 3. Filtro

**"Filtro"**: de cada item de `results`, segue só se `status = recorded` e `conversation.with_ai = true`, ou `status = duplicate` com `with_ai = true` e o último item de `history` não é `ai` (a resposta anterior não chegou a ser gravada). Guarda `conversation_id`, `message.id` e o `wa_id` do lead (o `from` original da Meta, usado no envio). Se o mesmo webhook trouxer várias mensagens da mesma conversa, fica só a mais nova.

**"Um por vez"** processa uma conversa de cada vez; todo caminho termina voltando a ele.

### 3a. Agrupamento das mensagens picadas

**"Aguardar agrupamento"** espera o campo `debounce_seconds` do nó "Configuração" (padrão 5 segundos). **"Consultar conversa"** chama `GET /conversations/{id}`. **"Decidir"** para a execução (rota `skip`) quando:

- a conversa não está mais com a IA (`with_ai = false`: alguém da equipe assumiu, ou fechou);
- o último item `inbound` do `history` tem `id` maior que o `message.id` desta execução: chegou mensagem mais nova, e a execução dela responde a todas;
- a última fala (fora notas) não é do lead: já foi respondida.

Se a última leva do lead tem áudio ainda com `Transcrevendo…`, volta a esperar (até 3 vezes) para a IA ler a transcrição. Daqui para a frente, o workflow usa o `history` recém-consultado, não o do inbound.

### 4. Teto

Ainda em **"Decidir"**: com `ai_messages.remaining = 0`, não chama o modelo e vai a **"Handoff por limite"**, que transfere com a nota fixa `Limite de mensagens atingido; ver histórico`. É rede de segurança: o prompt já manda a IA transferir com despedida quando `remaining` chega a 1.

### 5. Mídia

Quando a última leva do lead tem imagem ou documento: **"Mídia: listar"** (um item por `media_id`), **"Mídia: obter URL"** (`GET graph.facebook.com/{versão}/{media_id}` com o token da Meta, devolve a `url`), **"Mídia: baixar"** (`GET` na `url`, também com o token) e **"Mídia: anexar"** (imagem JPEG/PNG/GIF/WebP até 5 MB e PDF até 10 MB viram blocos base64 para a Anthropic e para a IA de Fallback). Falha no download não interrompe: a IA vê a legenda no `history` e pede a informação por texto.

Áudio não é baixado: o Claude não ouve áudio, e o sistema já entrega a transcrição no `history`. Por isso a espera do passo 3a.

### 6. Modelo

- **"Modelo: prompt da IA (colar aqui)"**: nó Set com o campo `system_prompt`. **O prompt fica colado aqui**, copiado do bloco entre cercas de `docs/ia/prompt.md`. O `workflow.json` já vem com a versão do dia da exportação; a cada mudança no repositório, cole de novo.
- **"Montar pedido"**: troca `{{ai.name}}`, `{{ai.business_hours}}` e `{{ai.google_reviews_url}}` pelo bloco `ai` da API; corta o prompt em três, nos títulos `## Conhecimento ensinado pela equipe` e `## Dados desta conversa`; preenche `{{knowledge}}` com a lista `knowledge` da API (o que a equipe cadastrou em Conhecimento da IA e está em vigor), um bloco `### título` por assunto, com a linha "Como os clientes chamam" quando há palavras-chave, ou `(nada cadastrado no momento)` quando a lista vem vazia ou a API ainda não a envia; formata `history` e `previous` em linhas `[dd/mm hh:mm] Autor: texto` no fuso de São Paulo; quando a mensagem traz `reply_to` (o que o lead citou ao usar a função de responder do WhatsApp; a API envia `id`, `type`, `author` e `excerpt`), o autor vira `Lead (respondendo a "trecho" de IA|Equipe|Lead)`, com `ai` dando o nome da IA, `team` dando `Equipe` e `lead` dando `Lead`, e aspas duplas do trecho trocadas por simples; sem `reply_to` (API antiga) a linha é a de sempre; nota da equipe (`type` `note` com `author` `team`, que a API só envia para a orientação escrita enquanto a conversa estava com a IA) leva o rótulo `Orientação da equipe` e a nota da própria IA segue como `Nota interna` (sem `author`, como em código antigo, tudo continua `Nota interna`); preenche `{{contact_name}}` (o nome do contato no sistema, lido de `conversation.contact.name`; `(sem nome)` quando vem vazio), `{{ai_messages}}`, `{{now}}` (com o dia da semana), `{{previous}}` (as conversas anteriores, a única fonte de quem já conversou) e `{{history}}`. Monta dois pedidos: o da Anthropic e o da IA de Fallback.
- **"Modelo Anthropic"**: `POST https://api.anthropic.com/v1/messages` com o campo `anthropic_model` do nó "Configuração" (padrão `claude-sonnet-5`), `anthropic-version: 2023-06-01`, `output_config.format` com o esquema JSON do turno (`reply`, `action`, `reason`, `summary`, `language`) e `output_config.effort: medium`. O `system` vai em três blocos: a parte fixa com `cache_control: ephemeral` (cache de prompt, já que ela se repete a cada mensagem), o conhecimento ensinado pela equipe, também com `cache_control` (muda só quando alguém mexe no cadastro, e mudar não derruba o cache da parte fixa), e a parte da conversa, sem cache. A mensagem do usuário leva os anexos e uma instrução curta.
- **"Validar resposta"**: lê o texto (ou `choices[0].message.content`, na IA de Fallback), faz `JSON.parse` e confere: `action` válida; `close` com `reason` em `price`, `disrespect` ou `other`; `handoff` e `close` com `summary`; `reply` até 4000 caracteres; `summary` até 4000 (`handoff`) ou 2000 (`close`). **"Resposta válida?"**: válida segue; inválida da primeira chamada repete uma vez em **"Modelo Anthropic (repetição)"**; inválida de novo (ou da IA de Fallback) vai a **"Handoff por falha da IA"**, que transfere com a nota `Falha da IA; ver histórico`.

### 7. IA de Fallback

A IA de Fallback é o segundo provedor, acionado só quando o principal falha. Erro do provedor na chamada à Anthropic (5xx, 429, 401, saldo, tempo esgotado) sai pela saída de erro do nó para **"IA de Fallback ligada?"**:

- com `ai_fallback_enabled` = `true` no nó "Configuração", **"Modelo OpenAI (IA de Fallback)"** repete o pedido em `POST https://api.openai.com/v1/chat/completions` com o campo `openai_model` (e a credencial `OpenAI (Bearer)` no nó), o mesmo prompt e o mesmo esquema (`response_format: json_schema`). Se der certo, segue para "Validar resposta" e, em paralelo, **"Incidente: IA de Fallback usada"** chama `POST /api/integrations/ai-fallback` com `feature: ai` e `fallback_failed: false`. Se a IA de Fallback também falhar, **"Incidente: IA de Fallback falhou"** registra com `fallback_failed: true` e o fluxo vai a "Erro";
- com a IA de Fallback desligada, **"Incidente: sem IA de Fallback"** registra com `fallback_failed: true` e o fluxo vai a "Erro".

Os três incidentes mandam o mesmo corpo: `feature: ai`, `provider: anthropic`, o motivo e o status do erro, `paused: false` e `fallback_failed`. Não há estado de pausa: cada mensagem tenta a Anthropic primeiro. O sistema grava o incidente no log e manda e-mail aos administradores no máximo uma vez por janela (`AI_FALLBACK_ALERT_EVERY_MINUTES`).

### 8. Envio, depois gravação

- **"Reconsultar conversa"**, **"Resposta ainda vale?"** e **"Enviar ou descartar"**: o modelo leva alguns segundos, e o lead pode mandar outra mensagem nesse meio-tempo. Antes de enviar, o workflow consulta a conversa de novo (`GET /conversations/{id}`, como "Consultar conversa") e descarta a resposta, voltando a "Um por vez" sem enviar, gravar nem executar a ação, quando há mensagem do lead com `id` maior que o `message_id` desta execução (a resposta não a leu) ou quando a conversa não está mais com a IA (a equipe assumiu ou fechou). A execução da mensagem nova responde a tudo: como a resposta descartada não é gravada, o "Decidir" dela vê o lead por último e chama o modelo. Sem essa conferência, a resposta antiga seria gravada, o "Decidir" da mensagem nova pararia em "nada novo do lead para responder" e a mensagem nova ficaria sem resposta. Sobra uma janela de menos de um segundo, entre a conferência e a gravação (o envio à Meta), em que o problema ainda pode acontecer.
- **"Tem resposta?"**: com `reply` vazio, pula para a ação.
- **"Enviar WhatsApp"**: `POST graph.facebook.com/{versão}/{phone_number_id}/messages`, onde o `phone_number_id` é o de `conversation.whatsapp` devolvido por "Consultar conversa" (o número pelo qual a conversa acontece) ou, se vier `null`, o `whatsapp_phone_number_id` do nó "Configuração", com `{ messaging_product: whatsapp, to: <wa_id>, type: text, text: { body: reply } }`. Sem repetição automática, para não mandar a mesma mensagem duas vezes.
- **"Gravar resposta"**: `POST /conversations/{id}/ai-messages` com o mesmo texto; repete até 3 vezes. Leva também `wamid`, o id da mensagem na Meta (`messages[0].id` da resposta de "Enviar WhatsApp"), para o sistema reconhecer quando o cliente responder citando essa mensagem e para a repetição não gravar duas vezes (a repetida volta com 200 em vez de 201, e o nó trata qualquer 2xx como sucesso). A expressão fica vazia, nunca falha, quando não há id: é o caso da simulação, que não passa por "Enviar WhatsApp". A resposta traz `ai_messages` com `limit_reached`; a API nunca recusa por limite.

**Por que enviar antes de gravar.** A regra do `duplicate` depende disso: um histórico que termina sem mensagem `ai` quer dizer que a resposta não foi entregue ao lead, e a reentrega da Meta deve gerar a resposta de novo. Se o n8n gravasse antes e o envio falhasse, o histórico diria que o lead foi respondido sem ter sido. Na ordem envio → gravação, a única falha possível é o envio ter dado certo e a gravação não; por isso a gravação repete, e se ainda assim falhar, a execução termina em "Erro" para alguém olhar (o lead recebeu, mas o painel não mostra).

### 9. Ação

**"Ação"** lê `action`:

- `none`: fim; a IA espera a próxima mensagem do lead;
- `handoff`: **"Transferir"**, `POST /conversations/{id}/handoff` com `summary`;
- `close`: **"Fechar"**, `POST /conversations/{id}/close` com `reason` e `summary`.

Um 409 aqui (alguém da equipe assumiu ou fechou no meio do caminho) é ignorado.

### 10. Erro

**"Erro"** (Stop and Error) recebe as falhas sem tratamento: os dois provedores fora, envio pela Meta recusado, gravação que não passou. A execução fica marcada como falha no histórico de execuções do n8n, com o id da conversa. Nada é mandado ao lead; a conversa continua na coluna da IA e a equipe pode assumir pelo painel. Uma falha dessas interrompe também as outras conversas do mesmo webhook (raro: a Meta costuma mandar uma mensagem por chamada). Para ser avisado, configure um *error workflow* do n8n nas configurações do workflow.

### 11. Simulação

O Simulador da IA (página "Simulador" do painel) testa a IA sem a Meta. A mensagem do "lead" simulado entra no workflow no mesmo ponto das mensagens reais, de modo que agrupamento, "Decidir", teto, modelo, IA de Fallback, gravação, transferência e fechamento são exatamente os do WhatsApp:

- **"Webhook Simulação"**, `POST /webhook/ia-simulacao`: o sistema chama com `{ "conversation_id": N, "message_id": M, "company_url": "https://acme.exemplo.test" }` e o header `X-Platform-Secret`, o segredo da plataforma (contrato em `docs/api-n8n.md`). `company_url` é o endereço da empresa em que a chamada nasceu. O nó exige autenticação por cabeçalho com a credencial `Plataforma (X-Platform-Secret)`: header certo responde 200 na hora; errado ou ausente, o próprio n8n responde 403 e nada roda.
- **"Simulação: montar item"**: devolve `{ conversation_id, message_id, wa_id: null, status: "recorded" }`, o formato do "Filtro", e entra em **"Um por vez"**.
- **"É simulação?"**, entre "Tem resposta?" e "Enviar WhatsApp" (depois da conferência do passo 8, que vale também para a simulação): com `conversation.is_simulation = true` no `GET` de "Consultar conversa", pula o envio e vai direto a "Gravar resposta". A resposta aparece no simulador pelo tempo real do sistema.

Fica de fora só o que é da Meta: recepção, inbound, filtro e mídia (o simulador manda só texto).

**O mesmo webhook serve ao botão "Fazer a IA responder"** do Chat: numa conversa real com a IA em que o lead espera resposta, o sistema chama `POST /webhook/ia-simulacao` com a conversa e a última mensagem do lead (`N8nClient::triggerReply`). O caminho é o normal; como a conversa não é simulação, "É simulação?" segue para o envio pela Meta, que usa o telefone do contato (o `wa_id` vem nulo). Quem avisa que a IA ficou sem responder é o próprio sistema (`ai:watch-replies`), não o workflow.

Configuração:

- no n8n, a credencial `Plataforma (X-Platform-Secret)` ligada ao nó "Webhook Simulação" (só a ele; valor = `N8N_PLATFORM_SECRET` do sistema). Não é a credencial dos nós que chamam a API: o segredo da API não é enviado ao n8n pelo sistema;
- no `.env` do sistema, `N8N_SIMULATION_WEBHOOK_URL` com a URL de **produção** do webhook (`https://SEU-N8N/webhook/ia-simulacao`; a URL de teste do n8n só vale com o editor aberto) e `N8N_PLATFORM_SECRET` com o segredo da plataforma. Com qualquer um dos dois vazio, o simulador avisa e não deixa começar e nada é enviado ao n8n.

O `ai:publish-workflow` copia para cada nó a credencial que ele já tem no n8n: num workflow publicado antes desta mudança, troque à mão a credencial do nó "Webhook Simulação" para `Plataforma (X-Platform-Secret)` depois de publicar.

Segredo da plataforma errado: o n8n responde 403, o sistema grava na conversa o evento "Não foi possível acionar a IA: … HTTP 403" e avisa na tela do simulador.

**Limitação até a fase 3: uma empresa só.** A credencial `Atendimento (X-Integration-Secret)` guarda o segredo da API de uma única empresa. O Simulador e o "Fazer a IA responder" funcionam para essa empresa; nas outras, o workflow chama a API no endereço certo (`company_url`), a API recusa o segredo (401), a execução falha e a tela mostra o aviso que já mostra quando a IA não responde ("A IA não respondeu desta vez"). Não há tela nem mensagem nova para esse caso.

### Publicar o workflow pelo terminal: `ai:publish-workflow`

Comando **local** que envia este `workflow.json` ao n8n pela API pública, no lugar de importar o arquivo à mão. Lê quatro variáveis direto do `.env` local (de propósito fora de `config/`), que nunca vão para o servidor:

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
| `Atendimento (X-Integration-Secret)` | `X-Integration-Secret` | o segredo da API da empresa (o que `tenants:create` ou `tenants:settings <empresa> --new-secret` mostra uma única vez); vai nos nós que chamam `/api/integrations/*` |
| `Plataforma (X-Platform-Secret)` | `X-Platform-Secret` | o `N8N_PLATFORM_SECRET` do `.env` do sistema; só no nó "Webhook Simulação", que confere o que o sistema manda |
| `Meta WhatsApp (Bearer)` | `Authorization` | `Bearer <WHATSAPP_TOKEN>` (token permanente do usuário de sistema da Meta) |
| `Anthropic (x-api-key)` | `x-api-key` | `ANTHROPIC_API_KEY` |
| `OpenAI (Bearer)` | `Authorization` | `Bearer <OPENAI_API_KEY>` |

São **dois segredos distintos**, com valores diferentes: o da plataforma (`X-Platform-Secret`) autentica a chamada do sistema ao n8n e é um só para todas as empresas; o da empresa (`X-Integration-Secret`) autentica as chamadas do n8n à API, no subdomínio da empresa. O sistema nunca manda ao n8n o segredo da API.

Configurações sem segredo ficam no nó **"Configuração"** (Set), logo depois dos webhooks: abra o nó no n8n e edite os valores; os outros nós leem `$('Configuração').first().json.<campo>`. Nada de variável de ambiente: nem toda instalação tem acesso ao servidor do n8n, e o recurso Variables é pago. O `ai:publish-workflow` preserva o que foi digitado nesse nó.

| Campo | Uso |
|---|---|
| `app_url` | endereço da empresa que tem WhatsApp: o subdomínio dela, com esquema e sem barra no fim (ex.: `https://acme.exemplo.test`). Até a fase 2 só uma empresa tem WhatsApp, e é a ela que este campo aponta; o domínio do produto sem subdomínio não atende a API |
| `debounce_seconds` | espera do agrupamento, em segundos (padrão 5) |
| `whatsapp_phone_number_id` | id do número principal na Meta: usado no envio quando o sistema não informa o número da conversa |
| `whatsapp_graph_version` | versão da Graph API (padrão `v23.0`, a mesma do sistema) |
| `whatsapp_verify_token` | texto combinado com a Meta na verificação do webhook; fica no nó **"Configuração (verificação)"**, no caminho do webhook de verificação (um "Respond to Webhook" não pode ser alcançável pelos webhooks que respondem na hora, regra do n8n) |
| `anthropic_model` | modelo principal (padrão `claude-sonnet-5`) |
| `openai_model` | modelo da IA de Fallback |
| `ai_fallback_enabled` | `true` liga a IA de Fallback |

O nó **"Entrada?"**, logo depois de "Configuração", separa mensagens da Meta de simulação (`body.conversation_id`); a verificação da Meta tem caminho próprio.

### Endereço da API em cada nó

Todo nó que chama `/api/integrations/*` monta a URL com uma de duas bases:

- **"Inbound"** (`/api/integrations/whatsapp/inbound`) usa **só** `Configuração.app_url`. A execução começou no webhook da Meta, que não diz de que empresa é a mensagem; até a fase 2, `app_url` é o subdomínio da única empresa com WhatsApp.
- **Os demais** ("Consultar conversa", "Reconsultar conversa", "Gravar resposta", "Transferir", "Fechar", os dois "Handoff por…" e os três "Incidente: …") usam o endereço recebido no corpo, `company_url`, quando ele existe, e `Configuração.app_url` quando não existe:

```
{{ $('Webhook Simulação').isExecuted && $('Webhook Simulação').first().json.body?.company_url || $('Configuração').first().json.app_url }}
```

O endereço do corpo só é lido do nó "Webhook Simulação", que confere o segredo da plataforma. O webhook da Meta não tem segredo conferido pelo n8n: um `company_url` mandado para ele é ignorado, senão qualquer um faria o n8n entregar o segredo da API a um endereço à escolha.

Assim, a execução que veio do sistema (Simulador e "Fazer a IA responder") fala com a empresa que a pediu, e a que veio da Meta fala com a empresa de `app_url`.

### Limitação do fuso, até a fase 3

O workflow formata o histórico e o dia da semana do prompt em `America/Sao_Paulo` (a constante `tz` de "Montar pedido" e o `timezone` das configurações do workflow), mesmo para uma empresa com outro fuso. O painel e a API seguem o fuso da empresa. Limitação conhecida e aceita; o fuso do `workflow.json` não muda nesta fase.

## Como importar e o que ajustar

1. No n8n: *Workflows* → *Import from File* → `docs/ia/workflow.json`. O workflow entra desativado, com o nome `Atendimento-IA` (se renomear no n8n, ponha o mesmo nome em `N8N_WORKFLOW_NAME`). Para atualizar um workflow já importado, use `ai:publish-workflow` (seção "Publicar o workflow pelo terminal"), que preserva as credenciais.
2. Crie as cinco credenciais da tabela e escolha cada uma nos nós HTTP que pedirem (os nós com credencial faltando ficam marcados).
3. Abra o nó "Configuração" e preencha os campos (ao menos `app_url`, com o subdomínio da empresa que tem WhatsApp).
4. Confira o nó "Modelo: prompt da IA (colar aqui)": o texto tem que ser igual ao bloco de `docs/ia/prompt.md`.
5. Na Meta (app do número atendido pela IA, produto WhatsApp → Configuration): URL de callback `https://<n8n>/webhook/ia-whatsapp`, token de verificação igual ao campo `whatsapp_verify_token` do nó "Configuração (verificação)", e assinatura do campo `messages`.
6. Ajustes prováveis depois do primeiro teste real:
   - o formato das chaves `hub.*` no nó de verificação (o nó já aceita tanto a chave `hub.mode` quanto o objeto `hub: { mode }`);
   - o objeto de erro na saída de erro dos nós HTTP (os incidentes leem `error.message` e `error.httpCode`);
   - a referência `$('Nó').first()` dentro do laço "Um por vez", se a versão do n8n não pegar a rodada atual;
   - a validação da assinatura `X-Hub-Signature-256` da Meta (não implementada; recomendada antes de abrir em produção, com o segredo do app numa credencial);
   - o envio quando a Meta recusar o `wa_id` (o nó usa o `from` original do webhook, que é o formato que a Meta espera).
7. Ative o workflow só depois do roteiro de teste abaixo.

## Roteiro de teste

Com o número de teste da Meta e o sistema em homologação (ou local, exposto por túnel):

1. Verificação do webhook na Meta (200 com o challenge; token errado dá 403).
2. Lead novo do começo à transferência: a conversa sai da coluna da IA com a nota no formato do prompt.
3. Três mensagens seguidas em poucos segundos: uma resposta só.
4. Lead que insiste no menor preço: fechada com o motivo "Preço", selo na aba Fechados e o sino acende.
5. Desrespeito duas vezes: fechada com "Desrespeito".
6. Foto e PDF com dados do pedido: a IA confirma o que leu.
7. Áudio: a resposta usa a transcrição.
8. `N8N_AI_MESSAGE_LIMIT` baixo (por exemplo 3) no sistema: a IA transfere com despedida antes do fim.
9. Anthropic com chave errada e `ai_fallback_enabled` = `true` em "Configuração": responde pela OpenAI e o incidente aparece no log do sistema (e no e-mail, com `MAIL_*` e o worker da fila).
10. Reentrega da Meta (`duplicate`) de uma mensagem já respondida: nada é reenviado.
