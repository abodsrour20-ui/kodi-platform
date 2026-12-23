<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * قيود فريدة كانت تُفرض برمجيًا فقط:
     * - نسخة منشورة واحدة لكل مسار (SRS FR-20: نشر نسخة يؤرشف الأخرى).
     * - اختبار تحديد واحد لكل نسخة، واختبار نهاية واحد لكل مستوى.
     * - وسيط واحد من كل نوع لكل درس.
     * - موضع خيار واحد لكل سؤال.
     *
     * القيود الجزئية (واحد منشور فقط...) لا يدعمها MySQL/MariaDB
     * كمؤشر مباشر، لذا تُنفذ بأعمدة مولّدة تحمل القيمة فقط عند
     * انطباق الشرط (NULL فيما عدا ذلك، وقيم NULL متميزة في المؤشر الفريد).
     *
     * كل خطوة محروسة بـ hasIndex/hasColumn: إن توقفت الهجرة في
     * المنتصف (DDL في MySQL يُثبَّت ضمنيًا ولا يتراجع مع المعاملة)
     * أمكن إعادة تشغيلها بأمان دون خطأ «المؤشر/العمود موجود».
     */
    public function up(): void
    {
        if (! Schema::hasIndex('lesson_media', ['lesson_id', 'kind'])) {
            Schema::table('lesson_media', function (Blueprint $table) {
                $table->unique(['lesson_id', 'kind']);
            });
        }

        if (! Schema::hasIndex('options', ['question_id', 'position'])) {
            Schema::table('options', function (Blueprint $table) {
                $table->unique(['question_id', 'position']);
            });
        }

        if (! Schema::hasColumn('assessments', 'placement_path_version_id')) {
            Schema::table('assessments', function (Blueprint $table) {
                $table->unsignedBigInteger('placement_path_version_id')
                    ->nullable()
                    ->storedAs("CASE WHEN kind = 'placement' THEN path_version_id ELSE NULL END");
            });
        }
        if (! Schema::hasIndex('assessments', ['placement_path_version_id'])) {
            Schema::table('assessments', function (Blueprint $table) {
                $table->unique('placement_path_version_id');
            });
        }

        if (! Schema::hasColumn('assessments', 'level_end_level_id')) {
            Schema::table('assessments', function (Blueprint $table) {
                $table->unsignedBigInteger('level_end_level_id')
                    ->nullable()
                    ->storedAs("CASE WHEN kind = 'level_end' THEN level_id ELSE NULL END");
            });
        }
        if (! Schema::hasIndex('assessments', ['level_end_level_id'])) {
            Schema::table('assessments', function (Blueprint $table) {
                $table->unique('level_end_level_id');
            });
        }

        if (! Schema::hasColumn('path_versions', 'published_pathway_id')) {
            Schema::table('path_versions', function (Blueprint $table) {
                $table->unsignedBigInteger('published_pathway_id')
                    ->nullable()
                    ->storedAs("CASE WHEN status = 'published' THEN pathway_id ELSE NULL END");
            });
        }
        if (! Schema::hasIndex('path_versions', ['published_pathway_id'])) {
            Schema::table('path_versions', function (Blueprint $table) {
                $table->unique('published_pathway_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('path_versions', ['published_pathway_id'])) {
            Schema::table('path_versions', function (Blueprint $table) {
                $table->dropUnique(['published_pathway_id']);
            });
        }
        if (Schema::hasColumn('path_versions', 'published_pathway_id')) {
            Schema::table('path_versions', function (Blueprint $table) {
                $table->dropColumn('published_pathway_id');
            });
        }

        if (Schema::hasIndex('assessments', ['placement_path_version_id'])) {
            Schema::table('assessments', function (Blueprint $table) {
                $table->dropUnique(['placement_path_version_id']);
            });
        }
        if (Schema::hasIndex('assessments', ['level_end_level_id'])) {
            Schema::table('assessments', function (Blueprint $table) {
                $table->dropUnique(['level_end_level_id']);
            });
        }
        $assessmentColumns = array_values(array_filter(
            ['placement_path_version_id', 'level_end_level_id'],
            fn (string $column) => Schema::hasColumn('assessments', $column),
        ));
        if ($assessmentColumns !== []) {
            Schema::table('assessments', function (Blueprint $table) use ($assessmentColumns) {
                $table->dropColumn($assessmentColumns);
            });
        }

        // القيد الفريد هو المؤشر الذي يعتمد عليه مفتاح FK، لذا يُرفع
        // المفتاح أولًا ثم يُعاد بعد إسقاط القيد.
        if (Schema::hasIndex('options', ['question_id', 'position'])) {
            Schema::table('options', function (Blueprint $table) {
                $table->dropForeign(['question_id']);
                $table->dropUnique(['question_id', 'position']);
                $table->foreign('question_id')->references('id')->on('questions');
            });
        }

        if (Schema::hasIndex('lesson_media', ['lesson_id', 'kind'])) {
            Schema::table('lesson_media', function (Blueprint $table) {
                $table->dropForeign(['lesson_id']);
                $table->dropUnique(['lesson_id', 'kind']);
                $table->foreign('lesson_id')->references('id')->on('lessons');
            });
        }
    }
};
