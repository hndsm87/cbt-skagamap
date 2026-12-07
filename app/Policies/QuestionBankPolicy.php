<?php

namespace App\Policies;

use App\Models\QuestionBank;
use App\Models\User;

class QuestionBankPolicy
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

    public function view(User $user, QuestionBank $questionBank): bool
    {
        if ($user->hasAnyRole(['panitia_ujian', 'operator_ujian'])) {
            return true;
        }

        return $questionBank->created_by === $user->id
            || ($questionBank->is_shared && $user->isTeacher());
    }

    public function create(User $user): bool
    {
        return $user->hasRole('panitia_ujian') || $user->isTeacher();
    }

    public function update(User $user, QuestionBank $questionBank): bool
    {
        return $questionBank->created_by === $user->id
            || $user->hasRole('panitia_ujian');
    }

    public function delete(User $user, QuestionBank $questionBank): bool
    {
        return $questionBank->created_by === $user->id;
    }
}
