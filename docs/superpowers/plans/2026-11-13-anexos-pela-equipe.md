# Anexos pela equipe Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** a equipe envia pelo Chat mensagem de voz gravada na hora, imagens (reduzidas) e PDF, com legenda, pela Cloud API da Meta, com as marcas de entrega de sempre.

**Architecture:** uma Action nova `SendAgentMedia` valida, reduz as imagens, grava no S3 e cria as mensagens `Outbound` com `kind` de mídia, numa transação; depois do commit despacha `DeliverWhatsappMessage` para a primeira, e cada job despacha a próxima ao terminar (ordem garantida, falha de uma não trava as outras). O job sobe o arquivo para a Meta (`uploadMedia`) e envia (`sendMedia`). No Chat, o `ConversationThread` recebe os arquivos por `WithFileUploads`; o campo de mensagem ganha clipe, prévia, arrastar/colar e o microfone, que grava OGG/Opus no navegador com `opus-recorder`.

**Tech Stack:** Laravel 13, Livewire 4 (`WithFileUploads`), Filament 5, Alpine, Pest, GD (`ImageCompressor`), `opus-recorder` (npm, versão exata).

**Spec:** `docs/superpowers/specs/2026-11-13-anexos-pela-equipe-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md` (banco, git, servidores, n8n) valem para quem executa e devem ser repassadas a subagentes. Commits só na `feature/anexos-pela-equipe`; nunca merge nem push.
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignore), `vendor/bin/pint --dirty --format agent`. Mudou Blade/Tailwind em `resources/views/livewire/` ou `components/`: `npm run build`.
- Código em inglês; rótulos e mensagens em português. Commits `feat:`/`fix:`/`docs:` com `Co-Authored-By` do modelo.
- Tipos aceitos: `image/jpeg`, `image/png`, `application/pdf` e, só pelo microfone, `audio/ogg` (Opus). Até **10 arquivos** por envio. Imagem original ≤ **10 MB**, PDF ≤ **10 MB**, áudio ≤ **16 MB** e gravação ≤ **15 minutos**.
- Imagem gravada sempre pelo `App\Support\ImageCompressor` (JPEG, lado maior ≤ 1024px); o original não é guardado.
- Arquivo no disco `Message::MEDIA_DISK` (`s3`), caminho relativo `whatsapp/{conversation_id}/{uuid}.{ext}` (`MediaMime::extension`).
- `body`: a legenda; sem legenda, `[Imagem]`, `[Documento] {nome}` ou `[Áudio]`. Legenda também em `meta.caption`; nome do PDF em `meta.filename`. Legenda só no primeiro arquivo, até **1024 caracteres** (limite de legenda da Meta).
- O id do upload da Meta fica em `meta.upload_id`, nunca em `meta.media_id` (exposto ao n8n).
- Pré-condições iguais às de `SendAgentMessage`: `isWritable()`; com entrega, `ensureSendingNumber` e `ensureWindowOpen`. Simulação ou sem token: grava sem `delivery_status` e não despacha.
- Áudio da Meta: `{"type":"audio","audio":{"id":…,"voice":true}}`.

## Review Focus

1. **Foto do iPhone em HEIC ou arquivo com extensão errada** → recusa com "Imagem não reconhecida", nada gravado (teste na Tarefa 2).
2. **Legenda acima de 1024 caracteres com anexo** → recusa antes de gravar, com o limite na mensagem (testes nas Tarefas 2 e 5).
3. **A janela de 24 horas fecha entre escolher e enviar** → recusa com a mensagem da janela, nada gravado, prévia mantida (teste na Tarefa 5).
4. **Trocar de conversa com anexos na prévia** → a prévia é limpa; nada vai para a conversa nova (teste na Tarefa 5).
5. **Arquivo sumiu do S3 antes de o job rodar** → mensagem marcada como falha "Arquivo não encontrado", e o próximo da fila sai mesmo assim (teste na Tarefa 3).

---

### Task 1: Upload e envio de mídia na Cloud API

**Files:**
- Modify: `app/Services/Whatsapp/WhatsappCloudApi.php`, `GraphWhatsappCloudApi.php`, `UnconfiguredWhatsappCloudApi.php`
- Modify: `tests/Support/FakeWhatsappCloudApi.php`
- Test: `tests/Feature/Services/WhatsappCloudApiSendTest.php`

