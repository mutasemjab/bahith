<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Material;
use App\Models\Unit;
use App\Services\ContentNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourseContentController extends Controller
{
    public function reorder(Request $request, int $courseId)
    {
        abort_unless(auth()->guard('admin')->user()?->can('course-content-edit'), 403);

        $data = $request->validate([
            'unit_id'        => 'sometimes|required|integer|min:1',
            'previous_order' => 'required|string',
            'ids'            => 'required|array|min:2|max:65535',
            'ids.*'          => 'required|integer|min:1|distinct',
        ]);

        DB::transaction(function () use ($courseId, $data) {
            $course = Course::lockForUpdate()->findOrFail($courseId);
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

        return response()->noContent();
    }

    // ── Units ────────────────────────────────────────────────────────────

    public function storeUnit(Request $request, int $courseId)
    {
        abort_unless(auth()->guard('admin')->user()?->can('course-content-add'), 403);
        $course = Course::findOrFail($courseId);

        $data = $request->validate([
            'title_ar'    => 'required|string|max:255',
            'title_en'    => 'nullable|string|max:255',
            'order_index' => 'nullable|integer|min:0',
        ]);

        $data['order_index'] = $data['order_index'] ?? ($course->units()->max('order_index') + 1);

        $course->units()->create($data);

        ContentNotificationService::onNewUnit($course, $data['title_ar']);

        return back()->with('success', __('messages.unit_added'));
    }

    public function destroyUnit(int $id)
    {
        abort_unless(auth()->guard('admin')->user()?->can('course-content-delete'), 403);
        $unit = Unit::findOrFail($id);

        foreach ($unit->materials as $mat) {
            $this->deleteFile($mat->file_path);
        }

        $unit->delete();

        return back()->with('success', __('messages.unit_deleted'));
    }

    // ── Lessons (video or PDF) ────────────────────────────────────────────

    public function storeLesson(Request $request, int $unitId)
    {
        abort_unless(auth()->guard('admin')->user()?->can('course-content-add'), 403);
        $unit = Unit::findOrFail($unitId);

        $lessonType = $request->input('lesson_type', 'video');

        $data = $request->validate([
            'title_ar'         => 'required|string|max:255',
            'title_en'         => 'nullable|string|max:255',
            'lesson_type'      => 'required|in:video,pdf',
            'video_url'        => ['required_if:lesson_type,video', 'nullable', 'string', 'max:500', 'regex:/^https?:\/\/.+/i'],
            'lesson_file'      => 'required_if:lesson_type,pdf|nullable|file|mimes:pdf|max:51200',
            'duration_minutes' => 'nullable|integer|min:1',
            'is_free'          => 'boolean',
            'order_index'      => 'nullable|integer|min:0',
        ]);

        $data['is_free']      = $request->boolean('is_free');
        $data['order_index']  = $data['order_index'] ?? ($unit->lessons()->max('order_index') + 1);
        $data['is_published'] = true;

        if ($lessonType === 'pdf' && $request->hasFile('lesson_file')) {
            $data['file_path'] = uploadImage('assets/uploads/lessons', $request->file('lesson_file'));
            $data['video_url'] = null;
        } elseif ($lessonType === 'video') {
            $data['file_path'] = null;
        }

        unset($data['lesson_file']);

        $unit->lessons()->create($data);
        $unit->increment('total_videos');

        ContentNotificationService::onNewLesson($unit->course, $data['title_ar'], $lessonType);

        return back()->with('success', __('messages.lesson_added'));
    }

    public function updateLesson(Request $request, int $id)
    {
        abort_unless(auth()->guard('admin')->user()?->can('course-content-edit'), 403);
        $lesson = Lesson::findOrFail($id);

        $data = $request->validate([
            'title_ar'         => 'required|string|max:255',
            'title_en'         => 'nullable|string|max:255',
            'lesson_type'      => 'required|in:video,pdf',
            'video_url'        => ['required_if:lesson_type,video', 'nullable', 'string', 'max:500', 'regex:/^https?:\/\/.+/i'],
            'lesson_file'      => 'nullable|file|mimes:pdf|max:51200',
            'duration_minutes' => 'nullable|integer|min:1',
            'is_free'          => 'boolean',
        ]);

        $data['is_free'] = $request->boolean('is_free');

        if ($data['lesson_type'] === 'pdf') {
            if ($request->hasFile('lesson_file')) {
                if ($lesson->file_path) {
                    $this->deleteFile('assets/uploads/lessons/' . $lesson->file_path);
                }
                $data['file_path'] = uploadImage('assets/uploads/lessons', $request->file('lesson_file'));
            }
            $data['video_url'] = null;
        } else {
            $data['file_path'] = null;
        }

        unset($data['lesson_file']);

        $lesson->update($data);

        return back()->with('success', __('messages.lesson_updated'));
    }

    public function destroyLesson(int $id)
    {
        abort_unless(auth()->guard('admin')->user()?->can('course-content-delete'), 403);
        $lesson = Lesson::findOrFail($id);

        if ($lesson->lesson_type === 'pdf' && $lesson->file_path) {
            $this->deleteFile('assets/uploads/lessons/' . $lesson->file_path);
        }

        $lesson->unit->decrement('total_videos');
        $lesson->delete();

        return back()->with('success', __('messages.lesson_deleted'));
    }

    // ── Materials (PDFs) ─────────────────────────────────────────────────

    public function storeMaterial(Request $request, int $unitId)
    {
        abort_unless(auth()->guard('admin')->user()?->can('course-content-add'), 403);
        $unit = Unit::findOrFail($unitId);

        $data = $request->validate([
            'title_ar'        => 'required|string|max:255',
            'title_en'        => 'nullable|string|max:255',
            'is_free'         => 'boolean',
            'is_downloadable' => 'boolean',
            'order_index'     => 'nullable|integer|min:0',
            'pdf_file'        => 'required|mimes:pdf|max:20480',
        ]);

        $data['file_type']      = 'pdf';
        $data['is_free']        = $request->boolean('is_free');
        $data['is_downloadable']= $request->boolean('is_downloadable');
        $data['order_index']    = $data['order_index'] ?? ($unit->materials()->max('order_index') + 1);

        if ($request->hasFile('pdf_file')) {
            $data['file_path'] = uploadImage('assets/uploads/materials', $request->file('pdf_file'));
            $size = $request->file('pdf_file')->getSize();
            $data['file_size_mb'] = round($size / 1048576, 2);
        }

        unset($data['pdf_file']);

        $unit->materials()->create($data);
        $unit->increment('total_pdfs');

        ContentNotificationService::onNewMaterial($unit->course, $data['title_ar']);

        return back()->with('success', __('messages.material_added'));
    }

    public function destroyMaterial(int $id)
    {
        abort_unless(auth()->guard('admin')->user()?->can('course-content-delete'), 403);
        $mat = Material::findOrFail($id);
        $this->deleteFile($mat->file_path);
        $mat->unit->decrement('total_pdfs');
        $mat->delete();

        return back()->with('success', __('messages.material_deleted'));
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            $full = public_path($path);
            if (file_exists($full)) {
                unlink($full);
            }
        }
    }
}
