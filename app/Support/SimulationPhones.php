<?php

namespace App\Support;

use App\Models\Contact;
use Illuminate\Support\Facades\DB;

/**
 * Telefones sintéticos dos contatos do simulador: +55119 seguido de 8 dígitos sequenciais.
 * A faixa não colide com celulares reais (o 9º dígito seguido de 0 não é atribuído).
 */
class SimulationPhones
{
    private const string PREFIX = '+55119';

    /**
     * O próximo telefone livre da faixa: o maior já usado mais um. A consulta trava a linha do
     * maior telefone; chame dentro da transação que cria o contato para a trava valer até o commit.
     * O PostgreSQL não aceita FOR UPDATE com agregado, por isso a consulta ordena e pega o primeiro
     * em vez de usar max().
     */
    public static function next(): string
    {
        return DB::transaction(function (): string {
            $highest = Contact::query()
                ->where('is_simulation', true)
                ->orderByDesc('phone')
                ->lockForUpdate()
                ->value('phone');

            $sequence = is_string($highest) ? (int) substr($highest, strlen(self::PREFIX)) : 0;

            return sprintf('%s%08d', self::PREFIX, $sequence + 1);
        });
    }
}
