# Envio pela equipe no WhatsApp

Como a resposta da equipe sai do sistema para o WhatsApp do cliente, o que precisa estar configurado e como testar. Os conceitos gerais estão em `docs/dominio.md`; a entrada das mensagens e os avisos de entrega, em `docs/api-n8n.md`.

Os passos que mexem na Meta, no `.env` do servidor, na fila e no n8n são de quem administra a instalação. Faça os passos 2 a 5 de uma vez, num horário calmo, e avise a equipe antes: entre o token (passo 2) e o cadastro do número (passo 4) a equipe não consegue escrever no Chat, e a partir do passo 4 tudo o que ela escrever chega ao cliente de verdade.

## Como funciona

- A mensagem da equipe só nasce pelas Actions `SendAgentMessage` (texto), `SendAgentMedia` (áudio, imagem e PDF), `SendTemplateMessage` (mensagem de retomada) e `RetryMessageDelivery` ("Tentar de novo"). Elas gravam a mensagem com `delivery_status = pending` e, depois do commit, despacham o job `DeliverWhatsappMessage` na fila `whatsapp`, que chama a Cloud API da Meta (`WhatsappCloudApi`). Nenhuma tela, controller ou outra Action chama a Meta.
- A IA não passa por aqui: a resposta dela é enviada pelo workflow do n8n e depois gravada no sistema.
- O número de saída do texto livre é sempre `Conversation::sendingNumber()`: o número pelo qual o cliente escreveu por último, ou o padrão. Números e modelos são dados (`whatsapp_numbers`, `whatsapp_templates`), cadastrados no painel; não há id de número no `.env` nem no código.
- A situação só avança (`DeliveryStatus::canBecome()`): enviando, enviada, entregue, lida ou falhou.
- Sem `WHATSAPP_TOKEN` (ambiente local e testes), nada sai: a mensagem fica só gravada, com a marca "Não enviada: WhatsApp desligado neste ambiente". Simulação e nota interna nunca enviam.

## O que a equipe vê

- A resposta escrita no Chat **chega ao WhatsApp do cliente**. Ao lado do horário aparece a situação: relógio (enviando), um tique (enviada), dois tiques (entregue), dois tiques azuis (lida) ou alerta vermelho (falhou, com o motivo e "Tentar de novo").
- **O cliente vê quem está atendendo.** A mensagem de texto chega ao WhatsApp dele com o nome completo de quem escreveu em negrito na primeira linha (`*Nome completo*`, de `messages.sender_name`) e o texto embaixo. O nome é montado só na entrega; no painel a mensagem continua como foi digitada. Mensagem de retomada (modelo), legenda de imagem ou PDF, nota de voz e as respostas da IA não levam o nome.
- No cabeçalho da conversa, um selo mostra **por qual número ela acontece** e outro mostra até quando a **janela de 24 horas** está aberta.
- **Fora da janela** (mais de 24 horas sem mensagem do cliente por aquele número), o campo de texto dá lugar a um aviso com o botão **"Enviar retomada"**: um texto aprovado pela Meta. Quando o cliente responde, a conversa volta ao texto livre. O campo só de nota interna continua disponível.
- **Por qual número a retomada sai.** O modelo sai pelo número a que pertence. Quando mais de um número ativo tem modelo, a janela de retomada abre com o campo **"Enviar pelo número"**, marcado no número da conversa; os modelos listados são os do número marcado. Ao enviar por outro número, **a conversa passa a acontecer por ele**: fica o evento "{Nome} passou a conversa para o número…", as próximas mensagens da equipe saem por esse número, e a janela de 24 horas passa a ser a desse número: fica aberta se o cliente escreveu por ele nas últimas 24 horas, senão fecha até ele responder ali. A janela avisa disso antes do envio. Se o cliente escrever enquanto a janela de retomada está aberta, o envio é recusado com o aviso "O cliente acabou de escrever: responda em texto livre".
- **"Responder por outro número".** Com a janela aberta, o selo do número oferece esse atalho quando outro número ativo tem modelo: abre a mesma janela de retomada, sem o número da conversa entre as opções. Serve para quando o número da conversa não consegue enviar (por exemplo, problema de pagamento na conta dele). Para tirar um número da escolha sem desativá-lo, desative os **modelos** dele em Modelos de mensagens: ele continua recebendo e respondendo dentro da janela.
- **"Trocar número".** O selo do número oferece a troca quando há outro número ativo, e lista cada um com a sua janela: "Janela aberta até…" (o cliente escreveu por ele nas últimas 24 horas: dá para responder em texto livre na hora), "Fora da janela: envie uma mensagem de retomada depois de trocar" ou, desabilitado, "Fora da janela e sem mensagem de retomada cadastrada". Ao trocar (`SwitchConversationNumber`), a conversa passa a acontecer pelo número escolhido, com o mesmo evento; o responsável e a etapa não mudam. A troca não fixa o número: se o cliente escrever por outro número, a conversa passa para ele ("Cliente passou a escrever pelo número…").
- **A janela é por número**, como na Meta: cada mensagem recebida guarda o número por onde chegou (`messages.whatsapp_number_id`) e `Conversation::lastInboundAtOn()` dá a janela de cada um.

