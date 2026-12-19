# Unir contatos: cliente que trocou de número ou usa mais de um

Estado: spec e plano (`docs/superpowers/plans/2026-12-08-unir-contatos.md`) aprovados pelo dono em 2026-12-08. Implementada em 2026-12-08 nas duas branches, `feature/unir-contatos` (Lara Atende) e `feature/lara-atende-client-phone` (LaraTransfer-V2), mergeadas na `dev` e na `main` e enviadas em 2026-12-08, com autorização do dono; deploy pendente com ele (o LaraTransfer-V2 primeiro). Deploy, roteiro do caso 8747 e pendências em `docs/estado.md`.

## Objetivo

Para o Lara Atende, a pessoa é o telefone. Quando um cliente já cadastrado (aqui e no LaraTransfer) escreve de um número novo, nasce um contato novo, "Lead novo", sem histórico e sem a marca de cliente. Se o e-mail dele aparece na conversa, a varredura avisa "Já está em outro contato", e as únicas saídas são "Ciente" (o e-mail fica ativo nos dois contatos) e "Remover". Ficam duas pessoas no sistema. Caso real: conversa 8747, 2026-12-08, cliente que avisou "troquei de número".

Corrigir o telefone à mão também não resolve: o formulário de Contatos recusa o número que já é de outro contato, e a sincronização diária segue o telefone do LaraTransfer, então devolveria a marca de cliente ao número antigo e recriaria o contato antigo.

Esta fase:

1. **Um contato pode ter mais de um número**: um principal (com ele a conversa acontece) e outros, marcados como "número antigo" ou "outro número".
2. **A gerência une dois contatos num só**, pelo Chat, escolhendo o número principal.
3. **O Lara Atende corrige o telefone do cliente no LaraTransfer** ao unir e registra o outro número no campo de observação de lá.
4. **A sincronização diária respeita a união**, mesmo enquanto o LaraTransfer ainda está com o telefone antigo.
5. **Mensagem vinda de um número já registrado em outro contato** abre contato novo, como hoje, com uma nota de alerta que orienta o atendente.

## Fora de escopo

- Conversa com dois números do mesmo cliente ao mesmo tempo (a resposta sair para o número de onde ele escreveu). Continua valendo um número principal por contato. Fica para outra fase, se o caso aparecer com frequência.
- Desfazer uma união. Fica o registro do que foi unido, para conferência.
- Unir dois clientes dentro do LaraTransfer (transfers, pagamentos). Se os dois contatos são clientes lá, o Lara Atende recusa e a equipe resolve no LaraTransfer.
- Lista ou sino de "contatos a unir" para a gerência. O atendente avisa a gerência, como o dono pediu.
- Detectar duplicados por nome ou por outro sinal. Os gatilhos são o e-mail repetido, o número já registrado e a busca manual.
- Mudar outros dados do cliente no LaraTransfer (nome, e-mail, cidade).

## Decisões já tomadas (dono, 2026-12-08)

1. **O Lara Atende corrige o telefone no LaraTransfer** já nesta fase (rota nova de escrita no LaraTransfer-V2).
2. **Um contato pode ter mais de um número.** No LaraTransfer, o número que não é o principal entra no campo de observação, como "Número antigo" ou "Outro número".
3. **Mensagem do número antigo abre contato novo**, com nota de alerta para verificar se é a mesma pessoa e sugerir a associação.
4. **Continua um número principal por contato** (opção 2): o outro número fica só registrado; se o cliente escrever por ele, abre contato novo com o alerta, e a gerência pode torná-lo o principal ao unir.
5. **Atendente não une.** É alertado para avisar a gerência. A nota de alerta orienta o atendente a **perguntar ao cliente se ele realmente usa os dois números**.
6. **Telefone trocado no LaraTransfer vira troca de número aqui, sozinho**, quando ninguém mais tem o número novo; quando o número novo já é de outro contato, a sincronização só avisa e a gerência une.

## Abordagens consideradas

- **Não unir; só avisar a equipe e deixar a sincronização seguir o LaraTransfer.** Menor trabalho, mas o histórico fica partido e o e-mail duplicado até alguém corrigir lá.
- **Unir só no Lara Atende, guardar o número antigo e lembrar a equipe de corrigir o LaraTransfer.** Não escreve no ERP; depende de alguém lembrar, e os avisos de viagem (que saem com o telefone do LaraTransfer) continuam indo para o número antigo até lá.
- **Unir e corrigir o telefone no LaraTransfer** (escolhida pelo dono). Exige rota de escrita no LaraTransfer-V2 e dois deploys; em troca, ERP e AppTransfer ficam certos sem depender de ninguém. O número antigo guardado aqui continua necessário: protege a união enquanto a correção no LaraTransfer não chega (fora do ar, recusa).

