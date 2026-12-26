<?php

namespace App\Modules\Patients\Policies;

use App\Modules\Users\Models\User;

class PatientPolicy
{
    public function view(User $user): bool
    {
        return $user->hasPermission('patients.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('patients.create');
    }

    public function update(User $user): bool
    {
        return $user->hasPermission('patients.update');
    }

    public function archive(User $user): bool
    {
        return $user->hasPermission('patients.archive');
    }

    public function delete(User $user): bool
    {
        return $user->hasPermission('patients.delete');
    }

    /**
     * Finans verisi (bakiye/ödemeler) ayrı yetki ister.
     */
    public function viewFinance(User $user): bool
    {
        return $user->hasPermission('patients.finance.view');
    }

    /**
     * Hassas notlar ayrı permission ile korunur (KVKK).
     */
    public function manageSensitiveNotes(User $user): bool
    {
        return $user->hasPermission('patients.notes.manage');
    }

    public function manageDocuments(User $user): bool
    {
        return $user->hasPermission('patients.documents.manage');
    }

    public function manageContacts(User $user): bool
    {
        return $user->hasPermission('patients.contacts.manage');
    }
}
