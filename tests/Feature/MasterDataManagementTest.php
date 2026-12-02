<?php

namespace Tests\Feature;

use App\Livewire\MasterDataIndex;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentDepartmentHistory;
use App\Models\EquipmentModel;
use App\Models\InventorySession;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MasterDataManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DepartmentSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_user_without_permission_cannot_access_master_data_page(): void
    {
        $usingDeptUser = User::factory()->create(['status' => 'active']);
        $usingDeptUser->assignRole('using_dept');

        $this->actingAs($usingDeptUser)
            ->get(route('master-data.index'))
            ->assertStatus(403);
    }

    public function test_user_with_master_data_manage_permission_can_access(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get(route('master-data.index'))
            ->assertStatus(200)
            ->assertSee('Quản lý Danh mục Hệ thống');
    }

    public function test_create_and_edit_category(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'categories')
            ->set('code', 'CAT-NEW')
            ->set('name', 'Loại mới test')
            ->set('description', 'Mô tả test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('equipment_categories', [
            'code' => 'CAT-NEW',
            'name' => 'Loại mới test',
        ]);
    }

    public function test_delete_category_is_blocked_when_referenced(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        $cat = EquipmentCategory::create(['code' => 'CAT-REF', 'name' => 'Loại có tham chiếu']);
        $mfg = Manufacturer::create(['code' => 'MFG-REF', 'name' => 'Hãng test']);
        EquipmentModel::create([
            'code' => 'MOD-REF',
            'name' => 'Model tham chiếu',
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
        ]);

        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'categories')
            ->call('delete', $cat->id)
            ->assertSee('Không thể xóa loại thiết bị này');

        // Check category is NOT soft-deleted
        $this->assertNull($cat->fresh()->deleted_at);
    }

    public function test_cannot_create_category_with_code_of_soft_deleted_record(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        $cat = EquipmentCategory::create(['code' => 'CAT-TO-DELETE', 'name' => 'Loại sắp xóa']);
        $cat->delete();
        $this->assertSoftDeleted('equipment_categories', ['id' => $cat->id]);

        // Tạo lại với cùng mã phải bị chặn bởi validate, không throw 500
        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'categories')
            ->set('code', 'CAT-TO-DELETE')
            ->set('name', 'Loại mới trùng mã đã xóa')
            ->call('save')
            ->assertHasErrors(['code']);
    }

    public function test_cannot_edit_or_delete_chua_phan_khoa_department(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        $dept = Department::where('code', 'CHUA-PHAN-KHOA')->firstOrFail();

        // Chặn mở sửa
        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'departments')
            ->call('openEditModal', $dept->id)
            ->assertSee('Không thể sửa khoa Chưa phân khoa hệ thống');

        // Chặn xóa
        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'departments')
            ->call('delete', $dept->id)
            ->assertSee('Không thể xóa khoa Chưa phân khoa hệ thống');

        $this->assertNull($dept->fresh()->deleted_at);

        // Chặn lưu sửa
        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'departments')
            ->set('editingId', $dept->id)
            ->set('code', 'CHUA-PHAN-KHOA')
            ->set('name', 'Đổi tên')
            ->call('save')
            ->assertSee('Không thể chỉnh sửa khoa Chưa phân khoa hệ thống');
    }

    public function test_blocks_changing_location_department_when_equipment_references_it(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        $deptA = Department::where('code', 'KNOI')->firstOrFail();
        $deptB = Department::where('code', 'KSAN')->firstOrFail();

        $cat = EquipmentCategory::create(['code' => 'CAT-LOC', 'name' => 'Loại Loc']);
        $mfg = Manufacturer::create(['code' => 'MFG-LOC', 'name' => 'Hãng Loc']);
        $mod = EquipmentModel::create([
            'code' => 'MOD-LOC',
            'name' => 'Model Loc',
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
        ]);
        $loc = Location::create(['code' => 'LOC-A1', 'name' => 'Phòng A1', 'department_id' => $deptA->id]);

        Equipment::create([
            'code' => 'TB-LOC-BLOCK',
            'name' => 'Máy ở phòng A1',
            'equipment_model_id' => $mod->id,
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
            'department_id' => $deptA->id,
            'location_id' => $loc->id,
        ]);

        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'locations')
            ->call('openEditModal', $loc->id)
            ->set('department_id', $deptB->id)
            ->call('save')
            ->assertHasErrors(['department_id']);

        $this->assertEquals($deptA->id, $loc->fresh()->department_id);
    }

    public function test_blocks_deleting_department_with_inventory_sessions_histories_or_soft_deleted_users(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        // 1. Khoa có kỳ kiểm kê
        $deptSession = Department::create(['code' => 'K-SESS', 'name' => 'Khoa Có Kiểm Kê']);
        InventorySession::create([
            'name' => 'Kỳ test xóa khoa',
            'department_id' => $deptSession->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'created_by' => $admin->id,
        ]);

        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'departments')
            ->call('delete', $deptSession->id);
        $this->assertNull($deptSession->fresh()->deleted_at);

        // 2. Khoa có lịch sử chuyển khoa
        $deptHistory = Department::create(['code' => 'K-HIST', 'name' => 'Khoa Có Lịch Sử']);
        $cat = EquipmentCategory::create(['code' => 'CAT-H', 'name' => 'Loại H']);
        $mfg = Manufacturer::create(['code' => 'MFG-H', 'name' => 'Hãng H']);
        $mod = EquipmentModel::create(['code' => 'MOD-H', 'name' => 'Model H', 'category_id' => $cat->id, 'manufacturer_id' => $mfg->id]);
        $eq = Equipment::create([
            'code' => 'TB-HIST-1',
            'name' => 'Máy chuyển khoa',
            'equipment_model_id' => $mod->id,
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
            'department_id' => Department::where('code', 'KNOI')->firstOrFail()->id,
        ]);
        EquipmentDepartmentHistory::create([
            'equipment_id' => $eq->id,
            'from_department_id' => $deptHistory->id,
            'to_department_id' => $eq->department_id,
            'assigned_by' => $admin->id,
        ]);

        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'departments')
            ->call('delete', $deptHistory->id);
        $this->assertNull($deptHistory->fresh()->deleted_at);

        // 3. Khoa có user đã xóa mềm
        $deptUser = Department::create(['code' => 'K-USER', 'name' => 'Khoa Có User Xóa Mềm']);
        $u = User::factory()->create(['department_id' => $deptUser->id]);
        $u->delete();

        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'departments')
            ->call('delete', $deptUser->id);
        $this->assertNull($deptUser->fresh()->deleted_at);
    }

    public function test_blocks_changing_model_category_or_manufacturer_when_equipment_uses_it(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        $cat1 = EquipmentCategory::create(['code' => 'CAT-M1', 'name' => 'Loại M1']);
        $cat2 = EquipmentCategory::create(['code' => 'CAT-M2', 'name' => 'Loại M2']);
        $mfg1 = Manufacturer::create(['code' => 'MFG-M1', 'name' => 'Hãng M1']);
        $mfg2 = Manufacturer::create(['code' => 'MFG-M2', 'name' => 'Hãng M2']);

        $mod = EquipmentModel::create([
            'code' => 'MOD-LOCK',
            'name' => 'Model Khóa',
            'category_id' => $cat1->id,
            'manufacturer_id' => $mfg1->id,
        ]);

        Equipment::create([
            'code' => 'TB-MOD-LOCK',
            'name' => 'Máy dùng Model Khóa',
            'equipment_model_id' => $mod->id,
            'category_id' => $cat1->id,
            'manufacturer_id' => $mfg1->id,
            'department_id' => Department::where('code', 'KNOI')->firstOrFail()->id,
        ]);

        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'models')
            ->call('openEditModal', $mod->id)
            ->set('category_id', $cat2->id)
            ->set('manufacturer_id', $mfg2->id)
            ->call('save')
            ->assertHasErrors(['category_id', 'manufacturer_id']);

        $mod->refresh();
        $this->assertEquals($cat1->id, $mod->category_id);
        $this->assertEquals($mfg1->id, $mod->manufacturer_id);
    }

    public function test_master_data_server_search_pagination_and_steps_back_when_last_item_deleted(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        // Tạo 16 loại thiết bị -> 2 trang (15 + 1)
        $createdIds = [];
        for ($i = 1; $i <= 16; $i++) {
            $cat = EquipmentCategory::create([
                'code' => sprintf('CAT-P-%02d', $i),
                'name' => $i === 1 ? 'Đặc Biệt Tìm Kiếm' : "Loại Phân Trang {$i}",
            ]);
            $createdIds[] = $cat->id;
        }

        // Tìm kiếm phía server
        Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'categories')
            ->set('search', 'Đặc Biệt Tìm Kiếm')
            ->assertSee('CAT-P-01')
            ->assertDontSee('CAT-P-16');

        // Xóa item duy nhất trên trang 2 (id nhỏ nhất vì orderByDesc('id')) -> tự lùi về trang 1
        $comp = Livewire::actingAs($admin)
            ->test(MasterDataIndex::class)
            ->set('activeTab', 'categories')
            ->call('setPage', 2)
            ->call('delete', $createdIds[0]);

        $this->assertEquals(1, $comp->viewData('items')->currentPage());
    }
}
