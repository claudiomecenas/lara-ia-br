# Importação dos contatos do JetSales (passo a passo do dono)

Comando: `php artisan contacts:import-jetsales {arquivo} {--dry-run}`. Regras completas em `docs/superpowers/specs/2026-11-10-base-de-contatos-design.md` (decisões 8 a 13 e a lixeira).

Este passo a passo é para o **dono** rodar na VPS. O Claude Code não acessa produção.

## Antes de começar

- A planilha é `contatos-todos-desde-2023.xlsx`, exportada do JetSales (contém a de 2026 inteira).
- **A planilha tem dados reais: nunca entra no repositório**, nem em `storage/`, nem em pasta do projeto. Fica na pasta pessoal (home) do usuário da VPS, com permissão `600`, e é apagada no fim.
- O comando é **idempotente**: rodar de novo não duplica contato, não troca nome nem e-mail editados no Lara Atende e só mescla as linhas do JetSales pelo id. Se cair no meio (queda de conexão, erro), basta rodar de novo.
- Nada é avisado em tempo real (não toca conversas nem dispara som/notificação).

## 1. Copiar a planilha para fora do repositório

No seu computador:

```bash
scp contatos-todos-desde-2023.xlsx usuario@vps:~/
```

Na VPS, restrinja o acesso logo depois de copiar:

```bash
chmod 600 ~/contatos-todos-desde-2023.xlsx
```

## 2. Atualizar o código e o banco

