<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worksheet_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worksheet_id')->constrained('worksheets')->cascadeOnDelete();
            $table->unsignedBigInteger('class_id');
            $table->foreign('class_id')->references('id')->on('classes')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['worksheet_id', 'class_id']);
        });

        // Backfill existing single class_id values into the pivot table
        \DB::table('worksheets')
            ->whereNotNull('class_id')
            ->get(['id', 'class_id'])
            ->each(fn ($row) => \DB::table('worksheet_classes')->insertOrIgnore([
                'worksheet_id' => $row->id,
                'class_id'     => $row->class_id,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('worksheet_classes');
    }
};
