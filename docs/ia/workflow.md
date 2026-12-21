# Workflow da IA no n8n

Como o n8n liga o sistema de atendimento (daqui em diante, "o sistema") ao modelo de IA e ao WhatsApp da empresa. A API que ele chama, no subdomínio da empresa, está em `docs/api-n8n.md`; o prompt, em `docs/ia/prompt.md`; o webhook da empresa, por onde a Meta entrega as mensagens ao sistema, em `docs/envio-whatsapp.md`.

> **`workflow.json` é um ponto de partida, nunca executado.** O arquivo `docs/ia/workflow.json` implementa os nós abaixo para importar no n8n, mas foi escrito sem o número da Meta e sem rodar num n8n real. Depois de importar, confira cada nó, ligue as credenciais e teste com o roteiro do fim deste documento antes de ativar. A cópia que vale é sempre a do repositório: o que mudar no n8n volta para cá (exporte e substitua o arquivo).

## Visão geral

**A Meta não fala com o n8n.** Ela entrega as mensagens e os avisos de entrega no webhook de cada empresa, no sistema (`/webhooks/whatsapp`). O sistema grava a mensagem e, quando ela é nova e a conversa está aberta com a IA, **aciona o n8n** pelo único webhook do workflow, o que confere o segredo da plataforma.

O n8n não tem memória. A cada acionamento ele pergunta tudo ao sistema (histórico, conversas anteriores, teto, configuração da IA), chama o modelo, envia a resposta pela Meta, grava a resposta no sistema e executa a ação que o modelo pediu (seguir, transferir ou fechar).

```
Sistema ─► Webhook (segredo da plataforma) ─► Agrupamento ─► Teto ─► Mídia ─► Modelo ─► Conferência ─► Envio ─► Gravação ─► Ação
                                                                                  └► IA de Fallback + incidente
```

## Quando o sistema aciona o workflow

- **Mensagem nova pelo webhook da empresa.** Mensagem gravada agora (`recorded`) numa conversa aberta na etapa atendida pela IA despacha, depois do commit, o job `TriggerAiReply` na fila `default`, dentro da empresa em que a mensagem chegou. O job chama o webhook do n8n (`N8nClient::triggerReply`) com até **3 tentativas**, a segunda 10 s e a terceira 30 s depois da anterior; a resposta à Meta não espera por ele. Várias mensagens da mesma conversa no mesmo lote acionam uma vez só, com a mais nova (o agrupamento do workflow faria isso de qualquer jeito).
- **Mensagem duplicada não aciona a IA de novo.** A Meta entrega cada mensagem pelo menos uma vez e reenvia o lote quando o webhook demora ou falha; o reenvio volta como duplicado e não chama o n8n. Também não acionam: mensagem recusada (número não cadastrado, telefone não reconhecido), ignorada (reação), conversa com a equipe, aviso de entrega, e qualquer mensagem quando a chamada ao n8n não está configurada (`N8N_SIMULATION_WEBHOOK_URL` ou `N8N_PLATFORM_SECRET` vazio).
- **Rede de segurança.** Se as três tentativas falharem, ou se a resposta anterior não chegou a ser gravada, a vigia `ai:watch-replies` marca a conversa e avisa a equipe com as regras de sempre, e o botão **"Fazer a IA responder"** do Chat repete o pedido. Antes o workflow respondia de novo a uma reentrega da Meta cuja resposta não tinha sido gravada; isso deixou de existir.
- **Simulador** e **"Fazer a IA responder"** chamam o mesmo webhook, do mesmo jeito (seção 11).

## Nós, em ordem

Os nomes entre aspas são os do `workflow.json`.

### 1. Entrada única

- **"Webhook Simulação"**, `POST /webhook/ia-simulacao`: o sistema chama com `{ "conversation_id": N, "message_id": M, "company_url": "https://acme.exemplo.test" }` e o header `X-Platform-Secret`, o segredo da plataforma (contrato em `docs/api-n8n.md`). O nó exige autenticação por cabeçalho com a credencial `Plataforma (X-Platform-Secret)`: header certo responde 200 na hora; errado ou ausente, o próprio n8n responde 403 e nada roda. O nome do nó e o caminho `ia-simulacao` vêm de quando ele servia só ao Simulador; ficaram iguais para não mudar `N8N_SIMULATION_WEBHOOK_URL`.
Não há mais webhook da Meta, verificação do webhook, "Inbound" nem "Filtro" no workflow: o sistema recebe, grava, recusa e filtra, e só aciona o n8n para o que a IA deve responder.

