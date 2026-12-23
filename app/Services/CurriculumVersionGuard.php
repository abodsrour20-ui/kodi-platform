<?php

namespace App\Services;

use App\Models\PathVersion;
use App\Models\Pathway;

class CurriculumVersionGuard
{
    public function lockDraftVersions(array $versionIds): void
    {
        $versionIds = array_values(array_unique(array_map('intval', $versionIds)));
        sort($versionIds);

        $versionInfo = PathVersion::query()
            ->whereIn('id', $versionIds)
            ->get(['id', 'pathway_id']);

        abort_unless($versionInfo->count() === count($versionIds), 404);

        $pathwayIds = $versionInfo->pluck('pathway_id')->unique()->sort()->values();
        Pathway::query()
            ->whereIn('id', $pathwayIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $versions = PathVersion::query()
            ->whereIn('id', $versionIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        abort_unless($versions->count() === count($versionIds), 404);

        foreach ($versions as $version) {
            abort_if(
                $version->status !== 'draft',
                422,
                'لا يمكن تعديل محتوى إصدار منشور أو مؤرشف.',
            );
            abort_if(
                $version->enrollments()->exists()
                    || $version->levels()->whereHas('lessonsWithTrashed.progress')->exists()
                    || $version->levels()->whereHas('lessonsWithTrashed.challenge.attempts')->exists()
                    || $version->assessments()->whereHas('attempts')->exists(),
                422,
                'لا يمكن تعديل محتوى إصدار له تسجيلات أو تقدم أو نتائج أطفال.',
            );
        }
    }
}
