# Mensagens rápidas com imagem — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** a mensagem rápida passa a levar até 5 imagens recortadas e reduzidas no cadastro; no Chat, "Enviar" manda as imagens com o texto como legenda da primeira (abertas na conversa) e "Editar" põe texto e imagens no campo.

**Architecture:** coluna `images` (json, caminhos no disco `s3` em `quick-messages/`) em `quick_messages`; o `FileUpload` do Filament com `imageEditor()` grava cada imagem já passada pelo `ImageCompressor`; uma rota autenticada entrega as imagens pela mesma origem (prévia do formulário e "Editar" do Chat); o envio passa pela `SendAgentMedia`, que ganha uma entrada para arquivos lidos do disco sem mudar o que confere.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Alpine, Pest, PostgreSQL (Sail), S3.

**Spec:** `docs/superpowers/specs/2026-11-23-mensagens-rapidas-com-imagem-design.md`

## Global Constraints

- Branch `feature/mensagens-rapidas-com-imagem` (já criada a partir da `dev`). Nunca commitar na `main`; nunca `merge`/`push` sem o dono autorizar no turno.
- Nunca rodar `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed` ou escrita em massa. Permitido: `vendor/bin/sail artisan migrate` (para frente) e a suíte.
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignores), `vendor/bin/pint --dirty --format agent`. Mudou Blade/Tailwind: `npm run build`.
- Código em inglês; rótulos e mensagens em português, exatamente como no plano.
- Disco sempre `Message::MEDIA_DISK` (`s3`) com caminho relativo; pasta `quick-messages/`; nunca prefixo `lara-atende/` escrito à mão.
- Limites: até **5** imagens; JPG/PNG; **10 MB** por arquivo enviado (`maxSize(10240)`); recusa acima de **40 megapixels** (`SendAgentMedia::MAX_IMAGE_PIXELS`); texto até **1.024** com imagem (`SendAgentMedia::MAX_CAPTION`) e **4.000** sem (`QuickMessageForm::BODY_MAX`).
- Guardado no S3 é sempre a saída de `App\Support\ImageCompressor::compress()` (JPEG, lado ≤ 1.024, ≤ 300 KB), extensão `.jpg`.
- Dentro de qualquer `x-data` (atributo entre aspas duplas) nunca usar aspas duplas, nem em comentário.
- Dados de exemplo inventados; commits em inglês com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. Editar uma mensagem com imagens **sem mexer nelas** (só o título) mantém os caminhos e não apaga nem recomprime arquivo nenhum. → teste na Task 4.
2. **Reordenar** as imagens na edição muda a ordem gravada e não apaga nenhum arquivo (o observer compara conjuntos, não posições). → teste na Task 1.
3. PNG com transparência vira JPEG com fundo branco, não preto (o compressor já faz; o teste prova que o cadastro passa por ele). → teste na Task 4.
4. "Editar" no Chat com o campo já tendo 8 anexos e uma mensagem de 5 imagens: entram 2 e o aviso de recusa do campo diz o limite; nada quebra. → coberto pelo `addFiles` existente; conferência à mão na Task 5 (sem teste de navegador no projeto).
5. Mensagem rápida desativada ou excluída **entre abrir a lista e clicar "Enviar"** com imagens: aviso "Esta mensagem rápida não está mais disponível" e nada gravado; a rota da imagem de mensagem excluída dá 404. → testes nas Tasks 2 e 5.

---

### Task 1: Dados — coluna `images`, `body` nulo, model, factory e limpeza de órfãos

**Files:**
- Create: `database/migrations/2026_11_23_000001_add_images_to_quick_messages_table.php`
- Create: `app/Observers/QuickMessageObserver.php`
- Modify: `app/Models/QuickMessage.php`
- Modify: `database/factories/QuickMessageFactory.php`
- Test: `tests/Feature/Models/QuickMessageTest.php`

**Interfaces:**
- Produces: `QuickMessage::$images` (`list<string>|null`, cast `array`), `QuickMessage::$body` (`string|null`), `QuickMessage::hasImages(): bool`, `QuickMessage::IMAGE_DIRECTORY = 'quick-messages'`, `QuickMessage::MAX_IMAGES = 5`; factory state `withImages(int $count = 1)` que grava JPEGs falsos (`UploadedFile::fake()->image(...)`) no `s3` falso em `quick-messages/<uuid>.jpg` e preenche `images`.

