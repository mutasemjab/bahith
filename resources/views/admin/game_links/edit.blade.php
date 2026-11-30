@extends('admin.layouts.app')
@section('title', 'روابط الألعاب الإلكترونية')

@section('content')

<div class="page-header d-flex align-items-start justify-content-between flex-wrap gap-3">
    <div>
        <h1 class="page-title">تعديل رابط لعبة</h1>
    </div>
    <a href="{{ route('admin.game-links.index') }}" class="btn-outline-sm">
        <i class="bi bi-arrow-left"></i> {{ __('messages.Back') }}
    </a>
</div>

@if($errors->any())
    <div class="alert alert-danger mb-3">{{ $errors->first() }}</div>
@endif

<form action="{{ route('admin.game-links.update', $gameLink->id) }}" method="POST">
    @csrf @method('PUT')
    <div class="row g-3">
        <div class="col-12 col-xl-8">
            <div class="panel-card">
                <div class="panel-card-header"><h2 class="panel-card-title">{{ __('messages.basic_info') }}</h2></div>
                <div class="panel-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">اسم اللعبة (عربي) <span class="text-danger">*</span></label>
                            <input type="text" name="title_ar" class="form-control" value="{{ old('title_ar', $gameLink->title_ar) }}" dir="rtl" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">اسم اللعبة (إنجليزي)</label>
                            <input type="text" name="title_en" class="form-control" value="{{ old('title_en', $gameLink->title_en) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label">رابط اللعبة <span class="text-danger">*</span></label>
                            <input type="url" name="url" class="form-control" value="{{ old('url', $gameLink->url) }}"
                                   placeholder="https://..." dir="ltr" required>
                            <small class="text-muted">سيتم فتح هذا الرابط داخل التطبيق</small>
                        </div>
                        <div class="col-12">
                            <label class="form-label">المعلم</label>
                            <select name="teacher_id" class="form-control">
                                <option value="">— اختر المعلم —</option>
                                @foreach($teachers as $t)
                                    <option value="{{ $t->id }}" {{ old('teacher_id', $gameLink->teacher_id) == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">{{ __('messages.subject') }}</label>
                            <select name="subject_id" class="form-control">
                                <option value="">— {{ __('messages.select_subject') }} —</option>
                                @foreach($subjects as $subject)
                                    <option value="{{ $subject->id }}" {{ old('subject_id', $gameLink->subject_id) == $subject->id ? 'selected' : '' }}>
                                        {{ $subject->full_path }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">الصف الدراسي</label>
                            <select name="class_ids[]" class="form-select" multiple size="5">
                                @foreach($classes as $class)
                                    <option value="{{ $class->id }}" @selected(in_array($class->id, old('class_ids', $gameLink->classes->pluck('id')->all())))>{{ $class->name }}</option>
                                @endforeach
                            </select>
                            <div style="font-size:.78rem;color:var(--muted);margin-top:4px">اضغط Ctrl/Cmd لاختيار أكثر من صف</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-4">
            <div class="panel-card mb-3">
                <div class="panel-card-header"><h2 class="panel-card-title">الإعدادات</h2></div>
                <div class="panel-card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">{{ __('messages.sort_order_label') }}</label>
                            <input type="number" name="sort_order" class="form-control" value="{{ old('sort_order', $gameLink->sort_order) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label">{{ __('messages.Status') }}</label>
                            <select name="status" class="form-control">
                                <option value="1" {{ old('status', $gameLink->status ? 1 : 0) == 1 ? 'selected' : '' }}>{{ __('messages.Active') }}</option>
                                <option value="0" {{ old('status', $gameLink->status ? 1 : 0) == 0 ? 'selected' : '' }}>{{ __('messages.Inactive') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <button type="submit" class="btn-primary-sm w-100 justify-content-center" style="padding:12px">
                <i class="bi bi-save"></i> {{ __('messages.Save') }}
            </button>
        </div>
    </div>
</form>

@endsection
