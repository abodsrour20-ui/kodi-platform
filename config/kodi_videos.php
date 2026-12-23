<?php

/**
 * خريطة فيديوهات يوتيوب التعليمية لكل درس في منصة كودي.
 *
 * المفتاح: `slug المسار:رقم المستوى:رقم الدرس`
 * (مثال: `masar-7-9:1:1` = مسار 7–9، المستوى الأول، الدرس الأول).
 *
 * كل فيديو تم التحقق منه في 2026-11-26 (الوجود والعنوان والقناة
 * والمحتوى) — السجل الكامل في YOUTUBE_VIDEOS.md.
 * الفيديوهات روابط فقط (`target="_blank"`) ولا تُضمَّن داخل الصفحة أبدًا.
 *
 * ملاحظة: حقول `lesson_media` في قاعدة البيانات تحمل مفاتيح تخزين
 * وهمية فقط (placeholders) بلا ملفات فعلية، لذلك روابط يوتيوب هذه
 * هي مصدر فيديو الدرس حاليًا. وشرط الفيديو 90% (FR-08) ينطبق فقط
 * عند وجود فيديو قابل للتتبع (ملف مرفوع)؛ الدرس بلا فيديو قابل
 * للتشغيل يُكمل بالقراءة + محاولة التحدي فقط.
 *
 * الحقول: id (معرّف يوتيوب 11 حرفًا)، lesson (عنوان الدرس في المنصة)،
 * video_title (عنوان الفيديو على يوتيوب)، channel، language (ar/en)،
 * general (true = فيديو أوسع من الدرس، أقرب فيديو للمستوى).
 */
