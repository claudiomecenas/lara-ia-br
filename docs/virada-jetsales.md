# Virada do JetSales (roteiro do dono)

Regras em `docs/superpowers/specs/2026-11-11-virada-jetsales-design.md`. Este roteiro é para o **dono**: mexe na Meta, no painel, no JetSales e na VPS. O Claude Code não acessa produção nem a Meta; ele escreve os comandos e confere os relatórios que você colar.

O número antigo é o **+55 11 98992-3806** (id do número na Meta: `747357078452554`), na conta de mensagens **`transferapiofc`** (id da conta: `1246891967119554`), que pertence ao portfólio Seu Transfer, o mesmo da conta "AppTransfer Driver". O JetSales usa esse número pela **Gupshup**, que aparece como parceira com acesso total.

**Nomes na tela da Meta (mudaram em 2026):** "Conta do WhatsApp" é o **número**; "Conta de mensagens" (*Messaging account*) é a **conta**, onde ficam os modelos e a assinatura do aplicativo. São dois acessos separados.

**Comandos da Meta:** rodam na VPS, na pasta do sistema, com `php artisan tinker --execute`, usando o token que já está no `.env` de produção. Nada de colar token em terminal, arquivo ou conversa. Cole cada bloco inteiro, com as quebras de linha.

> **As leituras deste roteiro foram conferidas em 2026-11-11 com as respostas da Meta. As gravações (webhook do número e assinatura do aplicativo, passo 7 e "Voltar atrás") seguem o que foi feito para o número atual em 2026-11-09/10 e só serão conferidas no dia.** Antes de rodar cada uma, confira o resultado da anterior; se a Meta responder algo diferente do esperado, pare e mande a resposta.

> ✅ **Virada feita em 2026-11-12.** O número antigo entrega ao Lara Atende, é o padrão do painel, a Bela responde por ele, e 272 atendimentos abertos do JetSales foram levados ao quadro (155 de Logística, 84 de Atendimento, 32 de SDR e 1 em "Legado Analisar"); 367 ficaram no Legado. Este roteiro fica como registro. O que o dia ensinou e o roteiro abaixo não previa:
>
> - **Enquanto a Gupshup é parceira da conta, a Meta recusa todo envio do nosso aplicativo** pelo número (`Application does not have permission for this action`, código 10, subcódigo 2593181), embora receber e ler funcionem. A primeira tentativa, de manhã, parou nisso e foi desfeita. O envio só passou depois de remover a Gupshup em Configurações → Contas → Contas de mensagens → `transferapiofc` → Parceiros. Ou seja: remover o parceiro faz parte do dia, antes do passo 7, e é o ponto sem volta do JetSales (ele para de receber e de enviar na hora).
> - **A linha de crédito sai junto com o parceiro e a conta fica sem forma de pagamento, com a moeda em rupia (INR).** A janela de cartão não oferece Real. **Sem forma de pagamento o número não envia nada**: nem modelo, nem texto livre dentro da janela, nem a resposta da Bela (a Meta aceita a chamada e depois avisa a falha, erro `131042`). No dia pareceu que a resposta dentro da janela saía, porque os testes foram com o celular do dono, cuja conversa com o número tinha começado ainda com a linha de crédito; conferido à noite, com outros contatos, que não sai. O cartão do dono foi recusado em rupia e em dólar. **Resolvido em 2026-11-13** com a troca de moeda da conta (Currency Migration API da Meta): o número passou a ser cobrado por uma conta de mensagens nova, em Real, com o cartão do dono (`transferapiofc`, id `29412633885094248`), e voltou a enviar. Registro em `docs/pagamento-conta-whatsapp-antiga.md`.
> - **O aplicativo se assina na conta sem o webhook do número estar gravado** se o comando do webhook falhar (token de verificação errado dá `Callback verification failed … 403`). Nesse intervalo as mensagens vão para o webhook do aplicativo, que é o do AppTransfer. Grave e confira o webhook do número antes de assinar, em comandos separados.
> - O corte de 15 dias do `legacy:promote-open` é contado até o minuto: o ensaio da manhã dava 297 e o da tarde, 273.
> - O token de verificação do webhook da Bela fica só no n8n, no nó "Configuração (verificação)", campo `whatsapp_verify_token`.

## O que acontece no dia

