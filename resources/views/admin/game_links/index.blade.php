@extends('admin.layouts.app')
@section('title', 'روابط الألعاب الإلكترونية')

@section('content')
@php $u = auth('admin')->user(); @endphp

<div class="page-header d-flex align-items-start justify-content-between flex-wrap gap-3">
    <div>
        <h1 class="page-title">روابط الألعاب الإلكترونية</h1>
        <p class="page-sub">إدارة روابط الألعاب التعليمية التفاعلية</p>
    </div>
    @if($u?->can('game-link-add'))
    <a href="{{ route('admin.game-links.create') }}" class="btn-primary-sm">
        <i class="bi bi-plus-circle"></i> إضافة رابط
    </a>
    @endif
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show mb-3">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

{{-- Filters --}}
<div class="panel-card mb-3">
    <div class="panel-card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <input type="text" name="search" value="{{ request('search') }}"
                       class="form-control form-control-sm" placeholder="بحث...">
            </div>
            <div class="col-6 col-md-2">
                <select name="teacher_id" class="form-select form-select-sm">
                    <option value="">كل المعلمين</option>
                    @foreach($teachers as $t)
                        <option value="{{ $t->id }}" @selected(request('teacher_id') == $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="subject_id" class="form-select form-select-sm">
                    <option value="">كل المواد</option>
                    @foreach($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected(request('subject_id') == $subject->id)>
                            {{ $subject->full_path }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="class_id" class="form-select form-select-sm">
                    <option value="">كل الصفوف</option>
                    @foreach($classes as $class)
                        <option value="{{ $class->id }}" @selected(request('class_id') == $class->id)>{{ $class->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-1">
                <select name="status" class="form-select form-select-sm">
                    <option value="">الكل</option>
                    <option value="1" @selected(request('status') === '1')>{{ __('messages.Active') }}</option>
                    <option value="0" @selected(request('status') === '0')>{{ __('messages.Inactive') }}</option>
                </select>
            </div>
            <div class="col-6 col-md-1">
                <button type="submit" class="btn-primary-sm w-100"><i class="bi bi-search"></i></button>
            </div>
            @if(request()->hasAny(['search','teacher_id','subject_id','class_id','status']))
            <div class="col-6 col-md-1">
                <a href="{{ route('admin.game-links.index') }}" class="btn-outline-sm w-100"><i class="bi bi-x-lg"></i></a>
            </div>
            @endif
        </form>
    </div>
</div>

<div class="panel-card">
    <div class="panel-card-body p-0" style="overflow-x:auto">
        <table class="data-table" style="white-space:nowrap">
            <thead>
                <tr>
                    <th>#</th>
                    <th>اسم اللعبة</th>
                    <th>المعلم</th>
                    <th>المادة</th>
                    <th>الصف</th>
                    <th>الرابط</th>
                    <th>{{ __('messages.Status') }}</th>
                    <th>{{ __('messages.Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($gameLinks as $gl)
                <tr>
                    <td style="color:var(--muted)">{{ $gl->id }}</td>
                    <td>
                        <div style="font-weight:500">{{ $gl->title_ar }}</div>
                        @if($gl->title_en)
                            <div style="font-size:.75rem;color:var(--muted)">{{ $gl->title_en }}</div>
                        @endif
                    </td>
                    <td style="font-size:.85rem;color:var(--muted)">{{ $gl->teacher?->name ?? '—' }}</td>
                    <td>
                        @if($gl->subject)
                            <span class="pill pill-info" style="font-size:.72rem">{{ $gl->subject->name_ar }}</span>
                        @else
                            <span style="color:var(--muted)">—</span>
                        @endif
                    </td>
                    <td style="color:var(--muted);font-size:.85rem">{{ $gl->schoolClass?->name ?? '—' }}</td>
                    <td>
                        <a href="{{ $gl->url }}" target="_blank" class="btn-outline-sm" style="padding:3px 8px;max-width:200px;overflow:hidden;text-overflow:ellipsis;display:inline-block">
                            <i class="bi bi-box-arrow-up-right"></i> فتح الرابط
                        </a>
                    </td>
                    <td>
                        {!! $gl->status
                            ? '<span class="pill pill-success">'.__('messages.Active').'</span>'
                            : '<span class="pill pill-neutral">'.__('messages.Inactive').'</span>' !!}
                    </td>
                    <td>
                        <div class="d-flex gap-1">
                            @if($u?->can('game-link-edit'))
                            <a href="{{ route('admin.game-links.edit', $gl->id) }}" class="btn-outline-sm" style="padding:4px 8px">
                                <i class="bi bi-pencil"></i>
                            </a>
                            @endif
                            @if($u?->can('game-link-delete'))
                            <form method="POST" action="{{ route('admin.game-links.destroy', $gl->id) }}"
                                  onsubmit="return confirm('{{ __('messages.delete_confirm') }}')">
                                @csrf @method('DELETE')
                                <button class="btn-outline-sm" style="padding:4px 8px;color:#dc2626;border-color:#fecaca">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center py-4" style="color:var(--muted)">{{ __('messages.no_records') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-3">{{ $gameLinks->links() }}</div>
    </div>
</div>

@endsection
