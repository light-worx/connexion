<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BookingRequest;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class BookingRequestPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:BookingRequest');
    }

    public function view(AuthUser $authUser, BookingRequest $bookingRequest): bool
    {
        return $authUser->can('View:BookingRequest');
    }

    public function update(AuthUser $authUser, BookingRequest $bookingRequest): bool
    {
        return $authUser->can('Update:BookingRequest');
    }

    // Requests are only created online, and are kept as a record
    public function create(AuthUser $authUser): bool
    {
        return false;
    }

    public function delete(AuthUser $authUser, BookingRequest $bookingRequest): bool
    {
        return false;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return false;
    }
}