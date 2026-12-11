<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Mission;
use Illuminate\Auth\Access\HandlesAuthorization;

class MissionPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Mission');
    }

    public function view(AuthUser $authUser, Mission $mission): bool
    {
        return $authUser->can('View:Mission');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Mission');
    }

    public function update(AuthUser $authUser, Mission $mission): bool
    {
        return $authUser->can('Update:Mission');
    }

    public function delete(AuthUser $authUser, Mission $mission): bool
    {
        return $authUser->can('Delete:Mission');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Mission');
    }

    public function restore(AuthUser $authUser, Mission $mission): bool
    {
        return $authUser->can('Restore:Mission');
    }

    public function forceDelete(AuthUser $authUser, Mission $mission): bool
    {
        return $authUser->can('ForceDelete:Mission');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Mission');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Mission');
    }

    public function replicate(AuthUser $authUser, Mission $mission): bool
    {
        return $authUser->can('Replicate:Mission');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Mission');
    }

}