**Interfaces:**
- Produces:
  - `uploadMedia(string $phoneNumberId, string $bytes, string $mime, string $filename): string` — POST multipart em `{phone_number_id}/media` com `messaging_product=whatsapp`, `type={mime}` e `file`; devolve `id`. Lança `WhatsappSendFailed` com as mesmas regras de `transient`/`unconfirmed` do envio (reaproveitar o tratamento de erro do `send` privado; upload repetido é seguro, então qualquer falha de conexão é `transient`).
  - `sendMedia(string $phoneNumberId, string $to, MessageKind $kind, string $mediaId, ?string $caption, ?string $filename): string` — devolve o wamid. Payload: Image `{"image":{"id","caption"?}}`; Document `{"document":{"id","filename","caption"?}}`; Audio `{"audio":{"id","voice":true}}` (sem legenda). Outro `kind` → `InvalidArgumentException`.
  - Fake: `uploadMedia` registra em `public array $uploads` (`['phone_number_id','mime','filename','size']`) e devolve `media.fake.N`; `sendMedia` passa por `record()` com `['type' => $kind->value, 'phone_number_id', 'to', 'media_id', 'caption', 'filename']`; `failingSend` vale para os dois; novo `failingUpload(bool $transient)` falha só o upload.

- [ ] **Step 1: Write the failing tests** (Http::fake, no estilo dos testes existentes do arquivo)
  - `it('uploads media to the number and returns the Meta id')`: fake `*/100000000000001/media` → `{"id":"m1"}`; espera `'m1'`, request multipart com `messaging_product=whatsapp` e `type=image/jpeg`.
  - `it('sends a voice note with voice true')`: corpo enviado tem `type=audio`, `audio.id=m1`, `audio.voice=true`, sem `caption`.
  - `it('sends a document with filename and caption')` e `it('sends an image without caption key when caption is null')`.
  - `it('treats a refused upload as a permanent failure with the Meta code')`: 400 com `error.code=131053` → `WhatsappSendFailed`, `transient=false`, `metaCode=131053`.
- [ ] **Step 2: Run** `vendor/bin/sail test --compact tests/Feature/Services/WhatsappCloudApiSendTest.php` — FAIL (método inexistente).
- [ ] **Step 3: Implement** os dois métodos na interface, no Graph (multipart com `attach('file', $bytes, $filename, ['Content-Type' => $mime])`, timeout maior no upload: 60s), no Unconfigured (lança como `sendText` lá) e no Fake.
- [ ] **Step 4: Run** o arquivo de teste — PASS; depois os três portões.
- [ ] **Step 5: Commit** `feat: upload and send media through the Cloud API`

### Task 2: Action `SendAgentMedia`

**Files:**
- Create: `app/Actions/Atendimento/SendAgentMedia.php`
- Modify: `app/Actions/Atendimento/Concerns/RecordsTeamMessage.php`
- Modify: `app/Actions/Atendimento/SendAgentMessage.php`, `SendTemplateMessage.php` (só se a assinatura do trait mudar a chamada)
- Test: `tests/Feature/Actions/SendAgentMediaTest.php`

**Interfaces:**
- Consumes: `DeliverWhatsappMessage::dispatch(int $messageId, list<int> $then)` (Tarefa 3; nesta tarefa o teste só confere `Queue::assertPushed` com esses argumentos, então declare o parâmetro `$then` no construtor do job aqui, sem comportamento, e a Tarefa 3 o usa).
- Produces:
  - `SendAgentMedia::handle(Conversation $conversation, User $user, array $files, ?string $caption = null): Collection` — `$files` é `list<\Illuminate\Http\UploadedFile>` (o `TemporaryUploadedFile` do Livewire é um); devolve `Collection<int, Message>` na ordem.
  - Constantes públicas: `MAX_FILES = 10`, `MAX_IMAGE_BYTES = 10 * 1024 * 1024`, `MAX_DOCUMENT_BYTES = 10 * 1024 * 1024`, `MAX_AUDIO_BYTES = 16 * 1024 * 1024`, `MAX_CAPTION = 1024`.
  - `RecordsTeamMessage::recordTeamMessage(..., MessageKind $kind = MessageKind::Text, ?string $mediaPath = null, ?string $mediaMime = null)`; aceitar/transferir continua acontecendo uma vez só (na primeira chamada; nas seguintes a conversa já é do usuário).

