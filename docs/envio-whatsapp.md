# Envio pela equipe no WhatsApp (passo a passo do dono)

Regras completas em `docs/superpowers/specs/2026-11-10-envio-pela-equipe-design.md`.

Este passo a passo é para o **dono**: mexe na Meta, no `.env` de produção, na fila da VPS e no n8n. O Claude Code não acessa produção. Faça na ordem; a Bela continua atendendo durante todo o processo.

**Faça os passos 3 a 7 de uma vez, num horário calmo, e avise a equipe antes:** entre o token (passo 3) e o cadastro do número (passo 5) a equipe não consegue escrever no Chat, e a partir do passo 5 tudo o que ela escrever chega ao cliente de verdade.

## O que muda para a equipe

- A resposta escrita no Chat **chega ao WhatsApp do cliente**. Ao lado do horário aparece a situação: relógio (enviando), um tique (enviada), dois tiques (entregue), dois tiques azuis (lida) ou alerta vermelho (falhou, com o motivo e "Tentar de novo").
- **O cliente vê quem está atendendo.** A mensagem de texto chega ao WhatsApp dele com o nome completo de quem escreveu em negrito na primeira linha e o texto embaixo. No painel a mensagem continua como foi digitada. Mensagem de retomada (modelo), legenda de imagem ou PDF, nota de voz e as respostas da Bela não levam o nome.
- Abaixo do cabeçalho da conversa aparece **por qual número ela acontece** e até quando a **janela de 24 horas** está aberta.
- **Fora da janela** (mais de 24 horas sem mensagem do cliente), o campo de texto dá lugar ao botão **"Enviar mensagem de retomada"**: um texto aprovado pela Meta. Quando o cliente responde, a conversa volta ao texto livre.
- **Por qual número a retomada sai.** Quando mais de um número ativo tem modelo, a janela de retomada abre com o campo **"Enviar pelo número"**, marcado no número da conversa; os modelos listados são os do número marcado. Ao enviar por outro número, **a conversa passa a acontecer por ele**: fica registrado na conversa quem fez a troca, as próximas mensagens da equipe saem por esse número, e a janela de 24 horas passa a ser a desse número (na Meta a janela vale por número): fica aberta se o cliente escreveu por ele nas últimas 24 horas, senão fecha até ele responder ali. A janela avisa disso antes do envio. Se o cliente escrever enquanto a janela de retomada está aberta, o envio é recusado com o aviso "O cliente acabou de escrever: responda em texto livre". Se o cliente escrever de novo para o número anterior, a conversa volta para ele sozinha. Com um número só com modelo, não há campo; se esse número não é o da conversa, o aviso aparece do mesmo jeito. **Com a janela aberta**, a faixa abaixo do cabeçalho mostra, ao lado de "Janela aberta até…", o atalho **"Responder por outro número"** (só quando outro número ativo tem modelo): abre a mesma janela, sem o número da conversa entre as opções, e envia o modelo pelo outro número, movendo a conversa para ele. Serve para quando o número da conversa não consegue enviar (por exemplo, problema de pagamento na conta dele). Para tirar um número da escolha sem desativá-lo (por exemplo, enquanto a conta dele na Meta não envia modelos), desative os **modelos** dele em Modelos de mensagens: ele continua recebendo e respondendo dentro da janela.
- **Trocar o número da conversa.** Na faixa abaixo do cabeçalho, ao lado do número, o link **"Trocar número"** (aparece quando há outro número ativo) abre a lista dos outros números ativos, cada um com a sua janela: "Janela aberta até 13/11 15:40" (o cliente escreveu por ele nas últimas 24 horas: dá para responder em texto livre na hora), "Fora da janela: envie uma mensagem de retomada depois de trocar" ou, desabilitado, "Fora da janela e sem mensagem de retomada cadastrada". Ao trocar, a conversa passa a acontecer pelo número escolhido, com o evento "{Nome} passou a conversa para o número…"; o responsável e a etapa não mudam. A troca não fixa o número: se o cliente escrever de novo por outro número, a conversa passa para ele e a equipe troca de novo. A janela de 24 horas é contada **por número**, como na Meta; ela só conhece as mensagens recebidas depois do deploy desta mudança (antes, a mensagem não guardava o número por onde chegou). A retomada por outro número segue a mesma regra: se o cliente escreveu ali há menos de 24 horas, a conversa continua em texto livre.
- Foto, áudio e documento ainda não são enviados pela equipe.

## 1. Token da Meta

O `WHATSAPP_TOKEN` é o token de um **usuário de sistema** do portfólio de negócios, o mesmo tipo que o n8n usa. Confira, em Configurações do negócio → Usuários do sistema:

