<?php

namespace Database\Seeders;

use App\Models\Assessment;
use App\Models\Challenge;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CurriculumSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(fn () => $this->seedCurriculum());
    }

    private function seedCurriculum(): void
    {
        foreach ($this->pathwayDefinitions() as $definition) {
            // firstOrCreate: إعادة التشغيل لا تعيد كتابة عنوان/slug مسار
            // موجود (slug مفتاح فيديوهات الدروس المنشورة).
            $pathway = Pathway::firstOrCreate(
                ['age_group' => $definition['age_group']],
                ['title' => $definition['title'], 'slug' => $definition['slug']],
            );

            $pathVersion = PathVersion::firstOrCreate(
                ['pathway_id' => $pathway->id, 'version_no' => 1],
                [
                    'status' => 'published',
                    'published_at' => now(),
                ],
            );

            if ($definition['age_group'] === '10-12') {
                $child = Child::whereHas('user', fn ($query) => $query->where('username', 'hero10'))->first();
                // التسجيل على الإصدار المنشور الحالي فقط: لو كان v1
                // مسودة/مؤرشفًا وإصدار آخر منشورًا، لا يُحبس الطفل
                // التجريبي في إصدار لا يستطيع التعلم فيه. بلا إصدار
                // منشور لا يُنشأ تسجيل (يُنشأ عند النشر لاحقًا).
                $publishedVersion = PathVersion::query()
                    ->where('pathway_id', $pathway->id)
                    ->where('status', 'published')
                    ->orderByDesc('version_no')
                    ->first();
                if ($child && $publishedVersion) {
                    // يُنشأ التسجيل مرة واحدة فقط؛ إعادة التشغيل لا تمسح مستوى البداية أو XP.
                    Enrollment::firstOrCreate(
                        ['child_id' => $child->id],
                        [
                            'path_version_id' => $publishedVersion->id,
                            'start_level_id' => null,
                            'xp_total' => 0,
                        ],
                    );
                }
            }

            // حماية المنشور: إعادة تشغيل البذرة على إصدار منشور/مؤرشف
            // موجود لا تمس محتواه أبدًا (كانت تعيد placeholder الوسائط
            // وتكتب فوق دروس/أسئلة عدّلها المدير). المسودة تُستكمل فقط.
            if ($pathVersion->wasRecentlyCreated || $pathVersion->status === 'draft') {
                $this->seedPathVersion($pathVersion, $definition);
            }
        }
    }

    /**
     * يزرع مستويات ودروس وتحديات واختبارات نسخة مسار واحدة.
     */
    private function seedPathVersion(PathVersion $pathVersion, array $definition): void
    {
        // firstOrCreate في كل ما يلي: استكمال مسودة موجودة يضيف
        // الناقص فقط ولا يكتب فوق تعديلات المدير (عناوين، محتوى،
        // وسائط، تحديات، أسئلة) عند إعادة تشغيل البذرة.
        $lessonsByLevel = [];
        foreach ($definition['levels'] as $levelIndex => $levelDefinition) {
            $position = $levelIndex + 1;
            $level = Level::firstOrCreate(
                ['path_version_id' => $pathVersion->id, 'position' => $position],
                ['title' => $levelDefinition['title']],
            );

            foreach ($levelDefinition['lessons'] as $lessonIndex => [$title, $body]) {
                $lessonPosition = $lessonIndex + 1;
                // withTrashed: درس مؤرشف بنفس الموضع يبقى مؤرشفًا
                // كما تركه المدير، ولا ينهار الزرع على القيد الفريد.
                $lesson = Lesson::withTrashed()->firstOrCreate(
                    ['level_id' => $level->id, 'position' => $lessonPosition],
                    [
                        'title' => $title,
                        'body' => $body,
                        'code_language' => $levelDefinition['code_language'],
                        'reward_xp' => 10,
                    ],
                );
                $lessonsByLevel[$position][] = $lesson;

                $this->seedMedia($lesson, $position, $lessonPosition, $title);
                $this->seedChallenge(
                    $lesson,
                    $levelDefinition['challenges'][$lessonIndex],
                    $position,
                    $lessonPosition,
                );
            }
        }

        $placement = Assessment::firstOrCreate(
            [
                'path_version_id' => $pathVersion->id,
                'level_id' => null,
                'kind' => 'placement',
            ],
            ['pass_percent' => null],
        );

        $placementQuestions = [];
        foreach ($lessonsByLevel as $levelPosition => $lessons) {
            foreach (array_slice($this->questionSet($definition['age_group'], $levelPosition), 0, 3) as $question) {
                $placementQuestions[] = $question;
            }
        }
        $this->seedQuestions($placement, $placementQuestions);

        foreach ($lessonsByLevel as $levelPosition => $lessons) {
            $level = $lessons[0]->level;
            $assessment = Assessment::firstOrCreate(
                [
                    'path_version_id' => $pathVersion->id,
                    'level_id' => $level->id,
                    'kind' => 'level_end',
                ],
                ['pass_percent' => 80],
            );
            $this->seedQuestions($assessment, $this->questionSet($definition['age_group'], $levelPosition));
        }
    }

    /**
     * تعريفات المسارات الثلاثة من جدول المنهج في SRS (§2 — المنهج التعليمي):
     * 7–9 بلا لغة (بصرية)، 10–12 Python، 13–15 Python ثم Java.
     * كل مسار 3 مستويات، وكل مستوى 3 دروس.
     *
     * @return list<array{age_group: string, title: string, slug: string, levels: list<array{title: string, code_language: string, lessons: list<array{0: string, 1: string}>, challenges: list<array{kind: string, prompt: string, hint: string, config: array, grading_key: array}>}>}>
     */
    private function pathwayDefinitions(): array
    {
        return [
            [
                'age_group' => '7-9',
                'title' => 'مغامرات البرمجة للصغار',
                'slug' => 'masar-7-9',
                'levels' => [
                    [
                        'title' => 'التسلسل',
                        'code_language' => 'none',
                        'lessons' => [
                            ['رتّب الخطوات', "البرنامج سلسلة خطوات مرتبة: الحاسوب ينفذ الخطوة الأولى ثم الثانية ثم الثالثة، ولا يخمن الترتيب وحده.\nمثال: لغسل اليدين نفتح الماء أولًا، ثم نضع الصابون، ثم نفرك، ثم نشطف ونجفف. لو بدأنا بالتجفيف قبل الماء فلن ننظف أيدينا!\nعندما تكتب خطواتك مرتبة من الأول إلى الأخير، ينجح برنامجك من أول مرة."],
                            ['ماذا يحدث أولًا؟', "قبل أن نبدأ أي مهمة نسأل: ما الخطوة الأولى؟ لأن كل خطوة تعتمد على التي قبلها.\nمثال: لزراعة بذرة نحفر الحفرة أولًا، ثم نضع البذرة، ثم نغطيها بالتراب، ثم نسقيها بالماء.\nلو سقينا قبل وضع البذرة لضاع الماء بلا فائدة. الترتيب الصحيح يوفر الوقت ويجعل النتيجة صحيحة."],
                            ['أكمل التسلسل', "أحيانًا تكون خطوة ناقصة في وسط السلسلة، ومهمتنا أن نجدها ونضعها في مكانها الصحيح.\nمثال: أستيقظ، أغسل وجهي، ...، أذهب إلى المدرسة. الخطوة الناقصة هي: أتناول الفطور وأحمل حقيبتي.\nانظر إلى ما قبل الفراغ وما بعده، وستعرف الخطوة التي تربطهما."],
                        ],
                        'challenges' => [
                            $this->ordering('رتّب خطوات غسل اليدين من الأول إلى الأخير.', 'ابدأ بالماء، وانتهِ بالتجفيف.', ['نفرك بالصابون', 'نفتح الماء', 'نجفف بالمنشفة', 'نشطف بالماء'], [1, 0, 3, 2]),
                            $this->maze('قُد الروبوت إلى العلم متجنبًا الجدران.', 'جرّب النزول أولًا ثم التحرك يمينًا.', [[0, 0, 1], [0, 1, 0], [0, 0, 0]], [0, 0], [2, 2], 8),
                            $this->ordering('رتّب خطوات زراعة بذرة.', 'الحفرة تأتي قبل البذرة، والماء في النهاية.', ['نسقي بالماء', 'نضع البذرة', 'نحفر الحفرة', 'نغطي بالتراب'], [2, 1, 3, 0]),
                        ],
                    ],
                    [
                        'title' => 'التكرار والعدّ',
                        'code_language' => 'none',
                        'lessons' => [
                            ['كرِّر الأمر', "عندما نريد فعل الشيء نفسه مرات كثيرة، لا نكتبه كل مرة؛ نستخدم التكرار.\nمثال: بدل أن نقول «صفق، صفق، صفق، صفق» نقول: «كرِّر التصفيق 4 مرات».\nالتكرار يجعل برنامجنا أقصر وأسهل في القراءة والتعديل."],
                            ['العدّ مع التكرار', "مع كل تكرار نعدّ: مرة، مرتان، ثلاث مرات... حتى نصل إلى العدد المطلوب ثم نتوقف.\nمثال: أقفز وأعدّ: 1، 2، 3، 4، 5 — توقفت عند خمس قفزات لأن هذا هو العدد المطلوب.\nالعدّ الصحيح يمنع التكرار من الاستمرار بلا نهاية."],
                            ['اختصر الخطوات بالتكرار', "الخطوات المتشابهة الكثيرة يمكن اختصارها في تكرار واحد منظم.\nمثال: رسم 6 نجوم على صف واحد: «كرر 6 مرات: ارسم نجمة ثم تحرك خطوة».\nبدل 12 خطوة مكتوبة، صارت عندنا خطوتان داخل تكرار — وهذا هو ذكاء البرمجة!"],
                        ],
                        'challenges' => [
                            $this->maze('قُد الروبوت إلى العلم في هذه المتاهة الجديدة.', 'الطريق يمر من الأعلى ثم ينزل.', [[0, 0, 0], [1, 1, 0], [0, 0, 0]], [0, 0], [2, 0], 10),
                            $this->ordering('رتّب خطوات عدّ القفزات حتى خمس.', 'ابدأ من الصفر، وعدّ بعد كل قفزة.', ['أعدّ: 3، 4، 5', 'أقف على الأرض وأبدأ من صفر', 'أقفز وأعدّ: 1', 'أقفز وأعدّ: 2'], [1, 2, 3, 0]),
                            $this->maze('قُد الروبوت إلى العلم في متاهة التكرار متجنبًا الجدران.', 'تحرك يمينًا أولًا، فالأسفل مسدود.', [[0, 0, 0, 0], [1, 1, 0, 1], [0, 0, 0, 0]], [0, 0], [2, 3], 10),
                        ],
                    ],
                    [
                        'title' => 'الشرط وتتبُّع الناتج',
                        'code_language' => 'none',
                        'lessons' => [
                            ['إذا حدث هذا…', "الشرط قرار: إذا تحقق شيء نفعل كذا، وإلا نفعل شيئًا آخر.\nمثال: إذا كان الجو ممطرًا آخذ المظلة، وإلا أخرج بدونها.\nالبرنامج يفحص الشرط أولًا، ثم يختار طريقًا واحدًا فقط من الطريقين."],
                            ['اختر المسار الصحيح', "عند كل شرط توجد مسارات، ونختار المسار الذي يناسب الحالة الحقيقية.\nمثال: إذا كانت الإشارة خضراء أعبر الشارع، وإذا كانت حمراء أقف وأنتظر.\nفحص الشرط بدقة قبل الاختيار يحمينا من الخطأ."],
                            ['تتبُّع الناتج خطوة بخطوة', "تتبُّع الناتج يعني أن نتخيل تنفيذ البرنامج خطوة خطوة ونسجل ما يحدث في كل خطوة.\nمثال: معي 3 أقلام، أعطيت صديقي قلمًا فصار معي قلمان، ثم اشتريت قلمين فصار معي 4 أقلام.\nبهذا التتبع نكتشف الخطأ في مكانه بدل أن نبحث في البرنامج كله."],
                        ],
                        'challenges' => [
                            $this->ordering('رتّب خطوات قرار المظلة.', 'انظر إلى السماء قبل أن تقرر.', ['آخذ المظلة إن مطرت وأتركها إن لم تمطر', 'أنظر إلى السماء', 'أخرج من البيت', 'أفحص: هل تمطر؟'], [1, 3, 0, 2]),
                            $this->maze('اختر المسار الصحيح وقُد الروبوت إلى العلم.', 'بعض الطرق مسدودة؛ انزل من اليسار ثم اعبر الأسفل واصعد من اليمين.', [[0, 1, 0], [0, 1, 0], [0, 0, 0]], [0, 0], [0, 2], 10),
                            $this->ordering('رتّب تتبع الأقلام خطوة بخطوة.', 'تابع العدد بعد كل خطوة.', ['اشتريت قلمين فصار معي 4', 'معي 3 أقلام', 'أعطيت صديقي قلمًا فصار معي قلمان'], [1, 2, 0]),
                        ],
                    ],
                ],
            ],
            [
                'age_group' => '10-12',
                'title' => 'مسار البرمجة للمبدعين',
                'slug' => 'masar-10-12',
                'levels' => [
                    [
                        'title' => 'print والمتغيرات',
                        'code_language' => 'python',
                        'lessons' => [
                            ['عرض أول رسالة', "الأمر print يعرض الكلمات والأرقام على الشاشة، وهو أول ما يتعلمه كل مبرمج.\nمثال:\nprint('مرحبًا بالعالم')\nالنص يوضع بين علامتي تنصيص، وعند التشغيل تظهر الرسالة كما كتبناها تمامًا."],
                            ['الأرقام والعمليات', "الحاسوب آلة حاسبة سريعة: يجمع ويطرح ويضرب ويقسم، وprint يعرض الناتج.\nمثال:\nprint(7 + 5)\nprint(4 * 3)\nسيطبع البرنامج 12 ثم 12. لاحظ أن علامة الضرب في الكود هي * وليست ×."],
                            ['التعرّف على المتغيرات', "المتغير صندوق له اسم نخزن فيه قيمة ونستخدمها متى احتجنا.\nمثال:\nname = 'سارة'\nage = 11\nprint(name)\nprint(age)\nإذا غيّرنا قيمة الصندوق تغيّر الناتج في كل مكان يستخدمه."],
                        ],
                        'challenges' => [
                            $this->predict('ماذا سيطبع كود عرض الرسالة؟', 'النص بين علامتي التنصيص يُطبع كما هو.', "print('أهلًا كودي')", 'python', ['أهلًا كودي', 'print', 'خطأ في الكود'], 0),
                            $this->ordering('رتّب خطوات برنامج يعرض اسمك وعمرك.', 'خزّن القيم في المتغيرات قبل عرضها.', ['print(name)', 'age = 11', 'print(age)', "name = 'سارة'"], [3, 1, 0, 2]),
                            $this->fix('في هذا الكود خطأ واحد؛ اختر الكود الصحيح.', 'اسم المتغير يجب أن يكون نفسه عند التخزين والعرض.', "score = 10\nprint(scroe)", ["score = 10\nprint(scroe)", "score = 10\nprint(score)", "10 = score\nprint(score)"], 1),
                        ],
                    ],
                    [
                        'title' => 'if / else',
                        'code_language' => 'python',
                        'lessons' => [
                            ['اتخاذ القرار', "بأمر if يفحص البرنامج شرطًا، فإذا كان صحيحًا ينفذ التعليمات التي تحته.\nمثال:\nage = 12\nif age >= 10:\n    print('يمكنك اللعب')\nالمسافة في بداية السطر الثاني مهمة؛ فهي تعني أن السطر تابع لشرط if."],
                            ['مسار if و else', "مع else يختار البرنامج بين نتيجتين: واحدة إذا تحقق الشرط، وأخرى إذا لم يتحقق.\nمثال:\nscore = 45\nif score >= 50:\n    print('ناجح')\nelse:\n    print('حاول مجددًا')\nلأن 45 أصغر من 50، سيطبع البرنامج: حاول مجددًا."],
                            ['مقارنة القيم', "علامات المقارنة تسأل سؤالًا جوابه صحيح أو خطأ: أكبر من >، أصغر من <، يساوي ==، لا يساوي !=.\nمثال:\nprint(8 > 5)\nprint(8 == 5)\nسيطبع البرنامج True ثم False. انتبه: = واحدة للتخزين، و== للمقارنة."],
                        ],
                        'challenges' => [
                            $this->maze('قُد الروبوت إلى العلم؛ كل خطوة قرار.', 'افحص كل طريق قبل دخوله، فبعضه مسدود.', [[0, 0, 1, 0], [1, 0, 1, 0], [0, 0, 0, 0]], [0, 0], [0, 3], 12),
                            $this->predict('ماذا سيطبع كود الدرجات؟', 'قارن 45 بالعدد 50 أولًا.', "score = 45\nif score >= 50:\n    print('ناجح')\nelse:\n    print('حاول مجددًا')", 'python', ['ناجح', 'حاول مجددًا', '45'], 1),
                            $this->ordering('رتّب خطوات برنامج يقارن عددين ويعرض الأكبر.', 'خزّن العددين، ثم قارن، ثم اعرض.', ["print('الأول أكبر')", 'a = 8', 'if a > b:', 'b = 5'], [1, 3, 2, 0]),
                        ],
                    ],
                    [
                        'title' => 'for / while',
                        'code_language' => 'python',
                        'lessons' => [
                            ['التكرار باستخدام for', "حلقة for تكرر التعليمات عددًا محددًا من المرات نعرفه مسبقًا.\nمثال:\nfor i in range(3):\n    print(i)\nسيطبع البرنامج 0 ثم 1 ثم 2. الدالة range(3) تعطي ثلاثة أعداد تبدأ من الصفر."],
                            ['التكرار باستخدام while', "حلقة while تكرر ما دام الشرط صحيحًا، وتتوقف عندما يصبح خطأ.\nمثال:\ncount = 1\nwhile count <= 3:\n    print(count)\n    count = count + 1\nسيطبع 1 ثم 2 ثم 3. سطر الزيادة مهم؛ بدونه لا يتغير الشرط وتدور الحلقة للأبد."],
                            ['اختيار نوع التكرار', "إذا عرفت عدد المرات مسبقًا استخدم for، وإذا كان التوقف يعتمد على شرط استخدم while.\nمثال: طباعة الأعداد من 1 إلى 10 تناسبها for، أما التخمين حتى الإجابة الصحيحة فتناسبه while.\nاختيار الحلقة المناسبة يجعل كودك أقصر وأوضح."],
                        ],
                        'challenges' => [
                            $this->fix('في حلقة for هذه خطأ؛ اختر السطر الصحيح.', 'بعد range(3) تأتي نقطتان رأسيتان.', 'for i in range(3)', ['for i in range(3):', 'for i in range 3:', 'for (i in range(3))'], 0),
                            $this->maze('قُد الروبوت إلى العلم خطوة بعد خطوة كما تفعل الحلقة.', 'كرر الاتجاه نفسه ما دام الطريق مفتوحًا.', [[0, 0, 0, 0], [0, 1, 1, 0], [0, 0, 0, 0]], [0, 0], [2, 3], 12),
                            $this->predict('ماذا سيطبع كود حلقة while؟', 'تتبع قيمة count في كل دورة.', "count = 1\nwhile count <= 3:\n    print(count)\n    count = count + 1", 'python', ['1 2 3', '0 1 2', '1 2 3 4'], 0),
                        ],
                    ],
                ],
            ],
            [
                'age_group' => '13-15',
                'title' => 'مسار البرمجة المتقدم',
                'slug' => 'masar-13-15',
                'levels' => [
                    [
                        'title' => 'قوائم ودوال',
                        'code_language' => 'python',
                        'lessons' => [
                            ['القوائم: تخزين مجموعات', "القائمة تخزن مجموعة قيم مرتبة في متغير واحد، بدل متغير لكل قيمة.\nمثال:\nfruits = ['تفاح', 'موز', 'عنب']\nprint(len(fruits))\nالدالة len تعطي عدد العناصر، فيطبع البرنامج 3."],
                            ['الوصول إلى عناصر القائمة', "نصل إلى عنصر القائمة برقمه (الفهرس)، والعدّ يبدأ من الصفر لا من واحد.\nمثال:\nfruits = ['تفاح', 'موز', 'عنب']\nprint(fruits[0])\nfruits.append('برتقال')\nيطبع البرنامج «تفاح»، ثم تضيف append عنصرًا جديدًا في نهاية القائمة."],
                            ['الدوال: نظّم كودك', "الدالة مجموعة تعليمات لها اسم، نكتبها مرة ونستدعيها كلما احتجنا، وقد تعيد قيمة بـ return.\nمثال:\ndef double(n):\n    return n * 2\nprint(double(6))\nيطبع البرنامج 12؛ لأن الدالة ضربت 6 في 2 وأعادت الناتج."],
                        ],
                        'challenges' => [
                            $this->predict('ماذا سيطبع كود قائمة الألوان؟', 'len تحسب عدد عناصر القائمة.', "colors = ['أحمر', 'أزرق', 'أخضر', 'أصفر']\nprint(len(colors))", 'python', ['3', '4', 'أحمر'], 1),
                            $this->fix('في سطر الوصول إلى عنصر القائمة خطأ؛ اختر الصحيح.', 'الفهرسة بأقواس مربعة، والعدّ من الصفر.', 'print(fruits(1))', ['print(fruits[1])', 'print(fruits{1})', 'print(fruits.1)'], 0),
                            $this->predict('ماذا سيطبع كود دالة المربع؟', 'الدالة تعيد مربع العدد.', "def square(n):\n    return n * n\nprint(square(4))", 'python', ['8', '16', '4'], 1),
                        ],
                    ],
                    [
                        'title' => 'خوارزميات صغيرة',
                        'code_language' => 'python',
                        'lessons' => [
                            ['خطوات حل المشكلة', "الخوارزمية خطوات مرتبة وواضحة لحل مشكلة، نكتبها قبل الكود نفسه.\nمثال: إيجاد أكبر عدد في قائمة: ابدأ بأول عدد واعتبره الأكبر، ثم قارنه بكل عدد بعده، وكلما وجدت أكبر حدّثه.\nفي النهاية يكون معك أكبر عدد فعلًا، لأنك فحصت الجميع."],
                            ['صمِّم خوارزمية صغيرة', "تصميم الخوارزمية: حدّد المدخلات، ثم الخطوات، ثم الناتج المتوقع.\nمثال: حساب مجموع درجات: ابدأ بمجموع صفر، وأضف كل درجة إليه واحدة بعد أخرى، ثم اعرض المجموع.\nجرّب خوارزميتك على مثال صغير بيدك قبل كتابة الكود."],
                            ['اختبر خوارزميتك', "الاختبار يعني تجربة الخوارزمية على أمثلة مختلفة، منها الحالات الطرفية كالقائمة الفارغة أو عدد واحد.\nمثال: خوارزمية الأكبر مع [5] تعطي 5، ومع [3, 9, 4] تعطي 9.\nإذا نجحت كل الأمثلة، فخوارزميتك جاهزة للتحويل إلى كود."],
                        ],
                        'challenges' => [
                            $this->fix('هذا السطر من خوارزمية المجموع فيه خطأ؛ اختر الصحيح.', 'نضيف الدرجة إلى المجموع لا نستبدله بها.', 'total = grade', ['total = total + grade', 'total == grade', 'grade = total + grade'], 0),
                            $this->predict('ما ناتج خوارزمية أكبر عدد على هذه القائمة؟', 'قارن كل عدد بالأكبر حتى الآن.', "numbers = [3, 9, 4]\nprint(max(numbers))", 'python', ['3', '4', '9'], 2),
                            $this->ordering('رتّب خطوات تصميم خوارزمية واختبارها.', 'افهم المشكلة قبل كتابة أي خطوة.', ['اختبر بأمثلة مختلفة', 'حدّد المدخلات والناتج', 'اكتب الخطوات مرتبة', 'افهم المشكلة'], [3, 1, 2, 0]),
                        ],
                    ],
                    [
                        'title' => 'Java: البنية والأنواع',
                        'code_language' => 'java',
                        'lessons' => [
                            ['أول برنامج Java', "برنامج Java يعيش داخل صنف (class)، ويبدأ التنفيذ من الدالة main.\nمثال:\npublic class Main {\n    public static void main(String[] args) {\n        System.out.println(\"مرحبًا\");\n    }\n}\nكل جملة تنتهي بفاصلة منقوطة، والأقواس المعقوفة تحدد بداية كل كتلة ونهايتها."],
                            ['أنواع البيانات في Java', "في Java نعلن نوع كل متغير قبل اسمه: int للأعداد الصحيحة، وdouble للعشرية، وString للنصوص، وboolean لصح/خطأ.\nمثال:\nint age = 14;\nString name = \"ليان\";\nSystem.out.println(name);\nإعلان النوع يساعد المترجم على اكتشاف الأخطاء قبل التشغيل."],
                            ['قارن بين Python و Java', "الفكرة واحدة والكتابة تختلف: Python قصيرة بلا أنواع معلنة، وJava صريحة الأنواع والأقواس والفواصل المنقوطة.\nمثال Python: print(2 + 3) — وفي Java: System.out.println(2 + 3);\nكلاهما يطبع 5؛ اختيار اللغة يعتمد على المشروع لا على الأفضلية المطلقة."],
                        ],
                        'challenges' => [
                            $this->predict('ماذا سيطبع كود Java هذا؟', 'الجمع قبل الطباعة كالمعتاد.', 'System.out.println(2 + 3);', 'java', ['23', '5', 'خطأ في الكود'], 1),
                            $this->fix('في سطر طباعة Java خطأ؛ اختر الصحيح.', 'اسم الدالة println كاملًا.', 'System.out.printn("Hi");', ['System.out.println("Hi");', 'print("Hi");', 'System.out.println("Hi")'], 0),
                            $this->predict('ماذا سيطبع كود المتغير x؟', 'x قيمتها 4، ونطبع x + 1.', "int x = 4;\nSystem.out.println(x + 1);", 'java', ['4', '5', '41'], 1),
                        ],
                    ],
                ],
            ],
        ];
    }

    /** تحدي ترتيب: الخطوات معروضة بترتيب مخلوط، و$order مواضعها الصحيحة. */
    private function ordering(string $prompt, string $hint, array $steps, array $order): array
    {
        return [
            'kind' => 'ordering',
            'prompt' => $prompt,
            'hint' => $hint,
            'config' => ['steps' => collect($steps)->map(
                fn (string $text, int $i) => ['id' => 's'.($i + 1), 'text' => $text],
            )->all()],
            'grading_key' => ['order' => collect($order)->map(fn (int $i) => 's'.($i + 1))->all()],
        ];
    }

    private function maze(string $prompt, string $hint, array $grid, array $start, array $goal, int $maxSteps): array
    {
        return [
            'kind' => 'maze',
            'prompt' => $prompt,
            'hint' => $hint,
            'config' => [
                'grid' => $grid,
                'start' => $start,
                'goal' => $goal,
                'commands' => ['up', 'down', 'left', 'right'],
            ],
            'grading_key' => ['max_steps' => $maxSteps],
        ];
    }

    private function predict(string $prompt, string $hint, string $code, string $language, array $options, int $correct): array
    {
        return [
            'kind' => 'predict',
            'prompt' => $prompt,
            'hint' => $hint,
            'config' => [
                'code' => $code,
                'language' => $language,
                'options' => collect($options)->map(
                    fn (string $text, int $i) => ['id' => 'o'.($i + 1), 'text' => $text],
                )->all(),
            ],
            'grading_key' => ['option_id' => 'o'.($correct + 1)],
        ];
    }

    private function fix(string $prompt, string $hint, string $line, array $replacements, int $correct): array
    {
        return [
            'kind' => 'fix',
            'prompt' => $prompt,
            'hint' => $hint,
            'config' => [
                'lines' => [['id' => 'l1', 'text' => $line]],
                'replacements' => collect($replacements)->map(
                    fn (string $text, int $i) => ['id' => 'r'.($i + 1), 'text' => $text],
                )->all(),
            ],
            'grading_key' => ['line_id' => 'l1', 'replacement_id' => 'r'.($correct + 1)],
        ];
    }

    private function seedMedia(Lesson $lesson, int $levelPosition, int $lessonPosition, string $title): void
    {
        $mediaItems = [
            ['kind' => 'video', 'duration_seconds' => 60, 'alt_text' => "فيديو تعليمي: {$title}"],
            ['kind' => 'caption', 'duration_seconds' => null, 'alt_text' => "نص الفيديو: {$title}"],
            ['kind' => 'image', 'duration_seconds' => null, 'alt_text' => "صورة توضيحية: {$title}"],
        ];

        foreach ($mediaItems as $index => $media) {
            // البحث بـ (lesson_id, kind) وهو القيد الفريد الفعلي:
            // وسيط نقله المدير لموضع آخر لا يُنشأ مكررًا ولا ينهار.
            LessonMedia::firstOrCreate(
                ['lesson_id' => $lesson->id, 'kind' => $media['kind']],
                [
                    ...$media,
                    'position' => $index + 1,
                    'storage_key' => "lessons/{$levelPosition}-{$lessonPosition}/{$media['kind']}",
                ],
            );
        }
    }

    /**
     * @param  array{kind: string, prompt: string, hint: string, config: array, grading_key: array}  $challengeDefinition
     */
    private function seedChallenge(Lesson $lesson, array $challengeDefinition, int $levelPosition, int $lessonPosition): void
    {
        Challenge::firstOrCreate(
            ['lesson_id' => $lesson->id],
            [
                'kind' => $challengeDefinition['kind'],
                'prompt' => $challengeDefinition['prompt'],
                'hint' => $challengeDefinition['hint'],
                'config' => $challengeDefinition['config'],
                'grading_key' => $challengeDefinition['grading_key'],
            ],
        );
    }

    /**
     * @param  list<array{prompt: string, options: list<string>, correct: int}>  $questions
     */
    private function seedQuestions(Assessment $assessment, array $questions): void
    {
        foreach ($questions as $index => $questionData) {
            $question = Question::firstOrCreate(
                ['assessment_id' => $assessment->id, 'position' => $index + 1],
                ['prompt' => $questionData['prompt']],
            );

            // تدوير الخيارات بموضع السؤال حتى لا تكون الصحيحة أول خيار
            // دائمًا (كانت 44/45)؛ والعرض يخلط أيضًا بطريقة مستقرة.
            $options = $questionData['options'];
            $rotate = count($options) > 0 ? $index % count($options) : 0;
            $rotated = array_merge(array_slice($options, $rotate), array_slice($options, 0, $rotate));
            $correctPosition = ($questionData['correct'] - $rotate + count($options)) % max(1, count($options));
            foreach ($rotated as $optionIndex => $label) {
                Option::firstOrCreate(
                    ['question_id' => $question->id, 'position' => $optionIndex + 1],
                    [
                        'label' => $label,
                        'is_correct' => $optionIndex === $correctPosition,
                    ],
                );
            }
        }
    }

    /**
     * @return list<array{prompt: string, options: list<string>, correct: int}>
     */
    private function questionSet(string $ageGroup, int $levelPosition): array
    {
        $sets = [
            '7-9' => [
                1 => [
                    ['ما أول خطوة عند ترتيب خطوات مهمة؟', ['أفكر في الخطوة الأولى الصحيحة', 'أبدأ من الخطوة الأخيرة', 'أرتب الخطوات عشوائيًا'], 0],
                    ['لرسم مربع، ما أول خطوة صحيحة للروبوت؟', ['يتحرك خطوة إلى الأمام ثم يدور في الزاوية', 'يدور في مكانه فقط دون تحرك', 'يتوقف فورًا'], 0],
                    ['ما الترتيب الصحيح لغسل اليدين؟', ['أبلل يديّ ثم أستخدم الصابون ثم أشطف', 'أشطف ثم أستخدم الصابون', 'أستخدم الصابون ثم أبلل'], 0],
                    ['ماذا يحدث إذا بدلت ترتيب خطوتين في برنامج؟', ['قد يتغير الناتج أو يصبح خاطئًا', 'لا يتغير شيء أبدًا', 'يصبح البرنامج أسرع دائمًا'], 0],
                    ['أي مثال يوضح التسلسل؟', ['ارتداء الجوارب قبل الحذاء', 'ارتداء الحذاء قبل الجوارب', 'القفز قبل الوقوف'], 0],
                ],
                2 => [
                    ['ما فائدة التكرار في البرمجة؟', ['نكرر أمرًا دون كتابته مرات كثيرة', 'نحذف جميع الأوامر', 'نجعل البرنامج يتوقف فورًا'], 0],
                    ['إذا كررنا «قفز» 3 مرات، كم قفزة نقفز؟', ['3', '1', '6'], 0],
                    ['أي كلمة تدل على التكرار؟', ['كرر', 'توقف تمامًا', 'انسَ'], 0],
                    ['نريد تلوين 4 مربعات بنفس اللون، ما الأفضل؟', ['أمر واحد مكرر 4 مرات', 'كتابة الأمر نفسه أربع مرات منفصلة', 'عدم تلوينها'], 0],
                    ['ما الذي نعده عند التكرار؟', ['عدد مرات تنفيذ الأمر', 'لون الأمر', 'اسم البرنامج'], 0],
                ],
                3 => [
                    ['ماذا يعني الشرط في البرنامج؟', ['يفحص شيئًا ثم يقرر ماذا يفعل', 'ينفذ كل شيء دون تفكير', 'يوقف البرنامج دائمًا'], 0],
                    ['إذا كان الجو ممطرًا، ماذا نفعل؟', ['نأخذ مظلة', 'نترك المظلة في البيت', 'ننام في الشارع'], 0],
                    ['ما معنى تتبع الناتج؟', ['ألاحظ ما يحدث خطوة بخطوة', 'أتجاهل ما يحدث', 'أحذف البرنامج'], 0],
                    ['عندما لا يتحقق الشرط، ماذا يفعل البرنامج؟', ['ينفذ المسار البديل أو يتخطى الأمر', 'يتوقف عن العمل للأبد', 'ينفذ الشرط نفسه مرتين'], 0],
                    ['أي جملة فيها شرط؟', ['إذا انتهيت من واجبي ألعب', 'ألعب الآن', 'أنا أحب اللعب'], 0],
                ],
            ],
            '10-12' => [
                1 => [
                    ['ما الأمر المستخدم لعرض رسالة في Python؟', ['print()', 'show()', 'write()'], 0],
                    ['ما نتيجة print(2 + 3)؟', ['23', '5', '6'], 1],
                    ['أي اسم مناسب لمتغير يحفظ العمر؟', ['age', '2age', 'age!'], 0],
                    ['كيف نضع النص داخل print؟', ["print('مرحبًا')", 'print مرحبًا', 'say(مرحبًا)'], 0],
                    ['ما قيمة المتغير بعد x = 4؟', ['4', 'x', '0'], 0],
                ],
                2 => [
                    ['ما الكلمة التي تبدأ الشرط في Python؟', ['if', 'when', 'check'], 0],
                    ['متى ينفذ فرع else؟', ['عندما لا يتحقق الشرط', 'قبل فحص الشرط', 'دائمًا مرتين'], 0],
                    ['أي عامل يعني أكبر من؟', ['>', '=', '=='], 0],
                    ['ماذا يفعل الشرط if x == 3؟', ['يفحص هل x تساوي 3', 'يغير x إلى 3', 'يطبع x'], 0],
                    ['ما فائدة else؟', ['تحديد مسار بديل', 'إنشاء متغير', 'إيقاف البرنامج دائمًا'], 0],
                ],
                3 => [
                    ['أي حلقة تناسب تكرارًا بعدد معروف؟', ['for', 'if', 'else'], 0],
                    ['متى تستمر حلقة while؟', ['ما دام الشرط صحيحًا', 'مرة واحدة فقط دائمًا', 'عندما يكون الشرط خاطئًا'], 0],
                    ['أي كلمة تبدأ حلقة for؟', ['for', 'repeat', 'loop'], 0],
                    ['ما الذي يجب الانتباه له في while؟', ['تحديث الشرط لتجنب تكرار لا ينتهي', 'حذف جميع المتغيرات', 'استخدام print فقط'], 0],
                    ['ما وظيفة الحلقة؟', ['تكرار التعليمات', 'تعريف مسار ملف', 'مقارنة نصين فقط'], 0],
                ],
            ],
            '13-15' => [
                1 => [
                    ['كيف ننشئ قائمة في Python؟', ['[]', '{}', '()'], 0],
                    ['ما ناتج len([1, 2, 3])؟', ['3', '6', '1'], 0],
                    ['كيف نصل إلى أول عنصر في قائمة اسمها items؟', ['items[0]', 'items[1]', 'items[first]'], 0],
                    ['ما الكلمة التي تعرّف دالة في Python؟', ['def', 'func', 'define'], 0],
                    ['ما فائدة الدالة؟', ['تنظيم الكود وإعادة استخدامه', 'حذف المتغيرات', 'إيقاف البرنامج'], 0],
                ],
                2 => [
                    ['ما الخوارزمية؟', ['خطوات منظمة لحل مشكلة', 'لغة برمجة جديدة', 'نوع من الحواسيب'], 0],
                    ['ما أول خطوة عند حل مشكلة برمجية؟', ['فهم المشكلة وتحديد المطلوب', 'كتابة الكود فورًا', 'حذف كل شيء'], 0],
                    ['لماذا نختبر الخوارزمية قبل اعتمادها؟', ['لنتأكد أنها تعطي الناتج الصحيح', 'لنجعلها أطول', 'لنحذف خطواتها'], 0],
                    ['أي ترتيب صحيح لخطوات حل المشكلة؟', ['أفهم ثم أخطط ثم أنفذ ثم أختبر', 'أنفذ ثم أفهم ثم أخطط', 'أختبر ثم أنفذ ثم أفهم'], 0],
                    ['ما فائدة تقسيم مشكلة كبيرة إلى أجزاء صغيرة؟', ['يصبح حلها أسهل وأوضح', 'تصبح أصعب دائمًا', 'لا فائدة منها'], 0],
                ],
                3 => [
                    ['ما الكلمة المفتاحية التي تعرّف صنفًا (class) في Java؟', ['class', 'def', 'func'], 0],
                    ['أي نوع يخزن أعدادًا صحيحة في Java؟', ['int', 'String', 'boolean'], 0],
                    ['كيف نطبع رسالة في Java؟', ['System.out.println(...)', 'print(...)', 'echo ...'], 0],
                    ['ما الفرق بين Python و Java في كتابة الكود؟', ['Java تعلن أنواع المتغيرات وتنهي الجمل بفاصلة منقوطة', 'لا يوجد أي فرق', 'Python أصعب دائمًا'], 0],
                    ['ما الذي يجب أن يحتويه كل برنامج Java بسيط؟', ['دالة main داخل صنف', 'صورة فقط', 'ملف صوتي'], 0],
                ],
            ],
        ];

        return array_map(
            fn (array $item): array => ['prompt' => $item[0], 'options' => $item[1], 'correct' => $item[2]],
            $sets[$ageGroup][$levelPosition],
        );
    }
}