Regras (mensagens de `ConversationActionNotAllowed`, exatas):
- nenhum arquivo ou mais de 10: `Envie de 1 a 10 arquivos por vez`
- tipo fora da lista (pelo mime detectado do conteúdo, `getMimeType()`, não pela extensão): `Tipo de arquivo não aceito: {nome}. Envie JPG, PNG ou PDF`
- áudio junto com outros arquivos: `Envie o áudio sozinho`
- tamanho: `{nome} passa de 10 MB` (imagem/PDF), `O áudio passa de 16 MB`
- imagem que o GD não lê: `Imagem não reconhecida: {nome}`
- legenda > 1024: `O texto junto do arquivo pode ter no máximo 1024 caracteres`
- tudo é validado **antes** de gravar qualquer coisa; uma recusa não grava nada e não sobe nada ao S3.

Fluxo: transação com `lockConversation`; mesmas checagens de `SendAgentMessage`; para cada arquivo, em ordem: imagem → `ImageCompressor::compress()['binary']`, mime `image/jpeg`; grava no S3; `recordTeamMessage` com `kind`, `body`, `meta` (`caption` só no primeiro, `filename` no PDF); se o S3 falhar no meio, a transação desfaz e os arquivos já gravados são apagados. Depois do commit: `DeliverWhatsappMessage::dispatch($ids[0], array_slice($ids, 1))->afterCommit()` quando entrega.

- [ ] **Step 1: Write the failing tests** (`Storage::fake('s3')`, `Queue::fake()`, `fakeWhatsapp()`, `UploadedFile::fake()->image('carro.png', 3000, 2000)`, `UploadedFile::fake()->createWithContent('orcamento.pdf', '%PDF-1.4 …')`, e um OGG de fixture em `tests/Fixtures/voz.ogg` — gere um OGG/Opus de 1 s com dados inventados e commite)
  - `it('stores a reduced jpeg and records an image message')`: `kind=image`, `media_mime=image/jpeg`, arquivo existe no disco, `getimagesizefromstring` lado maior ≤ 1024, `body='[Imagem]'`, `delivery_status=pending`.
  - `it('records a pdf with its name')`: `body='[Documento] orcamento.pdf'`, `meta.filename='orcamento.pdf'`, `media_mime=application/pdf`.
  - `it('records a voice note')`: `kind=audio`, `media_mime=audio/ogg`, `body='[Áudio]'`.
  - `it('puts the caption on the first file only, in body and meta')`: 3 arquivos, legenda "segue o orçamento"; 1º `body` e `meta.caption` iguais à legenda; 2º e 3º sem `caption`.
  - `it('queues the first delivery with the rest in order')`: `Queue::assertPushed(DeliverWhatsappMessage::class, fn ($job) => $job->messageId === $ids[0] && $job->then === [$ids[1], $ids[2]])`, só 1 job.
  - `it('accepts a pending conversation and transfers a colleague one')` (um teste cada, como em `SendAgentMessageTest`).
  - Recusas, cada uma esperando a mensagem exata acima e **nenhuma** mensagem `Outbound` nem arquivo no disco: conversa fechada; janela fechada; sem número; 11 arquivos; `.txt`; extensão `.jpg` com conteúdo que não é imagem (Review Focus 1); áudio + imagem; PDF de 10 MB + 1 byte; legenda de 1025 caracteres (Review Focus 2).
  - `it('records without delivery in a simulation and without a token')`: `delivery_status` nulo, `Queue::assertNothingPushed()`.
- [ ] **Step 2: Run** `vendor/bin/sail test --compact tests/Feature/Actions/SendAgentMediaTest.php` — FAIL.
- [ ] **Step 3: Implement** a Action e a mudança do trait.
- [ ] **Step 4: Run** o arquivo e `tests/Feature/Actions/SendAgentMessageTest.php` — PASS; três portões.
- [ ] **Step 5: Commit** `feat: action to send media by the team`

### Task 3: Entrega de mídia e fila em ordem

**Files:**
- Modify: `app/Jobs/DeliverWhatsappMessage.php`
- Test: `tests/Feature/Jobs/DeliverWhatsappMessageTest.php`

