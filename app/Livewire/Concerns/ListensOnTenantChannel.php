<?php

namespace App\Livewire\Concerns;

use App\Support\TenantChannel;
use Livewire\Attributes\Computed;

/**
 * Lets a component listen to the real-time channel of the company of the host:
 * `#[On('echo-private:{tenantChannel},.event.name')]`. The name is worked out on the server at every
 * request and never travels in the state of the component.
 */
trait ListensOnTenantChannel
{
    #[Computed]
    public function tenantChannel(): string
    {
        return TenantChannel::name();
    }
}
