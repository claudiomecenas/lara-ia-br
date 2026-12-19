<?php

namespace App\Livewire\Chat;

use App\Actions\Contacts\AddContactEmail;
use App\Actions\Contacts\AddContactPhone;
use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\FixContactEmailTypo;
use App\Actions\Contacts\MakeContactEmailPrimary;
use App\Actions\Contacts\MergeContacts;
use App\Actions\Contacts\RemoveContactEmail;
use App\Actions\Contacts\RemoveContactPhone;
use App\Actions\Contacts\RetryLaraTransferPhonePush;
use App\Actions\Contacts\ReviewContactEmailAlert;
use App\Actions\Contacts\UpdateContactProfile;
use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Enums\ContactPhoneKind;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\User;
use App\Support\ContactDuplicates;
use App\Support\ContactEmails;
use App\Support\EmailExtractor;
use App\Support\LocalTime;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The customer profile of the Chat: name, phones, emails, UF, city, type, birthday and offers consent, the
 * possible duplicates and the merge window. Every change goes through the contact Actions; the panel only
 * turns their refusals into messages.
 *
 * @property-read Contact $contact
 * @property-read list<array{id: int, email: string, source: string, primary: bool, active: bool, pending: bool, alert: ?string, alert_label: ?string, suggestion: ?string, other_owner: ?string}> $rows
 */
class ContactProfilePanel extends Component
{
    #[Locked]
    public int $contactId;

    /** @var array{name: string, uf: string, city: string, person_type: string, birthday: string, marketing_consent: string} */
    public array $form = ['name' => '', 'uf' => '', 'city' => '', 'person_type' => '', 'birthday' => '', 'marketing_consent' => 'unknown'];

    public string $newEmail = '';

    public string $newPhone = '';

    public string $newPhoneKind = 'other';

    /** The contact on the other side of the merge; the window is open when set or while choosing. */
    public ?int $mergeWithId = null;

    /** The choice step of the merge window: the search, or the owners of an email. */
    public bool $mergeChoosing = false;

    /** While choosing among the owners of this email (instead of searching). */
    public ?int $mergeEmailId = null;

    public string $mergeSearch = '';

    /** The canonical phone chosen as the primary one. */
    public string $mergePrimary = '';

    public string $mergeKind = 'previous';

    private const int MERGE_SEARCH_MIN = 3;

    private const int MERGE_SEARCH_LIMIT = 8;

    public function mount(int $contactId): void
    {
        $this->contactId = $contactId;
        $contact = $this->contact;
        $this->authorize('view', $contact);

        $this->fillForm();
    }

    private function fillForm(): void
    {
        $contact = $this->contact;

        $this->form = [
            'name' => $contact->name,
            'uf' => $contact->uf_is_manual ? (string) $contact->uf : '',
            'city' => (string) $contact->city,
            'person_type' => $contact->person_type->value ?? '',
            'birthday' => $contact->birthday?->format('Y-m-d') ?? '',
            'marketing_consent' => $contact->marketing_consent->value,
        ];
    }

    #[Computed]
    public function contact(): Contact
    {
        return Contact::query()->withTrashed()->findOrFail($this->contactId);
    }

    /**
     * The addresses shown, ready for the view: every one not removed (the usable ones and the suspected typos
     * still waiting), the primary first.
     *
     * @return list<array{id: int, email: string, source: string, primary: bool, active: bool, pending: bool, alert: ?string, alert_label: ?string, suggestion: ?string, other_owner: ?string}>
     */
    #[Computed]
    public function rows(): array
    {
        $primary = $this->contact->email === null ? null : ContactEmails::normalize($this->contact->email);

        $emails = ContactEmail::query()
            ->where('contact_id', $this->contactId)
            ->whereNull('removed_at')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (ContactEmail $row): int => $row->email === $primary ? 0 : 1)
            ->values();

        $owners = $this->otherOwners(array_values($emails
            ->filter(fn (ContactEmail $row): bool => $row->alert === ContactEmailAlert::OtherContact && $row->reviewed_at === null)
            ->map(fn (ContactEmail $row): string => $row->email)
            ->all()));

