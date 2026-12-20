<?php

namespace App\Actions\Tenants;

use RuntimeException;
use Throwable;

/**
 * A company was not created. The message (in Portuguese) is shown to whoever ran the creation; it says
 * what was refused or which step failed, and never carries the password nor the API secret.
 *
 * The state tells what is left behind: nothing was created (refusal), everything the run created was undone,
 * or the company stayed not ready (the undoing itself failed) and answers nowhere until it is created again.
 */
class TenantCreationFailed extends RuntimeException
{
    public const string STATE_REFUSED = 'nada foi criado';

    public const string STATE_UNDONE = 'desfeita';

    public const string STATE_NOT_READY = 'não pronta';

    /**
     * @param  string  $step  the step that refused or failed, one of the STEP_ constants of CreateTenant
     * @param  string  $state  one of the STATE_ constants
     * @param  string|null  $field  the refused field, in Portuguese; null when no field was refused
     * @param  string|null  $database  the database that already existed; null when that was not the reason
     */
    final public function __construct(
        string $message,
        public readonly string $step,
        public readonly string $state,
        public readonly ?string $field = null,
        public readonly ?string $database = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * One of the given values is not acceptable: nothing was created.
     */
    public static function refused(string $field, string $reason): self
    {
        return new self(
            "O campo \"{$field}\" foi recusado: {$reason}",
            CreateTenant::STEP_VALIDATE,
            self::STATE_REFUSED,
            field: $field,
        );
    }

    /**
     * The database the company would use is already there and belongs to no company: it is never touched.
     */
    public static function existingDatabase(string $database): self
    {
        return new self(
            "O banco \"{$database}\" já existe e não pertence a nenhuma empresa. Ele não foi alterado; escolha outro subdomínio ou confira esse banco.",
            CreateTenant::STEP_VALIDATE,
            self::STATE_REFUSED,
            database: $database,
        );
    }

    /**
     * A step failed after the creation started.
     */
    public static function atStep(string $step, string $state, Throwable $cause): self
    {
        $ending = $state === self::STATE_UNDONE
            ? 'Tudo o que esta execução criou foi desfeito.'
            : 'Não foi possível desfazer tudo: a empresa ficou não pronta e não atende em nenhum endereço. Rode a criação de novo com o mesmo subdomínio para limpar e recriar.';

        return new self(
            "A criação da empresa falhou no passo \"{$step}\". Estado final: {$state}. {$ending}",
            $step,
            $state,
            previous: $cause,
        );
    }

    public function isRefusal(): bool
    {
        return $this->state === self::STATE_REFUSED;
    }
}
