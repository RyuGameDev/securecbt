<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SebProfile extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['bek', 'ck', 'quit_key', 'path'];

    protected $casts = ['bek' => 'encrypted', 'ck' => 'encrypted', 'quit_key' => 'encrypted', 'active' => 'boolean'];

    public function scopeForExam(Builder $q, int $exam): Builder
    {
        return $q->where('active', 1)->where(fn ($q) => $q->where('exam_id', $exam)->orWhereNull('exam_id'));
    }
}
