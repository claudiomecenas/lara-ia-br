# Envio pela equipe — Design (fase 11: a resposta do Chat sai pelo WhatsApp, com mais de um número)

Data: 2026-11-10
Stack: a do projeto (Laravel 13, Filament 5, Livewire 4, Pest 4, Larastan 7, PostgreSQL, Reverb). Envio pela Cloud API da Meta, direto do Lara Atende, por job em fila.
Base: fases 1 a 10 na `main` e em produção. A Bela atende no número +55 11 92742-2521 desde 2026-11-10.

> **Estado:** aprovada pelo dono em 2026-11-10 (ele pediu a spec direto, sem a rodada de perguntas: as decisões abaixo são minhas e ele as aprovou em bloco; revisão de construtor no mesmo dia). Plano em `docs/superpowers/plans/2026-11-10-envio-pela-equipe.md`. Implementada em `feature/envio-pela-equipe`, mergeada na `dev` e na `main` e enviada em 2026-11-11; faltam deploy, configuração e teste do dono. O que mudou na implementação está em "Ajustes da implementação", no fim.

## Objetivo

Hoje a Bela conversa com o lead e transfere para a equipe, mas a resposta que a atendente escreve no Chat é só gravada no painel: o cliente não recebe nada. Esta fase fecha a conversa de ponta a ponta:

1. **A mensagem que a equipe escreve no Chat chega ao WhatsApp do cliente**, e a atendente vê se foi enviada, entregue, lida ou se falhou.
2. **O painel respeita a janela de 24 horas da Meta**: dentro dela, texto livre; fora dela, só uma mensagem de retomada aprovada (modelo).
3. **Cada conversa sabe por qual número acontece.** A Seu Transfer terá dois números (o atual e o que hoje está no JetSales), os dois atendidos pela Bela e por toda a equipe; são portas de entrada equivalentes, para ter reserva se um cair e medir campanha por número. Com isso pronto, ligar o segundo número é cadastro e configuração, sem código novo.

## O que vem depois (fora desta fase)

- **Ligar o número antigo (+55 11 98992-3806).** Ele está na conta do WhatsApp `transferapiofc`, no mesmo portfólio de negócios da Meta que a conta do número atual; não há migração de número. Falta dar ao aplicativo da Meta acesso a essa conta, apontar o webhook, cadastrar o número no painel e criar o modelo de retomada nela. É um roteiro do dono, que escrevo quando esta fase estiver em produção e testada.
- **A virada do JetSales:** reimportar o backup e levar ao quadro os atendimentos que ainda estiverem abertos. Spec própria.

## Fora de escopo

- Enviar foto, áudio, documento ou localização pela equipe. Só texto e modelo de retomada.
- Responder citando uma mensagem, reações, mensagens interativas (botões, listas).
- Criar, editar ou acompanhar a aprovação de modelos pela tela: o modelo é criado no Gerenciador do WhatsApp pelo dono e só **cadastrado** no painel.
- Envio em massa e campanhas.
- Indicador de "digitando" e presença.
- Relatórios por número (a medição de campanha). Esta fase só registra o número de cada conversa.
- Mudar como a Bela envia: ela continua enviando pelo n8n.

## Como funciona hoje (o que a spec aproveita)

- A Meta entrega os eventos ao n8n; o workflow `Lara-Atende-Bela` repassa o objeto `value` para `POST /api/integrations/whatsapp/inbound`, que grava a mensagem (`ReceiveWhatsappMessage`). O `value` traz `metadata.phone_number_id`, o número que recebeu a mensagem; hoje ele é ignorado.
- Eventos só de status (enviada, entregue, lida, falhou) param no n8n, no nó "Extrair value".
- A resposta da Bela é enviada pelo n8n (`POST graph.facebook.com/{versão}/{phone_number_id}/messages`) e depois gravada por `POST /conversations/{id}/ai-messages`, sem o `wamid`.
- A resposta da equipe passa por `SendAgentMessage`, que grava a mensagem `outbound` e para aí.
- O Lara Atende já fala com a Meta para baixar mídia: `App\Services\Whatsapp\WhatsappCloudApi` (interface, `GraphWhatsappCloudApi`, `UnconfiguredWhatsappCloudApi`, fake em `tests/Support/`), com `WHATSAPP_TOKEN` e `WHATSAPP_GRAPH_VERSION`.
- Só existe uma conversa aberta por contato.