        return array_values($emails->map(function (ContactEmail $row) use ($primary, $owners): array {
            $alert = $row->reviewed_at === null ? $row->alert : null;
            $pending = $alert !== null;
            $source = $row->source->label();

            if ($row->source === ContactEmailSource::Conversation && $row->created_at !== null) {
                $source .= ' · '.LocalTime::format($row->created_at, 'd/m');
            }

            return [
                'id' => $row->id,
                'email' => $row->email,
                'source' => $source,
                'primary' => $row->email === $primary,
                'active' => $row->isActive(),
                'pending' => $pending,
                'alert' => $alert?->value,
                'alert_label' => $alert?->label(),
                'suggestion' => $alert === ContactEmailAlert::SuspectedTypo ? EmailExtractor::suspectedTypo($row->email) : null,
                'other_owner' => $alert === ContactEmailAlert::OtherContact ? ($owners[$row->email] ?? null) : null,
            ];
        })->all());
    }

    public function save(): void
    {
        $this->attempt(function (): void {
            app(UpdateContactProfile::class)->handle($this->contact, $this->currentUser(), [
                'name' => $this->form['name'],
                'uf' => $this->form['uf'],
                'city' => $this->form['city'],
                'person_type' => $this->form['person_type'],
                'birthday' => $this->form['birthday'],
                'marketing_consent' => $this->form['marketing_consent'],
            ]);

            unset($this->contact);
            $this->fillForm();

            Notification::make()->success()->title('Cadastro salvo')->send();
        });
    }

    public function addEmail(): void
    {
        $this->resetErrorBag('newEmail');

        try {
            app(AddContactEmail::class)->handle($this->contact, $this->currentUser(), $this->newEmail);
        } catch (ContactActionNotAllowed $exception) {
            $this->addError('newEmail', $exception->getMessage());

            return;
        } catch (ValidationException $exception) {
            $this->addError('newEmail', $exception->validator->errors()->first());

            return;
        } catch (AuthorizationException) {
            $this->notifyDenied();

            return;
        }

        $this->newEmail = '';
        $this->saved();
    }

    public function removeEmail(int $id): void
    {
        $row = $this->ownEmail($id);

        $this->attempt(fn () => app(RemoveContactEmail::class)->handle($row, $this->currentUser()));
    }

    public function makePrimary(int $id): void
    {
        $row = $this->ownEmail($id);

        $this->attempt(fn () => app(MakeContactEmailPrimary::class)->handle($row, $this->currentUser()));
    }

    public function review(int $id): void
    {
        $row = $this->ownEmail($id);

        $this->attempt(fn () => app(ReviewContactEmailAlert::class)->handle($row, $this->currentUser()));
    }

    /** Swaps a suspected typo for the suggested address. */
    public function fixTypo(int $id): void
    {
        $row = $this->ownEmail($id);

        $this->attempt(function () use ($row): void {
            app(FixContactEmailTypo::class)->handle($row, $this->currentUser());
        });
    }

    /**
     * The numbers that are not the primary one, ready for the view.
     *
     * @return list<array{id: int, phone: string, kind: string}>
     */
    #[Computed]
    public function otherPhones(): array
    {
        return array_values(ContactPhone::query()
            ->where('contact_id', $this->contactId)
            ->latest('created_at')
            ->latest('id')
            ->get()
            ->map(fn (ContactPhone $row): array => [
                'id' => $row->id,
                'phone' => PhoneNormalizer::format($row->phone) ?? $row->phone,
                'kind' => $row->kind->label(),
            ])
            ->all());
    }

    /**
     * The possible duplicates: an email of another contact still waiting (one entry per address, with the
     * first other owner), the primary registered on another contact and the LaraTransfer conflict.
     *
     * @return list<array{reason: 'email'|'phone'|'laratransfer', text: string, contact_id: int, email_id: ?int}>
     */
    #[Computed]
    public function duplicates(): array
    {
        $warnings = [];

        foreach ($this->rows as $row) {
            if ($row['alert'] !== ContactEmailAlert::OtherContact->value) {
                continue;
            }

            $owners = $this->emailOwners($row['email']);

            if ($owners === []) {
                continue;
            }

            $warnings[] = [
                'reason' => 'email',
                'text' => "Também está no cadastro de {$owners[0]['name']}.",
                'contact_id' => $owners[0]['id'],
                'email_id' => $row['id'],
            ];
        }

        foreach (ContactDuplicates::byPhone($this->contact) as $warning) {
            $warnings[] = [...$warning, 'email_id' => null];
        }

        return $warnings;
    }

    public function canMerge(): bool
    {
        return auth()->user()?->can('merge', Contact::class) ?? false;
    }

    /** Opens the merge window with the other contact, or at the search when none is given. */
    public function openMerge(?int $otherContactId = null): void
    {
        if (! $this->canMerge()) {
            return;
        }

        $this->cancelMerge();

        if ($otherContactId !== null) {
            $this->chooseMerge($otherContactId);

            return;
        }

        $this->mergeChoosing = true;
    }

    /** From an email alert: straight to the single other owner, or to the choice among several. */
    public function openMergeForEmail(int $emailId): void
    {
        if (! $this->canMerge()) {
            return;
        }

        $row = $this->ownEmail($emailId);
        $owners = $this->emailOwners($row->email);

        if ($owners === []) {
            Notification::make()->warning()->title('Este e-mail não está em outro contato.')->send();

            return;
        }

        if (count($owners) === 1) {
            $this->openMerge($owners[0]['id']);

            return;
        }

        $this->cancelMerge();
        $this->mergeChoosing = true;
        $this->mergeEmailId = $row->id;
    }

    /**
     * The contacts to choose from: the other owners of the email, or up to 8 found by name or by digits of the
     * primary or of another number. Never this contact, a simulation or the trash.
     *
     * @return list<array{id: int, name: string, phone: string}>
     */
    public function mergeCandidates(): array
    {
        if (! $this->canMerge()) {
            return [];
        }

        if ($this->mergeEmailId !== null) {
            $row = ContactEmail::query()->where('contact_id', $this->contactId)->find($this->mergeEmailId);

            return $row === null ? [] : $this->emailOwners($row->email);
        }

        $search = trim($this->mergeSearch);

        if (mb_strlen($search) < self::MERGE_SEARCH_MIN) {
            return [];
        }

        $digits = PhoneNormalizer::digits($search);
        $escaped = addcslashes($search, '%_\\');

        return array_values(Contact::query()
            ->real()
            ->whereKeyNot($this->contactId)
            ->where(function ($where) use ($escaped, $digits): void {
                $where->whereRaw('unaccent(lower(name)) like unaccent(lower(?))', ["%{$escaped}%"]);

                if (strlen($digits) >= self::MERGE_SEARCH_MIN) {
                    $where->orWhere('phone', 'like', "%{$digits}%")
                        ->orWhereHas('phones', fn ($phones) => $phones->where('phone', 'like', "%{$digits}%"));
                }
            })
            ->orderBy('name')
            ->limit(self::MERGE_SEARCH_LIMIT)
            ->get(['id', 'name', 'phone'])
            ->map(fn (Contact $contact): array => $this->candidate($contact))
            ->all());
    }

    public function chooseMerge(int $contactId): void
    {
        if (! $this->canMerge()) {
            return;
        }

        $other = Contact::query()->real()->whereKeyNot($this->contactId)->findOrFail($contactId);

        $this->mergeWithId = $other->id;
        $this->mergeChoosing = false;
        $this->mergeEmailId = null;
        $this->mergePrimary = $this->contact->phone;
        $this->mergeKind = ContactPhoneKind::Previous->value;
    }

    /**
     * The two sides of the window, this contact first.
     *
     * @return list<array{id: int, name: string, phone: string, phone_label: string, client: bool, status: string, history: string, emails: list<string>}>
     */
    public function mergeSides(): array
    {
        if ($this->mergeWithId === null) {
            return [];
        }

        $other = Contact::query()->withTrashed()->find($this->mergeWithId);

        return $other === null ? [] : [$this->side($this->contact), $this->side($other)];
    }

    public function confirmMerge(): void
    {
        if ($this->mergeWithId === null) {
            return;
        }

        $other = Contact::query()->withTrashed()->findOrFail($this->mergeWithId);
        $kind = ContactPhoneKind::tryFrom($this->mergeKind) ?? ContactPhoneKind::Previous;

        $this->attempt(function () use ($other, $kind): void {
            $kept = app(MergeContacts::class)->handle($this->contact, $other, $this->mergePrimary, $kind, $this->currentUser());

            // The contact on screen may have been the absorbed one: the panel follows the one that stayed.
            $this->contactId = $kept->id;
            unset($this->contact);
            $this->cancelMerge();
            $this->fillForm();

            Notification::make()->success()->title('Contatos unidos.')->send();
        });
    }

    public function cancelMerge(): void
    {
        $this->mergeWithId = null;
        $this->mergeChoosing = false;
        $this->mergeEmailId = null;
        $this->mergeSearch = '';
        $this->mergePrimary = '';
        $this->mergeKind = ContactPhoneKind::Previous->value;
    }

    public function addPhone(): void
    {
        $this->resetErrorBag('newPhone');
        $kind = ContactPhoneKind::tryFrom($this->newPhoneKind) ?? ContactPhoneKind::Other;

        try {
            app(AddContactPhone::class)->handle($this->contact, $this->newPhone, $kind, $this->currentUser());
        } catch (ContactActionNotAllowed $exception) {
            $this->addError('newPhone', $exception->getMessage());

            return;
        } catch (AuthorizationException) {
            $this->notifyDenied();

            return;
        }

        $this->newPhone = '';
        $this->saved();
    }

    public function removePhone(int $id): void
    {
        $row = ContactPhone::query()->where('contact_id', $this->contactId)->findOrFail($id);

        $this->attempt(fn () => app(RemoveContactPhone::class)->handle($row, $this->currentUser()));
    }

    /** "Tentar de novo": sends the pending phone correction to LaraTransfer once more. */
    public function retryLaraTransfer(): void
    {
        $this->attempt(fn () => app(RetryLaraTransferPhonePush::class)->handle($this->contact, $this->currentUser()));
    }

    public function render(): View
    {
        return view('livewire.chat.contact-profile-panel');
    }

    /**
     * Name of the other contact that has each address, in one query (first owner by row id).
     *
     * @param  list<string>  $emails
     * @return array<string, string>
     */
    private function otherOwners(array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        $owners = [];

        ContactEmail::active()
            ->whereIn('email', $emails)
            ->where('contact_id', '!=', $this->contactId)
            ->whereHas('contact', fn ($query) => $query->where('is_simulation', false)->whereNull('deleted_at'))
            ->with('contact')
            ->orderBy('id')
            ->get()
            ->each(function (ContactEmail $row) use (&$owners): void {
                $owners[$row->email] ??= $row->contact->name;
            });

        return $owners;
    }

    /**
     * The other real contacts, out of the trash, with this address active, in row order.
     *
     * @return list<array{id: int, name: string, phone: string}>
     */
    private function emailOwners(string $email): array
    {
        $owners = [];

        ContactEmail::active()
            ->where('email', $email)
            ->where('contact_id', '!=', $this->contactId)
            ->whereHas('contact', fn ($query) => $query->where('is_simulation', false)->whereNull('deleted_at'))
            ->with('contact')
            ->orderBy('id')
            ->get()
            ->each(function (ContactEmail $row) use (&$owners): void {
                $owners[$row->contact_id] ??= $this->candidate($row->contact);
            });

        return array_values($owners);
    }

    /**
     * @return array{id: int, name: string, phone: string}
     */
    private function candidate(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'phone' => PhoneNormalizer::format($contact->phone) ?? $contact->phone,
        ];
    }

    /**
     * One side of the merge window.
     *
     * @return array{id: int, name: string, phone: string, phone_label: string, client: bool, status: string, history: string, emails: list<string>}
     */
    private function side(Contact $contact): array
    {
        $conversations = Conversation::withLegacy()->where('contact_id', $contact->id);
        $count = (clone $conversations)->count();
        $since = (clone $conversations)->min('opened_at');

        $history = 'Nenhuma conversa';

        if ($count > 0) {
            $history = $count === 1 ? '1 conversa' : "{$count} conversas";

            if ($since !== null) {
                $first = LocalTime::of(CarbonImmutable::parse((string) $since));
                $history .= ' · desde '.($first->year === LocalTime::now()->year ? $first->format('d/m') : $first->format('Y'));
            }
        }

        $transfers = (int) $contact->laratransfer_transfers;
        $client = $contact->laratransfer_client_id !== null;

        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'phone' => $contact->phone,
            'phone_label' => PhoneNormalizer::format($contact->phone) ?? $contact->phone,
            'client' => $client,
            'status' => $client ? 'Cliente · '.$transfers.($transfers === 1 ? ' transfer' : ' transfers') : 'Lead novo',
            'history' => $history,
            'emails' => array_values(ContactEmail::active()->where('contact_id', $contact->id)->orderBy('id')->pluck('email')->all()),
        ];
    }

    private function ownEmail(int $id): ContactEmail
    {
        return ContactEmail::query()->where('contact_id', $this->contactId)->findOrFail($id);
    }

    /**
     * @param  Closure(): void  $operation
     */
    private function attempt(Closure $operation): void
    {
        try {
            $operation();
        } catch (ContactActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title($exception->validator->errors()->first())->send();

            return;
        } catch (AuthorizationException) {
            $this->notifyDenied();

            return;
        }

        $this->saved();
    }

    private function saved(): void
    {
        unset($this->contact, $this->rows, $this->otherPhones, $this->duplicates);
        $this->dispatch('contact-profile-saved');
    }

    private function notifyDenied(): void
    {
        Notification::make()->danger()->title('Você não tem permissão para mudar este cadastro.')->send();
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
