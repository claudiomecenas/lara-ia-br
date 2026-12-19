# Mensagens rápidas — Design

Data: 2026-11-17
Stack: a do projeto. Base: `dev` em 28a0c6b (envio pela equipe, anexos, notas internas em produção).

> **Estado:** desenho aprovado pelo dono em 2026-11-17 (na conversa). Plano em `docs/superpowers/plans/2026-11-17-mensagens-rapidas.md`. Implementada na `feature/mensagens-rapidas`, mergeada na `dev` e na `main` e em produção desde 2026-11-17 (deploy do dono).

## Objetivo

A equipe cadastra textos prontos, cada um com um título, e os usa no Chat sem redigitar: um ícone de raio no campo de mensagem abre a lista com busca, e cada mensagem pode ser **enviada na hora** (como se tivesse sido digitada e enviada) ou **colocada no campo** para editar ou completar antes de enviar. O motivo é a velocidade do atendimento humano.

## Fora de escopo

- Variáveis no texto (`{nome}` e semelhantes). Quem quer personalizar usa "Editar" e completa.
- Mensagens pessoais (cada um com as suas); o cadastro é um só, do time.
- Atalho `/` no campo para abrir a busca (pode vir depois, sem refazer nada).
- Mensagem rápida com anexo, áudio ou imagem; só texto.
- Categorias, pastas, ordem manual ou favoritas.
- Contar quantas vezes cada mensagem foi usada; marcar na mensagem enviada que ela veio de uma mensagem rápida.
- Mensagem rápida fora da janela de 24 horas (lá só sai modelo aprovado pela Meta), no Simulador e para a Bela.
- Criar, editar ou excluir mensagem rápida de dentro do Chat.

## O que não pode acontecer

- Um texto ir ao cliente quando a pessoa acha que está escrevendo nota interna.
- "Enviar" apagar ou levar junto o que a pessoa já tinha digitado no campo.
- A mensagem rápida sair por um caminho que não seja o do texto digitado (sem fila, sem situação de entrega, sem o nome de quem atende).

## Abordagens

1. **Cadastro no menu + lista no Chat (escolhida pelo dono).** Resource "Mensagens rápidas" em Cadastros, como "Modelos de mensagens"; no Chat, o raio abre a lista com busca e dois botões por mensagem. Segue o padrão dos cadastros e é a menor. Custo: para cadastrar, a pessoa vai ao menu.
2. **Tudo dentro do Chat.** A lista do raio também cria, edita e exclui. Descartada: carrega a janela (pior no celular) e foge do padrão dos cadastros.
3. **A primeira mais o atalho `/` no campo.** Adiada: mais rápida no teclado, mais trabalho, e cabe depois sem refazer a primeira.

## Decisões

### Do dono (2026-11-17)

1. Cadastro de mensagens rápidas com **título** e texto, feito pelo atendimento humano.
2. O ícone fica **acima do microfone**, no campo de mensagem do Chat.
3. Duas formas de usar: **enviar de vez** ou **colocar no campo** para editar e só depois enviar.
4. A lista tem **campo de busca**.
5. As mensagens são **do time todo** (um cadastro só).
6. Construção pela abordagem 1.

### Minhas, apresentadas ao dono e não contestadas

1. Qualquer pessoa da equipe cria e edita; excluir pede `excluir_registros`, como nos outros cadastros.
2. Sem variáveis nesta fase.
3. Colocar no campo com texto já digitado **acrescenta ao final**, em linha nova, sem apagar.
4. O raio só existe no campo completo do Chat (janela aberta ou WhatsApp não configurado); some no modo nota, durante a gravação de áudio, no campo só de nota e no Simulador.
5. Só texto.

### Minhas, apresentadas ao dono com a spec e aceitas sem mudança (2026-11-17)

1. Os botões de cada mensagem chamam-se **Editar** (coloca no campo) e **Enviar** (envia na hora); "Enviar" não pede confirmação, porque a ideia é velocidade.
2. Mensagem com a opção "Ativa" desligada continua no cadastro e some da lista do Chat.
3. Título único (sem diferenciar maiúsculas), até 80 caracteres; texto até 4.000 (o limite do campo do Chat).
4. A lista do Chat vem em ordem alfabética de título; a busca olha título e texto, sem diferenciar maiúsculas nem acentos.
5. "Enviar" deixa intacto o que estiver digitado no campo e os anexos em espera.
6. Sem mensagens cadastradas o raio aparece mesmo assim, e a lista vazia aponta para o cadastro.
7. Exclusão é definitiva (sem lixeira): a mensagem enviada guarda o próprio texto, nada depende do cadastro.
8. O `DemoSeeder` (só local) acrescenta três mensagens de exemplo inventadas.

