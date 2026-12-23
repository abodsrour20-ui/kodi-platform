<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\UsersImportedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DataImportExportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    public function test_admin_exports_filtered_users_csv(): void
    {
        $admin = $this->admin();
        User::factory()->parent()->create(['name' => 'ولي أمر', 'email' => 'p@test.local', 'is_active' => true]);
        User::factory()->create(['role' => 'child', 'email' => null, 'username' => 'hero99', 'is_active' => true]);
        $res = $this->actingAs($admin)->get(route('admin.users.export', ['role' => 'parent']));
        $res->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $res->streamedContent();
        $this->assertStringContainsString('p@test.local', $csv);
        $this->assertStringNotContainsString('hero99', $csv);
        $this->actingAs(User::factory()->parent()->create())->get(route('admin.users.export'))->assertForbidden();
    }

    public function test_import_skips_invalid_and_duplicate_rows_and_notifies_admin(): void
    {
        $logger = Log::spy();
        Log::shouldReceive('channel')->with('audit')->andReturn($logger);
        $admin = $this->admin();
        User::factory()->parent()->create(['email' => 'old@test.local']);
        $csv = "name,email,password\nجديد,new@test.local,password123\nمكرر,old@test.local,password123\nناقص,,password123\nقصير,short@test.local,123\nداخلي,new@test.local,password123\n";
        $file = UploadedFile::fake()->createWithContent('users.csv', $csv);
        $this->actingAs($admin)->post(route('admin.users.import'), ['file' => $file])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['email' => 'new@test.local', 'role' => 'parent', 'is_active' => 1]);
        $this->assertSame(1, User::where('email', 'new@test.local')->count());
        $this->assertDatabaseMissing('users', ['email' => 'short@test.local']);
        $note = $admin->fresh()->notifications()->firstOrFail();
        $this->assertSame(UsersImportedNotification::class, $note->type);
        $this->assertStringContainsString('تم استيراد سجل واحد', $note->data['message']);
        Log::shouldHaveReceived('warning')->with('Users import row skipped', \Mockery::type('array'))->atLeast()->once();
    }

    public function test_import_rejects_non_spreadsheet_file(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.users.import'),
            ['file' => UploadedFile::fake()->create('shell.php', 10, 'application/x-php')])
            ->assertSessionHasErrors('file');
    }
}