## Decisões

1. **Quem envia é o Lara Atende, direto à Meta, por job em fila.** Não passa pelo n8n: é um salto a menos, o painel fica sabendo na hora se a Meta recusou, e o padrão é o mesmo do AppTransfer (`docs/ecossistema.md`). O n8n continua só com a Bela.
2. **Um token para todos os números.** O `WHATSAPP_TOKEN` é de um usuário de sistema que tem acesso às contas do WhatsApp dos dois números. Não há token por número.
3. **Números são dados, cadastrados pelo dono.** Tabela e tela "Números do WhatsApp" (Cadastros), com nome, telefone, o id do número na Meta, ativo e padrão. Nenhum número é criado por migration: telefone real não entra no repositório, e o `.env` de produção ainda não tem as variáveis do WhatsApp. O dono cadastra o número atual pela tela logo depois do deploy. A variável `WHATSAPP_PHONE_NUMBER_ID` deixa de ser lida pelo Lara Atende.
4. **A conversa é do número pelo qual o cliente escreveu por último.** Continua existindo uma só conversa aberta por contato. Se o cliente escrever pelo outro número, a mesma conversa passa para ele, um evento registra a troca ("Cliente passou a escrever pelo número …") e as respostas seguintes saem por ali.
5. **Conversa sem número usa o número padrão.** Vale para a conversa aberta pela equipe (formulário de nova conversa, "Reabrir") e para as que já existiam antes desta fase: enquanto o cliente não escrever, ela sai pelo número padrão e está fora da janela. Só não dá para responder quando não há nenhum número ativo cadastrado.
6. **Janela de 24 horas:** conta da última mensagem do cliente **naquele número**. Dentro dela, o campo de mensagem funciona como hoje. Fora dela, o campo dá lugar a um aviso e ao botão "Enviar mensagem de retomada".
7. **Mensagem de retomada = modelo aprovado na Meta, cadastrado no painel** por número: nome do modelo, idioma, o texto (para o Chat mostrar o que foi enviado) e se o texto usa o nome do contato na variável `{{1}}`. Modelo com outras variáveis, botões ou mídia não é suportado nesta fase. Quando o cliente responde, a janela abre e a conversa segue em texto livre.
8. **Situação de entrega em cada mensagem da equipe:** enviando, enviada, entregue, lida ou falhou, com o motivo da falha em português e o botão "Tentar de novo".
9. **Tentativas:** o job repete sozinho só em falha passageira (erro 5xx, 408, 429 ou de rede), até 3 vezes com espera crescente. Recusa da Meta (4xx) não repete: a mensagem fica como "falhou".
10. **Os avisos de status passam a chegar ao Lara Atende.** O workflow do n8n deixa de descartar eventos só de status e os repassa ao mesmo `POST /whatsapp/inbound`, que hoje já aceita `statuses` e os ignora.
11. **A Bela fica pronta para dois números, sem mudar de comportamento:** a API passa a dizer ao n8n por qual número a conversa acontece, e o workflow envia por ele em vez de usar um id fixo. As respostas da Bela continuam sem situação de entrega.
12. **Nada é enviado em simulação, em legado nem para nota interna.** Mensagem para conversa na etapa da Bela continua recusada como hoje (a equipe assume primeiro).
13. **Sem token configurado** (ambiente local, ou produção antes do `.env`), nada é enviado: a mensagem é gravada como hoje, sem situação de entrega, com a marca "não enviada: WhatsApp desligado neste ambiente". Nenhum teste e nenhum ambiente local envia mensagem de verdade.
14. **Permissão nova `gerenciar_whatsapp`** ("Cadastrar números e modelos do WhatsApp"), de início só para Administrador (o Super Admin tem tudo). Enviar mensagem e modelo é de todo atendente.
15. **Mensagem recebida por um número que o painel não conhece, ou que está inativo, é recusada** (`invalid`, "Número não cadastrado"), sem criar contato nem conversa. A conta da Meta tem outros números (o do AppTransfer Driver), e uma mensagem deles não pode virar lead da Seu Transfer nem ser respondida pela Bela. Duas exceções, para nada parar no deploy: enquanto **nenhum** número estiver cadastrado, e quando o evento vier sem `metadata`, a mensagem é aceita como hoje e a conversa fica sem número.
16. **O envio vai para o identificador que a Meta informou** (`wa_id`), guardado no contato a cada mensagem recebida; para contato que nunca escreveu, vai para o telefone canônico. O `wa_id` brasileiro costuma vir sem o 9º dígito, e é ele que o workflow da Bela já usa.
17. **"Tentar de novo" é um envio novo:** vale também para a falha que chegou depois, por aviso da Meta, quando a mensagem já tinha o id do envio. O id antigo vai para o histórico da mensagem e um aviso atrasado dele é ignorado.
18. **Volume de avisos:** cada mensagem enviada gera até três avisos (enviada, entregue, lida), inclusive as da Bela, que o Lara Atende descarta por não terem o id gravado. O n8n já executa o workflow para esses eventos hoje; o que muda é uma chamada a mais ao Lara Atende por aviso, bem abaixo do limite de 300 por minuto no volume atual.

