<?php

use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\TenantCreationFailed;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Support\CreatedTenant;
use App\Support\Subdomain;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * What the phase of the owner's access promised not to change, and the searches it promised to keep at zero.
 * Every searched term is put together by concatenation, so that this file never accuses itself.
 */

/**
 * The files of the phase that carry text for people: the panel of the platform, its views, its Actions and its
 * two commands. Relative path => content.
 *
 * @return array<string, string>
 */
function platformTextFiles(): array
{
    $files = [
        app_path('Console/Commands/CreatePlatformUserCommand.php'),
        app_path('Console/Commands/ResetPlatformUserCommand.php'),
    ];

    foreach ([app_path('Filament/Platform'), app_path('Actions/Platform'), resource_path('views/filament/platform')] as $folder) {
        $found = array_map(fn (SplFileInfo $file): string => $file->getPathname(), File::allFiles($folder));

        expect($found)->not->toBeEmpty();

        array_push($files, ...$found);
    }

    $contents = [];

    foreach ($files as $file) {
        $contents[ltrim(str_replace(base_path(), '', $file), '/')] = (string) file_get_contents($file);
    }

    return $contents;
}

/**
 * The text a PHP source writes: its strings, without class names, variables nor comments.
 */
function stringsOfPhp(string $source): string
{
    $strings = array_filter(
        PhpToken::tokenize($source),
        fn (PhpToken $token): bool => $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML]),
    );

    return implode("\n", array_map(fn (PhpToken $token): string => $token->text, $strings));
}

/**
 * A PHP source without its comments.
 */
function codeWithoutComments(string $source): string
{
    return implode('', array_map(
        fn (PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? ' ' : $token->text,
        PhpToken::tokenize($source),
    ));
}

/**
 * The public face of a class: its own constants with their values, its properties and the signature of its methods.
 *
 * @param  class-string  $class
 * @return array{constants: array<string, mixed>, properties: list<string>, methods: list<string>}
 */
function publicFaceOf(string $class): array
{
    $reflection = new ReflectionClass($class);
    $own = fn (ReflectionClassConstant|ReflectionProperty|ReflectionMethod $member): bool => $member->getDeclaringClass()->getName() === $class;

    $constants = [];

    foreach (array_filter($reflection->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC), $own) as $constant) {
        $constants[$constant->getName()] = $constant->getValue();
    }

    $parameters = fn (ReflectionMethod $method): string => implode(', ', array_map(
        fn (ReflectionParameter $parameter): string => $parameter->getType().' $'.$parameter->getName()
            .($parameter->isDefaultValueAvailable() ? ' = '.var_export($parameter->getDefaultValue(), true) : ''),
        $method->getParameters(),
    ));

    return [
        'constants' => $constants,
        'properties' => array_values(array_map(
            fn (ReflectionProperty $property): string => ($property->isReadOnly() ? 'readonly ' : '').$property->getType().' $'.$property->getName(),
            array_filter($reflection->getProperties(ReflectionProperty::IS_PUBLIC), $own),
        )),
        'methods' => array_values(array_map(
            fn (ReflectionMethod $method): string => ($method->isStatic() ? 'static ' : '').$method->getName().'('.$parameters($method).')'
                .($method->hasReturnType() ? ': '.$method->getReturnType() : ''),
            array_filter($reflection->getMethods(ReflectionMethod::IS_PUBLIC), $own),
        )),
    ];
}

test('the ten permissions of the companies keep their values, and no other was added', function () {
    $permissions = array_column(Permission::cases(), 'value', 'name');

    expect($permissions)->toBe([
        'DeleteRecords' => 'excluir_registros',
        'ManageUsers' => 'gerenciar_usuarios',
        'ViewRoles' => 'ver_papeis',
        'ManageRoles' => 'gerenciar_papeis',
        'ManageWhatsapp' => 'gerenciar_whatsapp',
        'TeachAi' => 'ensinar_ia',
        'ExportContacts' => 'exportar_contatos',
        'MergeContacts' => 'unir_contatos',
        'ConfigureWhatsapp' => 'configurar_whatsapp',
        'ConfigureAi' => 'configurar_ia',
    ]);
});

