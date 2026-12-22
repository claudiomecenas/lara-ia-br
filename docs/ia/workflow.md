# Workflow da IA no n8n

Como o n8n liga o sistema de atendimento (daqui em diante, "o sistema") ao modelo de IA. A API que ele chama, no subdomínio da empresa, está em `docs/api-n8n.md`; a montagem do prompt, em `docs/ia/prompt.md`; o webhook da empresa, por onde a Meta entrega as mensagens ao sistema, em `docs/envio-whatsapp.md`.

> **`workflow.json` é o fluxo do repositório, e não o que está no ar.** Ele implementa os nós abaixo, mas nada é publicado no n8n por quem o edita: publicar é passo do dono (seção "Publicação no n8n"). Depois de publicar, confira cada nó e as credenciais e teste com o roteiro do fim deste documento antes de ativar. A cópia que vale é sempre a do repositório: o que mudar no n8n volta para cá (exporte e substitua o arquivo).

## Visão geral

**A Meta não fala com o n8n.** Ela entrega as mensagens e os avisos de entrega no webhook de cada empresa, no sistema (`/webhooks/whatsapp`). O sistema grava a mensagem e, quando ela é nova e a conversa está aberta com a IA, **aciona o n8n** pelo único webhook do workflow, o que confere o segredo da plataforma.

**Um fluxo só atende todas as empresas.** O n8n não tem memória e não guarda nada de nenhuma empresa. A cada acionamento ele recebe o endereço da empresa e uma chave de acesso curta, pergunta tudo ao sistema (prompt montado, histórico, conversas anteriores, teto, fuso, mídia), chama o modelo, grava a resposta no sistema e executa a ação que o modelo pediu (seguir, transferir ou fechar). Quem manda a resposta ao lead é o sistema, depois de gravá-la.

```
Sistema ─► Webhook (segredo da plataforma) ─► Agrupamento ─► Teto ─► Mídia ─► Modelo ─► Conferência ─► Gravação ─► Ação
                                                                                 └► IA de Fallback + incidente  └► o sistema envia ao lead
```

## Quando o sistema aciona o workflow

- **Mensagem nova pelo webhook da empresa.** Mensagem gravada agora (`recorded`) numa conversa aberta na etapa atendida pela IA despacha, depois do commit, o job `TriggerAiReply` na fila `default`, dentro da empresa em que a mensagem chegou. O job chama o webhook do n8n (`N8nClient::triggerReply`) com até **3 tentativas**, a segunda 10 s e a terceira 30 s depois da anterior; a resposta à Meta não espera por ele. Várias mensagens da mesma conversa no mesmo lote acionam uma vez só, com a mais nova (o agrupamento do workflow faria isso de qualquer jeito).
- **Mensagem duplicada não aciona a IA de novo.** A Meta entrega cada mensagem pelo menos uma vez e reenvia o lote quando o webhook demora ou falha; o reenvio volta como duplicado e não chama o n8n. Também não acionam: mensagem recusada (número não cadastrado, telefone não reconhecido), ignorada (reação), conversa com a equipe, aviso de entrega, conversa de empresa com a IA parada (desligada ou no teto do mês: a conversa vai para a equipe), e qualquer mensagem quando a chamada ao n8n não está configurada (`N8N_SIMULATION_WEBHOOK_URL` ou `N8N_PLATFORM_SECRET` vazio).
- **Rede de segurança.** Se as três tentativas falharem, ou se a resposta anterior não chegou a ser gravada, a vigia `ai:watch-replies` marca a conversa e avisa a equipe com as regras de sempre, e o botão **"Fazer a IA responder"** do Chat repete o pedido. Se a resposta foi gravada mas o envio ao lead falhou, o botão reenvia essa resposta, sem chamar o n8n.
- **Simulador** e **"Fazer a IA responder"** chamam o mesmo webhook, do mesmo jeito (seção 11).

## Nós, em ordem

Os nomes entre aspas são os do `workflow.json`.

### 1. Entrada única

