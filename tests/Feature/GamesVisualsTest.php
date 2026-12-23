<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * صور الألعاب المرئية + ظهور الألعاب للطفل (تقرير المستخدم:
 * الألعاب كانت أسئلة نصية فقط بلا أي عنصر مرئي، ولا تظهر للطفل أبدًا).
 * - kodi-games.js يرسم روبوت SVG وأشكالًا ملوّنة وشبكة كنز ومسار ترتيب
 *   وأيقونات سيناريو وطرفية — بلا تغيير لأسئلة/إجابات/شروح الألعاب.
 * - لوحة الطفل (learn) تعرض قسم «العب وتعلّم» بالألعاب التسع نفسها،
 *   وتحمّل السكربت؛ وتبقى الألعاب ظاهرة في معاينة ولي الأمر (عرض فقط).
 */
class GamesVisualsTest extends TestCase
{
    use RefreshDatabase;

    private const GAME_IDS = [
        'seq79', 'pattern79', 'cond79',
        'print1012', 'if1012', 'loops1012',
        'lists1315', 'algo1315', 'java1315',
    ];

    public function test_games_script_contains_robot_svg_and_shape_rendering(): void
    {
        $js = file_get_contents(public_path('js/kodi-games.js'));

        // روبوت كودي SVG (تميمة اللعبة + شاشة النتيجة + لعبة الكنز).
        $this->assertStringContainsString('function robotSvg', $js);
        $this->assertStringContainsString('viewBox="0 0 64 64"', $js);
        $this->assertStringContainsString('روبوت كودي', $js);
        // أشكال ملوّنة حقيقية للنمط (دائرة/مربع/مثلث + ألوان).
        $this->assertStringContainsString('function shapeSvg', $js);
        $this->assertStringContainsString('PATTERN_SEQUENCES', $js);
        $this->assertStringContainsString('PATTERN_OPTIONS', $js);
        $this->assertStringContainsString('#EF4444', $js); // أحمر
        $this->assertStringContainsString('#3B82F6', $js); // أزرق
        // شبكة الروبوت والكنز + مسار الترتيب + أيقونات الشروط + الطرفية.
        $this->assertStringContainsString('function mazeHtml', $js);
        $this->assertStringContainsString('function treasureSvg', $js);
        $this->assertStringContainsString('function orderPathHtml', $js);
        $this->assertStringContainsString('function scenarioSvg', $js);
        $this->assertStringContainsString('function terminalHtml', $js);
        $this->assertStringContainsString('وحدة تحكم كودي', $js);
        // منطق اللعب والنقاط والنجوم كما هو.
        $this->assertStringContainsString('function renderGame', $js);
        $this->assertStringContainsString('function gameAnswer', $js);
        $this->assertStringContainsString('function gameOrder', $js);
        $this->assertStringContainsString('function gameNext', $js);
        $this->assertStringContainsString('function gameStars', $js);
    }

    public function test_games_script_keeps_questions_answers_and_explanations_unchanged(): void
    {
        $js = file_get_contents(public_path('js/kodi-games.js'));

        // عيّنة حرفية من كل مجموعة بيانات: سؤال + خيارات + إجابة صحيحة + شرح.
        $this->assertStringContainsString("q:'رتّب خطوات غسل اليدين بالترتيب الصحيح:'", $js);
        $this->assertStringContainsString("q:'ساعد الروبوت ليصل إلى الكنز — رتّب الأوامر بالترتيب الصحيح:'", $js);
        $this->assertStringContainsString("q:'أكمل النمط: دائرة حمراء، دائرة زرقاء، دائرة حمراء، دائرة زرقاء، دائرة حمراء، ثم ماذا؟'", $js);
        $this->assertStringContainsString("opts:['دائرة زرقاء','دائرة حمراء','دائرة خضراء'], correct:0", $js);
        $this->assertStringContainsString("q:'إذا كان الجو ممطرًا، ماذا تفعل قبل الخروج؟'", $js);
        $this->assertStringContainsString("q:'ماذا سيطبع هذا الكود؟', code:'name = \"ليان\"<br/>print(\"مرحبًا \" + name)'", $js);
        $this->assertStringContainsString("code:'x = 12<br/>if x &gt; 10:<br/>", $js);
        $this->assertStringContainsString("code:'for i in range(4):<br/>&nbsp;&nbsp;&nbsp;&nbsp;print(i)'", $js);
        $this->assertStringContainsString("code:'fruits = [\"تفاح\", \"موز\", \"عنب\"]<br/>print(len(fruits))'", $js);
        $this->assertStringContainsString("q:'رتّب خطوات حل أي مشكلة برمجية بالترتيب الصحيح:'", $js);
        $this->assertStringContainsString("code:'int age = \"12\";'", $js);
        $this->assertStringContainsString("why:'النمط يتناوب بين الأحمر والأزرق، وبعد الأحمر يأتي الأزرق.'", $js);
        $this->assertStringContainsString("why:'كل جملة في Java يجب أن تنتهي بفاصلة منقوطة ;'", $js);
    }