Na VPS, na pasta do Lara Atende, faça o `git pull` da `main` com a fase 8 e rode a rotina de deploy de sempre **antes** de importar:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan filament:optimize   # só se já usa no deploy
php artisan queue:restart
```

A migration cria as colunas novas de contatos (e-mail, UF, origem, id e dados do JetSales, lixeira) e preenche UF e origem dos contatos que já existem.

## 3. Rodar em modo de teste

```bash
php artisan contacts:import-jetsales ~/contatos-todos-desde-2023.xlsx --dry-run
```

Nada é gravado; no fim aparece **"Modo de teste: nada foi gravado"**. Confira o relatório com os números esperados para essa planilha (contados na análise de 2026-11-10):

| linha do relatório | esperado |
|---|---|
| Lidos | 12.946 |
| Criados + Enriquecidos | ≈ 12.917 (linhas aceitas menos 1 colisão do 9º dígito, que vira um contato só) |
| Enriquecidos | os leads que já escreveram no número novo antes da importação (poucos) |
| Já importados | 0 na primeira vez |
| Pulados → Grupo | 17 |
| Pulados → Telefone inválido | 11 |
| Pulados → outros motivos (id inválido, id repetido, telefone do simulador) | 0 |
| E-mails descartados | ≈ 359 (1.542 preenchidos, 1.183 válidos entram) |

O relatório também mostra "Datas" (a mais antiga e a mais nova entre as linhas importadas), "Na lixeira" (contatos excluídos que foram enriquecidos e continuam na lixeira) e "Linhas sem data" (contato fica com a data da importação).

Se algum número fugir muito do esperado, **pare aqui** e mande o relatório antes de seguir.

## 4. Backup e ensaio antes de rodar de verdade

Faça um backup das tabelas que a importação toca (e guarde até conferir o resultado):

```bash
pg_dump -Fc -t contacts -t conversations -t messages NOME_DO_BANCO > ~/backup-antes-importacao-jetsales.dump
```

Só se for realmente necessário voltar atrás, o arquivo pode ser restaurado com `pg_restore`; isso sobrescreve dados e deve ser decidido com calma (a importação é idempotente e raramente exige isso).

Opcional: ensaie a importação de verdade (sem `--dry-run`) primeiro no banco local do Sail, com a mesma planilha, e confira o relatório.

## 5. Rodar de verdade

```bash
php artisan contacts:import-jetsales ~/contatos-todos-desde-2023.xlsx
```

Os números devem ser os mesmos do modo de teste. Grava em lotes de 500 contatos por transação.

Conferência rápida (só leitura):

```bash
php artisan tinker --execute 'echo App\Models\Contact::query()->where("source", "jetsales")->count();'
```

## 6. Apagar a planilha e o backup

```bash
rm ~/contatos-todos-desde-2023.xlsx
```

Apague `~/backup-antes-importacao-jetsales.dump` só depois de conferir o resultado.

E apague também a cópia local, se não precisar mais dela.

## Se der erro

| mensagem | o que fazer |
|---|---|
| `Arquivo não encontrado: …` | confira o caminho e se o `scp` terminou |
| `Coluna obrigatória ausente na planilha: X` | a exportação mudou de formato; o comando lê as colunas pelo nome do cabeçalho (`id`, `name`, `number`, `email`, `pushname`, `isGroup`, `createdAt`). Exporte de novo com todas as colunas |
| `A planilha está vazia: falta o cabeçalho` | arquivo errado ou exportação vazia |
| erro de banco no meio | os lotes já gravados ficam; rode o mesmo comando de novo (não duplica) |

---

# Importação do legado do JetSales: atendimentos e mensagens (passo a passo do dono)

Comando: `php artisan legacy:import-jetsales {pasta} {--dry-run}`. Regras completas em `docs/superpowers/specs/2026-11-10-legado-jetsales-design.md`.

Este passo a passo é para o **dono** rodar, na VPS e, se quiser ver o legado no ambiente local, também no computador dele. O Claude Code não acessa produção e não roda a carga real em nenhum banco: só o modo de teste local.

## O que o comando faz

- Lê a pasta do backup do JetSales, com `tickets.csv` e `messages.csv` (obrigatórios) e `contacts.csv` (se estiver na pasta).
- **Contatos:** cria só os contatos do `contacts.csv` que o Lara Atende ainda não conhece (os que entraram no JetSales depois da importação dos contatos), com as mesmas regras de sempre: grupo e telefone inválido ficam de fora, telefone que já existe é ligado ao contato existente. Contato já importado não é tocado.
- **Atendimentos:** cada um vira uma conversa de legado do contato, com a etapa e o responsável mapeados. Não aparece no quadro, no Chat, nos contadores nem nos avisos; aparece no histórico do contato e no menu **Legado** (Gerente, Administrador e Super Admin).
- **Mensagens:** só o texto. Foto, áudio e documento viram uma linha como `[Imagem]`. Reação, mensagem apagada e texto vazio não entram.
- **Rodar de novo** com um backup mais novo atualiza os atendimentos e acrescenta as mensagens novas, sem duplicar nem apagar nada. Se cair no meio, rode de novo: continua de onde parou.
- Nada é avisado em tempo real.

## Antes de começar

- As cinco etapas precisam existir (o nome pode ter qualquer caixa): `SDR`, `ATENDIMENTO`, `FOLLOW UP`, `LOGISTICA` e `Legado Analisar`.
- Os quatro usuários precisam existir: `ingrid@`, `aliah@`, `felipe@` e `mecenas@seutransfer.com.br`.
- Se faltar etapa ou usuário, o comando para antes de gravar e diz qual falta.
- **A pasta do backup tem dados reais: nunca entra no repositório.** Na VPS fica na pasta pessoal (home), com acesso só do dono, e é apagada no fim.

## 1. Copiar a pasta do backup para a VPS

No seu computador (ajuste o nome da pasta):

```bash
scp -r "backup-jetsales" usuario@vps:~/backup-jetsales
```

Na VPS:

```bash
chmod 700 ~/backup-jetsales && chmod 600 ~/backup-jetsales/*.csv
```

## 2. Atualizar o código e o banco

Deploy de sempre da `main` com a fase do legado (nova versão em `releases/`, nunca `git pull` dentro do `current`), incluindo:

```bash
php artisan migrate --force
```

As migrations criam as colunas do legado e a permissão `ver_legado` para Gerente e Administrador.

## 3. Rodar em modo de teste

```bash
php artisan legacy:import-jetsales ~/backup-jetsales --dry-run
```

Não grava nada. Confira o relatório. Com o backup de 10/11/2026, o esperado em produção é próximo de:

- Contatos que faltavam: poucos criados (os que entraram no JetSales depois da importação dos contatos); 17 grupos e 11 telefones inválidos de fora.
- Atendimentos lidos: 8.294; criados: 8.277; pulados: 17 (os de grupo).
- Por etapa: ATENDIMENTO 5.573, SDR 1.159, LOGISTICA 866, Legado Analisar 580, FOLLOW UP 99.
- Por responsável: Ingrid 5.766, Aliah 1.290, Felipe 1.152, sem responsável 69.
- Situação no JetSales: 7.655 fechados, 620 abertos, 2 pendentes.
- Mensagens lidas: 280.693; novas: 275.524; puladas: 5.169 (4.549 de grupos, 333 reações, 283 vazias, 4 apagadas).
- Autores: sem assinatura 122.206, Ingrid 47.673, Aliah 9.800, Felipe 3.046, Claudio 2.038, Vitória 1.270, Neto 183.

No ensaio local o modo de teste levou cerca de 17 segundos.

## 4. Backup do banco antes de rodar de verdade

Recomendado: a carga grava cerca de 8 mil conversas e 275 mil mensagens.

```bash
pg_dump -Fc -f ~/lara-atende-antes-do-legado.dump "$DATABASE_URL"   # ou o comando de backup que você já usa
```

## 5. Rodar de verdade

```bash
php artisan legacy:import-jetsales ~/backup-jetsales
```

Deve levar poucos minutos. O relatório final repete o do modo de teste.

## 6. Conferir e apagar a pasta

- Menu **Legado**: a lista aparece, com busca e filtros; abra um atendimento e leia as mensagens.
- Chat: abra a conversa de um contato antigo e veja o cartão roxo "Legado · JetSales" no histórico.
- Quadro e abas do Chat: nada de legado.

Depois:

```bash
rm -rf ~/backup-jetsales
```

## No computador local (opcional)

O banco local não tem os contatos do JetSales; o próprio comando cria os que faltam a partir do `contacts.csv`. A pasta precisa estar visível dentro do contêiner do Sail, então copie-a para uma pasta ignorada pelo git, rode e apague:

```bash
mkdir -p storage/app/private/jetsales
cp "/caminho/do/backup/"*.csv storage/app/private/jetsales/
vendor/bin/sail artisan legacy:import-jetsales storage/app/private/jetsales --dry-run
vendor/bin/sail artisan legacy:import-jetsales storage/app/private/jetsales
rm -rf storage/app/private/jetsales
```

## No dia da virada

Exporte um backup novo do JetSales e repita os passos 1 a 6: os atendimentos são atualizados e as mensagens novas entram. Depois, `php artisan legacy:promote-open` leva ao quadro os atendimentos que ainda estiverem abertos. O roteiro completo do dia, com os passos na Meta e no painel, está em `docs/virada-jetsales.md`.

## Se der erro

- **"Etapa não encontrada"** ou **"Usuário não encontrado"**: crie o que falta e rode de novo; nada foi gravado.
- **"Arquivo não encontrado"** ou **"Coluna obrigatória ausente"**: confira a pasta; o backup precisa ter `tickets.csv` e `messages.csv` como o JetSales exporta.
- **Erro no banco no meio da carga**: o que foi gravado continua gravado. Rode o mesmo comando de novo.
