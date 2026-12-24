#!/bin/sh
# إقلاع كودي على Render: يجهّز التطبيق قبل تشغيل Apache.
# يعمل مع كل نشر جديد (كل git push)، فلا خطوات يدوية متكررة.
set -e
cd /var/www/html

# منفذ Render الديناميكي: Apache يستمع على PORT إن وُجد.
if [ -n "$PORT" ]; then
    sed -ri "s/^Listen 80$/Listen $PORT/" /etc/apache2/ports.conf
    sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:$PORT>/" \
        /etc/apache2/sites-available/000-default.conf
fi

# مجلدات الكتابة (قرص Render مؤقت، تُعاد تهيئتها كل إقلاع).
mkdir -p storage/app/private storage/app/public \
    storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# رابط التخزين العام للملفات المرفوعة العامة.
# (صور الأطفال الخاصة تبقى في storage/app/private وتُقدَّم
#  عبر مسار محمي، فلا يصلها رابط مباشر.)
php artisan storage:link --force

# ترحيل قاعدة البيانات السحابية دون أسئلة تفاعلية.
# --force ضروري لأن البيئة production وLaravel يطلب تأكيدًا بدونه.
php artisan migrate --force

# زرع البيانات الأساسية (مسارات ودروس وحسابات تجريبية) أول مرة:
# الـ Seeder آمن لإعادة التشغيل (firstOrCreate/updateOrCreate)
# فلا يكرر ولا يصفّر شيئًا، وكلمات مرور الحسابات التجريبية
# تظهر في سجل أول إقلاع فقط. أطفئ SEED_ON_DEPLOY بعد التأكد.
if [ "$SEED_ON_DEPLOY" = "true" ]; then
    php artisan db:seed --force
fi
if [ -n "$KODI_ADMIN_PASSWORD" ]; then
    php artisan tinker --execute="\App\Models\User::where('email', 'admin@kids.test')->update(['password' => \Illuminate\Support\Facades\Hash::make(env('KODI_ADMIN_PASSWORD'))]); \App\Models\User::where('email', 'parent@kids.test')->update(['password' => \Illuminate\Support\Facades\Hash::make(env('KODI_PARENT_PASSWORD'))]); \App\Models\User::where('username', 'hero10')->update(['password' => \Illuminate\Support\Facades\Hash::make(env('KODI_CHILD_PASSWORD'))]); echo 'Demo passwords reset.';"
fi
# كاش الإنتاج: إعدادات ومسارات وواجهات مجمّعة جاهزة،
# فيقل زمن كل طلب ولا يُقرأ .env مع كل زيارة.
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

exec "$@"
