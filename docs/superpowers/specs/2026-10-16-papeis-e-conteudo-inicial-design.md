# Papéis com permissões e conteúdo inicial por migration — Design (fase 4)

Data: 2026-10-16
Stack: Laravel 13, Filament 5.10, Livewire 4.4, Tailwind 4, PostgreSQL 18, spatie/laravel-permission 8, Pest 4, Larastan (nível 7), nunomaduro/essentials.
Base: fases 1 a 3b (specs anteriores em `docs/superpowers/specs/`). Motivação: o primeiro deploy, numa VPS da CloudPrime, está próximo. Não se roda `db:seed` lá; o que o sistema precisa para nascer pronto tem de vir do `migrate`.

> **Estado:** implementada em 2026-10-16 na branch `feature/papeis-e-conteudo-inicial` e mergeada na `dev` e na `main` no mesmo dia. Revisada por um construtor independente antes do plano; as duas dúvidas dele viraram decisões na seção "Minhas". Suíte: 429 testes. Nota pós-revisão: o preenchimento de `label`/`level`/`is_system` dos papéis existentes ficou em `InitialContent::installPermissionsAndRoles()` (`updateOrCreate`), não na migration de colunas como o item 1 de "Migrations" diz; efeito idêntico, pois a tela não permite mudar esses campos em papel de sistema.

## Objetivo

Duas coisas, que andam juntas porque uma depende da outra:

1. **Conteúdo inicial via migration.** Ao rodar `php artisan migrate` num banco vazio, o sistema já tem etapas, motivos de fechamento, permissões, papéis e os usuários da equipe, com senha `password`. Nada disso depende de seeder. O banco local do dono, que já tem parte desse conteúdo, recebe só o que falta.
2. **Papéis que restringem.** Até aqui o papel era uma etiqueta. Agora passa a limitar o que o usuário vê e faz no painel, com um CRUD de Papéis em que o administrador marca as permissões de cada um. Entra o papel **Super Admin**, que não sofre nenhuma restrição.

## Fora de escopo

- Permissões por etapa, por campo ou por conversa. Todo mundo que entra no painel opera o Kanban e o Chat por inteiro (aceitar, mover, transferir, fechar, responder).
- Forçar troca de senha no primeiro acesso, 2FA, página de perfil, log de auditoria de quem mudou o quê.
- Restringir a API do n8n: ela continua autenticada pelo segredo, sem usuário.
- Painel/relatório de permissões.
- Remoção de dados existentes: nenhuma migration apaga ou sobrescreve o que já está no banco (senhas, cores alteradas pelo dono, posições reordenadas).

## Decisões já tomadas

### Do dono

- **Conteúdo inicial vai em migration, não em seeder.** Na VPS roda-se `migrate --force`; `db:seed` não é usado em produção.
- **Usuários iniciais**, todos com senha `password`:

  | nome | e-mail | papel |
  |---|---|---|
  | Cláudio Mecenas | claudio@penseon.com.br | Super Admin |
  | Claudio CEO da Seu Transfer | mecenas@seutransfer.com.br | Administrador |
  | Felipe COO da Seu Transfer | felipe@seutransfer.com.br | Gerente |
  | Aliah da Seu Transfer | aliah@seutransfer.com.br | Atendente |
  | Ingrid da Seu Transfer | ingrid@seutransfer.com.br | Atendente |

  O "Test User" (test@example.com) deixa de existir.