- O número antigo passa a entregar as mensagens ao Lara Atende. A Bela responde o que cair na etapa SDR; o resto cai com a equipe.
- Os atendimentos que estavam abertos no JetSales **e tiveram mensagem nos últimos 15 dias** entram no quadro, na etapa do departamento e com o responsável, com as mensagens antigas dentro da conversa. **Os da etapa LOGISTICA (Logística, GrupoWhatsApp, Ônibus e Vans e Transfes-Execução-3-FUTUROS) entram todos**, qualquer que seja a data. Os outros ficam no Legado e aparecem no histórico se o cliente voltar a escrever.
- Quase todos entram **fora da janela de 24 horas**: a equipe retoma com uma mensagem de retomada do número antigo.
- **Intervalo da virada:** entre ligar o número (passo 7) e levar os abertos ao quadro (passo 9), um cliente que escrever abre uma conversa nova na etapa SDR e a Bela responde. Depois, o atendimento antigo dele fica no histórico em vez de ir ao quadro. Esses casos você alinha à mão (passo 10). Quanto mais curtos forem os passos 8 e 9, menos casos.

## Antes do dia

### 0. Deploy

A `main` com a fase da virada precisa estar em produção (`php artisan migrate --force`, `php artisan queue:restart`), e os três processos rodando no painel da VPS: `queue-worker`, `queue-whatsapp` e `scheduler`. O workflow `Lara-Atende-Bela` precisa estar ativo no n8n: é ele que responde à verificação da Meta no passo 7.

### 1. Acesso na Meta

O usuário do sistema **Lara Atende** precisa de **acesso total nos dois lugares** (feito em 2026-11-11):

- Configurações → Contas → **Contas do WhatsApp** → +55 11 98992-3806 → Atribuir pessoas → Lara Atende.
- Configurações → Contas → **Contas de mensagens** → `transferapiofc` → Atribuir pessoas → Lara Atende.

Só com o primeiro, a leitura do número funciona, mas tudo o que é da conta (modelos, assinatura do aplicativo) responde "objeto não existe ou falta permissão" (erro 100, subcódigo 33). Não é preciso gerar outro token.

**Quem paga as mensagens da conta.** Em Configurações do portfólio → **Cobrança e pagamentos** → Contas → aba **Contas de mensagens**, a `transferapiofc` aparece, em 2026-11-11, com "Linha de crédito, alocada pela Gupshup": a Meta cobra a Gupshup, e ela repassa pelo JetSales. (O menu "Configurações de pagamento → Índia" do Gerenciador do WhatsApp é outra coisa e não interessa.) Enquanto for assim:

- os modelos enviados pelo Lara Atende depois da virada entram na conta da Gupshup/JetSales;
- se a Gupshup retirar a linha de crédito (fim do contrato ou remoção do parceiro), a conta fica sem forma de pagamento e **os modelos param de sair** até você cadastrar a sua.

Por isso a troca da forma de pagamento é o primeiro item de "Depois", antes de remover a Gupshup. Pergunte ao JetSales como eles encerram: se a linha de crédito cai na hora ou com aviso.

### 2. Modelos do número antigo

No Gerenciador do WhatsApp, com a conta **transferapiofc** selecionada, crie os modelos com o prefixo `11989923806_` e tipo de variável **Número**:

- `11989923806_retomada_atendimento` (Utilidade): `Olá, {{1}}! Aqui é da Seu Transfer. Ficamos de continuar o seu atendimento. Podemos seguir por aqui?`
- se quiser, `11989923806_contato_basico` (Marketing), igual ao do número atual.

Em 2026-11-11 a conta tinha `11989923806_retomada_atendimento` (Utilidade, aprovado) e `11989923806_contato_basico` (Marketing, criado e aprovado nesse dia). O `contatobasico` que o JetSales usava foi removido pelo dono. Modelo sem o prefixo não se cadastra no painel.

Espere a aprovação. **Sem ao menos um modelo aprovado, a equipe não consegue retomar os atendimentos que chegam fora da janela.**

### 3. Conferir o número e os modelos

O id do número antigo é `747357078452554`. Esta leitura confere o número, a conta e os modelos:

