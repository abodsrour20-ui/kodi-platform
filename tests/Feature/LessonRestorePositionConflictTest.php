<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LessonRestorePositionConflictTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        // DDL داخل الاختبار يقطع معاملة الاختبار ضمنيًا؛ نعيد قاعدة
        // الاختبار نظيفة حتى لا تتسرب صفوف إلى ملفات الاختبار التالية.
        // الحارس نفسه المستخدم في setUp: PHPUnit يستدعي tearDown()
        // حتى عند فشل setUp بالحارس، فدون هذا التغليف كان
        // migrate:fresh يفرّغ قاعدة لم يرفضها الحارس أصلًا.
        try {
            $this->assertSafeMysqlTestingEnvironment();
        } catch (\Throwable) {
            parent::tearDown();

            return;
        }

        $this->artisan('migrate:fresh');

        parent::tearDown();
    }

    public function test_restore_reassigns_position_when_another_lesson_took_it(): void
    {
        $admin = User::factory()->admin()->create();
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار 10-12',
            'slug' => 'path-1012-'.uniqid(),
        ]);
        $version = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'draft',
        ]);
        $level = Level::create([
            'path_version_id' => $version->id,
            'title' => 'مستوى 1',
            'position' => 1,
        ]);
        $lesson = Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس 1',
            'body' => 'محتوى 1',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);

        $this->actingAs($admin)->delete(route('admin.lessons.destroy', $lesson))->assertRedirect();
        $this->assertSoftDeleted('lessons', ['id' => $lesson->id]);

        // تعارض الموضع لا يمكن إنشاؤه عبر الواجهة (القيد الفريد يمنعه)،
        // لذا نرفع قيد FK ثم القيد الفريد مؤقتًا لمحاكاة الحالة ثم نعيدهما بعد الاستعادة.
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropForeign(['level_id']);
            $table->dropUnique(['level_id', 'position']);
        });
        Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس بديل',
            'body' => 'محتوى بديل',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.lessons.restore', $lesson->id))
            ->assertRedirect(route('admin.lessons.archive'))
            ->assertSessionHas('success', 'تمت استعادة الدرس بنجاح، لكن موضعه الأصلي كان مشغولًا فوُضع في نهاية المستوى (الترتيب 2).');

        Schema::table('lessons', function (Blueprint $table) {
            $table->unique(['level_id', 'position']);
            $table->foreign('level_id')->references('id')->on('levels');
        });

        $restored = Lesson::find($lesson->id);
        $this->assertNotNull($restored);
        $this->assertNull($restored->deleted_at);
        $this->assertSame(2, $restored->position);
    }
}
