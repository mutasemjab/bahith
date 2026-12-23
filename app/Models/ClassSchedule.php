<?php

namespace App\Models;

use App\Models\Concerns\FiltersBySemester;
use Illuminate\Database\Eloquent\Model;

class ClassSchedule extends Model
{
    use FiltersBySemester;

    protected $fillable = ['class_id', 'image'];

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