## Modelo de dados

Tabela nova `quick_messages` (migration para frente):

| coluna | tipo | nota |
|---|---|---|
| `id` | bigint | |
| `title` | string(80) | único; a unicidade é conferida sem diferenciar maiúsculas na validação do formulário |
| `body` | text | até 4.000 caracteres, validado no formulário |
| `is_active` | boolean, padrão verdadeiro | |
| `created_by_user_id` | FK `users`, nulo, `nullOnDelete` | quem cadastrou; só informativo |
| `created_at`, `updated_at` | | |

Model `App\Models\QuickMessage` no estilo do projeto (`#[Fillable]`, `@property`, factory, scope `active` com `#[Scope]`). Policy `QuickMessagePolicy extends RecordPolicy` (todos veem, criam e editam; excluir pede a permissão). Nenhuma permissão nova.

## Cadastro

Resource `App\Filament\Resources\QuickMessages\QuickMessageResource`, na estrutura de `WhatsappTemplates` (`Schemas/`, `Tables/`, `Pages/`):

- Grupo "Cadastros", rótulo "Mensagens rápidas", slug `mensagens-rapidas`, logo depois de "Modelos de mensagens"; ícone de raio.
- Formulário: Título (obrigatório, 80, único), Mensagem (textarea, obrigatório, 4.000, com as quebras de linha preservadas), Ativa (toggle, ligada por padrão). `created_by_user_id` é preenchido na criação com quem está logado.
- Tabela: Título, começo da mensagem (uma linha, cortada), Ativa, Atualizada em (por `LocalTime`/fuso do painel); busca por título e texto; filtro Ativa; ordem padrão por título; ações editar e excluir (esta só para quem pode).
- No celular, as colunas secundárias (começo da mensagem, atualizada em) ficam escondidas, como nas outras tabelas.

O cadastro é CRUD simples de dados de apoio, como Motivos de fechamento e Modelos: não passa por Action.

## No Chat

### O ícone

Em `x-chat.composer`, um novo prop `quickMessagesUrl` (padrão `null`; só `ConversationThread` passa, e só no campo completo `composer-full`; é o endereço do cadastro e liga o raio). Com ele, a coluna da direita do campo empilha o **raio** (`heroicon-m-bolt`, `aria-label`/`title` "Mensagens rápidas") acima do microfone — que, quando há texto, dá lugar ao botão de enviar; o raio fica acima de qualquer um dos dois. Espelha a coluna da esquerda (lápis acima do clipe): raio de 44px no celular e compacto (32px) no computador. O microfone e o botão de enviar ficam do tamanho que têm hoje; no computador a linha do campo cresce cerca de 12px para caber o raio acima deles e mantém essa altura em todos os estados (decisão minha).

O raio fica escondido no modo nota e durante a gravação, e desabilitado enquanto um envio está em curso (`busy`).

### A lista

Um painel que abre acima do campo, ancorado no raio:

```
┌ Mensagens rápidas ───────────────┐
│ 🔍 Buscar por título ou texto    │
├──────────────────────────────────┤
│ Boas-vindas                      │
│ Olá! Sou da Seu Transfer, como…  │
│               [Editar] [Enviar]  │
│ Formas de pagamento              │
│ Aceitamos Pix e cartão em até…   │
│               [Editar] [Enviar]  │
└──────────────────────────────────┘
```

- Computador (`lg` para cima): caixa flutuante de largura fixa, alinhada à direita do campo, com altura máxima e rolagem. Celular: mesma marcação, ocupando a largura do Chat acima do campo, botões com 44px e busca com 16px.
- Cada item mostra o título e até duas linhas do texto; o texto inteiro aparece ao passar o mouse (`title`).
- A busca filtra no navegador (Alpine) sobre a lista já carregada, por título e texto, sem maiúsculas nem acentos. Ao abrir, o foco vai para a busca no computador (no celular não, para o teclado não cobrir a lista). Sem resultado: "Nenhuma mensagem encontrada".
- Lista vazia: "Nenhuma mensagem rápida cadastrada" com o link "Cadastrar" para o cadastro.
- Fecha com Esc, clique fora, ao usar uma mensagem e ao trocar de conversa. Ao fechar, a busca é limpa.

