<?php

namespace App\Models;

use Database\Factories\PlatformUserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use SensitiveParameter;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A person of the platform: a row of the central database, with no company, role nor permission. Created and
 * let back in only by the Actions of `app/Actions/Platform`, and never a `User` of a company.
 *
 * @property int $id
 * @property string $name
 * @property string $email always in lower case and without spaces around it
 * @property string $password
 * @property string|null $app_authentication_secret secret of the authenticator app; null until it is set up
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'app_authentication_secret'])]
class PlatformUser extends Authenticatable implements FilamentUser, HasAppAuthentication
{
    use CentralConnection;

    /** @use HasFactory<PlatformUserFactory> */
    use HasFactory;

    public const string PANEL = 'platform';

    public const string GUARD = 'platform';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'app_authentication_secret' => 'encrypted',
        ];
    }

    /**
     * The form in which an e-mail is stored and looked up.
     */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => self::normalizeEmail($value));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === self::PANEL;
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /**
     * The platform has no "remember me": there is no column to keep the token in.
     */
    public function getRememberTokenName(): string
    {
        return '';
    }
}
