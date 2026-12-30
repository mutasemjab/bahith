<?php

namespace App\Models;

use App\Models\Concerns\FiltersBySemester;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Course extends Model
{
    use FiltersBySemester;
    use SoftDeletes;

    protected $fillable = [
        'teacher_id', 'category_id', 'subject_id', 'class_id',
        'title_ar', 'title_en',
        'description_ar', 'description_en',
        'what_you_learn_ar', 'what_you_learn_en',
        'requirements_ar', 'requirements_en',
        'thumbnail', 'preview_video',
        'price', 'old_price', 'average_rating',
        'total_students', 'total_videos', 'total_pdfs', 'duration_hours',
        'difficulty_level',
        'is_live', 'is_published', 'is_featured',
        'is_trending', 'is_bestseller', 'is_free',
        'sequential_videos',
    ];

    protected $casts = [
        'price'             => 'decimal:2',
        'old_price'         => 'decimal:2',
        'average_rating'    => 'decimal:2',
        'duration_hours'    => 'integer',
        'is_live'           => 'boolean',
        'is_published'      => 'boolean',
        'is_featured'       => 'boolean',
        'is_trending'       => 'boolean',
        'is_bestseller'     => 'boolean',
        'is_free'           => 'boolean',
        'sequential_videos' => 'boolean',
    ];

    public function getTitleAttribute(): string
    {
        return app()->getLocale() === 'ar'
            ? ($this->title_ar ?? $this->title_en)
            : ($this->title_en ?? $this->title_ar);
    }

    public function getDescriptionAttribute(): string
    {
        return app()->getLocale() === 'ar'
            ? ($this->description_ar ?? $this->description_en ?? '')
            : ($this->description_en ?? $this->description_ar ?? '');
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    // All classes this course is offered to. `class_id`/`schoolClass()` stay in
    // sync with the first entry here, so any code still reading the single
    // legacy class (e.g. the mobile API response) keeps working unchanged.
    public function classes()
    {
        return $this->belongsToMany(SchoolClass::class, 'course_classes', 'course_id', 'class_id');
    }

    public function units()
    {
        return $this->hasMany(Unit::class)->orderBy('order_index')->orderBy('id');
    }

    public function lessons()
    {
        return $this->hasManyThrough(Lesson::class, Unit::class)
            ->orderBy('units.order_index')->orderBy('units.id')
            ->orderBy('lessons.order_index')->orderBy('lessons.id');
    }

    public function exams()
    {
        return $this->hasMany(Exam::class);
    }

    public function publishedExams()
    {
        return $this->hasMany(Exam::class)->where('is_published', true);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function students()
    {
        return $this->belongsToMany(Student::class, 'enrollments');
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeTrending($query)
    {
        return $query->where('is_trending', true);
    }

    public function getDiscountPercentageAttribute(): int
    {
        if (! $this->old_price || $this->old_price <= 0) {
            return 0;
        }

        return (int) round((($this->old_price - $this->price) / $this->old_price) * 100);
    }

    // Returns the IDs of lessons that are locked because sequential_videos is
    // on and an earlier lesson (by unit order, then lesson order) hasn't been
    // completed by the student yet. Empty when sequential_videos is off.
    public function sequentialLockedLessonIds(?int $studentId): \Illuminate\Support\Collection
    {
        if (! $this->sequential_videos) {
            return collect();
        }

        $orderedIds = $this->lessons()
            ->where('units.is_published', true)
            ->where('lessons.is_published', true)
            ->pluck('lessons.id');

        $completedIds = $studentId
            ? LessonProgress::where('student_id', $studentId)
                ->where('is_completed', true)
                ->whereIn('lesson_id', $orderedIds)
                ->pluck('lesson_id')
                ->all()
            : [];

        $locked = collect();
        $allPreviousCompleted = true;

        foreach ($orderedIds as $lessonId) {
            if (! $allPreviousCompleted) {
                $locked->push($lessonId);
            }
            if (! in_array($lessonId, $completedIds, true)) {
                $allPreviousCompleted = false;
            }
        }

        return $locked;
    }
}
