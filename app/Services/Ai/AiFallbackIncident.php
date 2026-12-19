<?php

namespace App\Services\Ai;

/**
 * Um acionamento da reserva de IA relatado pelo n8n: qual recurso e provedor
 * falharam, por quê, e se a reserva também falhou.
 */
final readonly class AiFallbackIncident
{
    public function __construct(
        public string $feature,
        public string $provider,
        public string $reason,
        public ?int $status,
        public bool $paused,
        public bool $fallbackFailed,
        public ?string $fallbackReason = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toLogContext(): array
    {
        return [
            'recurso' => $this->feature,
            'provedor' => $this->provider,
            'motivo' => $this->reason,
            'codigo' => $this->status,
            'provedor_pausado' => $this->paused,
            'reserva_falhou' => $this->fallbackFailed,
            'motivo_reserva' => $this->fallbackReason,
        ];
    }
}