- **Etapas iniciais**, nesta ordem: SDR (atendida pela IA, âmbar `#F59E0B`), ATENDIMENTO (azul `#3B82F6`), **FOLLOW UP** (nova, roxo `#8B5CF6`), LOGISTICA (muda de roxo para **vermelho `#EF4444`**), POS-VENDA (verde `#10B981`).
- **Motivos de fechamento iniciais**: Contratou, Sem resposta, Preço, Fora da área, Duplicado, Outro (os mesmos de hoje).
- **Quatro papéis e o que podem:**
  - **Atendente**: Kanban, Chat e cadastros (contatos, conversas, etapas, motivos) para criar e editar. **Não exclui nada.** Não vê Usuários nem Papéis.
  - **Gerente**: tudo do atendente, mais excluir e gerenciar Usuários. **Não pode rebaixar nem excluir** Administrador ou Super Admin. Vê Papéis **só em leitura**.
  - **Administrador**: tudo, inclusive criar, editar e excluir Papéis. **Não pode rebaixar nem excluir** Super Admin.
  - **Super Admin**: tudo, sem exceção.

### Minhas, para o dono derrubar se não for isso

- **A barreira vale para cima também.** Quem não pode rebaixar um nível também não pode promover ninguém a ele: Gerente não dá Administrador nem Super Admin a ninguém; Administrador não dá Super Admin. Mecanismo: cada papel tem um **nível** numérico (Atendente 10, Gerente 20, Administrador 30, Super Admin 40). Um usuário só edita, exclui ou atribui papéis a outro cujo nível máximo seja **menor ou igual** ao seu, e só atribui papéis de nível menor ou igual ao seu. Super Admin ignora a regra.
- **Ninguém altera os próprios papéis nem exclui a si mesmo** (a segunda já existe hoje). Evita um Administrador se rebaixar sem querer e o sistema ficar sem ninguém acima do Gerente.
- **Os quatro papéis iniciais são "de sistema"**: não podem ser excluídos nem ter o nome e o nível alterados pela tela. As permissões deles podem ser editadas. Papéis novos criados pela tela podem tudo, dentro do nível de quem cria.
- **As permissões são uma lista fixa no código** (enum), criadas pela migration. A tela de Papéis só marca quais permissões cada papel tem; não cria permissão nova. Isso evita que o painel exiba um checkbox que nenhum código verifica.
- **Permissões desta fase**, poucas e grossas, para refinar quando houver necessidade real:

  | chave | rótulo | quem tem no início |
  |---|---|---|
  | `excluir_registros` | Excluir contatos, conversas, etapas e motivos | Gerente, Administrador |
  | `gerenciar_usuarios` | Criar, editar e excluir usuários | Gerente, Administrador |
  | `ver_papeis` | Ver papéis e suas permissões | Gerente, Administrador |
  | `gerenciar_papeis` | Criar, editar e excluir papéis | Administrador |

  O Super Admin não precisa de permissão nenhuma: um `Gate::before` devolve `true` para quem tem esse papel. Mesmo assim a migration lhe atribui todas, para a tela de Papéis mostrar o quadro completo.
- **Usuário sem papel entra no painel** e opera o Kanban e o Chat, como hoje. Só as permissões acima lhe faltam. (A alternativa, barrar o login, criaria uma trava a mais sem ninguém ter pedido.)
- **Criar e editar cadastros continua aberto a todos**, inclusive reordenar etapas no Kanban. O dono disse "não pode remover nada"; não disse "não pode mexer em nada".
- **Os seeders de etapas, papéis e motivos saem.** Eles duplicariam a migration. O `DatabaseSeeder` passa a chamar só o `DemoSeeder` (em `local`), e o `DemoSeeder` deixa de criar usuários e papéis: busca pelos e-mails que a migration criou. `db:seed` em produção vira um no-op honesto.
- **A migration de conteúdo é idempotente e não sobrescreve.** `firstOrCreate` por chave natural (nome da etapa, nome do motivo, e-mail do usuário, nome do papel/permissão). A única atualização de registro existente é a **das etapas-padrão**: cor da LOGISTICA e posições (para encaixar FOLLOW UP), feitas só quando o registro ainda tem o valor antigo. O `down()` é um no-op: não se apaga conteúdo.
- **Vínculos (pivôs) contam como conteúdo novo, não como alteração.** A migration dá a cada papel inicial as permissões da tabela que ele ainda não tenha (`givePermissionTo` é idempotente), e dá ao usuário inicial o papel da tabela **só se ele não tiver papel nenhum**. Senha, nome e papéis já atribuídos nunca mudam. Assim o banco local do dono, cujos papéis `gerente` e `administrador` hoje não têm permissão alguma, sai da migration com as permissões certas, e um banco que já tenha os usuários cadastrados sem papel também fica consistente.
- **Um Administrador pode editar as permissões do próprio papel Administrador**, inclusive desmarcar `gerenciar_papeis` e se trancar para fora. A regra "ninguém altera os próprios papéis" vale para a atribuição usuário → papel, não para as permissões de um papel. O Super Admin sempre consegue consertar, e bloquear isso exigiria uma regra a mais que ninguém pediu.
- **O nível e o rótulo do papel ficam em colunas novas da tabela `roles`** do Spatie, não em enum. Papéis criados pela tela precisam de nível e rótulo próprios.

