# Mensagens rápidas com imagem — Design

Data: 2026-11-23
Stack: a do projeto. Base: `dev` em 77a7801 (mensagens rápidas em produção desde 2026-11-17; Chat mais limpo mergeado).

> **Estado:** desenho aprovado pelo dono em 2026-11-23 (na conversa). Plano em `docs/superpowers/plans/2026-11-23-mensagens-rapidas-com-imagem.md`. Implementada na `feature/mensagens-rapidas-com-imagem`, mergeada na `dev` e na `main` e enviada em 2026-11-23; deploy e teste em produção com o dono (ver `docs/estado.md`).

## Objetivo

A mensagem rápida passa a poder levar **imagens** além do texto, para a imagem reforçar o que o texto explica (exemplo do dono: a foto do ponto de encontro na saída de um show). No cadastro, a pessoa anexa as imagens e **recorta** cada uma ali mesmo antes de salvar. No Chat, "Enviar" manda as imagens ao cliente pelo WhatsApp com o texto como legenda, e elas aparecem **abertas na conversa**, como as fotos que a equipe anexa hoje.

## Fora de escopo

- Vídeo, PDF, áudio ou qualquer outro arquivo na mensagem rápida; só JPG e PNG.
- Recortar ou editar a imagem no Chat, na hora de enviar (o recorte é só no cadastro).
- Texto e imagem em balões separados (abordagem B, descartada pelo dono).
- Variáveis no texto, mensagens pessoais, categorias (continuam fora, como na fase de 2026-11-17).
- Mensagem rápida com imagem fora da janela de 24 horas, no Simulador ou para a Bela (o raio já não aparece lá).
- Criar ou editar mensagem rápida de dentro do Chat.

## O que não pode acontecer

- A imagem sair por um caminho que não seja o dos anexos da equipe (sem fila, sem situação de entrega, sem aparecer aberta na conversa).
- Gravar só o texto, ou só parte das imagens, quando a pessoa clicou "Enviar" numa mensagem com imagens: ou tudo é gravado e entra na fila, ou nada é gravado e aparece o motivo. (Depois de gravadas, cada imagem tem a própria situação de entrega, como os anexos de hoje: se a Meta recusar uma, ela fica marcada com falha e "Tentar de novo", e as outras seguem. A entrega não muda nesta fase.)
- Arquivos órfãos acumulando no S3: imagem tirada do cadastro, ou de mensagem excluída, é apagada do disco.
- Imagem fora da pasta `lara-atende/` do bucket.
- Imagem grande no S3: o que fica guardado é sempre a versão reduzida, nunca o original.

## Abordagens

1. **Imagens guardadas na própria mensagem rápida, recorte pelo editor do Filament, envio pela `SendAgentMedia` (escolhida).** Uma coluna com a lista de caminhos no S3; o campo de upload do Filament já traz editor com recorte (`imageEditor()`), sem biblioteca nova; o envio reaproveita a Action dos anexos, com fila, compressão, situação de entrega e a imagem aberta no Chat.
2. **Tabela separada só para as imagens.** Descartada: dá ordem e metadados por imagem, mas são até 5 imagens de apoio sem nada próprio; mais migration, model e relação sem ganho.
3. **Editor de recorte próprio (Cropper.js à mão) no cadastro ou no Chat.** Descartada: o do Filament já recorta, gira e funciona no celular; recortar no Chat ficou fora de escopo.

Como texto e imagem chegam ao cliente, decidido pelo dono entre duas formas:

- **A) Texto como legenda da imagem (escolhida).** Um balão só, foto com a explicação embaixo. Custo: com imagem, o texto fica limitado a 1.024 caracteres (limite da Meta para legenda).
- B) Texto antes, imagens depois, em balões separados. Descartada.

## Decisões

### Do dono (2026-11-23)

1. Mensagem rápida pode conter imagens.
2. Enviada no Chat, a imagem aparece aberta na conversa.
3. A imagem pode ser recortada no cadastro, antes de salvar.
4. Uso típico: um texto com uma ou poucas imagens que o reforçam.
5. Abordagem A: o texto vai como legenda da primeira imagem.
6. **As imagens são reduzidas antes de ir para o S3, como já fazemos** (2026-11-23, na leitura da spec): o S3 não guarda imagem grande.

### Minhas, apresentadas ao dono e não contestadas