- **"Webhook Simulação"**, `POST /webhook/ia-simulacao`: o sistema chama com `{ "conversation_id": N, "message_id": M, "company_url": "https://acme.exemplo.test", "access_key": "CHAVE_DE_EXEMPLO" }` e o header `X-Platform-Secret`, o segredo da plataforma (contrato em `docs/api-n8n.md`). O nó exige autenticação por cabeçalho com a credencial `Plataforma (X-Platform-Secret)`: header certo responde 200 na hora; errado ou ausente, o próprio n8n responde 403 e nada roda. O nome do nó e o caminho `ia-simulacao` vêm de quando ele servia só ao Simulador; ficaram iguais para não mudar `N8N_SIMULATION_WEBHOOK_URL`.

O sistema recebe, grava, recusa e filtra as mensagens, e só aciona o n8n para o que a IA deve responder.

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

Quando a última leva do lead tem imagem ou documento:

- **"Mídia: listar"**: um item por mensagem com arquivo, com o `id` dela no `history`.
- **"Mídia: ler da API"**: `GET /conversations/{conversation}/messages/{message}/media`, com a chave de acesso. O sistema entrega o arquivo que já guardou; o fluxo não fala com a Meta. O download da Meta corre num job do sistema e pode não ter terminado (404), então o nó tenta até 3 vezes, com 3 s de intervalo.
- **"Mídia: anexar"**: imagem JPEG/PNG/GIF/WebP até 5 MB e PDF até 10 MB viram blocos base64 para a Anthropic e para a IA de Fallback.

Arquivo recusado (404, 413 ou 415) não interrompe: a IA vê a legenda no `history` e pede a informação por texto. A simulação continua sem mídia, porque o simulador só manda texto.

Áudio não é baixado: o Claude não ouve áudio, e o sistema já entrega a transcrição no `history`. Por isso a espera do passo 3.

### 6. Modelo

- **"Montar pedido"**: lê o `prompt` do `GET` da conversa, que chega montado pelo sistema com os valores da empresa (sem ele, ou sem os títulos de corte, a execução para com erro); corta o prompt em três, nos títulos `## Conhecimento ensinado pela equipe` e `## Dados desta conversa`; preenche `{{knowledge}}` com a lista `knowledge` da API (o que a equipe cadastrou em Conhecimento da IA e está em vigor), um bloco `### título` por assunto, com a linha "Como os clientes chamam" quando há palavras-chave, ou `(nada cadastrado no momento)` quando a lista vem vazia; formata `history` e `previous` em linhas `[dd/mm hh:mm] Autor: texto` no fuso da empresa (`timezone` do `GET`), e a resposta da IA que falhou no envio (`delivery_status` `failed`) leva `(envio falho)` depois do nome; quando a mensagem traz `reply_to` (o que o lead citou ao usar a função de responder do WhatsApp; a API envia `id`, `type`, `author` e `excerpt`), o autor vira `Lead (respondendo a "trecho" de IA|Equipe|Lead)`, com `ai` dando o nome da IA, `team` dando `Equipe` e `lead` dando `Lead`, e aspas duplas do trecho trocadas por simples; nota da equipe (`type` `note` com `author` `team`, que a API só envia para a orientação escrita enquanto a conversa estava com a IA) leva o rótulo `Orientação da equipe` e a nota da própria IA segue como `Nota interna`; preenche `{{contact_name}}` (o nome do contato no sistema, lido de `conversation.contact.name`; `(sem nome)` quando vem vazio), `{{ai_messages}}`, `{{now}}` (com o dia da semana), `{{previous}}` (as conversas anteriores, a única fonte de quem já conversou) e `{{history}}`. Monta dois pedidos: o da Anthropic e o da IA de Fallback.
- **"Modelo Anthropic"**: `POST https://api.anthropic.com/v1/messages` com o campo `anthropic_model` do nó "Configuração" (padrão `claude-sonnet-5`), `anthropic-version: 2023-06-01`, `output_config.format` com o esquema JSON do turno (`reply`, `action`, `reason`, `summary`, `language`) e `output_config.effort: medium`. O `system` vai em três blocos: a parte fixa com `cache_control: ephemeral` (cache de prompt, já que ela se repete a cada mensagem), o conhecimento ensinado pela equipe, também com `cache_control` (muda só quando alguém mexe no cadastro, e mudar não derruba o cache da parte fixa), e a parte da conversa, sem cache. A mensagem do usuário leva os anexos e uma instrução curta.
- **"Validar resposta"**: soma os tokens gastos na execução em dois números, `input_tokens` e `output_tokens` (na Anthropic, `usage.input_tokens` mais o cache lido e gravado, e `usage.output_tokens`; na OpenAI, `usage.prompt_tokens` e `usage.completion_tokens`), contando também a primeira tentativa quando houve repetição. Lê o texto (ou `choices[0].message.content`, na IA de Fallback), faz `JSON.parse` e confere: `action` válida; `close` com `reason` em `price`, `disrespect` ou `other`; `handoff` e `close` com `summary`; `reply` até 4000 caracteres; `summary` até 4000 (`handoff`) ou 2000 (`close`). **"Resposta válida?"**: válida segue; inválida da primeira chamada repete uma vez em **"Modelo Anthropic (repetição)"**; inválida de novo (ou da IA de Fallback) vai a **"Handoff por falha da IA"**, que transfere com a nota `Falha da IA; ver histórico`.