### 2. Configuração e item da execução

- **"Configuração"**: os campos sem segredo (ver "Variáveis e credenciais").
- **"Simulação: montar item"**: devolve `{ conversation_id, message_id, wa_id: null, status: "recorded" }` a partir do corpo do acionamento e entra em **"Um por vez"**.

**"Um por vez"** processa a execução; todo caminho termina voltando a ele.

### 3. Agrupamento das mensagens picadas

**"Aguardar agrupamento"** espera o campo `debounce_seconds` do nó "Configuração" (padrão 5 segundos). **"Consultar conversa"** chama `GET /conversations/{id}`. **"Decidir"** para a execução (rota `skip`) quando:

- a conversa não está mais com a IA (`with_ai = false`: alguém da equipe assumiu, ou fechou);
- o último item `inbound` do `history` tem `id` maior que o `message.id` desta execução: chegou mensagem mais nova, e a execução dela responde a todas;
- a última fala (fora notas) não é do lead: já foi respondida.

Se a última leva do lead tem áudio ainda com `Transcrevendo…`, volta a esperar (até 3 vezes) para a IA ler a transcrição. Daqui para a frente, o workflow usa o `history` recém-consultado.

### 4. Teto

Ainda em **"Decidir"**: com `ai_messages.remaining = 0`, não chama o modelo e vai a **"Handoff por limite"**, que transfere com a nota fixa `Limite de mensagens atingido; ver histórico`. É rede de segurança: o prompt já manda a IA transferir com despedida quando `remaining` chega a 1.

### 5. Mídia

Quando a última leva do lead tem imagem ou documento: **"Mídia: listar"** (um item por `media_id` do `history`), **"Mídia: obter URL"** (`GET graph.facebook.com/{versão}/{media_id}` com a credencial `Meta WhatsApp (Bearer)`, devolve a `url`), **"Mídia: baixar"** (`GET` na `url`, também com o token) e **"Mídia: anexar"** (imagem JPEG/PNG/GIF/WebP até 5 MB e PDF até 10 MB viram blocos base64 para a Anthropic e para a IA de Fallback). Falha no download não interrompe: a IA vê a legenda no `history` e pede a informação por texto. Os nós de mídia ficam no caminho comum, depois de "Decidir" (saída de "Rota"), e não mudaram com a troca da entrada. A simulação continua sem mídia, porque o simulador só manda texto.

Áudio não é baixado: o Claude não ouve áudio, e o sistema já entrega a transcrição no `history`. Por isso a espera do passo 3.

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
- **"Enviar WhatsApp"**: `POST graph.facebook.com/{versão}/{phone_number_id}/messages` com a credencial `Meta WhatsApp (Bearer)`, onde o `phone_number_id` é o de `conversation.whatsapp` devolvido por "Consultar conversa" (o número pelo qual a conversa acontece) ou, se vier `null`, o `whatsapp_phone_number_id` do nó "Configuração", com `{ messaging_product: whatsapp, to: <telefone do contato>, type: text, text: { body: reply } }`. O destino é o `conversation.contact.phone` sem o `+` (o `wa_id` do item vem sempre nulo). Sem repetição automática, para não mandar a mesma mensagem duas vezes.
- **"Gravar resposta"**: `POST /conversations/{id}/ai-messages` com o mesmo texto; repete até 3 vezes. Leva também `wamid`, o id da mensagem na Meta (`messages[0].id` da resposta de "Enviar WhatsApp"), para o sistema reconhecer quando o cliente responder citando essa mensagem e para a repetição não gravar duas vezes (a repetida volta com 200 em vez de 201, e o nó trata qualquer 2xx como sucesso). A expressão fica vazia, nunca falha, quando não há id: é o caso da simulação, que não passa por "Enviar WhatsApp". A resposta traz `ai_messages` com `limit_reached`; a API nunca recusa por limite.

**Por que enviar antes de gravar.** Um histórico que termina sem mensagem `ai` quer dizer que a resposta não foi entregue ao lead, e é isso que a vigia `ai:watch-replies` e o "Fazer a IA responder" enxergam. Se o n8n gravasse antes e o envio falhasse, o histórico diria que o lead foi respondido sem ter sido. Na ordem envio → gravação, a única falha possível é o envio ter dado certo e a gravação não; por isso a gravação repete, e se ainda assim falhar, a execução termina em "Erro" para alguém olhar (o lead recebeu, mas o painel não mostra).

