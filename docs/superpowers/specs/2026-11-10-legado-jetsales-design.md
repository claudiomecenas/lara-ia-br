# Legado do JetSales — Design (fase 10: atendimentos e mensagens antigas)

Data: 2026-11-10
Stack: a do projeto (Laravel 13, Filament 5, Livewire 4, Pest 4, Larastan 7, PostgreSQL).
Base: fases 1 a 9 na `main` e em produção. Os contatos do JetSales já estão importados (fase 8, `docs/superpowers/specs/2026-11-10-base-de-contatos-design.md`).

> **Estado:** aprovada pelo dono em 2026-11-10 (brainstorm e revisão de construtor no mesmo dia). Plano em `docs/superpowers/plans/2026-11-10-legado-jetsales.md`. Implementada em `feature/legado-jetsales`, mergeada na `dev` e na `main` e enviada em 2026-11-10; faltam o deploy e a carga em produção, que são do dono. Duas mudanças feitas na implementação estão em "Ajustes da implementação", no fim.

## Objetivo

A Seu Transfer atende pelo JetSales desde agosto de 2023 e vai desligá-lo. O JetSales guarda 8.294 atendimentos e cerca de 280 mil mensagens. Esta fase traz esse passado para o Lara Atende, para que:

1. **quando um lead antigo voltar a escrever**, quem atende veja no histórico do contato, dentro do Chat, o que já foi conversado com ele. Este é o uso que importa;
2. exista um lugar de consulta, o menu **Legado**, para uma auditoria de atendimento quando for necessária. Uso raro.

O legado é arquivo: não entra no quadro, nas abas do Chat, nos contadores nem nos avisos.

## O que vem depois (fora desta fase, em ordem)

Esta fase é a primeira de três trabalhos que o dono quer, cada um com spec própria:

1. **Importação do legado** (esta spec).
2. **Envio pela equipe com dois números.** Hoje a resposta da atendente só é gravada (`SendAgentMessage` não chama a Meta). O dono vai trazer o número do JetSales para o Lara Atende e manter o número atual; os dois são portas de entrada equivalentes, atendidos pela Bela e por todo o time, e o sistema registra por qual número cada conversa chegou (reserva se um cair, medição de campanha por número).
3. **Virada.** No dia em que o time deixar o JetSales, o dono exporta um backup novo, reimporta e os atendimentos que ainda estiverem abertos no JetSales entram no quadro, na etapa mapeada e com o responsável.

## Fora de escopo

- **Colocar atendimentos abertos no quadro.** Decisão do dono: só no dia da virada. Esta fase guarda tudo o que a virada vai precisar (situação no JetSales, etapa, responsável), mas não promove nada. A regra da promoção depende do número da conversa (trabalho 2) e será escrita na spec da virada.
- **Arquivos de mídia** (fotos, áudios, PDFs). Decisão do dono: basta o texto. Nada é baixado nem copiado para o S3.
- Transcrição de áudio antigo, resumo por IA das conversas antigas.
- Tags, status de lead e demais campos do JetSales que não estão no backup.
- Responder, reabrir, mover ou fechar uma conversa de legado. É só leitura.
- Importar pela tela. A importação é por comando, rodado pelo dono.
- A aba **Fechados** do Chat agrupada por lead. É um ajuste separado, já aprovado pelo dono, feito em `feature/fechados-por-lead`. A branch desta fase sai da `dev` depois que esse ajuste for mergeado, porque os dois mexem em `ConversationList`.

## O backup

Uma pasta com três arquivos CSV, separados por `;`, em UTF-8 com BOM, campos de texto entre aspas e com quebras de linha dentro. Datas em ISO 8601 UTC (`2023-11-16T17:19:23.813Z`). Análise de 2026-11-10:

| arquivo | colunas | linhas |
|---|---|---|
| `contacts.csv` | `id;name;number;email;isGroup;createdAt;updatedAt` | 12.949 (17 grupos). Não é usado pela importação: os contatos já estão no banco |
| `tickets.csv` | `id;contactId;status;userId;queueId;lastMessage;createdAt;updatedAt;closedAt` | 8.294: 7.672 `closed`, 620 `open`, 2 `pending`; de 7.288 contatos (um contato chega a ter 72) |
| `messages.csv` | `id;ticketId;contactId;body;fromMe;mediaType;mediaUrl;ack;createdAt` | 280.692 válidas, de 22/08/2023 a 10/11/2026; `id` é UUID, sem repetição |

Fatos que moldam o desenho:

- O backup **não traz nome de departamento nem de usuário**, só os números. Os nomes vieram de prints do dono e do cruzamento com os atendimentos (tabelas abaixo).
- A mensagem **não diz quem a enviou**. O único sinal é a assinatura que o JetSales põe no começo do texto: `*Ingrid - Seu Transfer*:` ou `*Ingrid da Seu Transfer*:` seguida de quebra de linha.
- Das 186.669 mensagens enviadas pela empresa (`fromMe = true`), cerca de 64 mil têm assinatura de pessoa: Ingrid 47.674, Aliah 9.800, Felipe 3.046, Claudio/Cláudio 2.057, Vitória 1.271, Neto 183. As outras ~122 mil não têm assinatura (robô, campanha, celular).
- Negrito no começo do texto nem sempre é assinatura (`*Como funciona*`, `*ORÇAMENTO*`). Só vale o formato `*<nome> - Seu Transfer*` ou `*<nome> da Seu Transfer*`.
- 4.343 mensagens têm `contactId` diferente do `contactId` do atendimento. Vale o do atendimento.
- Uma mensagem tem quebras de linha fora das aspas e ocupa 5 linhas com número errado de colunas. Linha com número errado de colunas é pulada e contada.
- Um atendimento chega a ter 3.227 mensagens; a mediana é 29 e 16 atendimentos passam de 200.
- 17 atendimentos (4.549 mensagens) são de grupos, que não foram importados como contatos.
- Nenhum contato tem mais de um atendimento não fechado.
- O JetSales continua em uso até a virada: o backup é uma foto, e a importação será rodada de novo com backups mais novos.

## Decisões

### Do dono (2026-11-10)

1. **Departamento do JetSales → etapa do Lara Atende:**

   | `queueId` | departamento no JetSales | atendimentos | etapa |
   |---|---|---|---|
   | 394 | 0-SDR | 1.158 | SDR |
   | 230 | 1-Atendimento | 5.577 | ATENDIMENTO |
   | 403 | 1-Folow UP - 0 | 40 | FOLLOW UP |
   | 405 | 1-Folow UP - 1 | 26 | FOLLOW UP |
   | 404 | 1-Folow UP Shows | 33 | FOLLOW UP |
   | 228 | 2-Logística | 259 | LOGISTICA |
   | 395 | 3-GrupoWhatsApp | 205 | LOGISTICA |
   | 393 | Ônibus e Vans | 10 | LOGISTICA |
   | 385 | Transfes-Execução-3-FUTUROS | 130 | LOGISTICA |
   | qualquer outro número (hoje 232, 229, 406) | departamentos sem atendimento aberto | 262 | LOGISTICA |
   | vazio | sem departamento | 592 | Legado Analisar |

   A regra é: SDR → SDR; Atendimento → ATENDIMENTO; todos os Follow up → FOLLOW UP; **todo o resto → LOGISTICA**; sem departamento → **Legado Analisar**. A etapa "Legado Analisar" foi criada pelo dono em produção e existe no banco local.