## Modelo de dados

Migration nova.

`whatsapp_numbers`:

| coluna | tipo | observação |
|---|---|---|
| `label` | string(60) | nome interno, ex.: "Principal", "Campanhas" |
| `phone` | string(20), único | telefone canônico (E.164), pelo `PhoneNormalizer` |
| `phone_number_id` | string(40), único | id do número na Meta |
| `is_default` | boolean | exatamente um número ativo é o padrão |
| `is_active` | boolean | número inativo não envia nem é escolhido como padrão |

`whatsapp_templates`:

| coluna | tipo | observação |
|---|---|---|
| `whatsapp_number_id` | FK | modelos são da conta de cada número |
| `name` | string(100) | nome do modelo na Meta |
| `language` | string(10), default `pt_BR` | |
| `body` | text | o texto aprovado, com `{{1}}` onde entra o nome |
| `uses_contact_name` | boolean | envia o primeiro nome do contato na variável `{{1}}` |
| `is_active` | boolean | |

Único por (`whatsapp_number_id`, `name`, `language`).

`conversations`:

| coluna | tipo | observação |
|---|---|---|
| `whatsapp_number_id` | FK nula | número pelo qual o cliente escreveu por último (decisão 4); nula = usa o padrão (decisão 5) |
| `last_inbound_at` | timestamp nulo | última mensagem do cliente no número atual da conversa; base da janela |

`contacts`:

| coluna | tipo | observação |
|---|---|---|
| `wa_id` | string(20), nulo | identificador do contato na Meta, como veio no `from` da última mensagem recebida (decisão 16) |

`messages`:

| coluna | tipo | observação |
|---|---|---|
| `delivery_status` | string(20), nulo | `pending`, `sent`, `delivered`, `read`, `failed`; nulo para o que não é envio pelo painel |
| `delivery_error` | string(500), nulo | motivo da falha, já em português |

O `wamid` (coluna que já existe) guarda o id que a Meta devolve no envio. O modelo usado fica em `meta.template` (`name`, `language`); os horários de entregue e lida e os ids de tentativas anteriores, em `meta.delivery`.

**Dados já existentes** (migration de dados, para frente): conversas abertas, não simuladas e não de legado, ganham `last_inbound_at` = data da última mensagem `inbound`. Elas ficam sem número e usam o padrão (decisão 5). Mensagens antigas ficam com `delivery_status` nulo, e os contatos, sem `wa_id` até escreverem de novo.

Enums: `App\Enums\DeliveryStatus` (com rótulo e ordem: uma situação nunca volta para trás, `read` não vira `delivered`).

## Lógica

Regras em Actions (`app/Actions/Atendimento/`), como o resto do projeto. O contrato das existentes não muda.

**Número da conversa.** `Conversation::sendingNumber(): ?WhatsappNumber` = o número da conversa, se ativo; senão o número padrão ativo; senão nulo.

**Janela.** `Conversation::whatsappWindowOpen(): bool` = tem `last_inbound_at` com menos de 24 horas. `whatsappWindowEndsAt()` para a tela.