## 1. Token da Meta

O `WHATSAPP_TOKEN` é o token de um **usuário de sistema** do portfólio de negócios da empresa na Meta. Confira, em Configurações do negócio → Usuários do sistema:

- o usuário tem acesso à **conta do WhatsApp** de cada número que vai ser cadastrado, com controle total;
- o token foi gerado com as permissões `whatsapp_business_messaging` e `whatsapp_business_management`;
- o token **não expira** (usuário de sistema).

Pode ser o mesmo token da credencial `Meta WhatsApp (Bearer)` do n8n. O token fica só no `.env` do servidor e na credencial do n8n, nunca no repositório.

## 2. `.env` do servidor

```dotenv
WHATSAPP_TOKEN=<o token do passo 1>
WHATSAPP_GRAPH_VERSION=v23.0
```

Com o token e ainda sem número cadastrado, o Chat mostra "Cadastre um número do WhatsApp para responder" no lugar do campo de mensagem: siga direto para os passos 3 e 4. Depois de salvar o `.env`, refaça o cache de configuração e reinicie os workers:

```bash
php artisan optimize
php artisan queue:restart
```

## 3. Fila

O envio usa a fila `whatsapp`. O worker precisa atendê-la **antes** das outras:

```bash
php artisan queue:work --queue=whatsapp,media,default
```

Sem isso as mensagens ficam em "enviando"; depois de cinco minutos o Chat mostra "Ainda não saiu" com "Tentar de novo".

## 4. Cadastrar o número

No painel, com a permissão `gerenciar_whatsapp` (Administrador ou Super Admin): **Cadastros → Números do WhatsApp → Criar**.

- **Nome:** nome interno, por exemplo "Principal" ou "Campanhas".
- **Telefone:** o número, com DDD.
- **Id do número na Meta:** a "Identificação do número de telefone" que aparece no Gerenciador do WhatsApp (Configuração da API). É o mesmo valor do campo `whatsapp_phone_number_id` do nó "Configuração" do workflow.
- **Ativo** e **Padrão** ligados. Pelo padrão saem as conversas que ainda não têm número, como as abertas pela equipe.

A partir daqui a equipe já responde dentro da janela de 24 horas, e **mensagem que chegar por um número não cadastrado, ou inativo, é recusada**: não vira conversa. Enquanto nenhum número estiver cadastrado, tudo é aceito.

**Teste na hora:** logo depois de salvar, mande um "oi" de um celular seu para o número e confira que a conversa aparece no painel e que a IA responde. Se o id foi digitado errado, as mensagens dos clientes são **recusadas e perdidas** (não ficam guardadas para depois): os Administradores recebem o e-mail "Mensagens recusadas: número do WhatsApp não cadastrado" (`RefusedWhatsappNumberMail`, com intervalo mínimo entre avisos do mesmo número) e o log registra cada recusa. Pelo mesmo motivo, nunca desative o único número ativo.

## 5. Mensagem de retomada

1. No **Gerenciador do WhatsApp → Modelos de mensagens → Criar modelo**, na conta do número:
   - Categoria: **Utilidade** se o texto só retoma um atendimento em andamento; a Meta pode reclassificar como **Marketing** se parecer oferta.
   - **Tipo de variável: Número** (não "Nome"). O painel envia as variáveis por posição; com variável nomeada a Meta recusaria o envio.
   - Nome: o que a empresa quiser, por exemplo `retomada_atendimento`. O sistema não impõe formato de nome: só exige que o cadastro no painel repita o nome e o idioma aprovados.
   - Idioma: Português (BR).
   - Corpo sugerido: `Olá, {{1}}! Aqui é da Empresa Exemplo. Ficamos de continuar o seu atendimento. Podemos seguir por aqui?`
   - Variáveis aceitas pelo painel: `{{1}}` (primeiro nome do contato) e `{{2}}` (primeiro nome de quem envia), nessa ordem. Exemplo com as duas: `Olá {{1}}, tudo bem? Sou {{2}} da Empresa Exemplo. Consegue falar comigo?`
   - Botões de **resposta rápida** podem ser usados ("Agora", "Mais tarde"): o toque do cliente chega ao Chat como uma mensagem de texto com o nome do botão e reabre a janela. Botão de link ou com variável não é suportado.
   - Sem cabeçalho e sem rodapé.
