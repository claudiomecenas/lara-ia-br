# Micro cadastro do cliente e e-mails para o marketing (fase 1 do Marketing)

Estado: aprovada e implementada em 2026-11-27 (`feature/micro-cadastro-do-cliente`); mergeada na `dev` e na `main` e enviada no mesmo dia (main e1d16fd); em produção desde 2026-11-27, rodada do histórico feita e alertas tratados (detalhes em `docs/estado.md`).

## Objetivo

A Seu Transfer assinou o plano Starter do Brevo (10.000 e-mails/mês) para fazer e-mail marketing e aquecer a base de clientes; a primeira campanha é a Black Friday (27% OFF, válido em 2027, uma vez por cliente). O LaraTransfer tem menos de 1.200 clientes com e-mail. A equipe vem pedindo o e-mail nos atendimentos, mas ele fica solto nas mensagens.

Esta fase faz o Lara Atende guardar um **micro cadastro do cliente** (vários e-mails, UF, cidade, tipo, aniversário, aceite de ofertas), editável no Chat por um **painel lateral**, e **varre as conversas** gravando direto os e-mails que o cliente escreveu. Abre o grupo de menu **Marketing**, com a lista de **contatos sem e-mail** (a quem pedir) e a **exportação** dos e-mails para importar no Brevo.

## Fora de escopo (fases seguintes)

- Envio automático da lista ao Brevo pela API (fase 2). Até lá, a exportação CSV desta fase é importada à mão no Brevo.
- Trazer os e-mails dos clientes do LaraTransfer (fase 2, junto da lista do Brevo; o valor `laratransfer` da origem já nasce aqui).
- Marcar e-mails devolvidos pelo Brevo (bounce), SMS, WhatsApp em massa, cupom de desconto (o LaraTransfer não tem cupom; o controle do "uma vez por cliente" fica com a equipe).
- Disparar e-mail de dentro do Lara Atende.

## Decisões já tomadas (dono, 2026-11-27)

1. E-mail marketing só pelo Brevo (plano Starter assinado). WhatsApp e SMS ficam de fora.
2. O Lara Atende guarda um micro cadastro: e-mail, UF, cidade "e algo mais relevante" (os demais campos são proposta do Claude, aceita no "pode seguir").
3. O cadastro abre no Chat por um ícone perto das informações do cliente, num painel que vem da direita como o histórico, ocupando **metade da tela** no computador.
4. A varredura **grava direto** os e-mails achados, sem confirmação.
5. **Um contato pode ter vários e-mails**; a campanha vai para todos.
6. Os e-mails ficam numa **tabela própria**, com a origem de cada um (opção A).
7. "Quais contatos verificar" passa a ser: **contatos sem e-mail** (para pedir) e os e-mails achados na conversa marcados com selo de origem, removíveis.

8. A varredura roda **a cada transferência** (não a cada mensagem): Bela passando à equipe e equipe transferindo de etapa ou atendente.
9. **Alertas de e-mail** (sugestão do Claude, aceita pelo dono): e-mail com cara de erro de digitação e e-mail que já pertence a outro contato geram **sino** para a equipe e **nota interna de alerta** na conversa. O com cara de erro **não entra** na lista até alguém conferir; o de outro contato entra. E-mail diferente do já cadastrado entra sem alerta (vários por contato).
10. "Contatos sem e-mail" lista só quem tem conversa não legado (conversou desde a virada de 2026-11-12).

## Modelo de dados

### Tabela nova `contact_emails`

| coluna | tipo | nota |
|---|---|---|
| id | bigint | |
| contact_id | FK `contacts`, `cascadeOnDelete` | |
| email | string(255) | sempre minúsculo e sem espaços nas pontas |
| source | string | enum `App\Enums\ContactEmailSource`: `manual` (equipe), `jetsales`, `conversation` (varredura), `laratransfer` (fase 2) |
| message_id | FK `messages`, nulo, `nullOnDelete` | mensagem onde o e-mail foi achado (só `conversation`) |
| removed_at | timestamp nulo | removido pela equipe; a varredura não grava de novo |
| removed_by_user_id | FK `users`, nulo, `nullOnDelete` | |
| alert | string nula | enum `App\Enums\ContactEmailAlert`: `suspected_typo` ("Parece erro de digitação"), `other_contact` ("Já está em outro contato") |
| alert_conversation_id | FK `conversations`, nulo, `nullOnDelete` | conversa onde o alerta foi dado (nulo quando veio do comando de histórico: aparece no painel, sem sino) |
| reviewed_at | timestamp nulo | alguém conferiu ("Está certo"/"Ciente") |
| reviewed_by_user_id | FK `users`, nulo, `nullOnDelete` | |
| timestamps | | |