**`ReceiveWhatsappMessage`** (existente) passa a receber o `phone_number_id` do `metadata`:
- número cadastrado e ativo: grava `whatsapp_number_id` e `last_inbound_at` na conversa e o `wa_id` no contato;
- se a conversa aberta era de outro número, troca e grava o evento da decisão 4;
- número desconhecido ou inativo: `invalid` com "Número não cadastrado", nada gravado, aviso no log (decisão 15);
- sem `metadata`, ou sem nenhum número cadastrado: aceita como hoje; grava `last_inbound_at` e o `wa_id`, e não mexe no número da conversa.

**`SendAgentMessage`** (existente): mesmas pré-condições de hoje, mais duas, que só valem com o WhatsApp configurado: sem número para enviar (`sendingNumber()` nulo), lança `ConversationActionNotAllowed` ("Nenhum número do WhatsApp ativo: cadastre um em Números do WhatsApp"); com a janela fechada, lança ("Fora da janela de 24 horas: envie uma mensagem de retomada"). Grava a mensagem com `delivery_status = pending` e, depois do commit, despacha o job de envio. Sem WhatsApp configurado (decisão 13), grava como hoje, com `delivery_status` nulo, e não despacha nada. Simulação nunca passa por aqui com envio: o caminho dela é `SendSimulatedLeadMessage`.

**`SendTemplateMessage`** (nova): WhatsApp configurado, conversa aberta, fora da etapa da IA, com número para enviar, e modelo ativo daquele número. Aceita, assume ou transfere a conversa do mesmo jeito que `SendAgentMessage` faz hoje. Grava uma mensagem `outbound` com o texto do modelo já com o nome preenchido, `meta.template` e `delivery_status = pending`, e despacha o job. Pode ser usada também dentro da janela.

**Job `DeliverWhatsappMessage`** (fila `whatsapp`): envia pela Meta (texto ou modelo) para o `wa_id` do contato (ou o telefone canônico, decisão 16), pelo `phone_number_id` de `sendingNumber()`. Sucesso: grava o `wamid` e `sent`. Falha passageira: repete (decisão 9). Recusa ou fim das tentativas: `failed` com o motivo. Não envia de novo uma mensagem que já tem `wamid`. Toda mudança de situação avisa as telas por `Realtime::conversationChanged()`.

**`RetryMessageDelivery`** (nova): só para mensagem `failed` de conversa aberta; guarda o `wamid` antigo em `meta.delivery`, limpa a coluna, volta a `pending` e despacha o job (decisão 17). Se a janela fechou e a mensagem é texto livre, recusa com a mensagem da janela.

**`RecordWhatsappStatuses`** (nova), chamada pelo inbound para cada item de `statuses`: acha a mensagem pelo `wamid` e avança a situação (`sent` → `delivered` → `read`, ou `failed` com o motivo). `wamid` desconhecido é ignorado. Repetição do mesmo status não muda nada.

**Motivos de falha em português** para os códigos mais comuns da Meta, e o texto original para os demais: fora da janela de 24 horas (131047), número sem WhatsApp (131026), modelo inexistente ou não aprovado (132001), limite de envio atingido (131048, 131056, 130429), problema de pagamento na conta (131042).

**Serviço.** `WhatsappCloudApi` ganha `sendText(string $phoneNumberId, string $to, string $body): string` e `sendTemplate(string $phoneNumberId, string $to, string $name, string $language, array $bodyParameters): string`, que devolvem o `wamid`, e `isConfigured(): bool`. Duas exceções: falha passageira e recusa (com código e mensagem da Meta). A implementação "não configurada" e o fake de teste acompanham.

## API do n8n e workflow da Bela

- `POST /whatsapp/inbound`: lê `metadata.phone_number_id`; processa `statuses`. A resposta ganha `statuses_applied` (quantos mudaram alguma mensagem). O resto do formato não muda.
- Os blocos `conversation` das respostas ganham `whatsapp`: `{ "phone_number_id": "...", "label": "..." }`, com o número de `sendingNumber()`; `null` em simulação e quando não há número ativo.
- Workflow (`docs/bela/workflow.json` e `workflow.md`, publicado por `bela:publish-workflow`):
  - "Extrair value" deixa de filtrar por um `phone_number_id` fixo (quem recusa número desconhecido é o Lara Atende, decisão 15) e deixa passar eventos só de status;
  - eventos só de status vão ao inbound e param ali;
  - "Enviar WhatsApp" usa o `phone_number_id` devolvido em `conversation.whatsapp`; sem ele, usa o do nó "Configuração", como hoje.
