# Pagamento da conta do número antigo (aberta em 2026-11-12, resolvida em 2026-11-13)

> ✅ **Resolvido em 2026-11-13 pelo caminho B, a troca de moeda da conta.** O número antigo voltou a enviar modelo, texto livre e a resposta da Bela, cobrado em Real no cartão do dono. O resto deste documento fica como registro do problema e dos caminhos estudados.
>
> **O que foi feito** (comandos rodados pelo dono na VPS, com `php artisan tinker --execute`):
>
> 1. `POST /1246891967119554/set_payment_method_migration_intent` com `currency: BRL`. A Meta devolveu a migração `1432539452379987` e criou uma conta de mensagens nova, em Real, com o mesmo nome: **`transferapiofc`, id `29412633885094248`**.
> 2. `GET /1432539452379987` até `READY_TO_COMPLETE`. Conferido na conta nova: os modelos `11989923806_retomada_atendimento` e `11989923806_contato_basico` copiados e aprovados (com ids novos) e o aplicativo "AppTransfer + Lara Atende" assinado.
> 3. O dono cadastrou o MasterCard final 1379 na conta nova, pela tela (Contas de mensagens → a `transferapiofc` em BRL → Configurações de pagamento).
> 4. `POST /1432539452379987/resume_migration` → `COMPLETED`. A conta nova passou a ser a de cobrança do número; a antiga (`1246891967119554`, em rupia) não envia mais e fica no portfólio só como histórico.
>
> **O que não mudou:** o número (id `747357078452554`), o webhook do número (o da Bela), o cadastro no painel, o n8n e o código. Não houve deploy nem intervalo sem receber.
>
> **Conferido depois:** dois modelos e cinco textos livres pelo número antigo entregues (execuções do workflow `Lara-Atende-Bela`); o erro `131042` não apareceu mais. Um contato de teste falhou com `131026` ("Message undeliverable"), que é do aparelho de quem recebe (celular com controle parental), não da conta.
>
> **Por que não o caminho D** (levar o número para a conta "AppTransfer Driver"): o portfólio já está no **novo modelo de contas da Meta** (2026-10), em que "Conta do WhatsApp" é o número e "Conta de mensagens" guarda modelos, cobrança e assinatura do webhook. Nele a migração de número com código por SMS não existe mais; números do mesmo portfólio se agrupam pela tela (Contas do WhatsApp → aba Linked WhatsApp accounts), mas a Meta recusa ligar um número que tem conta de mensagens própria, e recusa apontar a `transferapiofc` para outro número do portfólio ("PMA ownership conflict with BP"). O chip perdido deixou de importar.
>
> **Cuidados que ficam:** há duas contas de mensagens chamadas `transferapiofc`; a que vale é a de id `29412633885094248` (BRL). Modelo novo do número antigo se cria nela. **Nunca** usar "Remover do portfólio empresarial" na conta do WhatsApp do número: tira o número do portfólio. Documentação: `https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing/change-billing-currency` e `https://developers.facebook.com/documentation/business-messaging/whatsapp/account-model-evolution/`.

Resume o que se sabia, o que faltava decidir e os caminhos. A história completa da virada está no topo de `docs/virada-jetsales.md`.

## O problema

Desde a virada do JetSales (2026-11-12), a conta de mensagens **`transferapiofc`** (id `1246891967119554`), dona do número antigo **+55 11 98992-3806** (id `747357078452554`, "Principal" no painel, número padrão), está **sem forma de pagamento**.

- **Funciona:** receber mensagens.
- **Não funciona: nenhum envio pelo número antigo**, nem modelo, nem texto livre dentro da janela, nem a resposta da Bela. A Meta aceita a chamada e depois avisa a falha com o erro `131042` ("Business eligibility payment issue"); no painel aparece "Problema de pagamento na conta do WhatsApp". Conferido em 2026-11-12 à noite: de 12 respostas da Bela pelo número antigo, só as 3 enviadas ao celular do dono foram entregues (motivo da exceção não apurado; a conversa dele com o número começou de manhã, ainda com a linha de crédito da Gupshup).
- **A falha da Bela é silenciosa:** a mensagem da IA aparece no painel como se tivesse saído, porque mensagem da IA não tem situação de entrega. Até isso ser corrigido, toda conversa que entra pelo número antigo precisa de uma pessoa.
- **Saída provisória:** responder por modelo pelo número Campanhas ("Enviar mensagem de retomada" fora da janela; "Responder por outro número" com a janela aberta). A conversa passa a acontecer pelo Campanhas.

## O que foi apurado (fatos conferidos em 2026-11-11 e 12)

