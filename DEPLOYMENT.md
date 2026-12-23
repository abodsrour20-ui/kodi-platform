# نشر كودي على Render — خطوات التطبيق العملي 9

الهدف: رابط حي `https://<اسم-الخدمة>.onrender.com` يعمل من أي
جهاز، بقاعدة PostgreSQL سحابية، وكل `git push` ينشر تلقائيًا.

## ما جهّزه المشروع مسبقًا

| الملف | دوره |
|---|---|
| `Dockerfile` | صورة الإنتاج: بناء أصول Vite، حزم PHP بدون dev، Apache على `public/`، امتدادات `pdo_pgsql` و`gd` و`zip` وغيرها |
| `docker/entrypoint.sh` | عند كل إقلاع: منفذ Render، `storage:link`، `migrate --force`، زرع اختياري، كاش الإنتاج |
| `render.yaml` | Blueprint: خدمة الويب + قاعدة PostgreSQL + متغيرات البيئة مربوطة بالقاعدة |
| `build.sh` | نفس خطوات البناء لمن ينشر بدون Docker (بونص الأتمتة) |
| `.gitignore` / `.dockerignore` | يمنعان رفع `.env` و`vendor` و`node_modules` |

## الخطوات بالترتيب

### 1) تجهيز الكود ورفعه إلى GitHub نظيفًا

من مجلد المشروع:

```bash
git init
git add .
git status
```

قبل أي commit تأكد من `git status` أن `.env` ومجلد `vendor`
و`node_modules` **غير ظاهرة** (الـ `.gitignore` يستثنيها أصلًا).
ثم:

```bash
git commit -m "Kodi: deployment ready (Render)"
git branch -M main
git remote add origin https://github.com/<اسمك>/kodi.git
git push -u origin main
```

> لو رُفع `.env` يومًا بالخطأ: حذفه من commit لاحق لا يكفي،
> لأنه يبقى في تاريخ Git. غيّر كل الأسرار فورًا (APP_KEY وكلمات
> مرور القاعدة والبريد) واعتبر القديمة مكشوفة.

### 2) توليد APP_KEY للإنتاج (مرة واحدة)

```bash
php artisan key:generate --show
```

انسخ الناتج واحتفظ به لنفسك؛ ستضعه في لوحة Render فقط،
لا في الكود ولا في Git. تغييره لاحقًا يُبطل الجلسات والبيانات
المشفرة، فلا تغيّره بعد الإطلاق إلا لسبب أمني.

### 3) إنشاء الخدمة والقاعدة على Render

الطريقة الأقصر (Blueprint): من لوحة Render اختر
**New ← Blueprint** واربط مستودع GitHub؛ سيقرأ `render.yaml`
وينشئ خدمة الويب وقاعدة `kodi-db` ويربط متغيرات القاعدة
(HOST/PORT/DATABASE/USERNAME/PASSWORD) تلقائيًا من القاعدة نفسها.
سيطلب منك قيمة `APP_KEY` فقط — الصق ما ولّدته في الخطوة 2.

الطريقة اليدوية إن أردت: **New ← PostgreSQL** أنشئ قاعدة مجانية،
ثم **New ← Web Service** اربط المستودع واختر Runtime: Docker،
ثم في **Environment** أضف المتغيرات كما في جدول `render.yaml`
وخذ بيانات القاعدة من صفحة القاعدة (Internal Database URL
مفككة إلى Host/Port/Database/Username/Password).

تأكد خصوصًا من:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<اسم-الخدمة>.onrender.com
DB_CONNECTION=pgsql
SESSION_SECURE_COOKIE=true
LOG_CHANNEL=stderr
LOG_LEVEL=warning
```

### 4) أول نشر والتحقق

Render يبني الصورة وينشر تلقائيًا. تابع **Logs**: يجب أن ترى
الترحيلات تعمل ثم إقلاع Apache. عند أول إقلاع يعمل الـ Seeder
(لأن `SEED_ON_DEPLOY=true`) فيزرع المسارات والدروس والحسابات
التجريبية، وكلمات مرورها تظهر في السجل مرة واحدة — انسخها
وغيّرها بعد الدخول، ثم اجعل `SEED_ON_DEPLOY=false`.

تحقق بنفسك من الرابط الحي:

- الصفحة الرئيسية تفتح بـ HTTPS وقفل المتصفح ظاهر.
- `/up` يرجع حالة سليمة (فحص صحة Render نفسه).
- تسجيل ولي أمر جديد ثم دخول وخروج يعملان.
- حسابات المدير/ولي الأمر/الطفل التجريبية تدخل لوحاتها.
- رفع صورة طفل يعمل، وصفحة درس تفتح بلا خطأ 500.
- أي خطأ: انظر Logs في Render (لا تفعّل APP_DEBUG أبدًا).

### 5) النشرات التالية

كل `git push` إلى `main` يبني وينشر تلقائيًا، والترحيلات
والكاش يعملان في `docker/entrypoint.sh` دون تدخل يدوي.

## ملاحظات مهمة بصراحة

- **الخطة المجانية تنام** بعد خمول، فأول زيارة بعدها بطيئة
  (ثوانٍ حتى تستيقظ الخدمة). هذا طبيعي في المجاني.
- **قرص Render مؤقت**: الصور المرفوعة على السيرفر تضيع مع
  إعادة النشر. للاستعمال الحقيقي الطويل يلزم تخزين خارجي
  (S3 أو ما يشبهه) أو قرص دائم مدفوع؛ للعرض والتجربة يكفي.
- **قاعدة PostgreSQL المجانية** لها حدود حجم ومدة؛ راقبها من
  اللوحة وخذ نسخة احتياطية قبل انتهائها.
- **SSL جاهز**: Render يصدر شهادة HTTPS تلقائيًا لرابط
  `onrender.com`. النطاق المخصص (Custom Domain) يُضاف من
  **Settings ← Custom Domains** مع سجل DNS عند مزوّد النطاق،
  والشهادة تُصدر تلقائيًا أيضًا؛ بعدها حدّث `APP_URL`.
- **البريد**: افتراضيًا `MAIL_MAILER=log` فلا يصل بريد حقيقي؛
  لاستعادة كلمة المرور فعليًا اضبط SMTP حقيقيًا من اللوحة.
- **البث اللحظي (Reverb)** متوقف افتراضيًا على السيرفر؛
  الإشعارات المحفوظة والجرس يعملان بدونه.
