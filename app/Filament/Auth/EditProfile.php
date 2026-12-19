<?php

namespace App\Filament\Auth;

use App\Enums\NotifyScope;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Profile: name, password and alert preferences. The email is read-only; administrators change it in Usuários.
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Conta')
                    ->schema([
                        $this->getNameFormComponent(),
                        $this->getEmailFormComponent(),
                        $this->getPasswordFormComponent(),
                        $this->getPasswordConfirmationFormComponent(),
                        $this->getCurrentPasswordFormComponent(),
                    ]),
                Section::make('Avisos')
                    ->description('Como o painel avisa quando um lead escreve ou a Bela transfere uma conversa.')
                    ->schema([
                        Radio::make('notify_scope')
                            ->label('Avisar sobre')
                            ->options(collect(NotifyScope::cases())->mapWithKeys(fn (NotifyScope $scope): array => [$scope->value => $scope->label()])->all())
                            ->helperText('"Só os meus atendimentos" inclui as conversas pendentes, sem atendente.')
                            ->required(),
                        Toggle::make('sound_enabled')
                            ->label('Tocar som'),
                        Toggle::make('browser_notifications_enabled')
                            ->label('Notificações do navegador'),
                        ViewField::make('browser_notifications_permission')
                            ->view('filament.auth.browser-notifications-permission')
                            ->dehydrated(false),
                    ]),
            ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/edit-profile.form.email.label'))
            ->email()
            ->disabled()
            ->dehydrated(false)
            ->helperText('Para mudar o e-mail, fale com um administrador.');
    }
}
