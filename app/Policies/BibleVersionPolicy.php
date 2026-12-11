<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\BibleVersion;
use Illuminate\Auth\Access\HandlesAuthorization;

class BibleVersionPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:BibleVersion');
    }

    public function view(AuthUser $authUser, BibleVersion $bibleVersion): bool
    {
        return $authUser->can('View:BibleVersion');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:BibleVersion');
    }

    public function update(AuthUser $authUser, BibleVersion $bibleVersion): bool
    {
        return $authUser->can('Update:BibleVersion');
    }

    public function delete(AuthUser $authUser, BibleVersion $bibleVersion): bool
    {
        return $authUser->can('Delete:BibleVersion');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:BibleVersion');
    }

    public function restore(AuthUser $authUser, BibleVersion $bibleVersion): bool
    {
        return $authUser->can('Restore:BibleVersion');
    }

    public function forceDelete(AuthUser $authUser, BibleVersion $bibleVersion): bool
    {
        return $authUser->can('ForceDelete:BibleVersion');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:BibleVersion');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:BibleVersion');
    }

    public function replicate(AuthUser $authUser, BibleVersion $bibleVersion): bool
    {
        return $authUser->can('Replicate:BibleVersion');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:BibleVersion');
    }

}