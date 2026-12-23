@extends('layouts.app')

@section('title', $lesson->title)

@section('content')
    <article class="card lesson-article kodi-lesson-body">
        <img src="{{ asset('images/lesson-teacher-640.webp') }}" srcset="{{ asset('images/lesson-teacher-320.webp') }} 320w, {{ asset('images/lesson-teacher-640.webp') }} 640w, {{ asset('images/lesson-teacher.webp') }} 1920w" sizes="(max-width: 640px) 92vw, 448px" width="640" height="427" alt="معلم كودي يشرح درس اليوم" class="mx-auto mb-4 w-full max-w-md rounded-2xl" loading="lazy">
        <p>
            <a href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('learn.dashboard') }}" class="lesson-back">
                {{ auth()->user()->isAdmin() ? 'العودة إلى لوحة المدير' : 'العودة إلى مساري' }}
            </a>
        </p>
        <h1>{{ $lesson->title }}</h1>
        <div>{!! \App\Support\LessonBody::render($lesson->body) !!}</div>
        <h2>مواد الدرس</h2>
        @php($videoMedia = $lesson->media->firstWhere('kind', 'video'))
        @php($captionMedia = $lesson->media->firstWhere('kind', 'caption'))
        @php($captionSrc = $captionMedia?->captionSrc())
        @php($videoSrc = $videoMedia?->playableVideoSrc())
        @php($lessonVideo = $lesson->youtubeVideo())
        @foreach ($lesson->media as $media)
            @if ($captionSrc && $videoSrc && $media->is($captionMedia))
                @continue
            @endif
            @if ($media->is($videoMedia) && ! $videoSrc && $lessonVideo)
                {{-- فيديو بلا مصدر قابل للتشغيل (مفتاح مزروع وهمي مثلًا):
                     رابطه النصي يؤدي إلى 404، وبطاقة يوتيوب بالأسفل
                     تغطي فيديو الدرس — فلا نعرضه. --}}
                @continue
            @endif
            @if ($media->is($videoMedia) && $videoSrc)
                {{-- فيديو قابل للتشغيل فعلًا (ملف مباشر أو ملف محلي موجود):
                     مشغّل <video> حقيقي يرسل الأجزاء المشاهَدة إلى نقطة
                     تتبع الفيديو (FR-08). الروابط الخارجية غير المباشرة
                     (مثل يوتيوب) تبقى رابطًا خارجيًا دون مشغّل وهمي. --}}
                <video id="lesson-video" controls preload="metadata" src="{{ $videoSrc }}"
                    data-progress-url="{{ route('learn.lessons.video-progress.update', $lesson) }}">
                    @if ($captionSrc)
                        <track kind="captions" src="{{ $captionSrc }}" srclang="ar" label="العربية" default>
                    @endif
                </video>
                @if ($media->duration_seconds)
                    <span>المدة: {{ \App\Support\KodiText::count('seconds', $media->duration_seconds) }}</span>
                @endif
                @if (auth()->user()->isChild() && $enrollment)
                    @php($videoProgress = $enrollment->lessonProgress->firstWhere('lesson_id', $lesson->id))
                    <p id="video-status" role="status">
                        {{ $videoProgress?->video_done_at ? 'اكتملت مشاهدة الفيديو.' : 'شاهد الفيديو لتسجيل تقدمك.' }}
                    </p>
                @endif
            @elseif ($media->kind === 'image' && ($imageSrc = $media->imageSrc()))
                <figure class="mt-4">
                    <img src="{{ $imageSrc }}" alt="{{ $media->alt_text ?: 'صورة توضيحية للدرس' }}" width="1600" height="900" class="w-full rounded-2xl border border-[#D9F2EB] object-contain" style="aspect-ratio: 16 / 9" loading="lazy">
                    @if ($media->alt_text)
                        <figcaption class="mt-2 text-center text-sm font-bold text-slate-500">{{ $media->alt_text }}</figcaption>
                    @endif
                </figure>
            @else
                {{-- وسيط بلا مصدر قابل للعرض (مفتاح مزروع وهمي مثلًا):
                     رابطه سيعيد 404 من media.show — فلا نعرضه.
                     mediaShowUrl() يعكس شروط المتحكم بالضبط. --}}
                @php($mediaUrl = $media->mediaShowUrl())
                @if ($mediaUrl)
                    <p>
                        <a href="{{ $mediaUrl }}" class="media">
                            {{ $media->alt_text ?: 'فتح مادة الدرس' }}
                        </a>
                        @if ($media->kind === 'video' && $media->duration_seconds)
                            <span>المدة: {{ \App\Support\KodiText::count('seconds', $media->duration_seconds) }}</span>
                        @endif
                    </p>
                @endif
            @endif
        @endforeach

        {{-- فيديو الدرس التعليمي (يوتيوب — رابط فقط يفتح في تبويب جديد، لا تضمين
             ولا مشغّل): من config/kodi_videos.php عبر Lesson::youtubeVideo().
             لا يؤثر على تتبّع مشاهدة 90% — فالتتبّع يخصّ ملف الفيديو المرفوع
             في lesson_media فقط. --}}
        @if ($lessonVideo)
            <section class="rounded-3xl border border-[#D9F2EB] bg-white p-5 shadow-[0_2px_12px_rgba(15,42,46,0.07)] lesson-video" style="margin-top:1.25rem">
                <h2 style="margin-top:0">فيديو الدرس — شاهد وتعلّم</h2>
                <p>{{ $lessonVideo['video_title'] }}</p>
                <p>
                    <span>{{ $lessonVideo['language'] === 'ar' ? 'عربي' : 'English' }}</span>
                    @if (! empty($lessonVideo['general']))
                        <span>فيديو عام لموضوع المستوى</span>
                    @endif
                    @if (! empty($lessonVideo['channel']) && $lessonVideo['channel'] !== '—')
                        @if (! empty($lessonVideo['channel']) && $lessonVideo['channel'] !== '—')
                        @if (! empty($lessonVideo['channel']) && $lessonVideo['channel'] !== '—')
                        <span>القناة: {{ $lessonVideo['channel'] }}</span>
                    @endif
                    @endif
                    @endif
                </p>
                <p>
                    <a href="{{ $lessonVideo['url'] }}" target="_blank" rel="noopener" class="button youtube-button">شاهد فيديو الدرس على يوتيوب</a>
                </p>
                @if (auth()->user()->isChild() && $enrollment && ! $videoSrc)
                    <p>بعد مشاهدة الفيديو، اضغط «قرأت الدرس» بالأسفل ثم أكمل تحدي الدرس لإكماله.</p>
                @endif
            </section>
        @endif
        @if (auth()->user()->isChild() && $enrollment && $videoSrc)
            <script>
            (function () {
                var video = document.getElementById('lesson-video');
                var statusEl = document.getElementById('video-status');
                if (!video) return;
                var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                var segmentStart = null;
                var lastTime = 0;
                var lastFlush = 0;
                // طابور مقاطع بانتظار إقرار الخادم: لا تُحذف مقاطع
                // إلا بعد رد ناجح منه، والفشل يبقيها لإعادة الإرسال
                // (الخادم يدمج الفترات فالتكرار لا يضاعف التقدم).
                var pendingRanges = [];
                var sending = false;
                var lessonAlreadyCompleted = @js((bool) ($enrollment->lessonProgress->firstWhere('lesson_id', $lesson->id)?->completed_at));
                // دمج الفترات المتداخلة/المتجاورة قبل الإرسال: تراكم
                // أكثر من 100 فترة معلقة كان يضيع ما بعد أول دفعة
                // عند إغلاق الصفحة.
                function mergePending() {
                    pendingRanges.sort(function (a, b) { return a[0] - b[0]; });
                    var merged = [];
                    pendingRanges.forEach(function (range) {
                        var last = merged[merged.length - 1];
                        if (last && range[0] <= last[1] + 0.25) {
                            last[1] = Math.max(last[1], range[1]);
                        } else {
                            merged.push([range[0], range[1]]);
                        }
                    });
                    pendingRanges = merged;
                }
                var retryTimer = null;

                function sendPending(keepalive) {
                    if (!pendingRanges.length) return;
                    // طلب قيد الإرسال: المقاطع الجديدة تنتظر إقراره
                    // ثم تُرسل. عند pagehide نتجاوز الانتظار بـ
                    // keepalive حتى لا يضيع الطابور مع إغلاق الصفحة
                    // (إرسال مكرر محتمل آمن بدمج الخادم).
                    if (sending && !keepalive) return;
                    mergePending();
                    if (keepalive) {
                        // كل الدفعات دفعة واحدة بـkeepalive قبل الإغلاق.
                        var chunks = [];
                        for (var i = 0; i < pendingRanges.length; i += 100) {
                            chunks.push(pendingRanges.slice(i, i + 100));
                        }
                        pendingRanges = [];
                        // متسلسلة لا متوازية: دفعات متوازية تتقاسم
                        // مرساة الخادم فتُقلَّم تغطية بعضها وتضيع.
                        chunks.reduce(function (chain, chunk) {
                            return chain.then(function () {
                                return fetch(video.dataset.progressUrl, {
                                    method: 'POST',
                                    keepalive: true,
                                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                                    body: JSON.stringify({ played_ranges: chunk }),
                                }).catch(function () {});
                            });
                        }, Promise.resolve());
                        return;
                    }
                    var batch = pendingRanges.slice(0, 100);
                    sending = true;
                    fetch(video.dataset.progressUrl, {
                        method: 'POST',
                        keepalive: !!keepalive,
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ played_ranges: batch }),
                    }).then(function (response) {
                        if (!response.ok) throw new Error('progress rejected');
                        return response.json();
                    }).then(function (data) {
                        // إقرار الخادم وحده يفرغ الدفعة المرسلة؛
                        // مقاطع أُضيفت أثناء الإرسال تبقى للطلب التالي.
                        pendingRanges = pendingRanges.filter(function (range) {
                            return batch.indexOf(range) === -1;
                        });
                        // الخادم قد يقلّم التغطية ببدل زمني (تبويب
                        // ثانٍ يتقاسم المرساة): الجزء غير المعتمد
                        // يعود للطابور بدل ضياعه نهائيًا.
                        if (Array.isArray(data.played_ranges)) {
                            batch.forEach(function (range) {
                                var cursor = range[0];
                                data.played_ranges.forEach(function (accepted) {
                                    if (accepted[1] > cursor && accepted[0] <= cursor) {
                                        cursor = Math.max(cursor, accepted[1]);
                                    }
                                });
                                if (range[1] - cursor > 0.25) {
                                    pendingRanges.push([cursor, range[1]]);
                                }
                            });
                        }
                        sending = false;
                        if (data.completed && !lessonAlreadyCompleted) {
                            // اكتمل الدرس بالفيديو الآن: إعادة تحميل مرة
                            // واحدة لعرض حالة الإكمال وروابط المتابعة.
                            lessonAlreadyCompleted = true;
                            window.location.reload();
                            return;
                        }
                        if (statusEl) {
                            if (data.video_done) {
                                statusEl.textContent = 'اكتملت مشاهدة الفيديو.';
                            } else if (typeof data.watched_percent === 'number') {
                                statusEl.textContent = 'تمت مشاهدة ' + data.watched_percent + '% من الفيديو.';
                            }
                        }
                        if (pendingRanges.length) {
                            // ذيل مقلَّم يحتاج بدلًا زمنيًا يتراكم:
                            // إعادة بعد 15 ثانية لا فورًا، حتى لا
                            // حلقة طلبات تضرب حد المعدل.
                            if (!retryTimer) {
                                retryTimer = setTimeout(function () {
                                    retryTimer = null;
                                    sendPending(false);
                                }, 15000);
                            }
                        }
                    }).catch(function () {
                        // الفشل لا يفرغ الطابور: إعادة بعد 15 ثانية
                        // (إيقاع الإرسال الدوري نفسه) أو مع أي flush
                        // تالٍ (إيقاف/انتهاء/إغلاق) أيهما أسبق.
                        sending = false;
                        if (!retryTimer) {
                            retryTimer = setTimeout(function () {
                                retryTimer = null;
                                sendPending(false);
                            }, 15000);
                        }
                    });
                }

                function flush(end, keepOpen, keepalive) {
                    if (segmentStart !== null && end > segmentStart) {
                        pendingRanges.push([segmentStart, end]);
                        lastFlush = end;
                    }
                    segmentStart = keepOpen ? end : null;
                    sendPending(keepalive);
                }

                video.addEventListener('play', function () {
                    segmentStart = video.currentTime;
                    lastTime = video.currentTime;
                });
                video.addEventListener('timeupdate', function () {
                    if (video.paused || video.seeking) return;
                    if (segmentStart === null) {
                        segmentStart = video.currentTime;
                    } else if (video.currentTime - lastTime > Math.max(2, video.playbackRate * 1.5)) {
                        flush(lastTime, true);
                        segmentStart = video.currentTime;
                    }
                    lastTime = video.currentTime;
                    if (lastTime - lastFlush >= 15) {
                        flush(lastTime, true);
                    }
                });
                video.addEventListener('seeking', function () {
                    // القفز للخلف/الأمام: إفراغ المقطع المشاهد قبل
                    // القفزة بآخر وقت معروف، وإلا ضاع المقطع كله
                    // لأن نهاية المقطع الجديد أصغر من بدايته.
                    if (segmentStart !== null && lastTime > segmentStart) {
                        flush(lastTime, false);
                    } else {
                        segmentStart = null;
                    }
                    lastFlush = video.currentTime;
                });
                video.addEventListener('pause', function () {
                    lastTime = video.currentTime;
                    flush(lastTime, false);
                });
                video.addEventListener('ended', function () {
                    lastTime = video.currentTime;
                    flush(lastTime, false);
                });
                window.addEventListener('pagehide', function () {
                    lastTime = video.currentTime;
                    // keepalive: الطلب يكمل بعد إغلاق الصفحة/التنقل،
                    // ويشمل أي مقاطع سابقة لم يقرّها الخادم بعد.
                    flush(lastTime, false, true);
                });
            })();
            </script>
        @endif
        @if (auth()->user()->isChild() && $enrollment)
            @php($progress = $enrollment->lessonProgress->firstWhere('lesson_id', $lesson->id))
            @if ($progress?->completed_at)
                <p class="status mt-6">الدرس مكتمل.</p>
            @elseif ($progress?->read_at)
                <p class="status mt-6">تمت قراءة الدرس.</p>
            @else
                <form method="POST" action="{{ route('learn.lessons.read.store', $lesson) }}" class="mt-6">
                    @csrf
                    <button type="submit" class="button">قرأت الدرس</button>
                </form>
            @endif
        @endif
        @if ($lesson->challenge)
            <section class="card lesson-challenge">
                <h2>تحدي الدرس</h2>
                <p>{{ $lesson->challenge->prompt }}</p>
                @if ($lesson->challenge->hint)
                    <details>
                        <summary class="inline-flex min-h-11 cursor-pointer items-center font-bold text-teal-700">عرض تلميح</summary>
                        <p>{{ $lesson->challenge->hint }}</p>
                    </details>
                @endif
                @if (session('challenge_result'))
                    @php($result = session('challenge_result'))
                    <p class="{{ $result['is_correct'] ? 'status' : 'error' }}" role="status">
                        @if ($result['is_correct'])
                            إجابة صحيحة! حصلت على {{ \App\Support\KodiText::countOblique('stars', $result['stars']) }}.
                        @else
                            إجابة غير صحيحة. راجع الدرس وحاول مرة أخرى.
                        @endif
                        @if ($result['replayed'])
                            تم عرض نتيجة المحاولة المحفوظة.
                        @endif
                    </p>
                @endif

                @if (auth()->user()->isChild() && $enrollment)
                    <form method="POST" action="{{ route('learn.challenges.attempts.store', $lesson->challenge) }}" class="stack">
                        @csrf
                        <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
                        @if ($lesson->challenge->kind === 'predict')
                            <h3>ما الناتج المتوقع؟</h3>
                            <pre dir="ltr" class="max-w-full overflow-x-auto" tabindex="0"><code>{{ $lesson->challenge->config['code'] ?? '' }}</code></pre>
                            @foreach ($lesson->challenge->config['options'] ?? [] as $option)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-2xl border-2 border-slate-200 bg-white px-4 py-3 font-bold text-slate-700 transition hover:border-teal-600 has-[:checked]:border-teal-700 has-[:checked]:bg-teal-50">
                                    <input type="radio" name="option_id" value="{{ $option['id'] }}" required class="h-5 w-5 shrink-0 accent-teal-700" {{ old('option_id') === $option['id'] ? 'checked' : '' }}>
                                    {{ $option['text'] }}
                                </label>
                            @endforeach
                        @elseif ($lesson->challenge->kind === 'ordering')
                            <h3>رتِّب خطوات الحل</h3>
                            @foreach ($lesson->challenge->config['steps'] ?? [] as $step)
                                <label for="order-{{ $loop->index }}">الخطوة رقم {{ $loop->iteration }}</label>
                                <select class="kody-input" id="order-{{ $loop->index }}" name="order[]" required>
                                    <option value="">اختر الخطوة التي تأتي هنا</option>
                                    @foreach ($lesson->challenge->config['steps'] as $candidate)
                                        <option value="{{ $candidate['id'] }}" {{ old('order.'.$loop->parent->index) === $candidate['id'] ? 'selected' : '' }}>{{ $candidate['text'] }}</option>
                                    @endforeach
                                </select>
                            @endforeach
                        @elseif ($lesson->challenge->kind === 'fix')
                            <h3>اختر السطر الذي يحتاج إلى إصلاح</h3>
                            <label for="line_id">السطر</label>
                            <select class="kody-input" id="line_id" name="line_id" required>
                                <option value="">اختر السطر</option>
                                @foreach ($lesson->challenge->config['lines'] ?? [] as $line)
                                    <option value="{{ $line['id'] }}" {{ old('line_id') === $line['id'] ? 'selected' : '' }}>{{ $line['text'] }}</option>
                                @endforeach
                            </select>
                            <label for="replacement_id">التصحيح المناسب</label>
                            <select class="kody-input" id="replacement_id" name="replacement_id" required>
                                <option value="">اختر التصحيح</option>
                                @foreach ($lesson->challenge->config['replacements'] ?? [] as $replacement)
                                    <option value="{{ $replacement['id'] }}" {{ old('replacement_id') === $replacement['id'] ? 'selected' : '' }}>{{ $replacement['text'] }}</option>
                                @endforeach
                            </select>
                        @elseif ($lesson->challenge->kind === 'maze')
                            <h3>اكتب أوامر الوصول إلى الهدف</h3>
                            @php($mazeMaxSteps = max(1, min(12, (int) ($lesson->challenge->grading_key['max_steps'] ?? 12))))
                            @php($mazeGrid = $lesson->challenge->config['grid'] ?? [])
                            @php($mazeStart = $lesson->challenge->config['start'] ?? null)
                            @php($mazeGoal = $lesson->challenge->config['goal'] ?? null)
                            <p>اختر الاتجاهات بالترتيب. يمكنك استخدام ما يصل إلى {{ \App\Support\KodiText::countOblique('steps', $mazeMaxSteps) }}. ابدأ من الروبوت وتجنَّب الجدران حتى تصل إلى العلم.</p>
                            @if (is_array($mazeGrid) && $mazeGrid !== [])
                                {{-- وصف نصي كامل لقارئ الشاشة: إحداثيات البداية
                                     والهدف والجدران صفًا صفًا (الصف والعمود من 1).
                                     تعبير واحد سطري؛ كتلة PHP متعددة الأسطر هنا
                                     تكسر تجميع Blade بعد تعبيرات سطرية سابقة. --}}
                                @php($mazeWalls = collect($mazeGrid)->flatMap(fn ($rowCells, $r) => collect((array) $rowCells)->filter()->keys()->map(fn ($c) => 'الصف '.($r + 1).' العمود '.($c + 1)))->all())
                                <div class="my-4 inline-block rounded-3xl border-2 border-teal-100 bg-white p-3">
                                    <p class="sr-only">خريطة المتاهة: {{ \App\Support\KodiText::count('rows', count($mazeGrid)) }}. @if (is_array($mazeStart)) البداية في الصف {{ (int) $mazeStart[0] + 1 }} العمود {{ (int) $mazeStart[1] + 1 }}. @endif @if (is_array($mazeGoal)) الهدف في الصف {{ (int) $mazeGoal[0] + 1 }} العمود {{ (int) $mazeGoal[1] + 1 }}. @endif @if ($mazeWalls) الجدران في: {{ implode('؛ ', $mazeWalls) }}. @else لا جدران في المتاهة. @endif</p>
                                    @foreach ($mazeGrid as $rowIndex => $row)
                                        <div class="flex" dir="ltr">
                                            @foreach ((array) $row as $colIndex => $cell)
                                                @php($isStart = is_array($mazeStart) && (int) $mazeStart[0] === $rowIndex && (int) $mazeStart[1] === $colIndex)
                                                @php($isGoal = is_array($mazeGoal) && (int) $mazeGoal[0] === $rowIndex && (int) $mazeGoal[1] === $colIndex)
                                                <span class="maze-cell flex shrink-0 items-center justify-center rounded-xl border-2 text-lg {{ $cell ? 'border-slate-700 bg-slate-700' : 'border-teal-100 bg-teal-50' }}" title="{{ $isStart ? 'البداية' : ($isGoal ? 'الهدف' : ($cell ? 'جدار' : 'طريق')) }}">
                                                    @if ($isStart)<span aria-hidden="true">🤖</span><span class="sr-only">البداية</span>
                                                    @elseif ($isGoal)<span aria-hidden="true">🏁</span><span class="sr-only">الهدف</span>
                                                    @endif
                                                </span>
                                            @endforeach
                                        </div>
                                    @endforeach
                                    <p class="mt-2 text-center text-sm font-bold text-slate-600"><span aria-hidden="true">🤖</span> البداية &nbsp; <span aria-hidden="true">🏁</span> الهدف &nbsp; المربع الداكن = جدار</p>
                                </div>
                            @endif
                            <div class="grid md:grid-cols-2">
                                @for ($step = 0; $step < $mazeMaxSteps; $step++)
                                    <div class="maze-step">
                                        <label for="command-{{ $step }}">الخطوة {{ $step + 1 }}</label>
                                        <select class="kody-input" id="command-{{ $step }}" name="commands[]">
                                            <option value="">إنهاء الأوامر هنا</option>
                                            @foreach ($lesson->challenge->config['commands'] ?? [] as $command)
                                                <option value="{{ $command }}" {{ old('commands.'.$step) === $command ? 'selected' : '' }}>
                                                    {{ ['up' => 'أعلى', 'down' => 'أسفل', 'left' => 'يسار', 'right' => 'يمين'][$command] ?? $command }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endfor
                            </div>
                        @endif
                        <button type="submit" class="button">تحقَّق من إجابتي</button>
                    </form>
                @endif
            </section>
        @endif
    </article>
@endsection
