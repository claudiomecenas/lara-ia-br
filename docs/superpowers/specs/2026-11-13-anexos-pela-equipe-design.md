# Anexos pela equipe (áudio, imagens e PDF) — Design

Data: 2026-11-13
Stack: a do projeto. Base: fases 1 a 12 na `main` e em produção (envio pela equipe desde 2026-11-11).

> **Estado:** implementada em `feature/anexos-pela-equipe`, mergeada na `dev` e na `main` e enviada em 2026-11-13; deploy e teste do dono pendentes (roteiro em `docs/envio-whatsapp.md`). Aprovada pelo dono em 2026-11-13. Plano em `docs/superpowers/plans/2026-11-13-anexos-pela-equipe.md`.

## Objetivo

Quem atende passa a enviar, pelo Chat, **mensagem de voz** gravada na hora e **imagens e PDF**, com texto junto, pela Cloud API da Meta, com as mesmas marcas de entrega do texto.

**Por quê.** Hoje o campo de mensagem do Chat só tem texto e o botão Enviar. O Chat já recebe e mostra áudio, imagem e PDF do lead (fase 4), mas a equipe não consegue responder com nenhum deles; no JetSales conseguia. "Anexos enviados pela equipe" estava em "Fora de escopo até nova fase" no `CLAUDE.md`; esta é a fase.

**Sucesso:** o atendente toca no microfone, fala, toca em enviar, e o cliente recebe uma mensagem de voz (com o ícone de microfone do WhatsApp). Escolhe três fotos e um PDF, escreve "segue o orçamento", envia, e o cliente recebe quatro mensagens na ordem, a primeira com o texto. Tudo aparece no Chat com enviando/enviada/entregue/lida/falhou e "Tentar de novo".

## Fora de escopo

- Vídeo, figurinha, localização, contato, Word, Excel e outros formatos. Só JPG, PNG e PDF, e áudio gravado no Chat (não upload de arquivo de áudio).
- Ouvir o áudio antes de enviar (o dono quer como no WhatsApp: envia na hora).
- Transcrição do áudio da equipe.
- Anexos no Simulador da Bela, em notas internas e em modelos (cabeçalho de mídia).
- Anexo enviado pela Bela ou pela API do n8n. Nenhuma mudança no workflow nem na API.
- Encaminhar mídia recebida, galeria de mídias do contato.
- Escolher o número de saída (sai por `sendingNumber()`, como o texto livre).

## Decisões

### Do dono (2026-11-13)

1. **Áudio como no WhatsApp:** tocar no microfone começa a gravar; ao parar, **envia na hora**, sem ouvir antes. Durante a gravação dá para descartar.
2. **Imagem e PDF podem levar texto junto** (legenda), na mesma mensagem.
3. **Várias fotos de uma vez.**
4. Concordou com: mensagem de voz (não arquivo de áudio), aviso quando o microfone é negado, anexos só com a janela de 24 horas aberta, prévia com X antes de enviar, arrastar e colar no computador, arquivo guardado no S3.
4a. **As fotos são reduzidas antes de ir para o S3**, para não guardar arquivo grande (pedido do dono ao revisar a spec).

### Minhas (o dono pode mudar)

