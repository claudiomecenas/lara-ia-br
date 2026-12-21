<?php

namespace App\Services\Whatsapp;

/**
 * A message template of the WhatsApp account, as Meta lists it. Category and status keep the text Meta gave
 * (`UTILITY`, `APPROVED`); the components keep their raw shape, for whoever decides whether it can be used.
 */
final readonly class MetaTemplate
{
    /**
     * @param  list<array<string, mixed>>  $components
     */
    public function __construct(
        public string $name,
        public string $language,
        public string $category,
        public string $status,
        public array $components = [],
    ) {}

    /**
     * The text of the `BODY` component, or null when the template has none.
     */
    public function body(): ?string
    {
        foreach ($this->components as $component) {
            if (($component['type'] ?? null) === 'BODY' && is_string($component['text'] ?? null)) {
                return $component['text'];
            }
        }

        return null;
    }
}
