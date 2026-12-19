# Produto SaaS, fase 0 (Fundação): descrição para o `/plan` do bc-harness

Este arquivo é a entrada do `/plan` no **repositório novo**. O contexto do produto está em `2026-12-18-produto-saas-roteiro-design.md` (copiar os dois para o repositório novo, em `docs/`).

## Antes do `/plan` (o dono faz, uma vez)

1. Criar o repositório novo, vazio, com o nome do produto.
2. Levar para ele o código do Lara Atende **sem o histórico de git** e sem arquivos locais (`.env`, `vendor`, `node_modules`), a partir da `main` deste repositório. De dentro da pasta do Lara Atende:

   ```bash
   mkdir ../NOME-DO-PRODUTO
   git archive main | tar -x -C ../NOME-DO-PRODUTO
   cd ../NOME-DO-PRODUTO
   git init -b main
   git add -A
   git commit -m "chore: starting point copied from Lara Atende"
   ```

3. Criar o `.env` local a partir do `.env.example`, **com outro nome de banco e sem nenhuma chave real** (Meta, IA, n8n, S3, LaraTransfer), e subir o Sail. O banco local do produto novo nunca recebe dado da Seu Transfer.
4. Rodar a suíte uma vez para confirmar o ponto de partida verde.
5. Rodar o `/ai-context` do bc-harness, que documenta o código copiado e dá ao `/plan` a referência de arquitetura que ele exige.
6. Rodar `/plan` com a descrição abaixo.

## Descrição (colar no `/plan`)