1. Até **5 imagens** por mensagem rápida.
2. Mensagem **só com imagem** (sem texto) vale.
3. "Editar" no Chat coloca o texto no campo **e as imagens nos anexos em espera**, para tirar ou acrescentar antes de enviar.
4. Construção pela abordagem 1.

### Minhas, a conferir na leitura desta spec

1. **O nome de quem atende não vai na legenda.** É a regra de 2026-11-13 (legenda de anexo não leva o nome em negrito); uma mensagem rápida só de texto continua levando, a com imagem não. Mudar isso mexeria em todos os anexos da equipe, então fica como está.
2. Só **JPG e PNG**, até **10 MB** cada no envio do arquivo ao cadastro (os limites dos anexos do Chat).
3. O recorte é **livre**, com atalhos de proporção 1:1, 4:3, 16:9 e 9:16, e também gira e espelha (o que o editor do Filament oferece).
4. A ordem das imagens no cadastro é a ordem de envio (o campo deixa arrastar para reordenar); a legenda vai na primeira.
5. Na lista do raio, cada mensagem com imagem mostra as miniaturas numa linha, acima do texto.
6. Mensagem rápida já cadastrada com mais de 1.024 caracteres continua válida enquanto não tiver imagem; o limite só é conferido ao salvar com imagem, sem migração de dados. Tirar todas as imagens de uma mensagem faz dela uma mensagem de texto de novo (limite de 4.000).
7. Excluir continua definitivo. Apaga também as imagens do S3: a mensagem já enviada tem cópia própria do arquivo (`whatsapp/<conversa>/…`), não depende do cadastro.

## Modelo de dados

Migration para frente em `quick_messages`:

| coluna | mudança | nota |
|---|---|---|
| `images` | nova, `json`, nula | lista ordenada de caminhos relativos no disco `s3` (`quick-messages/<uuid>.<ext>`); nula ou vazia = sem imagem |
| `body` | passa a aceitar nulo | mensagem só com imagem; texto vazio é gravado como nulo |

Model `QuickMessage`: `images` no `#[Fillable]`, cast `array`, `@property list<string>|null $images`, `@property string|null $body`; método `hasImages(): bool`. Factory com estado `withImages()` (arquivos falsos no `Storage::fake('s3')`).

As imagens ficam no disco `s3` (raiz `lara-atende/` já fixa em `config/filesystems.php`), privadas, na pasta `quick-messages/`.

**Arquivos órfãos:** um observer do model (ou os eventos `updated`/`deleted`) apaga do disco os caminhos que saíram de `images` numa edição e todos os caminhos quando a mensagem é excluída. Falha ao apagar não quebra a gravação; vai para o log.

## Cadastro

Em `QuickMessageForm`:

- Campo novo **Imagens** (`FileUpload::make('images')`), entre "Mensagem" e "Ativa": `multiple()`, `maxFiles(5)`, `image()`, `acceptedFileTypes(['image/jpeg', 'image/png'])`, `maxSize(10240)`, `disk('s3')`, `directory('quick-messages')`, `visibility('private')`, `reorderable()`, `imageEditor()` com as proporções acima (livre incluída). Texto de ajuda: "Até 5 imagens (JPG ou PNG). Clique no lápis da imagem para recortar. O texto vai como legenda da primeira imagem."
- **Mensagem** deixa de ser obrigatória quando há imagem: a regra passa a ser "escreva a mensagem ou anexe uma imagem". Com imagem, o limite é 1.024 caracteres e o erro diz isso ("Com imagem, o texto vai como legenda e pode ter no máximo 1.024 caracteres."); sem imagem, continua 4.000. O texto de ajuda do campo cita os dois limites. Texto só com espaços vira nulo.
- A tabela ganha uma coluna com a miniatura da primeira imagem (escondida no celular, como as colunas secundárias) e a coluna do começo da mensagem mostra "Só imagem" quando não há texto.

**Imagens já salvas no formulário de edição:** o campo de upload do Filament carrega as imagens salvas no navegador (prévia e editor de recorte) com um `fetch` do endereço; o endereço assinado do S3 esbarraria no CORS do bucket, que é compartilhado e não se mexe. Por isso o campo aponta as imagens salvas para a rota `quick-messages.image` abaixo (mesma origem), em vez do endereço assinado. A rota vem antes do formulário no plano e o teste do cadastro confere que a edição de uma mensagem com imagem abre com as imagens. Imagens novas vêm do armazenamento temporário do Livewire e não passam por isso.