## Parte 1 — LaraTransfer-V2: rota que troca o telefone

Repositório `~/Projects/LaraTransfer-V2`, branch `feature/lara-atende-client-phone` a partir da `dev`. As regras absolutas do `CLAUDE.md` de lá são as mesmas daqui.

`PATCH /api/lara-atende/clients/{client}/phone`, com o mesmo middleware das outras rotas de cliente (`auth:sanctum`, `throttle:clients`, sem o `throttle:api`). Controller próprio (`LaraAtendeClientPhoneController`), `FormRequest` próprio.

Corpo:

- `phone_number` (obrigatório, até 40): o número novo. O Lara Atende manda o canônico (`+5567991407556`); grava-se como chega.
- `notes` (opcional, lista de até 5 textos, cada um até 120): as linhas para a observação, já prontas, por exemplo `Número antigo: +55 (11) 98888-0000 (Lara Atende, 08/12/2026)`. Uma chamada só leva todas, para a central ser avisada uma vez.

Regras:

- Telefone que não vira chave (`PhoneKey::key`) → 422 "Telefone inválido."
- Outro cliente com a mesma chave (`ClientFinder::findByPhone`, nunca só o texto cru) → **409**, com `conflict: {id, name}` do outro cliente. Nada é gravado.
- O cliente já está com esse número (mesma chave) → 200, telefone intocado; as `notes` ainda são tratadas.
- `notes`: cada linha é acrescentada ao fim de `obs` com ` | ` entre o que já existe e a linha nova; nunca apaga o que está lá. Linha que já está em `obs` não repete. Se o resultado passa de 255 caracteres (limite da coluna), **o telefone é trocado mesmo assim**, nenhuma linha nova é gravada e a resposta leva `note_saved: false`.
- Telefone e `obs` gravados num `update` só, para o `ClientObserver` avisar a central (AppTransfer) uma vez.
- Resposta 200: `data: {id, name, phone_number, note_saved}`. Cliente inexistente: 404.
- Nunca devolve CPF/CNPJ, valores nem pagamentos, como as outras rotas do Lara Atende.

Testes (Pest, `tests/Feature/Api/LaraAtendeClientPhoneApiTest.php`): sem token 401; troca o telefone e acrescenta a observação preservando a existente; 409 quando o número é de outro cliente em outra máscara; 422 em telefone inválido; mesmo número devolve 200 sem regravar; observação que não cabe troca o telefone e devolve `note_saved: false`; linha repetida não duplica; o job de aviso à central é despachado uma vez.

Registrar o que foi feito em `docs/superpowers/logs/` de lá, como na rota da lista.

## Parte 2 — Lara Atende: números do contato e união

### Modelo de dados

**`contact_phones`** (`App\Models\ContactPhone`): os números que não são o principal.

| coluna | |
|---|---|
| `contact_id` | FK, `cascadeOnDelete` |
| `phone` | canônico (passa pelo `PhoneNormalizer`), **único na tabela** |
| `kind` | `App\Enums\ContactPhoneKind`: `previous` ("Número antigo") ou `other` ("Outro número") |
| `created_by_user_id` | FK nula (`nullOnDelete`) |
| timestamps | |

Um número em `contact_phones` **pode** ser o principal de outro contato: é exatamente o caso do alerta (decisão 3). Ele nunca é igual ao principal do próprio contato.

**`contact_merges`** (`App\Models\ContactMerge`): o registro de cada união, só leitura. `contact_id` (quem ficou), `absorbed` (JSON com a fotografia de quem foi absorvido: id, nome, telefone, origem, `jetsales_id`, `laratransfer_client_id`, e-mails, criado em), `primary_phone` (o principal escolhido), `user_id`, timestamps.

**`contacts`**, quatro colunas novas (a quarta, `laratransfer_phone_conflict_contact_id`, está em "Sincronização"). Uma para a janela de 24 h:

- `inbound_cutoff_at` (timestamp nulo): mensagens recebidas antes desse momento não contam para a janela (ver "Janela de 24 h").