test('the four system roles keep their values, levels and initial permissions, and no other was added', function () {
    $roles = [];

    foreach (UserRole::cases() as $role) {
        $roles[$role->name] = [
            $role->value,
            $role->label(),
            $role->level(),
            array_map(fn (Permission $permission): string => $permission->value, $role->permissions()),
        ];
    }

    expect($roles)->toBe([
        'Attendant' => ['atendente', 'Atendente', 10, []],
        'Manager' => ['gerente', 'Gerente', 20, [
            'excluir_registros', 'gerenciar_usuarios', 'ver_papeis', 'ensinar_ia', 'exportar_contatos', 'unir_contatos',
        ]],
        'Administrator' => ['administrador', 'Administrador', 30, [
            'excluir_registros', 'gerenciar_usuarios', 'ver_papeis', 'gerenciar_papeis', 'gerenciar_whatsapp',
            'ensinar_ia', 'exportar_contatos', 'unir_contatos', 'configurar_whatsapp', 'configurar_ia',
        ]],
        'SuperAdmin' => ['super_admin', 'Super Admin', 40, [
            'excluir_registros', 'gerenciar_usuarios', 'ver_papeis', 'gerenciar_papeis', 'gerenciar_whatsapp',
            'ensinar_ia', 'exportar_contatos', 'unir_contatos', 'configurar_whatsapp', 'configurar_ia',
        ]],
    ]);
});

test('the phase adds no migration to the companies', function () {
    $migrations = array_map(
        fn (SplFileInfo $file): string => $file->getRelativePathname(),
        File::allFiles(database_path('migrations/tenant')),
    );
    sort($migrations);

    expect($migrations)->toBe([
        '0001_01_01_000000_create_users_table.php',
        '2026_12_19_100000_create_unaccent_extension.php',
        '2026_12_19_100100_create_permission_tables.php',
        '2026_12_19_100200_create_stages_table.php',
        '2026_12_19_100300_create_contacts_table.php',
        '2026_12_19_100400_create_closing_reasons_table.php',
        '2026_12_19_100500_create_whatsapp_numbers_table.php',
        '2026_12_19_100600_create_whatsapp_templates_table.php',
        '2026_12_19_100700_create_conversations_table.php',
        '2026_12_19_100800_create_messages_table.php',
        '2026_12_19_100900_create_simulations_table.php',
        '2026_12_19_101000_create_stage_user_table.php',
        '2026_12_19_101100_create_quick_messages_table.php',
        '2026_12_19_101200_create_ai_knowledge_table.php',
        '2026_12_19_101300_create_team_board_columns_table.php',
        '2026_12_19_101400_create_contact_emails_table.php',
        '2026_12_19_101500_create_contact_phones_table.php',
        '2026_12_19_101600_create_contact_merges_table.php',
        '2026_12_19_101700_create_settings_table.php',
        '2026_12_19_101800_create_ai_access_keys_table.php',
        '2026_12_19_109900_insert_initial_content.php',
    ]);
});

test('no text of the platform calls a company anything but "empresa"', function () {
    $forbidden = '/'.'ten'.'ant|inqui'.'lin|usuári[oa]s? d[ae] plata'.'forma/iu';
    $offenders = [];

    foreach (platformTextFiles() as $file => $source) {
        // A view is text from end to end; in a class only the strings are.
        $text = str_ends_with($file, '.blade.php') ? $source : stringsOfPhp($source);

        if (preg_match($forbidden, $text) !== 0) {
            $offenders[] = $file;
        }
    }

    expect($offenders)->toBe([]);
});

test('no view of the platform loads a script or a style from another domain', function () {
    $views = array_filter(platformTextFiles(), fn (string $file): bool => str_ends_with($file, '.blade.php'), ARRAY_FILTER_USE_KEY);

    expect($views)->not->toBeEmpty();

    foreach ($views as $file => $source) {
        expect(preg_match('~<(?:script|link)\b[^>]*(?:https?:)?//~i', $source))->toBe(0, "{$file} loads something from another domain.")
            ->and(preg_match('~@import\b[^;]*//~i', $source))->toBe(0, "{$file} imports a style from another domain.");
    }
});

test('the panel of the platform creates a company only through the CreateCompany Action', function () {
    $callers = [];

    foreach (File::allFiles(app_path('Filament/Platform')) as $file) {
        $code = codeWithoutComments($file->getContents());

        // Beyond the import, the class may only lend the names of the fields it refuses.
        $code = (string) preg_replace('/^use [^;]+;$/m', '', $code);

        expect(preg_match('/\bCreateTenant\b(?!::FIELD_)/', $code))
            ->toBe(0, "{$file->getRelativePathname()} reaches CreateTenant directly.");

        if (str_contains($file->getContents(), 'use App\Actions\Platform\CreateCompany as CreateCompanyAction;')) {
            $callers[] = $file->getRelativePathname();
        }
    }

    expect($callers)->toBe(['Pages/CreateCompany.php']);
});

