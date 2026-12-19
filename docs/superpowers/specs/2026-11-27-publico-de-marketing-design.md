# Público de marketing e clientes do LaraTransfer

Estado: implementada em 2026-11-27 na `feature/publico-de-marketing`, mergeada na `dev` e na `main` e enviada no mesmo dia (`main` 58a1d28); deploy dos dois repositórios pendente com o dono (LaraTransfer-V2 primeiro). A Parte 1 (LaraTransfer-V2, `feature/lara-atende-clients`) foi mergeada na `dev` e na `main` de lá e enviada em 2026-11-27 (`main` 5dde78c); deploy do LaraTransfer-V2 pendente com o dono.

## Objetivo

O dono quer fazer campanhas diferentes para **clientes** (quem tem cadastro no LaraTransfer) e para **não clientes**, e filtrar quem tem e quem não tem e-mail. Hoje o grupo Marketing tem só "Contatos sem e-mail" (nome estranho, lista de um caso só) e uma exportação da base inteira. O Lara Atende também não sabe quem é cliente: a consulta ao LaraTransfer é feita por telefone, uma vez por conversa, e fica gravada só na conversa (`contact_context`); os 12.917 contatos do JetSales e os clientes que nunca escreveram pelo WhatsApp ficam sem a informação.

Esta fase:

1. **Sincroniza os clientes do LaraTransfer todo dia.** O contato ganha a marca de cliente e a contagem de transfers. O cliente que ainda não existe aqui vira contato novo, com origem "LaraTransfer". Os e-mails do LaraTransfer entram na lista de e-mails do contato com a origem `laratransfer` (antecipa parte da "fase 2" da spec do micro cadastro).
2. **Troca "Contatos sem e-mail" por "Público"**, uma lista de contatos com filtros (e-mail, cliente, já viajou, UF, conversou aqui), e a **exportação passa a seguir o filtro**, com as colunas novas `CLIENTE` e `TRANSFERS`.

## Fora de escopo

- Envio da lista ao Brevo pela API (continua a importação manual do CSV).
- Atualizar a marca de cliente em tempo real ao abrir conversa (`ContactContext`); a sincronização diária basta.
- Mostrar "cliente" no Chat, no quadro ou no painel do cliente.
- Trazer do LaraTransfer CPF, aniversário, gênero, endereço ou qualquer valor/pagamento.
- Escrever no LaraTransfer (a ligação é só leitura).
- Bounce, SMS, cupom (como na fase 1).

## Decisões já tomadas (dono, 2026-11-27)

1. A informação de cliente vem de **sincronização com o LaraTransfer** (não só das consultas que já existem por conversa).
2. **Cliente = tem cadastro no LaraTransfer.** A contagem de transfers (não cancelados) fica guardada e vira o filtro "Já viajou" (≥ 1).
3. **Cliente do LaraTransfer que não existe aqui vira contato novo** (origem LaraTransfer): aparece em Contatos e no Público, não abre conversa nem vai ao quadro.
4. **Tela "Público" com filtros, e a exportação segue o filtro** (opção A). O CSV leva também `CLIENTE` e `TRANSFERS`, para quem preferir segmentar no Brevo.
5. **O tipo de cliente do LaraTransfer vem junto e vira filtro** (Pessoa Física, Pessoa Jurídica, Parceiro B2B, Internacional): os parceiros B2B são clientes, mas a campanha pode tirá-los pelo filtro.

## Abordagens consideradas

- **Só o que já existe** (`contact_context` das conversas): sem mexer no LaraTransfer, mas a base quase inteira ficaria "não cliente" sem ser. Descartada pelo dono.
- **Sincronizar só quem já existe aqui**: mais simples, mas a lista de clientes ficaria menor que a real. Descartada pelo dono.
- **Sincronizar e criar os que faltam** (escolhida).
- Tela: **lista com filtros e exportação que segue o filtro** (escolhida) contra **um CSV só com a coluna CLIENTE e segmentação no Brevo**. A escolhida faz as duas coisas: filtra aqui e leva as colunas.

## Parte 1 — LaraTransfer-V2: rota da lista de clientes

Repositório `~/Projects/LaraTransfer-V2`, branch `feature/lara-atende-clients` a partir da `dev` de lá, mesmas regras de git (sem merge/push sem o dono).

