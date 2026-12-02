<?php

namespace Tests\Feature;

use App\Enums\InventorySessionStatusEnum;
use App\Http\Middleware\CheckDepartmentScope;
use App\Livewire\Auth\Login;
use App\Livewire\Equipment\EquipmentImport;
use App\Livewire\Equipment\EquipmentIndex;
use App\Livewire\Inventory\InventoryShow;
use App\Livewire\MasterDataIndex;
use App\Livewire\Reports\DocumentReportIndex;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentModel;
use App\Models\InventorySession;
use App\Models\Manufacturer;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DepartmentSeeder::class);
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UserSeeder::class);
    }

    public function test_login_page_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_login_screen(): void
    {
        Livewire::test('auth.login')
            ->set('email', 'admin@mems.local')
            ->set('password', 'password')
            ->call('login')
            ->assertRedirect('/dashboard');

        $this->assertAuthenticated();
    }

    public function test_users_cannot_authenticate_with_invalid_password(): void
    {
        Livewire::test('auth.login')
            ->set('email', 'admin@mems.local')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::where('email', 'admin@mems.local')->first();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/login');
    }

    public function test_demo_users_and_roles_are_seeded_correctly(): void
    {
        $admin = User::where('email', 'admin@mems.local')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->hasRole('admin'));

        $vattu = User::where('email', 'vattu@mems.local')->first();
        $this->assertNotNull($vattu);
        $this->assertTrue($vattu->hasRole('equipment_dept'));

        $khoa = User::where('email', 'khoa@mems.local')->first();
        $this->assertNotNull($khoa);
        $this->assertTrue($khoa->hasRole('using_dept'));
        $this->assertNotNull($khoa->department_id);
    }

    public function test_department_scope_middleware_restricts_using_dept_without_department(): void
    {
        $khoaUserWithoutDept = User::factory()->create([
            'department_id' => null,
            'status' => 'active',
        ]);
        $khoaUserWithoutDept->assignRole('using_dept');

        $response = $this->actingAs($khoaUserWithoutDept)->get('/dashboard');

        $response->assertStatus(403);
    }

    public function test_login_rate_limiting_blocks_after_5_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            Livewire::test('auth.login')
                ->set('email', 'admin@mems.local')
                ->set('password', 'wrong-password')
                ->call('login');
        }

        // Attempt #6 must fail with throttle rate limit error
        Livewire::test('auth.login')
            ->set('email', 'admin@mems.local')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors(['email']);
    }

    public function test_check_department_scope_is_persistent_livewire_middleware_and_blocks_locked_user_on_livewire_update(): void
    {
        $persistent = Livewire::getPersistentMiddleware();
        $this->assertContains(CheckDepartmentScope::class, $persistent);

        $user = User::where('email', 'vattu@mems.local')->firstOrFail();

        // Lấy snapshot thật từ trang /equipment khi user đang active
        $pageHtml = $this->actingAs($user)->get('/equipment')->assertStatus(200)->getContent();
        preg_match('/wire:snapshot="([^"]+)"/', $pageHtml, $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $snapshot = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');

        // Khóa tài khoản sau khi trang đã mở
        $user->update(['status' => 'locked']);

        $updateUri = route('default-livewire.update');
        $response = $this->actingAs($user)
            ->withHeader('X-Livewire', 'true')
            ->postJson($updateUri, [
                'components' => [
                    [
                        'snapshot' => $snapshot,
                        'updates' => [],
                        'calls' => [],
                    ],
                ],
            ]);

        $response->assertStatus(401);
        $this->assertGuest();
    }

    public function test_login_normalizes_uppercase_email_and_rate_limits_by_ip(): void
    {
        // Đăng nhập bằng email viết hoa thành công
        Livewire::test(Login::class)
            ->set('email', '  ADMIN@MEMS.LOCAL  ')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect('/dashboard');

        $this->post('/logout');

        // Thử sai theo ngưỡng IP rate limit (mặc định 20 lần) với các email khác nhau
        $ipLimit = (int) config('mems.login_ip_rate_limit', 20);
        for ($i = 0; $i < $ipLimit; $i++) {
            Livewire::test(Login::class)
                ->set('email', "wrong{$i}@mems.local")
                ->set('password', 'wrong-password')
                ->call('login');
        }

        // Lần thứ 21 với email khác vẫn bị chặn bởi rate limit theo IP
        Livewire::test(Login::class)
            ->set('email', 'another-email@mems.local')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors(['email']);
    }

    public function test_demo_accounts_panel_and_fill_respect_mems_demo_mode_config(): void
    {
        config(['mems.demo_mode' => false]);

        $this->get('/login')
            ->assertStatus(200)
            ->assertDontSee('Chọn tài khoản Demo');

        Livewire::test(Login::class)
            ->call('fillDemoAccount', 'admin@mems.local')
            ->assertSet('email', '')
            ->assertSet('password', '');

        config(['mems.demo_mode' => true]);

        $this->get('/login')
            ->assertStatus(200)
            ->assertSee('Chọn tài khoản Demo');

        Livewire::test(Login::class)
            ->call('fillDemoAccount', 'admin@mems.local')
            ->assertSet('email', 'admin@mems.local')
            ->assertSet('password', 'password');
    }

    public function test_using_dept_without_department_id_gets_empty_results_in_equipment_and_document_reports(): void
    {
        $dept = Department::firstOrFail();
        $cat = EquipmentCategory::create(['code' => 'CAT-FAILCLOSED', 'name' => 'Loại FailClosed']);
        $mfg = Manufacturer::create(['code' => 'MFG-FAILCLOSED', 'name' => 'Hãng FailClosed']);
        $model = EquipmentModel::create([
            'code' => 'MOD-FAILCLOSED',
            'name' => 'Model FailClosed',
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
        ]);

        Equipment::create([
            'code' => 'TB-FAILCLOSED-01',
            'name' => 'Thiết bị kiểm tra fail-closed',
            'equipment_model_id' => $model->id,
            'category_id' => $cat->id,
            'manufacturer_id' => $mfg->id,
            'department_id' => $dept->id,
        ]);

        $usingDeptNoDept = User::factory()->create([
            'department_id' => null,
            'status' => 'active',
        ]);
        $usingDeptNoDept->assignRole('using_dept');

        $this->actingAs($usingDeptNoDept);

        // EquipmentIndex::buildFilteredQuery() phải trả về rỗng
        $indexComponent = new EquipmentIndex;
        $this->assertSame(0, $indexComponent->buildFilteredQuery()->count());

        // DocumentReportIndex::render() phải trả về 0 khoa, exportExcel() bị chặn 403 khi thiếu department_id
        Livewire::actingAs($usingDeptNoDept)
            ->test(DocumentReportIndex::class)
            ->assertViewHas('reportData', fn ($data) => count($data) === 0)
            ->call('exportExcel')
            ->assertForbidden();
    }

    public function test_livewire_hydrate_and_actions_forbid_when_permissions_are_revoked_after_mount(): void
    {
        $admin = User::where('email', 'admin@mems.local')->firstOrFail();
        $dept = Department::firstOrFail();
        $session = InventorySession::create([
            'name' => 'Kỳ kiểm kê test hydrate',
            'department_id' => $dept->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'status' => InventorySessionStatusEnum::IN_PROGRESS,
            'created_by' => $admin->id,
        ]);

        $masterDataComp = Livewire::actingAs($admin)->test(MasterDataIndex::class);
        $inventoryShowComp = Livewire::actingAs($admin)->test(InventoryShow::class, ['session' => $session]);
        $importComp = Livewire::actingAs($admin)->test(EquipmentImport::class);
        $docReportComp = Livewire::actingAs($admin)->test(DocumentReportIndex::class);

        // Thu hồi toàn bộ quyền sau khi mount()
        $admin->syncRoles([]);
        $admin->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $masterDataComp->call('save')->assertForbidden();
        $inventoryShowComp->call('completeSession')->assertForbidden();
        $importComp->call('confirmImport')->assertForbidden();
        $docReportComp->call('exportExcel')->assertForbidden();
    }
}