Único `(contact_id, email)`. O mesmo e-mail pode estar em dois contatos (casal, empresa); a exportação tira repetidos.

Model `App\Models\ContactEmail` (estilo do projeto: `#[Fillable]`, `@property`, escopo `#[Scope] active()` = `removed_at` nulo **e** não é `suspected_typo` sem `reviewed_at`; escopo `pendingAlert()` = `alert` não nulo, `reviewed_at` nulo, `removed_at` nulo, `alert_conversation_id` não nulo). `Contact::emails()` (hasMany) e `Contact::activeEmails()`.

### Colunas novas em `contacts`

| coluna | tipo | nota |
|---|---|---|
| city | string(120) nula | texto livre |
| uf_is_manual | boolean, padrão false | UF escolhida pela equipe; o telefone não a recalcula mais |
| person_type | string nula | enum `App\Enums\ContactPersonType`: `person` ("Pessoa física"), `company` ("Empresa") |
| birthday | date nula | só dia, sem fuso (coluna de data) |
| marketing_consent | string, padrão `unknown` | enum `App\Enums\MarketingConsent`: `unknown` ("Não informado"), `granted` ("Aceita"), `refused` ("Não quer receber") |
| marketing_consent_at | timestamp nulo | quando mudou pela última vez |

`contacts.email` **continua** e passa a ser o **e-mail principal**: é o que Contatos, "Nova conversa" e a importação já leem e gravam. Regra única, num só lugar (`App\Support\ContactEmails`, chamado pelas Actions e pelo `saved` do `Contact`):

- toda gravação de `contacts.email` não nulo garante a linha ativa correspondente em `contact_emails` (origem `jetsales` se o contato veio do JetSales e a linha está sendo criada pela importação/backfill, senão `manual`); se a linha existia removida, ela volta;
- quando um contato sem principal ganha um e-mail na tabela (varredura, painel), esse e-mail vira o principal;
- remover o principal promove o e-mail ativo mais antigo, ou deixa `contacts.email` nulo;
- **trocar o principal pelo formulário (de A para B) substitui:** a linha de A é marcada removida e B entra (correção de digitação não deixa o endereço errado indo ao Brevo); **apagar o principal pelo formulário** equivale a remover a linha dele (e promove o seguinte). Escolha do Claude.

O mutator do telefone (`Contact::phone`) só recalcula a UF quando `uf_is_manual` é falso.

### Backfill (migration)

A migration que cria a tabela copia os `contacts.email` existentes para `contact_emails` (origem `jetsales` para `source = jetsales`, senão `manual`), em lote, sem passar pelo model. Contatos de simulação ficam de fora.

## Lógica

### Actions (`app/Actions/Contacts/`)

- `UpdateContactProfile::handle(Contact, User $actor, array $data)`: nome, UF (marca `uf_is_manual`; vazio volta à UF do DDD e desmarca), cidade, tipo, aniversário, aceite (grava `marketing_consent_at` quando muda). Autoriza por `ContactPolicy::update`.
- `AddContactEmail::handle(Contact, User $actor, string $email)`: normaliza e valida (`filter_var`, até 255); repetido ativo recusa com mensagem; repetido removido volta (origem `manual`).
- `RemoveContactEmail::handle(ContactEmail, User $actor)`: marca `removed_at`/`removed_by_user_id`, aplica a regra do principal.
- `MakeContactEmailPrimary::handle(ContactEmail, User $actor)`.
- `HarvestEmailsFromConversation::handle(Conversation, bool $alerts = true)`: lê as mensagens `type = inbound` da conversa (contato que não é simulação nem está na lixeira); extrai, filtra e grava com origem `conversation` e `message_id`; ignora e-mail já presente no contato (ativo, removido ou em alerta). Classifica cada e-mail novo:
  - **parece erro de digitação** (`EmailExtractor::suspectedTypo`): grava com `alert = suspected_typo` (fica fora do `active`, da exportação e do principal);
  - **já é e-mail ativo de outro contato real**: grava ativo com `alert = other_contact`;
  - senão: grava ativo, sem alerta.
  Com `$alerts`, preenche `alert_conversation_id` e, se houve algum alerta, grava **uma** nota interna de alerta na conversa (abaixo). Nunca lança para quem chamou: falha vai para o log.
