<?php

namespace App\Models;

use App\Models\Concerns\FiltersBySemester;
use Illuminate\Database\Eloquent\Model;

class Worksheet extends Model
{
    use FiltersBySemester;

    protected $fillable = [
        'teacher_id', 'subject_id', 'class_id', 'title_ar', 'title_en',
        'tag_ar', 'tag_en',
        'year', 'pages', 'file_size', 'sort_order',
        'pdf_file', 'status',
    ];

    protected $casts = [
        'status' => 'boolean',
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

    public function classes()
    {
        return $this->belongsToMany(SchoolClass::class, 'worksheet_classes', 'worksheet_id', 'class_id');
    }
}
