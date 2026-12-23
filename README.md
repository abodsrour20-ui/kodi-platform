# منصة كودي (KODI) — تعليم البرمجة للأطفال

منصة ويب عربية تفاعلية (RTL) لتعليم البرمجة للأطفال من سن 7 إلى 15 سنة،
مقسمة إلى ثلاث فئات عمرية (7–9، 10–12، 13–15)، كل فئة لها مسار بثلاثة
مستويات. ولي الأمر يسجّل ويُنشئ حسابات أطفاله، والطفل يمرّ باختبار تحديد
مستوى ثم يتعلّم عبر دروس (فيديو + قراءة + تحديات برمجية) مع نقاط XP ونجوم
وأوسمة، والمدير يدير المناهج وينشر نسخها ويتابع التقارير.

هذا مشروع تخرج لدبلومة برمجة وتطوير الويب. وثيقة المتطلبات المعتمدة (SRS)
في `srs/`، وشرح تكليف الـ Logging في `LOGGING.md`.

## التقنيات

- PHP 8.2+ — Laravel 12
- MySQL (MariaDB متوافقة)
- Blade + Tailwind CSS + JavaScript (Vite)
- PHPUnit للاختبارات

## المتطلبات

- PHP >= 8.2 مع الامتدادات: `pdo_mysql` و`mbstring` و`openssl` و`ctype` و`tokenizer` و`xml` و`fileinfo` و`gd` (XAMPP يشملها عادة)
  و`zip` و`simplexml` و`fileinfo` و`gd` و`exif` و`dom` و`curl`
  (الاستيراد XLSX يحتاج `zip`/`simplexml`، ورفع الصور يحتاج `gd`/`fileinfo`)
- Composer 2
- Node.js ^20.19 || >=22.12 وnpm — **لإعادة بناء أصول الواجهة فقط**؛
  التشغيل والعرض لا يحتاجانه لأن الأصول مبنية داخل الحزمة
- خادم MySQL (أو MariaDB) يعمل محليًا

## التشغيل من نسخة نظيفة

فك ضغط ملف المشروع في مجلد جديد ثم ادخله من الطرفية.

على Linux/macOS:

```bash
composer install
cp .env.example .env
php artisan key:generate
```

على Windows (cmd أو PowerShell داخل مجلد المشروع):

```bat
composer install
copy .env.example .env
php artisan key:generate
```

في PowerShell يمكن أيضًا: `Copy-Item .env.example .env`.

قبل البدء: شغّل MySQL من لوحة تحكم XAMPP (زر Start بجانب MySQL)
وتأكد أن `php` و`composer` متاحان في الطرفية، وأن لديك اتصال
إنترنت لتنزيل الحزم (`composer install` يحتاج الإنترنت لأن الحزمة
لا تحتوي مجلد `vendor`).

أنشئ قاعدة بيانات باسم `kodi` أولًا (من phpMyAdmin في XAMPP:
Databases ← Create database، بترميز `utf8mb4_unicode_ci`)، ثم عدّل
`.env` بقاعدة البيانات المحلية:

```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kodi
DB_USERNAME=root
DB_PASSWORD=
```

ثم:

```bash
php artisan migrate --seed
php artisan serve
```

أصول الواجهة مبنية جاهزة في `public/build` داخل الحزمة، فلا حاجة
لـ Node/npm للتشغيل أو العرض. لا تشغّل `npm install && npm run build`
إلا إن عدّلت ملفات `resources/css` أو `resources/js`.

افتح `http://127.0.0.1:8000`. قيمة `APP_URL=http://localhost`
الافتراضية في `.env.example` تعمل محليًا مع هذا العنوان؛ لا تغيّرها
إلا عند النشر على نطاق حقيقي.

> **تحذير XAMPP/Apache:** الطريقة المدعومة للعرض المحلي هي
> `php artisan serve` أعلاه. إن استخدمت Apache فاجعل جذر المستندات
> (DocumentRoot) مجلد `public/` داخل المشروع حصرًا، ولا تضع المشروع
> بجذره تحت `htdocs` وتفتحه من المتصفح؛ فتح جذر المشروع يعرّض
> `.env` و`storage/app/private` للويب.

> **ملاحظة:** لا تُرسل ملف `.env` الحقيقي أبدًا مع المشروع، ولا تضع كلمات
> مرور أو مفاتيح حقيقية في `.env.example` أو في هذا الملف.