- [ ] **Step 1: Testes que falham** em `QuickMessageTest.php`:
  - `it('stores images as an ordered list and knows when it has them')`: `withImages(2)` → `images` com 2 caminhos começando por `quick-messages/` e terminando em `.jpg`, `hasImages()` verdadeiro; factory sem estado → `images` nulo, `hasImages()` falso; `images = []` → falso.
  - `it('accepts a null body')`: cria com `body => null`, relê, `body` nulo.
  - `it('deletes from the disk the images taken out on update')`: `withImages(3)`, `update(['images' => [$a, $c]])` → `Storage::disk('s3')->assertMissing($b)`, `assertExists($a)`, `assertExists($c)`.
  - `it('keeps every file when the images are only reordered')`: `update(['images' => [$c, $a, $b]])` → os três existem e `images` relido é `[$c, $a, $b]`.
  - `it('deletes every image when the quick message is deleted')`.
  - `it('keeps saving when the disk fails to delete')`: disco mockado que lança no `delete` → `update`/`delete` não lançam e `Log` recebe um aviso.
  - Todos com `Storage::fake('s3')` no `beforeEach`.
- [ ] **Step 2:** `vendor/bin/sail test --compact tests/Feature/Models/QuickMessageTest.php` → FAIL (coluna `images` não existe).
- [ ] **Step 3: Migration** `json('images')->nullable()->after('body')` e `text('body')->nullable()->change()`; `down()` volta ao esquema anterior. Rodar `vendor/bin/sail artisan migrate`.
- [ ] **Step 4: Model e factory:** `images` no `#[Fillable]`, cast `'images' => 'array'`, PHPDoc das duas colunas, constantes e `hasImages()`. Observer `QuickMessageObserver` com `updated` (apaga `array_diff(original, novos)`) e `deleted` (apaga todos), cada `delete` em `try/catch` com `Log::warning`; registrado por `#[ObservedBy]` no model.
- [ ] **Step 5:** o teste da Step 2 → PASS; suíte inteira verde (`QuickMessagesTest` compara o formato da lista e continua passando até a Task 5).
- [ ] **Step 6:** portões e commit `feat: quick messages store an ordered list of images`.

### Task 2: Rota das imagens pela mesma origem

**Files:**
- Create: `app/Http/Controllers/QuickMessageImageController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Http/QuickMessageImageTest.php`

**Interfaces:**
- Consumes: `QuickMessage::$images` (Task 1).
- Produces: rota `GET /quick-messages/{quickMessage}/images/{index}`, nome `quick-messages.image`, `whereNumber` nos dois parâmetros, middleware `auth`; `route('quick-messages.image', [$quick, $index])` é o endereço usado nas Tasks 4 e 5.

- [ ] **Step 1: Testes que falham:**
  - `it('serves the image from the app for a logged person')`: `loginAsAttendant()`, `withImages(2)`, `get(route(..., [$q, 1]))` → `assertOk()`, `Content-Type` `image/jpeg`, conteúdo igual ao arquivo de `images[1]`, sem redirecionar.
  - `it('sends a visitor to the login')` → `assertRedirect()` para o login.
  - `it('answers 404 for an index that does not exist')` (índice 5 com 2 imagens; e mensagem sem imagens, índice 0).
  - `it('answers 404 when the file is missing from the disk')` (apaga o arquivo do fake antes).
  - `it('answers 404 for a deleted quick message')`.
- [ ] **Step 2:** rodar o arquivo → FAIL (rota não existe).
- [ ] **Step 3: Controller invocável** `__invoke(QuickMessage $quickMessage, int $index): StreamedResponse`: `Gate::authorize('view', $quickMessage)`, `abort_unless` para índice e arquivo, `Storage::disk(Message::MEDIA_DISK)->response($path, headers: ['Cache-Control' => 'private, max-age=300'])`.
- [ ] **Step 4:** rodar → PASS.
- [ ] **Step 5:** portões e commit `feat: serve quick message images from the app`.

### Task 3: `SendAgentMedia` recebe arquivos lidos do disco

**Files:**
- Modify: `app/Actions/Atendimento/SendAgentMedia.php`
- Test: `tests/Feature/Actions/SendAgentMediaTest.php`

**Interfaces:**
- Produces: `SendAgentMedia::handleStored(Conversation $conversation, User $user, array $files, ?string $caption = null): Collection<int, Message>`, com `$files` do tipo `list<array{name: string, binary: string}>`. Mesmo retorno e mesmos efeitos de `handle()`.

