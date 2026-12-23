<?php

namespace Tests\Unit;

use App\Services\VideoProgressService;
use Tests\TestCase;

/**
 * رياضيات تقدّم الفيديو (FR-08): دمج فترات المشاهدة الفريدة
 * وحساب نسبة التغطية من مدة الفيديو.
 */
class VideoProgressServiceTest extends TestCase
{
    public function test_overlapping_ranges_merge_into_one(): void
    {
        $merged = VideoProgressService::mergeRanges([[0, 30], [20, 50], [45, 60]], 60);

        $this->assertSame([[0.0, 60.0]], $merged);
    }

    public function test_disjoint_ranges_stay_separate_and_unsorted_input_is_sorted(): void
    {
        $merged = VideoProgressService::mergeRanges([[40, 50], [0, 10]], 60);

        $this->assertSame([[0.0, 10.0], [40.0, 50.0]], $merged);
    }

    public function test_ranges_are_clamped_to_video_duration_and_empty_ones_dropped(): void
    {
        $merged = VideoProgressService::mergeRanges([[-5, 10], [50, 999], [20, 20]], 60);

        $this->assertSame([[0.0, 10.0], [50.0, 60.0]], $merged);
    }

    public function test_empty_ranges_give_zero_percent(): void
    {
        $this->assertSame([], VideoProgressService::mergeRanges([], 60));
        $this->assertSame(0, VideoProgressService::watchedPercent([], 60));
        $this->assertSame(0, VideoProgressService::watchedPercent([[0, 10]], 0));
    }

    public function test_watched_percent_uses_floor_around_the_90_threshold(): void
    {
        // 53.4 من 60 ثانية = 89% — أقل من العتبة؛ 54 من 60 = 90% — يمر.
        $this->assertSame(89, VideoProgressService::watchedPercent([[0.0, 53.4]], 60));
        $this->assertSame(90, VideoProgressService::watchedPercent([[0.0, 54.0]], 60));
    }

    public function test_full_watch_is_100_percent_and_repeated_seconds_do_not_double(): void
    {
        $merged = VideoProgressService::mergeRanges([[0, 30], [0, 30], [30, 60]], 60);

        $this->assertSame([[0.0, 60.0]], $merged);
        $this->assertSame(100, VideoProgressService::watchedPercent($merged, 60));
    }
}
