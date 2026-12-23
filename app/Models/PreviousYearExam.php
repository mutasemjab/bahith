<?php

namespace App\Models;

use App\Models\Concerns\FiltersBySemester;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PreviousYearExam extends Model
{
    use FiltersBySemester;
    use HasFactory;
    
    protected $fillable = [
        'teacher_id',
        'year',
        'subject_id',
        'class_id',
        'title_ar',
        'title_en',
        'tag_ar',
        'tag_en',
        'pdf_file',
        'pages',
        'file_size',
        'sort_order',
        'status',
    ];

    protected $appends = [
        'title',
        'tag'
    ];

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function getTitleAttribute()
    {
        return app()->getLocale() == 'ar'
            ? $this->title_ar
            : $this->title_en;
    }

    public function getTagAttribute()
    {
        return app()->getLocale() == 'ar'
            ? $this->tag_ar
            : $this->tag_en;
    }

}