## ملاحظات تشغيل مهمة

- **الإشعارات الفورية (Reverb):** الحزمة `laravel/reverb` مثبتة، لكن البث
  اختياري. للتفعيل املأ `REVERB_APP_ID` و`REVERB_APP_KEY` و`REVERB_APP_SECRET`
  في `.env`، واضبط `BROADCAST_CONNECTION=reverb`، ثم شغّل
  `php artisan reverb:start` بعملية مستقلة. واجهة المتصفح تحمّل مكتبتي pusher-js وLaravel Echo من CDN ‏(jsDelivr) ببصمات SRI، فالبث الفوري يحتاج إنترنت في متصفح المستخدم؛ بلا إنترنت تبقى إشعارات قاعدة البيانات والجرس عند تحديث الصفحة. إن نقص أي مفتاح يرجع التطبيق
  تلقائيًا إلى بث صامت (null) مع تحذير، ولا تنكسر العمليات أو الإشعارات المحفوظة.
- **البريد:** `MAIL_MAILER=log` للتطوير المحلي فقط؛ يكتب نص الرسالة كاملًا
  في السجلات بما فيه رابط إعادة تعيين كلمة المرور (قناة مخصصة بمستوى
  `debug` محليًا حتى مع `LOG_LEVEL=info`). في الإنتاج اضبط SMTP
  حقيقيًا، واضبط `APP_DEBUG=false` و`LOG_LEVEL=warning` أو `error` (أحداث التدقيق الحساسة تبقى INFO عبر قناة `audit` في الملف اليومي نفسه)،
  و`SESSION_ENCRYPT=true`. كوكي الجلسة الآمن يُفعَّل تلقائيًا عند
  `APP_URL` بـHTTPS ما لم يُضبط `SESSION_SECURE_COOKIE` صراحة.
- **الإنتاج:** اضبط `APP_ENV=production` (و`APP_DEBUG=false`) في بيئة
  النشر. ولا تشغّل `php artisan migrate --seed` في الإنتاج: البذرة
  تنشئ الحسابات التجريبية (`admin@kids.test` و`parent@kids.test`
  والطفل `hero10`). في الإنتاج شغّل `php artisan migrate` فقط، وإن
  احتجت منهجًا وأوسمة دون حسابات تجريبية شغّل
  `php artisan db:seed --class=CurriculumSeeder` و
  `php artisan db:seed --class=BadgeSeeder` وحدهما.
- **صور الأطفال:** الصورة المرفوعة تُحفظ على القرص الخاص
  (`storage/app/private`) وتُعاد ترميزها فتسقط بيانات EXIF/GPS،
  وتُعرض عبر مسار محمي بالصلاحيات فقط — لا تعتمد على
  `php artisan storage:link` ولا يكشفها. الصور الجاهزة المسموحة هي
  `avatar-1.png` و`avatar-2.png` و`avatar-3.png` فقط.
- **APP_URL والمضيف:** محليًا يعمل `http://127.0.0.1:8000` عبر
  `php artisan serve`، وXAMPP بجذر مستندات `public/` فقط كما في
  تحذير التشغيل أعلاه. في الإنتاج اضبط `APP_URL` على النطاق الحقيقي
  (مثل `https://kodi.example.edu`) حتى تُبنى روابط استعادة كلمة
  المرور منه ولا تُسمَّم بترويسة Host غريبة؛ وفي الإنتاج تُرفض
  مضيفات التطوير المحلي (`*.test`/`*.local`/عناوين الشبكة الخاصة)
  رفضًا كاملًا حتى لو ضُبط `APP_URL` عليها بالخطأ.
- **النشر خلف وسيط عكسي (nginx/Cloudflare):** التطبيق لا يثق
  بترويسات `X-Forwarded-*` افتراضيًا (حماية من تزوير IP). إن نُشر
  خلف وسيط، اضبط `trustProxies` في `bootstrap/app.php` بعناوين
  الوسيط المحددة فقط (لا `*`)، وإلا صارت حدود المعدل وقفل الدخول
  جماعية على IP الوسيط. وفي الإنتاج قيّد `REVERB_ALLOWED_ORIGINS`
  بنطاق الموقع بدل `*`، واجعل `storage/` و`bootstrap/cache` قابلين
  للكتابة من مستخدم خادم الويب فقط، وحدود PHP
  (`upload_max_filesize`/`post_max_size`) لا تقل عن 2MB، وبعد تثبيت
  `.env` النهائي شغّل `php artisan config:cache` (وأعد تشغيله عند
  أي تغيير لاحق في `.env`).
