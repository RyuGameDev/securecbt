<?php

namespace App\Models;

use App\Support\Academics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Question extends Model
{
    protected $guarded = ['id'];

    public function current(): HasOne
    {
        return $this->hasOne(QuestionVersion::class)->latestOfMany('version');
    }

    public function scopeAvailableTo(Builder $query, User $teacher): Builder
    {
        $assignments = Academics::assignments($teacher->id)->selectRaw('1')->whereColumn('t.subject_id', 'questions.subject_id')
            ->whereColumn('c.grade_level_id', 'questions.grade_level_id');

        return $query->whereExists($assignments->select('t.id'))->where(function ($q) use ($teacher) {
            $q->where('questions.user_id', $teacher->id)->orWhereIn('questions.id', DB::table('question_shares')->select('question_id')->where('user_id', $teacher->id));
        });
    }
}
