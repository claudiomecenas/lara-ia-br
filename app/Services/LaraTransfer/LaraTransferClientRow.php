<?php

namespace App\Services\LaraTransfer;

use App\Enums\LaraTransferClientType;

final readonly class LaraTransferClientRow
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $phone,
        public string $rawPhone,
        public ?string $email,
        public ?string $city,
        public ?string $state,
        public ?LaraTransferClientType $type,
        public int $transfers,
    ) {}
}