2. Espere a aprovação (costuma levar de minutos a algumas horas).
3. No painel: **Cadastros → Modelos de mensagens → Criar**, com o mesmo número, o mesmo nome, idioma `pt_BR`, a mesma categoria, o texto exatamente como foi aprovado e "Usa o nome do contato" (e "Usa o nome de quem atende", se o texto tem `{{2}}`) ligado.

**Custo:** mensagem de modelo é cobrada pela Meta por mensagem entregue, conforme a categoria. Texto livre dentro da janela de 24 horas, em resposta ao cliente, não é cobrado.

**Categoria no cadastro.** No Chat, a janela de envio abre na aba **Utilidade**; a aba **Marketing** mostra um aviso de que essas mensagens custam várias vezes mais. O número do aviso vem de `WHATSAPP_MARKETING_COST_FACTOR` no `.env` (padrão 9; confira a tabela oficial da Meta e ajuste se mudar; zero deixa o aviso sem número).

## 6. Workflow do n8n

O workflow da IA (`docs/ia/workflow.md`) envia a resposta dela pelo número que o sistema informa em `conversation.whatsapp` e repassa ao sistema os avisos de enviada, entregue, lida e falhou. Ele não filtra por número: conta com o sistema para recusar o que chega por número não cadastrado. Por isso o workflow só deve estar ativo **depois de o passo 4 estar feito e testado**.

Sem o workflow repassando os avisos, os tiques param em "enviada" e **as falhas que a Meta só avisa depois** (número sem WhatsApp, fora da janela) não aparecem: a mensagem fica com um tique, como se tivesse saído.

## 7. Roteiro de teste, com um celular de verdade

Use um celular seu, escrevendo para o número cadastrado.

1. Mande "oi". A IA responde. No painel, a conversa mostra o número e "Janela aberta até…".
2. Assuma a conversa ("Iniciar atendimento") e responda pelo Chat. A mensagem chega ao celular; no painel, o tique vira dois tiques e fica azul quando você abre a conversa no celular.
3. Responda do celular: a janela se renova.
4. Falha provocada: abra uma conversa pela equipe para um contato cujo telefone não tem WhatsApp e envie a mensagem de retomada. A mensagem fica com alerta vermelho e o motivo; "Tentar de novo" repete o envio.
5. Retomada: numa conversa aberta há mais de 24 horas (ou criada pela equipe, sem mensagem do cliente), o campo dá lugar a "Enviar retomada". Envie; o modelo chega ao celular. Responda do celular e confira que o campo de texto volta.
6. Com a conversa na IA, confira que ela continua respondendo normalmente.

## Anexos e áudio

A equipe envia pelo Chat nota de voz, imagens JPG ou PNG e PDF (`SendAgentMedia`): até 10 arquivos por vez, imagem e PDF de até 10 MB cada. Com várias imagens, a legenda (até 1.024 caracteres) vai na primeira. Para o cliente, o áudio aparece como nota de voz, com o ícone de microfone. Vídeo e outros formatos ficam fora.

### Servidor

- O gravador de áudio é a entrada do Vite `resources/js/chat-recorder.js`, com a dependência `opus-recorder`: o build precisa rodar `npm ci` e `npm run build`.
- Limites de upload desejados: Nginx `client_max_body_size` de pelo menos `12m`, PHP `upload_max_filesize` de pelo menos `12M` e `post_max_size` de pelo menos `13M`.

```bash
sudo nginx -T 2>/dev/null | grep -i client_max_body_size
php -r 'echo ini_get("upload_max_filesize"), " ", ini_get("post_max_size"), PHP_EOL;'
```

O `php` da linha de comando e o PHP-FPM podem ter arquivos `ini` diferentes. Confira também o do FPM (por exemplo `/etc/php/<versão>/fpm/php.ini`). Depois de alterar, recarregue o Nginx e o PHP-FPM.