## Modelo de dados

### `roles` — colunas novas

| coluna | tipo | uso |
|---|---|---|
| `label` | string 60 | rótulo exibido ("Gerente"). `name` continua a chave estável em minúsculas (`gerente`), gerada por `Str::slug` do rótulo ao criar pela tela |
| `level` | unsigned small int, padrão 10 | hierarquia; ver regra da barreira |
| `is_system` | boolean, padrão false | papel inicial: não exclui, não renomeia, não muda nível |

Model `App\Models\Role` estendendo `Spatie\Permission\Models\Role`, com `#[Fillable]`, `@property` para cada coluna e `config/permission.php` apontando `models.role` para ele. Scopes `ordered()` (por `level`, depois `label`). Método `User::maxLevel(): int` (0 quando não tem papel) e `User::isSuperAdmin(): bool`.

### Enums

- `App\Enums\UserRole`: ganha `SuperAdmin = 'super_admin'`. Passa a ser só a lista dos **papéis de sistema** (chave, rótulo e nível), usada pela migration, pelos testes e pelo `Gate::before`. Nada no código decide permissão por nome de papel, exceto o super admin.
- `App\Enums\Permission` (novo): as quatro chaves da tabela acima, com `label()`.

### `permissions`, `role_has_permissions`, `model_has_roles`

Tabelas do Spatie, já existentes. Guard `web`.

### Etapas e motivos

Sem mudança de esquema.

## Migrations

Duas, datadas de 2026-10-16, nesta ordem:

1. **`add_label_level_is_system_to_roles_table`**: as três colunas. Preenche `label` dos papéis já existentes com o rótulo do enum e `level`/`is_system` conforme a tabela, para o banco local do dono, que já tem `atendente`, `gerente` e `administrador`.
2. **`insert_initial_content`**: migration fina que chama `App\Support\InitialContent::install()`, onde fica toda a lógica, na ordem permissões → papéis (com permissões) → etapas → motivos → usuários (com papel). Nunca usa factory nem seeder; usa os models passando todas as colunas explicitamente (models estritos). Limpa o cache do Spatie no fim (`PermissionRegistrar::forgetCachedPermissions()`). **Na suíte de testes a migration não insere nada** (`app()->runningUnitTests()`): os testes provam `InitialContent` chamando-a diretamente, e o resto da suíte continua com tabelas vazias, como hoje. Decisão tomada no plano (2026-10-16): dezenas de testes criam etapas e papéis por factory e presumem tabela vazia; fazê-los conviver com conteúdo fixo os deixaria frágeis sem ganhar cobertura. Trade-off aceito: a migration passa a depender de uma classe em `app/`, que não pode ser removida nem renomeada sem ajustar a migration.