- o usuário tem acesso à **conta do WhatsApp** do número atual (e, no futuro, à conta `transferapiofc` do número antigo), com controle total;
- o token foi gerado com as permissões `whatsapp_business_messaging` e `whatsapp_business_management`;
- o token **não expira** (usuário de sistema).

Pode ser o mesmo token que já está na credencial `Meta WhatsApp (Bearer)` do n8n.

## 2. Deploy

Deploy de sempre da `main` com esta fase (nova versão em `releases/`), com:

```bash
php artisan migrate --force
```

As migrations criam as tabelas de números e de mensagens de retomada, as colunas novas e a permissão `gerenciar_whatsapp` para o papel Administrador.

Depois do deploy e **antes** do passo 3, nada muda para a equipe: sem o token, as mensagens continuam só gravadas, com a marca "Não enviada: WhatsApp desligado neste ambiente".

## 3. `.env` de produção

```dotenv
WHATSAPP_TOKEN=<o token do passo 1>
WHATSAPP_GRAPH_VERSION=v23.0
```

`WHATSAPP_PHONE_NUMBER_ID` não é mais lido pelo Lara Atende (o número agora é cadastrado pela tela). Com o token e ainda sem número cadastrado, o Chat mostra "Cadastre um número do WhatsApp para responder" no lugar do campo de mensagem: siga direto para os passos 4 e 5. Depois de salvar:

```bash
php artisan optimize
php artisan queue:restart
```

## 4. Fila

O envio usa a fila `whatsapp`. O worker precisa atendê-la; ajuste o comando do supervisor ou do serviço que roda a fila para incluir essa fila **antes** das outras:

```bash
php artisan queue:work --queue=whatsapp,media,default
```

Sem isso as mensagens ficam em "enviando" para sempre.

## 5. Cadastrar o número

No painel, como Administrador ou Super Admin: **Cadastros → Números do WhatsApp → Criar**.

- **Nome:** por exemplo "Principal".
- **Telefone:** o número atual, com DDD.
- **Id do número na Meta:** a "Identificação do número de telefone" que aparece no Gerenciador do WhatsApp (Configuração da API), só dígitos. É o mesmo valor que está em `whatsapp_phone_number_id` no nó "Configuração" do n8n.
- **Ativo** e **Padrão** ligados.

A partir daqui a equipe já responde dentro da janela de 24 horas, e **mensagem que chegar por um número não cadastrado, ou inativo, é recusada** (a conta da Meta tem o número do AppTransfer Driver, que não pode virar lead). Enquanto nenhum número estiver cadastrado, tudo é aceito como antes.

**Teste na hora:** logo depois de salvar, mande um "oi" do seu celular para o número e confira que a conversa aparece no painel e que a Bela responde. Se o id foi digitado errado, as mensagens dos clientes são **recusadas e perdidas** (não ficam guardadas para depois): os Administradores recebem um e-mail "Mensagens recusadas: número do WhatsApp não cadastrado", no máximo um por hora, e o log registra cada recusa. Pelo mesmo motivo, nunca desative o único número ativo.

## 6. Mensagem de retomada

1. No **Gerenciador do WhatsApp → Modelos de mensagens → Criar modelo**, na conta do número atual:
   - Categoria: **Utilidade** se o texto só retoma um atendimento em andamento; a Meta pode reclassificar como **Marketing** se parecer oferta.
   - **Tipo de variável: Número** (não "Nome"). O painel envia o nome do cliente como a variável de posição 1; com variável nomeada (`{{customer_name}}`) a Meta recusaria o envio.
   - Nome: `<telefone>_retomada_atendimento`, com o telefone do número só em dígitos como prefixo, por exemplo `11927422521_retomada_atendimento` (ver "Convenção de nomes", abaixo).
   - Idioma: Português (BR).
   - Corpo sugerido: `Olá, {{1}}! Aqui é da Seu Transfer. Ficamos de continuar o seu atendimento. Podemos seguir por aqui?`
   - Variáveis aceitas pelo painel: `{{1}}` (primeiro nome do contato) e `{{2}}` (primeiro nome de quem envia), nessa ordem. Exemplo com as duas: `Olá {{1}}, tudo bem? Sou {{2}} da Seu Transfer. Consegue falar comigo?`
   - Botões de **resposta rápida** podem ser usados ("Agora", "Mais tarde"): o toque do cliente chega ao Chat como uma mensagem de texto com o nome do botão e reabre a janela. Botão de link ou de telefone com variável não é suportado.
   - Exemplo para a variável `{{1}}`: um nome, como `Marina`.
   - Sem cabeçalho e sem rodapé.
2. Espere a aprovação (costuma levar de minutos a algumas horas).
3. No painel: **Cadastros → Modelos de mensagens → Criar**, com o mesmo número, o mesmo nome (com o prefixo), idioma `pt_BR`, o texto exatamente como foi aprovado e "Usa o nome do contato" ligado.