### 7. IA de Fallback

A IA de Fallback é o segundo provedor, acionado só quando o principal falha. Erro do provedor na chamada à Anthropic (5xx, 429, 401, saldo, tempo esgotado) sai pela saída de erro do nó para **"IA de Fallback ligada?"**:

- com `ai_fallback_enabled` = `true` no nó "Configuração", **"Modelo OpenAI (IA de Fallback)"** repete o pedido em `POST https://api.openai.com/v1/chat/completions` com o campo `openai_model` (e a credencial `OpenAI (Bearer)` no nó), o mesmo prompt e o mesmo esquema (`response_format: json_schema`). Se der certo, segue para "Validar resposta" e, em paralelo, **"Incidente: IA de Fallback usada"** chama `POST /api/integrations/ai-fallback` com `feature: ai` e `fallback_failed: false`. Se a IA de Fallback também falhar, **"Incidente: IA de Fallback falhou"** registra com `fallback_failed: true` e o fluxo vai a "Erro";
- com a IA de Fallback desligada, **"Incidente: sem IA de Fallback"** registra com `fallback_failed: true` e o fluxo vai a "Erro".

Os três incidentes mandam o mesmo corpo: `feature: ai`, `provider: anthropic`, o motivo e o status do erro, `paused: false` e `fallback_failed`. Não há estado de pausa: cada mensagem tenta a Anthropic primeiro. O sistema grava o incidente no log e manda e-mail aos administradores no máximo uma vez por janela (`AI_FALLBACK_ALERT_EVERY_MINUTES`).

### 8. Conferência e gravação

- **"Reconsultar conversa"**, **"Resposta ainda vale?"** e **"Enviar ou descartar"**: o modelo leva alguns segundos, e o lead pode mandar outra mensagem nesse meio-tempo. Antes de gravar, o workflow consulta a conversa de novo (`GET /conversations/{id}`, como "Consultar conversa") e descarta a resposta, voltando a "Um por vez" sem gravar nem executar a ação, quando há mensagem do lead com `id` maior que o `message_id` desta execução (a resposta não a leu) ou quando a conversa não está mais com a IA (a equipe assumiu ou fechou). A execução da mensagem nova responde a tudo.
- **"Tem resposta?"**: com `reply` vazio, pula para a ação.
- **"Gravar resposta"**: `POST /conversations/{id}/ai-messages` com `body`, o `message_id` do acionamento, `input_tokens` e `output_tokens`; tenta até 3 vezes. Repetir é seguro: cada chave de acesso grava uma resposta só, e a repetição volta com 200 e a mensagem já gravada. Nenhum teto faz a API recusar.
- **"Resposta velha?"**: recebe a recusa da gravação. Com `reason` `stale_reply` (409), o lead escreveu entre a conferência e a gravação: a execução volta a "Um por vez" e termina **sem erro**, sem executar a ação, porque a da mensagem nova responde. Qualquer outra recusa vai a "Erro", inclusive a 409 sem `reason` (a conversa saiu da IA nesse instante).

