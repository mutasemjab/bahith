<?php

namespace App\Models;

use App\Models\Concerns\FiltersBySemester;
use Illuminate\Database\Eloquent\Model;

class GameLink extends Model
{
    use FiltersBySemester;

    protected $fillable = [
        'teacher_id', 'subject_id', 'class_id',
        'title_ar', 'title_en', 'url',
        'status', 'sort_order',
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
        return $this->belongsToMany(SchoolClass::class, 'game_link_classes', 'game_link_id', 'class_id');
    }
}
