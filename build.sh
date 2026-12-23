#!/usr/bin/env bash
# سكربت بناء كودي الآلي (بونص التطبيق 9).
# يشغَّل يدويًا أو من أي خدمة نشر غير Docker، ويؤتمت كل خطوات
# التجهيز: حزم PHP، أصول الواجهة، الكاش، والترحيلات.
# على Render بصورة Docker يقوم Dockerfile بمرحلتي البناء
# وdocker/entrypoint.sh بالترحيل والكاش عند كل إقلاع،
# فهذا السكربت هو نفس المنطق لمن ينشر بدون Docker.
set -euo pipefail
cd "$(dirname "$0")"

echo "==> حزم PHP (إنتاج فقط، autoloader محسّن)"
composer install --optimize-autoloader --no-dev --no-interaction

echo "==> أصول الواجهة (Vite/Tailwind)"
npm ci --no-audit --no-fund
npm run build

echo "==> رابط التخزين العام"
php artisan storage:link --force

echo "==> ترحيل قاعدة البيانات"
php artisan migrate --force

echo "==> كاش الإنتاج (إعدادات + مسارات + واجهات + أحداث)"
php artisan optimize

echo "==> اكتمل البناء"
