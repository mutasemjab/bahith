<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\GameLink;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Http\Request;

class GameLinkController extends Controller
{
    private function teacherId(): int
    {
        return auth('teacher')->id();
    }

    public function index(Request $request)
    {
        $query = GameLink::with(['subject', 'schoolClass'])
            ->where('teacher_id', $this->teacherId())
            ->latest();

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('title_ar', 'like', "%{$s}%")
                                      ->orWhere('title_en', 'like', "%{$s}%"));
        }
        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }
        if ($request->filled('class_id')) {
            $query->where('class_id', $request->class_id);
        }
        if ($request->filled('status') && $request->status !== '') {
            $query->where('status', $request->status);
        }

        $gameLinks = $query->paginate(20)->withQueryString();
        $subjects  = $this->subjectsWithPath();
        $classes   = $this->myClasses();

        return view('teacher.game_links.index', compact('gameLinks', 'subjects', 'classes'));
    }

    public function create()
    {
        $subjects = $this->subjectsWithPath();
        $classes  = $this->myClasses();
        return view('teacher.game_links.create', compact('subjects', 'classes'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'subject_id'  => 'nullable|exists:subjects,id',
            'class_ids'   => 'nullable|array',
            'class_ids.*' => 'exists:classes,id',
            'title_ar'    => 'required|string|max:255',
            'title_en'    => 'nullable|string|max:255',
            'url'         => 'required|url|max:2000',
            'sort_order'  => 'nullable|integer',
            'status'      => 'required|boolean',
        ]);

        $classIds = $request->input('class_ids', []);

        $gameLink = GameLink::create([
            'teacher_id' => $this->teacherId(),
            'subject_id' => $request->subject_id,
            'class_id'   => $classIds[0] ?? null,
            'title_ar'   => $request->title_ar,
            'title_en'   => $request->title_en ?: null,
            'url'        => $request->input('url'),
            'sort_order' => $request->sort_order ?? 0,
            'status'     => $request->status,
        ]);

        $gameLink->classes()->sync($classIds);

        return redirect()->route('teacher.game-links.index')->with('success', __('messages.created_successfully'));
    }

    public function edit(GameLink $gameLink)
    {
        abort_unless($gameLink->teacher_id === $this->teacherId(), 403);
        $subjects = $this->subjectsWithPath();
        $classes  = $this->myClasses();
        return view('teacher.game_links.edit', compact('gameLink', 'subjects', 'classes'));
    }

    public function update(Request $request, GameLink $gameLink)
    {
        abort_unless($gameLink->teacher_id === $this->teacherId(), 403);

        $request->validate([
            'subject_id'  => 'nullable|exists:subjects,id',
            'class_ids'   => 'nullable|array',
            'class_ids.*' => 'exists:classes,id',
            'title_ar'    => 'required|string|max:255',
            'title_en'    => 'nullable|string|max:255',
            'url'         => 'required|url|max:2000',
            'sort_order'  => 'nullable|integer',
            'status'      => 'required|boolean',
        ]);

        $classIds = $request->input('class_ids', []);

        $gameLink->update([
            'subject_id' => $request->subject_id,
            'class_id'   => $classIds[0] ?? null,
            'title_ar'   => $request->title_ar,
            'title_en'   => $request->title_en ?: null,
            'url'        => $request->input('url'),
            'sort_order' => $request->sort_order ?? 0,
            'status'     => $request->status,
        ]);

        $gameLink->classes()->sync($classIds);

        return redirect()->route('teacher.game-links.index')->with('success', __('messages.updated_successfully'));
    }

    public function destroy(GameLink $gameLink)
    {
        abort_unless($gameLink->teacher_id === $this->teacherId(), 403);
        $gameLink->delete();
        return redirect()->route('teacher.game-links.index')->with('success', __('messages.deleted_successfully'));
    }

    private function subjectsWithPath(): \Illuminate\Support\Collection
    {
        $teacher = auth('teacher')->user();
        return Subject::whereIn('id', $teacher->teacherClasses()->whereNotNull('subject_id')->pluck('subject_id'))
            ->with(['category.parent.parent'])
            ->get()
            ->sortBy(fn($s) => $s->full_path)
            ->values();
    }

    private function myClasses(): \Illuminate\Database\Eloquent\Collection
    {
        return SchoolClass::where('is_active', true)
            ->whereIn('id', auth('teacher')->user()->teacherClasses()->pluck('class_id'))
            ->orderBy('name')
            ->get();
    }
}
