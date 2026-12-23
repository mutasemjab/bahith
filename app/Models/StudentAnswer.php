<?php

namespace App\Models;

use App\Models\Concerns\FiltersBySemesterParent;
use Illuminate\Database\Eloquent\Model;

class StudentAnswer extends Model
{
    use FiltersBySemesterParent;

    protected $semesterParent = 'attempt';

    protected $fillable = [
        'attempt_id', 'question_id', 'selected_option_id', 'is_correct', 'marks_earned',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
    ];

    public function attempt()
    {
        return $this->belongsTo(ExamAttempt::class, 'attempt_id');
    }

    public function question()
    {
        return $this->belongsTo(Question::class);
    }

    public function selectedOption()
    {
        return $this->belongsTo(QuestionOption::class, 'selected_option_id');
    }
}