- `ReviewContactEmailAlert::handle(ContactEmail, User $actor)`: "Está certo" (erro de digitação que não era) ou "Ciente" (outro contato); grava `reviewed_at`/`reviewed_by_user_id`; o `suspected_typo` conferido passa a ativo (e pode virar principal pela regra).
- Corrigir um e-mail em alerta = `RemoveContactEmail` no errado + `AddContactEmail` no certo (o painel oferece a correção sugerida, ex.: `gmial.com` → `gmail.com`).

Exceção de regra de negócio: `ContactActionNotAllowed` (mesmo papel da `ConversationActionNotAllowed`), convertida em notificação pela tela.

### Extração (`App\Support\EmailExtractor`)

- Regex de e-mail sobre `messages.body`; minúsculo; tira pontuação colada no fim (`.`, `,`, `;`, `)`, `!`, `?`), valida com `filter_var`.
- Ignora domínios da casa e genéricos: lista em `config('marketing.ignored_email_domains')` (padrão `seutransfer.com.br`, `laratransfer.com.br`, `apptransfer.com.br`, `example.com`; `.env` `MARKETING_IGNORED_EMAIL_DOMAINS`, separado por vírgula) e partes locais `noreply`, `no-reply`, `nao-responda`, `naoresponda`, `mailer-daemon`.
- Lê só mensagem do cliente: nunca da equipe, da Bela, nota ou evento (o e-mail da Seu Transfer escrito pela equipe não entra).
- `suspectedTypo(email): ?string` devolve a correção provável ou nulo: domínio numa lista de erros comuns em `config('marketing.typo_domains')` (mapa errado → certo: ex.: `gmial.com`, `gmai.com`, `gmil.com`, `gmail.com.br` → `gmail.com`, `hotmal.com`, `hotmial.com` → `hotmail.com`; o implementador monta a lista inicial com os erros comuns de Gmail, Hotmail, Outlook, Yahoo, UOL, BOL e Terra, sem marcar domínios que existem, como `hotmail.com.br` e `yahoo.com.br`) e terminações `.con`, `.cmo`, `.comm`, `.combr`, `.com.br.` (corrige para `.com`/`.com.br`).

### Quando a varredura roda

- **A cada transferência** (decisão do dono): `TransferConversation`, `HandOffFromAi` e `TakeOverFromAi` (a equipe assumindo da Bela também tira o lead da IA) chamam `HarvestEmailsFromConversation` **depois do commit** (`DB::afterCommit`), com alertas. Falha nunca quebra a transferência. Nenhuma varredura por mensagem recebida.
- **De madrugada:** `contacts:harvest-emails --open` agendado uma vez por dia (03:00 de São Paulo, sem sobreposição) varre as conversas **abertas** não legado, com alertas, para pegar o e-mail escrito depois da última transferência. Escolha do Claude, aceita junto.
- **Histórico, uma vez:** `contacts:harvest-emails {--dry-run}` (sem `--open`) percorre em lotes (`chunkById`) todas as conversas de contatos reais, **incluindo o legado do JetSales** (`Conversation::withLegacy()`), **sem alertas** (nem nota nem sino; os de erro de digitação ficam marcados no painel), e mostra: conversas lidas, e-mails gravados, contatos que ganharam o primeiro e-mail, e-mails com cara de erro, e-mails em outro contato. É idempotente. Quem roda em produção é o dono.

### Alertas

- **Nota interna de alerta:** mensagem do tipo "Nota interna" com `meta.note = email_alert`, sem `user_id`, `sender_name` "Lara Atende", texto do tipo "⚠ E-mail a conferir: `maria@gmial.com` parece erro de digitação (seria `maria@gmail.com`?). `joao@exemplo.com` já está no contato Fulano." Quarta aparência em `Message::noteLook()` (vermelha). Como as outras notas: não conta como atividade, não mexe em `awaiting_reply_since`, não vai pelo WhatsApp e **não vai para a Bela** (sem `meta.for_ai`).
- **Sino:** `EmailAlertsBell`, no mesmo padrão do `AiReplyFailuresBell` (contador, lista com link para a conversa, para todos os usuários), lendo `ContactEmail::pendingAlert()`. O aviso some quando alguém confere, corrige ou remove o e-mail.
- Tempo real: gravar o alerta avisa as telas por `Realtime::conversationChanged()` (a nota nova aparece no Chat).