A lista vem de `ConversationThread::loadQuickMessages()` (ativas, por título, só `id`, `title`, `body`), pedida pelo campo cada vez que o painel abre, sem renderizar a conversa de novo; assim o que a pessoa lê é o que está cadastrado naquele momento. São dezenas de registros; não há paginação nem aviso em tempo real. (Mudado na revisão final: a primeira versão embutia a lista na página e ela ficava desatualizada.)

### Editar (colocar no campo)

Só no navegador: o texto vai para `$wire.body`. Campo vazio recebe o texto; campo com texto recebe uma quebra de linha e o texto ao final. O painel fecha, o campo cresce para caber e recebe o foco com o cursor no fim. Dali em diante é uma mensagem digitada como qualquer outra (inclusive o limite de 4.000 na hora de enviar).

### Enviar (na hora)

Método novo `ConversationThread::sendQuickMessage(int $id)`:

1. Recusa em modo nota ou com o campo só de nota (mesma guarda do `send()`), com notificação de aviso; nada é gravado.
2. Busca a mensagem rápida **ativa** com `findOrFail` (inativa ou excluída entre abrir a lista e clicar: notificação "Esta mensagem rápida não está mais disponível").
3. Chama `SendAgentMessage::handle($conversation, $user, $body)` pelo mesmo `perform()` do `send()`: fila `whatsapp`, situação de entrega, nome de quem atende, aceitar a conversa pendente, transferir a de colega, janela e número conferidos pela Action. Recusa da Action vira notificação, como hoje.
4. Não mexe em `body` nem nos anexos em espera.

O botão dispara `chat-sending` (a rolagem da conversa) como o envio comum e fica desabilitado enquanto a chamada corre, para não enviar em dobro. Nenhuma regra de negócio nova: a Action não muda.

## Testes

- **Cadastro:** atendente lista, cria e edita; título repetido (com outra caixa) é recusado; texto acima de 4.000 é recusado; excluir só com `excluir_registros`; `created_by_user_id` gravado; o item aparece no menu.
- **`sendQuickMessage`:** grava a mensagem da equipe com o texto do cadastro e despacha `DeliverWhatsappMessage` (com `fakeWhatsapp()`); conversa pendente é aceita e a de colega é transferida; `body` digitado continua no campo; inativa e inexistente não enviam e avisam; em modo nota não envia nem grava nota; fora da janela a recusa da Action vira notificação e nada é gravado.
- **Tela:** o raio aparece no campo completo; não aparece no campo só de nota (com a Bela, fora da janela), em conversa fechada nem no Simulador; a lista traz só as ativas, em ordem de título; lista vazia mostra o link do cadastro.
- **Model:** scope `active`; factory.

O comportamento só de navegador (busca, colocar no campo, abrir e fechar) é conferido à mão no navegador, no computador e em largura de celular, sem clicar em "Enviar" numa conversa de verdade do banco local.

## Critérios de conclusão

1. A equipe cadastra, edita e desativa mensagens rápidas em Cadastros → Mensagens rápidas.
2. No Chat, com a janela aberta, o raio acima do microfone abre a lista com busca.
3. "Editar" põe o texto no campo sem apagar o que havia; "Enviar" manda na hora e a mensagem aparece na conversa com a situação de entrega, igual à digitada.
4. Funciona no computador e no celular (um markup só, corte em `lg`).
5. Os três portões verdes; revisão fresca feita; `npm run build` rodado.

## Deploy (para o dono)

`git pull`, `php artisan migrate --force` (cria `quick_messages`), `npm ci && npm run build`. Sem variável nova no `.env`.

## Deixado para quem implementa

Nomes internos das classes de página e de teste, o desenho fino do painel (sombra, largura exata, altura máxima), a forma de fechar no clique fora (Alpine `x-on:click.outside` ou equivalente) e como normalizar acentos na busca.
