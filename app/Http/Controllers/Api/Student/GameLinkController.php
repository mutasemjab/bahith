<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\GameLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameLinkController extends Controller
{
    use ApiResponse;

    // GET /game-links
    // Returns game links for the authenticated student's class.
    // Open in WebView on mobile.
    public function index(Request $request): JsonResponse
    {
        $student = auth('sanctum')->user();
        $classId = $student?->class_id;

        $query = GameLink::with(['subject', 'teacher', 'schoolClass'])
            ->where('status', true)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($classId) {
            $query->where(function ($q) use ($classId) {
                $q->where('class_id', $classId)
                  ->orWhereNull('class_id')
                  ->orWhereHas('classes', fn ($r) => $r->where('class_id', $classId));
            });
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q
                ->where('title_ar', 'like', "%{$s}%")
                ->orWhere('title_en', 'like', "%{$s}%")
            );
        }

        $paginated = $query->paginate(20);

        return response()->json([
            'status'     => true,
            'message'    => 'OK',
            'data'       => collect($paginated->items())->map(fn ($item) => $this->itemData($item)),
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    // GET /game-links/{id}
    public function show(int $id): JsonResponse
    {
        $item = GameLink::with(['subject', 'teacher', 'schoolClass'])
            ->where('status', true)
            ->findOrFail($id);

        return $this->success($this->itemData($item));
    }

    private function itemData(GameLink $item): array
    {
        return [
            'id'       => $item->id,
            'title'    => app()->getLocale() === 'ar' ? $item->title_ar : ($item->title_en ?? $item->title_ar),
            'title_ar' => $item->title_ar,
            'title_en' => $item->title_en,
            'url'      => $item->url,
            'subject'  => $item->subject ? ['id' => $item->subject->id, 'name' => $item->subject->name] : null,
            'teacher'  => $item->teacher ? ['id' => $item->teacher->id, 'name' => $item->teacher->name] : null,
            'class'    => $item->schoolClass ? ['id' => $item->schoolClass->id, 'name' => $item->schoolClass->name] : null,
        ];
    }
}
