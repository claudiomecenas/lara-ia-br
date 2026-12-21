<?php

namespace App\Filament\Platform\Auth;

use App\Models\PlatformUser;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use SensitiveParameter;

/**
 * The login of the platform: Filament's, with its limit of attempts, but with no "remember me" and with the
 * e-mail taken the way it is stored (lower case, no spaces around it).
 */
class Login extends BaseLogin
{
    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
            ]);
    }

    protected function getEmailFormComponent(): TextInput
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/login.form.email.label'))
            ->email()
            // Without it, the spaces around the e-mail are refused before the credentials are looked up.
            ->trim()
            ->required()
            ->autocomplete()
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            'email' => PlatformUser::normalizeEmail((string) $data['email']),
            'password' => $data['password'],
        ];
    }
}
