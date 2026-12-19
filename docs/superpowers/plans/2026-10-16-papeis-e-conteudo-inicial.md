# Papéis com permissões e conteúdo inicial — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `php artisan migrate` num banco vazio deixa o Lara Atende com etapas, motivos, permissões, papéis e os cinco usuários da equipe; os papéis passam a restringir o painel (excluir, Usuários, Papéis) por policies, com CRUD de Papéis e um Super Admin sem limites.

**Architecture:** A lógica de conteúdo inicial fica em `App\Support\InitialContent` (idempotente, nunca sobrescreve); uma migration fina a chama fora da suíte de testes. Autorização só em policies (`app/Policies/`) mais um `Gate::before` para o super admin; a hierarquia por nível fica em `App\Support\RoleHierarchy` e é usada pelas policies e pelos formulários. O Filament aplica as policies sozinho (menu, botões, páginas).

**Tech Stack:** Laravel 13, Filament 5.10, Livewire 4.4, spatie/laravel-permission 8, PostgreSQL 18 (Sail), Pest 4, Larastan nível 7, Pint.

**Spec:** `docs/superpowers/specs/2026-10-16-papeis-e-conteudo-inicial-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md`: nada que apague ou altere dados em massa em nenhum banco (nem `migrate:fresh`, nem tinker de escrita); `migrate` para frente é permitido; só a suíte Pest recria esquema (banco `testing`). Nenhum `git merge`/`push`; commits só na `feature/papeis-e-conteudo-inicial`, criada a partir da `dev`. Ao dispatchar subagentes, repassar estas regras.
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (zero erros, sem baseline), `vendor/bin/pint --dirty --format agent`.
- Código em inglês; rótulos, mensagens e docs em português. Models estritos (essentials): ao criar registros, passar todas as colunas que serão lidas. Nenhum model em propriedade pública de Livewire. Regra de negócio fora de componente/página/tabela.
- Nunca decidir permissão por nome de papel; só `$user->can(Permission::X->value)` e `RoleHierarchy`. Exceção única: `Gate::before` para `UserRole::SuperAdmin`.
- Valores fixos da spec: papéis `atendente`/Atendente/10, `gerente`/Gerente/20, `administrador`/Administrador/30, `super_admin`/Super Admin/40; permissões `excluir_registros`, `gerenciar_usuarios`, `ver_papeis`, `gerenciar_papeis`; etapas em ordem SDR `#F59E0B` (IA), ATENDIMENTO `#3B82F6`, FOLLOW UP `#8B5CF6`, LOGISTICA `#EF4444` (antes `#8B5CF6`), POS-VENDA `#10B981`; motivos Contratou, Sem resposta, Preço, Fora da área, Duplicado, Outro; usuários da tabela da spec, senha `password`.
- Commits em inglês (`feat:`, `fix:`, `docs:`, `chore:`, `test:`) com trailer `Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>`.

## Review Focus

Situações que a spec implica mas não testa; cada uma ganha um teste na tarefa dona do código:

1. **Payload adulterado com papel acima do nível** (Gerente envia o id de `administrador` pelo Livewire): o servidor deve rejeitar com erro de validação, não só esconder a opção. → Task 6.
2. **Etapa-padrão renomeada pelo dono** (ex.: "LOGISTICA" virou "Logística"): `InitialContent` não deve quebrar nem mexer na renomeada; cria a LOGISTICA padrão de novo (comportamento documentado). → Task 2.
3. **Cache do Spatie desatualizado**: logo após `install()` na mesma requisição, `$user->can('gerenciar_papeis')` já deve refletir as permissões dadas. → Task 2.
4. **Rótulo com acento ou espaço ao criar papel** ("Supervisão de Turno"): chave gerada `supervisao_de_turno`; rótulo repetido ou chave repetida dá erro de validação em `label`. → Task 7.
5. **Usuário com dois papéis** (gerente + administrador, como mecenas@): o nível que vale é o maior; um Gerente não o edita, um Administrador edita. → Task 4 e Task 6.