**Por que gravar antes de enviar.** O sistema grava a resposta e só então a envia, com o token da empresa, e guarda a situação da entrega. Assim nada chega ao lead sem estar no histórico, uma resposta velha é recusada antes de sair, e uma falha de envio aparece no Chat, reabre a espera do lead para a vigia `ai:watch-replies` e pode ser reenviada.

### 9. Ação

**"Ação"** lê `action`:

- `none`: fim; a IA espera a próxima mensagem do lead;
- `handoff`: **"Transferir"**, `POST /conversations/{id}/handoff` com `summary`;
- `close`: **"Fechar"**, `POST /conversations/{id}/close` com `reason` e `summary`.

Um 409 aqui (alguém da equipe assumiu ou fechou no meio do caminho) é ignorado.

### 10. Erro

**"Erro"** (Stop and Error) recebe as falhas sem tratamento: os dois provedores fora, gravação que não passou. A execução fica marcada como falha no histórico de execuções do n8n, com o id da conversa. Nada foi gravado nem mandado ao lead; a conversa continua na coluna da IA, a vigia `ai:watch-replies` avisa e a equipe pode assumir pelo painel. No Simulador, a tela mostra "A IA não respondeu desta vez". Para ser avisado também pelo n8n, configure um *error workflow* nas configurações do workflow.

### 11. Simulação e "Fazer a IA responder"

O Simulador da IA (página "Simulador" do painel) testa a IA sem a Meta. A mensagem do "lead" simulado entra no workflow pelo mesmo webhook das mensagens reais, de modo que agrupamento, "Decidir", teto, modelo, IA de Fallback, gravação, transferência e fechamento são exatamente os do WhatsApp.

A diferença fica no sistema: a resposta de uma simulação é gravada e aparece no simulador pelo tempo real, mas não é enviada pelo WhatsApp. Nenhum nó do workflow trata a simulação à parte. Ela funciona também com a IA da empresa desligada, para testar antes de ligar, mas não no teto do mês.

Fica de fora só a mídia (o simulador manda só texto).

**O mesmo webhook serve ao botão "Fazer a IA responder"** do Chat: numa conversa real com a IA em que o lead espera resposta, o sistema chama `POST /webhook/ia-simulacao` com a conversa e a última mensagem do lead (`N8nClient::triggerReply`). O caminho é o normal. Quem avisa que a IA ficou sem responder é o próprio sistema (`ai:watch-replies`), não o workflow.

Configuração:

- no n8n, a credencial `Plataforma (X-Platform-Secret)` ligada ao nó "Webhook Simulação" (só a ele; valor = `N8N_PLATFORM_SECRET` do sistema). Os nós que chamam a API não usam credencial: mandam a chave de acesso recebida no corpo;
- no `.env` do sistema, `N8N_SIMULATION_WEBHOOK_URL` com a URL de **produção** do webhook (`https://SEU-N8N/webhook/ia-simulacao`; a URL de teste do n8n só vale com o editor aberto) e `N8N_PLATFORM_SECRET` com o segredo da plataforma. Com qualquer um dos dois vazio, o simulador avisa e não deixa começar, nada é enviado ao n8n e a mensagem que chega pelo webhook da empresa é só gravada.

Segredo da plataforma errado: o n8n responde 403, o sistema grava na conversa o evento "Não foi possível acionar a IA: … HTTP 403" e avisa na tela do simulador.

## Variáveis e credenciais

Segredos ficam em **credenciais** do n8n (tipo *Header Auth*), nunca em nó de código nem no JSON. O `workflow.json` referencia as credenciais só pelo nome; ao importar, o n8n pede para escolher ou criar cada uma.

| Credencial (nome no JSON) | Header | Valor |
|---|---|---|
| `Plataforma (X-Platform-Secret)` | `X-Platform-Secret` | o `N8N_PLATFORM_SECRET` do `.env` do sistema; só no nó "Webhook Simulação", que confere o que o sistema manda |
| `Anthropic (x-api-key)` | `x-api-key` | a chave da Anthropic; nos dois nós "Modelo Anthropic" |
| `OpenAI (Bearer)` | `Authorization` | `Bearer <chave da OpenAI>`; no nó "Modelo OpenAI (IA de Fallback)" |

