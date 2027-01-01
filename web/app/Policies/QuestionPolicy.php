<?php

namespace App\Policies;

use App\Models\Question;
use App\Models\User;

final class QuestionPolicy
{
    public function view(User $user, Question $question): bool
    {
        return $user->has('guru') && Question::availableTo($user)->whereKey($question->id)->exists();
    }

    public function update(User $user, Question $question): bool
    {
        return $user->id === $question->user_id && $this->view($user, $question);
    }
}
