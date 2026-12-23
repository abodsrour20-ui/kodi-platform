<?php

namespace Tests\Unit;

use App\Support\KodiText;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** جمع عربي سليم وتواريخ عرض بتوقيت Asia/Hebron دون مسّ تخزين UTC. */
class KodiTextTest extends TestCase
{
    public function test_arabic_plural_forms(): void
    {
        $this->assertSame('لا نجوم', KodiText::count('stars', 0));
        $this->assertSame('نجمة واحدة', KodiText::count('stars', 1));
        $this->assertSame('نجمتان', KodiText::count('stars', 2));
        $this->assertSame('3 نجوم', KodiText::count('stars', 3));
        $this->assertSame('10 نجوم', KodiText::count('stars', 10));
        $this->assertSame('11 نجمة', KodiText::count('stars', 11));
        $this->assertSame('سؤال واحد', KodiText::count('questions', 1));
        $this->assertSame('5 أسئلة', KodiText::count('questions', 5));
        $this->assertSame('سجل واحد', KodiText::count('records', 1));
        $this->assertSame('4 خطوات', KodiText::count('steps', 4));
        $this->assertSame('12 خطوة', KodiText::count('steps', 12));
        $this->assertSame('درسان', KodiText::count('lessons', 2));
        $this->assertSame('3 تحديات', KodiText::count('challenges', 3));
    }

    public function test_display_date_converts_utc_to_hebron_arabic(): void
    {
        // 21:30 UTC في كانون الأول = 23:30 في فلسطين (UTC+2).
        $utc = Carbon::parse('2026-12-19 21:30:00', 'UTC');
        $this->assertSame('السبت، 19 ديسمبر 2026، 11:30 م', KodiText::dateTime($utc));
        $this->assertSame('19 ديسمبر 2026', KodiText::date($utc));
        // الأصل لا يتغير: التحويل للعرض فقط.
        $this->assertSame('UTC', $utc->timezoneName);
        $this->assertNull(KodiText::dateTime(null));
        $this->assertNull(KodiText::date(''));
    }
}
