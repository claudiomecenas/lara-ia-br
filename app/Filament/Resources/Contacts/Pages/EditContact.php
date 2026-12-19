<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Actions\Contacts\AddContactPhone;
use App\Actions\Contacts\ChangeContactPhone;
use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\RemoveContactEmail;
use App\Actions\Contacts\RemoveContactPhone;
use App\Actions\Contacts\RetryLaraTransferPhonePush;
use App\Actions\Contacts\TrashContact;
use App\Actions\Contacts\UpdateContactProfile;
use App\Enums\ContactPhoneKind;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Filament\Resources\Contacts\ContactProfileData;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Contacts\Schemas\ContactForm;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\User;
use App\Support\ContactEmails;
use App\Support\PhoneNormalizer;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

class EditContact extends EditRecord
{
    protected static string $resource = ContactResource::class;

    /**
     * The primary email the form was filled with: saving writes the email only when the person changed
     * it, so an address harvested or promoted while the form was open is not overwritten.
     */
    #[Locked]
    public ?string $loadedEmail = null;

    public function getSubheading(): ?string
    {
        $record = $this->getRecord();

        return $record instanceof Contact && $record->trashed() ? 'Este contato está na lixeira' : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        $email = $data['email'] ?? null;
        $this->loadedEmail = is_string($email) ? $email : null;

        if ($record instanceof Contact) {
            // The UF field only holds a hand-picked state; empty means "by area code".
            $data['uf'] = $record->uf_is_manual ? $record->uf : null;
            $data['person_type'] = $record->person_type?->value;
            $data['marketing_consent'] = $record->marketing_consent->value;
            $data['birthday'] = $record->birthday?->format('Y-m-d');
        }

        return $data;
    }

    /**
     * Name, phone and (when changed here) email as always, then the profile through its Action, all in one
     * transaction. A client's phone goes through ChangeContactPhone in that same transaction.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $user = auth()->user();

        if (! $record instanceof Contact || ! $user instanceof User) {
            return $record;
        }

        $fields = ['name'];
        $newClientPhone = null;

        if (! ContactForm::isClient($record)) {
            $fields[] = 'phone';
        } elseif (ContactForm::canMerge()) {
            // A client's phone leaves the plain save: ChangeContactPhone keeps the old one and corrects
            // LaraTransfer. Without the permission the field is locked and a forged value is ignored.
            $typed = PhoneNormalizer::key(is_string($data['phone'] ?? null) ? $data['phone'] : null);
            $newClientPhone = $typed !== null && $typed !== $record->phone ? $typed : null;
        }

        if (self::cleanEmail($data['email'] ?? null) !== self::cleanEmail($this->loadedEmail)) {
            $fields[] = 'email';
        }

        try {
            DB::transaction(function () use ($record, $user, $data, $fields, $newClientPhone): void {
                $record->update(Arr::only($data, $fields));

                if ($newClientPhone !== null) {
                    app(ChangeContactPhone::class)->handle($record, $newClientPhone, ContactPhoneKind::Previous, $user);
                }

                // Refuses a trashed or simulated contact, undoing the line above with the transaction.
                app(UpdateContactProfile::class)->handle($record, $user, ContactProfileData::from($data));
            });
        } catch (ContactActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $this->halt();
        }

        $record->refresh();
        $this->loadedEmail = $record->email;

        if ($newClientPhone !== null) {
            $this->refreshFormData(['phone']);
        }

        return $record;
    }

    private static function cleanEmail(mixed $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }

        $email = ContactEmails::normalize($email);

        return $email === '' ? null : $email;
    }

    public function removeEmail(int $id): void
    {
        $user = auth()->user();
        $record = $this->getRecord();

        if (! $user instanceof User || ! $record instanceof Contact) {
            return;
        }

        $email = ContactEmail::query()->where('contact_id', $record->id)->findOrFail($id);

        try {
            app(RemoveContactEmail::class)->handle($email, $user);
        } catch (ContactActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        // The main email field may have changed with the promotion (written on another instance).
        $record->refresh();
        $this->refreshFormData(['email']);
        Notification::make()->success()->title('E-mail removido')->send();
    }

    /**
     * "Acrescentar número" of the "Outros números" section. A refusal is told and keeps the window open.
     */
    public function addPhone(string $phone, ContactPhoneKind $kind): bool
    {
        $record = $this->getRecord();
        $user = auth()->user();

        if (! $user instanceof User || ! $record instanceof Contact) {
            return false;
        }

        if (! $this->attemptPhoneChange(fn () => app(AddContactPhone::class)->handle($record, $phone, $kind, $user))) {
            return false;
        }

        Notification::make()->success()->title('Número acrescentado')->send();

        return true;
    }

    public function removePhone(int $id): void
    {
        $record = $this->getRecord();
        $user = auth()->user();

        if (! $user instanceof User || ! $record instanceof Contact) {
            return;
        }

        $row = ContactPhone::query()->where('contact_id', $record->id)->findOrFail($id);

        if ($this->attemptPhoneChange(fn () => app(RemoveContactPhone::class)->handle($row, $user))) {
            Notification::make()->success()->title('Número removido')->send();
        }
    }

    /** "Tentar de novo": sends the pending phone correction to LaraTransfer once more. */
    public function retryLaraTransfer(): void
    {
        $record = $this->getRecord();
        $user = auth()->user();

        if (! $user instanceof User || ! $record instanceof Contact) {
            return;
        }

        if ($this->attemptPhoneChange(fn () => app(RetryLaraTransferPhonePush::class)->handle($record, $user))) {
            Notification::make()->success()->title('Correção enviada de novo ao LaraTransfer')->send();
        }
    }

    /**
     * Runs a phone Action, telling its refusal; the record is read again so the section shows the
     * pending strip the Action may have opened.
     *
     * @param  Closure(): mixed  $operation
     */
    private function attemptPhoneChange(Closure $operation): bool
    {
        try {
            $operation();
        } catch (ContactActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return false;
        } catch (AuthorizationException) {
            Notification::make()->danger()->title('Você não tem permissão para mudar este cadastro.')->send();

            return false;
        }

        $this->getRecord()->refresh();

        return true;
    }

    protected function getHeaderActions(): array
    {
        return [
            RestoreAction::make(),
            DeleteAction::make()
                ->using(function (Contact $record, DeleteAction $action): bool {
                    try {
                        app(TrashContact::class)->handle($record);
                    } catch (ConversationActionNotAllowed $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                        $action->halt();

                        return false;
                    }

                    return true;
                }),
        ];
    }
}