- **ملفات ثابتة وخط Cairo:** الملفات في `public/` يخدمها خادم الويب
  مباشرة فلا تمر بترويسات أمان التطبيق؛ اضبط ترويساتها (مثل
  `X-Content-Type-Options: nosniff`) على مستوى الخادم في الإنتاج.
  خط Cairo يُحمَّل من Google Fonts (يصل عنوان IP والمتصفح إلى
  Google) مع بديل Tahoma عند غياب الإنترنت.
- **استيراد أولياء الأمور:** CSV أو XLSX فقط، بالعناوين الدقيقة
  `name, email, password`، حتى 1000 صف و2MB. تُقصّ مسافات كلمة المرور
  الطرفية، والملفات الخاطئة تُرفض برسالة عربية بدل نجاح صامت.
  الاستيراد متزامن داخل الطلب (لا يحتاج عامل Queue في العرض):
  تجزئة bcrypt لكل كلمة مرور هي الكلفة الغالبة، فملف 1000 صف قد
  يستغرق دقائق؛ عمليًا قسّم الملفات الكبيرة إلى دفعات بنحو 200 صف
  حتى يبقى كل طلب قصيرًا، وحدّ الاستيراد طلبان في الدقيقة للمدير.

## انحرافات معتمدة عن SRS

أربع نقاط مقصودة بقرار صاحب المشروع، وليست سهوًا عن وثيقة المتطلبات:

- **إلغاء تأكيد البريد:** تسجيل ولي الأمر فوري دون رسالة تأكيد بريد
  إلكتروني؛ يدخل ولي الأمر لوحته مباشرة بعد التسجيل. صفحات التحقق
  من البريد حُذفت نهائيًا من الكود، فلا مسار لها ولا صفحة.
- **صورة الطفل اختيارية:** رفع صورة شخصية للطفل اختياري (توجد صور
  جاهزة بديلة). الصورة المرفوعة تُحفظ على القرص الخاص
  (`storage/app/private`) وتُعاد ترميزها فتسقط بيانات EXIF/GPS،
  وتُعرض عبر مسار محمي بالصلاحيات فقط.
- **فيديو الدرس المزروع رابط يوتيوب (FR-08/FR-11):** وسائط الدروس
  الـ27 المزروعة مفاتيح وهمية بلا ملفات، وفيديو كل درس رابط يوتيوب
  خارجي مختار له (`config/kodi_videos.php`) لا يُضمَّن ولا يُتتبَّع،
  فيكتمل الدرس المزروع بالقراءة + التحدي دون شرط مشاهدة 90%.
  محرك التتبع نفسه منفذ ومختبَر: إن ضُبط لدرس فيديو مباشر قابل
  للتشغيل (رابط/ملف mp4/webm/ogv مع مدة) من لوحة المدير، يعرض
  مشغّلًا حقيقيًا ويشترط 90% فترات فريدة لإكمال الدرس.

- **نجوم التحدي (FR-16):** نص SRS «1 للخطأ فقط» غامض؛ التفسير
  المعتمد: صحيح من أول مرة 3 نجوم، من الثانية نجمتان، من الثالثة
  فأكثر نجمة واحدة، والخاطئ صفر دائمًا — فلا تُمنح نجمة على إجابة
  خاطئة. بانتظار تأكيد المشرف لهذا التفسير.

ملاحظة عتبات الرتب (BR-10): العتبات كما في SRS (حتى 500+ لخبير)،
بينما أقصى نقاط المنهج المزروع الحالي 180 (9 دروس × 10 + 3
اختبارات نهاية مستوى × 30)؛ الرتبتان الأعلى لا تُبلغان بالمنهج
المزروع وحده وتحتاجان دروسًا إضافية أو رفع نقاط الدروس من لوحة
المدير. بانتظار تأكيد المشرف إن كانت العتبات مقصودة.

## الحسابات التجريبية