```bash
php artisan tinker --execute='
  $g = "https://graph.facebook.com/v23.0/";
  $t = config("services.whatsapp.token");
  $get = fn ($p, $q = []) => Http::withToken($t)->timeout(30)->get($g.$p, $q)->body();
  $f = "id,display_phone_number,verified_name,status,quality_rating,webhook_configuration";
  echo "N: ".$get("747357078452554", ["fields" => $f])."\n";
  echo "A: ".$get("1246891967119554", ["fields" => "id,name"])."\n";
  $m = "name,status,category,language";
  echo "M: ".$get("1246891967119554/message_templates", ["fields" => $m, "limit" => 50])."\n";
  '
```

Esperado: em `N:`, `"status":"CONNECTED"` e, antes da virada, `webhook_configuration` só com `application`; em `A:`, o nome `transferapiofc`; em `M:`, os modelos com `"status":"APPROVED"`. Erro de permissão em `A:` ou `M:` quer dizer que o passo 1 não está completo.

A conta só tem esse número (conferido na tela da Meta em 2026-11-11). **Se aparecer outro número nela**, avise antes de seguir: ao assinar o aplicativo na conta (passo 7), os eventos dos outros números iriam para o webhook do aplicativo, que é o do AppTransfer.

A consulta de aplicativos assinados na conta (`GET …/subscribed_apps`) ficou sem resposta da Meta em 2026-11-11 (esgotou o tempo duas vezes); por isso ela não faz parte deste roteiro.

### 4. Cadastrar no painel, ainda desligado

- **Cadastros → Números do WhatsApp → Criar:** nome (por exemplo "Principal"), telefone `11 98992-3806`, o id `747357078452554`, **Ativo desligado**, Padrão desligado.
- **Cadastros → Modelos de mensagens → Criar**, para cada modelo aprovado do passo 2, escolhendo esse número.

Com o número inativo nada muda: ele ainda não recebe nem envia pelo painel.

### 5. Ensaio

Com um backup recente do JetSales na VPS (como em `docs/importacao-jetsales.md`):

```bash
php artisan legacy:import-jetsales ~/backup-jetsales
php artisan legacy:promote-open --dry-run
```

O primeiro atualiza o legado (seguro, não mexe no quadro). O segundo só mostra quantos iriam ao quadro, por etapa e por responsável, quantos esperam resposta e quantos ficariam no legado.

Com o backup de 10/11/2026, dos 622 abertos iriam ao quadro cerca de **296** (155 de Logística, 110 de Atendimento, 31 de SDR) e ficariam no legado cerca de 326 (192 de Atendimento, 75 de SDR, 57 de Follow up e 2 sem departamento), por não terem mensagem há mais de 15 dias. Os números mudam com a data do backup e do comando.

Para outro corte, use `--days`: `php artisan legacy:promote-open --dry-run --days=30` (30 dias) ou `--days=0` (todos). Quem ficou de fora pelo corte de data pode ser levado depois, rodando com mais dias.

Olhe a linha da etapa **SDR**: esses entram sem responsável e a Bela responde se o cliente escrever. Quem você quiser manter com uma pessoa, mova para Atendimento no JetSales antes do backup do dia.

### 5.1 Envio de teste pelo número antigo

Antes de marcar o dia, prove que o aplicativo consegue enviar pelo número antigo, sem ligar webhook nem ativar o número no painel. Mande um "oi" do seu celular para o +55 11 98992-3806 (abre a janela de 24 horas; quem recebe é o JetSales) e, na VPS, troque `SEU_CELULAR` pelo número com DDI e DDD, só dígitos:

```bash
php artisan tinker --execute='
  $g = "https://graph.facebook.com/v23.0/";
  $t = config("services.whatsapp.token");
  $msg = ["messaging_product" => "whatsapp", "to" => "SEU_CELULAR", "type" => "text"];
  $msg["text"] = ["body" => "Teste de envio do Lara Atende"];
  echo Http::withToken($t)->timeout(30)
    ->post($g."747357078452554/messages", $msg)->body()."\n";
  '
```

Esperado: uma resposta com `"messages":[{"id":"wamid…"}]` e a mensagem no celular. Se vier `Application does not have permission for this action`, a virada continua bloqueada.

## No dia, em sequência

### 6. JetSales

