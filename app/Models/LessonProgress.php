<?php

namespace App\Models;

use App\Models\Concerns\FiltersBySemesterParent;
use Illuminate\Database\Eloquent\Model;

class LessonProgress extends Model
{
    use FiltersBySemesterParent;

    protected $semesterParent = 'lesson';

    protected $table = 'lesson_progress';

    protected $fillable = [
        'student_id', 'lesson_id',
        'watch_seconds', 'is_completed', 'completed_at',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
        'completed_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }
}
