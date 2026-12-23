<?php

namespace App\Models;

use App\Models\Concerns\FiltersBySemesterParent;
use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    use FiltersBySemesterParent;

    protected $semesterParent = 'course';

    protected $fillable = [
        'student_id', 'course_id',
        'progress_percentage', 'enrolled_at', 'completed_at',
        'last_lesson_id', 'is_completed', 'is_active',
    ];

    protected $casts = [
        'enrolled_at'  => 'datetime',
        'completed_at' => 'datetime',
        'is_completed' => 'boolean',
        'is_active'    => 'boolean',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}