| Fato | Como foi conferido |
|---|---|
| A conta era paga por uma linha de crédito alocada pela Gupshup (parceira do JetSales) | tela Cobrança e pagamentos → Contas de mensagens |
| Com a Gupshup como parceira, a Meta recusava todo envio do nosso aplicativo (erro 10, subcódigo 2593181) | execução do workflow da Bela e envio pelo painel |
| O dono removeu a Gupshup (Contas de mensagens → `transferapiofc` → Parceiros → Remover acesso); a linha de crédito saiu junto e o envio passou a funcionar | envio de teste pela VPS, painel e Bela |
| A moeda da conta `transferapiofc` é **INR** (rupia); a da "AppTransfer Driver" (`2091537191724646`) é **BRL** | `GET /{conta}?fields=currency` |
| A janela "Adicionar forma de pagamento" da conta oferece 15 moedas e **não tem Real brasileiro**; avisa que localização e moeda não mudam depois | print do dono |
| O portfólio Seu Transfer tem o MasterCard final 1379 disponível para todas as contas; a "AppTransfer Driver" já o usa | tela Formas de pagamento |
| Ao remover a Gupshup, a Meta avisou: "Talvez você fique sem acesso para enviar mensagens até 1 de dez de 2026" | print do dono; significado exato não apurado, mas é coerente com o que se viu depois: sem forma de pagamento, os envios falham |
| O token de produção não tem `business_management`; campos de cobrança da conta (`primary_funding_id` e afins) exigem ser parceiro da Meta e voltam erro | leituras pela VPS |

## O que não se sabe

- ~~Se a Meta aceita o cartão brasileiro com a conta em rupia.~~ **Não aceita:** em 2026-11-12 o dono tentou o MasterCard em rupia e em dólar e foi recusado nas duas. Falta conferir se o cartão tem compras internacionais liberadas, ou tentar outro.
- Se escolher outra moeda na janela (por exemplo, dólar) é permitido para uma conta que já está em INR, e se é isso que dispara o bloqueio "até 1 de dezembro".
- ~~Se um modelo enviado agora falha com erro de pagamento.~~ Falha com `131042`, como todo o resto (ver "O problema").
- Como o suporte do JetSales/Gupshup orienta clientes brasileiros que saem (o dono ficou de perguntar).

## Caminhos

### A. Cartão em rupia agora

Na janela "Adicionar forma de pagamento" da `transferapiofc`: País Brasil, Moeda **Rupia indiana** (a que a conta já tem), fuso São Paulo; depois o MasterCard.

- A favor: não muda a moeda da conta, deve liberar os modelos na hora. O volume é pequeno.
- Contra: fatura em rupia no cartão (câmbio e IOF) até a migração para Real; não confirmado que a Meta aceita.

### B. Migrar a conta para Real

A Meta cobra em Real contas criadas em BRL desde julho de 2026, e tem um procedimento para trocar a moeda de uma conta existente, a *Currency Migration API*, que clona a conta de mensagens e mantém os números. Pelo que a documentação diz (lida em 2026-11-12, **nunca executado aqui**):

1. `POST /{id da conta}/set_payment_method_migration_intent` com `currency` (a moeda de destino). Devolve `migration_id` e `migration_status`.
2. `GET /{migration_id}` até o estado `READY_TO_COMPLETE`.
3. Na conta clonada, conferir modelos, aplicativo instalado e usuários, e **adicionar o cartão à mão no Business Manager** (cartão não entra pela API). Enviar uma mensagem de teste.
4. `POST /{migration_id}/resume_migration`. A conta nova vira a de cobrança; a antiga deixa de enviar.

O token precisa de `whatsapp_business_management` e `whatsapp_business_messaging` (o de produção tem) e de acesso de administrador à conta de origem. Pontos a conferir antes de propor os comandos: se BRL é aceito como destino para esta conta; o que muda no nosso lado (o id da conta muda, o do número não; a assinatura do aplicativo e o webhook do número precisam ser conferidos na conta nova; os modelos `11989923806_…` precisam existir e estar aprovados nela); quanto tempo o número fica sem enviar.

Documentação: `https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing/change-billing-currency`

### D. Migrar o número para a conta "AppTransfer Driver" (preferência do dono, 2026-11-12)

Ideia do dono: tirar o número antigo da conta `transferapiofc` (criada pela Gupshup, em rupia) e levá-lo para a conta "AppTransfer Driver" (`2091537191724646`), que é dele, cobra em Real no cartão e é onde o aplicativo "AppTransfer + Lara Atende" já envia sem problema. Resolve o pagamento e elimina o que sobrou da Gupshup.

