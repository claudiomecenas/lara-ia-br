<?php

namespace App\Enums;

enum MessageKind: string
{
    case Text = 'text';
    case Audio = 'audio';
    case Image = 'image';
    case Document = 'document';
    case Sticker = 'sticker';
    case Location = 'location';
    case Contacts = 'contacts';
    case Unsupported = 'unsupported';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Texto',
            self::Audio => 'Áudio',
            self::Image => 'Imagem',
            self::Document => 'Documento',
            self::Sticker => 'Figurinha',
            self::Location => 'Localização',
            self::Contacts => 'Contato',
            self::Unsupported => 'Não suportada',
        };
    }

    /**
     * Whether the media behind this kind is downloaded from Meta and stored on S3.
     */
    public function downloadsMedia(): bool
    {
        return in_array($this, [self::Audio, self::Image, self::Document], true);
    }
}
