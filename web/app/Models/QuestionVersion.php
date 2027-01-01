<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuestionVersion extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['key_data', 'explanation'];

    protected $casts = [
        'options' => 'array', 'prompts' => 'array', 'key_data' => 'array', 'category' => 'array',
        'weight' => 'float', 'shuffle' => 'boolean', 'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Versi soal tidak dapat diubah.'));
        static::deleting(fn () => throw new \LogicException('Versi soal tidak dapat dihapus.'));
    }
}