5. **Cada arquivo é uma mensagem.** A Meta não tem álbum pela API. Na seleção múltipla, os arquivos saem na ordem em que aparecem na prévia, e **o texto vai como legenda do primeiro**. Até **10 arquivos** por envio; dá para misturar fotos e PDF.
6. **Limites:** imagem original até 10 MB (depois de reduzida fica bem abaixo dos 5 MB da Meta; ver a decisão 4a), PDF até 10 MB (o mesmo teto da mídia recebida, `ProcessInboundMedia::DOCUMENT_MAX_BYTES`, e abaixo do teto de upload do Livewire), gravação até 15 minutos (para sozinha e envia). A tela recusa antes de enviar, com o motivo. Na conversa com o dono falei em 100 MB para o PDF; corrigi para 10 MB.
7. **Como a imagem é reduzida:** pelo mesmo `App\Support\ImageCompressor` da mídia recebida (JPEG, lado maior até 1024px, cerca de 300 KB, sem EXIF, o que também apaga a localização que o celular grava). A redução é feita na Action, antes de gravar no S3; o que vai para o S3 e para a Meta é a versão reduzida, e o original não é guardado. PNG vira JPEG.
8. **O áudio é gravado no navegador já no formato que a Meta aceita como mensagem de voz** (OGG com Opus, mono), por um codificador em WebAssembly (biblioteca `opus-recorder` ou equivalente, versão fixa no `package.json`). O `MediaRecorder` nativo grava WebM (Chrome) ou MP4 (Safari), que a Meta não aceita como voz; converter no servidor exigiria instalar `ffmpeg` na VPS. Na conversa disse que o servidor converteria; mudei para não criar passo de deploy. O servidor valida que chegou `audio/ogg`.
9. **Sem janela, sem anexo.** Fora da janela de 24 horas (ou conversa sem número de envio) o clipe e o microfone ficam desabilitados, como o envio de texto; vale o aviso vermelho que já existe e a retomada por modelo.
10. **O corpo (`body`) da mensagem** é a legenda quando houver; sem legenda, `[Imagem]`, `[Documento] nome.pdf` ou `[Áudio]`. É o que aparece na prévia da lista e no histórico. O nome original do PDF fica em `meta.filename` e é enviado à Meta (o cliente vê o nome).
11. **Sem WhatsApp configurado (local) ou em simulação**, a mensagem é gravada com a mídia e sem situação de entrega, como o texto livre hoje.
12. **Um arquivo por requisição de upload.** A tela sobe os arquivos um a um (`$wire.upload` por arquivo, não um `multiple` num POST só), então cada requisição tem no máximo ~10 MB, nunca 100 MB. Isso pede que a VPS aceite uploads de 12 MB (Nginx `client_max_body_size`, PHP `upload_max_filesize` e `post_max_size`); os valores de produção não estão registrados no repositório, então o roteiro do dono ganha esse passo de conferência antes do deploy.
13. **Ordem dos arquivos de um mesmo envio:** os jobs de um envio vão em cadeia (`Bus::chain`) na fila `whatsapp`, então o segundo só sai depois que a Meta aceitou o primeiro. Se um falhar de vez, a cadeia **não para**: ele fica com "falhou" e "Tentar de novo", e os seguintes saem (o atendente vê qual faltou e reenvia; travar o resto seria pior). Com falha passageira, o job tenta de novo dentro da própria cadeia antes de passar ao próximo.
14. **A Bela e o n8n não veem a mídia da equipe**, só o `body` (legenda ou `[Imagem]`/`[Documento] nome.pdf`/`[Áudio]`). O id que a Meta devolve no upload fica em `meta.upload_id`, **não** em `meta.media_id` (que a API do n8n expõe para baixar mídia do lead), e vence em cerca de 30 dias; não serve para nada depois do envio.

## Comportamento

### Campo de mensagem (`x-chat.composer`)

- Ganha, à esquerda do campo, o botão **clipe** (abre o seletor `accept="image/jpeg,image/png,application/pdf"`, `multiple`; no celular o sistema já oferece a câmera). À direita, quando o campo está vazio e sem anexos, o botão **microfone** ocupa o lugar do Enviar; com texto ou anexo, volta o Enviar (padrão do WhatsApp). Alvos de 44px no celular.
- Os botões só aparecem no Chat: o componente recebe uma prop (por exemplo `attachments`) e o Simulador não a passa.
- **Prévia:** acima do campo, uma faixa com os anexos escolhidos: miniatura da foto ou ícone de PDF com nome e tamanho, cada um com X. Arquivo recusado (tipo ou tamanho) não entra, e aparece o motivo.
- **Computador:** arrastar arquivos para a área da conversa e colar imagem (Ctrl+V) no campo adicionam à prévia.
- **Gravação:** toque no microfone → o navegador pede permissão na primeira vez → começa a gravar. O campo dá lugar a uma faixa com ponto vermelho, contador (0:00), lixeira (descartar) e enviar. Enviar para a gravação e envia. Permissão negada ou sem microfone: notificação "Libere o microfone nas configurações do navegador para gravar áudio". Trocar de conversa durante a gravação descarta.
- Enquanto sobe/envia, os botões ficam desabilitados com indicação de carregamento.

### Ação

Uma Action nova em `app/Actions/Atendimento/` (nome sugerido `SendAgentMedia`), irmã de `SendAgentMessage`, recebendo conversa, usuário, o arquivo (já no S3 ou temporário), o tipo (`audio`, `image`, `document`), a legenda e o nome do arquivo. Ela:

- tem as mesmas pré-condições e efeitos de `SendAgentMessage`: `isWritable()`, `ensureSendingNumber`, `ensureWindowOpen` quando entrega, aceitar pendente, transferir de colega (via `RecordsTeamMessage`, que passa a aceitar `kind`, `media_path`, `media_mime`);
- valida tipo e tamanho de novo no servidor (`ConversationActionNotAllowed` com o motivo em português);
- grava o arquivo no disco `s3` (`Message::MEDIA_DISK`) em caminho relativo, no mesmo padrão da recebida (`whatsapp/{conversa}/{uuid}.{ext}`), cria a mensagem `Outbound` com `kind` e `delivery_status = pending`, e despacha `DeliverWhatsappMessage` depois do commit.

