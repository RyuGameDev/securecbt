<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamAttempt extends Model
{
    public $timestamps = false;

    public const RUNNING = ['IN_PROGRESS', 'LOCKED'];

    public const FINISHED = ['SUBMITTED', 'EXPIRED'];

    public const LABELS = ['NOT_STARTED' => 'Belum mulai', 'IN_PROGRESS' => 'Mengerjakan', 'LOCKED' => 'Terkunci',
        'SUBMITTED' => 'Dikumpulkan', 'EXPIRED' => 'Waktu habis', 'INVALIDATED' => 'Dibatalkan'];

    public const GRADES = ['pending' => 'Menunggu koreksi', 'graded' => 'Dinilai', 'published' => 'Dipublikasikan', 'revised' => 'Direvisi'];

    protected $guarded = ['id'];

    protected $hidden = ['binding', 'client_session_id', 'current_unlock_id', 'policy', 'score', 'objective_points', 'essay_points'];

    protected $casts = [
        'started_at' => 'datetime', 'deadline' => 'datetime', 'submitted_at' => 'datetime', 'last_seen_at' => 'datetime',
        'policy' => 'array', 'score' => 'float', 'published_at' => 'datetime',
    ];
}