**Interfaces:**
- Consumes: `uploadMedia`, `sendMedia` (Tarefa 1).
- Produces: `public function __construct(public int $messageId, public array $then = [])` (`@param list<int> $then`); constante `MEDIA_MISSING = 'Arquivo não encontrado'`.

Comportamento:
- `kind` Image/Document/Audio: lê `Storage::disk(Message::MEDIA_DISK)->get($message->media_path)` (nulo → `markFailed(MEDIA_MISSING)`); `uploadMedia` pelo número de saída (filename: `meta.filename` ou `basename(media_path)`); grava `meta.upload_id`; `sendMedia` com `meta.caption` e `meta.filename`. Mesmo `catch (WhatsappSendFailed)` do texto, cobrindo upload e envio.
- **Próximo da fila:** ao terminar `handle` por qualquer caminho que não relança (enviado, falha definitiva, `claim()` nulo, sem número) e em `failed()`, despacha `new self(array_shift($then), $rest)` quando `$then` não está vazio. Ao relançar falha transitória, não despacha (a nova tentativa despacha).
- `RetryMessageDelivery` segue despachando sem `$then`.

- [ ] **Step 1: Write the failing tests**
  - `it('uploads and sends an image with its caption by the number of the conversation')`: `$this->api->uploads[0]` com `mime=image/jpeg`; `$this->api->sent[0]` = `['type'=>'image','phone_number_id'=>'100000000000001','to'=>'551199990001','media_id'=>'media.fake.1','caption'=>'segue','filename'=>null]`; `meta.upload_id='media.fake.1'`; `delivery_status=sent`.
  - `it('sends a pdf with its filename')` e `it('sends audio as a voice note')` (fake registra `type=audio`, `caption=null`).
  - `it('marks the message failed when the file is gone and still sends the next one')` (Review Focus 5): `Queue::fake()`; arquivo inexistente; `delivery_error='Arquivo não encontrado'`; `Queue::assertPushed(DeliverWhatsappMessage::class, fn ($j) => $j->messageId === $next->id && $j->then === [])`.
  - `it('dispatches the next message after a permanent refusal')` e `it('dispatches the next message from failed()')`.
  - `it('does not dispatch the next message while retrying a transient failure')`: `failingUpload(transient: true)`, espera exceção e `Queue::assertNothingPushed()`.
  - `it('never puts the upload id in media_id')`: `$message->fresh()->mediaId()` é `null`.
- [ ] **Step 2: Run** `vendor/bin/sail test --compact tests/Feature/Jobs/DeliverWhatsappMessageTest.php` — novos FAIL, antigos PASS.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** o arquivo e `tests/Feature/Actions/RetryMessageDeliveryTest.php` — PASS; três portões.
- [ ] **Step 5: Commit** `feat: deliver team media in order`

### Task 4: Mídia da equipe no Chat

**Files:**
- Create: `resources/views/livewire/chat/media-body.blade.php` (extraído de `inbound-body.blade.php`)
- Modify: `resources/views/livewire/chat/inbound-body.blade.php`, `message.blade.php`
- Test: `tests/Feature/Livewire/Chat/MediaMessagesTest.php`

**Interfaces:**
- Produces: `@include('livewire.chat.media-body', ['message' => $message, 'team' => bool])`. Para `team=true`: `alt="Imagem enviada pela equipe"`, sem linha de transcrição no áudio, sem "recebendo…" (a mídia da equipe sempre tem `media_path`). O ramo `@default` de `message.blade.php` usa o include quando `$message->kind` é Image/Document/Audio; senão segue mostrando o `body`.

- [ ] **Step 1: Write the failing tests** (renderizando o `ConversationThread` como os testes existentes do arquivo)
  - `it('shows a team image with its caption and delivery marks')`: HTML contém `Imagem enviada pela equipe`, a legenda e o marcador de entrega; não contém `[Imagem]`.
  - `it('shows a team pdf by its name')`.
  - `it('shows a team voice note without a transcription line')`: contém o tocador; não contém `[Áudio]`.
  - Os testes atuais de mídia do lead continuam passando.
- [ ] **Step 2: Run** `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/MediaMessagesTest.php` — FAIL.
- [ ] **Step 3: Implement**; `npm run build`.
- [ ] **Step 4: Run** — PASS; três portões.
- [ ] **Step 5: Commit** `feat: show team media in the chat`

