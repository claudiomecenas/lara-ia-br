<?php

namespace App\Services\LaraTransfer;

final readonly class ClientsPage
{
    /**
     * @param  list<LaraTransferClientRow>  $rows
     */
    public function __construct(
        public array $rows,
        public int $lastPage,
        public int $total,
    ) {}
}
