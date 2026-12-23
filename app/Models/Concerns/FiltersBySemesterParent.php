<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait FiltersBySemesterParent
{
    public static function bootFiltersBySemesterParent(): void
    {
        // Dependent content follows its parent, including direct ID lookups,
        // eager loading and counts. Its own creation date does not reset access.
        static::addGlobalScope('current_semester_parent', function (Builder $builder) {
            $model = $builder->getModel();
            $relation = $model->semesterParent;

            if ($model->semesterParentIsOptional ?? false) {
                $foreignKey = $model->{$relation}()->getQualifiedForeignKeyName();

                $builder->where(function (Builder $query) use ($relation, $foreignKey) {
                    $query->whereNull($foreignKey)->orWhereHas($relation);
                });
            } else {
                $builder->whereHas($relation);
            }
        });
    }
}