### Task 5: Envio de anexos e voz no `ConversationThread`

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php`
- Test: `tests/Feature/Livewire/Chat/AttachmentsTest.php`

**Interfaces:**
- Consumes: `SendAgentMedia::handle` (Tarefa 2).
- Produces (usados pela Tarefa 6):
  - `use WithFileUploads;` `public array $attachments = [];` (`list<TemporaryUploadedFile>`), `public ?TemporaryUploadedFile $voice = null;`
  - `removeAttachment(int $index): void`
  - `sendAttachments(): void` — legenda = `trim($this->body)` ou `null`; valida `attachments` (`required|array|min:1|max:10`), `attachments.*` (`file|mimetypes:image/jpeg,image/png,application/pdf|max:10240`), `body` (`nullable|string|max:1024`, mensagem `O texto junto do arquivo pode ter no máximo 1024 caracteres.`); chama a Action por `perform()`; sucesso limpa `attachments` e `body`; recusa mantém os dois.
  - `sendVoice(): void` — valida `voice` (`required|file|mimetypes:audio/ogg,audio/opus|max:16384`), chama a Action com `[$this->voice]`, limpa `voice` sempre (sucesso ou recusa; a recusa vira notificação via `perform()`).
  - `#[Computed] canAttach(): bool` — conversa gravável e `whatsappState` em `window_open` ou `off`.
  - Ao trocar de conversa (onde o componente hoje reseta `body`/limites), resetar `attachments` e `voice`.

- [ ] **Step 1: Write the failing tests** (`Livewire::test(ConversationThread::class, …)`, `UploadedFile::fake()`, `Storage::fake('s3')`, `fakeWhatsapp()`, `loginAsAttendant()`)
  - `it('sends several files in order with the caption on the first')`: `->set('attachments', [$img1, $img2, $pdf])->set('body', 'segue o orçamento')->call('sendAttachments')`; 3 mensagens `Outbound`, a 1ª com `meta.caption`; `attachments` e `body` vazios.
  - `it('sends a recorded voice note')`: `->set('voice', fixture voz.ogg)->call('sendVoice')`; 1 mensagem `kind=audio`; `voice` nulo.
  - `it('refuses a caption over 1024 characters with attachments')` (Review Focus 2): erro em `body`, nada gravado.
  - `it('keeps the preview when the window closed meanwhile')` (Review Focus 3): janela fechada antes de `call`; notificação com a mensagem da janela; `attachments` mantém 1 item; nada gravado.
  - `it('clears the preview when another conversation is selected')` (Review Focus 4).
  - `it('does not offer attachments outside the window')`: `canAttach` falso com `window_closed`.
  - `it('removes one attachment from the preview')`.
- [ ] **Step 2: Run** `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/AttachmentsTest.php` — FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** — PASS; três portões.
- [ ] **Step 5: Commit** `feat: send attachments and voice notes from the chat`

### Task 6: Clipe, prévia, arrastar/colar e microfone no campo de mensagem

**Files:**
- Modify: `resources/views/components/chat/composer.blade.php`, `resources/views/livewire/chat/conversation-thread.blade.php`
- Create: `resources/js/chat-recorder.js`
- Modify: `vite.config.js` (input), `package.json` (`opus-recorder` com versão exata, conferida no npm e com pelo menos duas semanas), `app/Providers/Filament/AdminPanelProvider.php` (render hook `PanelsRenderHook::HEAD_END` com `@vite('resources/js/chat-recorder.js')`)
- Test: `tests/Feature/View/ChatComposerTest.php`, `tests/Feature/Filament/AdminPanelLayoutTest.php`

**Interfaces:**
- Consumes: os membros públicos da Tarefa 5.
- Produces: `<x-chat.composer :attachments="true" :can-attach="…" />`; sem a prop (Simulador) nada muda. `window.laraRecorder` com `start(): Promise<void>`, `stop(): Promise<Blob>` (OGG/Opus mono), `cancel(): void`, e o erro `NotAllowedError` repassado quando o microfone é negado.