2. **Responsável do atendimento** (`userId` → usuário): 342 → Ingrid; 874 → Aliah; 343 e 344 → Felipe (o Claudio atua pouco, só na gestão); vazio → sem responsável.
3. **Autor da mensagem** pela assinatura: Claudio, Felipe, Aliah e Ingrid ficam atribuídos aos seus usuários. Vitória e Neto são ex-colaboradores: não viram usuário. Mensagem sem assinatura não é atribuída a ninguém.
4. **Só texto.** Mídia não é importada.
5. **Grupos e contatos inválidos são ignorados** (os mesmos que ficaram fora da base de contatos).
6. **Atendimentos abertos no JetSales entram no quadro só no dia da virada.** Até lá, todo atendimento importado é legado, aberto ou fechado.
7. **Menu Legado** para auditoria; o que importa é o histórico quando o lead volta.
8. **A Bela não lê o legado.** Ela sabe que o contato retorna, sem o texto antigo, e o prompt ganha a regra para esse caso (ver "Prompt da Bela").

### Minhas, para o dono derrubar se não for isso

1. **Qual usuário é o "Claudio" das assinaturas.** Há dois usuários: `claudio@penseon.com.br` (Super Admin) e `mecenas@seutransfer.com.br` ("Claudio CEO da Seu Transfer"). As mensagens assinadas "Claudio/Cláudio - Seu Transfer" vão para `mecenas@seutransfer.com.br`. Os outros: `ingrid@`, `aliah@` e `felipe@seutransfer.com.br`.
2. **Quem vê o menu Legado:** permissão nova `ver_legado` ("Consultar o legado do JetSales"), dada de início a Gerente e Administrador (o Super Admin tem tudo). Atendente não vê o menu, mas vê o legado do contato no histórico do Chat, como todo mundo.
3. **Como a decisão 8 do dono se traduz na API.** O legado conta como conversa anterior para o contato ser "que retorna" (`contact_context.kind`, `previous_conversations`, `returning` na API e o selo de retorno nos cartões). A lista `previous` que a API do n8n entrega (resumo e mensagens da conversa anterior) **não** inclui legado: são conversas de venda antigas, com preços e combinados que a Bela não deve repetir.
4. **A assinatura sai do texto** quando reconhecida, porque o Chat já mostra o nome de quem enviou. O nome fica em `sender_name`: o nome do usuário, para os quatro; "Vitória" ou "Neto", sem usuário, para os ex-colaboradores. Mensagem da empresa sem assinatura fica com `sender_name` "Seu Transfer", sem usuário, com o texto como veio.
5. **Mídia vira uma linha de texto** com o tipo entre colchetes, seguida da legenda se houver: `[Imagem]`, `[Áudio]`, `[Documento]`, `[Figurinha]`, `[Vídeo]`, `[Localização]`, `[Contato]`, `[Ligação]`. Toda mensagem de legado é gravada como texto (`kind = text`), para a tela não procurar arquivo que não existe.
6. **Não entram:** reações (`reaction`), mensagens apagadas (`revoke`) e mensagens de texto com corpo vazio. São contadas no relatório.
7. **Conversa de legado é sempre arquivo:** tem data de fechamento mesmo que o atendimento esteja aberto no JetSales. A situação original (`open`, `pending`, `closed`) fica guardada para o menu Legado e para a virada.
8. **Rodar de novo atualiza e acrescenta, nunca duplica nem apaga.** Detalhes em "Lógica".
9. **O comando procura etapas e usuários e para se faltar algum**, sem criar nada: etapas pelo nome, sem diferenciar maiúsculas de minúsculas; usuários pelo e-mail.
10. **Todo o legado do contato aparece no histórico, qualquer que seja a data.** O histórico de hoje (`Conversation::previousOf`) só traz conversas abertas antes da atual. O JetSales segue em uso até a virada, então um contato com conversa aberta no Lara Atende pode ganhar atendimentos mais novos lá. Legado é arquivo: entra no histórico e nas contagens de retorno mesmo quando o atendimento começou depois da conversa atual. A ordem dos cartões continua por data de abertura, mais recente primeiro.
11. **Cada atendimento do JetSales conta como uma conversa anterior.** Um contato com 72 atendimentos aparece como "Voltou · 72" e chega à Bela com `previous_conversations: 72`. É a informação real (são parceiros e clientes frequentes) e evita um segundo jeito de contar.
12. **A simulação de um cliente real segue o atendimento real:** `Conversation::realPreviousOf` conta o legado do contato real para `returning` e `contact_context`, e deixa o legado fora de `previous`, igual à decisão 3. O Simulador existe para mostrar o que a Bela veria.