### 9. Ação

**"Ação"** lê `action`:

- `none`: fim; a IA espera a próxima mensagem do lead;
- `handoff`: **"Transferir"**, `POST /conversations/{id}/handoff` com `summary`;
- `close`: **"Fechar"**, `POST /conversations/{id}/close` com `reason` e `summary`.

Um 409 aqui (alguém da equipe assumiu ou fechou no meio do caminho) é ignorado.

### 10. Erro

**"Erro"** (Stop and Error) recebe as falhas sem tratamento: os dois provedores fora, envio pela Meta recusado, gravação que não passou. A execução fica marcada como falha no histórico de execuções do n8n, com o id da conversa. Nada é mandado ao lead; a conversa continua na coluna da IA, a vigia `ai:watch-replies` avisa e a equipe pode assumir pelo painel. Para ser avisado também pelo n8n, configure um *error workflow* nas configurações do workflow.

### 11. Simulação e "Fazer a IA responder"

O Simulador da IA (página "Simulador" do painel) testa a IA sem a Meta. A mensagem do "lead" simulado entra no workflow pelo mesmo webhook das mensagens reais, de modo que agrupamento, "Decidir", teto, modelo, IA de Fallback, gravação, transferência e fechamento são exatamente os do WhatsApp:

- **"É simulação?"**, entre "Tem resposta?" e "Enviar WhatsApp" (depois da conferência do passo 8, que vale também para a simulação): com `conversation.is_simulation = true` no `GET` de "Consultar conversa", pula o envio e vai direto a "Gravar resposta". A resposta aparece no simulador pelo tempo real do sistema.

Fica de fora só a mídia (o simulador manda só texto).

**O mesmo webhook serve ao botão "Fazer a IA responder"** do Chat: numa conversa real com a IA em que o lead espera resposta, o sistema chama `POST /webhook/ia-simulacao` com a conversa e a última mensagem do lead (`N8nClient::triggerReply`). O caminho é o normal; como a conversa não é simulação, "É simulação?" segue para o envio pela Meta. Quem avisa que a IA ficou sem responder é o próprio sistema (`ai:watch-replies`), não o workflow.

Configuração:

- no n8n, a credencial `Plataforma (X-Platform-Secret)` ligada ao nó "Webhook Simulação" (só a ele; valor = `N8N_PLATFORM_SECRET` do sistema). Não é a credencial dos nós que chamam a API: o segredo da API não é enviado ao n8n pelo sistema;
- no `.env` do sistema, `N8N_SIMULATION_WEBHOOK_URL` com a URL de **produção** do webhook (`https://SEU-N8N/webhook/ia-simulacao`; a URL de teste do n8n só vale com o editor aberto) e `N8N_PLATFORM_SECRET` com o segredo da plataforma. Com qualquer um dos dois vazio, o simulador avisa e não deixa começar, nada é enviado ao n8n e a mensagem que chega pelo webhook da empresa é só gravada.

O `ai:publish-workflow` copia para cada nó a credencial que ele já tem no n8n: num workflow publicado antes desta mudança, troque à mão a credencial do nó "Webhook Simulação" para `Plataforma (X-Platform-Secret)` depois de publicar.

Segredo da plataforma errado: o n8n responde 403, o sistema grava na conversa o evento "Não foi possível acionar a IA: … HTTP 403" e avisa na tela do simulador.

### Limitação até a fase 3: a IA responde por uma empresa só

A credencial `Atendimento (X-Integration-Secret)` guarda o segredo da API de uma única empresa, e as credenciais `Meta WhatsApp (Bearer)`, `Anthropic` e `OpenAI` também são uma só. **A IA responde só para a empresa cujas credenciais estão no n8n, até a fase 3.** Nas outras, o workflow é acionado, chama a API no endereço certo (`company_url`), a API recusa o segredo (401), a execução falha e a tela mostra o aviso que já mostra quando a IA não responde ("A IA não respondeu desta vez"); a vigia `ai:watch-replies` avisa a equipe depois de alguns minutos. Não há tela nem mensagem nova para esse caso.