### Convenção de nomes (regra do dono, 2026-11-11)

A conta do WhatsApp "AppTransfer Driver" guarda também os modelos do AppTransfer (`transfer_finalizado`, `transfer_iniciado`, `transfer_confirmado`, `equipe_quer_falar_v2`, `motorista_nao_localizou_v2` e outros). Para não misturar, **todo modelo usado pelo Lara Atende leva como prefixo o telefone do número, só em dígitos, com DDD e sem o 55**: `11927422521_retomada_atendimento`. Modelo sem esse prefixo naquela conta é do AppTransfer: não cadastrar no painel nem alterar.

**Custo:** mensagem de modelo é cobrada pela Meta por mensagem entregue, conforme a categoria. Texto livre dentro da janela de 24 horas, em resposta ao cliente, não é cobrado.

**Categoria no cadastro.** Ao cadastrar o modelo no painel, informe a mesma categoria que aparece no Gerenciador do WhatsApp (Utilidade ou Marketing). No Chat, a janela de envio abre na aba **Utilidade**; a aba **Marketing** mostra um aviso em laranja de que essas mensagens custam várias vezes mais. O número do aviso vem de `WHATSAPP_MARKETING_COST_FACTOR` no `.env` (padrão 9: em 2026, no Brasil, fontes de terceiros apontam cerca de R$ 0,32 por mensagem de Marketing contra R$ 0,035 de Utilidade; confira a tabela oficial da Meta e ajuste se mudar; zero deixa o aviso sem número).

## 7. Workflow do n8n

O workflow da Bela ganhou duas mudanças: envia pelo número que o Lara Atende informa e repassa os avisos de entregue e lida. A publicação é feita pelo Claude Code com o seu ok (`bela:publish-workflow`, só o workflow `Lara-Atende-Bela`), **só depois de o passo 5 estar feito e testado**: o workflow novo deixa de filtrar por número e conta com o Lara Atende para recusar o que não é da Seu Transfer.

Publique logo em seguida ao passo 5. Até publicar, os tiques param em "enviada" e **as falhas que a Meta só avisa depois** (número sem WhatsApp, fora da janela) também não aparecem: a mensagem fica com um tique, como se tivesse saído.

## 8. Roteiro de teste, com um celular de verdade

Use um celular seu, escrevendo para o número atual.

1. Mande "oi". A Bela responde. No painel, a conversa mostra o número e "Janela aberta até …".
2. Assuma a conversa ("Iniciar atendimento") e responda pelo Chat. A mensagem chega ao celular; no painel, o tique vira dois tiques e fica azul quando você abre a conversa no celular.
3. Responda do celular: a janela se renova.
4. Falha provocada: abra uma conversa pela equipe para um contato cujo telefone não tem WhatsApp (um fixo, por exemplo) e envie a mensagem de retomada. A mensagem fica com alerta vermelho e o motivo; "Tentar de novo" repete o envio.
5. Retomada: numa conversa aberta há mais de 24 horas (ou criada pela equipe, sem mensagem do cliente), o campo dá lugar a "Enviar mensagem de retomada". Envie; o modelo chega ao celular. Responda do celular e confira que o campo de texto volta.
6. Com a conversa na Bela, confira que ela continua respondendo normalmente.

## Anexos e áudio

A equipe passa a enviar pelo Chat nota de voz, imagens (até 5 por vez, a legenda vai na primeira) e PDF (até 10 MB). Para o cliente, o áudio aparece como nota de voz, com o ícone de microfone.

### Antes do deploy

- Esta versão traz uma dependência nova do npm (`opus-recorder` 8.0.5) e uma entrada nova do Vite (`resources/js/chat-recorder.js`): o build da release precisa rodar `npm ci` e `npm run build`. Não há migration.
- O deploy é por releases (`current` aponta para `releases/<data>`), feito por você. Nunca `git pull` dentro de `current`.
- Confira os limites de upload da VPS (só leitura; quem altera é você). Valores desejados: Nginx `client_max_body_size` de pelo menos `12m`, PHP `upload_max_filesize` de pelo menos `12M` e `post_max_size` de pelo menos `13M`.

```bash
sudo nginx -T 2>/dev/null | grep -i client_max_body_size
php -r 'echo ini_get("upload_max_filesize"), " ", ini_get("post_max_size"), PHP_EOL;'
```

O `php` da linha de comando e o PHP-FPM podem ter arquivos `ini` diferentes. Confira também o do FPM (por exemplo `/etc/php/<versão>/fpm/php.ini`, linhas `upload_max_filesize` e `post_max_size`). Depois de alterar, recarregue o Nginx e o PHP-FPM.

### Roteiro de teste

