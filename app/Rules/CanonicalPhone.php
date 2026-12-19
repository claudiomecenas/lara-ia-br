<?php

namespace App\Rules;

use App\Models\Contact;
use App\Models\ContactPhone;
use App\Support\PhoneNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A phone the system can normalize to its canonical E.164 form, not yet used by another
 * contact. The comparison runs on the canonical form, so "11 99999-0000" and
 * "+5511999990000" are the same phone.
 */
class CanonicalPhone implements ValidationRule
{
    /**
     * @param  bool  $unique  false checks only the format: the phone of a LaraTransfer client changes
     *                        through ChangeContactPhone, whose refusals say what to do (merge the contacts)
     */
    public function __construct(private ?int $ignoreContactId = null, private bool $unique = true) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $canonical = PhoneNormalizer::key(is_scalar($value) ? (string) $value : null);

        if ($canonical === null) {
            $fail('Informe um telefone válido, com DDD (ex.: 11 99999-0000 ou +55 11 99999-0000).');

            return;
        }

        if (! $this->unique) {
            return;
        }

        // One of the contact's own other numbers never becomes its primary by the plain save: the row
        // would stay, equal to the primary. A number among another contact's other numbers is allowed.
        if ($this->ignoreContactId !== null
            && ContactPhone::query()->where('contact_id', $this->ignoreContactId)->where('phone', $canonical)->exists()) {
            $fail('Este número já está no cadastro.');

            return;
        }

        $existing = Contact::findByPhoneWithTrashed($canonical);

        if ($existing !== null && $existing->id !== $this->ignoreContactId) {
            $fail($existing->trashed()
                ? 'Este telefone é de um contato na lixeira; restaure-o'
                : 'Já existe um contato com este telefone.');

            return;
        }

        // The simulator contacts hold phones of a reserved range and share the unique column.
        $simulated = Contact::query()->where('is_simulation', true)->where('phone', $canonical)->value('id');

        if ($simulated !== null && $simulated !== $this->ignoreContactId) {
            $fail('Este telefone é reservado ao simulador da Bela.');
        }
    }
}