E duas para a pendência com o LaraTransfer:

- `laratransfer_phone_pending_at` (timestamp nulo): desde quando o telefone daqui espera chegar lá.
- `laratransfer_phone_issue` (string nula, `App\Enums\LaraTransferPhoneIssue`): por que ainda não chegou. `unavailable` ("LaraTransfer fora do ar"), `phone_taken` ("O número já é de outro cliente no LaraTransfer"), `client_missing` ("Cliente não encontrado no LaraTransfer"), `note_not_saved` ("Telefone corrigido; a observação não coube no LaraTransfer").

### Permissão

`Permission::MergeContacts = 'unir_contatos'`, rótulo "Unir contatos e trocar telefone de cliente". Papéis iniciais: Gerente e Administrador. Instalada nos papéis que já existem por migration, como foi a `exportar_contatos`. `ContactPolicy::merge(User)` checa a permissão; o Super Admin passa pelo `Gate::before`.

### Actions (`app/Actions/Contacts/`)

Todas com `LocksContact` (recusam simulação e lixeira) e autorizadas por `ContactPolicy::merge`.

**`MergeContacts::handle(Contact $a, Contact $b, string $primaryPhone, ContactPhoneKind $otherKind, User $actor)`**

Quem fica (o registro que sobrevive):

1. o que é cliente do LaraTransfer;
2. se nenhum é, o mais antigo (menor id).

Recusas (`ContactActionNotAllowed`):

- os dois são clientes no LaraTransfer: "Os dois contatos são clientes no LaraTransfer. Una os cadastros lá primeiro.";
- os dois têm conversa aberta: "Os dois contatos têm conversa aberta. Feche uma delas antes de unir.";
- é o mesmo contato; algum está na lixeira ou é simulação;
- `$primaryPhone` não é o principal de nenhum dos dois.

Numa transação só, travando os dois contatos sempre na ordem do id:

- **Conversas**: todas as do absorvido (com legado, `withLegacy()`) passam para quem fica.
- **Números**: `$primaryPhone` vira o `phone` de quem fica; o outro principal entra em `contact_phones` com `$otherKind`; os outros números do absorvido vêm junto. Como `contacts.phone` é único, o absorvido é apagado antes de o número mudar de dono. Se o número que deixa de ser principal já estava em `contact_phones` de um terceiro contato (na lixeira ou não), a linha sai de lá e passa para quem fica: ter sido o principal de um dos unidos vale mais que o registro; o fato fica anotado em `contact_merges`.
- **`wa_id`**: o do contato que era dono do número principal (nulo se ele nunca escreveu aqui). Ver "Para onde o WhatsApp envia".
- **E-mails**: as linhas do absorvido passam para quem fica. Endereço repetido vira uma linha só: a ativa vence a removida, e a de quem fica vence no empate. O principal de quem fica continua; se ele não tinha, vale o do absorvido. Aviso `other_contact` pendente que apontava de um para o outro é dado como conferido.
- **Perfil**: valem os dados de quem fica; o absorvido só preenche o que está vazio (nome só quando o de quem fica é o telefone, `hasPlaceholderName()`; cidade; tipo; aniversário). UF: recalculada pelo número principal, a não ser que `uf_is_manual`. Aceite de ofertas: se um dos dois recusou, fica recusado.
- **JetSales**: `jetsales_data` dos dois somados; `jetsales_id` de quem fica (o do absorvido só se o de quem fica é nulo).
- **Marca de cliente**: fica com quem fica (pela regra acima, é sempre dele ou de ninguém).
- **Registro**: uma linha em `contact_merges`; o absorvido é apagado de vez (`forceDelete`), não vai para a lixeira.
- **Conversa aberta**: ganha o evento "Fulano uniu este contato ao cadastro de +55 (11) 98888-0000" (com o outro número). Janela conforme "Janela de 24 h", abaixo.
- **Telas**: `Realtime::conversationChanged()` para cada conversa movida (update em massa não passa pelo observer).
- **LaraTransfer**: depois do commit, se quem ficou é cliente e o principal mudou, ou um número novo entrou na lista, despacha `PushContactPhoneToLaraTransfer` (abaixo).

