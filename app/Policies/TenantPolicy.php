<?php

namespace App\Policies;

use App\Models\PlatformUser;
use App\Models\Tenant;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Companies are of the platform: only a person of the platform lists and creates them, and nobody opens,
 * changes or deletes one from a screen. The only thing of a company changed there is the monthly cap of its AI.
 */
class TenantPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $user instanceof PlatformUser;
    }

    public function create(Authenticatable $user): bool
    {
        return $user instanceof PlatformUser;
    }

    public function view(Authenticatable $user, Tenant $tenant): bool
    {
        return false;
    }

    public function update(Authenticatable $user, Tenant $tenant): bool
    {
        return false;
    }

    public function updateAiCap(Authenticatable $user, Tenant $tenant): bool
    {
        return $user instanceof PlatformUser;
    }

    public function delete(Authenticatable $user, Tenant $tenant): bool
    {
        return false;
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return false;
    }

    public function forceDelete(Authenticatable $user, Tenant $tenant): bool
    {
        return false;
    }

    public function restore(Authenticatable $user, Tenant $tenant): bool
    {
        return false;
    }
}
