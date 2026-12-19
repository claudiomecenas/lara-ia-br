<?php

namespace App\Http\Requests\Api\Integrations;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The `value` object of a Meta webhook, forwarded as is by the n8n. Only the shape is checked
 * here; the meaning of each message is read by InboundWhatsappMessage.
 */
class WhatsappInboundRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'messaging_product' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
            'contacts' => ['nullable', 'array'],
            'contacts.*' => ['array'],
            'statuses' => ['nullable', 'array'],
            'messages' => ['nullable', 'array'],
            'messages.*' => ['array'],
            'messages.*.id' => ['required', 'string', 'max:100'],
            'messages.*.from' => ['required', 'string', 'max:30'],
            'messages.*.type' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'messages.array' => 'O campo messages deve ser uma lista.',
            'messages.*.array' => 'Cada item de messages deve ser um objeto.',
            'messages.*.id.required' => 'Cada mensagem precisa do id da Meta.',
            'messages.*.from.required' => 'Cada mensagem precisa do remetente (from).',
            'contacts.array' => 'O campo contacts deve ser uma lista.',
            'statuses.array' => 'O campo statuses deve ser uma lista.',
            'metadata.array' => 'O campo metadata deve ser um objeto.',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function inboundMessages(): array
    {
        return $this->listOfObjects('messages');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function deliveryStatuses(): array
    {
        return $this->listOfObjects('statuses');
    }

    /**
     * Id of the company number that received the event, when Meta's metadata came along.
     */
    public function phoneNumberId(): ?string
    {
        $id = $this->input('metadata.phone_number_id');

        return is_scalar($id) && trim((string) $id) !== '' ? trim((string) $id) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function inboundContacts(): array
    {
        return $this->listOfObjects('contacts');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listOfObjects(string $key): array
    {
        $value = $this->input($key);

        if (! is_array($value)) {
            return [];
        }

        /** @var list<array<string, mixed>> $items */
        $items = array_values(array_filter($value, 'is_array'));

        return $items;
    }
}