**`ChangeContactPhone::handle(Contact $contact, string $newPhone, ContactPhoneKind $oldKind, User $actor)`**: troca o principal por um número que não é de nenhum outro contato; o antigo vai para `contact_phones`; o `wa_id` é zerado (o número novo nunca escreveu aqui). Se o número novo é principal de outro contato, recusa com "Este número já é de outro contato. Una os dois contatos."; se está registrado nos outros números de outro contato, recusa com "Este número está registrado no cadastro de Fulano. Una os dois contatos." Despacha a correção no LaraTransfer como a união. **É o único caminho para trocar o telefone de um contato que é cliente** (ver "Contatos").

**`AddContactPhone`** e **`RemoveContactPhone`**: registrar ou tirar um "outro número"/"número antigo" sem união (o cliente informou um segundo número que nunca escreveu aqui). Acrescentar manda a linha de observação ao LaraTransfer; remover não mexe lá. Acrescentar número que é principal de outro contato, ou que já está nos outros números de outro contato, recusa com as mesmas duas mensagens da `ChangeContactPhone`.

### Para onde o WhatsApp envia

`Contact::whatsappRecipient()` hoje usa o `wa_id`, depois o número do JetSales, depois o telefone. Com a união somando `jetsales_data` e a troca zerando o `wa_id`, o número do JetSales poderia ser o do telefone antigo. Regra nova: **o número do JetSales só vale quando normaliza para o telefone principal do contato** (`PhoneNormalizer::key` igual a `phone`); senão, vai o telefone principal. Teste próprio para os dois casos (união com principal que nunca escreveu aqui; troca de telefone).

### Janela de 24 h

`Conversation::lastInboundAtOn()` olha as mensagens recebidas em todas as conversas do contato; depois da união, contaria mensagens que vieram do outro telefone do cliente, e "Trocar número" ou a retomada reabririam uma janela que a Meta não reconhece. Regra, a favor da segurança:

- **União**: se a conversa aberta era do número que **não** ficou principal, `last_inbound_at` vira nulo (a equipe manda a retomada para o principal), com evento próprio. Se o lado que não ficou principal tem mensagem recebida nas últimas 24 h, `contacts.inbound_cutoff_at` recebe o momento da união.
- **Troca de telefone** (`ChangeContactPhone`): `inbound_cutoff_at` recebe o momento da troca e a conversa aberta fica com `last_inbound_at` nulo, sempre.
- `lastInboundAtOn()` ignora mensagens anteriores a `inbound_cutoff_at`. A conversa aberta que já era do número principal não perde a janela que tem; só o recálculo por outro número da empresa fica mais conservador (no pior caso, pede uma retomada a mais).

### Correção no LaraTransfer

`LaraTransferClient::updateClientPhone(int $clientId, string $phone, ?string $note): ClientPhoneUpdate` (interface, implementação HTTP, "não configurada" e fake, como as outras). A HTTP chama a rota da Parte 1 e traduz 200/409/404/erro de rede em resultado, sem estourar exceção para 409 e 404.

Job `App\Jobs\PushContactPhoneToLaraTransfer($contactId)`, fila `default`, depois do commit:

- lê o contato **na hora de rodar** e faz uma chamada só: o principal atual e, em `notes`, uma linha por número de `contact_phones` (os 5 mais recentes); a rota não duplica linha repetida;
- sem `laratransfer_client_id`, não faz nada;
- grava `laratransfer_phone_pending_at` ao ser despachado (na Action) e limpa as duas colunas quando o LaraTransfer aceita;
- 409 → `phone_taken`; 404 → `client_missing`; `note_saved: false` → `note_not_saved` (o telefone foi; a pendência é só a observação, e "Tentar de novo" resolve depois que alguém encurtar a observação no LaraTransfer); rede/5xx/não configurado → novas tentativas com espera crescente e, esgotadas, `unavailable`;
- nunca quebra nem desfaz a união.

A linha de observação: `Número antigo: +55 (11) 98888-0000 (Lara Atende, 08/12/2026)` ou `Outro número: ...`. A data é a de `contact_phones.created_at` (pelo `LocalTime`), nunca a do envio: assim a nova tentativa manda a mesma linha e a rota reconhece a repetição.

### Sincronização (`SyncLaraTransferClients`)

Hoje cada cliente do LaraTransfer é ligado ao contato pelo telefone principal, e quem tinha a marca com outro telefone a perde. Passa a valer, para cada cliente da rodada, nesta ordem:

