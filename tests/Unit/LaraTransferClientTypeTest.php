<?php

use App\Enums\LaraTransferClientType;

it('has the agreed labels and CSV values', function () {
    expect(LaraTransferClientType::PF->label())->toBe('Pessoa Física')
        ->and(LaraTransferClientType::PJ->label())->toBe('Pessoa Jurídica')
        ->and(LaraTransferClientType::Partners->label())->toBe('Parceiro B2B')
        ->and(LaraTransferClientType::International->label())->toBe('Internacional')
        ->and(LaraTransferClientType::PF->csv())->toBe('PF')
        ->and(LaraTransferClientType::PJ->csv())->toBe('PJ')
        ->and(LaraTransferClientType::Partners->csv())->toBe('PARCEIRO')
        ->and(LaraTransferClientType::International->csv())->toBe('INTERNACIONAL');
});