- [ ] **Step 1: Testes que falham** (helper local `storedJpeg(string $name = 'ponto.jpg'): array` com o conteúdo de `UploadedFile::fake()->image($name, 1200, 800)`):
  - `it('sends files read from the disk like uploaded ones')`: 2 imagens, legenda `'Ponto de encontro na saída'` → 2 mensagens `MessageKind::Image`, legenda e `body` só na primeira (a segunda com `body` `[Imagem]`), arquivos em `whatsapp/<id>/`, um único `DeliverWhatsappMessage` com o id da segunda na corrente.
  - `it('applies the same refusals to stored files')` com dataset: texto puro com nome `.jpg` ("Tipo de arquivo não aceito: x.jpg. Envie JPG, PNG ou PDF"), legenda de 1.025 caracteres, 11 arquivos ("Envie de 1 a 10 arquivos por vez"), lista vazia, e imagem acima de 40 megapixels com o mesmo cabeçalho PNG falso do teste `refuses a picture above 40 megapixels before decoding it` ("Foto muito grande: panorama.png. Envie uma foto de até 40 megapixels"). Cada caso lança `ConversationActionNotAllowed` com a mesma mensagem que `handle` daria.
  - `it('detects the type from the content of a stored file')`: conteúdo PDF com nome `ponto.jpg` → vira `MessageKind::Document`, como em `handle`.
  - `it('leaves no file behind when a stored send fails')`: janela fechada → lança e `Storage::disk('s3')->allFiles('whatsapp')` vazio.
- [ ] **Step 2:** rodar → FAIL (método não existe).
- [ ] **Step 3: Implementar** levando `prepare()` a trabalhar sobre uma lista interna `{name, binary, size, mime}` (mime por `finfo::buffer` no conteúdo); `handle()` converte os `UploadedFile` nessa lista (lendo como hoje) e as duas entradas seguem pelo mesmo caminho. Nenhuma mensagem de erro muda.
- [ ] **Step 4:** `SendAgentMediaTest.php` inteiro e `tests/Feature/Livewire/Chat/AttachmentsTest.php` → PASS sem mudar teste antigo.
- [ ] **Step 5:** portões e commit `feat: team media can be sent from stored files`.

### Task 4: Cadastro — campo Imagens com recorte, redução ao salvar e regras do texto

**Files:**
- Create: `app/Support/QuickMessageImages.php`
- Modify: `app/Filament/Resources/QuickMessages/Schemas/QuickMessageForm.php`
- Modify: `app/Filament/Resources/QuickMessages/Tables/QuickMessagesTable.php`
- Test: `tests/Feature/Filament/QuickMessageResourceTest.php`, `tests/Feature/Support/QuickMessageImagesTest.php`

**Interfaces:**
- Consumes: `QuickMessage::IMAGE_DIRECTORY`, `MAX_IMAGES` (Task 1); rota `quick-messages.image` (Task 2).
- Produces: `QuickMessageImages::store(string $binary): string` (confere 40 megapixels, comprime, grava `quick-messages/<uuid>.jpg` no `s3`, devolve o caminho; lança `ConversationActionNotAllowed` com "Foto muito grande. Envie uma foto de até 40 megapixels" ou "Imagem não reconhecida"); `QuickMessageImages::tooLarge(string $binary): bool`.

- [ ] **Step 1: Testes que falham — `QuickMessageImagesTest`:**
  - `it('stores a reduced JPEG')`: PNG 3000×2000 (`UploadedFile::fake()->image('a.png', 3000, 2000)`) → caminho `quick-messages/*.jpg`, arquivo no fake com mime `image/jpeg`, `getimagesizefromstring` com lado maior ≤ 1024, tamanho ≤ 300 KB.
  - `it('turns a transparent PNG white, not black')`: PNG 10×10 todo transparente (feito com GD) → o pixel (5,5) do JPEG guardado é branco (canais ≥ 250).
  - `it('refuses above 40 megapixels and writes nothing')` e `it('refuses what is not an image')` → lança e `allFiles('quick-messages')` vazio.
