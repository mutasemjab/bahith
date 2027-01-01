<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CourseService
{
    private string $uploadFolder = 'assets/uploads/courses';

    private function withStudentCount($query)
    {
        return $query->addSelect([
            'class_students_count' => DB::table('students')
                ->selectRaw('COUNT(DISTINCT students.id)')
                ->where('students.is_active', true)
                ->whereNull('students.deleted_at')
                ->where(function ($q) {
                    $q->whereColumn('students.class_id', 'courses.class_id')
                      ->orWhereIn('students.class_id', function ($sub) {
                          $sub->select('class_id')
                              ->from('course_classes')
                              ->whereColumn('course_id', 'courses.id');
                      });
                }),
        ]);
    }

    public function list(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Course::with(['teacher', 'category', 'subject', 'schoolClass'])
            ->withCount('enrollments');

        $this->withStudentCount($query);

        if (! empty($filters['teacher_id'])) {
            $query->where('teacher_id', $filters['teacher_id']);
        }
        if (! empty($filters['class_id'])) {
            $query->whereHas('classes', fn ($q) => $q->where('classes.id', $filters['class_id']));
        }
        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        if (! empty($filters['subject_id'])) {
            $query->where('subject_id', $filters['subject_id']);
        }
        if (isset($filters['is_published']) && $filters['is_published'] !== '') {
            $query->where('is_published', $filters['is_published']);
        }
        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(fn ($q) => $q
                ->where('title_ar', 'like', "%{$s}%")
                ->orWhere('title_en', 'like', "%{$s}%")
            );
        }

        return $query->latest()->paginate($perPage);
    }

    public function find(int $id): Course
    {
        $query = Course::with([
            'teacher', 'category', 'subject', 'schoolClass',
            'units.lessons', 'units.materials', 'units.exam',
        ])->withCount('enrollments');

        $this->withStudentCount($query);

        return $query->findOrFail($id);
    }

    public const REORDER_RULES = [
        'unit_id'        => 'sometimes|required|integer|min:1',
        'previous_order' => 'required|string',
        'ids'            => 'required|array|min:2|max:65535',
        'ids.*'          => 'required|integer|min:1|distinct',
    ];

    /**
     * Save a new order for the course's units, or for one unit's lessons when unit_id is given.
     * Pass $teacherId to restrict the change to that teacher's own course.
     */
    public function reorderContent(int $courseId, array $data, ?int $teacherId = null): void
    {
        DB::transaction(function () use ($courseId, $data, $teacherId) {
            $course = Course::lockForUpdate()->findOrFail($courseId);
            abort_if($teacherId !== null && (int) $course->teacher_id !== $teacherId, 403);

            $items = isset($data['unit_id'])
                ? $course->units()->lockForUpdate()->findOrFail($data['unit_id'])->lessons()
                : $course->units();

            // Compare the displayed order under lock so a stale tab cannot overwrite another edit.
            $current = $items->lockForUpdate()->pluck('order_index', 'id');
            abort_if($current->keys()->implode(',') !== $data['previous_order'], 409);

            $ids = array_map('intval', array_values($data['ids']));
            abort_if(count($ids) !== $current->count() || array_diff($current->keys()->all(), $ids), 422);

            // Update only changed positions in one statement, scoped to the same parent.
            $changes = [];
            foreach ($ids as $index => $id) {
                if ((int) $current[$id] !== $index + 1) {
                    $changes[$id] = sprintf('WHEN %d THEN %d', $id, $index + 1);
                }
            }

            if ($changes) {
                $items->reorder()->whereIntegerInRaw('id', array_keys($changes))->update([
                    'order_index' => DB::raw('CASE id '.implode(' ', $changes).' END'),
                ]);
            }
        }, 3);
    }

    public function create(array $data, $thumbnail = null, array $classIds = []): Course
    {
        if ($thumbnail) {
            $data['thumbnail'] = uploadImage($this->uploadFolder, $thumbnail);
        }

        $data['class_id'] = $classIds[0] ?? null;

        $course = Course::create($data);
        $course->classes()->sync($classIds);

        return $course;
    }

    public function update(Course $course, array $data, $thumbnail = null, array $classIds = []): Course
    {
        if ($thumbnail) {
            $this->deleteThumbnail($course->getRawOriginal('thumbnail'));
            $data['thumbnail'] = uploadImage($this->uploadFolder, $thumbnail);
        }

        $data['class_id'] = $classIds[0] ?? null;

        $course->update($data);
        $course->classes()->sync($classIds);

        return $course->fresh();
    }

    public function delete(Course $course): void
    {
        $this->deleteThumbnail($course->getRawOriginal('thumbnail'));
        $course->delete();
    }

    private function deleteThumbnail(?string $filename): void
    {
        if ($filename) {
            $path = base_path("{$this->uploadFolder}/{$filename}");
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }
}
