@extends('layouts.app')

@section('title', 'رحلتي التعليمية')

@section('content')
    @if ($previewChild ?? false)
        {{-- معاينة للعرض فقط: ولي الأمر يشاهد لوحة طفله دون أي إجراء تعديل. --}}
        <div class="alert mb-4" role="status">
            <p class="font-black">أنت تعاين لوحة طفلك {{ $previewChild->display_name }} — معاينة للعرض فقط</p>
            <a class="button mt-3" href="{{ route('parent.dashboard') }}">العودة إلى لوحتي</a>
        </div>
    @endif
    <section class="card" id="pathways">
        <h1>مرحبًا {{ ($previewChild ?? null) ? $previewChild->display_name : auth()->user()->childProfile->display_name }}</h1>
        <div class="alert">
            <h2>مسارك التعليمي قيد التجهيز</h2>
            <p>لم يتم نشر مسار تعليمي لفئتك العمرية بعد. ستظهر دروسك هنا فور نشر المسار.</p>
        </div>
    </section>
@endsection
