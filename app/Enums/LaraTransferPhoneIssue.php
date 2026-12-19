<?php

namespace App\Enums;

enum LaraTransferPhoneIssue: string
{
    case Unavailable = 'unavailable';
    case PhoneTaken = 'phone_taken';
    case ClientMissing = 'client_missing';
    case NoteNotSaved = 'note_not_saved';

    public function label(): string
    {
        return match ($this) {
            self::Unavailable => 'LaraTransfer fora do ar',
            self::PhoneTaken => 'O número já é de outro cliente no LaraTransfer',
            self::ClientMissing => 'Cliente não encontrado no LaraTransfer',
            self::NoteNotSaved => 'Telefone corrigido; a observação não coube no LaraTransfer',
        };
    }
}
