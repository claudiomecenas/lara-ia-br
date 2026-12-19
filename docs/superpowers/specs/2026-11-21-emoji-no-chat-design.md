# Emoji no campo do Chat — Design

Data: 2026-11-21
Stack: a do projeto. Base: `dev` em 6efbbd1.

> **Estado:** desenho aprovado pelo dono em 2026-11-21 (na conversa), com um pedido a mais: os emojis recentes são por pessoa. Plano em `docs/superpowers/plans/2026-11-21-emoji-no-chat.md`. Implementada na `feature/emoji-no-chat`, mergeada na `dev` e na `main` e em produção desde 2026-11-21 (deploy do dono); teste do time em andamento. Na conferência no navegador apareceu um ponto que a spec não previa: o Livewire copia o elemento do painel ao redesenhar a conversa, e a cópia buscava os dados padrão num site de fora; o painel passou a viver numa árvore shadow (que o Livewire não copia), com o estilo dele no `chat-emoji.js` em vez do tema, e o endereço dos dados vai também como atributo do elemento. Da revisão fresca: a altura do painel cede em tela baixa e, quando os dados não carregam, a abertura seguinte tenta de novo.

## Objetivo

O campo de mensagem do Chat ganha um botão de carinha que abre um painel de emojis como o do WhatsApp Web: categorias, busca, recentes e tom de pele. O emoji escolhido entra no texto onde está o cursor. Os recentes são de cada pessoa e a acompanham em qualquer computador. Hoje a equipe só consegue emoji pelo atalho do sistema operacional, que pouca gente conhece.

O campo já aceita emoji, e nada muda na gravação nem no envio da mensagem. No servidor entra só a lista de emojis recentes de cada pessoa.

## Fora de escopo

- Figurinhas e GIF (conversados e adiados pelo dono; cada um teria spec própria).
- O painel no celular: abaixo de `lg` o botão não aparece, porque o teclado do aparelho já tem emoji.
- Emoji no Simulador, no cadastro de Mensagens rápidas e nos outros formulários do painel.
- Reagir a uma mensagem com emoji.
- Emojis com desenho igual em todo computador (imagens próprias); vale o desenho do sistema de cada pessoa.
- Tom de pele preferido guardado por pessoa; fica no navegador, como a biblioteca faz.
- Recentes do time, contagem de uso de emojis, limpar ou editar os recentes.

## O que não pode acontecer

- Escolher um emoji enviar a mensagem, apagar o que estava digitado ou mexer nos anexos em espera.
- O painel buscar qualquer coisa em site de fora (CDN): biblioteca e dados saem do nosso servidor.
- A biblioteca pesar em toda página do painel: ela só é baixada quando alguém abre o painel de emojis pela primeira vez.
- Os recentes de uma pessoa aparecerem para outra, ou guardarem texto que não seja emoji.
- Guardar o recente atrasar ou travar a digitação: o emoji entra no campo na hora, e a gravação corre por trás.
- O campo quebrar por aspas duplas dentro do `x-data` (regra do `CLAUDE.md`; o `QuickMessagesViewTest` confere).

## Abordagens

1. **Biblioteca `emoji-picker-element` (escolhida pelo dono).** Componente web pronto e leve (Apache-2.0, versão 1.29.1): categorias, busca, tom de pele, tradução `pt_BR` da interface e dados em português (`emoji-picker-element-data`, `pt/cldr`, cerca de 450 KB, 78 KB comprimido, guardados no IndexedDB do navegador depois da primeira carga). Emoji desenhado pela fonte do sistema.
2. **Biblioteca `emoji-mart`.** Faz o mesmo e pode mostrar os emojis como imagens iguais em todo computador. Descartada: bem mais pesada, com um pacote de imagens para hospedar, e o ganho é só dentro do painel (no campo e no celular do cliente o emoji continua sendo o do sistema).
3. **Painel feito à mão em Alpine.** Descartada: manter lista de emojis, palavras de busca em português, tons de pele e recentes é muito trabalho para o mesmo resultado.

## Decisões

### Do dono (2026-11-21)

1. Botão de emoji no campo do Chat, como o WhatsApp usa.
2. Só emojis; figurinhas e GIF ficam de fora.
3. Construção pela abordagem 1.
4. Um grupo de **emojis recentes por pessoa** (pedido ao aprovar a spec).

### Minhas, apresentadas ao dono e não contestadas

1. A carinha fica à esquerda do campo, depois do clipe; o painel abre acima do campo.
2. O emoji entra onde está o cursor; o painel continua aberto para escolher vários e fecha com Esc ou clique fora.
3. Funciona também no modo nota.
4. Só no computador (`lg` para cima).
5. Simulador, cadastro de Mensagens rápidas e reações ficam de fora.

### Minhas, novas nesta spec (para o dono conferir)