- Avise o time para parar de responder pelo JetSales.
- **Desligue robôs, mensagens automáticas e campanhas** da conexão `transferapiofc`. O JetSales continua recebendo as mensagens pela Gupshup enquanto ela for parceira do número; com automação ligada, o cliente receberia resposta dos dois lados.
- **Não remova a Gupshup agora.** Ela sai só em "Depois", quando a virada estiver conferida: removê-la é o que impede a volta ao JetSales.

### 7. Ligar o número ao Lara Atende

A ordem importa. O painel recusa (e não guarda) mensagem que chega por número inativo, então **o número é ativado antes de a Meta começar a entregar**.

**7.1 Painel:** Números do WhatsApp → o número antigo → **Ativo ligado**. Ainda não marque como padrão.

**7.2 Webhook do número**, para os eventos dele irem ao workflow da Bela e não ao webhook do aplicativo, que é do AppTransfer e não se mexe. Use a mesma URL e o mesmo token de verificação do número atual. Para ver a URL usada hoje (ela aparece em `phone_number`):

```bash
php artisan tinker --execute='
  $g = "https://graph.facebook.com/v23.0/";
  $t = config("services.whatsapp.token");
  echo Http::withToken($t)->timeout(30)
    ->get($g."1429847076878674", ["fields" => "webhook_configuration"])->body()."\n";
  '
```

Troque `URL_DO_WEBHOOK_DA_BELA` e `TOKEN_DE_VERIFICACAO` antes de colar:

```bash
php artisan tinker --execute='
  $g = "https://graph.facebook.com/v23.0/";
  $t = config("services.whatsapp.token");
  $url = "URL_DO_WEBHOOK_DA_BELA";
  $verify = "TOKEN_DE_VERIFICACAO";
  $cfg = ["override_callback_uri" => $url, "verify_token" => $verify];
  echo Http::withToken($t)->timeout(30)
    ->post($g."747357078452554", ["webhook_configuration" => $cfg])->body()."\n";
  '
```

Confira antes de seguir; a resposta deve mostrar a URL da Bela em `phone_number`:

```bash
php artisan tinker --execute='
  $g = "https://graph.facebook.com/v23.0/";
  $t = config("services.whatsapp.token");
  echo Http::withToken($t)->timeout(30)
    ->get($g."747357078452554", ["fields" => "webhook_configuration"])->body()."\n";
  '
```

**7.3 Assinar o aplicativo na conta.** É a partir daqui que as mensagens chegam ao Lara Atende. Só rode com o 7.2 conferido: sem o webhook do número, as mensagens iriam para o workflow do AppTransfer.

```bash
php artisan tinker --execute='
  $g = "https://graph.facebook.com/v23.0/";
  $t = config("services.whatsapp.token");
  echo Http::withToken($t)->timeout(60)
    ->post($g."1246891967119554/subscribed_apps")->body()."\n";
  '
```

Resposta esperada: `{"success":true}`. Se o comando ficar parado e terminar em erro de tempo esgotado, não repita às cegas: faça o teste do 7.4, que diz se a assinatura valeu.

**7.4 Teste na hora:** mande um "oi" de um celular para o +55 11 98992-3806. A conversa deve aparecer no painel, com o número antigo na faixa abaixo do cabeçalho, e a Bela deve responder. Se não aparecer em um minuto, confira o id cadastrado (id errado faz o painel recusar as mensagens; os Administradores recebem um e-mail) e a consulta do webhook acima. **Não siga sem esse teste funcionar.**

**7.5 Painel:** marque o número antigo como **Padrão**. O número atual deixa de ser o padrão sozinho e continua ativo.

### 8. Time no Lara Atende

Libere o time. A partir daqui tudo o que for escrito no Chat chega ao cliente pelo número antigo.

### 9. Backup novo, importação e quadro

Exporte o backup do JetSales e copie para a VPS. Rode **um comando de cada vez**, conferindo o relatório antes do seguinte. Nunca rode a importação e a promoção ao mesmo tempo.

```bash
php artisan legacy:import-jetsales ~/backup-jetsales --dry-run
```

```bash
php artisan legacy:import-jetsales ~/backup-jetsales
```

```bash
php artisan legacy:promote-open --dry-run
```

Antes do próximo, **faça um backup do banco**: levar ao quadro não tem comando de volta.