### Exportação para o Brevo

Ação "Exportar e-mails (CSV)" na página de Marketing (abaixo): um arquivo com uma linha por e-mail ativo, sem repetir e-mail (o primeiro contato achado vence), colunas `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE` (nomes de atributos padrão do Brevo; `SMS` = telefone canônico). Fica de fora: contato de simulação, contato na lixeira e contato com `marketing_consent = refused`. Gerado em streaming na hora, sem guardar arquivo no servidor nem no S3.

## Telas

### Chat: ícone e painel do cadastro

- Ícone `heroicon-o-identification` no cabeçalho do computador (`thread-header-desktop`), na linha do telefone; no celular, nos detalhes do nome. Rótulo "Cadastro do cliente". Um pontinho âmbar quando o contato não tem e-mail ativo e não marcou "Não quer receber" (lembrete de pedir); vermelho quando há e-mail em alerta (prevalece).
- O painel (`data-profile-panel`): no celular no lugar das mensagens (como o histórico); de `lg` para cima, **sempre sobreposto** à direita com **metade da largura da área da conversa** (`lg:w-1/2`), também de `xl` para cima (diferente do histórico, que lá fica ao lado). Abrir o cadastro fecha o histórico e vice-versa (um painel por vez). Fecha pelo ✕ e pelo Esc.
- Componente Livewire de classe `App\Livewire\Chat\ContactProfilePanel`, recebendo o id do contato (nada de model em propriedade pública). Conteúdo:
  - Nome (editável) e telefone (só leitura).
  - **E-mails:** lista com o principal primeiro, selo de origem ("Digitado", "JetSales", "Achado na conversa · 12/11", "LaraTransfer"), botões "Tornar principal" e "Remover" (confirmação curta); campo para acrescentar. E-mail em alerta aparece com faixa vermelha e o motivo: erro de digitação oferece "Corrigir para …", "Está certo" e "Remover"; outro contato oferece "Ciente" (com o nome do outro contato) e "Remover".
  - UF (select dos 27 estados; mostra "pelo DDD" enquanto não for manual; vazio volta à UF do DDD; não há opção "Exterior": telefone de fora continua com UF nula e o rótulo "Exterior" de `ufLabel()` — escolha do Claude, para não criar um código que apareça nos cartões e no filtro de UF), cidade, tipo (Pessoa física / Empresa), aniversário, "Aceita receber ofertas" (Não informado / Aceita / Não quer receber).
  - Botão "Salvar" para os campos; e-mails acrescentados/removidos valem na hora.
- Contato de simulação não tem ícone (o Simulador não usa o Chat).
- Tempo real não é necessário: o painel lê ao abrir.

### Marketing (grupo novo no menu, depois de Cadastros)

- Página `App\Filament\Pages\ContactsWithoutEmail`, título "Contatos sem e-mail", slug `marketing/contatos-sem-email`: tabela dos contatos reais, fora da lixeira, sem e-mail ativo, sem e-mail em alerta pendente (esse já está no sino) e sem "Não quer receber", **que têm pelo menos uma conversa não legado** (decisão do dono, 2026-11-27: só quem conversou no Lara Atende desde a virada; legado e contatos sem conversa ficam de fora, e o legado não conta para ordem, data nem filtro). Ordenada pela atividade mais recente dessas conversas (mais recente primeiro), colunas nome, telefone, UF, última conversa (data em São Paulo), e ação "Abrir conversa" (a conversa não legado mais recente no Chat, aberta ou fechada). Filtro "conversou nos últimos 30/90/365 dias". Contador no topo: com e-mail × sem e-mail.
- Na mesma página, o botão "Exportar e-mails (CSV)".
- Acesso: quem passa em `ContactPolicy::viewAny` vê a página; exportar pede a permissão nova `exportar_contatos` (`Permission::ExportContacts`, Gerente e Administrador nas permissões iniciais; Super Admin pelo `Gate::before`), porque tira a base inteira do sistema.