1. A carinha aparece nos **dois** campos do Chat: o completo e o campo só de nota (conversa com a Bela ou fora da janela de 24 horas).
2. Com texto selecionado no campo, o emoji **substitui** a seleção, como digitar.
3. Depois de inserir, o foco volta ao campo com o cursor logo depois do emoji, para continuar digitando.
4. Abrir o painel de emojis fecha a lista de mensagens rápidas, e o contrário. O painel também fecha ao trocar de conversa e ao enviar.
5. A carinha some durante a gravação de áudio (o campo dá lugar à faixa de gravação).
6. Os recentes são os **16 últimos emojis** que a pessoa usou pelo painel, o mais recente primeiro, sem repetição (usar de novo leva ao começo). Dezesseis são duas fileiras do painel.
7. Só conta como uso o emoji escolhido **no painel**; o que é digitado pelo teclado do sistema ou colado não entra.
8. A faixa "Favoritos" da biblioteca (os mais usados, guardados no navegador) é escondida: fica uma lista só, a nossa, com o título "Recentes". Quem nunca usou o painel não vê a faixa.
9. O tom de pele preferido continua no navegador, por computador. O recente guarda o emoji já com o tom com que foi usado.
10. O painel segue o tema claro ou escuro do painel e a cor primária da marca no destaque.
11. O limite de 4.000 caracteres continua sendo conferido ao enviar, como hoje.

## Como fica

```
┌──────────────────────────────────────┐
│ Recentes                             │
│ 👍 🙏 😊 ✈️ 🚗                        │
│ 🔍 Buscar                        ✋  │
│ 😀 🐻 🍔 ⚽ 🚗 💡 🔣 🏁               │
│ Smileys e emoticons                  │
│ 😀 😃 😄 😁 😆 😅 🤣 😂 ...           │
└──────────────────────────────────────┘
 ✏️
 📎 😊 [ Digite uma mensagem...    ] ⚡ 🎤
```

- Botão: `heroicon-m-face-smile`, `aria-label`/`title` "Emojis", `aria-haspopup="dialog"`, `aria-expanded`; no mesmo estilo e tamanho compacto do clipe (32px no computador); destacado em cor primária enquanto o painel está aberto. Classes `hidden lg:flex`: não existe no celular.
- Painel: caixa flutuante acima do campo, alinhada à esquerda, com sombra e borda no padrão da lista de mensagens rápidas; cerca de 8 colunas e altura que não cubra o cabeçalho da conversa.
- A faixa "Recentes" é nossa (Alpine), no topo da caixa, acima do painel da biblioteca; clicar num recente insere o emoji como qualquer outro.
- No campo só de nota, a carinha é o único botão à esquerda do campo.

## Construção

Nenhuma permissão nova. No servidor, só os recentes.

### Recentes por pessoa

- **Migration** para frente: `users.recent_emojis` (`json`, nulo), ao lado de `stage_sorts` e `board_settings`. No model `User`: `#[Fillable]`, cast `array`, padrão `null`, `@property list<string>|null`.
- **Action** `App\Actions\Atendimento\RecordEmojiUse::handle(User $user, string $emoji): list<string>`, no molde de `SetStageSort` (preferência pessoal: sem trava, sem evento, nada avisado aos outros). Põe o emoji no começo, tira a repetição, corta em `RecordEmojiUse::LIMIT = 16`, grava e devolve a lista. Recusa com `InvalidArgumentException` o que não é um emoji: vazio, com mais de 64 bytes, com espaço ou com letra.
- **`ConversationThread`**: `recentEmojis()` (`#[Renderless]`, devolve a lista de quem está logado; pedida cada vez que o painel abre, como a lista de mensagens rápidas, para valer o que foi usado em outra aba ou computador) e `recordEmojiUse(string $emoji)` (`#[Renderless]`, chama a Action; entrada inválida é ignorada em silêncio). Nenhuma das duas renderiza a conversa.
- **No navegador**: ao escolher um emoji, a faixa "Recentes" é atualizada na hora pelo Alpine e a gravação segue por trás; falha ao gravar não mostra erro nem desfaz a inserção.
- A faixa "Favoritos" da biblioteca é escondida com um estilo acrescentado ao `shadowRoot` do `<emoji-picker>` (o caminho que o README dela documenta).

### Painel