Comportamento (detalhes visuais livres, dentro das regras do `CLAUDE.md`: um markup só, alvo de 44px, `lg:`):
- Clipe à esquerda: `<input type="file" multiple accept="image/jpeg,image/png,application/pdf">` escondido; a escolha sobe **um arquivo por vez** com `$wire.upload('attachments.' + i, file, …)`, com progresso. A prévia (miniatura ou ícone de PDF + nome + tamanho, X chama `removeAttachment`) fica acima do campo. A tela recusa antes de subir o que passa de 10 MB ou de 10 arquivos, com o motivo.
- Com anexos, o submit chama `sendAttachments` em vez de `send`.
- Arrastar arquivos sobre a área da conversa e colar imagem no campo entram pelo mesmo caminho.
- Microfone no lugar do Enviar quando o campo está vazio e sem anexos. Toque → `laraRecorder.start()`; faixa com ponto vermelho, contador `m:ss`, lixeira (`cancel`) e enviar (`stop` → `$wire.upload('voice', blob)` → `$wire.sendVoice()`). Para sozinho e envia aos 15:00. Microfone negado ou ausente: notificação Filament `Libere o microfone nas configurações do navegador para gravar áudio`. Trocar de conversa ou sair da página cancela.
- Clipe e microfone desabilitados quando `canAttach` é falso.
- `opus-recorder`: encoder em Worker/WASM; carregar o `encoderWorker.min.js` pelo `?url` do Vite. Ler o README da versão escolhida (context7 ou o pacote) antes de escrever; configurar `encoderSampleRate: 48000`, `numberOfChannels: 1`, saída `audio/ogg`.

- [ ] **Step 1: Write the failing tests**
  - Composer com `:attachments="true"`: contém `aria-label="Anexar arquivo"`, `accept="image/jpeg,image/png,application/pdf"`, `multiple`, `aria-label="Gravar áudio"`.
  - Composer sem a prop: não contém `Anexar arquivo` nem `Gravar áudio` (Simulador).
  - Composer com `:can-attach="false"`: os dois botões com `disabled`.
  - Painel: a página do Chat carrega `chat-recorder` (asset do Vite no `<head>`).
- [ ] **Step 2: Run** `vendor/bin/sail test --compact tests/Feature/View/ChatComposerTest.php tests/Feature/Filament/AdminPanelLayoutTest.php` — FAIL.
- [ ] **Step 3: Implement**; `npm install opus-recorder@<versão> --save-exact`; `npm run build`.
- [ ] **Step 4: Run** — PASS; três portões. Conferir no navegador (local, sem token) em 1280px e 390px: escolher 3 fotos e um PDF, remover um, enviar com legenda; gravar 5 s e enviar; negar o microfone; arrastar e colar. **Não clicar em ações de conversa** (aceitar, mover, fechar). Ouvir o áudio gravado pelo link do S3 para confirmar que toca.
- [ ] **Step 5: Commit** `feat: attach files and record voice notes in the chat composer`

### Task 7: Documentação e revisão final

**Files:**
- Modify: `docs/envio-whatsapp.md`, `CLAUDE.md`, `docs/superpowers/specs/2026-11-13-anexos-pela-equipe-design.md`

- [ ] **Step 1:** `docs/envio-whatsapp.md`, seção "Anexos e áudio": antes do deploy, conferir na VPS `client_max_body_size` do Nginx ≥ `12m` e no PHP `upload_max_filesize` ≥ `12M` e `post_max_size` ≥ `13M` (comandos para o dono ler os valores; ele mesmo altera); roteiro no computador e no celular (Chrome e Safari): áudio (o cliente vê o ícone de microfone), uma foto, várias fotos com legenda, PDF, PDF > 10 MB recusado, microfone negado, "Tentar de novo".
- [ ] **Step 2:** `CLAUDE.md`: tirar "Anexos (foto, áudio, documento) enviados pela equipe" de "Fora de escopo"; na regra de envio, incluir `SendAgentMedia` entre as Actions; linha nova na tabela de estado.
- [ ] **Step 3:** spec: atualizar "Estado" com a branch e a situação.
- [ ] **Step 4:** três portões; commit `docs: team attachments`.
- [ ] **Step 5:** revisão fresca de toda a branch por subagente sem o contexto da implementação (repassar as regras absolutas), corrigir o que for confirmado, e **parar no último commit local** perguntando ao dono sobre merge e push.
