<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\MediaFile;
use Illuminate\Auth\Access\HandlesAuthorization;

class MediaFilePolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:MediaFile');
    }

    public function view(AuthUser $authUser, MediaFile $mediaFile): bool
    {
        return $authUser->can('View:MediaFile');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:MediaFile');
    }

    public function update(AuthUser $authUser, MediaFile $mediaFile): bool
    {
        return $authUser->can('Update:MediaFile');
    }

    public function delete(AuthUser $authUser, MediaFile $mediaFile): bool
    {
        return $authUser->can('Delete:MediaFile');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:MediaFile');
    }

    public function restore(AuthUser $authUser, MediaFile $mediaFile): bool
    {
        return $authUser->can('Restore:MediaFile');
    }

    public function forceDelete(AuthUser $authUser, MediaFile $mediaFile): bool
    {
        return $authUser->can('ForceDelete:MediaFile');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:MediaFile');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:MediaFile');
    }

    public function replicate(AuthUser $authUser, MediaFile $mediaFile): bool
    {
        return $authUser->can('Replicate:MediaFile');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:MediaFile');
    }

}