1. **Quem já tem a marca desse cliente e tem o telefone dele entre os seus outros números fica com a marca.** Nenhum contato é criado nem marcado pelo telefone antigo, mesmo que exista um contato novo com esse número como principal (decisão 3: pode ser outra pessoa).
2. Contato com o telefone como principal (como hoje).
3. Contato real que tem o telefone entre os seus outros números.
4. Ninguém: cria o contato (como hoje).

Um contato recebe um cliente só por rodada, e **a regra 1 vence todas**: se o contato unido segura o cliente X pelo número antigo e existe no LaraTransfer um cliente Y com o número novo (alguém recadastrou a pessoa lá; é o caso da pendência `phone_taken`), o contato continua com X, e Y é contado em "Mesmo contato" no relatório, sem criar contato nem marcar ninguém. Fora da regra 1, vale o que casou pelo principal. Como a regra 1 precisa ser resolvida antes de qualquer gravação, a ligação cliente → contato é decidida numa passada sobre a rodada inteira (a leitura já é completa antes de gravar), não bloco a bloco.

**Telefone trocado no LaraTransfer** (decisão 6). O caso é reconhecido quando o cliente já tem a marca num contato e chega com um telefone que não é o principal desse contato nem está nos outros números dele. Se o contato tem pendência aberta com o LaraTransfer, vale o número daqui e nada disto se aplica. Senão:

- **Nenhum contato tem o número novo como principal**: o contato troca de número ali mesmo. O novo vira o principal, o antigo entra em `contact_phones` como "número antigo" (`created_by_user_id` nulo), `wa_id` zerado, `inbound_cutoff_at` gravado e UF recalculada (salvo `uf_is_manual`), pelo mesmo núcleo da `ChangeContactPhone`, sem autorização de pessoa e **sem despachar nada ao LaraTransfer**. Se o número novo estava registrado nos outros números de outro contato, a linha sai de lá. Nenhum contato é criado. Conta em "Telefones trocados".
- **O contato tem conversa aberta**: a troca espera. A marca fica, nada muda, e a rodada seguinte tenta de novo. Conta em "Trocas aguardando conversa fechar".
- **Outro contato real já tem o número novo como principal**: nada é unido nem trocado. A marca fica com quem a tem; o outro contato não é marcado. Quem tem a marca ganha `contacts.laratransfer_phone_conflict_contact_id` (FK nula, `nullOnDelete`) apontando para o outro. Conta em "Possíveis duplicados". A coluna é limpa quando a união acontece ou quando o telefone do LaraTransfer volta a bater.

Sem nota, sem sino e sem tempo real para a troca feita na madrugada, como o resto da sincronização; o possível duplicado aparece no painel do cliente (abaixo) e num filtro de Contatos.

Pendência: se o cliente da marca veio com o telefone igual ao principal do contato, as colunas de pendência são limpas (a correção chegou, ou alguém corrigiu ou uniu os clientes lá à mão). A `phone_taken` fica até isso acontecer: é a equipe que une os dois clientes no LaraTransfer. Se veio diferente e o contato não tem pendência aberta, nada é reenviado sozinho: o relatório conta "Telefone diferente no LaraTransfer".

O `--dry-run` continua pelo mesmo caminho.

### Entrada de mensagens (`ReceiveWhatsappMessage`)

Quando a mensagem **abre uma conversa** (contato novo ou não) e o telefone de quem escreveu está em `contact_phones` de outro contato real, fora da lixeira, a conversa ganha uma nota vermelha `meta.note = phone_alert` (`Message::NOTE_PHONE_ALERT`, mesma aparência da `email_alert`):

> Este número está registrado como **número antigo** de **Emily Ribeiro** (+55 (67) 99140-7556). Pergunte ao cliente se ele realmente usa os dois números. Se for a mesma pessoa, avise a gerência para unir os contatos.

("outro número" conforme o `kind`.) Uma nota por conversa aberta. A nota não conta como atividade, não mexe em `awaiting_reply_since` e **nunca vai à Bela** (`ConversationStateResource` e o simulador a pulam, como a `email_alert`).

A nota do aviso de e-mail `other_contact` (da varredura) ganha a mesma orientação no fim: "Pergunte ao cliente se ele trocou de número ou usa os dois. Se for a mesma pessoa, avise a gerência para unir os contatos."

### Telas

**Painel do cliente no Chat (`ContactProfilePanel`)**