- **Dependências** (`package.json`, versões fixas): `emoji-picker-element` e `emoji-picker-element-data`.
- **Entrada nova do Vite** `resources/js/chat-emoji.js`, carregada pelo painel junto de `chat-recorder.js` (`AdminPanelProvider`, `HEAD_END`). Ela é pequena: expõe `window.laraEmoji`, que na primeira abertura faz o `import()` dinâmico da biblioteca, aplica a tradução `pt_BR` e aponta `dataSource` para o arquivo `pt/cldr/data.json` servido pelo nosso build (importado como URL pelo Vite, com nome carimbado). Nada de `cdn.jsdelivr.net`.
- **`x-chat.composer`**: prop novo `emoji` (padrão `false`). `ConversationThread` passa `:emoji="true"` nos três usos (campo completo e os dois campos só de nota); o Simulador não passa. O botão e o painel vivem num escopo Alpine próprio, aninhado, que funciona igual nas variantes do campo (o campo só de nota tem um `x-data` mínimo). O `<emoji-picker>` fica dentro de `wire:ignore` e só é criado na primeira abertura.
- **Inserção**: no evento `emoji-click` (e no clique num recente), o `unicode` (já com o tom de pele) entra em `$wire.body` na posição de `selectionStart`/`selectionEnd` do `x-ref="field"`; depois o campo cresce (`resize()`), recebe o foco e o cursor vai para depois do emoji. A única chamada ao servidor é a que guarda o recente.
- **Tema**: o `<emoji-picker>` recebe a classe `dark` ou `light` conforme a classe `dark` do `<html>` do Filament, e as variáveis CSS da biblioteca (`--num-columns`, `--emoji-size`, cores de fundo, borda e destaque) são definidas no tema `resources/css/filament/admin/theme.css`.
- **Coexistência**: o campo completo fecha o painel de emojis ao abrir as mensagens rápidas e ao iniciar a gravação; o painel de emojis, ao abrir, fecha a lista de mensagens rápidas (evento de janela ou equivalente).

## Testes

- **`RecordEmojiUse`:** grava o primeiro emoji; o novo entra no começo; repetido sobe ao começo sem duplicar; corta em 16; emoji com tom de pele, bandeira e emoji composto (família) são aceitos; vazio, texto com letra, com espaço e acima de 64 bytes são recusados e nada é gravado; a lista de uma pessoa não muda a de outra.
- **`ConversationThread`:** `recentEmojis` devolve a lista de quem está logado (vazia para quem nunca usou); `recordEmojiUse` grava pela Action e ignora entrada inválida; as duas não renderizam a conversa.
- **Tela (Pest, Feature):** a carinha aparece no campo completo do Chat; aparece no campo só de nota (conversa com a Bela e fora da janela); não aparece em conversa fechada nem no Simulador; o botão leva `hidden lg:flex` (não existe no celular); o `x-data` do campo continua sem aspas duplas com o prop ligado.
- **Painel:** a página do painel carrega a entrada `resources/js/chat-emoji.js` para quem está logado (como o teste do `chat-recorder.js` em `AdminPanelLayoutTest`).
- **Sem site de fora:** teste de texto sobre `resources/js/chat-emoji.js` confere que não há `jsdelivr` nem outro endereço `http` e que `dataSource` é definido.

O comportamento só de navegador é conferido à mão, no computador, em tema claro e escuro: abrir e fechar (Esc, clique fora, trocar de conversa), busca em português ("coração", "avião"), tom de pele, a faixa "Recentes" (aparece depois do primeiro uso, o último usado vem primeiro, é a mesma ao entrar com a mesma pessoa em outro navegador e outra ao entrar com outra pessoa; a faixa "Favoritos" da biblioteca não aparece), inserir no meio do texto e sobre uma seleção, vários emojis seguidos, modo nota, campo só de nota, convivência com a lista de mensagens rápidas, e a aba Rede do navegador sem pedido a site de fora. Em largura de celular, a carinha não aparece. Nada de clicar em "Enviar" numa conversa de verdade do banco local.

## Critérios de conclusão

1. No computador, a carinha ao lado do clipe abre o painel de emojis com categorias, busca em português, recentes e tom de pele.
2. O emoji entra onde está o cursor, sem enviar nem apagar nada; a mensagem enviada chega ao cliente com o emoji.
3. Os recentes são de cada pessoa, os 16 últimos, e a acompanham em outro computador.
4. Funciona no campo completo, no modo nota e no campo só de nota; não existe no celular nem no Simulador.
5. Nenhum pedido a site de fora; a biblioteca só é baixada ao abrir o painel pela primeira vez.
6. Os três portões verdes; revisão fresca feita; `npm run build` rodado.

## Deploy (para o dono)

`git pull`, `php artisan migrate --force` (cria `users.recent_emojis`), `npm ci && npm run build`. Sem variável nova no `.env`.

## Deixado para quem implementa

O desenho fino do painel (largura, altura máxima, sombra), a expressão que reconhece um emoji na Action, se a gravação do recente é agrupada quando a pessoa escolhe vários seguidos, o nome do evento que fecha um painel quando o outro abre, a forma de observar a troca de tema claro/escuro, e como o Vite entrega o JSON dos dados (import `?url` ou cópia para `public/`), desde que saia do nosso servidor.