---

### Task 0: Branch

- [ ] **Step 1:** `git branch --show-current` deve ser `dev`; `git status` limpo.
- [ ] **Step 2:** `git checkout -b feature/papeis-e-conteudo-inicial`
- [ ] **Step 3:** Commit da spec e deste plano: `git add docs/superpowers && git commit -m "docs: spec and plan for roles with permissions and initial content via migration"`.

### Task 1: Enums, model `Role` e colunas novas em `roles`

**Files:**
- Create: `app/Enums/Permission.php`, `app/Models/Role.php`, `database/migrations/2026_10_16_200000_add_label_level_is_system_to_roles_table.php`
- Modify: `app/Enums/UserRole.php`, `config/permission.php` (`models.role`)
- Test: `tests/Feature/Models/RoleTest.php`, `tests/Feature/Enums/UserRoleTest.php` (substitui `tests/Feature/Seeders/RoleSeederTest.php::labels roles in portuguese`)

**Interfaces (Produces):**
```php
enum App\Enums\Permission: string {
    case DeleteRecords = 'excluir_registros';
    case ManageUsers = 'gerenciar_usuarios';
    case ViewRoles = 'ver_papeis';
    case ManageRoles = 'gerenciar_papeis';
    public function label(): string; // "Excluir contatos, conversas, etapas e motivos", "Criar, editar e excluir usuários", "Ver papéis e suas permissões", "Criar, editar e excluir papéis"
}
enum App\Enums\UserRole: string {
    case Attendant = 'atendente'; case Manager = 'gerente'; case Administrator = 'administrador'; case SuperAdmin = 'super_admin';
    public function label(): string;          // Atendente, Gerente, Administrador, Super Admin
    public function level(): int;             // 10, 20, 30, 40
    /** @return list<Permission> */
    public function permissions(): array;     // Attendant: []; Manager: DeleteRecords, ManageUsers, ViewRoles; Administrator: + ManageRoles; SuperAdmin: todas
}
/** @property string $label @property int $level @property bool $is_system  (+ as do Spatie) */
class App\Models\Role extends Spatie\Permission\Models\Role { #[Scope] ordered(): level asc, label asc; displayLabel(): string — label, ou name quando label é '' }
```

- [ ] **Step 1: Testes.** `RoleTest`: `it('orders roles by level then label')`, `it('casts level and is_system')`, `it('falls back to the name when the label is empty')`. `UserRoleTest`: `it('maps labels, levels and initial permissions')` com os valores das Global Constraints (incluindo `SuperAdmin->permissions()` igual a `Permission::cases()`).
- [ ] **Step 2:** Rodar `vendor/bin/sail test --compact tests/Feature/Models/RoleTest.php tests/Feature/Enums` → falha (classes inexistentes).
- [ ] **Step 3:** Migration: `$table->string('label', 60)->default('')`, `$table->unsignedSmallInteger('level')->default(10)`, `$table->boolean('is_system')->default(false)` em `roles`; `down()` remove as três. Criar os enums e o model (`#[Fillable(['name', 'guard_name', 'label', 'level', 'is_system'])]`, casts `level => integer`, `is_system => boolean`). Em `config/permission.php`: `'role' => App\Models\Role::class`.
- [ ] **Step 4:** `vendor/bin/sail artisan migrate` (só para frente; no banco local adiciona as colunas) e rodar os testes → passam.
- [ ] **Step 5:** Portões; `git commit -m "feat: role model with label, level and is_system; permission enum"`.

### Task 2: `InitialContent` e migration de conteúdo

**Files:**
- Create: `app/Support/InitialContent.php`, `database/migrations/2026_10_16_200100_insert_initial_content.php`
- Test: `tests/Feature/Support/InitialContentTest.php`

