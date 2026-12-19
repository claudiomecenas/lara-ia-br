<?php

namespace App\Actions\Contacts;

use App\Enums\ContactPersonType;
use App\Enums\MarketingConsent;
use App\Models\Contact;
use App\Models\User;
use App\Support\BrazilianStates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class UpdateContactProfile
{
    use LocksContact;

    /** Sizes of the `contacts.name` and `contacts.city` columns. */
    public const int NAME_MAX = 150;

    public const int CITY_MAX = 120;

    /**
     * @param  array{name: string, uf: ?string, city: ?string, person_type: ?string, birthday: ?string, marketing_consent: string}  $data
     */
    public function handle(Contact $contact, User $actor, array $data): void
    {
        DB::transaction(function () use ($contact, $actor, $data): void {
            $locked = $this->lockContact($contact->id, $actor);

            $name = trim($data['name']);
            if ($name === '') {
                throw new ContactActionNotAllowed('Informe o nome do contato.');
            }

            if (mb_strlen($name) > self::NAME_MAX) {
                throw new ContactActionNotAllowed('O nome vai até '.self::NAME_MAX.' caracteres.');
            }

            $city = $this->blank($data['city']);
            if ($city !== null && mb_strlen($city) > self::CITY_MAX) {
                throw new ContactActionNotAllowed('A cidade vai até '.self::CITY_MAX.' caracteres.');
            }

            $uf = $this->blank($data['uf']);
            if ($uf !== null) {
                $uf = mb_strtoupper($uf);
                if (! array_key_exists($uf, BrazilianStates::all())) {
                    throw new ContactActionNotAllowed('UF inválida.');
                }
            }

            $personType = $this->blank($data['person_type']);
            $personTypeEnum = null;
            if ($personType !== null) {
                $personTypeEnum = ContactPersonType::tryFrom($personType)
                    ?? throw new ContactActionNotAllowed('Tipo de pessoa inválido.');
            }

            $consent = MarketingConsent::tryFrom($data['marketing_consent'])
                ?? throw new ContactActionNotAllowed('Opção de marketing inválida.');

            $rawBirthday = $this->blank($data['birthday']);
            $birthday = $rawBirthday === null ? null : $this->parseBirthday($rawBirthday);

            $consentChanged = $locked->marketing_consent !== $consent;

            $locked->name = $name;
            $locked->city = $city;
            $locked->person_type = $personTypeEnum;
            $locked->birthday = $birthday;
            $locked->marketing_consent = $consent;

            if ($consentChanged) {
                $locked->marketing_consent_at = now();
            }

            // The UF goes last, after anything that could touch the phone.
            if ($uf === null) {
                $locked->uf_is_manual = false;
                $locked->uf = BrazilianStates::fromPhone($locked->phone);
            } else {
                $locked->uf_is_manual = true;
                $locked->uf = $uf;
            }

            $locked->save();

            $this->notifyScreens($locked);
        });
    }

    private function blank(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    private function parseBirthday(string $value): CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            $date = null;
        }

        if ($date === null || $date->format('Y-m-d') !== $value || $date->isFuture()) {
            throw new ContactActionNotAllowed('Data de nascimento inválida.');
        }

        return $date;
    }
}