Vários arquivos = a Action recebe todos os arquivos de um envio, em ordem, com a legenda só no primeiro; valida tudo antes e grava numa transação (uma recusa não grava nenhum). Falha de entrega de um deles na Meta não afeta os outros (decisão 13).

A mídia só nasce por essa Action (regra do projeto: nada de chamar `WhatsappCloudApi` de tela).

### Entrega

- `WhatsappCloudApi` ganha `uploadMedia(phoneNumberId, bytes, mime, filename): string` (POST `/{phone-number-id}/media`, devolve o id) e `sendMedia(phoneNumberId, to, kind, mediaId, caption, filename): string` (mensagem `image`, `document` com `filename` e `caption`, ou `audio` com `voice: true`). Implementação real em `GraphWhatsappCloudApi`, "não configurada" em `UnconfiguredWhatsappCloudApi`, fake em `tests/Support/FakeWhatsappCloudApi.php` registrando uploads e envios.
- `DeliverWhatsappMessage` passa a tratar `kind` de mídia: lê o arquivo do S3, sobe para a Meta pelo número de saída e envia. A mesma regra de reenvio vale: falha transitória antes de a Meta aceitar o envio libera para a fila tentar de novo (subir de novo é seguro); recusa marca falha com `WhatsappErrors::describe`; sem confirmação, `UNCONFIRMED`. "Tentar de novo" (`RetryMessageDelivery`) funciona sem mudança de regra.
- Os status (`sent`, `delivered`, `read`, `failed`) chegam pelo webhook como hoje.

### Exibição

`message.blade.php` já mostra imagem, PDF e áudio do lead (`inbound-body.blade.php`), mas o ramo da mensagem da equipe hoje mostra só o `body`. Ele passa a usar os mesmos blocos (tocador `audio-player`, miniatura que abre a imagem, cartão do PDF com o nome), do lado da equipe, com a legenda abaixo e as marcas de entrega. Atenção ao reaproveitar: o bloco de imagem/PDF lê a legenda de `meta.caption`, então a Action grava a legenda em `meta.caption` **e** no `body`; o bloco de áudio mostra o `body` como transcrição, e para a equipe não deve mostrar nada abaixo do tocador (nem o `[Áudio]` em itálico). Extrair os blocos para um componente comum ou ramificar por `type` fica a critério de quem implementa.

A Meta documenta `audio.voice = true` para mensagem de voz (OGG/Opus, mono, até 16 MB); sem o campo, o mesmo arquivo chega com ícone de música. O primeiro envio real no roteiro do dono confirma o ícone de microfone.

## Testes (Pest, Feature)

- Action: grava mensagem com `kind`, `media_path` no disco `s3` (fake), `media_mime`, `body` da legenda ou do marcador, `meta.filename` no PDF, `delivery_status = pending`, job despachado; aceita pendente; transfere de colega; imagem gravada reduzida (JPEG, lado maior ≤ 1024px, `media_mime = image/jpeg`, PNG convertido); recusa conversa fechada, fora da janela, sem número, tipo errado, imagem ilegível, imagem > 10 MB, PDF > 10 MB, áudio que não é OGG; em simulação/sem token não despacha.
- Job: sobe e envia imagem, PDF (com `filename` e legenda) e áudio (`voice: true`) pelo número de saída; guarda `wamid` e `sent`; falha transitória no upload e no envio; recusa da Meta; não reenvia mensagem já em envio.
- Livewire (`ConversationThread`): enviar várias imagens com legenda cria N mensagens na ordem, legenda só na primeira; recusa por tamanho mostra o motivo; botões ausentes fora da janela e no Simulador.
- Exibição: mensagem da equipe com imagem/PDF/áudio renderiza o bloco certo e as marcas de entrega.
- A gravação no navegador e o arrastar/colar não têm teste automatizado; entram no roteiro manual do dono (computador e celular, Chrome e Safari).

## Critérios de conclusão

- Os três portões verdes; `npm run build` feito.
- Pelo fake, o fluxo completo coberto pelos testes acima.
- Roteiro de teste do dono em produção escrito (`docs/envio-whatsapp.md`, seção nova): áudio, uma foto, várias fotos com legenda, PDF, arquivo grande recusado, microfone negado, no computador e no celular.
- `CLAUDE.md` atualizado: anexos saem de "Fora de escopo"; regra de envio cita a Action nova.
- Na VPS, além do deploy de sempre: só conferir (e, se preciso, subir para 12 MB) os limites de upload do Nginx e do PHP. Sem `ffmpeg`, sem migration.
- Teste do job cobrindo a cadeia: a falha definitiva do segundo arquivo não impede o terceiro.