- `GET /api/lara-atende/clients?page=N`, com o mesmo middleware das rotas de cliente (`auth:sanctum`, `throttle:clients`, sem o `throttle:api`), usada com o token de integração que o Lara Atende já tem (`LARATRANSFER_API_TOKEN`).
- Rota nova, não mudar `GET /api/clients` (é o contrato do espelho do AppTransfer).
- Página de 500, ordem por `id`. Resposta:

```json
{
  "data": [
    {"id": 12, "name": "Fulano de Tal", "phone_number": "(11) 90000-0000", "email": "fulano@example.com",
     "city": "São Paulo", "state": "SP", "client_type": "PF", "transfers_count": 3}
  ],
  "current_page": 1,
  "last_page": 4,
  "total": 1873
}
```

- `transfers_count` conta os transfers não cancelados (`TransferSituationEnum::Cancelled` fora), por `withCount`, sem N+1 — a mesma regra do `ClientTransfersController`.
- `client_type` é o valor do `ClientTypeEnum` de lá (`PF`, `PJ`, `PARTNERS`, `INTERNATIONAL`) ou nulo.
- Todos os clientes, de qualquer tipo, ativos ou não (`status` não filtra; decisão 2: ter cadastro basta).
- Nada de CPF, aniversário, gênero, observação, valor ou pagamento.
- Testes Feature: sem token 401; paginação; contagem sem cancelados; campos proibidos ausentes.

## Parte 2 — Lara Atende: sincronização

### Modelo de dados

Migration em `contacts`:

| coluna | tipo | sentido |
|---|---|---|
| `laratransfer_client_id` | bigint nulo, único | id do cliente no LaraTransfer; **não nulo = é cliente** |
| `laratransfer_transfers` | int nulo | transfers não cancelados no LaraTransfer na última sincronização; nulo quando não é cliente |
| `laratransfer_client_type` | string nulo | enum `App\Enums\LaraTransferClientType` (`PF` "Pessoa Física", `PJ` "Pessoa Jurídica", `PARTNERS` "Parceiro B2B", `INTERNATIONAL` "Internacional"); nulo quando não é cliente ou o LaraTransfer não informou; valor desconhecido vira nulo |
| `laratransfer_synced_at` | timestamp nulo | quando a sincronização marcou o contato pela última vez |

`ContactSource` ganha `LaraTransfer = 'laratransfer'` (rótulo "LaraTransfer"). Escopos no `Contact`: `client()` (`laratransfer_client_id` não nulo), `notClient()`, `traveled()` (`laratransfer_transfers >= 1`). PHPDoc `@property` das três colunas.

### Cliente HTTP

`LaraTransferClient::clientsPage(int $page): ClientsPage` (lista de `{id, name, phone, email, city, uf, transfers}` já com telefone canônico pelo `PhoneNormalizer::key`, ou o telefone cru marcado inválido, mais `lastPage`/`total`), lança `LaraTransferUnavailable`. Implementação real, a "não configurada" (lança ou devolve vazio — o comando avisa "LaraTransfer não configurado" e sai sem mexer em nada) e o fake em `tests/Support/`. Tempo limite próprio maior que o da consulta da Bela (ex.: `LARATRANSFER_SYNC_TIMEOUT`, padrão 30 s); escolha do builder.

### Action `App\Actions\Contacts\SyncLaraTransferClients`

Chamada pelo comando `laratransfer:sync-clients` (agendado todo dia às 02:30 de São Paulo, `withoutOverlapping`, antes da varredura de e-mails das 03:00) e com `--dry-run` (conta tudo, não grava nada; mesmos números da rodada de verdade). Ao fim imprime e registra em log o resumo.

