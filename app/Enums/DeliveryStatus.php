<?php

namespace App\Enums;

/**
 * Where a message of the team or of the AI sent over WhatsApp is. It only moves forward; Meta may still report
 * a failure after accepting the message (outside the 24h window, number without WhatsApp).
 */
enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Enviando',
            self::Sent => 'Enviada',
            self::Delivered => 'Entregue',
            self::Read => 'Lida',
            self::Failed => 'Falhou',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Sent => 1,
            self::Delivered => 2,
            self::Read => 3,
            self::Failed => 4,
        };
    }

    /**
     * Whether a status reported by Meta may replace this one.
     */
    public function canBecome(self $next): bool
    {
        if ($this === self::Failed) {
            return false;
        }

        if ($next === self::Failed) {
            return $this !== self::Read;
        }

        return $next->rank() > $this->rank();
    }
}
