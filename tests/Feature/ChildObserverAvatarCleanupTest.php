<?php

namespace Tests\Feature;

use App\Models\Child;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * التطبيق العملي 7: ChildObserver يحذف ملف الأفاتار المرفوع
 * تلقائيًا عند حذف السجل أو استبدال الصورة، من أي مسار كان.
 *
 * حذف الملف يتم بعد تأكيد المعاملة (afterCommit)، ومعاملة
 * RefreshDatabase الملفوفة لا تُؤكَّد أبدًا، لذا نحاكي التأكيد
 * بتنفيذ الـcallbacks المعلقة يدويًا بعد كل إجراء.
 */
class ChildObserverAvatarCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }


    /** محاكاة تأكيد معاملة قاعدة البيانات: تنفيذ afterCommit المعلقة. */
    private function simulateTransactionCommit(): void
    {
        $manager = app('db.transactions');
        $pending = (new ReflectionProperty($manager, 'pendingTransactions'))->getValue($manager);
        foreach ($pending as $record) {
            $record->executeCallbacks();
        }
    }

    private function childWithUploadedAvatar(string $path = 'uploads/avatars/11111111-2222-3333-4444-555555555555.png'): Child
    {
        Storage::disk('local')->put($path, 'fake-image-bytes');

        return Child::factory()->create(['avatar' => $path]);
    }

    public function test_deleting_child_record_deletes_uploaded_avatar_file(): void
    {
        $child = $this->childWithUploadedAvatar();
        Storage::disk('local')->assertExists($child->avatar);

        $child->delete();
        $this->simulateTransactionCommit();

        Storage::disk('local')->assertMissing('uploads/avatars/11111111-2222-3333-4444-555555555555.png');
        $this->assertDatabaseMissing('children', ['id' => $child->id]);
    }

    public function test_deleting_child_with_preset_avatar_never_touches_preset_files(): void
    {
        Storage::disk('public')->put('images/avatar-1.png', 'preset');
        $child = Child::factory()->create(['avatar' => 'avatar-1.png']);

        $child->delete();
        $this->simulateTransactionCommit();

        Storage::disk('public')->assertExists('images/avatar-1.png');
    }

    public function test_updating_avatar_to_new_upload_deletes_old_file(): void
    {
        $child = $this->childWithUploadedAvatar();
        $newPath = 'uploads/avatars/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee.png';
        Storage::disk('local')->put($newPath, 'new-image-bytes');

        $child->update(['avatar' => $newPath]);
        $this->simulateTransactionCommit();

        Storage::disk('local')->assertMissing('uploads/avatars/11111111-2222-3333-4444-555555555555.png');
        Storage::disk('local')->assertExists($newPath);
    }

    public function test_updating_avatar_to_preset_deletes_old_uploaded_file(): void
    {
        $child = $this->childWithUploadedAvatar();

        $child->update(['avatar' => 'avatar-2.png']);
        $this->simulateTransactionCommit();

        Storage::disk('local')->assertMissing('uploads/avatars/11111111-2222-3333-4444-555555555555.png');
    }

    public function test_deletion_outside_controller_via_model_query_also_deletes_file(): void
    {
        // حذف مباشر من الموديل دون أي Controller (كما من Artisan/API):
        // الـObserver وحده مسؤول عن تنظيف الملف.
        $child = $this->childWithUploadedAvatar();

        Child::query()->findOrFail($child->id)->delete();
        $this->simulateTransactionCommit();

        Storage::disk('local')->assertMissing('uploads/avatars/11111111-2222-3333-4444-555555555555.png');
    }

    public function test_shared_uploaded_file_is_not_deleted_while_another_child_uses_it(): void
    {
        $path = 'uploads/avatars/99999999-8888-7777-6666-555555555555.png';
        $first = $this->childWithUploadedAvatar($path);
        Child::factory()->create(['avatar' => $path]);

        $first->delete();
        $this->simulateTransactionCommit();

        Storage::disk('local')->assertExists($path);
    }

    public function test_unrelated_update_does_not_delete_avatar_file(): void
    {
        $child = $this->childWithUploadedAvatar();

        $child->update(['display_name' => 'اسم جديد']);
        $this->simulateTransactionCommit();

        Storage::disk('local')->assertExists($child->avatar);
    }

    public function test_returning_to_previous_avatar_inside_same_transaction_keeps_live_file(): void
    {
        $pathA = 'uploads/avatars/11111111-2222-3333-4444-555555555555.png';
        $pathB = 'uploads/avatars/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee.png';
        $child = $this->childWithUploadedAvatar($pathA);
        Storage::disk('local')->put($pathB, 'new-image-bytes');

        DB::transaction(function () use ($child, $pathA, $pathB) {
            $child->update(['avatar' => $pathB]);
            $child->update(['avatar' => $pathA]);
        });
        $this->simulateTransactionCommit();

        Storage::disk('local')->assertExists($pathA);
        Storage::disk('local')->assertMissing($pathB);
        $this->assertSame($pathA, $child->fresh()->avatar);
    }

    public function test_recreating_child_with_same_avatar_path_keeps_live_file(): void
    {
        $path = 'uploads/avatars/11111111-2222-3333-4444-555555555555.png';
        $child = $this->childWithUploadedAvatar($path);
        $id = $child->id;

        DB::transaction(function () use ($child, $id, $path) {
            $child->delete();
            Child::factory()->create(['id' => $id, 'avatar' => $path]);
        });
        $this->simulateTransactionCommit();

        Storage::disk('local')->assertExists($path);
    }
}