### Roteiro de teste

No computador (Chrome) e no celular (Chrome no Android e Safari no iPhone):

1. Grave um áudio pelo Chat e envie. No celular do cliente aparece como nota de voz, com o ícone de microfone.
2. No Safari do iPhone, repita a gravação: é onde há mais chance de problema com a gravação.
3. Envie uma foto com legenda.
4. Envie várias fotos de uma vez: chegam na ordem escolhida, com a legenda só na primeira.
5. No computador, arraste uma imagem para o Chat e cole uma imagem com Ctrl+V.
6. Envie um PDF.
7. Tente um PDF maior que 10 MB: deve ser recusado, com aviso.
8. Negue o microfone no navegador: aparece o aviso "Libere o microfone…".
9. Provoque uma falha (contato sem WhatsApp) e use "Tentar de novo".

## Roteiro de teste da troca de número

Com dois números cadastrados, por exemplo "Principal" e "Campanhas":

1. Numa conversa em que o cliente escreveu pelo Campanhas, peça a ele que escreva pelo Principal: a conversa passa para o Principal, com o evento "Cliente passou a escrever pelo número Principal…".
2. Abra **"Trocar número"** no selo do número: o Campanhas aparece com "Janela aberta até…".
3. Troque: o selo mostra o Campanhas, o evento "{Nome} passou a conversa para o número Campanhas…" aparece e o campo de texto continua liberado.
4. Responda em texto livre: a mensagem chega ao cliente pelo Campanhas.
5. Numa conversa cujo cliente nunca escreveu pelo outro número, ele aparece "Fora da janela"; ao trocar, o aviso de retomada aparece.

## Responder citando uma mensagem

Quando a equipe responde a uma mensagem pela seta do Chat, o envio (texto, imagem, PDF ou áudio) leva `context: { message_id: <wamid da citada> }` e o cliente vê o trecho citado no WhatsApp. Com vários arquivos, só o primeiro cita. Modelo (retomada), mensagem rápida enviada direto e nota nunca levam citação. Só dá para citar o que `Message::isQuotable()` aceita: mensagem do cliente, da equipe ou da IA que tenha `wamid`.

- **Se a Meta recusar o envio com a citação** (respondeu com erro, então a mensagem com certeza não saiu), o sistema manda de novo na mesma hora, uma vez só, **sem a citação**, e marca a mensagem (`meta.delivery.reply_dropped`); "Tentar de novo" dessa mensagem também sai sem citação. Se a segunda recusa vier, vale o motivo dela, como em qualquer falha. Falha que pode ter chegado à Meta ("Sem confirmação da Meta") ou que nem saiu segue o caminho normal: nunca é reenviada sem citação, para o cliente não receber duas vezes.
- **Citação antiga, ou de mensagem trocada por outro número** (depois de "Trocar número" ou da retomada por outro número): pelo que a Meta descreve, ela ignora a citação e a mensagem chega normal, sem o trecho. Não foi conferido em todos os casos; se ela recusar em vez de ignorar, o reenvio sem citação acima cobre.
- No painel a citação continua aparecendo no balão em todos esses casos.

## Se der errado

- **Mensagem presa em "enviando":** o worker não está atendendo a fila `whatsapp` (passo 3). Depois de cinco minutos o Chat mostra "Ainda não saiu" com "Tentar de novo".
- **Falhou com "Sem confirmação da Meta: confira com o cliente antes de reenviar":** a Meta pode ter entregado a mensagem, mas não confirmou (a resposta demorou ou a conexão caiu no meio). O painel não reenvia sozinho, para o cliente não receber duas vezes. Veja no celular do cliente, ou pergunte, antes de clicar em "Tentar de novo".
- **"Nenhum número do WhatsApp ativo":** falta o passo 4, ou o número foi desativado.
- **Falhou com "Modelo inexistente ou não aprovado na Meta":** o nome ou o idioma cadastrado no painel não bate com o do Gerenciador, ou o modelo ainda não foi aprovado.
- **Falhou com "Problema de pagamento na conta do WhatsApp":** confira a forma de pagamento da conta do WhatsApp na Meta.
- **A IA parou de responder depois do passo 4:** o id cadastrado não é o do número que recebe as mensagens, e por isso elas estão sendo recusadas. Corrija o id no cadastro do número; desativar o número não resolve, porque número inativo também é recusado.