1. **Lê todas as páginas primeiro.** Se qualquer página falhar, para com erro (`report()`), **sem gravar nada**: a marca de cliente não pode sumir por uma falha de rede.
2. Para cada cliente do LaraTransfer:
   - Telefone que não normaliza: pula, conta em "telefone inválido".
   - Dois clientes com o mesmo telefone canônico: fica o de mais transfers (empate: menor id); o outro conta em "telefone repetido". (Chamada do Claude.)
   - Procura o contato real (`is_simulation = false`) pelo telefone canônico, **inclusive na lixeira**.
   - **Achou:** grava `laratransfer_client_id`, `laratransfer_transfers`, `laratransfer_client_type`, `laratransfer_synced_at`. Nome **não** muda. A UF que o telefone deu (DDD) prevalece: a do LaraTransfer só entra quando o contato está sem UF. Cidade só quando vazia. (Chamada do Claude.) Contato na lixeira: só a marca, nada de e-mail nem perfil (continua fora de tudo por estar na lixeira).
   - **Não achou:** cria o contato com `source = laratransfer`, nome, telefone (o mutator já dá a UF pelo DDD), cidade (até 120) e a marca; a UF do LaraTransfer só entra se o DDD não deu nenhuma. Nome vazio no LaraTransfer: usa o telefone formatado. (Chamada do Claude.)
   - **E-mail** (quando vier e for válido, pelos mesmos filtros de domínio ignorado de `config/marketing.php`): se o contato já tem esse endereço (ativo ou removido), não faz nada — removido continua removido. Se não tem, acrescenta à lista com origem `laratransfer`; vira principal só se o contato não tem principal. Se o endereço já está **ativo em outro contato**, não grava e conta em "e-mail em outro contato" — sem alerta e sem sino (seriam centenas de avisos de uma vez). (Chamada do Claude.)
3. **Quem deixou de ser cliente:** contato com `laratransfer_client_id` que não veio nesta rodada completa perde a marca (as quatro colunas voltam a nulo). O contato e os e-mails ficam.
4. Gravações em lotes com `DB::transaction` por lote; nenhum evento de tempo real (não é conversa). Não toca em conversa nenhuma.

O caminho do e-mail passa pela classe de apoio da lista de e-mails (`App\Support\ContactEmails`) ou por uma Action de `app/Actions/Contacts/`, para não duplicar regra; criar contato com `email` preenchido precisa sair com origem `laratransfer` na lista (hoje o hook `created` grava `manual` para tudo que não é JetSales — estender a regra para a origem LaraTransfer).

Resumo do comando: clientes lidos, contatos marcados, contatos criados, e-mails acrescentados, e-mails em outro contato, telefone inválido, telefone repetido, marcas retiradas.

**UF do LaraTransfer** (`state` é texto livre): aceita a sigla (`SP`, sem diferenciar maiúsculas) ou o nome do estado por extenso, sem diferenciar maiúsculas nem acentos ("São Paulo", "sao paulo"); qualquer outra coisa é ignorada. Gravada com `uf_is_manual` falso. (Chamada do Claude.)

Troca de telefone no LaraTransfer: o mesmo `laratransfer_client_id` pode passar para outro contato; a rodada libera o id do contato antigo antes de gravar no novo (restrição única).

### Primeira rodada em produção

O dono roda `laratransfer:sync-clients --dry-run` depois do deploy, confere os números e roda de verdade. O agendamento cuida das seguintes. Passo a passo em `docs/marketing-brevo.md`.

## Parte 3 — Lara Atende: tela Público e exportação

### Página

`App\Filament\Pages\ContactsWithoutEmail` vira `App\Filament\Pages\MarketingAudience` (ou renomeia; escolha do builder), menu **Marketing → Público**, slug `marketing/publico`. O endereço antigo `marketing/contatos-sem-email` redireciona para o novo com o filtro "Sem e-mail". Mesma permissão de hoje para ver (`viewAny` de Contact).

**Base da lista:** contatos reais fora da lixeira, sem "Não quer receber" (`marketing_consent` recusado). Ao contrário de hoje, **não exige conversa aqui** (clientes do LaraTransfer e contatos do JetSales entram); conversar aqui virou filtro.

**Colunas:** Nome, Telefone, E-mail (o principal; `+N` quando tem mais de um ativo), Cliente (o tipo, ex. "Pessoa Física", ou —), Transfers, UF, Última conversa (vazia para quem nunca conversou; legado e simulação não contam, como hoje).

**Filtros** (todos combináveis, nenhum ligado ao abrir):

| filtro | opções | regra |
|---|---|---|
| E-mail | Com e-mail / Sem e-mail | com = tem e-mail ativo; sem = não tem e-mail ativo **e** não tem alerta pendente no sino (`ContactEmail::pendingAlert`), como a lista antiga |
| Cliente | Clientes / Não clientes | escopos `client`/`notClient` |
| Tipo de cliente | várias: Pessoa Física, Pessoa Jurídica, Parceiro B2B, Internacional, Sem tipo | `laratransfer_client_type`; só clientes |
| Já viajou | Sim / Não | `traveled`; "Não" = cliente com 0 transfers |
| UF | várias | como em Contatos |
| Conversou aqui | últimos 30/90/365 dias, ou "já conversou", ou "nunca conversou" | mesma conta de atividade de hoje |
| Origem | WhatsApp, JetSales, LaraTransfer, Manual | `contacts.source` |