## Modelo de dados

Migration nova.

`conversations`:

| coluna | tipo | observação |
|---|---|---|
| `is_legacy` | boolean, não nulo, default `false`, índice | conversa importada do JetSales, fora da operação |
| `jetsales_ticket_id` | bigint, nulo, único | `id` do atendimento no JetSales |
| `jetsales_status` | string(20), nulo | `open`, `pending` ou `closed`, como estava no último backup importado |
| `jetsales_data` | jsonb, nulo | a linha original do atendimento (coluna → valor), menos `lastMessage` |

`messages`:

| coluna | tipo | observação |
|---|---|---|
| `jetsales_id` | uuid, nulo, único | `id` da mensagem no JetSales |

`Conversation` ganha um escopo global `NotLegacy`, no molde do `NotSimulated`: toda consulta ignora o legado, e quem precisa dele pede (`Conversation::withLegacy()` ou equivalente). Precisam do legado:

- o histórico do contato: `Conversation::previousOf()` e quem conta conversas anteriores (`contactConversations`, `previousConversationsCount`, `ContactContext`, `returning` na API, `realPreviousOf` na simulação). Para o legado não vale o corte por data de abertura (decisão minha 10);
- o menu Legado;
- `Message::conversation()`, que já ignora o `NotSimulated`;
- a importação.

A lista `previous` da API do n8n (`ConversationStateResource`) usa as conversas anteriores **sem** legado (decisão minha 3).

Como cada conversa de legado é gravada:

| campo | valor |
|---|---|
| `contact_id` | o contato do atendimento (ver "Lógica") |
| `stage_id` | etapa pelo mapa de departamentos |
| `assigned_user_id` | usuário pelo mapa de responsáveis, ou nulo |
| `opened_at` | `createdAt` do atendimento |
| `closed_at` | `closedAt`; se vazio, a data da última mensagem; se não houver mensagem, `updatedAt` |
| `last_message_at`, `last_message_preview` | da última mensagem importada |
| `unread_count` | 0 |
| `position` | 0, passado explicitamente |
| `summary`, `closing_reason_id`, `closed_by_user_id`, `handed_off_at`, `contact_context` | nulos |
| `closed_by_ai`, `is_simulation` | `false` |
| `is_legacy` | `true` |
| `created_at` | `createdAt` do atendimento |

Como cada mensagem é gravada:

| campo | valor |
|---|---|
| `conversation_id` | a conversa do `ticketId` |
| `type` | `inbound` se `fromMe = false`; `outbound` se `true` |
| `kind` | `text`, sempre |
| `user_id`, `sender_name` | pela assinatura (decisão minha 4); em `inbound`, `user_id` nulo e `sender_name` como as mensagens de entrada atuais gravam |
| `body` | o texto, sem a assinatura reconhecida; para mídia, o rótulo e a legenda |
| `wamid`, `media_path`, `media_mime` | nulos |
| `meta` | `{"jetsales": {"media_type": "...", "ack": N}}` |
| `created_at`, `updated_at` | `createdAt` da mensagem |

`mediaType` → rótulo: `chat`, `text`, `quick_reply`, `template`, `ephemeral`, `edited` e vazio são texto puro; `image` → `[Imagem]`; `ptt`, `audio` → `[Áudio]`; `application`, `file`, `document` → `[Documento]`; `sticker` → `[Figurinha]`; `video` → `[Vídeo]`; `location` → `[Localização]`; `vcard`, `multi_vcard` → `[Contato]`; `call` → `[Ligação]`; tipo desconhecido → `[Mídia]`.