```bash
pg_dump -Fc -f ~/lara-atende-antes-da-virada.dump NOME_DO_BANCO   # ou o backup que você já usa
```

```bash
php artisan legacy:promote-open
```

Só depois de conferir o quadro (passo 10), apague a pasta do backup do JetSales: `rm -rf ~/backup-jetsales`.

**Sobre rodar de novo:** o `legacy:promote-open` não leva duas vezes o mesmo atendimento. Quem ficou no legado porque o contato já tinha conversa aberta, ou porque outro atendimento mais recente dele foi ao quadro, **fica no legado de vez**: uma nova rodada não o traz, mesmo depois de aquela conversa fechar. Só o atendimento de contato que estava na lixeira é tentado de novo, depois de o contato ser restaurado.

### 10. Conferir e alinhar

- **Quadro:** os atendimentos nas etapas, com os responsáveis; os que esperam resposta aparecem destacados.
- **Ficaram no legado por já terem conversa aberta** (número no relatório): são os clientes que escreveram no intervalo. Para cada um, a conversa nova está na SDR ou onde a Bela a deixou; o atendimento antigo aparece no histórico dela. Mova a conversa para a etapa certa e assuma o atendimento.
- **Etapa SDR:** quem não deve ficar com a Bela, mova para Atendimento. A Bela não lê as mensagens antigas do JetSales desses atendimentos: se o cliente escrever, ela o recebe como alguém que está voltando e pede os dados de novo.
- **Fila:** confira que `queue-whatsapp` está rodando; sem ela as respostas ficam em "enviando".
- **Fechados no JetSales depois do backup:** feche à mão no Lara Atende.

## Depois

- **Forma de pagamento, antes de tudo:** em Cobrança e pagamentos → Contas de mensagens → `transferapiofc`, troque a linha de crédito da Gupshup por uma forma de pagamento sua (como a da "AppTransfer Driver"). Se a tela não deixar trocar enquanto a linha de crédito existir, combine com o JetSales o momento em que eles a retiram e cadastre a sua em seguida. Confirme enviando um modelo de retomada para um celular seu. **Atenção à moeda:** a janela "Adicionar dados de pagamento" vem com a moeda "Rupia indiana" preenchida e avisa que localização e moeda não podem ser alteradas depois. Antes de avançar, deixe País Brasil, Moeda **Real brasileiro** e fuso de São Paulo; se não houver Real na lista, pare.
- A Gupshup continua parceira do número até você removê-la (Configurações → Contas → Contas do WhatsApp → +55 11 98992-3806 → Parceiros) ou encerrar o contrato com o JetSales. Enquanto estiver, o JetSales segue recebendo cópia das mensagens. Remova quando tiver certeza de que não volta **e com a sua forma de pagamento já na conta**.
- O legado continua disponível no menu Legado e no histórico de cada contato.

## Voltar atrás

Se algo der errado logo depois do passo 7, desfaça nesta ordem:

1. **Meta, parar de entregar ao Lara Atende:**

   ```bash
   php artisan tinker --execute='
     $g = "https://graph.facebook.com/v23.0/";
     $t = config("services.whatsapp.token");
     echo Http::withToken($t)->timeout(60)
       ->delete($g."1246891967119554/subscribed_apps")->body()."\n";
     '
   ```

2. **Meta, tirar o webhook do número** (para não ficar configuração esquecida):

   ```bash
   php artisan tinker --execute='
     $g = "https://graph.facebook.com/v23.0/";
     $t = config("services.whatsapp.token");
     $cfg = ["override_callback_uri" => ""];
     echo Http::withToken($t)->timeout(30)
       ->post($g."747357078452554", ["webhook_configuration" => $cfg])->body()."\n";
     '
   ```

3. **Painel:** marque o número atual como padrão e desative o número antigo.
4. **JetSales:** religue as automações que você desligou no passo 6 e avise o time para voltar.

O que **não** volta sozinho:

- **Conversas abertas pelo número antigo durante o teste** continuam abertas no Lara Atende. Com o número antigo inativo, uma resposta nelas sairia pelo número atual, que o cliente não conhece: feche essas conversas à mão.
- **Respostas enviadas pelo Lara Atende** não aparecem no JetSales.
- **Atendimentos já levados ao quadro** continuam no quadro; para desfazer isso, só restaurando o backup do banco do passo 9.
