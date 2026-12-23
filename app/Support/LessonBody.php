<?php

namespace App\Support;

/**
 * عرض جسم الدرس: أسطر الكود (مزيحة أو بصيغة كود) في <pre> باتجاه
 * LTR مع الحفاظ على المسافات البادئة، والنص العربي فقرات عادية.
 * العرض السابق nl2br كان ينهار بإزاحة Python/Java وهي صلب الدرس.
 */
class LessonBody
{
    public static function render(string $body): string
    {
        $html = '';
        $code = [];
        $flush = function () use (&$html, &$code): void {
            if ($code !== []) {
                $html .= '<pre dir="ltr" lang="en"><code>'.e(implode("\n", $code)).'</code></pre>';
                $code = [];
            }
        };
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            if (self::isCodeLine($line)) {
                $code[] = $line;
                continue;
            }
            $flush();
            if (trim($line) !== '') {
                $html .= '<p>'.e($line).'</p>';
            }
        }
        $flush();

        return $html;
    }

    private static function isCodeLine(string $line): bool
    {
        if (preg_match('/^ {2,}\S/', $line) === 1) {
            return true;
        }
        $trimmed = trim($line);
        if ($trimmed === '' || preg_match('/^[\x{0600}-\x{06FF}]/u', $trimmed) === 1) {
            return false;
        }

        return preg_match('/^(print\(|if |else:|elif |for |while |def |return |public |class |System\.|int |String |double |boolean |[A-Za-z_][\w.]*\s*=|[A-Za-z_][\w]*(\.[A-Za-z_][\w]*)+\(.*\)\s*;?$|.*[;{}]\s*$)/', $trimmed) === 1;
    }
}
