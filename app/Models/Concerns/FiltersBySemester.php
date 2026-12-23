<?php

namespace App\Models\Concerns;

use App\Models\Scopes\CurrentSemesterScope;

trait FiltersBySemester
{
    public static function bootFiltersBySemester(): void
    {
        static::addGlobalScope(new CurrentSemesterScope);
    }
}
