# Base de Contatos — Design (fase 8: importação do JetSales, UF e proteção da lista)

Data: 2026-11-10
Stack: a do projeto (Laravel 13, Filament 5, Livewire 4, Pest 4, Larastan 7, PostgreSQL). Leitura de `.xlsx` pelo `openspout/openspout`, que já está no `vendor/` como dependência do Filament.
Base: fases 1 a 7 na `main`. Produção na VPS CloudPrime ainda **em teste, sem uso público** (dono, 2026-11-10).

> **Estado:** aprovada pelo dono em 2026-11-10 (brainstorm e revisão de construtor no mesmo dia). Plano em `docs/superpowers/plans/2026-11-10-base-de-contatos.md`. Implementada em `feature/base-de-contatos`, mergeada na `dev` e na `main` e em produção em 2026-11-10; o dono rodou a importação no mesmo dia (modo de teste igual ao esperado; 12.913 criados e 4 enriquecidos, 12.917 contatos com origem JetSales).

## Objetivo

A lista de leads é o principal ativo da Seu Transfer. Hoje ela mora no JetSales (12.946 contatos desde 2023), que será desligado. Esta fase traz essa lista para o Lara Atende, completa e protegida, e deixa cada contato pronto para receber, na fase seguinte, as mensagens antigas do JetSales ("mensagem legado").

Três entregas:

1. **Importação** dos contatos exportados do JetSales, por um comando que o dono roda na VPS.
2. **Contato mais rico**: e-mail, UF (pelo DDD), origem e data em que virou lead. A tela de Contatos ganha colunas, filtros e busca.
3. **Proteção da lista**: excluir manda para uma lixeira recuperável, sem exclusão em massa.

## Fora de escopo

- **Mensagens legado** do JetSales. Fase seguinte. Elas aparecerão no mesmo esquema das conversas anteriores do contato (histórico no Chat), com o rótulo "mensagem legado". Esta fase só garante o elo: o código do contato no JetSales e a linha original guardados.
- **Tags, Status de lead e Responsável** como campos e telas. A equipe usa Tags e Status, mas eles terão fase própria. Agora ficam só guardados na linha original do JetSales (`jetsales_data`).
- País dos contatos do exterior. Aparecem como "Exterior".
- Exportar a lista em planilha.
- Importar pela tela (upload). A importação é por comando.
- Foto do contato, Empresa, Funil, Departamento, Bloqueios do JetSales.
- Excluir definitivamente pela tela (esvaziar a lixeira).

## Decisões já tomadas

### Do dono (2026-11-10)

1. **Importar os contatos agora**; as mensagens do JetSales vêm depois, como "mensagem legado", no mesmo esquema das mensagens anteriores.
2. **Tags e Status são usados**, mas serão implementados numa fase própria.
3. **Coluna UF** para identificar os leads por estado.
4. **A UF sai sempre do DDD do telefone.** Não é editável; muda só se o telefone mudar.
5. Produção ainda em teste, sem uso público: pode receber migration e importação sem janela de manutenção.

### Minhas, para o dono derrubar se não for isso