test('no page or command of the platform writes to a database or decides by the name of a role', function () {
    foreach (platformTextFiles() as $file => $source) {
        if (str_starts_with($file, 'app/Actions/') || str_ends_with($file, '.blade.php')) {
            continue;
        }

        $code = codeWithoutComments($source);

        expect(preg_match('/\bDB::|->(?:save|saveQuietly|update|delete|forceDelete|insert|upsert)\(|::(?:create|insert|upsert|destroy)\(/', $code))
            ->toBe(0, "{$file} writes to a database.")
            ->and(preg_match('/\bUserRole\b|\bhas(?:Any|All|Exact)?Roles?\(/', $code))->toBe(0, "{$file} decides by a role.");
    }
});

test('CreateTenant keeps its constants and its public methods', function () {
    expect(publicFaceOf(CreateTenant::class))->toBe([
        'constants' => [
            'STEP_VALIDATE' => 'validar os dados',
            'STEP_CLEAN' => 'limpar a empresa não pronta',
            'STEP_RECORD' => 'criar o registro e o domínio',
            'STEP_DATABASE' => 'criar o banco',
            'STEP_MIGRATIONS' => 'aplicar as migrations',
            'STEP_CONTENT' => 'instalar o modelo padrão',
            'STEP_SETTINGS' => 'gravar as configurações iniciais',
            'STEP_FIRST_USER' => 'criar a primeira pessoa',
            'STEP_READY' => 'marcar a empresa como pronta',
            'FIELD_NAME' => 'nome da empresa',
            'FIELD_SUBDOMAIN' => 'subdomínio',
            'FIELD_ADMIN_NAME' => 'nome da pessoa',
            'FIELD_ADMIN_EMAIL' => 'e-mail',
        ],
        'properties' => [],
        'methods' => [
            'handle(string $name, string $subdomain, string $adminName, string $adminEmail): App\Support\CreatedTenant',
        ],
    ]);
});

test('TenantCreationFailed keeps its constants, its properties and its public methods', function () {
    expect(publicFaceOf(TenantCreationFailed::class))->toBe([
        'constants' => [
            'STATE_REFUSED' => 'nada foi criado',
            'STATE_UNDONE' => 'desfeita',
            'STATE_NOT_READY' => 'não pronta',
        ],
        'properties' => [
            'readonly string $step',
            'readonly string $state',
            'readonly ?string $field',
            'readonly ?string $database',
        ],
        'methods' => [
            '__construct(string $message, string $step, string $state, ?string $field = NULL, ?string $database = NULL, ?Throwable $previous = NULL)',
            'static refused(string $field, string $reason): App\Actions\Tenants\TenantCreationFailed',
            'static existingDatabase(string $database): App\Actions\Tenants\TenantCreationFailed',
            'static atStep(string $step, string $state, Throwable $cause): App\Actions\Tenants\TenantCreationFailed',
            'isRefusal(): bool',
        ],
    ]);
});

test('CreatedTenant keeps the five values it hands back', function () {
    expect(publicFaceOf(CreatedTenant::class))->toBe([
        'constants' => [],
        'properties' => [
            'readonly string $subdomain',
            'readonly string $url',
            'readonly string $adminEmail',
            'readonly string $password',
            'readonly string $integrationSecret',
        ],
        'methods' => [
            '__construct(string $subdomain, string $url, string $adminEmail, string $password, string $integrationSecret)',
        ],
    ]);
});

test('Subdomain keeps its limits and its public methods, and the reserved names are the same', function () {
    expect(publicFaceOf(Subdomain::class))->toBe([
        'constants' => ['MIN_LENGTH' => 3, 'MAX_LENGTH' => 40],
        'properties' => [],
        'methods' => [
            'static validate(string $subdomain): ?string',
            'static isValid(string $subdomain): bool',
            'static reserved(): array',
        ],
    ])->and(config('tenancy.reserved_subdomains'))->toBe(['www', 'app', 'admin', 'api', 'suporte', 'painel']);
});
