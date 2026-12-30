<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class CurrentSemesterScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $exempt = config('semester.exempt_class_ids', []);

        $builder->where(function (Builder $query) use ($model, $exempt) {
            $query->where($model->getQualifiedCreatedAtColumn(), '>=', config('semester.starts_at'));

            if ($exempt) {
                $query->orWhereIn($model->qualifyColumn('class_id'), $exempt);
                // Multi-class content also lists its classes in a pivot table.
                if (method_exists($model, 'classes')) {
                    $query->orWhereHas('classes', fn (Builder $q) => $q->whereIn('classes.id', $exempt));
                }
            }
        });
    }
}