Comportamento no banco local atual (conferido em 2026-10-16: test@example.com sem papel, aliah e ingrid atendentes, felipe gerente, mecenas gerente+administrador; quatro etapas com LOGISTICA roxa na posição 2): cria `super_admin`, as permissões, FOLLOW UP e claudio@penseon.com.br como Super Admin; dá aos papéis existentes as permissões iniciais; muda LOGISTICA para vermelho e reposiciona LOGISTICA e POS-VENDA; não toca nos usuários que já existem (nem senha, nem papéis; test@example.com fica como está, sem papel). Comportamento num banco vazio (VPS, testes): cria tudo.

## Autorização

### Mecanismo

- Policies em `app/Policies/` para `User`, `Role`, `Stage`, `ClosingReason`, `Contact` e `Conversation`. Filament resolve a policy pelo model e esconde da navegação o Resource cujo `viewAny` nega; esconde ações de excluir quando `delete`/`deleteAny` negam. Nenhuma regra de autorização em componente Livewire, página ou tabela: tudo na policy.
- `Gate::before` em `AppServiceProvider` (ou `AuthServiceProvider`): `true` se `$user->isSuperAdmin()`.
- A verificação de permissão usa `$user->can(Permission::X->value)` do Spatie, nunca o nome do papel.

### Regras por policy

| policy | viewAny / view | create / update | delete / deleteAny |
|---|---|---|---|
| Stage, ClosingReason, Contact, Conversation | todos | todos | `excluir_registros` |
| User | `gerenciar_usuarios` | create: `gerenciar_usuarios`. update: `gerenciar_usuarios` **e** nível máximo do alvo ≤ nível do ator, **e** alvo não é o próprio ator (para os papéis; nome, e-mail e senha do próprio usuário continuam editáveis, ver abaixo) | `gerenciar_usuarios` **e** nível do alvo ≤ nível do ator **e** não é o próprio |
| Role | `ver_papeis` ou `gerenciar_papeis` | `gerenciar_papeis`; update também exige nível do papel ≤ nível do ator; em papel de sistema só as permissões mudam | `gerenciar_papeis` **e** `! is_system` **e** nível ≤ ator |

Detalhe do `User::update`: a policy libera a edição do próprio registro (nome, e-mail, senha), mas o formulário **não mostra o campo de papéis** quando o alvo é o próprio usuário, e uma regra de validação server-side rejeita qualquer papel enviado nesse caso ou fora do nível do ator.

### Formulários

- `UserForm`: o `CheckboxList` de papéis lista só papéis com `level ≤ maxLevel` do ator, usa `label` como rótulo, some quando o alvo é o próprio ator. Validação server-side espelha o filtro (não confiar só na lista de opções).
- `UsersTable`: coluna de papéis mostra `label`. Ações de editar/excluir obedecem à policy (o Filament já faz isso); o `before()` que impede excluir a si mesmo continua.

### Novo Resource: `app/Filament/Resources/Roles/`

- Navegação: grupo "Cadastros", rótulo "Papéis", ícone `Heroicon::OutlinedShieldCheck`, `navigationSort` 50.
- **Lista**: rótulo, nível, badge "Sistema", nº de usuários, nº de permissões. Ordenada por nível.
- **Ver** (página `ViewRole`, infolist): rótulo, chave, nível, permissões marcadas. É o que o Gerente enxerga.
- **Criar/Editar** (`RoleForm`): `label` (gera `name` por slug ao criar; `name` só leitura ao editar), `level` (1–`maxLevel` do ator; desabilitado em papel de sistema), `CheckboxList` de permissões com os rótulos do enum. Em papel de sistema, rótulo e nível aparecem desabilitados.
- Excluir: bloqueado em papel de sistema e em papel com usuários (mensagem: "Reatribua os usuários antes de excluir o papel").

### Telas existentes

- Nenhuma mudança visual além do que a policy esconde. Em particular, o Atendente não vê os botões "Excluir" nas tabelas de contatos, conversas, etapas e motivos, nem os itens Usuários e Papéis no menu.
- Kanban e Chat: sem mudança.

## Testes

