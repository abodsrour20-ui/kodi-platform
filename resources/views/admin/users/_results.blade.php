{{-- تطبيق 8: جزء النتائج والترقيم؛ يُعرض داخل الصفحة كاملة،
     ويُعاد وحده عند طلب AJAX للفلترة اللحظية دون إعادة تحميل. --}}
<div class="mt-6 overflow-x-auto rounded-3xl border border-[#D9F2EB] bg-white shadow-[0_2px_12px_rgba(15,42,46,0.07)]" tabindex="0">
    @if ($users->total() === 0)
        @if ($filter->hasFilters())
            <p class="px-6 py-10 text-center text-lg font-black text-slate-700">لا نتائج مطابقة لبحثك أو الفلاتر الحالية؛ جرّب كلمة أخرى أو <a href="{{ route('admin.users.index') }}" class="text-teal-700 underline">اعرض كل المستخدمين</a>.</p>
        @else
            <p class="px-6 py-10 text-center text-lg font-black text-slate-700">لا يوجد مستخدمون بعد؛ سيظهر أولياء الأمور والأطفال هنا فور تسجيلهم، أو استورد أولياء أمور من ملف أعلاه.</p>
        @endif
    @elseif ($users->isEmpty())
        <p class="px-6 py-10 text-center text-lg font-black text-slate-700">لا مستخدمين في هذه الصفحة؛ <a href="{{ request()->fullUrlWithQuery(['page' => 1]) }}" class="text-teal-700 underline">عد إلى الصفحة الأولى</a>.</p>
    @else
        <table class="w-full border-collapse text-start">
            <thead>
                <tr class="border-b-2 border-[#D9F2EB] text-sm text-slate-500">
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">المستخدم</th>
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">الدور</th>
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">الحساب</th>
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">تاريخ التسجيل</th>
                    <th scope="col" class="px-4 py-3 text-start font-extrabold">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="font-semibold text-slate-700">
                @foreach ($users as $user)
                    <tr class="border-b border-[#D9F2EB] last:border-b-0">
                        <td class="px-4 py-4 font-bold text-slate-800">{{ $user->name }}</td>
                        <td class="px-4 py-4">
                            @if ($user->role === 'parent')
                                <span class="rounded-full bg-teal-50 px-3 py-1 text-sm font-extrabold text-teal-700 ring-1 ring-teal-100">ولي أمر</span>
                            @else
                                <span class="rounded-full bg-sky-50 px-3 py-1 text-sm font-extrabold text-sky-700 ring-1 ring-sky-100">طفل</span>
                            @endif
                        </td>
                        <td class="px-4 py-4">
                            @if ($user->is_active)
                                <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-extrabold text-emerald-800">مفعّل</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-extrabold text-slate-600">معطّل</span>
                            @endif
                        </td>
                        <td class="px-4 py-4" dir="ltr">{{ $user->created_at?->format('Y-m-d') }}</td>
                        <td class="px-4 py-4">
                            <a href="{{ route('admin.users.show', $user) }}" aria-label="تفاصيل {{ $user->name }}" class="inline-flex rounded-full border border-teal-100 bg-teal-50 min-h-11 px-4 py-2 text-xs font-black text-teal-700 transition hover:bg-teal-100">التفاصيل</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
<div class="mt-6">
    {{ $users->links() }}
</div>
