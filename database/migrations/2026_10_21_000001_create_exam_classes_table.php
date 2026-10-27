<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->unsignedBigInteger('class_id');
            $table->foreign('class_id')->references('id')->on('classes')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['exam_id', 'class_id']);
        });

        // Backfill existing single class_id values into the pivot table
        \DB::table('exams')
            ->whereNotNull('class_id')
            ->get(['id', 'class_id'])
            ->each(fn ($row) => \DB::table('exam_classes')->insertOrIgnore([
                'exam_id'    => $row->id,
                'class_id'   => $row->class_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_classes');
    }
};
