<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['class_schedules', 'exam_schedules'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Keep an index supporting the class foreign key before removing
                // its lifetime uniqueness. Archived schedules must be retained.
                $table->index(['class_id', 'created_at']);
            });
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['class_id']);
            });
        }
    }

    public function down(): void
    {
        // Refuse rollback when history exists instead of deleting archived rows.
        foreach (['class_schedules', 'exam_schedules'] as $name) {
            if (\Illuminate\Support\Facades\DB::table($name)
                ->groupBy('class_id')->havingRaw('COUNT(*) > 1')->exists()) {
                throw new \RuntimeException('Schedule history must be resolved before restoring one schedule per class.');
            }
        }

        foreach (['class_schedules', 'exam_schedules'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unique('class_id');
                $table->dropIndex(['class_id', 'created_at']);
            });
        }
    }
};