- Seção nova **"Outros números"**, abaixo do telefone: cada número com o selo "Número antigo" ou "Outro número". Com a permissão: "Acrescentar número" e "Remover".
- **Aviso de possível duplicado**, em vermelho, em três casos: e-mail com aviso `other_contact` pendente (já existe); o principal deste contato registrado em `contact_phones` de outro; e o possível duplicado achado pela sincronização, visto dos dois contatos ("O LaraTransfer trocou o telefone deste cliente para o número de Fulano." / "O LaraTransfer registra este número como o do cliente Fulano."). Sem a permissão, o texto termina em "Avise a gerência para unir os contatos." e não há botão. Com a permissão, aparece **"É a mesma pessoa: unir contatos"**. O aviso de e-mail não guarda o outro contato (o painel o descobre na hora, e o endereço pode estar ativo em mais de um): com um dono só, o botão abre a janela com ele; com mais de um, a janela começa pela escolha de qual. Só o aviso do par unido é dado como conferido. A bolinha de alerta do ícone do painel acende também nos dois casos novos.
- Com a permissão, no rodapé do painel: **"Unir com outro contato"**, com busca por nome ou telefone (para quem trocou de número e não informou e-mail).
- Pendência com o LaraTransfer: faixa âmbar com o motivo (`LaraTransferPhoneIssue`) e, com a permissão, "Tentar de novo" (despacha o job outra vez).

**Janela de união** (modal, um só para os três caminhos):

```
Unir contatos
┌───────────────────────────┬───────────────────────────┐
│ Emily                     │ Emily Cristiny A. L. R.   │
│ +55 (11) 98888-0000       │ +55 (67) 99140-7556       │
│ Cliente · 4 transfers     │ Lead novo                 │
│ 7 conversas · desde 2024  │ 1 conversa · desde 08/12  │
│ emilyalribeiro@gmail.com  │ emilyalribeiro@gmail.com  │
└───────────────────────────┴───────────────────────────┘
Número principal   (•) +55 (67) 99140-7556   ( ) +55 (11) 98888-0000
O outro número é   (•) Número antigo         ( ) Outro número (ela usa os dois)

Fica um contato só, com as conversas e os e-mails dos dois.
O telefone será corrigido no LaraTransfer. Não dá para desfazer.
                                         [Cancelar]  [Unir contatos]
```

Padrão do número principal: o do contato da conversa aberta na tela. A frase do LaraTransfer só aparece quando um dos dois é cliente. Recusas da Action viram notificação, como nas outras.

**Contatos (Cadastros)**: o formulário mostra os outros números (mesma lista, mesmas ações com a permissão) e a pendência do LaraTransfer; filtros novos "Telefone pendente no LaraTransfer" e "Possível duplicado". O campo Telefone de um contato **que é cliente** fica travado para quem não tem a permissão; para quem tem, a troca passa pela `ChangeContactPhone` (o número antigo fica guardado e o LaraTransfer é corrigido). Contato que não é cliente continua como hoje. A busca de Contatos e a busca do Chat (`ContactSearch`, lista do Chat) acham o contato também pelos outros números.

**Bela (`ContactContext`)**: a consulta ao LaraTransfer por telefone, ao abrir conversa, tenta o principal e, sem resultado, os outros números do contato. Assim o cliente unido não vira "novo" para a Bela enquanto a correção não chegou lá.

## Testes

- `MergeContacts`: o efeito (conversas com legado, números, `wa_id`, e-mails com repetido/removido/principal, perfil, aceite recusado, JetSales, registro em `contact_merges`, absorvido apagado), o evento na conversa aberta, a janela fechada quando o principal é o outro número, o job despachado só para cliente, e cada recusa (dois clientes, duas abertas, mesmo contato, lixeira, simulação, principal de fora, sem permissão).
- `ChangeContactPhone`, `AddContactPhone`, `RemoveContactPhone`: efeito, recusa de número de outro contato, permissão.
- `PushContactPhoneToLaraTransfer` com o fake: aceito limpa a pendência; 409, 404, `note_saved: false` e indisponível gravam cada motivo; contato sem marca não chama nada.
- `HttpLaraTransferClient::updateClientPhone` com `Http::fake`.
- Sincronização: as quatro regras de ligação, em especial a 1 (o LaraTransfer ainda com o número antigo e um contato novo com esse número como principal: a marca não sai de quem foi unido e nada é criado); dois clientes no mesmo contato; pendência limpa quando o telefone bate; telefone trocado no LaraTransfer (troca feita sem criar contato e sem chamar o LaraTransfer; espera com conversa aberta e acontece na rodada seguinte; número de outro contato só grava o possível duplicado; pendência aberta mantém o número daqui); `--dry-run` com os mesmos números.
- `ReceiveWhatsappMessage`: nota `phone_alert` ao abrir conversa de número registrado em outro contato; uma por conversa; não aparece para número comum; fora da API da Bela.
- Painel e janela: sem permissão não há botão e há a orientação; com permissão a união acontece; busca pelos outros números; campo Telefone travado para cliente sem a permissão.
- Migration da permissão nos papéis existentes.