**Interfaces (Produces):**
```php
final class App\Support\InitialContent {
    public function install(): void;                       // chama os quatro abaixo, nesta ordem, e forgetCachedPermissions() no fim
    public function installPermissionsAndRoles(): void;    // Permission::findOrCreate por enum; para cada UserRole: Role::updateOrCreate(['name', 'guard_name' => 'web'], ['label', 'level', 'is_system' => true]) e givePermissionTo das que faltam; forgetCachedPermissions()
    public function installStages(): void;
    public function installClosingReasons(): void;         // firstOrCreate por name, position = índice, is_active true
    public function installUsers(): void;                  // firstOrCreate por email (name, password 'password'); assignRole só se roles()->doesntExist()
}
```
Regra de `installStages()`: lista `STAGES` = [name, color, handled_by_ai] na ordem da spec; `OLD_POSITIONS` = SDR 0, ATENDIMENTO 1, LOGISTICA 2, POS-VENDA 3; `OLD_COLORS` = LOGISTICA `#8B5CF6`. Para cada etapa no índice `$i`: se não existe pelo `name`, cria com `color`, `position => $i`, `is_active => true`, `handled_by_ai`; se existe, muda `position` para `$i` só quando a atual é igual a `OLD_POSITIONS[name]` e difere de `$i`, e muda `color` só quando a atual é igual a `OLD_COLORS[name]`. Nada mais é tocado.

Migration:
```php
public function up(): void
{
    if (app()->runningUnitTests()) {
        return; // a suíte prova InitialContent diretamente e precisa das tabelas vazias
    }
    app(InitialContent::class)->install();
}
public function down(): void {} // conteúdo não se apaga
```

- [ ] **Step 1: Testes** em `InitialContentTest`, todos chamando `app(InitialContent::class)->install()`:
  - `it('creates stages in order with colors and the AI flag')`: `Stage::ordered()->pluck('name')` = `['SDR','ATENDIMENTO','FOLLOW UP','LOGISTICA','POS-VENDA']`; cores da tabela; só SDR `handled_by_ai`; todas ativas.
  - `it('creates the closing reasons in order')`.
  - `it('creates permissions and system roles with their permissions')`: 4 permissões; roles `is_system` true, `label`/`level` do enum; `Role::findByName('gerente')->hasAllPermissions([...])` conforme `UserRole::permissions()`; `atendente` sem permissão.
  - `it('creates the five users with their roles and the default password')`: e-mails/papéis da tabela; `Hash::check('password', ...)`.
  - `it('is idempotent')`: `install()` duas vezes → mesmas contagens (5, 6, 4, 4, 5) e nenhum `updated_at` de usuário alterado.
  - `it('completes a database that already has the old stages and roles')`: criar as 4 etapas antigas (LOGISTICA `#8B5CF6` pos 2, POS-VENDA pos 3) e as 3 roles antigas sem label, e um usuário mecenas@ com `gerente`; `install()` → FOLLOW UP pos 2, LOGISTICA vermelha pos 3, POS-VENDA pos 4; roles ganham label/level/is_system e permissões; mecenas@ continua só `gerente`; `super_admin` e claudio@penseon.com.br criados.
  - `it('leaves a stage the owner recolored or moved alone')`: SDR com cor `#000000` e POS-VENDA na posição 9 → inalteradas.
  - `it('recreates a default stage that was renamed')` (Review Focus 2): LOGISTICA renomeada para "Logística" fica como está e uma LOGISTICA nova surge.
  - `it('refreshes the permission cache')` (Review Focus 3): user com role `gerente` criada antes sem permissões; após `install()`, `$user->can('gerenciar_usuarios')` é true na mesma requisição.
  - `it('does not run inside the test suite')`: `Stage::count()` é 0 antes de qualquer `install()` num teste limpo.