- [ ] **Step 2: Testes que falham — `QuickMessageResourceTest`** (`Storage::fake('s3')`):
  - `it('creates with images, stored reduced in quick-messages')`: `fillForm(['title' => 'Ponto de encontro', 'body' => 'Saída pelo portão B', 'images' => [UploadedFile::fake()->image('p.png', 3000, 2000)]])` → sem erro; `images` com 1 caminho `.jpg` em `quick-messages/`; arquivo existe e lado maior ≤ 1024.
  - `it('accepts an image without text')` → `body` nulo.
  - `it('refuses no text and no image')` → erro em `body` com "Escreva a mensagem ou anexe uma imagem.".
  - `it('limits the text to 1024 with an image')`: 1.025 caracteres + imagem → erro em `body` com "Com imagem, o texto vai como legenda e pode ter no máximo 1.024 caracteres."; 1.024 passa.
  - `it('keeps 4000 without an image')`: 4.000 passa (o teste atual de 4.001 continua).
  - `it('refuses more than 5 images')` e `it('refuses a file that is not JPG or PNG')` (PDF falso) → erro em `images`.
  - `it('refuses a picture above 40 megapixels with a field error')` → erro em `images` e nada em `quick-messages/`.
  - `it('opens the edit form with the saved images pointing to the app route')`: `withImages(2)`, `Livewire::test(EditQuickMessage::class, ['record' => $q->getRouteKey()])` → o estado de upload do campo traz as URLs `route('quick-messages.image', [$q, 0])` e `[$q, 1]` (ler pelo componente do formulário, `getUploadedFiles()`).
  - `it('keeps the images untouched when only the title changes')`: edita o título e salva → `images` igual, arquivos iguais (mesmo conteúdo), nenhum arquivo novo em `quick-messages/`.
  - `it('shows Só imagem in the table for an image-only message')`.
- [ ] **Step 3:** rodar os dois arquivos → FAIL.
- [ ] **Step 4: Implementar `QuickMessageImages`** usando `ImageCompressor` e `SendAgentMedia::MAX_IMAGE_PIXELS`.
- [ ] **Step 5: Formulário:** `FileUpload::make('images')->label('Imagens')` entre "Mensagem" e "Ativa", com `multiple()`, `maxFiles(QuickMessage::MAX_IMAGES)`, `image()`, `acceptedFileTypes(['image/jpeg', 'image/png'])`, `maxSize(10240)`, `disk(Message::MEDIA_DISK)`, `directory(QuickMessage::IMAGE_DIRECTORY)`, `visibility('private')`, `reorderable()`, `imageEditor()`, `imageEditorAspectRatioOptions([null, '1:1', '4:3', '16:9', '9:16'])`, `helperText('Até 5 imagens (JPG ou PNG). Clique no lápis da imagem para recortar. O texto vai como legenda da primeira imagem.')`, `saveUploadedFileUsing` chamando `QuickMessageImages::store` com o conteúdo do arquivo temporário, `getUploadedFileUsing` devolvendo `['name' => basename, 'size' => …, 'type' => 'image/jpeg', 'url' => route('quick-messages.image', [$record, índice do caminho em $record->images])]` (nulo sem `$record` ou caminho fora da lista), e uma regra por arquivo que usa `QuickMessageImages::tooLarge` para dar o erro de 40 megapixels antes de salvar. Campo `body`: tira o `required`, `dehydrateStateUsing` devolve `null` para texto vazio, e a regra de closure lê `$get('images')` para as duas mensagens acima; `maxLength(BODY_MAX)` fica; `helperText('O texto vai ao cliente como está aqui, com as quebras de linha. Até 4.000 caracteres; com imagem, até 1.024, como legenda.')`.
- [ ] **Step 6: Tabela:** coluna de miniatura da primeira imagem (`ImageColumn` com `getStateUsing` para a rota do índice 0, ou equivalente que use a rota, nunca o endereço assinado), escondida abaixo de `lg` como as secundárias; a coluna do começo da mensagem mostra "Só imagem" quando `body` é nulo.
- [ ] **Step 7:** rodar os dois arquivos e `QuickMessagePolicyTest` → PASS.
- [ ] **Step 8:** `npm run build`, portões e commit `feat: quick message images with crop, reduced before storing`.