Os mapas (departamento → etapa, `userId` → e-mail, nome da assinatura → e-mail) ficam num arquivo de configuração do projeto, não espalhados pelo código.

## Lógica

A regra fica numa Action (sugestão: `App\Actions\Legacy\ImportJetSalesLegacy`), chamada por um comando:

```
php artisan legacy:import-jetsales {pasta} {--dry-run}
```

`{pasta}` é o diretório do backup; o comando lê `tickets.csv` e `messages.csv` e falha com mensagem clara se faltar um arquivo ou uma coluna usada. `--dry-run` lê, decide e mostra o relatório sem gravar nada.

**Antes de gravar:** resolve as cinco etapas e os quatro usuários; se faltar algum, para e diz qual.

**Contato do atendimento:** pelo `contactId` do atendimento, comparado com `contacts.jetsales_id` e com os `id` das linhas guardadas em `contacts.jetsales_data` (um contato pode ter duas linhas do JetSales fundidas). Contatos na lixeira também recebem o legado. Atendimento cujo contato não existe no Lara Atende (grupo, telefone inválido) é pulado com o motivo, e as mensagens dele também.

**Atendimento já importado** (achado pelo `jetsales_ticket_id`): atualiza etapa, responsável, situação, datas e `jetsales_data` com o que veio no backup novo. Se a conversa não for mais legado (foi promovida na virada), a importação **não toca nela**: nem na conversa, nem nas mensagens. Conta como "já no quadro".

**Mensagens:** entra a que tem `jetsales_id` ainda não gravado. Mensagem já importada não é alterada nem apagada, mesmo que tenha sumido do backup novo.

**Sem avisos:** a importação não dispara evento em tempo real, som, notificação nem contador. Nenhuma tela mostra legado ao vivo.

**Volume:** ~8.300 conversas e ~275 mil mensagens. O arquivo de mensagens tem 62 MB e é lido em fluxo, sem carregar tudo na memória; a gravação é em lotes. Uma falha no meio não perde os lotes já gravados: rodar de novo continua de onde parou.

**Relatório** (igual no modo de teste e no real):

- atendimentos lidos, criados, atualizados, já no quadro, pulados por motivo (contato não encontrado);
- atendimentos por etapa, por responsável e por situação no JetSales;
- mensagens lidas, novas, já importadas, puladas por motivo (linha quebrada, reação, apagada, texto vazio, atendimento pulado);
- mensagens da empresa por autor (cada um dos quatro, Vitória, Neto, sem assinatura).

## Telas

### Histórico do contato no Chat

As conversas de legado aparecem na área "Histórico com este contato", na mesma ordem das conversas anteriores (por data de abertura), usando `x-chat.history-card` com `variant="legacy"` (tarja roxa e selo "Legado · JetSales", já prontos).

- Título: `abertura → fechamento`, no horário de São Paulo (`LocalTime`). Para atendimento que estava aberto no JetSales, `abertura → em aberto no JetSales`.
- Ao lado do título: a etapa e, se houver, o responsável. Sem a linha de resumo ("Sem resumo" não aparece em legado).
- Mensagens no estilo apagado e compacto das conversas anteriores, com o nome de quem enviou.
- **Nunca carrega uma conversa de legado inteira de uma vez.** Há atendimentos com milhares de mensagens: mostra as mais recentes e oferece carregar as anteriores. O mesmo limite vale quando a conversa anterior mais recente (a que hoje abre completa) for de legado.
- A contagem do título ("3 conversas anteriores") inclui o legado.

### Menu Legado

Um Resource do Filament só de leitura, "Legado", junto de Conversas na navegação, para quem tem `ver_legado`.

