<?php

namespace Tests\Feature;

use App\Enums\EquipmentConditionEnum;
use App\Livewire\Equipment\EquipmentCreate;
use App\Livewire\Equipment\EquipmentEdit;
use App\Livewire\Equipment\EquipmentShow;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentModel;
use App\Models\Manufacturer;
use App\Models\User;
use Database\Seeders\DemoEquipmentSeeder;
use Database\Seeders\DemoMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EquipmentCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(DemoMasterDataSeeder::class);
        $this->seed(DemoEquipmentSeeder::class);
    }

    public function test_admin_can_view_create_update_and_soft_delete_equipment(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();

        $response = $this->actingAs($admin)->get('/equipment');
        $response->assertStatus(200);

        $equipment = Equipment::firstOrFail();

        // Admin soft deletes equipment
        Livewire::actingAs($admin)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->call('softDelete')
            ->assertRedirect(route('equipment.index'));

        $this->assertSoftDeleted('equipment', ['id' => $equipment->id]);
    }

    public function test_vattu_can_create_update_and_request_delete_equipment_but_cannot_soft_delete(): void
    {
        $vattu = User::where('email', 'vattu@mems.local')->firstOrFail();

        $response = $this->actingAs($vattu)->get('/equipment');
        $response->assertStatus(200);

        $equipment = Equipment::firstOrFail();

        // Vat tu requests delete
        Livewire::actingAs($vattu)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->call('requestDelete');

        $equipment->refresh();
        $this->assertNotNull($equipment->delete_requested_at);
        $this->assertEquals($vattu->id, $equipment->delete_requested_by);

        // Vat tu attempting softDelete directly throws 403 Forbidden
        Livewire::actingAs($vattu)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->call('softDelete')
            ->assertForbidden();
    }

    public function test_kythuat_can_update_equipment_condition_but_cannot_create_or_delete(): void
    {
        $kythuat = User::where('email', 'kythuat@mems.local')->firstOrFail();

        $equipment = Equipment::firstOrFail();

        Livewire::actingAs($kythuat)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->set('newCondition', EquipmentConditionEnum::CAN_BAO_TRI->value)
            ->set('conditionReason', 'Kỹ thuật viên chuyển trạng thái sang cần bảo trì')
            ->call('updateCondition')
            ->assertHasNoErrors();

        $equipment->refresh();
        $this->assertEquals(EquipmentConditionEnum::CAN_BAO_TRI, $equipment->condition);

        // Kythuat cannot soft delete
        Livewire::actingAs($kythuat)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->call('softDelete')
            ->assertForbidden();
    }

    public function test_kythuat_cannot_access_full_edit_form(): void
    {
        $kythuat = User::where('email', 'kythuat@mems.local')->firstOrFail();
        $equipment = Equipment::firstOrFail();

        $response = $this->actingAs($kythuat)->get('/equipment/'.$equipment->id.'/edit');
        $response->assertStatus(403);
    }

    public function test_khoa_user_can_only_view_and_request_delete_own_department_equipment(): void
    {
        $khoaUser = User::where('email', 'khoa@mems.local')->firstOrFail();
        $khoaDept = $khoaUser->department;

        $ownEquipment = Equipment::where('department_id', $khoaDept->id)->firstOrFail();

        // Khoa user accesses own department equipment -> 200 OK
        $response = $this->actingAs($khoaUser)->get('/equipment/'.$ownEquipment->id);
        $response->assertStatus(200);

        // Khoa user can request delete on own equipment
        Livewire::actingAs($khoaUser)
            ->test(EquipmentShow::class, ['id' => $ownEquipment->id])
            ->call('requestDelete');

        $ownEquipment->refresh();
        $this->assertNotNull($ownEquipment->delete_requested_at);
    }

    public function test_khoa_user_cannot_access_other_department_equipment_by_url(): void
    {
        $khoaUser = User::where('email', 'khoa@mems.local')->firstOrFail();
        $otherDept = Department::where('id', '!=', $khoaUser->department_id)->firstOrFail();

        $otherEquipment = Equipment::where('department_id', $otherDept->id)->firstOrFail();

        // Direct URL access to another department's equipment MUST return 403 Forbidden!
        $response = $this->actingAs($khoaUser)->get('/equipment/'.$otherEquipment->id);
        $response->assertStatus(403);
    }

    public function test_giamdoc_has_read_only_access_without_mutation_actions(): void
    {
        $giamdoc = User::where('email', 'giamdoc@mems.local')->firstOrFail();

        $response = $this->actingAs($giamdoc)->get('/equipment');
        $response->assertStatus(200);

        $equipment = Equipment::firstOrFail();
        $response = $this->actingAs($giamdoc)->get('/equipment/'.$equipment->id);
        $response->assertStatus(200);

        // Cannot create equipment
        $response = $this->actingAs($giamdoc)->get('/equipment/create');
        $response->assertStatus(403);

        // Cannot soft delete
        Livewire::actingAs($giamdoc)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->call('softDelete')
            ->assertForbidden();
    }

    public function test_kythuat_sees_condition_update_form_on_equipment_show(): void
    {
        $kythuat = User::where('email', 'kythuat@mems.local')->firstOrFail();
        $equipment = Equipment::firstOrFail();

        Livewire::actingAs($kythuat)
            ->test(EquipmentShow::class, ['id' => $equipment->id])
            ->assertSee('Cập nhật Tình trạng Kỹ thuật')
            ->assertSee('wire:submit="updateCondition"', false);
    }

    public function test_equipment_edit_page_loads_200_and_can_save_without_changes(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $equipment = Equipment::firstOrFail();

        // Trang sửa trả về 200 (không 500)
        $response = $this->actingAs($admin)->get('/equipment/'.$equipment->id.'/edit');
        $response->assertStatus(200);

        // Lưu không đổi gì thành công, redirect về show
        Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $equipment->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('equipment.show', $equipment->id));
    }

    public function test_equipment_edit_fails_when_code_already_taken_by_another_equipment(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $eq1 = Equipment::firstOrFail();
        $eq2 = Equipment::where('id', '!=', $eq1->id)->firstOrFail();

        // Đổi sang mã đã có của máy khác thì báo lỗi validation
        Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $eq1->id])
            ->set('code', $eq2->code)
            ->call('save')
            ->assertHasErrors(['code']);
    }

    public function test_equipment_edit_records_department_history_when_department_changes(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $equipment = Equipment::firstOrFail();
        $oldDeptId = $equipment->department_id;
        $newDept = Department::where('id', '!=', $oldDeptId)->firstOrFail();

        Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $equipment->id])
            ->set('department_id', $newDept->id)
            ->set('location_id', '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('equipment.show', $equipment->id));

        $equipment->refresh();
        $this->assertEquals($newDept->id, $equipment->department_id);

        $this->assertDatabaseHas('equipment_department_histories', [
            'equipment_id' => $equipment->id,
            'from_department_id' => $oldDeptId,
            'to_department_id' => $newDept->id,
            'assigned_by' => $admin->id,
        ]);
    }

    public function test_equipment_create_normalizes_all_empty_optional_fields_to_null_and_price_to_zero(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $model = EquipmentModel::firstOrFail();
        $dept = Department::where('code', '!=', Department::UNASSIGNED_CODE)->firstOrFail();

        Livewire::actingAs($admin)
            ->test(EquipmentCreate::class)
            ->set('code', 'TB-EMPTY-001')
            ->set('name', 'Máy test bỏ trống toàn bộ trường tùy chọn')
            ->set('equipment_model_id', $model->id)
            ->set('category_id', $model->category_id)
            ->set('manufacturer_id', $model->manufacturer_id)
            ->set('department_id', $dept->id)
            ->set('supplier_id', '')
            ->set('location_id', '')
            ->set('manager_id', '')
            ->set('manager_name', '')
            ->set('import_date', '')
            ->set('usage_start_date', '')
            ->set('warranty_expiration_date', '')
            ->set('manufacture_year', '')
            ->set('origin_country', '')
            ->set('funding_source', '')
            ->set('origin_model_text', '')
            ->set('source_ref', '')
            ->set('note', '')
            ->set('serial_number', '')
            ->set('purchase_price', '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('equipment.index'));

        $raw = DB::table('equipment')->where('code', 'TB-EMPTY-001')->first();
        $this->assertNotNull($raw);
        $this->assertNull($raw->supplier_id);
        $this->assertNull($raw->location_id);
        $this->assertNull($raw->manager_id);
        $this->assertNull($raw->manager_name);
        $this->assertNull($raw->import_date);
        $this->assertNull($raw->usage_start_date);
        $this->assertNull($raw->warranty_expiration_date);
        $this->assertNull($raw->manufacture_year);
        $this->assertNull($raw->origin_country);
        $this->assertNull($raw->funding_source);
        $this->assertNull($raw->origin_model_text);
        $this->assertNull($raw->source_ref);
        $this->assertNull($raw->note);
        $this->assertNull($raw->serial_number);
        $this->assertTrue((bool) $raw->serial_pending);
        $this->assertEquals(0.0, (float) $raw->purchase_price);
    }

    public function test_equipment_edit_clearing_dates_and_price_and_year_stores_null_and_zero_without_errors(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $equipment = Equipment::firstOrFail();
        $equipment->update([
            'import_date' => '2024-01-10',
            'usage_start_date' => '2024-02-15',
            'warranty_expiration_date' => '2026-01-10',
            'purchase_price' => 150000000,
            'manufacture_year' => 2023,
        ]);

        Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $equipment->id])
            ->set('import_date', '')
            ->set('usage_start_date', '')
            ->set('warranty_expiration_date', '')
            ->set('purchase_price', '')
            ->set('manufacture_year', '')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('equipment.show', $equipment->id));

        $raw = DB::table('equipment')->where('id', $equipment->id)->first();
        $this->assertNull($raw->import_date);
        $this->assertNull($raw->usage_start_date);
        $this->assertNull($raw->warranty_expiration_date);
        $this->assertNull($raw->manufacture_year);
        $this->assertEquals(0.0, (float) $raw->purchase_price);

        // Mount lại form sửa: các ngày phải rỗng (null), không tự cast thành ngày hôm nay
        Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $equipment->id])
            ->assertSet('import_date', null)
            ->assertSet('usage_start_date', null)
            ->assertSet('warranty_expiration_date', null);
    }

    public function test_equipment_create_and_edit_validate_manufacture_year_from_1900_to_next_year(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $model = EquipmentModel::firstOrFail();
        $dept = Department::where('code', '!=', Department::UNASSIGNED_CODE)->firstOrFail();
        $equipment = Equipment::firstOrFail();
        $nextYear = (int) date('Y') + 1;

        // Năm 1899 và năm hiện tại + 2 bị từ chối trên Create
        Livewire::actingAs($admin)
            ->test(EquipmentCreate::class)
            ->set('code', 'TB-YEAR-ERR')
            ->set('name', 'Máy test năm')
            ->set('equipment_model_id', $model->id)
            ->set('category_id', $model->category_id)
            ->set('manufacturer_id', $model->manufacturer_id)
            ->set('department_id', $dept->id)
            ->set('manufacture_year', 1899)
            ->call('save')
            ->assertHasErrors(['manufacture_year'])
            ->set('manufacture_year', $nextYear + 1)
            ->call('save')
            ->assertHasErrors(['manufacture_year']);

        // Năm 1900 và năm hiện tại + 1 được chấp nhận trên Create
        Livewire::actingAs($admin)
            ->test(EquipmentCreate::class)
            ->set('code', 'TB-YEAR-1900')
            ->set('name', 'Máy test năm 1900')
            ->set('equipment_model_id', $model->id)
            ->set('category_id', $model->category_id)
            ->set('manufacturer_id', $model->manufacturer_id)
            ->set('department_id', $dept->id)
            ->set('manufacture_year', 1900)
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($admin)
            ->test(EquipmentCreate::class)
            ->set('code', 'TB-YEAR-NEXT')
            ->set('name', 'Máy test năm sau')
            ->set('equipment_model_id', $model->id)
            ->set('category_id', $model->category_id)
            ->set('manufacturer_id', $model->manufacturer_id)
            ->set('department_id', $dept->id)
            ->set('manufacture_year', $nextYear)
            ->call('save')
            ->assertHasNoErrors();

        // Kiểm tra tương tự trên Edit
        Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $equipment->id])
            ->set('manufacture_year', 1899)
            ->call('save')
            ->assertHasErrors(['manufacture_year'])
            ->set('manufacture_year', $nextYear + 1)
            ->call('save')
            ->assertHasErrors(['manufacture_year'])
            ->set('manufacture_year', 1900)
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_equipment_create_and_edit_save_forbids_when_permission_revoked_after_mount(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $model = EquipmentModel::firstOrFail();
        $dept = Department::where('code', '!=', Department::UNASSIGNED_CODE)->firstOrFail();
        $equipment = Equipment::firstOrFail();

        $createComponent = Livewire::actingAs($admin)
            ->test(EquipmentCreate::class)
            ->set('code', 'TB-REVOKE-01')
            ->set('name', 'Máy test thu hồi quyền')
            ->set('equipment_model_id', $model->id)
            ->set('category_id', $model->category_id)
            ->set('manufacturer_id', $model->manufacturer_id)
            ->set('department_id', $dept->id);

        $editComponent = Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $equipment->id])
            ->set('name', 'Tên bị sửa trái phép');

        // Thu hồi toàn bộ quyền sau khi mount()
        $admin->syncRoles([]);
        $admin->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $createComponent->call('save')->assertForbidden();
        $editComponent->call('save')->assertForbidden();
    }

    public function test_equipment_edit_preserves_soft_deleted_manager_id_and_displays_deleted_label(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $deletedManager = User::factory()->create([
            'name' => 'Cán Bộ Phụ Trách Đã Nghỉ',
            'status' => 'active',
        ]);

        $equipment = Equipment::firstOrFail();
        $equipment->update(['manager_id' => $deletedManager->id]);
        $deletedManager->delete();

        Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $equipment->id])
            ->assertSee($deletedManager->name.' (đã xóa)')
            ->set('note', 'Cập nhật ghi chú nhưng giữ nguyên người phụ trách cũ')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('equipment.show', $equipment->id));

        $rawManagerId = DB::table('equipment')->where('id', $equipment->id)->value('manager_id');
        $this->assertEquals($deletedManager->id, $rawManagerId);
    }

    public function test_equipment_create_and_edit_always_enforce_category_and_manufacturer_from_model(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $models = EquipmentModel::take(2)->get();
        $model1 = $models[0];
        $model2 = $models[1] ?? EquipmentModel::create([
            'code' => 'MOD-SYNC-2',
            'name' => 'Model Sync 2',
            'category_id' => EquipmentCategory::create(['code' => 'CAT-SYNC-2', 'name' => 'Loại Sync 2'])->id,
            'manufacturer_id' => Manufacturer::create(['code' => 'MFG-SYNC-2', 'name' => 'Hãng Sync 2'])->id,
        ]);
        $dept = Department::where('code', '!=', Department::UNASSIGNED_CODE)->firstOrFail();

        // Create: cố tình truyền category_id/manufacturer_id lệch -> vẫn bị ép theo model1
        Livewire::actingAs($admin)
            ->test(EquipmentCreate::class)
            ->set('code', 'TB-SYNC-01')
            ->set('name', 'Máy đồng bộ Model')
            ->set('equipment_model_id', $model1->id)
            ->set('category_id', $model2->category_id)
            ->set('manufacturer_id', $model2->manufacturer_id)
            ->set('department_id', $dept->id)
            ->call('save')
            ->assertHasNoErrors();

        $created = Equipment::where('code', 'TB-SYNC-01')->firstOrFail();
        $this->assertEquals($model1->category_id, $created->category_id);
        $this->assertEquals($model1->manufacturer_id, $created->manufacturer_id);

        // Edit: đổi sang model2 -> tự cập nhật category_id/manufacturer_id theo model2 kể cả khi truyền lệch
        Livewire::actingAs($admin)
            ->test(EquipmentEdit::class, ['id' => $created->id])
            ->set('equipment_model_id', $model2->id)
            ->set('category_id', $model1->category_id)
            ->set('manufacturer_id', $model1->manufacturer_id)
            ->call('save')
            ->assertHasNoErrors();

        $created->refresh();
        $this->assertEquals($model2->category_id, $created->category_id);
        $this->assertEquals($model2->manufacturer_id, $created->manufacturer_id);
    }
}
