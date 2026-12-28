<?php

namespace App\Policies;

use App\Models\Folder;
use App\Models\User;

class AdminRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAdminRecords');
    }

    public function view(User $user, Folder $record): bool
    {
        return $user->can('viewAdminRecords');
    }

    public function create(User $user): bool
    {
        return $user->can('createAdminRecords');
    }

    public function update(User $user, Folder $record): bool
    {
        return $user->can('editAdminRecords');
    }

    public function delete(User $user, Folder $record): bool
    {
        return $user->can('deleteAdminRecords');
    }

    public function restore(User $user, Folder $record): bool
    {
        return $this->delete($user, $record);
    }

    public function forceDelete(User $user, Folder $record): bool
    {
        return $this->delete($user, $record);
    }
}