- **Lista:** Contato, Telefone, Etapa, Responsável, Situação no JetSales (Aberto, Pendente, Fechado), Aberta em, Fechada em, Mensagens (quantidade). Ordem padrão: última mensagem, mais recente primeiro.
- **Busca:** nome e telefone do contato.
- **Filtros:** período (pelo dia local, `LocalTime::dayStart`/`dayEnd`), etapa, responsável, situação no JetSales.
- **Ao abrir:** a conversa em leitura, com os dados do topo (contato, etapa, responsável, datas, situação) e as mensagens paginadas. Sem campo de resposta e sem ação que mude algo.
- No celular, as colunas secundárias somem como nas outras tabelas.

Nada mais muda no painel: quadro, abas do Chat, Resource de Conversas, contadores, sino e avisos não enxergam o legado.

## Prompt da Bela

Com a decisão 8, um cliente antigo do JetSales chega à Bela com `kind: returning` e `previous` vazio. O prompt atual (`docs/bela/prompt.md`, "Lead retornando") manda aproveitar o resumo anterior, que nesse caso não existe.

Regra nova no prompt: quando o lead retorna e `previous` vem vazio, a Bela reconhece a volta com simpatia, **sem citar nenhuma conversa, trajeto, data ou valor anterior**, e pergunta sobre a viagem de agora. A fala sobre o serviço premium segue a versão curta do lead retornando. Um exemplo novo no prompt e um caso no roteiro de teste manual cobrem a situação.

O `docs/bela/workflow.json` é sincronizado com o prompt e o nó é publicado no n8n por `bela:publish-workflow` (só o workflow `Lara-Atende-Bela`), como nas revisões anteriores do prompt.

## Passo a passo do dono

`docs/importacao-jetsales.md` ganha a seção das mensagens: copiar a pasta do backup para a VPS fora do repositório, rodar com `--dry-run`, conferir o relatório, rodar de verdade, apagar a pasta. Os comandos de produção são escritos e entregues; o Claude Code não os executa. Localmente, o Claude Code roda só o `--dry-run`; a importação real no banco local é rodada pelo dono.

Dados reais nunca entram no repositório: os testes montam CSVs com dados inventados.

## Testes (Feature, Pest, factories)

- **Leitura do CSV:** `;`, BOM, aspas com quebra de linha e `;` dentro do texto; linha com número errado de colunas é pulada e contada; arquivo ou coluna faltando falha com mensagem.
- **Atendimento → conversa:** cada linha da tabela de departamentos cai na etapa certa (inclusive número desconhecido → LOGISTICA e vazio → Legado Analisar); responsável pelo mapa; datas (`closedAt` vazio usa a última mensagem; sem mensagem usa `updatedAt`); `is_legacy`, `jetsales_ticket_id`, `jetsales_status`, `jetsales_data`.
- **Contato:** achado pelo `jetsales_id` e por um id dentro de `jetsales_data`; contato na lixeira recebe o legado; contato inexistente pula o atendimento e as mensagens dele.
- **Mensagem:** entrada e saída; assinatura nos dois formatos, com e sem acento, atribuída ao usuário e retirada do texto; Vitória e Neto sem usuário; sem assinatura fica "Seu Transfer"; negrito que não é assinatura fica no texto; assinatura em mensagem do cliente não é tratada; cada `mediaType` vira o rótulo certo, com legenda; reação, apagada e texto vazio não entram; `contactId` divergente não importa.
- **Segunda rodada:** não duplica conversa nem mensagem; atualiza etapa, responsável e situação; acrescenta mensagens novas; conversa que deixou de ser legado não é tocada.
- **`--dry-run`:** nada gravado, mesmo relatório.
- **Pré-condições:** etapa ou usuário faltando para o comando, sem gravar nada.
- **Invisibilidade:** legado não aparece no quadro, nas abas do Chat, em `PendingCounter`, no contador de fechadas pela Bela, no Resource de Conversas nem em `bela:close-silent`; a importação não emite evento de tempo real.
- **Histórico:** conversa de legado aparece no histórico do contato com a variante `legacy`, na ordem certa entre as conversas do Lara Atende; carrega em páginas; contato só com legado é "que retorna" no cartão e no `contact_context`.
- **API do n8n:** `returning` verdadeiro para contato só com legado; `previous` sem conversas de legado.
- **Legado mais novo que a conversa atual** aparece no histórico e conta para o retorno.
- **Simulação de cliente real:** conta o legado do contato real e não o entrega em `previous`.
- **Menu Legado:** lista, busca, filtros, abrir em leitura; sem `ver_legado` não acessa; Gerente e Administrador recebem a permissão no conteúdo inicial.