## Critérios de conclusão

1. No caso da conversa 8747, um Gerente abre o painel, clica "É a mesma pessoa: unir contatos", confirma, e passa a existir um contato só, cliente, com o número novo, o histórico inteiro e o e-mail uma vez; o aviso de e-mail some do sino.
2. O cliente aparece no LaraTransfer com o número novo e "Número antigo: …" na observação; na madrugada seguinte a sincronização não muda nada nesse contato.
3. Com o LaraTransfer fora do ar ou recusando, a união vale aqui, a pendência aparece com o motivo, e a sincronização não desfaz a união.
4. Um atendente vê os alertas e a orientação, sem botão de unir.
5. Mensagem de um número registrado em outro contato abre contato novo com a nota de alerta.
6. Telefone de um cliente trocado no LaraTransfer: na madrugada o contato daqui troca de número, guarda o antigo e continua cliente, com o histórico; se o número novo já é de outro contato, os dois aparecem como possível duplicado para a gerência.
7. Os três portões verdes nos dois repositórios; revisão fresca feita.

**Ordem do deploy (dono):** LaraTransfer-V2 primeiro (só a rota, sem migration); depois o Lara Atende (`migrate`). Se o Lara Atende subir antes, as uniões ficam com a pendência "LaraTransfer fora do ar" e resolvem com "Tentar de novo".

## Escolhas minhas, para o dono conferir

Não foram ditas pelo dono; são propostas minhas.

1. **Quem fica é o contato que é cliente** (ou o mais antigo); o outro é apagado de vez, com a fotografia guardada em `contact_merges`. Sem desfazer.
2. **Dois clientes no LaraTransfer ou duas conversas abertas: a união é recusada**, com a orientação do que fazer antes.
3. **A união não espera o LaraTransfer**: a correção vai em segundo plano, com novas tentativas, e a falha vira pendência visível.
4. **Se a observação não couber nos 255 caracteres do LaraTransfer, o telefone é trocado mesmo assim** e fica a pendência só da observação.
5. **Trocar o telefone de um cliente pelo formulário de Contatos passa a pedir a mesma permissão** e a corrigir o LaraTransfer; hoje qualquer pessoa troca e a sincronização desfaz na madrugada.
6. **Dá para registrar um segundo número sem união** ("Acrescentar número"), só com a permissão.
7. **A Bela consulta o LaraTransfer também pelos outros números** do contato.
8. **Aceite de ofertas na união: recusa de um dos dois vale para o contato unido.**
9. Sem lista nem sino de contatos a unir nesta fase.
10. **Janela de 24 h a favor da segurança**: depois de unir ou trocar o telefone, mensagens vindas do outro número do cliente não reabrem a janela; no pior caso a equipe manda uma retomada a mais.
11. **Cliente recadastrado no LaraTransfer com o número novo** (dois clientes lá para a mesma pessoa): o Lara Atende mantém a união com o cliente antigo, mostra a pendência "O número já é de outro cliente no LaraTransfer" e espera a equipe unir os dois cadastros lá.
12. **Troca vinda do LaraTransfer espera a conversa aberta fechar**, para não fechar a janela de um atendimento em andamento.

## Deixado ao builder

- Nomes exatos de colunas auxiliares, índices e o formato do JSON de `contact_merges.absorbed`.
- Número de tentativas e esperas do job.
- Se o painel já usa notificação de banco do Filament, avisar quem uniu quando a correção falhar de vez; se não usa, só a pendência visível.
- Como o modal é montado (Action do Filament ou Livewire), seguindo o que o painel do cliente já faz.
- A ordem de travas para não haver deadlock entre união e mensagem chegando (a entrada usa `pg_advisory_xact_lock` pelo telefone; a união deve pegar as travas dos dois telefones na mesma convenção).
