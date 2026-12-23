<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * فهارس استعلامات اللوحات والقوائم الساخنة:
 * - نشاط أسبوعي: تجميع حسب completed_at / (is_correct, created_at).
 * - إشعارات غير مقروءة مرتبة بالأحدث لكل مستخدم.
 * - قائمة المستخدمين: فلترة بالدور وترتيب بالاسم.
 *
 * كل خطوة محروسة بـ hasTable/hasIndex في الاتجاهين: توقف جزئي
 * أو إعادة تشغيل أو تراجع مكرر لا ينهار بخطأ فهرس مكرر/مفقود،
 * وغياب جدول notifications (هجرة سابقة لم تُشغَّل) لا يكسر الباقي.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string|string[], 1: string}> جدول => [أعمدة, اسم الفهرس] */
    private array $indexes = [
        'lesson_progress' => ['completed_at', 'lesson_progress_completed_at_index'],
        'challenge_attempts' => [['is_correct', 'created_at'], 'challenge_attempts_correct_created_index'],
        'notifications' => [
            ['notifiable_type', 'notifiable_id', 'read_at', 'created_at'],
            'notifications_notifiable_read_created_index',
        ],
        'users' => [['role', 'name'], 'users_role_name_index'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => [$columns, $name]) {
            if (Schema::hasTable($table) && ! Schema::hasIndex($table, $name)) {
                Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
                    $blueprint->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => [$columns, $name]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                Schema::table($table, function (Blueprint $blueprint) use ($name) {
                    $blueprint->dropIndex($name);
                });
            }
        }
    }
};
