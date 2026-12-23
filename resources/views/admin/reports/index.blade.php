@extends('layouts.admin')

@section('title', 'التقارير')

@section('content')
    <p><a href="{{ route('admin.dashboard') }}" class="inline-flex min-h-11 items-center font-extrabold text-teal-700 hover:text-teal-800">→ العودة إلى لوحة المدير</a></p>
    <h1 class="mt-4 text-3xl font-black text-[#0F2A2E]">تقارير التسجيل والتقدم</h1>
    <p class="mt-1 text-sm font-semibold text-slate-600">تقارير مجمّعة من البيانات الحقيقية فقط — حسب المسار والفئة العمرية والفترة (FR-22).</p>

    <div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
            <p class="text-sm font-bold text-slate-500">التسجيلات</p>
            <p class="mt-1 text-3xl font-black text-[#0F2A2E]" dir="ltr">{{ $totals['enrollments'] }}</p>
        </div>
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
            <p class="text-sm font-bold text-slate-500">الأطفال</p>
            <p class="mt-1 text-3xl font-black text-[#0F2A2E]" dir="ltr">{{ $totals['children'] }}</p>
        </div>
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
            <p class="text-sm font-bold text-slate-500">الدروس المكتملة</p>
            <p class="mt-1 text-3xl font-black text-[#0F2A2E]" dir="ltr">{{ $totals['completed_lessons'] }}</p>
        </div>
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)]">
            <p class="text-sm font-bold text-slate-500">المسارات المكتملة</p>
            <p class="mt-1 text-3xl font-black text-[#0F2A2E]" dir="ltr">{{ $totals['completed_enrollments'] }}</p>
        </div>
    </div>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">حسب المسار</h2>
        @if ($byPathway->isEmpty())
            <p class="mt-4 font-semibold text-slate-500">لا توجد تسجيلات بعد.</p>
        @else
            <div class="mt-4 overflow-x-auto" tabindex="0">
                <table class="w-full border-collapse text-start">
                    <thead>
                        <tr class="border-b-2 border-[#D9F2EB] text-sm text-slate-500">
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">المسار</th>
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">الفئة العمرية</th>
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">التسجيلات</th>
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">الأطفال</th>
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">الدروس المكتملة</th>
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">متوسط XP</th>
                        </tr>
                    </thead>
                    <tbody class="font-semibold text-slate-700">
                        @foreach ($byPathway as $row)
                            <tr class="border-b border-[#D9F2EB] last:border-b-0">
                                <td class="px-3 py-3">{{ $row->pathway_title }}</td>
                                <td class="px-3 py-3">{{ $row->age_group }}</td>
                                <td class="px-3 py-3">{{ $row->enrollments_count }}</td>
                                <td class="px-3 py-3">{{ $row->children_count }}</td>
                                <td class="px-3 py-3">{{ $row->completed_lessons }}</td>
                                <td class="px-3 py-3">{{ number_format((float) $row->avg_xp, 1) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">حسب الفئة العمرية</h2>
        @if ($byAgeGroup->isEmpty())
            <p class="mt-4 font-semibold text-slate-500">لا يوجد أطفال مسجلون بعد.</p>
        @else
            <div class="mt-4 overflow-x-auto" tabindex="0">
                <table class="w-full border-collapse text-start">
                    <thead>
                        <tr class="border-b-2 border-[#D9F2EB] text-sm text-slate-500">
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">الفئة العمرية</th>
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">الأطفال</th>
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">التسجيلات</th>
                        </tr>
                    </thead>
                    <tbody class="font-semibold text-slate-700">
                        @foreach ($byAgeGroup as $row)
                            <tr class="border-b border-[#D9F2EB] last:border-b-0">
                                <td class="px-3 py-3">{{ $row->age_group }}</td>
                                <td class="px-3 py-3">{{ $row->children_count }}</td>
                                <td class="px-3 py-3">{{ $row->enrollments_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="mt-6 rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8">
        <h2 class="text-xl font-black text-[#0F2A2E]">حسب الفترة (آخر 12 شهرًا)</h2>
        @if ($byMonth->isEmpty())
            <p class="mt-4 font-semibold text-slate-500">لا تسجيلات في آخر 12 شهرًا.</p>
        @else
            <div class="mt-4 overflow-x-auto" tabindex="0">
                <table class="w-full border-collapse text-start">
                    <thead>
                        <tr class="border-b-2 border-[#D9F2EB] text-sm text-slate-500">
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">الشهر</th>
                            <th scope="col" class="px-3 py-3 text-start font-extrabold">التسجيلات</th>
                        </tr>
                    </thead>
                    <tbody class="font-semibold text-slate-700">
                        @foreach ($byMonth as $row)
                            <tr class="border-b border-[#D9F2EB] last:border-b-0">
                                <td class="px-3 py-3">{{ $row->month }}</td>
                                <td class="px-3 py-3">{{ $row->enrollments_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