**Passo de operação para as outras empresas.** Na empresa cujas credenciais não estão no n8n, um Administrador desliga **"Atendida pela IA"** na etapa da IA, em **Cadastros → Etapas**. Daí em diante as conversas novas vão direto para a primeira etapa da equipe, e nada é mandado ao n8n por elas. Nenhuma configuração nova existe para isso; para religar a IA, basta marcar a etapa de novo quando as credenciais da empresa estiverem no n8n.

### Publicar o workflow pelo terminal: `ai:publish-workflow`

Comando **local** que envia este `workflow.json` ao n8n pela API pública, no lugar de importar o arquivo à mão. Lê quatro variáveis direto do `.env` local (de propósito fora de `config/`), que nunca vão para o servidor:

| Variável | Uso |
|---|---|
| `N8N_API_URL` | base da API pública do n8n, com `/api/v1` (ex.: `https://SEU-N8N/api/v1`) |
| `N8N_API_KEY` | chave da API do n8n (*Settings* → *n8n API*); o comando nunca a imprime |
| `N8N_WORKFLOW_ID` | id do workflow no n8n |
| `N8N_WORKFLOW_NAME` | nome exato desse workflow no n8n; sem ela o comando recusa antes de chamar o n8n |

O que ele faz: recusa em `APP_ENV=production`; lê o workflow pelo id e **para sem alterar nada** se o nome não for exatamente o de `N8N_WORKFLOW_NAME` (o único workflow do n8n que este projeto pode tocar); copia, para cada nó do arquivo, as credenciais escolhidas no n8n para o nó de mesmo nome; envia `name`, `nodes`, `connections` e `settings`. Não ativa o workflow: depois de publicar, ligue as credenciais dos nós novos (se houver) e ative pelo n8n.

Os nós que saíram do arquivo (os webhooks da Meta, "Inbound", "Filtro" e os de verificação) saem também do n8n na publicação. O nó "Configuração" é preservado como está no n8n: o campo antigo do endereço da empresa continua lá depois de publicar, sem efeito (nenhum nó o lê mais); apague-o à mão no n8n.

```bash
vendor/bin/sail artisan ai:publish-workflow
```

## Variáveis e credenciais

Segredos ficam em **credenciais** do n8n (tipo *Header Auth*), nunca em nó de código nem no JSON. O `workflow.json` referencia as credenciais só pelo nome; ao importar, o n8n pede para escolher ou criar cada uma.

| Credencial (nome no JSON) | Header | Valor |
|---|---|---|
| `Atendimento (X-Integration-Secret)` | `X-Integration-Secret` | o segredo da API da empresa (o que `tenants:create` ou `tenants:settings <empresa> --new-secret` mostra uma única vez); vai nos nós que chamam `/api/integrations/*` |
| `Plataforma (X-Platform-Secret)` | `X-Platform-Secret` | o `N8N_PLATFORM_SECRET` do `.env` do sistema; só no nó "Webhook Simulação", que confere o que o sistema manda |
| `Meta WhatsApp (Bearer)` | `Authorization` | `Bearer <token>`, o token permanente do usuário de sistema da Meta da empresa atendida pela IA (o mesmo informado em Configurações → WhatsApp dela); vai nos nós de mídia e em "Enviar WhatsApp" |
| `Anthropic (x-api-key)` | `x-api-key` | `ANTHROPIC_API_KEY` |
| `OpenAI (Bearer)` | `Authorization` | `Bearer <OPENAI_API_KEY>` |

São **dois segredos distintos**, com valores diferentes: o da plataforma (`X-Platform-Secret`) autentica a chamada do sistema ao n8n e é um só para todas as empresas; o da empresa (`X-Integration-Secret`) autentica as chamadas do n8n à API, no subdomínio da empresa. O sistema nunca manda ao n8n o segredo da API.

Configurações sem segredo ficam no nó **"Configuração"** (Set), logo depois do webhook: abra o nó no n8n e edite os valores; os outros nós leem `$('Configuração').first().json.<campo>`. Nada de variável de ambiente: nem toda instalação tem acesso ao servidor do n8n, e o recurso Variables é pago. O `ai:publish-workflow` preserva o que foi digitado nesse nó. O endereço da empresa não é um campo: vem sempre do corpo do acionamento (`company_url`).