## Critérios de conclusão

- Os três portões verdes (suíte, PHPStan nível 7 sem ignores, Pint) e `npm run build` se alguma view mudou.
- `--dry-run` com o backup real de 2026-11-10 no banco local bate com a análise: 8.294 atendimentos lidos; os de grupo pulados; autores na ordem de grandeza da seção "O backup" (números em "Ajustes da implementação").
- Revisão fresca do código antes de declarar pronto.
- Comandos de produção e passo a passo entregues ao dono.
- Prompt da Bela com a regra do retorno sem conversa anterior, `workflow.json` sincronizado e nó publicado no n8n.

## Deixado para quem constrói

- Nomes exatos de classes, do arquivo de configuração e do escopo.
- Como ler o CSV em fluxo e o tamanho dos lotes; como calcular a última mensagem de cada conversa depois da carga.
- Como silenciar observers e tempo real durante a importação.
- Tamanho da página de mensagens no histórico e no menu Legado.
- Formato visual do relatório no terminal.
- Auditoria das consultas que não passam pelo model (`DB::table`, SQL cru), para nenhuma enxergar legado.

## Ajustes da implementação (2026-11-10)

1. **A importação também traz os contatos que faltam.** O ensaio mostrou o furo: os contatos foram importados uma vez (fase 8) e o JetSales segue em uso, então o backup traz contatos que o Lara Atende não conhece, e os atendimentos deles seriam pulados. O comando passou a ler também o `contacts.csv` da pasta (opcional) e a criar, pela Action da fase 8 e com as regras dela, só os contatos cujo id do JetSales é desconhecido; telefone que já existe é ligado ao contato existente; contato já importado não é tocado. O relatório mostra quantos foram criados, ligados e deixados de fora.
2. **A "linha quebrada" não existe para o PHP.** A mensagem que a análise contou como 5 linhas quebradas tem quebras de linha de um caractere só (`\r`), que o leitor do PHP mantém dentro do campo. Ela é importada inteira: o backup de 10/11/2026 dá 280.693 mensagens lidas e nenhuma linha quebrada. A regra de pular e contar linha com número errado de colunas continua valendo.

Resultado do modo de teste com o backup real, num banco sem os contatos do JetSales: 12.920 contatos a criar (17 grupos e 11 telefones inválidos de fora), 8.277 atendimentos a criar e 17 pulados (os de grupo), 275.524 mensagens novas e 5.169 puladas (4.549 de grupos, 333 reações, 283 vazias, 4 apagadas).

3. **As mensagens são gravadas em ordem de envio.** O JetSales exporta por id de mensagem (aleatório), as datas são guardadas sem os milissegundos e as telas desempatam pelo id; 20 mil mensagens dividem o mesmo segundo com outra do mesmo atendimento. O comando lê o arquivo em ordem de `createdAt`, e a ordem de gravação acompanha a de envio.
4. **Toda conversa do backup tem a última mensagem recalculada a cada rodada**, não só as que receberam mensagem nova: uma rodada que caísse no meio deixaria conversas sem a última mensagem (achado da revisão).
5. **A trava de exclusão de etapa enxerga o legado** (`Stage::hasConversations()`): etapa que só tem conversas de legado não pode ser excluída (achado da revisão).