O caminho certo é a **migração de número entre contas** da Meta, não apagar o número da conta antiga e cadastrá-lo de novo (apagar perde o nome de exibição aprovado, a classificação de qualidade e o limite de mensagens). Pelo que a documentação da Meta diz (lida em 2026-11-12, **nunca executado aqui**):

1. `POST /{id da conta de destino}/phone_numbers` com `cc`, `phone_number` e `migrate_phone_number=true`. Devolve o id do número na conta de destino.
2. Pedir o código de verificação (`request_code`, por SMS ou ligação) e confirmá-lo (`verify_code`).
3. Registrar o número na conta de destino (`register`, com um PIN). Só aqui a conta antiga deixa de valer; até então ela continua enviando e recebendo.

O número mantém nome de exibição, classificação de qualidade, limite de mensagens e os modelos aprovados (que são copiados). O histórico de mensagens não migra, o que não importa aqui: ele está no Lara Atende.

**Pré-requisitos a confirmar com o dono:**

- **Receber SMS ou ligação no +55 11 98992-3806.** Sem a linha em mãos, a migração não passa do passo 2. **Em 2026-11-12 o dono informou que perdeu o chip dessa linha.** O caminho D fica bloqueado até ele tirar a segunda via do chip na operadora (mesmo número). Vale conferir com a operadora, de qualquer forma, se a linha continua ativa e no nome da empresa: linha cancelada pode ser entregue a outra pessoa.
- **Verificação em duas etapas desligada** no número de origem (Gerenciador do WhatsApp → Números de telefone → o número → Verificação em duas etapas). Se a Gupshup definiu um PIN, o dono desliga pela tela, como administrador da conta.
- As duas contas estão no mesmo portfólio (Seu Transfer); guias de terceiros dizem que isso é exigido.

**O que muda do nosso lado, e precisa entrar no roteiro:**

- **O id do número pode mudar.** Conferir o que o passo 1 devolve; se for outro, atualizar "Id na Meta" do Principal em Números do WhatsApp, senão o painel recusa as mensagens.
- **Webhook do número.** A conta "AppTransfer Driver" já tem o aplicativo assinado, e o webhook do aplicativo é o do AppTransfer. Assim que o número for registrado nela, as mensagens vão para o AppTransfer até o webhook do número (o da Bela) ser gravado no id novo. Gravar e conferir **imediatamente** depois do registro.
- **Modelos.** Conferir na conta de destino se `11989923806_retomada_atendimento` e `11989923806_contato_basico` foram copiados e aprovados; se não, criar de novo. No painel, o cadastro dos modelos não muda (é por nome e número).
- **n8n:** nada; o workflow envia pelo número que o Lara Atende informa.
- Fazer num horário calmo e testar com "oi" e com um modelo, como na virada.

Antes de propor os comandos, ler a documentação passo a passo (ela descreve o caso de parceiros; conferir se vale igual para uma empresa migrando entre duas contas próprias) e escrever um roteiro com leituras primeiro.

### C. Seguir sem cartão por enquanto (escolha do dono em 2026-11-12)

O time responde quem escrever. Para retomar quem está fora da janela, usa o número **Campanhas** pela escolha de número na retomada (`docs/envio-whatsapp.md`, em produção depois do deploy da `main` 45e9777). O cliente recebe a retomada de um número que não conhece, e a conversa passa a acontecer por ele até o cliente escrever de novo para o antigo.

## Por onde seguir na próxima sessão

1. **O que o suporte do JetSales respondeu** sobre a cobrança de quem sai (rupia, migração).
2. **Um teste que tira a dúvida do bloqueio:** enviar um modelo `11989923806_retomada_atendimento` pelo painel para o celular do dono e ler o erro exato. Diz se o problema é só falta de pagamento.
3. Com isso, escolher o caminho. **A preferência do dono é o D** (migrar o número para a conta "AppTransfer Driver"); confirmar antes os pré-requisitos dele (linha para receber o código, verificação em duas etapas). A e B ficam como alternativas. Se for B, estudar a documentação da migração passo a passo e escrever os comandos em formato `php artisan tinker --execute` para o dono rodar na VPS, leitura primeiro, uma gravação por vez.
4. Depois de resolvido: reativar os modelos do Principal no painel (se foram desativados), e voltar a retomar pelo número antigo.

## Regras que valem aqui

- O Claude Code não acessa a Meta nem a VPS: escreve os comandos e confere as respostas que o dono colar.
- O token nunca é colado em conversa; os comandos usam `config("services.whatsapp.token")`.
- A escolha de moeda na janela de pagamento **não tem volta**: conferir os três campos antes de avançar.
- O webhook do aplicativo é do AppTransfer e não se mexe; o do número antigo é o da Bela, o mesmo do número Campanhas (aparece em `phone_number` na leitura de `webhook_configuration`).