### Contatos (Cadastros)

- Cartão "Com e-mail" passa a contar por `contact_emails` ativos.
- Filtro "E-mail": com / sem.
- Coluna de e-mail mostra o principal e "+N" quando há mais.
- O formulário ganha cidade, tipo, aniversário e aceite (mesmas regras do painel; a UF do formulário segue a regra de `uf_is_manual`). A edição da lista de e-mails fica no painel do Chat e numa seção "E-mails" do formulário de edição (repeater só de leitura com o botão "Remover"; acrescentar pelo campo principal). Decisão de implementação livre, desde que passe pelas Actions.

## Testes

- `ContactEmails`: principal ↔ tabela nas três regras (gravar principal, primeiro e-mail vira principal, remover promove).
- Cada Action: efeito, autorização, cada recusa (e-mail inválido, repetido ativo, contato de simulação, contato na lixeira).
- `EmailExtractor`: pontuação no fim, maiúsculas, vários e-mails na mesma mensagem, domínios ignorados, `noreply`, texto sem e-mail.
- `HarvestEmailsFromConversation`: grava com `message_id`; ignora mensagem da equipe, da Bela, nota, evento; não grava de novo e-mail removido; contato sem principal ganha principal; erro de digitação fica fora do ativo; outro contato fica ativo com alerta; uma nota só por varredura com alerta; sem `$alerts`, nenhuma nota e nenhum `alert_conversation_id`.
- `suspectedTypo`: erros de domínio e terminações, e-mails corretos não marcados.
- Gatilhos: `TransferConversation`, `HandOffFromAi` e `TakeOverFromAi` gravam o e-mail depois do commit; erro na varredura não quebra a transferência; mensagem recebida sozinha não grava nada.
- Alertas: nota com `meta.note = email_alert`, sem efeito em atividade/espera, fora do que a Bela lê; sino conta e some ao conferir/corrigir/remover; `ReviewContactEmailAlert`.
- Comando: `--dry-run` não grava; rodada de histórico inclui legado e não alerta; `--open` só abertas e alerta; segunda rodada não muda nada; agendamento diário.
- Migration de backfill: e-mails existentes viram linhas com a origem certa.
- UF: telefone novo recalcula a UF só quando não é manual.
- Painel: abre/fecha, fecha o histórico, salva campos, acrescenta/remove/torna principal, sem ícone em simulação; texto do Blade (`data-profile-panel`, `lg:w-1/2`).
- Página Marketing: lista só quem não tem e-mail ativo, ordem por atividade, filtro de período, acesso; exportação: colunas, sem repetidos, sem recusados/lixeira/simulação, exige `exportar_contatos`.
- Contatos: cartão, filtro e coluna.

## Critérios de conclusão

- Os três portões verdes (Pest, PHPStan nível 7, Pint).
- `npm run build` feito (Blade novo).
- Revisão fresca do código por subagente.
- `docs/estado.md` e o `CLAUDE.md` (padrão "Cadastro do cliente e e-mails") atualizados.
- Entregue ao dono: comandos de deploy (`migrate --force`, `npm run build`, `queue:restart`, `contacts:harvest-emails --dry-run` e depois sem `--dry-run`), e o passo a passo de importar o CSV no Brevo.

## Abordagens consideradas

- **E-mails numa tabela própria (escolhida):** vários por contato, com origem e mensagem; permite remover sem que a varredura grave de novo, e contar/filtrar no banco.
- **Lista JSON no contato:** menos trabalho, mas perde a origem e piora filtro, contagem e exportação.
- **Sugestão para confirmar** (recomendação inicial do Claude): descartada pelo dono em favor da gravação direta, para encher a lista mais rápido; o selo de origem e o "Remover" cobrem o erro.

## Escolhas do Claude (para o dono conferir)

- Campos além de e-mail/UF/cidade: tipo (PF/empresa), aniversário, aceite de ofertas. CPF e endereço ficam no LaraTransfer.
- Varredura só nas mensagens do cliente, com domínios da casa e `noreply` ignorados.
- A exportação CSV entra já nesta fase, para a campanha sair antes da integração com o Brevo; ela deixa de fora quem disse que não quer receber.
- Permissão nova `exportar_contatos` para exportar.
- `contacts.email` continua como "e-mail principal", para não mexer em Contatos, "Nova conversa" e importação.