No computador (Chrome) e no celular (Chrome no Android e Safari no iPhone):

1. Grave um áudio pelo Chat e envie. No celular do cliente aparece como nota de voz, com o ícone de microfone.
2. No Safari do iPhone, repita a gravação: a biblioteca de gravação usa uma API de navegador mais antiga, então é onde há mais chance de problema.
3. Envie uma foto com legenda.
4. Envie várias fotos de uma vez: chegam na ordem escolhida, com a legenda só na primeira.
5. No computador, arraste uma imagem para o Chat e cole uma imagem com Ctrl+V.
6. Envie um PDF.
7. Tente um PDF maior que 10 MB: deve ser recusado, com aviso.
8. Negue o microfone no navegador: aparece o aviso "Libere o microfone…".
9. Provoque uma falha (contato sem WhatsApp) e use "Tentar de novo".

## Trocar o número da conversa

Deploy: `php artisan migrate --force` (cria `messages.whatsapp_number_id`), sem `.env` novo.

1. Numa conversa em que o cliente respondeu pelo Campanhas, peça a ele que escreva pelo Principal: a conversa passa para o Principal, com o evento "Cliente passou a escrever pelo número Principal…".
2. Clique em **"Trocar número"** na faixa do número: o Campanhas aparece com "Janela aberta até …".
3. Troque: a faixa mostra o Campanhas, o evento "{Nome} passou a conversa para o número Campanhas…" aparece e o campo de texto continua liberado.
4. Responda em texto livre: a mensagem chega ao cliente pelo Campanhas.
5. Numa conversa cujo cliente nunca escreveu pelo outro número depois do deploy, o número aparece "Fora da janela"; ao trocar, a faixa vermelha de retomada aparece.

## Responder citando uma mensagem (2026-12-15)

Quando a equipe responde a uma mensagem pela seta do Chat, o envio (texto, imagem, PDF ou áudio) leva `context: { message_id: <wamid da citada> }` e o cliente vê o trecho citado no WhatsApp. Modelo (retomada) nunca leva citação.

- **Se a Meta recusar o envio com a citação** (respondeu com erro, então a mensagem com certeza não saiu), o sistema manda de novo na mesma hora, uma vez só, **sem a citação**, e marca a mensagem (`meta.delivery.reply_dropped`); "Tentar de novo" dessa mensagem também sai sem citação. Se a segunda recusa vier, vale o motivo dela, como em qualquer falha. Falha que pode ter chegado à Meta ("Sem confirmação da Meta") ou que nem saiu (fora do ar) segue o caminho de sempre: nunca é reenviada sem citação, para o cliente não receber duas vezes.
- **Citação de mais de 30 dias, ou de mensagem trocada por outro número** (depois de "Trocar número" ou da retomada por outro número): pelo que a Meta descreve, ela ignora a citação e a mensagem chega normal, sem o trecho. É o esperado da Meta, **não conferido em todos os casos**; se ela recusar em vez de ignorar, o reenvio sem citação acima cobre.
- No painel a citação continua aparecendo no balão em todos esses casos.

## Depois: o número antigo

O número +55 11 98992-3806 está na conta do WhatsApp `transferapiofc`, no mesmo portfólio. Ligá-lo é um roteiro à parte, depois deste teste: acesso do usuário de sistema à conta, webhook do número apontando para o n8n, cadastro em "Números do WhatsApp" e um modelo de retomada naquela conta. **Não faça antes de combinar a virada:** assim que o número entra, a Bela passa a responder os clientes que hoje a equipe atende pelo JetSales.

## Se der errado

- **Mensagem presa em "enviando":** o worker não está atendendo a fila `whatsapp` (passo 4). Depois de cinco minutos o Chat mostra "Ainda não saiu" com "Tentar de novo".
- **Falhou com "Sem confirmação da Meta: confira com o cliente antes de reenviar":** a Meta pode ter entregado a mensagem, mas não confirmou (a resposta demorou ou a conexão caiu no meio). O painel não reenvia sozinho, para o cliente não receber duas vezes. Veja no celular do cliente, ou pergunte, antes de clicar em "Tentar de novo".
- **"Nenhum número do WhatsApp ativo":** falta o passo 5, ou o número foi desativado.
- **Falhou com "Modelo inexistente ou não aprovado na Meta":** o nome ou o idioma cadastrado no painel não bate com o do Gerenciador, ou o modelo ainda não foi aprovado.
- **Falhou com "Problema de pagamento na conta do WhatsApp":** confira a forma de pagamento da conta do WhatsApp na Meta.
- **A Bela parou de responder depois do passo 5:** o id cadastrado não é o do número que recebe as mensagens, e por isso elas estão sendo recusadas. Corrija o id no cadastro do número; desativar o número não resolve, porque número inativo também é recusado.
