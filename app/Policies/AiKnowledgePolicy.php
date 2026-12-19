<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AiKnowledge;
use App\Models\User;

/**
 * What the team teaches the AI reaches every lead at once, so seeing and changing it needs the
 * permission to teach the AI (Gerente and Administrador start with it).
 */
class AiKnowledgePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->teaches($user);
    }

    public function view(User $user, AiKnowledge $knowledge): bool
    {
        return $this->teaches($user);
    }

    public function create(User $user): bool
    {
        return $this->teaches($user);
    }

    public function update(User $user, AiKnowledge $knowledge): bool
    {
        return $this->teaches($user);
    }

    public function delete(User $user, AiKnowledge $knowledge): bool
    {
        return $this->teaches($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->teaches($user);
    }

    private function teaches(User $user): bool
    {
        return $user->can(Permission::TeachAi->value);
    }
}
