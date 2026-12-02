<?php

namespace Tests\Feature;

use App\Enums\DocumentStatusEnum;
use App\Enums\DocumentTypeEnum;
use App\Livewire\Reports\DocumentReportIndex;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentDocument;
use App\Models\EquipmentModel;
use App\Models\Manufacturer;
use App\Models\User;
use App\Services\DocumentReportService;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class DocumentReportTest extends TestCase
{
    use RefreshDatabase;

    private Department $deptNoi;

    private Department $deptSan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DepartmentSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->deptNoi = Department::where('code', 'KNOI')->firstOrFail();
        $this->deptSan = Department::where('code', 'KSAN')->firstOrFail();

        $cat = EquipmentCategory::create(['code' => 'CAT-REP', 'name' => 'Loại report']);
        $mfg = Manufacturer::create(['code' => 'MFG-REP', 'name' => 'Hãng report']);
        $model = EquipmentModel::create([
            'code' => 'MOD-REP',
            'name' => 'Model report',
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
        ]);

        Equipment::create([
            'code' => 'TB-REP-NOI',
            'name' => 'Máy Khoa Nội',
            'equipment_model_id' => $model->id,
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
            'department_id' => $this->deptNoi->id,
        ]);

        Equipment::create([
            'code' => 'TB-REP-SAN',
            'name' => 'Máy Khoa Sản',
            'equipment_model_id' => $model->id,
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
            'department_id' => $this->deptSan->id,
        ]);
    }

    public function test_role_based_scoping_for_document_report(): void
    {
        // Khoa Nội user (using_dept role)
        $khoaNoiUser = User::factory()->create([
            'department_id' => $this->deptNoi->id,
            'status' => 'active',
        ]);
        $khoaNoiUser->assignRole('using_dept');

        Livewire::actingAs($khoaNoiUser)
            ->test(DocumentReportIndex::class)
            ->assertSee($this->deptNoi->name)
            ->assertDontSee($this->deptSan->name);

        // Admin user
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        Livewire::actingAs($admin)
            ->test(DocumentReportIndex::class)
            ->assertSee($this->deptNoi->name)
            ->assertSee($this->deptSan->name);
    }

    public function test_excel_export_for_document_report(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        $this->actingAs($admin);

        $component = new DocumentReportIndex;
        $response = $component->exportExcel();

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
    }

    public function test_document_report_excludes_na_from_denominator_includes_unassigned_and_uses_grouped_queries(): void
    {
        $unassignedDept = Department::unassigned();
        $model = EquipmentModel::firstOrFail();

        // Thêm 1 thiết bị ở Khoa Nội và 1 thiết bị ở Chưa phân khoa
        $eqNoi1 = Equipment::where('code', 'TB-REP-NOI')->firstOrFail();
        $eqNoi2 = Equipment::create([
            'code' => 'TB-REP-NOI-2',
            'name' => 'Máy Khoa Nội 2 (Việt Nam - miễn CO)',
            'equipment_model_id' => $model->id,
            'category_id' => $model->category_id,
            'manufacturer_id' => $model->manufacturer_id,
            'department_id' => $this->deptNoi->id,
        ]);
        $eqUnassigned = Equipment::create([
            'code' => 'TB-REP-UNASSIGNED',
            'name' => 'Máy Chưa Phân Khoa',
            'equipment_model_id' => $model->id,
            'category_id' => $model->category_id,
            'manufacturer_id' => $model->manufacturer_id,
            'department_id' => $unassignedDept->id,
        ]);

        // Thiết bị đã xóa mềm không được tính vào báo cáo
        $eqDeleted = Equipment::create([
            'code' => 'TB-REP-DELETED',
            'name' => 'Máy Đã Xóa',
            'equipment_model_id' => $model->id,
            'category_id' => $model->category_id,
            'manufacturer_id' => $model->manufacturer_id,
            'department_id' => $this->deptNoi->id,
        ]);
        EquipmentDocument::create([
            'equipment_id' => $eqDeleted->id,
            'document_type' => DocumentTypeEnum::CO->value,
            'status' => DocumentStatusEnum::CO->value,
        ]);
        $eqDeleted->delete();

        // Khoa Nội: eqNoi1 có CO, eqNoi2 không áp dụng CO => mẫu số CO = 2 - 1 = 1, tử = 1 => 100%
        EquipmentDocument::create([
            'equipment_id' => $eqNoi1->id,
            'document_type' => DocumentTypeEnum::CO->value,
            'status' => DocumentStatusEnum::CO->value,
        ]);
        EquipmentDocument::create([
            'equipment_id' => $eqNoi2->id,
            'document_type' => DocumentTypeEnum::CO->value,
            'status' => DocumentStatusEnum::KHONG_AP_DUNG->value,
        ]);
        // Khoa Sản: eqSan không áp dụng CO => mẫu số = 0, pct = null
        $eqSan = Equipment::where('code', 'TB-REP-SAN')->firstOrFail();
        EquipmentDocument::create([
            'equipment_id' => $eqSan->id,
            'document_type' => DocumentTypeEnum::CO->value,
            'status' => DocumentStatusEnum::KHONG_AP_DUNG->value,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $report = app(DocumentReportService::class)->buildReport(null, includeUnassigned: true);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Chứng minh chỉ dùng truy vấn nhóm (3 query: departments, group equipment, group documents)
        $this->assertLessThanOrEqual(4, count($queries));

        // Tổng thiết bị = 2 (Khoa Nội) + 1 (Khoa Sản) + 1 (Chưa phân khoa) = 4
        $this->assertSame(4, $report['totalEqCount']);

        $byDeptCode = collect($report['reportData'])->keyBy(fn ($r) => $r['department']->code);
        $this->assertTrue($byDeptCode->has(Department::UNASSIGNED_CODE));

        // Kiểm tra Khoa Nội CO: 1/1 (100%)
        $noiCo = $byDeptCode['KNOI']['docs'][DocumentTypeEnum::CO->value];
        $this->assertSame(1, $noiCo['has']);
        $this->assertSame(1, $noiCo['na']);
        $this->assertSame(1, $noiCo['total']);
        $this->assertSame(100.0, $noiCo['pct']);

        // Kiểm tra Khoa Sản CO: mẫu số 0 => pct null
        $sanCo = $byDeptCode['KSAN']['docs'][DocumentTypeEnum::CO->value];
        $this->assertSame(0, $sanCo['total']);
        $this->assertNull($sanCo['pct']);

        // Kiểm tra TỔNG CO: mẫu số = 4 - 2 (na) = 2, tử = 1 => 50%
        $totalCo = $report['totalDocStats'][DocumentTypeEnum::CO->value];
        $this->assertSame(1, $totalCo['has']);
        $this->assertSame(2, $totalCo['na']);
        $this->assertSame(2, $totalCo['total']);
        $this->assertSame(50.0, $totalCo['pct']);
    }

    public function test_document_report_excel_export_permissions_follow_option_2(): void
    {
        // using_dept có khoa: được xuất Excel khoa mình, không thấy Chưa phân khoa
        $khoaUser = User::factory()->create([
            'department_id' => $this->deptNoi->id,
            'status' => 'active',
        ]);
        $khoaUser->assignRole('using_dept');

        Livewire::actingAs($khoaUser)
            ->test(DocumentReportIndex::class)
            ->assertSee('Xuất Báo cáo Excel')
            ->assertDontSee('Chưa phân khoa')
            ->call('exportExcel')
            ->assertFileDownloaded();

        // using_dept không có department_id: ẩn nút và bị 403 khi gọi exportExcel
        $khoaNoDept = User::factory()->create([
            'department_id' => null,
            'status' => 'active',
        ]);
        $khoaNoDept->assignRole('using_dept');

        Livewire::actingAs($khoaNoDept)
            ->test(DocumentReportIndex::class)
            ->assertDontSee('Xuất Báo cáo Excel')
            ->call('exportExcel')
            ->assertForbidden();

        // technician: ẩn nút và bị 403 khi gọi exportExcel
        $tech = User::factory()->create(['status' => 'active']);
        $tech->assignRole('technician');

        Livewire::actingAs($tech)
            ->test(DocumentReportIndex::class)
            ->assertDontSee('Xuất Báo cáo Excel')
            ->call('exportExcel')
            ->assertForbidden();
    }
}