يُنشئ `AccountSeeder` حسابات تجريبية: مدير `admin@kids.test`،
وولي أمر `parent@kids.test`، وطفل باسم مستخدم `hero10`.
كلمات المرور **عشوائية وتُطبع مرة واحدة فقط عند إنشاء الحسابات**، ولا
توجد كلمة مرور افتراضية ثابتة في الكود. احفظها من مخرجات أول
`php artisan migrate --seed`؛ إعادة تشغيل البذرة بعد وجود الحسابات
لا تطبعها مجددًا ولا تغيّرها:

```bash
php artisan db:seed --class=AccountSeeder
```

كلمة الطفل مؤقتة ويُجبر على تغييرها عند أول دخول.

## التطبيقات العملية الستة

| # | التطبيق | أين في الكود |
|---|---|---|
| 1 | Soft Delete + Archive (حذف ناعم وأرشفة الدروس) | `app/Models/Lesson.php`، `Admin/LessonController` (archive/restore/force-delete) |
| 2 | Secure File Upload (رفع صورة الطفل الآمن) | `Parent/ChildController` (تحقق + إعادة ترميز + قرص خاص)، `ChildAvatarController` |
| 3 | Logging (تسجيل INFO/WARNING/ERROR وطلبات HTTP) | `RequestLoggerMiddleware` + متحكما الدخول والتسجيل — شرح كامل في `LOGGING.md` |
| 4 | Notifications (إشعارات قاعدة البيانات) | `app/Notifications/`، `NotificationController` |
| 5 | Real-Time Notifications (بث فوري Reverb اختياري) | `routes/channels.php`، `partials/notification-bell.blade.php` |
| 6 | Data Import & Export (استيراد CSV/XLSX وتصدير CSV) | `Admin/UserDataController` |

## تشغيل الاختبارات

الاختبارات تعمل على قاعدة MySQL مستقلة باسم `kodi_testing` (يفرضها
`phpunit.xml` و`tests/TestCase.php`)، **وليس** على قاعدة التطوير، وترفض
العمل على SQLite. جهّز قاعدة الاختبار ومستخدمًا بصلاحيات محصورة عليها فقط:

```sql
CREATE DATABASE kodi_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'kodi_test'@'127.0.0.1' IDENTIFIED BY '<كلمة-مرور-قوية>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER,
      REFERENCES, CREATE TEMPORARY TABLES, LOCK TABLES
    ON kodi_testing.* TO 'kodi_test'@'127.0.0.1';
FLUSH PRIVILEGES;
```

ثم في `.env` (أو متغيرات بيئة):

```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_TEST_DATABASE=kodi_testing
DB_USERNAME=kodi_test
DB_PASSWORD=<كلمة-مرور-قوية>
```

> **تحذير:** إن غيّرت `DB_USERNAME`/`DB_PASSWORD` في `.env` لأجل
> الاختبارات، أعدهما إلى قيم قاعدة التطوير بعد الانتهاء، وإلا عمل
> التطبيق المحلي بمستخدم الاختبار. والأسهل تمريرهما متغيرات مؤقتة
> لأمر الاختبار فقط دون لمس `.env`، مثل:
> في bash: `DB_USERNAME=kodi_test DB_PASSWORD=... php artisan test`،
> وفي PowerShell:
> `$env:DB_USERNAME='kodi_test'; $env:DB_PASSWORD='<كلمة-المرور>'; php artisan test`،
> وفي cmd:
> `set DB_USERNAME=kodi_test && set DB_PASSWORD=<كلمة-المرور> && php artisan test`.

تحقق من البوابة قبل التشغيل، ثم شغّل المجموعة:

```bash
php verify_mysql_test_gate.php
php artisan test
```

## بنية المشروع (مختصرة)

- `app/Http/Controllers/` — المتحكمات، ومنها `Admin/` للوحة المدير
- `app/Models/` — النماذج (18 نموذجًا لمخطط SRS)
- `app/Services/` — منطق التلعيب (`GamificationService`) وتصحيح التحديات
- `app/Policies/` — صلاحيات خادم لكل طلب، بما فيها الوسائط
- `database/migrations/` — مخطط قاعدة البيانات
- `database/seeders/` — `AccountSeeder` للحسابات، و`CurriculumSeeder` لمناهج المسارات الثلاثة (7–9 و10–12 و13–15)
- `resources/views/` — قوالب Blade (عربية RTL)
- `routes/web.php` — مسارات الويب، و`routes/channels.php` لقنوات البث، و`routes/console.php` للأوامر
- `tests/Feature/` و`tests/Unit/` — اختبارات PHPUnit
