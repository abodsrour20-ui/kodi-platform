<?php

namespace App\Services;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Pathway;
use App\Models\PathVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

/**
 * يضمن تسجيل الطفل في النسخة المنشورة لمسار فئته العمرية إن وُجدت.
 *
 * الطفل الذي أُنشئ قبل نشر مساره كان يبقى بلا تسجيل إلى الأبد (لا
 * يُنشأ التسجيل إلا لحظة إنشاء الطفل). يُستدعى هذا عند نشر إصدار
 * (لكل أطفال الفئة بلا تسجيل) وبشكل كسول عند دخول الطفل لوحته أو
 * فتح اختبار، فيُشفى أي طفل عالق تلقائيًا دون مساس بتقدم أحد:
 * التسجيل الموجود لا يُلمس أبدًا.
 */
class EnrollmentEnsurer
{
    public static function ensureForChild(Child $child): ?Enrollment
    {
        $existing = $child->enrollment()->first();
        if ($existing) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($child) {
                // قفل صف المسار نفسه الذي يقفله النشر: اختيار النسخة
                // المنشورة وإنشاء التسجيل ذرّيان، فلا يقع الطفل على
                // نسخة أُرشفت للتو أثناء نشر أحدث منها.
                $pathway = Pathway::query()->where('age_group', $child->age_group)->lockForUpdate()->first();
                if (! $pathway) {
                    return null;
                }
                $pathVersion = PathVersion::query()
                    ->where('pathway_id', $pathway->id)
                    ->where('status', 'published')
                    ->orderByDesc('version_no')
                    ->first();
                if (! $pathVersion) {
                    return null;
                }

                return Enrollment::firstOrCreate(
                    ['child_id' => $child->id],
                    ['path_version_id' => $pathVersion->id, 'xp_total' => 0],
                );
            });
        } catch (QueryException) {
            // سباق إنشاء متزامن: التسجيل أُنشئ للتو من طلب آخر.
            return $child->enrollment()->first();
        }
    }

    /** عند نشر إصدار: تسجيل كل أطفال فئته العمرية الذين بلا تسجيل. */
    public static function ensureForPublishedVersion(PathVersion $version): int
    {
        $ageGroup = $version->pathway?->age_group;
        if (! $ageGroup) {
            return 0;
        }

        $created = 0;
        Child::query()
            ->where('age_group', $ageGroup)
            ->whereDoesntHave('enrollment')
            ->eachById(function (Child $child) use (&$created) {
                if (self::ensureForChild($child)) {
                    $created++;
                }
            });

        return $created;
    }
}
