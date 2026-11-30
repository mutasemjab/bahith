<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GameLink;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\Request;

class GameLinkController extends Controller
{
    public function __construct()
    {
        $this->middleware($this->perm('game-link-table'))->only(['index']);
        $this->middleware($this->perm('game-link-add'))->only(['create', 'store']);
        $this->middleware($this->perm('game-link-edit'))->only(['edit', 'update']);
        $this->middleware($this->perm('game-link-delete'))->only(['destroy']);
    }

    public function index(Request $request)
    {
        $query = GameLink::with(['teacher', 'subject', 'schoolClass'])->latest();

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn($q) => $q->where('title_ar', 'like', "%{$s}%")
                                      ->orWhere('title_en', 'like', "%{$s}%"));
        }
        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', $request->teacher_id);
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
        $teachers  = Teacher::orderBy('name')->get();
        $subjects  = $this->subjectsWithPath();
        $classes   = SchoolClass::where('is_active', true)->orderBy('name')->get();

        return view('admin.game_links.index', compact('gameLinks', 'teachers', 'subjects', 'classes'));
    }

    public function create()
    {
        $teachers = Teacher::orderBy('name')->get();
        $subjects = $this->subjectsWithPath();
        $classes  = SchoolClass::where('is_active', true)->orderBy('name')->get();
        return view('admin.game_links.create', compact('teachers', 'subjects', 'classes'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'teacher_id'  => 'nullable|exists:teachers,id',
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
            'teacher_id' => $request->teacher_id,
            'subject_id' => $request->subject_id,
            'class_id'   => $classIds[0] ?? null,
            'title_ar'   => $request->title_ar,
            'title_en'   => $request->title_en ?: null,
            'url'        => $request->input('url'),
            'sort_order' => $request->sort_order ?? 0,
            'status'     => $request->status,
        ]);

        $gameLink->classes()->sync($classIds);

        return redirect()->route('admin.game-links.index')->with('success', __('messages.created_successfully'));
    }

    public function edit(GameLink $gameLink)
    {
        $teachers = Teacher::orderBy('name')->get();
        $subjects = $this->subjectsWithPath();
        $classes  = SchoolClass::where('is_active', true)->orderBy('name')->get();
        return view('admin.game_links.edit', compact('gameLink', 'teachers', 'subjects', 'classes'));
    }

    public function update(Request $request, GameLink $gameLink)
    {
        $request->validate([
            'teacher_id'  => 'nullable|exists:teachers,id',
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
            'teacher_id' => $request->teacher_id,
            'subject_id' => $request->subject_id,
            'class_id'   => $classIds[0] ?? null,
            'title_ar'   => $request->title_ar,
            'title_en'   => $request->title_en ?: null,
            'url'        => $request->input('url'),
            'sort_order' => $request->sort_order ?? 0,
            'status'     => $request->status,
        ]);

        $gameLink->classes()->sync($classIds);

        return redirect()->route('admin.game-links.index')->with('success', __('messages.updated_successfully'));
    }

    public function destroy(GameLink $gameLink)
    {
        $gameLink->delete();
        return redirect()->route('admin.game-links.index')->with('success', __('messages.deleted_successfully'));
    }

    private function subjectsWithPath(): \Illuminate\Support\Collection
    {
        return Subject::with(['category.parent.parent'])
            ->get()
            ->sortBy(fn ($s) => $s->full_path)
            ->values();
    }
}