- [ ] **Step 2:** Rodar → falha.
- [ ] **Step 3:** Implementar a classe e a migration.
- [ ] **Step 4:** Rodar → passa. Em seguida `vendor/bin/sail artisan migrate` no banco local e conferir com tinker **só leitura** que FOLLOW UP existe, LOGISTICA está vermelha, claudio@penseon.com.br é `super_admin` e as roles têm permissões.
- [ ] **Step 5:** Portões; `git commit -m "feat: initial content installer and migration (stages, reasons, permissions, roles, users)"`.

### Task 3: Seeders enxutos e helpers de login

**Files:**
- Delete: `database/seeders/StageSeeder.php`, `database/seeders/RoleSeeder.php`, `database/seeders/ClosingReasonSeeder.php`, `tests/Feature/Seeders/RoleSeederTest.php`, `tests/Feature/Seeders/ClosingReasonSeederTest.php`
- Modify: `database/seeders/DatabaseSeeder.php` (só `DemoSeeder` em `local`; sem Test User), `database/seeders/DemoSeeder.php` (`run()` começa com `app(InitialContent::class)->install()`; `seedUsers()` vira lookup por e-mail dos quatro usuários @seutransfer.com.br, sem criar nem `syncRoles`), `tests/Pest.php`, `tests/Feature/Seeders/DemoSeederTest.php`, `tests/Feature/Filament/UserResourceTest.php` (troca `$this->seed(RoleSeeder::class)` pelo helper)

**Interfaces (Produces), em `tests/Pest.php`:**
```php
function loginAs(UserRole $role): User;   // app(InitialContent::class)->installPermissionsAndRoles(); User::factory()->create(); assignRole($role->value); actingAs; Filament::setCurrentPanel('admin')
function loginAsAttendant(): User;        // loginAs(UserRole::Attendant)
function loginAsManager(): User;
function loginAsAdministrator(): User;
function loginAsSuperAdmin(): User;
```

- [ ] **Step 1:** Em `DemoSeederTest`, renomear o primeiro teste para `it('uses the initial users instead of creating its own')`: após o seeder, `User::count()` é 5 e os papéis são os da migration (`mecenas@` só `administrador`). Em `UserResourceTest`, `beforeEach` passa a `loginAsManager()` (o Gerente é quem gerencia usuários) e os ids de papéis vêm de `Role::query()->whereIn('name', [...])`.
- [ ] **Step 2:** Rodar `tests/Feature/Seeders tests/Feature/Filament/UserResourceTest.php` → falha.
- [ ] **Step 3:** Fazer as mudanças dos seeders, apagar os arquivos listados, escrever os helpers.
- [ ] **Step 4:** Suíte inteira verde (nenhuma policy existe ainda, então nada mais muda).
- [ ] **Step 5:** Portões; `git commit -m "chore: drop content seeders in favour of InitialContent; role-aware login helpers"`.

### Task 4: Hierarquia, super admin e métodos do `User`

**Files:**
- Create: `app/Support/RoleHierarchy.php`
- Modify: `app/Models/User.php`, `app/Providers/AppServiceProvider.php` (`boot()`)
- Test: `tests/Feature/Support/RoleHierarchyTest.php`, `tests/Feature/Models/UserTest.php`

**Interfaces (Produces):**
```php
class User { public function maxLevel(): int; /* roles->max('level') ?? 0 */ public function isSuperAdmin(): bool; /* hasRole(UserRole::SuperAdmin->value) */ }
final class App\Support\RoleHierarchy {
    public static function outranks(User $actor, User $target): bool;          // super admin: true; senão target->maxLevel() <= actor->maxLevel()
    public static function canAssign(User $actor, Role $role): bool;           // super admin: true; senão role->level <= actor->maxLevel()
    /** @return Builder<Role> */ public static function assignableRoles(User $actor): Builder; // todos para super admin; senão where level <= maxLevel; ordered()
    public static function maxAssignableLevel(User $actor): int;               // 999 para super admin; senão maxLevel()
}
// AppServiceProvider::boot(): Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);
```