**Redução antes de guardar:** cada imagem, já recortada, passa pelo `App\Support\ImageCompressor` (o mesmo das fotos do cliente e dos anexos da equipe) antes de ir ao S3: JPEG, lado maior até 1.024 px, até 300 KB, 72 dpi, rotação do EXIF aplicada e EXIF descartado (some a localização que o celular grava). A imagem acima de 40 megapixels é recusada antes, como na `SendAgentMedia` ("Foto muito grande… até 40 megapixels"); a que o GD não reconhece também ("Imagem não reconhecida"). O arquivo guardado é sempre `.jpg`, mesmo quando veio PNG. O original nunca chega ao S3: a redução é feita no salvar do campo (`saveUploadedFileUsing` ou equivalente), a partir do arquivo temporário do Livewire. Na hora de enviar, a `SendAgentMedia` passa a imagem pelo compressor de novo, como faz com toda foto; numa imagem já reduzida isso não muda nada de relevante.

O cadastro continua CRUD simples, sem Action.

## Endereço das imagens

Rota nova, autenticada, no estilo de `media.show`: `GET /quick-messages/{quickMessage}/images/{index}` (nome `quick-messages.image`, `index` numérico), autorizada pela `QuickMessagePolicy::view`. Índice inexistente ou arquivo ausente: 404.

Ao contrário de `media.show`, que redireciona para o S3, esta **entrega o arquivo pelo próprio Lara Atende** (`Storage::disk('s3')->response(...)`, com cache privado curto). Motivo: o "Editar" do Chat baixa a imagem no navegador para pô-la nos anexos, e um `fetch` para o endereço assinado do S3 esbarraria no CORS do bucket. São imagens de até 10 MB, poucas e pouco pedidas.

## No Chat

### A lista do raio

`ConversationThread::loadQuickMessages()` passa a devolver também `images`: a lista de endereços da rota acima (vazia sem imagem). `body` vem como texto vazio quando nulo, para a busca e o desenho não tratarem nulo. A busca continua olhando título e texto.

Cada item com imagem mostra as miniaturas numa linha (quadradas, pequenas, `loading="lazy"`), acima das duas linhas do texto; item só com imagem mostra só as miniaturas. Desenhado pelo Alpine, como hoje; a regra das aspas duplas dentro do `x-data` continua valendo.

### Enviar (na hora)

`ConversationThread::sendQuickMessage(int $id)`:

- **Sem imagem:** igual a hoje (`SendAgentMessage`).
- **Com imagem:** lê os arquivos do disco e chama a `SendAgentMedia` com eles e o texto como legenda (nulo se não houver texto). Mesmo `perform()`, mesmas guardas (modo nota, campo só de nota, mensagem inativa ou excluída), mesma fila e corrente de entrega; a legenda vai na primeira imagem, as outras seguem em ordem. Uma imagem do cadastro que não existe mais no S3 recusa o envio inteiro com "Uma imagem desta mensagem rápida não foi encontrada. Confira o cadastro." e nada é gravado.
- Os anexos já em espera no campo e o texto digitado continuam intactos.

A `SendAgentMedia` hoje recebe `UploadedFile`. Ela ganha uma forma de receber arquivos lidos do disco (conteúdo e nome) **sem mudar nada do que confere**: tipo pelo conteúdo, tamanho, 40 megapixels, compressão, limite de legenda, janela, número, um só `DeliverWhatsappMessage` em corrente depois do commit, e nenhum arquivo deixado para trás numa falha. Como fazer (método novo, objeto pequeno de arquivo, ou converter para `UploadedFile`) fica para quem implementa. Ela continua sendo o único caminho de anexo da equipe.

As mensagens gravadas são de imagem comuns (`MessageKind::Image`, arquivo em `whatsapp/<conversa>/…`), então aparecem abertas na conversa pelo `media-body.blade.php` como qualquer foto da equipe, sem mudança de tela.

### Editar

Só no navegador:

1. O texto vai para o campo pela regra de hoje (campo vazio recebe o texto; com texto, quebra de linha e o texto ao final).
2. Cada imagem é baixada da rota (`fetch`, mesma origem; a mesma rota que o formulário do cadastro usa para as imagens salvas), vira um `File` e entra nos anexos em espera pelo mesmo `addFiles` do clipe e do colar: mesmas regras (até 10 arquivos no total, recusa com o motivo), mesma redução no navegador e mesmo envio ao Livewire. Uma imagem que não baixa aparece no aviso de recusa do campo ("<título>: uma imagem não foi carregada."), e o resto segue.
3. Daí em diante é um envio com anexos como outro qualquer: o texto do campo vai como legenda e vale o limite de 1.024 que o campo já confere.