Busca por nome e telefone, como hoje. Ação "Abrir conversa" só aparece em quem tem conversa. Ordem padrão: última conversa, mais recente primeiro, quem nunca conversou no fim.

**Contadores no topo** (substituem/estendem o `ContactEmailCoverage`): total no filtro, com e-mail, clientes, clientes com e-mail. Seguem os filtros da tabela, como os contadores de Contatos.

### Exportação

- O botão "Exportar CSV" exporta **o que a tabela mostra com os filtros e a busca atuais**, todas as páginas. Mesma permissão (`exportContacts`). Ao clicar sem filtro nenhum, exporta a base inteira (o comportamento de hoje).
- Clientes do LaraTransfer que nunca conversaram aqui (consentimento "Não informado") entram na exportação como os contatos do JetSales entram hoje; só "Não quer receber" sai. (Chamada do Claude.)
- `MarketingEmailExport` passa a receber a consulta de contatos já filtrada (ou os ids) e mantém as regras de hoje: um endereço por linha, só e-mails ativos, endereço repetido sai uma vez **dentro do recorte exportado** (fica o do contato de menor id entre os filtrados; cada arquivo sai completo, e o mesmo endereço pode aparecer no de clientes e no de não clientes quando está ativo em dois contatos; chamada do Claude), sem simulação, lixeira nem "Não quer receber", `SMS` só na primeira linha do contato, proteção contra fórmula.
- Colunas: `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE;CLIENTE;TIPO_CLIENTE;TRANSFERS`. `CLIENTE` = `SIM` ou `NAO`; `TIPO_CLIENTE` = `PF`, `PJ`, `PARCEIRO`, `INTERNACIONAL` ou vazio; `TRANSFERS` = número, vazio para não cliente.
- Nome do arquivo com o dia e, quando houver filtro de cliente, o recorte: `emails-lara-atende-clientes-2026-11-27.csv`, `emails-lara-atende-nao-clientes-…`. (Chamada do Claude.)
- A rota `marketing.export-emails` atual: o builder decide se a exportação vira uma ação da página (download pelo Livewire com a consulta filtrada) ou a rota recebendo os filtros; a regra é a mesma nos dois casos, e a rota sem filtro continua dando a base inteira.

### Contatos (Cadastros)

A tela Contatos ganha os filtros "Cliente" e "Tipo de cliente" e a origem "LaraTransfer" no filtro de origem; nada mais.

## Testes

- LaraTransfer-V2: os da Parte 1.
- Sincronização (fake do cliente): marca contato existente com o tipo; tipo desconhecido vira nulo; UF por sigla e por nome, DDD prevalece; troca de telefone move o id; cria o que falta com origem e e-mail `laratransfer`; não muda nome; UF/cidade só quando vazias e UF manual preservada; contato na lixeira só marcado; e-mail removido não volta; e-mail ativo em outro contato não grava e não gera alerta; telefone inválido e repetido; quem sumiu perde a marca; falha numa página não grava nada; `--dry-run` não grava e dá os mesmos números; não configurado sai sem mexer.
- Público: cada filtro (inclusive tipo de cliente), a combinação cliente + com e-mail, "sem e-mail" sem quem tem alerta pendente, quem recusou fora, contato sem conversa aparece, redirecionamento do endereço antigo, permissão.
- Exportação: segue o filtro; colunas `CLIENTE`/`TIPO_CLIENTE`/`TRANSFERS`; repetido sai uma vez dentro do recorte; sem filtro = base inteira; regras antigas continuam (repetidos, SMS único, fórmula); permissão.

## Critérios de conclusão

- Três portões verdes nos dois repositórios.
- `docs/marketing-brevo.md` com a primeira rodada e como exportar as duas listas; `CLAUDE.md` (padrão "Cadastro do cliente e e-mails" e Marketing) e `docs/estado.md` atualizados.
- Revisão fresca do código antes de declarar pronto; parar no último commit local dos dois repositórios e perguntar ao dono sobre merge, push e deploy (o LaraTransfer-V2 vai para produção antes do Lara Atende).

## Deixado ao builder

Nome da classe da página; exportação como ação da página ou rota com filtros; forma exata do `ClientsPage`; tamanho dos lotes; tempo limite da sincronização; desenho dos contadores.