    public function test_pattern_game_renders_shape_buttons_not_text_options(): void
    {
        $js = file_get_contents(public_path('js/kodi-games.js'));

        // فرع خيارات النمط: أزرار تحمل shapeSvg (شكل ملوّن) لا نص الخيار.
        $this->assertStringContainsString("} else if(id === 'pattern79'){", $js);
        $this->assertStringContainsString('shapeSvg(s.shape, s.color, 52)', $js);
        $this->assertStringContainsString('patternSequenceHtml(g.idx)', $js);
        // عرض التسلسل نفسه أشكالًا + خانة «؟» للعنصر الناقص.
        $this->assertStringContainsString('function patternSequenceHtml', $js);
        $this->assertStringContainsString("shape:'triangle'", $js);
        $this->assertStringContainsString("shape:'square'", $js);
    }

    public function test_pathways_page_renders_games_section_with_all_containers_and_script(): void
    {
        $this->seed(CurriculumSeeder::class);

        $response = $this->get('/pathways');

        $response->assertOk();
        $response->assertSee('العب وتعلّم');
        foreach (self::GAME_IDS as $id) {
            $response->assertSee('game-'.$id, false);
        }
        $response->assertSee('js/kodi-games.js', false);
    }

    public function test_child_dashboard_renders_games_section_with_all_containers_and_script(): void
    {
        [$childUser] = $this->createChildScenario();

        $response = $this->actingAs($childUser)->get(route('learn.dashboard'));

        $response->assertOk();
        $response->assertSee('العب وتعلّم');
        // ألعاب مسار الطفل (10-12) فقط، لا ألعاب الفئات الأخرى.
        $response->assertSee('خمّن ناتج الكود');
        $response->assertDontSee('رتّب خطوات غسل اليدين');
        $response->assertDontSee('جد الخطأ في الكود');
        foreach (['print1012', 'if1012', 'loops1012'] as $id) {
            $response->assertSee('game-'.$id, false);
        }
        foreach (['seq79', 'java1315'] as $id) {
            $response->assertDontSee('game-'.$id, false);
        }
        $response->assertSee('js/kodi-games.js', false);
    }

    public function test_parent_preview_of_child_dashboard_shows_games_read_only(): void
    {
        [$childUser, $parent, $enrollment] = $this->createChildScenario();

        $response = $this->actingAs($parent)->get(route('parent.children.preview', $enrollment->child));

        $response->assertOk();
        $response->assertSee('أنت تعاين لوحة طفلك طفل اختبار — معاينة للعرض فقط');
        $response->assertSee('العب وتعلّم');
        foreach (['print1012', 'if1012', 'loops1012'] as $id) {
            $response->assertSee('game-'.$id, false);
        }
        $response->assertDontSee('game-seq79', false);
        $response->assertSee('js/kodi-games.js', false);
        // ما زالت المعاينة للعرض فقط: بلا روابط دروس ولا أزرار بدء.
        $response->assertDontSee('/learn/lessons/');
        $response->assertDontSee('ابدأ الدرس');
    }

    /** سيناريو طفل مسجّل في مسار بمستوى بداية محدد. */
    private function createChildScenario(): array
    {
        $parent = User::factory()->parent()->create(['is_active' => true]);
        $childUser = User::factory()->child()->create([
            'email' => null,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $child = Child::create([
            'child_user_id' => $childUser->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل اختبار',
            'age_group' => '10-12',
            'avatar' => 'avatar-1.png',
        ]);
        $pathway = Pathway::create([
            'age_group' => '10-12',
            'title' => 'مسار الاختبار',
            'slug' => 'games-visuals-test-'.$childUser->id,
        ]);
        $pathVersion = PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => 1,
            'status' => 'published',
        ]);
        $level = Level::create([
            'path_version_id' => $pathVersion->id,
            'title' => 'المستوى 1',
            'position' => 1,
        ]);
        Lesson::create([
            'level_id' => $level->id,
            'title' => 'درس 1',
            'body' => 'محتوى',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => 1,
        ]);
        $enrollment = Enrollment::create([
            'child_id' => $child->id,
            'path_version_id' => $pathVersion->id,
            'start_level_id' => $level->id,
            'xp_total' => 0,
        ]);

        return [$childUser, $parent, $enrollment];
    }
}
