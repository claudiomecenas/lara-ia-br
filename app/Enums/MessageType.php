<?php

namespace App\Enums;

enum MessageType: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';
    case Ai = 'ai';
    case Note = 'note';
    case Event = 'event';

    public function label(): string
    {
        return match ($this) {
            self::Inbound => 'Cliente',
            self::Outbound => 'Atendente',
            self::Ai => 'IA',
            self::Note => 'Nota interna',
            self::Event => 'Evento',
        };
    }

    /**
     * Whether a message of this type updates the conversation preview and last activity time.
     */
    public function countsAsActivity(): bool
    {
        return in_array($this, [self::Inbound, self::Outbound, self::Ai], true);
    }
}