- [ ] **Step 1: Testes.** `UserTest`: `maxLevel` 0 sem papel, 30 com gerente+administrador (Review Focus 5), `isSuperAdmin`. `RoleHierarchyTest`: gerente não outranks administrador; administrador outranks gerente e outro administrador; administrador não outranks super admin; super admin outranks todos; `canAssign` espelha; `assignableRoles(gerente)` = atendente, gerente; `assignableRoles(super)` = 4. Gate: `loginAsSuperAdmin()->can('qualquer_coisa')` é true; usuário sem papel `can('excluir_registros')` é false.
- [ ] **Step 2:** Rodar → falha.  - [ ] **Step 3:** Implementar.  - [ ] **Step 4:** Rodar → passa.
- [ ] **Step 5:** Portões; `git commit -m "feat: role hierarchy by level and super admin gate"`.

### Task 5: Policies dos cadastros (excluir só com permissão)

**Files:**
- Create: `app/Policies/RecordPolicy.php` (abstrata), `app/Policies/StagePolicy.php`, `app/Policies/ClosingReasonPolicy.php`, `app/Policies/ContactPolicy.php`, `app/Policies/ConversationPolicy.php` (as quatro vazias, só `extends RecordPolicy`)
- Modify: `tests/Feature/Filament/StageResourceTest.php`, `tests/Feature/Filament/ClosingReasonResourceTest.php` (testes que excluem passam a `loginAsManager()`)
- Test: `tests/Feature/Policies/RecordPolicyTest.php`, mais um teste em cada Resource test de cadastro

**Interfaces (Produces):**
```php
abstract class App\Policies\RecordPolicy {
    public function viewAny(User $user): bool; view(User $user, Model $record): bool; create(User $user): bool; update(User $user, Model $record): bool;  // true
    public function delete(User $user, Model $record): bool; deleteAny(User $user): bool;  // $user->can(Permission::DeleteRecords->value)
}
```
O Laravel descobre `App\Policies\{Model}Policy` sozinho; nada a registrar.

- [ ] **Step 1: Testes.** `RecordPolicyTest` (dataset com os quatro models): atendente e usuário sem papel → `delete` false, `update` true; gerente, administrador, super admin → `delete` true. Em `StageResourceTest` e `ClosingReasonResourceTest`: `it('hides delete from attendants')` com `loginAsAttendant()` e `Livewire::test(EditX::class, ...)->assertActionHidden('delete')`; `ContactResourceTest` e `ConversationResourceTest` ganham o mesmo teste. Os testes existentes de exclusão passam a autenticar com `loginAsManager()`.
- [ ] **Step 2:** Rodar `tests/Feature/Policies tests/Feature/Filament` → falha.  - [ ] **Step 3:** Criar as policies.  - [ ] **Step 4:** Suíte verde.
- [ ] **Step 5:** Portões; `git commit -m "feat: deleting records requires the excluir_registros permission"`.

### Task 6: `UserPolicy` e formulário de usuários com barreira de nível

**Files:**
- Create: `app/Policies/UserPolicy.php`
- Modify: `app/Filament/Resources/Users/Schemas/UserForm.php`, `app/Filament/Resources/Users/Tables/UsersTable.php`
- Test: `tests/Feature/Policies/UserPolicyTest.php`, `tests/Feature/Filament/UserResourceTest.php`

**Interfaces (Produces):**
```php
class UserPolicy {
    viewAny/view/create(User $user): bool                 // can(ManageUsers)
    update(User $user, User $target): bool                // can(ManageUsers) && ($user->is($target) || RoleHierarchy::outranks($user, $target))
    delete(User $user, User $target): bool                // can(ManageUsers) && ! $user->is($target) && RoleHierarchy::outranks($user, $target)
    deleteAny(User $user): bool                           // can(ManageUsers)
}
```
`UserForm`: `CheckboxList::make('roles')->relationship('roles', 'label', modifyQueryUsing: fn (Builder $query) => $query->where('level', '<=', RoleHierarchy::maxAssignableLevel($actor))->orderBy('level'))`, `->hidden(fn (?User $record): bool => $record !== null && $record->is(auth()->user()))`, e `->rule(fn (): Closure => ...)` que falha com "Você não pode atribuir esse papel." quando algum id enviado não está em `assignableRoles(actor)`. `UsersTable`: coluna `roles.label`, sem `UserRole::tryFrom`.