Suíte Pest, `RefreshDatabase`. A migration de conteúdo não roda na suíte (ver "Migrations"); as tabelas continuam vazias e cada teste cria o que precisa. `InitialContent` é provada por uma suíte própria.

Helpers em `tests/Pest.php`:
- `loginAs(UserRole $role)`: garante permissões e papéis de sistema (`InitialContent::installPermissionsAndRoles()`), cria um usuário por factory, atribui o papel e autentica no painel.
- `loginAsAttendant()` passa a ser `loginAs(UserRole::Attendant)` (hoje não atribui papel). Novos: `loginAsManager()`, `loginAsAdministrator()`, `loginAsSuperAdmin()`. Testes existentes que excluem registros ou mexem em usuários passam a usar o login adequado.

Cobertura mínima:

- **`InitialContent`**: depois de `install()` num banco vazio existem as etapas na ordem e cores certas, FOLLOW UP não é da IA, os motivos, as permissões, os papéis com nível, rótulo, `is_system` e as permissões iniciais da tabela, os cinco usuários com os papéis certos e senha `password` válida. Chamar `install()` de novo não duplica nem altera nada. Cenário "banco local": com LOGISTICA roxa na posição 2 e POS-VENDA na 3, `install()` deixa LOGISTICA vermelha na 3, POS-VENDA na 4 e FOLLOW UP na 2; uma etapa com cor alterada pelo dono não é tocada.
- **Policies**, uma suíte por policy, com os quatro papéis e um usuário sem papel: quem pode ver, criar, editar, excluir; barreira de nível nos dois sentidos; proibição sobre o próprio registro; `is_system`; super admin passa em tudo.
- **Resources**: Atendente não vê Usuários/Papéis no menu nem os botões de excluir; Gerente vê Papéis mas não os botões de criar/editar/excluir e cai em 403 ao tentar `CreateRole`; Gerente editando um Administrador recebe 403; o `CheckboxList` de papéis do Gerente não lista Administrador nem Super Admin; enviar um papel acima do nível pelo formulário dá erro de validação; o CRUD de Papéis cria com slug, edita permissões, bloqueia excluir papel de sistema e papel com usuários.
- **DemoSeeder**: chama `InitialContent::install()` e depois cria os 30 contatos e conversas usando os usuários iniciais; não cria usuário nem papel por conta própria.
- **Enums**: rótulos em português.

## Critérios de conclusão

- `vendor/bin/sail artisan migrate` num banco vazio deixa o sistema pronto para login com qualquer dos cinco usuários e senha `password`; o menu de cada um corresponde à tabela de papéis.
- No banco local do dono, o mesmo comando acrescenta o que falta sem tocar no que existe.
- Os três portões verdes: `sail test --compact`, `phpstan analyse` (nível 7, zero erros), `pint --dirty`.
- README e `docs/dominio.md` atualizados: tabela de usuários iniciais, papéis e permissões, aviso de que `db:seed` só serve para dados de exemplo em `local`, e recomendação de trocar as senhas após o primeiro login na VPS.
- `CLAUDE.md`: a linha "Papéis ... por enquanto só são exibidos, sem restringir acesso" vira a descrição do novo mecanismo (policies + `Gate::before`, nunca checar nome de papel); a nota de "usuário local de teste" passa a listar os cinco usuários da migration (hoje cita claudio@penseon.com.br, que ainda não existe no banco local).

## Deixado para quem implementa

- Nomes das classes de policy e dos arquivos de teste; usar o padrão do Laravel (`UserPolicy` etc.).
- Se a verificação de nível fica num trait/helper (`App\Support\RoleHierarchy`, por exemplo) ou direto nas policies; o que importa é não repetir a regra em formulário e policy com implementações diferentes.
- Como o `RoleForm` gera o slug e garante unicidade (`name` já é único por guard no Spatie).
- Ordem exata das tarefas no plano, respeitando: migrations primeiro, ajuste da suíte em seguida, policies, Resource de Papéis, formulário de usuários, docs.