- `docs/api-n8n.md` atualizado.

## Telas

### Chat

- **Mensagem da equipe:** ao lado do horário, a situação: relógio (enviando), um tique (enviada), dois tiques (entregue), dois tiques azuis (lida), alerta vermelho (falhou). Na falha, o motivo abaixo da mensagem e o botão "Tentar de novo".
- **Cabeçalho da conversa:** o número pelo qual ela acontece (nome e telefone) e a janela: "Janela aberta até 14:32" ou "Fora da janela de 24 h".
- **Campo de mensagem fora da janela:** no lugar do campo, o aviso "Fora da janela de 24 horas. O WhatsApp só permite uma mensagem de retomada aprovada." e o botão "Enviar mensagem de retomada", que abre a escolha do modelo (com o texto que o cliente vai receber) e confirma. Sem modelo cadastrado para o número: "Nenhuma mensagem de retomada cadastrada para este número".
- **Sem nenhum número ativo cadastrado:** aviso no lugar do campo ("Cadastre um número do WhatsApp para responder").
- **Sem WhatsApp configurado:** o campo funciona como hoje e cada mensagem leva a marca da decisão 13.
- Vale no computador e no celular, com o mesmo markup (`lg:`), alvos de toque de 44px.

### Quadro e lista do Chat

O cartão mostra um alerta quando a última mensagem da equipe falhou. Nada mais muda.

### Números do WhatsApp e Mensagens de retomada (Cadastros)

Dois Resources para quem tem `gerenciar_whatsapp`:

- **Números do WhatsApp:** lista e formulário com nome, telefone (`CanonicalPhone` não se aplica: é número da empresa; valida formato pelo `PhoneNormalizer`), id do número na Meta, ativo e padrão. Marcar um como padrão desmarca o outro. Não se exclui número que tem conversa; desativa-se.
- **Mensagens de retomada:** lista e formulário com número, nome do modelo, idioma, texto e "usa o nome do contato". O formulário lembra que o modelo precisa estar aprovado no Gerenciador do WhatsApp com o mesmo nome e idioma.

## Passo a passo do dono (entregue com a fase)

`docs/envio-whatsapp.md`:

1. Conferir o token: usuário de sistema com as permissões de mensagens e de gerenciamento do WhatsApp e acesso à conta do número atual.
2. `.env` de produção: `WHATSAPP_TOKEN`. Depois do deploy, cadastrar o número atual em Números do WhatsApp (nome, telefone e o id do número na Meta) e marcá-lo como padrão.
3. Fila: o worker passa a atender também a fila `whatsapp`.
4. Criar no Gerenciador do WhatsApp o modelo de retomada (texto sugerido na doc, categoria e custo explicados: modelo é cobrado pela Meta por conversa iniciada) e cadastrá-lo no painel depois de aprovado.
5. Publicar o workflow do n8n.
6. Roteiro de teste com um celular de verdade: resposta dentro da janela, tiques, falha provocada, retomada fora da janela.

Comandos de produção são escritos e entregues; o Claude Code não os executa.

## Testes (Feature, Pest, factories; a Meta sempre pelo fake)

- **Janela:** aberta, fechada, sem mensagem do cliente, no limite das 24 horas, depois de trocar de número.
- **`ReceiveWhatsappMessage`:** grava número, `last_inbound_at` e `wa_id`; troca de número com evento; número desconhecido ou inativo é recusado sem criar nada; sem `metadata` ou sem nenhum número cadastrado, aceita como hoje; duplicata não mexe na janela.
- **`SendAgentMessage`:** dentro da janela grava `pending` e despacha; fora recusa; conversa sem número sai pelo padrão; sem número ativo recusa; sem WhatsApp configurado grava sem situação e não despacha; as pré-condições antigas continuam.
- **`SendTemplateMessage`:** efeito, evento, cada pré-condição violada; nome do contato na variável; modelo de outro número recusado.
- **Job:** envia para o `wa_id`, ou para o telefone canônico quando não há; sucesso grava `wamid` e `sent`; passageira repete; recusa vira `failed` com o motivo em português; mensagem com `wamid` não é reenviada; aviso em tempo real.
- **`RetryMessageDelivery`** e **`RecordWhatsappStatuses`:** avanço de situação, ordem (lida não volta a entregue), `wamid` desconhecido, repetição, falha com código.
- **API:** inbound com `metadata` e com `statuses`; bloco `whatsapp` nas respostas; evento só de status.
- **Chat:** tiques, motivo e "Tentar de novo"; cabeçalho com número e janela; campo trocado pelo aviso fora da janela; envio de retomada; conversa sem número.
- **Resources:** acesso por `gerenciar_whatsapp`; um só padrão; não excluir número com conversa.
- **Workflow:** `BelaWorkflowJsonTest` cobre o envio pelo número da conversa e a passagem dos status.
- **Migration de dados:** `last_inbound_at` nas conversas abertas existentes.

