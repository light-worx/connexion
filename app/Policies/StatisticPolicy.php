<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Statistic;
use Illuminate\Auth\Access\HandlesAuthorization;

class StatisticPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Statistic');
    }

    public function view(AuthUser $authUser, Statistic $statistic): bool
    {
        return $authUser->can('View:Statistic');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Statistic');
    }

    public function update(AuthUser $authUser, Statistic $statistic): bool
    {
        return $authUser->can('Update:Statistic');
    }

    public function delete(AuthUser $authUser, Statistic $statistic): bool
    {
        return $authUser->can('Delete:Statistic');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Statistic');
    }

    public function restore(AuthUser $authUser, Statistic $statistic): bool
    {
        return $authUser->can('Restore:Statistic');
    }

    public function forceDelete(AuthUser $authUser, Statistic $statistic): bool
    {
        return $authUser->can('ForceDelete:Statistic');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:Statistic');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:Statistic');
    }

    public function replicate(AuthUser $authUser, Statistic $statistic): bool
    {
        return $authUser->can('Replicate:Statistic');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:Statistic');
    }

}