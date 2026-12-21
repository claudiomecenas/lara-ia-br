<?php

namespace App\Filament\Platform\Pages;

use App\Actions\Platform\CompanyCreationInProgress;
use App\Actions\Platform\CreateCompany as CreateCompanyAction;
use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\TenantCreationFailed;
use App\Filament\Platform\Resources\Companies\CompanyResource;
use App\Models\Tenant;
use App\Support\CreatedTenant;
use App\Support\TenantUrl;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Nova empresa: creates a company inside the request and shows, once, how to get into it. The Action decides
 * everything about the values; the page only takes each refusal to its field.
 *
 * The delivery (password and API secret in plain text) lives in a protected property on purpose: Livewire keeps
 * only the public ones in the state of the page, so it exists in the answer of the creation and nowhere else.
 * Never make it public, nor put it in a notification or in the session.
 *
 * @property-read Schema $form
 */
class CreateCompany extends Page
{
    public const string START_OVER = 'Tentar de novo com o mesmo subdomínio recomeça a criação do zero.';

    /**
     * The field of the form of each field CreateTenant may refuse.
     */
    private const array FORM_FIELDS = [
        CreateTenant::FIELD_NAME => 'name',
        CreateTenant::FIELD_SUBDOMAIN => 'subdomain',
        CreateTenant::FIELD_ADMIN_NAME => 'admin_name',
        CreateTenant::FIELD_ADMIN_EMAIL => 'admin_email',
    ];

    protected static ?string $slug = 'nova-empresa';

    protected static ?string $title = 'Nova empresa';

    protected static ?string $navigationLabel = 'Nova empresa';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlusCircle;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.platform.pages.create-company';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    protected ?CreatedTenant $delivery = null;

    /**
     * The step that failed and the state the company was left in, only in the answer of the attempt.
     *
     * @var array{step: string, state: string}|null
     */
    protected ?array $failure = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create', Tenant::class) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Dados da empresa')
                    ->description('A criação leva alguns segundos: espere nesta página até ela terminar. '.self::START_OVER)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome da empresa')
                            ->markAsRequired()
                            ->autocomplete(false),
                        TextInput::make('subdomain')
                            ->label('Subdomínio')
                            ->markAsRequired()
                            ->autocomplete(false)
                            ->autocapitalize('none')
                            ->suffix('.'.TenantUrl::productDomain()),
                        TextInput::make('admin_name')
                            ->label('Nome da primeira pessoa')
                            ->helperText('Entra na empresa como Super Admin.')
                            ->markAsRequired()
                            ->autocomplete(false),
                        TextInput::make('admin_email')
                            ->label('E-mail da primeira pessoa')
                            ->markAsRequired()
                            ->autocomplete(false)
                            ->autocapitalize('none')
                            ->inputMode('email'),
                    ])
                    ->columns(['lg' => 2]),
            ])
            ->statePath('data');
    }

    public function create(CreateCompanyAction $createCompany): void
    {
        $this->authorize('create', Tenant::class);

        $this->resetErrorBag();

        /** @var array<string, mixed> $state */
        $state = $this->form->getState();

        try {
            $this->delivery = $createCompany->handle(
                self::text($state, 'name'),
                self::text($state, 'subdomain'),
                self::text($state, 'admin_name'),
                self::text($state, 'admin_email'),
            );
        } catch (CompanyCreationInProgress $refusal) {
            $this->refuse($refusal->field, $refusal->getMessage());

            return;
        } catch (TenantCreationFailed $failure) {
            if ($failure->isRefusal()) {
                $this->refuse($failure->field, $failure->getMessage());
            } else {
                $this->failure = ['step' => $failure->step, 'state' => $failure->state];
            }

            return;
        }

        $this->form->fill();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'delivery' => $this->delivery === null ? null : [
                'Endereço da empresa' => $this->delivery->url,
                'E-mail da primeira pessoa' => $this->delivery->adminEmail,
                'Senha da primeira pessoa' => $this->delivery->password,
                'Segredo da API' => $this->delivery->integrationSecret,
            ],
            'failure' => $this->failure,
            'startOver' => self::START_OVER,
            'exitUrl' => CompanyResource::getUrl(),
        ];
    }

    /**
     * A refusal with no field is about the database, whose name comes from the subdomain.
     */
    private function refuse(?string $field, string $message): void
    {
        $this->addError('data.'.(self::FORM_FIELDS[$field ?? CreateTenant::FIELD_SUBDOMAIN] ?? 'subdomain'), $message);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function text(array $state, string $field): string
    {
        $value = $state[$field] ?? '';

        return is_string($value) ? $value : '';
    }
}