## Critérios de conclusão

- Os três portões verdes e `npm run build`.
- Revisão fresca do código.
- Passo a passo e comandos de produção entregues.
- Teste do dono em produção, no número atual, com um celular de verdade (roteiro do passo 6).

## Deixado para quem constrói

- Nomes exatos de classes, colunas auxiliares e ícones.
- Espera entre as tentativas do job.
- Como o cabeçalho mostra número e janela no celular sem roubar espaço do nome do contato.
- Lista completa dos códigos de erro traduzidos, além dos citados.

## Ajustes da implementação (2026-11-10, depois da revisão do código)

1. **Envio sem confirmação não é repetido** (muda a decisão 9). A Meta não tem chave de idempotência: se ela aceitou a mensagem e a resposta se perdeu, repetir entrega a mesma mensagem duas vezes ao cliente. O job só repete sozinho quando a requisição comprovadamente não chegou à Meta (não conectou, 5xx, 408, 429). Quando a resposta demora demais, a conexão cai no meio ou a resposta vem sem o id, a mensagem fica como "falhou" com "Sem confirmação da Meta: confira com o cliente antes de reenviar", e a pessoa decide.
2. **Entrega com trava.** O job marca a mensagem como "em envio" sob trava de linha antes de chamar a Meta. Dois workers nunca enviam a mesma mensagem, e uma entrega que morreu no meio (worker derrubado entre a chamada e a gravação) vira "sem confirmação" em vez de ser reenviada.
3. **Mensagem presa em "enviando"** há mais de 5 minutos (job perdido, fila sem worker) mostra "Ainda não saiu" e aceita "Tentar de novo".
4. **Número recusado avisa por e-mail.** A recusa da decisão 15 não guarda a mensagem; se o id for cadastrado errado, leads reais se perdem. Cada recusa vai para o log e os Administradores recebem um e-mail, no máximo um por número por hora.
5. **Ordem do pós-deploy:** o workflow do n8n só é publicado depois de o número estar cadastrado e testado, porque ele deixa de filtrar por número (passo a passo em `docs/envio-whatsapp.md`).
6. **Modelos com duas variáveis e botões de resposta rápida** (pedido do dono em 2026-11-11, no primeiro modelo real, `11927422521_contato_basico`): além de `{{1}}` (nome do contato), o modelo pode ter `{{2}}`, preenchida com o primeiro nome de quem envia (`uses_attendant_name`). O toque do cliente num botão de resposta rápida chega como mensagem de texto com o nome do botão. A tela passou a se chamar **"Modelos de mensagens"** (era "Mensagens de retomada"); no Chat, o botão continua "Enviar mensagem de retomada".
7. **Convenção de nomes na Meta:** todo modelo do Lara Atende leva o telefone do número em dígitos como prefixo (`11927422521_…`), porque a conta é dividida com os modelos do AppTransfer; tipo de variável "Número".
8. **O aviso de fora da janela é um alerta vermelho** no lugar do campo de mensagem (pedido do dono em 2026-11-11).
9. **Categoria do modelo e abas na janela de envio** (pedido do dono em 2026-11-11): o modelo guarda a categoria da Meta (`category`: Utilidade ou Marketing). A janela "Mensagem de retomada" do Chat tem duas abas, abre em Utilidade e mostra, na aba Marketing, um aviso em laranja de que essas mensagens custam cerca de N vezes mais (`services.whatsapp.marketing_cost_factor`, padrão 9).
