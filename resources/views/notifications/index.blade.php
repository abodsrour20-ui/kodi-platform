@extends('layouts.app')

@section('title', 'الإشعارات')

@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-extrabold text-slate-900">الإشعارات</h1>
            @if (($unreadCount ?? 0) > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="rounded-full bg-teal-700 px-4 py-2 text-sm font-bold text-white transition hover:bg-teal-800">
                        تحديد الكل كمقروءة
                    </button>
                </form>
            @endif
        </div>

        @forelse ($notifications as $notification)
            <div class="mb-3 rounded-2xl border p-4 {{ $notification->read_at ? 'border-slate-200 bg-white' : 'border-teal-200 bg-teal-50' }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-extrabold text-slate-900">{{ $notification->data['title'] ?? 'إشعار جديد' }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $notification->data['message'] ?? '' }}</p>
                        <p class="mt-2 text-xs font-bold text-slate-500">{{ $notification->created_at->diffInSeconds(now()) < 60 ? 'الآن' : $notification->created_at->diffForHumans() }}</p>
                    </div>
                    @unless ($notification->read_at)
                        <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                            @csrf
                            <button type="submit" aria-label="تحديد إشعار «{{ $notification->data['title'] ?? 'إشعار جديد' }}» كمقروءة" class="rounded-full border border-teal-200 bg-white min-h-11 px-3 py-2 text-xs font-bold text-teal-700 transition hover:bg-teal-100">
                                تحديد كمقروءة
                            </button>
                        </form>
                    @endunless
                </div>
                @if (! empty($notification->data['url']))
                    <a href="{{ $notification->data['url'] }}" aria-label="فتح الرابط المرتبط بإشعار «{{ $notification->data['title'] ?? 'إشعار جديد' }}»" class="mt-3 inline-flex min-h-11 items-center text-sm font-bold text-teal-700 hover:text-teal-900">فتح الرابط المرتبط بالإشعار</a>
                @endif
            </div>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center font-bold text-slate-500">
                {{ $notifications->total() === 0 ? 'لا توجد إشعارات بعد.' : 'لا إشعارات في هذه الصفحة؛ عد إلى الصفحة الأولى من روابط التنقل أسفل القائمة.' }}
            </div>
        @endforelse

        <div class="mt-6">
            {{ $notifications->links() }}
        </div>
    </div>
@endsection