> Este repositório é uma cópia do Lara Atende, sistema de atendimento ao cliente por WhatsApp feito sob medida para uma empresa de transfers (Seu Transfer). Ele vai virar um produto por assinatura para qualquer empresa. Nesta primeira fase, **remover tudo o que é particular da Seu Transfer e deixar o sistema rodando, com a suíte de testes verde, como um atendimento genérico de uma empresa só**. Nenhuma funcionalidade nova. Separação por empresa, configurações por empresa, cadastro e cobrança são fases posteriores e não entram aqui.
>
> **Remover por inteiro:**
>
> 1. **Integração com o LaraTransfer** (ERP da Seu Transfer): `app/Services/LaraTransfer`, a Action e o comando `SyncLaraTransferClients` e seu agendamento, o job `PushContactPhoneToLaraTransfer`, `LaraTransferPhoneNotes`, os enums `LaraTransferClientType` e `LaraTransferPhoneIssue`, a Action `RetryLaraTransferPhonePush`, as colunas `contacts.laratransfer_*`, os escopos `Contact::client()` e `recurringClient()`, a origem `laratransfer` dos e-mails, a consulta de contexto do cliente feita para a IA (`ContactContext` pelo LaraTransfer), o bloco `laratransfer` de `config/services.php` e todas as telas, filtros, avisos e testes ligados a isso (pendência de telefone, "Possível duplicado" vindo da sincronização, telefone de cliente travado, filtros Cliente / Tipo de cliente / Já viajou e os percentuais por tipo em Marketing → Público, colunas `CLIENTE`, `TIPO_CLIENTE` e `TRANSFERS` do CSV).
> 2. **JetSales e legado**: os comandos `ImportJetSalesContacts`, `ImportJetSalesLegacy` e `PromoteLegacyConversations`, `config/jetsales.php`, a coluna `conversations.is_legacy` e o escopo global `NotLegacy` (com `withLegacy()` e `legacyOnly()`), o Resource `LegacyConversations` e o menu Legado, a origem `jetsales` dos e-mails e dos contatos, `contacts.jetsales_data`, o uso do número do JetSales em `Contact::whatsappRecipient()`, e os testes e documentos correspondentes.
> 3. **Conteúdo da Seu Transfer**: os usuários fixos de `InitialContent` (ficam etapas, motivos, permissões e papéis de sistema; para desenvolvimento local, um usuário administrador de exemplo criado só pelo seeder em `APP_ENV=local`), nomes, e-mails, telefones, endereços e textos que citam "Seu Transfer", "transfer", "AppTransfer" ou "LaraTransfer" em código, testes, views, seeders e documentação.
> 4. **Regra do prefixo de telefone no nome dos modelos do WhatsApp** (existia porque a conta da Meta era dividida com outro sistema).
> 5. **Documentação particular**: `docs/estado.md`, `docs/ecossistema.md`, `docs/importacao-jetsales.md`, `docs/virada-jetsales.md`, `docs/pagamento-conta-whatsapp-antiga.md`, `docs/marketing-brevo.md` e o histórico de `docs/superpowers/` (specs e planos antigos), menos os dois documentos do produto SaaS. `docs/dominio.md`, `docs/api-n8n.md`, `docs/envio-whatsapp.md`, `docs/notas-e-times.md` e `docs/bela/` são reescritos sem as partes particulares.
>
> **Ajustar o que fica:**
>
> 6. **União de contatos**: a regra "fica o cliente do LaraTransfer, senão o de menor id" vira "fica o de menor id"; a recusa "os dois são clientes" deixa de existir. Outros números, troca de telefone, `contact_merges`, nota `phone_alert` e o corte da janela continuam como estão.
> 7. **Marketing → Público**: continua com os filtros E-mail, UF, Conversou aqui e Origem, o widget com Contatos e Contatos com e-mail, e a exportação em CSV com as colunas `EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE`.
> 8. **A IA de pré-atendimento continua existindo**, mas neutra: o nome visível da IA vem sempre da configuração (`services.n8n.ai_name`), nunca escrito "Bela" em rótulo, mensagem, e-mail ou evento; o padrão da configuração passa a ser "Assistente". O prompt em `docs/` vira um modelo genérico (qualificar o lead e entregar à equipe), sem regras de preço, vaga e reserva de transfer e sem o passo de reserva no fluxo; os marcadores de corte `## Dados desta conversa` e `## Conhecimento ensinado pela equipe` continuam aparecendo uma vez só. Identificadores de código com "Bela" (classes, comandos `bela:*`, chaves de configuração) são renomeados para "Ai"/`ai:*`.
> 9. **Nome do sistema**: nome do aplicativo, título do painel, pasta raiz do disco `s3` e textos passam a usar o nome do produto vindo de `config('app.name')`; nada escrito "Lara Atende".
> 10. **Migrations**: consolidar num esquema inicial limpo, sem as colunas e tabelas removidas e sem migrations de dados da Seu Transfer. Este repositório ainda não tem banco em produção. **Defeito conhecido do ponto de partida:** num banco vazio, `migrate` falha em `2026_10_16_200100_insert_initial_content` (`column "notify_scope" of relation "users" does not exist`), porque essa migration chama o `InitialContent::install()` de hoje contra o esquema daquela data, antes das migrations que acrescentam colunas a `users`. O esquema consolidado resolve: o conteúdo inicial é instalado depois de todas as tabelas e colunas existirem.
> 11. **`CLAUDE.md` e `AGENTS.md`**: o `CLAUDE.md` copiado descreve o Lara Atende e as regras daquele repositório; é substituído pelo que o `/ai-context` gera, mantendo só os padrões técnicos que continuam valendo (Actions como contrato, policies por permissão, telefone canônico, horário por `LocalTime`, tempo real pelos observers, um corte de layout em `lg`, upload com `preventFilePathTampering`, regra das aspas duplas no `x-data` do campo).
>
> **Não mudar:** quadro por etapas e por time, Chat (notas, mensagens rápidas, emoji, citação, contato de agenda, preview de PDF, áudio, anexos), transferência e fechamento, contatos (outros números, união, e-mails com alertas, lixeira), papéis e permissões, tempo real, layout de celular, números, modelos, janela por número e retomada, Conhecimento, Simulador, vigia de "sem resposta" e sino, a API `integrations/*` usada pelo n8n. O comportamento dessas partes e os testes que as cobrem ficam iguais, salvo onde citavam o que foi removido.
>
> **Critérios de aceite:**
>
> - A suíte de testes passa inteira; PHPStan nível 7 sem erros, sem ignores nem baseline; Pint limpo; `npm run build` conclui.
> - `grep -ri` por `laratransfer`, `jetsales`, `legacy`, `is_legacy`, `seu transfer`, `apptransfer`, `lara atende` e `bela` em `app`, `config`, `database`, `resources`, `routes`, `tests` e `docs` não encontra nada (fora dos dois documentos do produto SaaS, que contam a origem).
> - Num banco novo, `migrate` cria o esquema e o conteúdo inicial sem nenhum usuário fixo; com `APP_ENV=local` o seeder cria o administrador de exemplo, e ele entra no painel, vê o quadro, abre o Chat e a página Marketing → Público sem erro.
> - Nenhum teste foi apagado só para a suíte passar: sai o teste do que foi removido; o teste do que ficou é ajustado e continua provando o mesmo comportamento.
> - Nenhum dado real (CPF, telefone, e-mail, endereço, link, chave) no repositório.

## Depois do `/plan`

O `/plan` gera `SPEC.md`, `PLAN.md` e `PHASES.md` em `.spec/features/<slug>/`, com as aprovações do dono no caminho. A execução é pelo `ralph.sh` com o `PHASES.md`, como a documentação do bc-harness descreve.
