<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * نصوص عربية مشتركة: جمعٌ سليم للأعداد (trans_choice) وتواريخ عرض
 * بتوقيت فلسطين (Asia/Hebron) وصيغة عربية. التخزين يبقى UTC كما هو؛
 * التحويل هنا للعرض فقط ولا يغيّر أي قيمة محفوظة.
 */
class KodiText
{
    public const DISPLAY_TIMEZONE = 'Asia/Hebron';

    /**
     * عدد مع اسمه بصيغة الجمع العربية الصحيحة، مثل:
     * نجمة واحدة / نجمتان / 3 نجوم / 11 نجمة.
     * المفاتيح في lang/ar/kodi.php.
     */
    public static function count(string $key, int $count): string
    {
        $text = trans_choice('kodi.'.$key, $count, ['count' => $count]);
        // تمييز المئة ومضاعفاتها مفرد مجرور بلا تنوين نصب:
        // «100 سجل» لا «100 سجلًا»، و«1000 درس» لا «1000 درسًا».
        if ($count >= 100 && $count % 100 === 0) {
            $text = str_replace('تحديًا', 'تحدٍّ', $text);
            $text = (string) preg_replace('/ًا$/u', '', $text);
        }

        return $text;
    }

    /**
     * العدد في موضع نصب/جر (بعد حرف جر أو مصدر): المثنى وحده يتغير
     * عن صيغة الرفع — «حصلت على نجمتين» لا «نجمتان»، و«من وسامين».
     * بقية الصيغ (0/1/3–10/11+) واحدة في الحالتين.
     */
    public static function countOblique(string $key, int $count): string
    {
        if ($count === 2) {
            $dual = [
                'stars' => 'نجمتين', 'questions' => 'سؤالين', 'lessons' => 'درسين',
                'challenges' => 'تحديين', 'records' => 'سجلين', 'steps' => 'خطوتين',
                'levels' => 'مستويين', 'badges' => 'وسامين', 'versions' => 'إصدارين',
                'pathways' => 'مسارين', 'seconds' => 'ثانيتين',
            ];
            if (isset($dual[$key])) {
                return $dual[$key];
            }
        }

        return self::count($key, $count);
    }

    /**
     * اسم العدد وحده بلا الرقم (لعناوين الإحصاءات حيث الرقم
     * معروض فوقه): مسار/مساران/مسارات/مسارًا حسب القيمة.
     */
    public static function label(string $key, int $count): string
    {
        $forms = [
            'pathways' => ['مسار تعليمي', 'مساران تعليميان', 'مسارات تعليمية', 'مسارًا تعليميًا'],
            'levels' => ['مستوى', 'مستويان', 'مستويات', 'مستوى'],
            'lessons' => ['درس', 'درسان', 'دروس', 'درسًا'],
            'challenges' => ['تحدٍّ', 'تحديان', 'تحديات', 'تحديًا'],
            'questions_test' => ['سؤال اختبار نهاية المستوى', 'سؤالا اختبار نهاية المستوى', 'أسئلة اختبار نهاية المستوى', 'سؤال اختبار نهاية المستوى'],
        ];
        $f = $forms[$key] ?? [$key, $key, $key, $key];

        return match (true) {
            $count === 1 => $f[0],
            $count === 2 => $f[1],
            $count >= 100 && $count % 100 === 0 => $f[0],
            $count >= 11 => $f[3],
            default => $f[2],
        };
    }

    /** «مسارات منشورة» باتفاق الصفة مع العدد في كل القيم. */
    public static function publishedPathways(int $count): string
    {
        return match (true) {
            $count === 0 => 'لا مسارات منشورة',
            $count === 1 => 'مسار واحد منشور',
            $count === 2 => 'مساران منشوران',
            $count <= 10 => $count.' مسارات منشورة',
            $count % 100 === 0 => $count.' مسار منشور',
            default => $count.' مسارًا منشورًا',
        };
    }

    /**
     * ملخص استيراد بصياغة عربية سليمة عند الصفر واتفاق الصفة مع العدد:
     * «لم يُستورد أي سجل، وتم تخطي 7 سجلات مخالفة».
     */
    public static function importSummary(int $imported, int $skipped, bool $fromFile = false): string
    {
        $importedPart = $imported === 0
            ? 'لم يُستورد أي سجل'.($fromFile ? ' من الملف' : '')
            : 'تم استيراد '.self::countOblique('records', $imported).' بنجاح'.($fromFile ? ' من الملف' : '');

        if ($skipped === 0) {
            return $importedPart.'، ولم يُتخطَّ أي سجل مخالف';
        }

        $adjective = match (true) {
            $skipped === 1 => 'مخالف',
            $skipped === 2 => 'مخالفين',
            $skipped <= 10 => 'مخالفة',
            $skipped % 100 === 0 => 'مخالف',
            default => 'مخالفًا',
        };

        return $importedPart.'، وتم تخطي '.self::countOblique('records', $skipped).' '.$adjective;
    }

    /** تاريخ ووقت للعرض: «السبت، 19 ديسمبر 2026، 11:30 م». */
    public static function dateTime(DateTimeInterface|string|null $value): ?string
    {
        $date = self::toDisplayDate($value);

        return $date?->translatedFormat('l، j F Y، g:i a');
    }

    /** تاريخ فقط للعرض: «19 ديسمبر 2026». */
    public static function date(DateTimeInterface|string|null $value): ?string
    {
        $date = self::toDisplayDate($value);

        return $date?->translatedFormat('j F Y');
    }

    private static function toDisplayDate(DateTimeInterface|string|null $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        // القيم المخزنة UTC (إعداد التطبيق)؛ النص الخام من pivot مثلًا
        // يُفسَّر UTC ثم يُحوَّل لتوقيت العرض دون مسّ الأصل.
        $date = $value instanceof DateTimeInterface
            ? Carbon::instance($value)
            : Carbon::parse($value, 'UTC');

        return $date->copy()->setTimezone(self::DISPLAY_TIMEZONE)->locale('ar');
    }
}