São só essas três, todas da plataforma. Nenhum segredo de empresa fica no n8n: o segredo da API (`X-Integration-Secret`) e o token do WhatsApp ficam no sistema. O que identifica a empresa e a conversa é a chave de acesso de cada acionamento, que vale 10 minutos.

Configurações sem segredo ficam no nó **"Configuração"** (Set), logo depois do webhook: abra o nó no n8n e edite os valores; os outros nós leem `$('Configuração').first().json.<campo>`. Nada de variável de ambiente: nem toda instalação tem acesso ao servidor do n8n, e o recurso Variables é pago. O `ai:publish-workflow` preserva o que foi digitado nesse nó. O endereço da empresa e o fuso não são campos: um vem do corpo do acionamento (`company_url`) e o outro, do `GET` da conversa (`timezone`). O `timezone` das configurações do workflow é o do próprio n8n, e nenhum nó depende dele.

| Campo | Uso |
|---|---|
| `debounce_seconds` | espera do agrupamento, em segundos (padrão 5) |
| `anthropic_model` | modelo principal (padrão `claude-sonnet-5`) |
| `openai_model` | modelo da IA de Fallback |
| `ai_fallback_enabled` | `true` liga a IA de Fallback |

### Endereço e chave em cada nó

Todo nó que chama `/api/integrations/*` ("Consultar conversa", "Reconsultar conversa", "Mídia: ler da API", "Gravar resposta", "Transferir", "Fechar", os dois "Handoff por…" e os três "Incidente: …") monta a URL com o endereço recebido no corpo do acionamento e manda a chave de acesso do mesmo corpo no header `X-Ai-Access-Key`:

```
{{ $('Webhook Simulação').first().json.body.company_url }}
{{ $('Webhook Simulação').first().json.body.access_key }}
```

Os dois só são lidos do nó "Webhook Simulação", que confere o segredo da plataforma: quem não conhece esse segredo não consegue acionar o fluxo. Assim, cada execução fala só com a empresa que a pediu, e só sobre a conversa do acionamento. Uma execução que passe dos 10 minutos da chave recebe 401 e termina em "Erro".

## Publicação no n8n (passos do dono)

Nada aqui é feito pela execução do plano nem pela suíte. O fluxo e o código do sistema mudam juntos: o fluxo antigo não funciona com a API nova (não manda `message_id`, e a gravação responde 422), e o fluxo novo não funciona com o código antigo (não recebe a chave nem o prompt).

1. **Ponha o código novo no ar** com as migrations aplicadas, inclusive as das empresas (`tenants:migrate`): sem a tabela das chaves de acesso, nenhum acionamento sai. Deixe a IA das empresas desligada até o passo 6.
2. **Publique o fluxo** com `ai:publish-workflow` (abaixo). Num n8n que ainda não tem o workflow, use *Workflows* → *Import from File* → `docs/ia/workflow.json`; ele entra desativado, com o nome `Atendimento-IA` (se renomear no n8n, ponha o mesmo nome em `N8N_WORKFLOW_NAME`).
3. **Confira as três credenciais** nos nós: `Plataforma (X-Platform-Secret)` em "Webhook Simulação", `Anthropic (x-api-key)` nos dois "Modelo Anthropic" e `OpenAI (Bearer)` na IA de Fallback. Os nós que chamam a API ficam sem credencial.
4. **Confira o nó "Configuração"** e apague os campos antigos que nenhum nó lê.
5. **Ative o workflow** e rode o roteiro de teste abaixo, começando pelo Simulador.
6. **Ligue a IA** em cada empresa, em Configurações → IA.
7. **Retire do n8n as credenciais `Atendimento (X-Integration-Secret)` e `Meta WhatsApp (Bearer)`**, depois de o fluxo novo responder de verdade e se nenhum outro fluxo seu as usa. Nenhum nó deste as usa mais, e elas guardam o segredo da API e o token do WhatsApp de uma empresa.