1. **O que vem do JetSales:** número (→ telefone canônico), nome, e-mail válido, data de criação e o id do JetSales. A linha inteira (todas as colunas, como vieram) fica em `jetsales_data`, para Tags, Status e Responsável virarem campo depois sem reimportar.
2. **Nome:** usa a coluna `name` se for útil; senão `pushname` se for útil; senão o telefone formatado (`PhoneNormalizer::format`), como já faz a entrada pelo WhatsApp. "Útil" = tem ao menos uma letra (Unicode), não é só dígitos e não é igual ao número. Na planilha, 3.885 contatos têm `name` igual ao número e ~4.000 ficam sem nome útil.
3. **Nome provisório é trocado depois:** um contato cujo nome é provisório (igual ao telefone formatado ou ao telefone canônico) passa a ter o nome do perfil do WhatsApp quando manda mensagem e o perfil traz nome. Vale para qualquer origem, não só JetSales. Nome que não é provisório nunca é trocado pela entrada do WhatsApp.
4. **E-mail:** só entra se passar em `filter_var(..., FILTER_VALIDATE_EMAIL)` depois de `trim` e minúsculas (1.183 dos 1.542 preenchidos). Inválido fica só em `jetsales_data`. Não é único: famílias dividem e-mail.
5. **"Criado em" = desde quando é lead.** Para importados, `created_at` recebe o `createdAt` do JetSales. É serial do Excel em UTC (conferido: `45502.52015` = 29/07/2024 12:29 UTC, que o JetSales mostra como 09:29 em Brasília). O app está em UTC.
6. **Origem** (`source`): `whatsapp` (criado pela entrada da Meta), `manual` (formulário de contato ou de conversa), `jetsales` (importação) e `simulation` (contatos do Simulador, que já são invisíveis). Não é editável.
7. **UF** gravada na coluna `uf` (2 letras), calculada a partir do DDD sempre que o telefone é gravado. Telefone de fora do Brasil fica com `uf` nulo e aparece como "Exterior". DDD que não existe também fica nulo e aparece como "—". A tabela DDD→UF fica numa classe de suporte (`App\Support\BrazilianStates`), com os 67 DDDs atuais.
8. **Telefone que já existe no Lara Atende** (lead que escreveu no número novo antes da importação): o contato é **enriquecido**, não duplicado. Recebe `jetsales_id` e `jetsales_data`; recebe o e-mail se não tiver; `created_at` fica com a data mais antiga das duas; `source` passa a `jetsales`, porque é a origem mais antiga; o nome só é trocado se o atual for provisório e o do JetSales for útil.
9. **Duas linhas do JetSales com o mesmo telefone canônico** (1 caso na planilha: o mesmo número com e sem o 9º dígito) viram um contato só. `jetsales_id` fica com o da linha mais antiga e `jetsales_data` guarda **a lista** das linhas originais (sempre uma lista, mesmo com uma linha só), para a fase das mensagens achar o contato por qualquer um dos ids.
10. **Pulados:** grupos (`isGroup = 1`, 17 linhas) e telefones que o `PhoneNormalizer` recusa (11 linhas). Não entram; aparecem no relatório final com o motivo.
11. **Rodar de novo não duplica nem atropela:** a busca é pelo `jetsales_id` e, depois, pelo telefone canônico. Numa segunda rodada, o contato já importado só tem `jetsales_data` atualizado, **mesclando pelo `id` do JetSales**: linha com id já guardado é substituída pela nova, linha com id novo é acrescentada, e nenhuma linha é removida (as mensagens legado podem apontar para qualquer um desses ids). Nome e e-mail editados no Lara Atende ficam como estão.
12. **Comando:** `php artisan contacts:import-jetsales {arquivo} {--dry-run}`. Lê o `.xlsx` exportado do JetSales pelos **nomes das colunas** do cabeçalho (`id`, `name`, `number`, `email`, `pushname`, `isGroup`, `createdAt`, mais as outras guardadas como vierem) e falha com mensagem clara se faltar uma das colunas usadas. `--dry-run` lê, decide e mostra o relatório sem gravar nada. Relatório: lidos, criados, enriquecidos, já importados, pulados por motivo (com a lista de números) e e-mails descartados. Grava em lotes (ex.: 500 por transação). Não dispara aviso em tempo real: contato não é observado, e nenhuma conversa é criada.
13. **Qual planilha:** `contatos-todos-desde-2023.xlsx`, que contém a de 2026 inteira. O arquivo é copiado pelo dono para a VPS fora do repositório e apagado depois. **Dados reais nunca entram no repositório**; os testes montam um `.xlsx` com dados inventados.
14. **Lixeira (soft delete):** `Contact` usa `SoftDeletes`. Excluir manda para a lixeira; conversas e mensagens ficam no banco. A ação de excluir em massa sai da tabela de Contatos; sobra a exclusão de um por vez, na edição. Na tabela há o filtro "Lixeira" (padrão do Filament: sem, com, só excluídos) e a ação "Restaurar". Excluir e restaurar exigem a permissão `DeleteRecords`, como hoje. Ninguém exclui definitivamente pela tela.
15. **Regras da lixeira:**
    - Contato com conversa aberta não pode ser excluído (mensagem: "Feche a conversa antes de excluir o contato").
    - `Conversation::contact()` passa a carregar também contatos na lixeira, para histórico, Resource de Conversas e API não quebrarem.
    - Mensagem do WhatsApp de um telefone que está na lixeira **restaura** o contato e segue normalmente (o lead voltou).
    - `CanonicalPhone` (formulários): telefone de um contato na lixeira dá o erro "Este telefone é de um contato na lixeira; restaure-o".
    - Importação que encontra o telefone na lixeira enriquece o contato e o mantém na lixeira (alguém o excluiu de propósito); o relatório conta "na lixeira".
    - **Contato na lixeira nunca tem conversa aberta.** `OpenConversation` ganha a pré-condição: contato na lixeira lança `ConversationActionNotAllowed` ("Restaure o contato antes de abrir uma conversa"). Isso cobre "Reabrir" no Resource de Conversas e o formulário de nova conversa, cujo seletor de contato também não lista a lixeira. A entrada do WhatsApp restaura o contato **antes** de abrir a conversa, então não esbarra na regra.
    - `Contact::findByPhone` continua ignorando a lixeira (simulador, busca do simulador e histórico real da simulação seguem iguais: contato excluído é como se não existisse). Uma variante nova, `findByPhoneWithTrashed`, é usada só pela entrada do WhatsApp, pelo `CanonicalPhone` e pela importação.
16. **Contatos já existentes** (os criados no teste em produção e os do `DemoSeeder`): a migration preenche `uf` pelo telefone e `source` (`simulation` para `is_simulation = true`; `whatsapp` para quem tem ao menos uma mensagem `inbound` vinda da Meta, isto é, com `wamid`; `manual` para o resto). É uma migration de dados que corre com o `migrate` para frente; em produção, quem roda é o dono.

## Modelo de dados

Migration nova em `contacts`:

| coluna | tipo | observação |
|---|---|---|
| `email` | string(255), nulo | e-mail válido, minúsculo |
| `uf` | char(2), nulo, índice | calculado pelo DDD; nulo para exterior e DDD inexistente |
| `source` | string(20), não nulo, índice | enum `App\Enums\ContactSource`; default `manual` só para a migration |
| `jetsales_id` | bigint, nulo, único | id do JetSales (da linha mais antiga, ver decisão 9) |
| `jetsales_data` | jsonb, nulo | lista das linhas originais do JetSales, coluna → valor como vieram |
| `deleted_at` | timestamp, nulo | soft delete |

`phone` continua único (o índice cobre também os da lixeira; por isso as regras da decisão 15).

Model `Contact`: novos `@property`, `#[Fillable]` com `email`, `source`, `jetsales_id`, `jetsales_data`; casts `source` → `ContactSource`, `jetsales_data` → `array`; `uf` não é fillable: é gravado pelo próprio model quando o telefone muda. `findByPhone` passa a ter uma variante que inclui a lixeira (para a entrada do WhatsApp, o formulário e a importação).

Todo lugar que cria contato passa a informar `source`: `ReceiveWhatsappMessage` (`whatsapp`), `CreateContact` e `CreateConversation` (`manual`), `StartSimulation` (`simulation`), `DemoSeeder` e `ContactFactory` (`manual` por padrão, com estados para as outras).

## Telas

**Contatos (lista):**

- Colunas: Nome, Telefone (formatado), UF ("Exterior" quando o telefone não é `+55`, "—" quando nulo), E-mail, Origem (rótulo em português), Criado em (dd/mm/aaaa), Conversas.
- Ordem padrão: Criado em, mais recente primeiro.
- Busca: nome, telefone e e-mail.
- Filtros: UF (várias, com a opção "Exterior"), Origem, Criado de / até, Lixeira.
- Ações: editar; restaurar (na lixeira). Sem ação em massa de exclusão.

**Contato (formulário):** ganha E-mail (opcional, validado). UF, Origem e Criado em aparecem só para leitura na edição.

## Testes (Feature, Pest, factories)

- `BrazilianStates`: DDD de cada região → UF certa; DDD inexistente → nulo; telefone estrangeiro → nulo.
- `Contact`: gravar ou trocar o telefone recalcula a `uf`; `source` obrigatório.
- Importação (planilha montada no teste com dados inventados):
  - cria contato com telefone canônico, nome pela regra da decisão 2, e-mail válido, `created_at` do serial em UTC, `source = jetsales`, `jetsales_id`, `jetsales_data` em lista e `uf`;
  - número sem 9º dígito vira canônico; duas linhas do mesmo telefone viram um contato com as duas linhas em `jetsales_data`;
  - e-mail inválido não entra; grupo e telefone inválido são pulados e aparecem no relatório;
  - telefone que já existe é enriquecido sem trocar nome útil, nem e-mail existente, e fica com a data mais antiga;
  - segunda rodada não duplica e não sobrescreve nome/e-mail editados;
  - `--dry-run` não grava nada e mostra o mesmo relatório;
  - cabeçalho sem coluna obrigatória falha com mensagem;
  - contato na lixeira é enriquecido e continua na lixeira.
- `ReceiveWhatsappMessage`: nome provisório trocado pelo perfil; nome útil mantido; contato na lixeira restaurado; contato novo com `source = whatsapp` e `uf`.
- `OpenConversation` (e por ela `ReopenConversation`) recusa contato na lixeira; o seletor de nova conversa não lista contatos da lixeira; segunda importação mescla `jetsales_data` por id sem remover linhas.
- Lixeira: excluir manda para a lixeira; com conversa aberta, recusa; restaurar; sem permissão, nem exclui nem restaura; conversa fechada de contato na lixeira continua abrindo no Resource de Conversas e no histórico; `CanonicalPhone` recusa telefone da lixeira com a mensagem certa.
- Tela de Contatos: colunas, busca por e-mail, filtros de UF (incluindo "Exterior"), Origem e período; sem ação de exclusão em massa.
- Migration de dados: `uf` e `source` preenchidos nos contatos existentes pela regra da decisão 16.

## Critérios de conclusão

- Os três portões verdes (suíte, PHPStan nível 7 sem ignores, Pint).
- `--dry-run` com a planilha real, rodado pelo dono localmente, bate com a análise de 2026-11-10: ~12.917 contatos aceitos, 1 colisão do 9º dígito, 17 grupos e 11 telefones inválidos pulados, 1.183 e-mails válidos.
- Comando de produção escrito e entregue ao dono, junto com o passo a passo (copiar a planilha, `--dry-run`, rodar, apagar o arquivo); nunca executado pelo Claude Code.

## Deixado para quem constrói

- Nome exato das classes da importação (sugestão: `App\Actions\Contacts\ImportJetSalesContacts` chamada pelo comando, para a regra não ficar no comando) e do leitor de planilha.
- Formato visual do relatório no terminal.
- Tamanho do lote.