- [ ] **Step 1: Testes.** `UserPolicyTest`: atendente não `viewAny`; gerente `update` atendente e outro gerente, não `update`/`delete` administrador nem super admin; administrador não `delete` super admin; ninguém `delete` a si mesmo (exceto a regra do Gate para super admin, que a UI já barra com `before()`, existente); gerente+administrador conta como 30 (Review Focus 5). `UserResourceTest`: `it('hides users from attendants')` (`loginAsAttendant()`; `UserResource::canViewAny()` false e `Livewire::test(ListUsers::class)->assertForbidden()`); `it('offers a manager only roles up to manager')` (opções do CheckboxList = atendente, gerente); `it('rejects a role above the actor level even if sent directly')` (Review Focus 1: `fillForm(['roles' => [idAdministrador]])->call('save')->assertHasFormErrors(['roles'])`); `it('forbids a manager to edit an administrator')` (`EditUser` → 403); `it('hides the roles field when editing yourself')`; `it('shows role labels in the table')`.
- [ ] **Step 2:** Rodar → falha.  - [ ] **Step 3:** Implementar policy, form e tabela.  - [ ] **Step 4:** Suíte verde.
- [ ] **Step 5:** Portões; `git commit -m "feat: user management gated by permission and role level"`.

### Task 7: `RolePolicy` e Resource de Papéis

**Files:**
- Create: `app/Policies/RolePolicy.php`, `app/Filament/Resources/Roles/RoleResource.php`, `.../Roles/Pages/ListRoles.php`, `CreateRole.php`, `EditRole.php`, `ViewRole.php`, `.../Roles/Schemas/RoleForm.php`, `RoleInfolist.php`, `.../Roles/Tables/RolesTable.php`
- Test: `tests/Feature/Policies/RolePolicyTest.php`, `tests/Feature/Filament/RoleResourceTest.php`

**Interfaces (Produces):**
```php
class RolePolicy {
    viewAny/view(User $user[, Role $role]): bool   // can(ViewRoles) || can(ManageRoles)
    create(User $user): bool                        // can(ManageRoles)
    update(User $user, Role $role): bool            // can(ManageRoles) && RoleHierarchy::canAssign($user, $role)
    delete(User $user, Role $role): bool            // update(...) && ! $role->is_system
    deleteAny(User $user): bool                     // can(ManageRoles)
}
```
Resource: `$model = Role::class`, grupo "Cadastros", `Heroicon::OutlinedShieldCheck`, sort 50, `modelLabel` "papel", `pluralModelLabel` "papéis", `recordTitleAttribute` "label"; páginas index/create/view/edit. `RolesTable`: `label` (Nome), `level` (Nível), `IconColumn is_system` (Sistema), `users_count->counts('users')` (Usuários), `permissions_count->counts('permissions')` (Permissões); `defaultSort('level')`; `ViewAction`, `EditAction`; bulk delete com `before()` que cancela e notifica "Papel em uso" / "Papel de sistema". `RoleForm`: `TextInput label` (Nome, required, max 60, unique ignorando o registro, `disabled` em `is_system`); `TextInput name` (Chave) só em edição, `disabled`, `dehydrated(false)`; `TextInput level` (Nível, numeric, min 1, max `RoleHierarchy::maxAssignableLevel(actor)`, `disabled` em `is_system`, default 10); `CheckboxList permissions ->relationship('permissions', 'name')` com `getOptionLabelFromRecordUsing(Permission::tryFrom($record->name)?->label() ?? $record->name)`. `CreateRole::mutateFormDataBeforeCreate`: `name = Str::slug($label, '_')`, `guard_name = 'web'`, `is_system = false`; regra extra em `label` que falha com "Já existe um papel com esse nome." quando a chave gerada já existe. `EditRole`: `DeleteAction` com `before()` que cancela com "Papel em uso" ("Reatribua os usuários antes de excluir o papel.") quando `users()->exists()`. `RoleInfolist`: Nome, Chave, Nível, Sistema, lista das permissões com rótulos.

