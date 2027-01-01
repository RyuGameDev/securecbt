<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Exam extends Model
{
    public const KINDS = [
        'harian' => 'Ulangan harian', 'pts' => 'PTS', 'pas' => 'PAS', 'semester' => 'Ujian semester', 'sekolah' => 'Ujian sekolah',
        'tryout' => 'Tryout', 'remedial' => 'Remedial', 'susulan' => 'Ujian susulan', 'latihan' => 'Latihan',
    ];

    public const STATES = ['draft' => 'Draf', 'scheduled' => 'Terjadwal', 'open' => 'Berlangsung', 'closed' => 'Ditutup', 'archived' => 'Diarsipkan'];

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'roster_filter'];

    protected $casts = [
        'starts_at' => 'datetime', 'ends_at' => 'datetime', 'published_at' => 'datetime', 'roster_filter' => 'array',
        'max_score' => 'float', 'minimum_score' => 'float', 'allow_review' => 'boolean', 'show_explanation' => 'boolean',
        'shuffle_questions' => 'boolean', 'shuffle_options' => 'boolean', 'allow_extra_time' => 'boolean',
    ];

    public function phase(): string
    {
        if ($this->state !== 'scheduled') {
            return $this->state;
        }
        if (now()->gte($this->ends_at)) {
            return 'closed';
        }

        return now()->lt($this->starts_at) ? 'scheduled' : 'open';
    }

    public function late(): bool
    {
        return $this->late_minutes !== null && now()->gt($this->starts_at->copy()->addMinutes($this->late_minutes));
    }
}
