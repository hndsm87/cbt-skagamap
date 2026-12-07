<?php

namespace App\Policies;

use App\Models\ExamPackage;
use App\Models\User;

class ExamPackagePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasAnyRole(['superadmin', 'admin'])) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, ExamPackage $examPackage): bool
    {
        if ($user->hasAnyRole(['panitia_ujian', 'operator_ujian'])) {
            return true;
        }

        return $examPackage->created_by === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('panitia_ujian') || $user->isTeacher();
    }

    public function update(User $user, ExamPackage $examPackage): bool
    {
        return $examPackage->created_by === $user->id
            || $user->hasRole('panitia_ujian');
    }

    public function delete(User $user, ExamPackage $examPackage): bool
    {
        return $examPackage->created_by === $user->id;
    }
}
