<?php

namespace Database\Seeders;

use App\Models\Child;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AccountSeeder extends Seeder
{
    /**
     * حسابات تجريبية للتطوير فقط — لا تشغّل هذا الـ Seeder على بيئة
     * إنتاج أو مشتركة. كلمات المرور عشوائية وتُطبع في مخرجات الأمر عند
     * إنشاء الحساب فقط؛ إعادة التشغيل لا تدوّر كلمة مرور موجودة.
     * احفظ كلمات المرور من المخرجات، فهي غير مخزنة في الكود.
     */
    public function run(): void
    {
        $this->seedAccount(
            ['email' => 'admin@kids.test'],
            [
                'name' => 'مدير المنصة',
                'role' => 'admin',
                'is_active' => true,
                'must_change_password' => false,
            ],
            'admin@kids.test',
        );

        $parent = $this->seedAccount(
            ['email' => 'parent@kids.test'],
            [
                'name' => 'ولي الأمر التجريبي',
                'role' => 'parent',
                'email_verified_at' => now(),
                'is_active' => true,
                'must_change_password' => false,
            ],
            'parent@kids.test',
        );

        $childUser = $this->seedAccount(
            ['username' => 'hero10'],
            [
                'name' => 'بطل البرمجة',
                'email' => null,
                'role' => 'child',
                'is_active' => true,
                'must_change_password' => true,
            ],
            'hero10',
        );

        // firstOrCreate: إعادة التشغيل لا تعيد ضبط اسم/فئة/صورة الطفل.
        Child::firstOrCreate(
            ['child_user_id' => $childUser->id],
            [
                'parent_user_id' => $parent->id,
                'display_name' => 'بطل البرمجة',
                'age_group' => '10-12',
                'avatar' => 'avatar-1.png',
            ],
        );
    }

    /**
     * ينشئ الحساب بكلمة مرور عشوائية مرة واحدة فقط، ويطبعها في مخرجات
     * الأمر؛ إن كان الحساب موجودًا يُعاد كما هو دون تغيير كلمة مروره.
     */
    private function seedAccount(array $lookup, array $attributes, string $label): User
    {
        $password = Str::random(16);

        $user = User::firstOrCreate(
            $lookup,
            ['name' => $attributes['name'], 'password' => $password],
        );

        if ($user->wasRecentlyCreated) {
            $user->forceFill($attributes)->save();
            $this->command->info("Seeded account {$label} with password: {$password}");
        } else {
            $this->command->info("Account {$label} already exists; password unchanged.");
        }

        return $user;
    }
}
