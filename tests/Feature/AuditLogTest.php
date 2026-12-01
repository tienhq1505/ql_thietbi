<?php

namespace Tests\Feature;

use App\Enums\EquipmentConditionEnum;
use App\Enums\InventoryItemResultEnum;
use App\Enums\InventorySessionStatusEnum;
use App\Exports\InventoryDiscrepancyExport;
use App\Livewire\AuditLogs\AuditLogIndex;
use App\Livewire\Equipment\EquipmentShow;
use App\Livewire\Profile\ChangePassword;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentModel;
use App\Models\ImportBatch;
use App\Models\InventoryItem;
use App\Models\InventorySession;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DemoEquipmentSeeder;
use Database\Seeders\DemoMasterDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_access_audit_logs(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();

        $response = $this->actingAs($admin)->get('/audit-logs');
        $response->assertStatus(200);
        $response->assertSee('Nhật Ký Hệ Thống (Audit Log)');
    }

    public function test_equipment_dept_can_access_audit_logs(): void
    {
        $vattu = User::where('email', 'vattu@mems.local')->firstOrFail();

        $response = $this->actingAs($vattu)->get('/audit-logs');
        $response->assertStatus(200);
    }

    public function test_directorate_can_access_audit_logs(): void
    {
        $giamdoc = User::where('email', 'giamdoc@mems.local')->firstOrFail();

        $response = $this->actingAs($giamdoc)->get('/audit-logs');
        $response->assertStatus(200);
    }

    public function test_technician_cannot_access_audit_logs(): void
    {
        $kythuat = User::where('email', 'kythuat@mems.local')->firstOrFail();

        $response = $this->actingAs($kythuat)->get('/audit-logs');
        $response->assertStatus(403);
    }

    public function test_using_dept_cannot_access_audit_logs(): void
    {
        $khoa = User::where('email', 'khoa@mems.local')->firstOrFail();

        $response = $this->actingAs($khoa)->get('/audit-logs');
        $response->assertStatus(403);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/audit-logs');
        $response->assertRedirect('/login');
    }

    public function test_audit_log_model_throws_exception_on_update(): void
    {
        $log = AuditLog::create([
            'action' => 'created',
            'auditable_type' => User::class,
            'auditable_id' => 1,
            'new_values' => ['name' => 'Test'],
            'created_at' => now(),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit logs are append-only and cannot be updated.');

        $log->update(['action' => 'updated']);
    }

    public function test_audit_log_model_throws_exception_on_delete(): void
    {
        $log = AuditLog::create([
            'action' => 'created',
            'auditable_type' => User::class,
            'auditable_id' => 1,
            'new_values' => ['name' => 'Test'],
            'created_at' => now(),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Audit logs are append-only and cannot be deleted.');

        $log->delete();
    }

    public function test_sqlite_trigger_prevents_raw_sql_update(): void
    {
        $log = AuditLog::create([
            'action' => 'created',
            'auditable_type' => User::class,
            'auditable_id' => 1,
            'new_values' => ['name' => 'Trigger Test'],
            'created_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::statement("UPDATE audit_logs SET action = 'tampered' WHERE id = {$log->id}");
    }

    public function test_sqlite_trigger_prevents_raw_sql_delete(): void
    {
        $log = AuditLog::create([
            'action' => 'created',
            'auditable_type' => User::class,
            'auditable_id' => 1,
            'new_values' => ['name' => 'Delete Test'],
            'created_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::statement("DELETE FROM audit_logs WHERE id = {$log->id}");
    }

    public function test_observer_records_creation_and_never_stores_passwords_or_tokens(): void
    {
        $user = User::create([
            'name' => 'Audit Test User',
            'email' => 'audit_test@example.com',
            'password' => bcrypt('SuperSecret123!'),
            'remember_token' => 'random_token_string',
        ]);

        $log = AuditLog::where('auditable_type', User::class)
            ->where('auditable_id', $user->id)
            ->where('action', 'created')
            ->first();

        $this->assertNotNull($log, 'Audit log was not created for new user');
        $this->assertIsArray($log->new_values);
        $this->assertEquals('Audit Test User', $log->new_values['name']);
        $this->assertEquals('audit_test@example.com', $log->new_values['email']);

        // Check strict security: password & remember_token must never exist
        $this->assertArrayNotHasKey('password', $log->new_values);
        $this->assertArrayNotHasKey('remember_token', $log->new_values);
        $this->assertNull($log->old_values);
    }

    public function test_observer_records_equipment_update_and_delete(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $this->actingAs($admin);

        $department = Department::first();
        $category = EquipmentCategory::create(['name' => 'Máy theo dõi', 'code' => 'MTD-'.uniqid()]);
        $mfg = Manufacturer::create(['name' => 'Philips', 'code' => 'PHI-'.uniqid()]);
        $supplier = Supplier::create(['name' => 'Công ty Y tế ABC', 'code' => 'SUP-'.uniqid()]);
        $model = EquipmentModel::create([
            'name' => 'IntelliVue MX450',
            'code' => 'MOD-'.uniqid(),
            'category_id' => $category->id,
            'manufacturer_id' => $mfg->id,
        ]);
        $location = Location::create(['name' => 'Phòng Hồi sức', 'code' => 'LOC-'.uniqid(), 'department_id' => $department->id]);

        $equipment = Equipment::create([
            'name' => 'Máy theo dõi bệnh nhân MX450',
            'code' => 'TB-MTD-001',
            'serial_number' => 'SN-123456',
            'category_id' => $category->id,
            'manufacturer_id' => $mfg->id,
            'equipment_model_id' => $model->id,
            'department_id' => $department->id,
            'location_id' => $location->id,
            'supplier_id' => $supplier->id,
            'status' => 'dang_su_dung',
            'condition' => 'dang_hoat_dong',
        ]);

        // Check created log
        $createLog = AuditLog::where('auditable_type', Equipment::class)
            ->where('auditable_id', $equipment->id)
            ->where('action', 'created')
            ->first();
        $this->assertNotNull($createLog);
        $this->assertEquals($admin->id, $createLog->user_id);

        // Update equipment
        $equipment->update([
            'serial_number' => 'SN-999999',
        ]);

        $updateLog = AuditLog::where('auditable_type', Equipment::class)
            ->where('auditable_id', $equipment->id)
            ->where('action', 'updated')
            ->first();
        $this->assertNotNull($updateLog);
        $this->assertEquals('SN-123456', $updateLog->old_values['serial_number']);
        $this->assertEquals('SN-999999', $updateLog->new_values['serial_number']);

        // Delete equipment
        $equipmentId = $equipment->id;
        $equipment->delete();

        $deleteLog = AuditLog::where('auditable_type', Equipment::class)
            ->where('auditable_id', $equipmentId)
            ->where('action', 'deleted')
            ->first();
        $this->assertNotNull($deleteLog);
        $this->assertEquals('TB-MTD-001', $deleteLog->old_values['code']);
    }

    public function test_livewire_audit_logs_component_renders_and_filters(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();

        $log1 = AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'created',
            'auditable_type' => User::class,
            'auditable_id' => 1,
            'new_values' => ['name' => 'Livewire User Test'],
            'created_at' => now(),
        ]);

        $log2 = AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'deleted',
            'auditable_type' => Department::class,
            'auditable_id' => 99,
            'old_values' => ['name' => 'Khoa Test Delete'],
            'created_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test(AuditLogIndex::class)
            ->assertStatus(200)
            ->set('action', 'created')
            ->set('auditable_type', User::class)
            ->call('viewDetails', $log1->id)
            ->assertSee('Livewire User Test')
            ->call('closeModal')
            ->call('resetFilters')
            ->call('viewDetails', $log2->id)
            ->assertSee('Khoa Test Delete');
    }

    public function test_artisan_db_backup_command(): void
    {
        $realBackupDir = storage_path('app/backups');
        $beforeRealBackups = File::isDirectory($realBackupDir)
            ? array_map(fn ($f) => $f->getFilename(), File::files($realBackupDir))
            : [];

        $tempRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mems_backup_test_'.uniqid('', true);
        $fakeSourceDb = $tempRoot.DIRECTORY_SEPARATOR.'source.sqlite';
        $tempBackupDir = $tempRoot.DIRECTORY_SEPARATOR.'backups';

        try {
            File::ensureDirectoryExists($tempRoot);
            File::put($fakeSourceDb, 'fake-sqlite-content-for-test');

            // Chạy backup với --source và --path trỏ tới thư mục tạm
            $this->artisan('db:backup', [
                '--keep' => 2,
                '--source' => $fakeSourceDb,
                '--path' => $tempBackupDir,
            ])
                ->assertExitCode(0)
                ->expectsOutputToContain('Đã tạo bản sao lưu thành công');

            $this->assertTrue(File::isDirectory($tempBackupDir));
            $backupFiles = File::files($tempBackupDir);
            $this->assertCount(1, $backupFiles);
            $this->assertStringStartsWith('database_backup_', $backupFiles[0]->getFilename());

            // Kiểm tra báo lỗi rõ khi --source không tồn tại
            $this->artisan('db:backup', [
                '--source' => $tempRoot.DIRECTORY_SEPARATOR.'missing.sqlite',
                '--path' => $tempBackupDir,
            ])->assertExitCode(1);

            // Đảm bảo thư mục storage/app/backups thật không bị thay đổi
            $afterRealBackups = File::isDirectory($realBackupDir)
                ? array_map(fn ($f) => $f->getFilename(), File::files($realBackupDir))
                : [];
            $this->assertSame($beforeRealBackups, $afterRealBackups);
        } finally {
            File::deleteDirectory($tempRoot);
        }
    }

    public function test_soft_deleted_user_name_is_preserved_in_audit_logs_and_condition_history(): void
    {
        $this->seed(DemoMasterDataSeeder::class);
        $this->seed(DemoEquipmentSeeder::class);

        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $userA = User::factory()->create([
            'name' => 'Kỹ Thuật Viên Đã Nghỉ',
            'email' => 'ktv.deleted@mems.local',
            'status' => 'active',
        ]);
        $userA->assignRole('technician');

        $equipment = Equipment::firstOrFail();

        Livewire::actingAs($userA)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->set('newCondition', EquipmentConditionEnum::CAN_BAO_TRI->value)
            ->set('conditionReason', 'Kiểm tra bảo toàn tên sau khi xóa mềm')
            ->call('updateCondition')
            ->assertHasNoErrors();

        $log = AuditLog::where('user_id', $userA->id)->latest('id')->firstOrFail();

        // Xóa mềm user A
        $userA->delete();
        $this->assertSoftDeleted('users', ['id' => $userA->id]);

        // Mở AuditLogIndex: thấy tên A trong bộ lọc "(đã xóa)", trong bảng và trong modal chi tiết
        Livewire::actingAs($admin)
            ->test(AuditLogIndex::class)
            ->assertSee($userA->name.' (đã xóa)')
            ->assertSee($userA->name)
            ->call('viewDetails', $log->id)
            ->assertSee($userA->name.' ('.$userA->email.')');

        // Mở trang chi tiết thiết bị: vẫn thấy tên user A ở lịch sử tình trạng
        Livewire::actingAs($admin)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->assertSee($userA->name);
    }

    public function test_soft_deleted_user_does_not_break_inventory_import_batches_and_exports(): void
    {
        $this->seed(DemoMasterDataSeeder::class);
        $this->seed(DemoEquipmentSeeder::class);

        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $userA = User::factory()->create([
            'name' => 'Nhân Viên Kiểm Kê Cũ',
            'email' => 'kiemke.deleted@mems.local',
            'status' => 'active',
        ]);
        $userA->assignRole('equipment_dept');

        $equipment = Equipment::firstOrFail();

        $batch = ImportBatch::create([
            'file_name' => 'test_deleted_user.xlsx',
            'imported_by' => $userA->id,
            'total_rows' => 1,
            'success_rows' => 1,
            'failed_rows' => 0,
            'error_details' => [],
            'status' => 'completed',
        ]);

        $session = InventorySession::create([
            'name' => 'Kỳ kiểm kê bảo toàn user',
            'department_id' => $equipment->department_id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'status' => InventorySessionStatusEnum::IN_PROGRESS,
            'created_by' => $userA->id,
        ]);

        InventoryItem::create([
            'inventory_session_id' => $session->id,
            'equipment_id' => $equipment->id,
            'scanned_code' => $equipment->code,
            'system_department_id' => $equipment->department_id,
            'system_location_id' => $equipment->location_id,
            'result' => InventoryItemResultEnum::THIEU,
            'checked_by' => $userA->id,
            'checked_at' => now(),
        ]);

        // Xóa mềm user A
        $userA->delete();

        $this->actingAs($admin)->get('/import-batches')->assertStatus(200)->assertSee($userA->name);
        $this->actingAs($admin)->get('/inventory')->assertStatus(200)->assertSee($userA->name);
        $this->actingAs($admin)->get('/inventory/'.$session->id)->assertStatus(200)->assertSee($userA->name);
        $this->actingAs($admin)->get('/inventory/'.$session->id.'/report')->assertStatus(200)->assertSee($userA->name);
        $this->actingAs($admin)->get('/inventory/'.$session->id.'/export-pdf')->assertStatus(200);
        $this->actingAs($admin)->get('/inventory/'.$session->id.'/export-excel')->assertStatus(200);

        $exportRows = (new InventoryDiscrepancyExport($session, $admin))->collection();
        $this->assertCount(1, $exportRows);
        $this->assertSame($userA->name, $exportRows->first()['checker']);
    }

    public function test_user_changing_own_password_records_single_audit_log_without_exposing_password_or_hash(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
            'status' => 'active',
        ]);
        $user->assignRole('using_dept');

        $beforeCount = AuditLog::where('auditable_type', User::class)
            ->where('auditable_id', $user->id)
            ->count();

        Livewire::actingAs($user)
            ->test(ChangePassword::class)
            ->set('current_password', 'OldPassword123!')
            ->set('password', 'NewPassword456!')
            ->set('password_confirmation', 'NewPassword456!')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $afterLogs = AuditLog::where('auditable_type', User::class)
            ->where('auditable_id', $user->id)
            ->orderByDesc('id')
            ->get();

        // Đảm bảo chỉ phát sinh đúng 1 bản ghi mới
        $this->assertCount($beforeCount + 1, $afterLogs);

        $latestLog = $afterLogs->first();
        $this->assertEquals($user->id, $latestLog->user_id);
        $this->assertEquals('updated', $latestLog->action);
        $this->assertEquals(['password' => 'Đã thay đổi mật khẩu'], $latestLog->new_values);

        $serializedOld = json_encode($latestLog->old_values);
        $serializedNew = json_encode($latestLog->new_values);
        $freshHash = $user->fresh()->password;

        $this->assertStringNotContainsString('OldPassword123!', $serializedOld.$serializedNew);
        $this->assertStringNotContainsString('NewPassword456!', $serializedOld.$serializedNew);
        $this->assertStringNotContainsString($freshHash, $serializedOld.$serializedNew);
    }
}