return [
    // ── مسار «مغامرات البرمجة للصغار» — Scratch، أعمار 7–9 ──
    'masar-7-9:1:1' => ['id' => '-iTKXb6OmCA', 'lesson' => 'رتّب الخطوات', 'video_title' => '2- يعني إيه Sequence؟ أول خطوة في Scratch للأطفال', 'channel' => 'Shahd Spark', 'language' => 'ar', 'general' => false],
    'masar-7-9:1:2' => ['id' => 'zW3YZdPmCnM', 'lesson' => 'ماذا يحدث أولًا؟', 'video_title' => 'Sequencing | Coding & Computer Science Song', 'channel' => 'Scratch Garden', 'language' => 'en', 'general' => false],
    'masar-7-9:1:3' => ['id' => 'WxtZbdugUAs', 'lesson' => 'أكمل التسلسل', 'video_title' => 'تعلم أساسيات البرمجة للأطفال | شرح سكراتش [ Scratch For Kids ]', 'channel' => 'هفيدك تك (Hafedk Tech)', 'language' => 'ar', 'general' => true],
    'masar-7-9:2:1' => ['id' => 'DEEDtHSd3E0', 'lesson' => 'كرر الأمر', 'video_title' => 'ابدأ البرمجة باستخدام سكراتش- التكرارات في سكراتش(2) - المهارات الرقمية - رابع ابتدائي', 'channel' => 'عين', 'language' => 'ar', 'general' => false],
    'masar-7-9:2:2' => ['id' => 'UVeydolX17k', 'lesson' => 'العدّ مع التكرار', 'video_title' => 'الوحدة الثالثة: البرمجة باستخدام سكراتش: التكرار في سكراتش (1) - المهارات الرقمية - سادس ابتدائي', 'channel' => 'عين', 'language' => 'ar', 'general' => false],
    'masar-7-9:2:3' => ['id' => '_rGaI8FJ8iQ', 'lesson' => 'اختصر الخطوات بالتكرار', 'video_title' => 'تعلم مبادئ البرمجة للاطفال: الدرس السابع - رسم الاشكال الهندسية', 'channel' => 'يحيى يوسف بدير', 'language' => 'ar', 'general' => false],
    'masar-7-9:3:1' => ['id' => '0EH8MlWS618', 'lesson' => 'إذا حدث هذا…', 'video_title' => 'المعاملات الشرطية 3 - المهارات الرقمية - خامس ابتدائي', 'channel' => 'عين', 'language' => 'ar', 'general' => false],
    'masar-7-9:3:2' => ['id' => 'Amr7joCjqv0', 'lesson' => 'اختر المسار الصحيح', 'video_title' => 'تعلم مبادئ البرمجة للاطفال: الدرس التاسع - مشروع المسابقة العلمية (اوامر الشرط)', 'channel' => 'يحيى يوسف بدير', 'language' => 'ar', 'general' => false],
    'masar-7-9:3:3' => ['id' => 'EWOYoQJrni4', 'lesson' => 'تتبع الناتج خطوة بخطوة', 'video_title' => 'How to Debug your Code in 4 Simple Steps! | Coding for Kids | STEM MC', 'channel' => 'STEM MC', 'language' => 'en', 'general' => true],

    // ── مسار «مسار البرمجة للمبدعين» — Python، أعمار 10–12 ──
    'masar-10-12:1:1' => ['id' => 'X7Zr-InRQd4', 'lesson' => 'عرض أول رسالة', 'video_title' => 'لغة Python! | شرح print() للمبتدئين وطباعة النصوص والأرقام', 'channel' => 'سلسلة «تعلم Python للمبتدئين»', 'language' => 'ar', 'general' => false],
    'masar-10-12:1:2' => ['id' => 'I3hHnOncK6s', 'lesson' => 'الأرقام والعمليات', 'video_title' => 'تعلم Python للمبتدئين أول مشروع عملي في Python | اصنع آلة حاسبة بنفسك', 'channel' => 'سلسلة «تعلم Python للمبتدئين»', 'language' => 'ar', 'general' => false],
    'masar-10-12:1:3' => ['id' => 'PORVBtga_ck', 'lesson' => 'التعرف على المتغيرات', 'video_title' => 'Lesson 3 Python Interface and First Program | واجهة بايثون وأول برنامج', 'channel' => '—', 'language' => 'ar', 'general' => false],
    'masar-10-12:2:1' => ['id' => '7YH7BDYd00U', 'lesson' => 'اتخاذ القرار', 'video_title' => 'الشروط if و else في Python مع مثال عملي | الدرس 05/31', 'channel' => 'EduCoursesPro — فواز المخلافي', 'language' => 'ar', 'general' => false],
    'masar-10-12:2:2' => ['id' => '7NcVPVXCFoQ', 'lesson' => 'مسار if و else', 'video_title' => 'تعلم بايثون من الصفر | الدرس 4: الجمل الشرطية Learn Python In Arabic If-Elif-Else', 'channel' => 'سلسلة Learn Python In Arabic', 'language' => 'ar', 'general' => false],
    'masar-10-12:2:3' => ['id' => 'WCN4GDOZitU', 'lesson' => 'مقارنة القيم', 'video_title' => '{Python Comparisons} - [#16 المقارنات في بايثون - تعلم بايثون بالعربي', 'channel' => 'Codezilla', 'language' => 'ar', 'general' => false],
    'masar-10-12:3:1' => ['id' => '4URh72nG9vU', 'lesson' => 'التكرار باستخدام for', 'video_title' => 'Python from Scratch: For Loops (For Loop 2) | Lesson 8', 'channel' => 'سلسلة «بايثون من الصفر»', 'language' => 'ar', 'general' => false],
    'masar-10-12:3:2' => ['id' => 'B_gkSw42e64', 'lesson' => 'التكرار باستخدام while', 'video_title' => 'كيف تكرر الكود في Python باستخدام while loop | Learn Python In Arabic', 'channel' => 'سلسلة Learn Python In Arabic', 'language' => 'ar', 'general' => false],
    'masar-10-12:3:3' => ['id' => '0wZkmfD4U8I', 'lesson' => 'اختيار نوع التكرار', 'video_title' => 'متى تستخدم كل حلقة في بايثون While vs For Python أمثلة بسيطة للمبتدئين', 'channel' => '—', 'language' => 'ar', 'general' => false],

    // ── مسار «مسار البرمجة المتقدم» — Python/Java، أعمار 13–15 ──
    'masar-13-15:1:1' => ['id' => 'rivSac8PhXE', 'lesson' => 'القوائم: تخزين مجموعات', 'video_title' => 'تعلم بايثون : شرح القوائم في لغة بايثون List مع شرح الفهرسة index', 'channel' => 'راكوان للبرمجة (Rakwan)', 'language' => 'ar', 'general' => false],
    'masar-13-15:1:2' => ['id' => 'J2Yec0v2uZg', 'lesson' => 'الوصول إلى عناصر القائمة', 'video_title' => '[تعلم باستخدام VSCode] مقدمة إلى Python #23 القوائم في بايثون', 'channel' => 'CodeSparkLab', 'language' => 'ar', 'general' => false],
    'masar-13-15:1:3' => ['id' => '5trpOOMxNtw', 'lesson' => 'الدوال: نظّم كودك', 'video_title' => '[تعلم باستخدام VSCode] مقدمة إلى Python #9 الدوال في بايثون', 'channel' => 'CodeSparkLab', 'language' => 'ar', 'general' => false],
    'masar-13-15:2:1' => ['id' => 'fjaG5J87f-c', 'lesson' => 'خطوات حل المشكلة', 'video_title' => 'كيفية تصميم برنامج 1 - المهارات الرقمية - خامس ابتدائي', 'channel' => 'عين', 'language' => 'ar', 'general' => true],
    'masar-13-15:2:2' => ['id' => 'oliZkR08g7s', 'lesson' => 'صمم خوارزمية صغيرة', 'video_title' => 'What Is an Algorithm? A Recipe With No Guessing', 'channel' => 'Digital Madhav', 'language' => 'en', 'general' => false],
    'masar-13-15:2:3' => ['id' => 'ATuDGPTw9OM', 'lesson' => 'اختبر خوارزميتك', 'video_title' => 'How to Debug Python Code: A Practical Method for Beginners | Python for Beginners Lesson 29', 'channel' => 'Tekotive', 'language' => 'en', 'general' => true],
    'masar-13-15:3:1' => ['id' => 'WBhzI3Hh4YE', 'lesson' => 'أول برنامج Java', 'video_title' => 'برمجة اول برنامج في لغة البرمجة جافا ! | Java | #02', 'channel' => 'انا المبرمج', 'language' => 'ar', 'general' => false],
    'masar-13-15:3:2' => ['id' => 'CoyFCxvGYiw', 'lesson' => 'أنواع البيانات في Java', 'video_title' => 'انواع البيانات و المتغيرات في لغة البرمجة جافا | Java | Data Types and Variable |#03', 'channel' => 'انا المبرمج', 'language' => 'ar', 'general' => false],
    'masar-13-15:3:3' => ['id' => 'JWfDQ4YgKRY', 'lesson' => 'قارن بين Python و Java', 'video_title' => 'Python vs Java: Which Is Easier? (4 Rounds, 1 Clear Rule)', 'channel' => 'StarCode Kh', 'language' => 'en', 'general' => false],
];