### Task 5: Chat — miniaturas na lista, Enviar com imagens, Editar pondo as imagens no campo

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php` (`loadQuickMessages`, `sendQuickMessage`)
- Modify: `resources/views/components/chat/composer.blade.php` (Alpine `insertQuick`, lista do raio)
- Modify: `CLAUDE.md` (parágrafo "Mensagens rápidas"), `docs/estado.md`
- Test: `tests/Feature/Livewire/Chat/QuickMessagesTest.php`, `tests/Feature/Livewire/Chat/QuickMessagesViewTest.php`

**Interfaces:**
- Consumes: `hasImages()`, `images` (Task 1); `route('quick-messages.image', …)` (Task 2); `SendAgentMedia::handleStored` (Task 3).
- Produces: `loadQuickMessages()` passa a devolver `list<array{id: int, title: string, body: string, images: list<string>}>`.

- [ ] **Step 1: Testes que falham — `QuickMessagesTest`** (`Storage::fake('s3')` no `beforeEach`):
  - Atualizar o teste existente do formato: `$list[2]` passa a ser `['id' => …, 'title' => 'Boas-vindas', 'body' => 'Olá! Como podemos ajudar?', 'images' => []]`.
  - `it('lists the image addresses in order and an empty body for image-only')`: `withImages(2)` e `body` nulo → `images` igual a `[route(..., [$q, 0]), route(..., [$q, 1])]`, `body` `''`.
  - `it('sends a quick message with images as image messages with the caption on the first')`: `withImages(2)`, `body` `'Saída pelo portão B'` → 2 mensagens `MessageKind::Image`, `meta.caption` e `body` só na primeira, um `DeliverWhatsappMessage`, `assertDispatched('conversation-updated')`.
  - `it('sends an image-only quick message without caption')`.
  - `it('sends nothing when an image is missing from the disk')`: apaga um arquivo do fake → nenhuma mensagem e notificação "Uma imagem desta mensagem rápida não foi encontrada. Confira o cadastro.".
  - `it('sends nothing for a quick message with images deactivated after the list opened')` → "Esta mensagem rápida não está mais disponível".
  - `it('refuses images outside the window like attachments')`: conversa com janela fechada → nada gravado, notificação da recusa.
  - `it('keeps the typed text when sending a quick message with images')` (`set('body', 'rascunho')` → continua `rascunho`).
- [ ] **Step 2: Testes que falham — `QuickMessagesViewTest`:** o HTML do campo traz o marcador das miniaturas da lista (`data-quick-thumbs`) e a chamada do Alpine que baixa as imagens no "Editar" (`fetch(` dentro de `insertQuick` ou do método que ele chama); o teste das aspas duplas continua.
- [ ] **Step 3:** rodar os dois arquivos → FAIL.
- [ ] **Step 4: `loadQuickMessages`** no novo formato. **`sendQuickMessage`**: depois das guardas atuais, se `hasImages()`, lê cada caminho do disco (arquivo ausente → notificação acima e `return`, nada gravado), monta `['name' => basename, 'binary' => …]` e chama `handleStored` pelo mesmo `perform()` com `$quick->body` como legenda; sem imagens, segue `SendAgentMessage` com `$quick->body`.
- [ ] **Step 5: Alpine:** `insertQuick(item)` só mexe no texto quando `item.body` não é vazio; para cada endereço de `item.images`, `fetch` (mesma origem, `credentials: 'same-origin'`), `blob` → `new File([blob], 'imagem-' + (i + 1) + '.jpg', { type: 'image/jpeg' })`, e entrega todos de uma vez a `addFiles`; falha de download junta à `rejection` o texto `item.title + ': uma imagem não foi carregada.'`. Na lista, cada item com imagens ganha a linha `data-quick-thumbs` com as miniaturas (`<img>` quadradas, `size-10`, `loading='lazy'`, `object-cover`, `rounded-md`) acima das duas linhas do texto; o texto só aparece quando `item.body` não é vazio. Sem aspas duplas dentro do `x-data`.
- [ ] **Step 6:** rodar os dois arquivos e toda a pasta `tests/Feature/Livewire/Chat` → PASS.
- [ ] **Step 7: Docs:** no `CLAUDE.md`, o parágrafo "Mensagens rápidas" passa a dizer: até 5 imagens (`images`, `quick-messages/` no `s3`, reduzidas pelo `ImageCompressor` ao salvar, recorte pelo editor do Filament, entregues pela rota `quick-messages.image`), texto até 1.024 com imagem, "Enviar" com imagem por `SendAgentMedia::handleStored` com legenda na primeira, "Editar" põe as imagens nos anexos em espera; o resto do parágrafo (inclusive "Sem variáveis no texto") continua. Em `docs/estado.md`, a fase "Mensagens rápidas com imagem" com branch, estado e o deploy do dono (`migrate --force`, `npm ci && npm run build`, limite de upload do Nginx ≥ 10 MB).
- [ ] **Step 8: Conferência à mão** (computador e largura de celular, conta local, conversa de teste sem `WHATSAPP_TOKEN`; nunca clicar em ação de conversa de verdade): cadastrar com recorte, ver miniaturas na lista do raio, "Editar" pondo as imagens nos anexos, e o caso do Review Focus 4 (8 anexos + 5 imagens).
- [ ] **Step 9:** `npm run build`, portões e commit `feat: quick messages with images in the Chat`.

### Task 6: Revisão fresca e parada

- [ ] **Step 1:** revisão do branch inteiro por um subagente sem o contexto da implementação (repassando as regras absolutas do `CLAUDE.md`); corrigir o que for real, com testes, portões e commit.
- [ ] **Step 2:** parar no último commit local e relatar ao dono; perguntar sobre merge e push.
