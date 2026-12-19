<?php

namespace App\Services\LaraTransfer;

final readonly class ClientPhoneUpdate
{
    public function __construct(
        public ClientPhoneUpdateStatus $status,
        public bool $noteSaved = true,
        public ?string $conflictName = null,
    ) {}
}
