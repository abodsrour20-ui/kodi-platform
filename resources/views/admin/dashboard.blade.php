@extends('layouts.admin')

@section('title', 'لوحة المدير')

@section('content')
    <div class="flex flex-wrap items-center gap-3">
        <h1 class="text-3xl font-black text-[#0F2A2E] sm:text-4xl">نظرة عامة على المنصة</h1>
    </div>
    <p class="mt-1 text-sm font-semibold text-slate-600">كودي / لوحة التحكم</p>

    <div class="mt-6 flex flex-wrap items-center gap-3">
        <h2 class="text-xl font-black text-[#0F2A2E]">إحصائيات المنصة</h2>
        <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-extrabold text-emerald-800">بيانات حقيقية من قاعدة البيانات</span>
    </div>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5 xl:grid-cols-4">
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:-translate-y-1 sm:p-6">
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-50 text-teal-700">
                <svg aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </span>
            <p class="mt-3 text-4xl font-black text-[#0F2A2E]" dir="ltr">{{ $childrenCount }}</p>
            <p class="mt-1 font-bold text-slate-600">الأطفال المسجلون</p>
            <a href="{{ route('admin.users.index') }}" class="mt-3 inline-flex min-h-11 items-center text-sm font-extrabold text-teal-700 hover:text-teal-800">عرض التفاصيل ←</a>
        </div>
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:-translate-y-1 sm:p-6">
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700">
                <svg aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 9l-4 3 4 3M16 9l4 3-4 3M13 5l-2 14"/></svg>
            </span>
            <p class="mt-3 text-4xl font-black text-[#0F2A2E]" dir="ltr">{{ $lessonsCount }}</p>
            <p class="mt-1 font-bold text-slate-600">الدروس المنشورة</p>
            <a href="{{ route('admin.lessons.index') }}" class="mt-3 inline-flex min-h-11 items-center text-sm font-extrabold text-teal-700 hover:text-teal-800">إدارة الدروس ←</a>
        </div>
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:-translate-y-1 sm:p-6">
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-sky-50 text-sky-600">
                <svg aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9.5 11a4 4 0 100-8 4 4 0 000 8zM22 21v-2a4 4 0 00-3-3.87M15.5 3.13a4 4 0 010 7.75"/></svg>
            </span>
            <p class="mt-3 text-4xl font-black text-[#0F2A2E]" dir="ltr">{{ $parentsCount }}</p>
            <p class="mt-1 font-bold text-slate-600">أولياء الأمور</p>
            <a href="{{ route('admin.users.index') }}" class="mt-3 inline-flex min-h-11 items-center text-sm font-extrabold text-teal-700 hover:text-teal-800">قائمة الحسابات ←</a>
        </div>
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:-translate-y-1 sm:p-6">
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-50 text-amber-600">
                <svg aria-hidden="true" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 21h8M12 17v4M7 4h10v5a5 5 0 01-10 0V4zM7 6H4a2 2 0 002 4h1M17 6h3a2 2 0 01-2 4h-1"/></svg>
            </span>
            <p class="mt-3 text-4xl font-black text-[#0F2A2E]" dir="ltr">{{ $badgesAwarded }}</p>
            <p class="mt-1 font-bold text-slate-600">الأوسمة الممنوحة</p>
            <p class="mt-3 text-sm font-bold text-slate-500">المسارات: {{ $pathwaysCount }}</p>
            <p class="text-sm font-bold text-slate-500">نسبة إكمال المسارات: {{ $completionPercent }}%</p>
        </div>
    </div>

    <div class="mt-8 grid grid-cols-1 gap-4 sm:gap-5 xl:grid-cols-5">
        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8 xl:col-span-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-black text-[#0F2A2E]">نشاط إتمام الدروس والتحديات الأسبوعي</h2>
                <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-extrabold text-emerald-800">آخر 7 أيام — بيانات حقيقية</span>
            </div>
            @php
                $weeklyTotal = collect($weeklyActivity)->sum(fn ($d) => $d['lessons'] + $d['challenges']);
                $weeklyMax = max(3, collect($weeklyActivity)->flatMap(fn ($d) => [$d['lessons'], $d['challenges']])->max());
                $lessonPoints = collect($weeklyActivity)->map(fn ($d, $i) => (40 + $i * 80).','.round(230 - ($d['lessons'] / $weeklyMax) * 200))->implode(' ');
                $challengePoints = collect($weeklyActivity)->map(fn ($d, $i) => (40 + $i * 80).','.round(230 - ($d['challenges'] / $weeklyMax) * 200))->implode(' ');
            @endphp
            @if ($weeklyTotal === 0)
                <div class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center">
                    <p class="text-lg font-black text-slate-700">لا توجد بيانات نشاط بعد</p>
                    <p class="mt-2 text-sm font-semibold text-slate-500">سيظهر هنا نشاط إتمام الدروس والتحديات خلال آخر 7 أيام فور تسجيل أول إكمال.</p>
                </div>
            @else
                <div class="mt-4 flex flex-wrap items-center gap-5 text-sm font-bold text-slate-600">
                    <span class="flex items-center gap-2"><span class="inline-block h-1 w-3.5 rounded-full bg-teal-600"></span>الدروس المكتملة</span>
                    <span class="flex items-center gap-2"><span class="inline-block h-1 w-3.5 rounded-full bg-amber-500"></span>التحديات المكتملة</span>
                </div>
                <svg viewBox="0 0 560 250" class="mt-4 h-auto w-full" role="img" aria-label="رسم بياني لنشاط إتمام الدروس والتحديات خلال آخر 7 أيام" font-family="Cairo, sans-serif">
                    <line x1="40" y1="230" x2="540" y2="230" stroke="#E2E8F0" stroke-width="1"/>
                    <line x1="40" y1="163" x2="540" y2="163" stroke="#E2E8F0" stroke-width="1"/>
                    <line x1="40" y1="97" x2="540" y2="97" stroke="#E2E8F0" stroke-width="1"/>
                    <line x1="40" y1="30" x2="540" y2="30" stroke="#E2E8F0" stroke-width="1"/>
                    <text x="30" y="234" font-size="11" fill="#64748B" text-anchor="end">0</text>
                    <text x="30" y="167" font-size="11" fill="#64748B" text-anchor="end">{{ (int) round($weeklyMax * 0.33) }}</text>
                    <text x="30" y="101" font-size="11" fill="#64748B" text-anchor="end">{{ (int) round($weeklyMax * 0.66) }}</text>
                    <text x="30" y="34" font-size="11" fill="#64748B" text-anchor="end">{{ $weeklyMax }}</text>
                    <polyline points="{{ $lessonPoints }}" fill="none" stroke="#0D9488" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    <polyline points="{{ $challengePoints }}" fill="none" stroke="#F59E0B" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    @foreach ($weeklyActivity as $i => $day)
                        <circle cx="{{ 40 + $i * 80 }}" cy="{{ round(230 - ($day['lessons'] / $weeklyMax) * 200) }}" r="4" fill="#fff" stroke="#0D9488" stroke-width="2"/>
                        <circle cx="{{ 40 + $i * 80 }}" cy="{{ round(230 - ($day['challenges'] / $weeklyMax) * 200) }}" r="4" fill="#fff" stroke="#F59E0B" stroke-width="2"/>
                    @endforeach
                    <g font-size="11" fill="#64748B" text-anchor="middle">
                        @foreach ($weeklyActivity as $i => $day)
                            <text x="{{ 40 + $i * 80 }}" y="248">{{ $day['label'] }}</text>
                        @endforeach
                    </g>
                </svg>
                <div class="mt-4 grid grid-cols-4 gap-1.5 text-center text-[11px] font-bold text-slate-600 min-[560px]:grid-cols-7 sm:gap-2 sm:text-xs">
                    @foreach ($weeklyActivity as $day)
                        <div class="min-w-0 break-words rounded-xl bg-slate-50 px-1 py-2">
                            <p>{{ $day['label'] }}</p>
                            <p class="mt-1 text-teal-700">{{ \App\Support\KodiText::count('lessons', $day['lessons']) }}</p>
                            <p class="text-amber-700">{{ \App\Support\KodiText::count('challenges', $day['challenges']) }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="rounded-3xl border border-[#D9F2EB] bg-white p-6 shadow-[0_2px_12px_rgba(15,42,46,0.07)] sm:p-8 xl:col-span-2">
            <h2 class="text-xl font-black text-[#0F2A2E]">حالة المسارات التعليمية</h2>
            <div class="mt-5 overflow-hidden">
                @if ($pathwaysStatus->isEmpty())
                    <p class="font-semibold text-slate-500">لا توجد مسارات بعد.</p>
                @else
                    <table class="w-full border-collapse text-start">
                        <thead>
                            <tr class="border-b-2 border-[#D9F2EB] text-sm text-slate-500">
                                <th scope="col" class="px-3 py-3 text-start font-extrabold">المسار</th>
                                <th scope="col" class="px-3 py-3 text-start font-extrabold">الإصدار</th>
                                <th scope="col" class="px-3 py-3 text-start font-extrabold">الحالة</th>
                            </tr>
                        </thead>
                        <tbody class="font-semibold text-slate-700">
                            @foreach ($pathwaysStatus as $row)
                                <tr class="border-b border-[#D9F2EB] last:border-b-0">
                                    <td class="px-3 py-4 font-bold text-slate-800">{{ $row['title'] }} ({{ $row['age_group'] }})</td>
                                    <td class="px-3 py-4" dir="ltr">{{ $row['version_no'] ? 'v'.$row['version_no'] : '—' }}</td>
                                    <td class="px-3 py-4">
                                        @if (($row['published_version_no'] ?? null) !== null)
                                            <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">منشور v{{ $row['published_version_no'] }}</span>
                                        @endif
                                        @if (($row['draft_version_no'] ?? null) !== null)
                                            <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-extrabold text-amber-800">مسودة v{{ $row['draft_version_no'] }}</span>
                                        @endif
                                        @if (($row['published_version_no'] ?? null) === null && ($row['draft_version_no'] ?? null) === null)
                                            <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">{{ $row['status'] === 'archived' ? 'مؤرشف' : 'لا يوجد إصدار' }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            <a href="{{ route('admin.pathways.index') }}" class="mt-5 inline-flex min-h-11 items-center font-extrabold text-teal-700 hover:text-teal-800">إدارة المسارات والإصدارات ←</a>
        </div>
    </div>

    <div class="mt-8 grid gap-4 sm:grid-cols-3">
        <a href="{{ route('admin.users.index') }}" class="rounded-3xl border border-[#D9F2EB] bg-white p-5 font-black text-[#0F2A2E] shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:-translate-y-1">المستخدمون ←</a>
        <a href="{{ route('admin.lessons.index') }}" class="rounded-3xl border border-[#D9F2EB] bg-white p-5 font-black text-[#0F2A2E] shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:-translate-y-1">الدروس ←</a>
        <a href="{{ route('admin.reports.index') }}" class="rounded-3xl border border-[#D9F2EB] bg-white p-5 font-black text-[#0F2A2E] shadow-[0_2px_12px_rgba(15,42,46,0.07)] transition hover:-translate-y-1">التقارير ←</a>
    </div>
@endsection