O raio já fica escondido no modo nota e durante a gravação; "Editar" com imagens não muda isso.

## Testes

- **Cadastro:** cria com imagens (`Storage::fake('s3')`, arquivo falso) e grava os caminhos em `quick-messages/`; mais de 5 recusado; tipo que não é JPG/PNG recusado; sem texto e sem imagem recusado; só imagem aceito com `body` nulo; com imagem e texto de 1.025 caracteres recusado; sem imagem, 4.000 aceito.
- **Edição:** abrir uma mensagem com imagens mostra as imagens salvas pelo endereço da rota (não pelo endereço assinado do S3).
- **Redução:** uma imagem PNG grande (por exemplo 3.000 × 2.000) é guardada como JPEG com lado maior até 1.024 px e até 300 KB, em `quick-messages/<uuid>.jpg`; acima de 40 megapixels é recusada e nada vai ao disco.
- **Órfãos:** tirar uma imagem na edição apaga o arquivo dela e mantém os outros; excluir a mensagem apaga todos.
- **Rota:** quem está logado recebe o arquivo; visitante é mandado ao login; índice inexistente e arquivo ausente dão 404.
- **`loadQuickMessages`:** traz `images` com os endereços na ordem do cadastro; sem imagem, lista vazia; `body` nulo vem como texto vazio.
- **`sendQuickMessage` com imagem:** grava uma mensagem de imagem por arquivo, na ordem, com a legenda (e `body`) só na primeira; despacha um `DeliverWhatsappMessage` com a corrente (`fakeWhatsapp()`); só imagem sai sem legenda; arquivo ausente no S3 não grava nada e avisa; fora da janela a recusa vira notificação e nada é gravado; modo nota não envia; texto e anexos do campo intactos.
- **`SendAgentMedia`:** a forma nova de receber arquivos passa pelas mesmas recusas da forma antiga (tipo, tamanho, legenda acima de 1.024) e não deixa arquivo no disco numa falha. A suíte atual continua verde sem mudança.
- **Tela:** a lista do raio desenha as miniaturas; o `QuickMessagesViewTest` continua conferindo as aspas duplas do `x-data`.

Conferido à mão no navegador (computador e largura de celular): recortar no cadastro, miniaturas na lista, "Editar" pondo as imagens nos anexos. "Enviar" só numa conversa de teste sem `WHATSAPP_TOKEN` (nada sai do local), nunca clicando em ação de conversa de verdade.

## Critérios de conclusão

1. Em Cadastros → Mensagens rápidas, a equipe anexa até 5 imagens, recorta cada uma e salva; o S3 guarda só a versão reduzida; pode haver mensagem só com imagem.
2. No Chat, "Enviar" manda as imagens com o texto como legenda da primeira, e elas aparecem abertas na conversa com a situação de entrega.
3. "Editar" põe o texto no campo e as imagens nos anexos em espera.
4. Imagens tiradas do cadastro ou de mensagem excluída somem do S3.
5. Funciona no computador e no celular (um markup só, corte em `lg`).
6. Os três portões verdes; revisão fresca feita; `npm run build` rodado.

## Deploy (para o dono)

`git pull`, `php artisan migrate --force` (coluna `images` e `body` nulo em `quick_messages`), `npm run build` (sem dependência nova do npm). Sem variável nova no `.env`. Limites de upload da VPS para o cadastro de imagens (os mesmos de `docs/envio-whatsapp.md`, "Antes do deploy"): Nginx `client_max_body_size 12m`; PHP `upload_max_filesize = 12M` e `post_max_size = 13M`, no `php.ini` do FPM e no da linha de comando; depois, recarregar o Nginx e o PHP-FPM. O cadastro já reduz a foto no navegador (lado maior até 2048 px) antes de enviar, e o servidor reduz de novo para 1024 px.

## Deixado para quem implementa

Como a `SendAgentMedia` recebe os arquivos lidos do disco; o tamanho exato das miniaturas na lista e na tabela; o cabeçalho de cache da rota; nomes internos de testes e do observer.