- [ ] **Step 1: Testes.** `RolePolicyTest`: atendente nada; gerente `viewAny`/`view` true, `create`/`update`/`delete` false; administrador `update` gerente e administrador, `delete` false em `is_system`, `delete` true em papel novo de nível ≤ 30, `update` false em `super_admin`; super admin tudo. `RoleResourceTest`: `it('hides roles from attendants')`; `it('lets a manager read roles but not change them')` (`ListRoles` ok, `assertActionHidden` para create/edit; `CreateRole` → 403); `it('creates a role with a slug key and permissions')` (`loginAsAdministrator()`, label "Supervisão de Turno", level 20, permissions [excluir_registros] → `name` `supervisao_de_turno`, `is_system` false, `hasPermissionTo('excluir_registros')`) (Review Focus 4); `it('rejects a duplicated label or key')`; `it('caps the level at the actor level')` (administrador tenta 40 → erro em `level`); `it('keeps name and level of a system role but lets permissions change')`; `it('blocks deleting a system role')` (ação oculta); `it('blocks deleting a role that has users')` (notificação "Papel em uso"); `it('deletes an empty custom role')`; `it('shows the role in read-only view')`.
- [ ] **Step 2:** Rodar → falha.  - [ ] **Step 3:** Implementar policy e Resource.  - [ ] **Step 4:** Suíte verde. Se alguma view usou classe Tailwind nova, `npm run build`.
- [ ] **Step 5:** Portões; `git commit -m "feat: roles resource with permissions, read-only for managers"`.

### Task 8: Documentação

**Files:**
- Modify: `README.md` (seções "Dados de exemplo" → "Conteúdo inicial e dados de exemplo": tabela dos cinco usuários com papéis, aviso de trocar as senhas após o primeiro login na VPS, `db:seed` só para exemplo em `local`; linha "Os papéis ainda não restringem nada" vira a tabela de papéis × permissões; nota de produção: `migrate --force` cria o conteúdo), `docs/dominio.md` (parágrafo "Papel": os quatro papéis, nível, permissões, super admin, CRUD de Papéis), `CLAUDE.md` (linha de "Papéis via spatie…" → mecanismo policies + `Gate::before`, nunca checar nome de papel; "Usuário local de teste" → os cinco usuários; "Fora de escopo" remove "permissões por papel"; tabela "Estado atual" ganha a branch), spec (nota "Estado": implementado, aguardando merge).
- [ ] **Step 1:** Editar os quatro arquivos.
- [ ] **Step 2:** `vendor/bin/pint --dirty --format agent` (não há PHP, mas confirma árvore limpa); `git commit -m "docs: roles, permissions and initial content"`.

### Task 9: Revisão final

- [ ] **Step 1:** Suíte inteira, PHPStan e Pint verdes; `git log dev..HEAD --oneline` lista os commits das tarefas.
- [ ] **Step 2:** Revisão fresca por subagente sem contexto da implementação (superpowers:requesting-code-review), repassando as regras absolutas do `CLAUDE.md`. Corrigir o que for apontado em commits `fix:`.
- [ ] **Step 3:** Parar no último commit local e relatar ao dono: estado, comando para a VPS (`php artisan migrate --force`), lembrete de trocar senhas. **Sem merge e sem push.**