| Campo | Uso |
|---|---|
| `debounce_seconds` | espera do agrupamento, em segundos (padrão 5) |
| `whatsapp_phone_number_id` | id do número principal na Meta: usado no envio quando o sistema não informa o número da conversa |
| `whatsapp_graph_version` | versão da Graph API (padrão `v23.0`, a mesma do sistema) |
| `anthropic_model` | modelo principal (padrão `claude-sonnet-5`) |
| `openai_model` | modelo da IA de Fallback |
| `ai_fallback_enabled` | `true` liga a IA de Fallback |

### Endereço da API em cada nó

Todo nó que chama `/api/integrations/*` ("Consultar conversa", "Reconsultar conversa", "Gravar resposta", "Transferir", "Fechar", os dois "Handoff por…" e os três "Incidente: …") monta a URL com o endereço recebido no corpo do acionamento, `company_url`:

```
{{ $('Webhook Simulação').first().json.body.company_url }}
```

O endereço só é lido do nó "Webhook Simulação", que confere o segredo da plataforma: quem não conhece esse segredo não consegue fazer o n8n entregar o segredo da API a um endereço à escolha. Nenhum nó lê endereço de API de campo de configuração. Assim, cada execução fala com a empresa que a pediu.

### Limitação do fuso, até a fase 3

O workflow formata o histórico e o dia da semana do prompt em `America/Sao_Paulo` (a constante `tz` de "Montar pedido" e o `timezone` das configurações do workflow), mesmo para uma empresa com outro fuso. O painel e a API seguem o fuso da empresa. Limitação conhecida e aceita; o fuso do `workflow.json` não muda nesta fase.

## Como importar e o que ajustar

1. No n8n: *Workflows* → *Import from File* → `docs/ia/workflow.json`. O workflow entra desativado, com o nome `Atendimento-IA` (se renomear no n8n, ponha o mesmo nome em `N8N_WORKFLOW_NAME`). Para atualizar um workflow já importado, use `ai:publish-workflow` (seção "Publicar o workflow pelo terminal"), que preserva as credenciais.
2. Crie as cinco credenciais da tabela e escolha cada uma nos nós HTTP que pedirem (os nós com credencial faltando ficam marcados).
3. Abra o nó "Configuração" e confira os campos.
4. Confira o nó "Modelo: prompt da IA (colar aqui)": o texto tem que ser igual ao bloco de `docs/ia/prompt.md`.
5. Na Meta, o webhook do aplicativo aponta para o sistema, não para o n8n: em cada empresa, o endereço e o código de verificação mostrados em Configurações → WhatsApp (passo a passo em `docs/envio-whatsapp.md`). Antes de publicar este workflow num n8n que ainda recebe da Meta, troque o webhook do aplicativo na Meta para o endereço da empresa: depois da publicação o n8n não tem mais onde recebê-la.
6. Ajustes prováveis depois do primeiro teste real:
   - o objeto de erro na saída de erro dos nós HTTP (os incidentes leem `error.message` e `error.httpCode`);
   - a referência `$('Nó').first()` dentro do laço "Um por vez", se a versão do n8n não pegar a rodada atual;
   - o envio quando a Meta recusar o telefone do contato como destino.
7. Ative o workflow só depois do roteiro de teste abaixo.

## Roteiro de teste

Com o número de teste da Meta, o webhook da empresa assinado na Meta e o sistema em homologação (ou local, exposto por túnel):

1. Lead novo do começo à transferência: a mensagem chega pelo webhook da empresa, o sistema aciona o n8n e a conversa sai da coluna da IA com a nota no formato do prompt.
2. Três mensagens seguidas em poucos segundos: uma resposta só.
3. Lead que insiste no menor preço: fechada com o motivo "Preço", selo na aba Fechados e o sino acende.
4. Desrespeito duas vezes: fechada com "Desrespeito".
5. Foto e PDF com dados do pedido: a IA confirma o que leu.
6. Áudio: a resposta usa a transcrição.
7. `N8N_AI_MESSAGE_LIMIT` baixo (por exemplo 3) no sistema: a IA transfere com despedida antes do fim.
8. Anthropic com chave errada e `ai_fallback_enabled` = `true` em "Configuração": responde pela OpenAI e o incidente aparece no log do sistema (e no e-mail, com `MAIL_*` e o worker da fila).
9. Reentrega da Meta (`duplicate`) de uma mensagem: nada é acionado de novo nem reenviado.
10. Numa empresa cujas credenciais não estão no n8n, com "Atendida pela IA" desligada na etapa: a conversa nova vai direto para a equipe e o n8n não é chamado.