Na Meta, o webhook do aplicativo de cada empresa aponta para o sistema, não para o n8n: o endereço e o código de verificação estão em Configurações → WhatsApp (passo a passo em `docs/envio-whatsapp.md`).

Ajustes prováveis depois do primeiro teste real:

- o objeto de erro na saída de erro dos nós HTTP: os incidentes leem `error.message` e `error.httpCode`, e "Resposta velha?" procura `stale_reply` em `error.message` e `error.error`;
- a referência `$('Nó').first()` dentro do laço "Um por vez", se a versão do n8n não pegar a rodada atual.

### Publicar o workflow pelo terminal: `ai:publish-workflow`

Comando **local** que envia este `workflow.json` ao n8n pela API pública, no lugar de importar o arquivo à mão. Lê quatro variáveis direto do `.env` local (de propósito fora de `config/`), que nunca vão para o servidor:

| Variável | Uso |
|---|---|
| `N8N_API_URL` | base da API pública do n8n, com `/api/v1` (ex.: `https://SEU-N8N/api/v1`) |
| `N8N_API_KEY` | chave da API do n8n (*Settings* → *n8n API*); o comando nunca a imprime |
| `N8N_WORKFLOW_ID` | id do workflow no n8n |
| `N8N_WORKFLOW_NAME` | nome exato desse workflow no n8n; sem ela o comando recusa antes de chamar o n8n |

O que ele faz: recusa em `APP_ENV=production`; lê o workflow pelo id e **para sem alterar nada** se o nome não for exatamente o de `N8N_WORKFLOW_NAME` (o único workflow do n8n que este projeto pode tocar); copia, para cada nó do arquivo que usa credencial, a escolhida no n8n para o nó de mesmo nome (nó que deixou de usar credencial é publicado sem nenhuma); envia `name`, `nodes`, `connections` e `settings`. Não ativa o workflow: depois de publicar, ligue as credenciais dos nós novos (se houver) e ative pelo n8n.

Os nós que saíram do arquivo saem também do n8n na publicação. O nó "Configuração" é preservado como está no n8n: campos antigos dele (o endereço da empresa e os dois do WhatsApp) continuam lá depois de publicar, sem efeito, porque nenhum nó os lê; apague-os à mão.

```bash
vendor/bin/sail artisan ai:publish-workflow
```

## Roteiro de teste

Primeiro pelo Simulador, que não precisa da Meta. Depois, com o número de teste da Meta, o webhook da empresa assinado na Meta e o sistema em homologação (ou local, exposto por túnel):

1. Lead novo do começo à transferência: a mensagem chega pelo webhook da empresa, o sistema aciona o n8n e a conversa sai da coluna da IA com a nota no formato do prompt.
2. Três mensagens seguidas em poucos segundos: uma resposta só. Mande outra enquanto o modelo pensa: a resposta velha não sai, e a execução dela termina sem erro.
3. Lead que insiste no menor preço: fechada com o motivo "Preço", selo na aba Fechados e o sino acende.
4. Desrespeito duas vezes: fechada com "Desrespeito".
5. Foto e PDF com dados do pedido: a IA confirma o que leu.
6. Áudio: a resposta usa a transcrição.
7. `N8N_AI_MESSAGE_LIMIT` baixo (por exemplo 3) no sistema: a IA transfere com despedida antes do fim.
8. Anthropic com chave errada e `ai_fallback_enabled` = `true` em "Configuração": responde pela OpenAI e o incidente aparece no log do sistema (e no e-mail, com `MAIL_*` e o worker da fila).
9. Reentrega da Meta (`duplicate`) de uma mensagem: nada é acionado de novo nem reenviado.
10. Numa empresa com a IA desligada em Configurações → IA: a conversa nova vai direto para a equipe e o n8n não é chamado.
11. Duas empresas com a IA ligada, cada uma com o seu texto: cada lead é atendido com o nome e os textos da empresa dele, e a resposta sai pelo número dela.
12. Número da empresa com o token errado: a resposta aparece no Chat como não enviada, a vigia avisa e "Fazer a IA responder" a reenvia depois de corrigir o token.
