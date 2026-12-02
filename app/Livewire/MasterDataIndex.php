<?php

namespace App\Livewire;

use App\Http\Requests\MasterData\CategoryRequest;
use App\Http\Requests\MasterData\DepartmentRequest;
use App\Http\Requests\MasterData\EquipmentModelRequest;
use App\Http\Requests\MasterData\LocationRequest;
use App\Http\Requests\MasterData\ManufacturerRequest;
use App\Http\Requests\MasterData\SupplierRequest;
use App\Livewire\Concerns\AuthorizesLivewireAccess;
use App\Models\Department;
use App\Models\EquipmentCategory;
use App\Models\EquipmentModel;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Supplier;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component;
use Livewire\WithPagination;

class MasterDataIndex extends Component
{
    use AuthorizesLivewireAccess, AuthorizesRequests, WithPagination;

    public string $activeTab = 'categories';

    public string $search = '';

    // Modal state
    public bool $showModal = false;

    public ?int $editingId = null;

    // Form fields
    public string $code = '';

    public string $name = '';

    public string $short_name = '';

    public string $description = '';

    public string $country = '';

    public string $website = '';

    public string $specs = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $building = '';

    public string $floor = '';

    public string $room = '';

    public string $head_name = '';

    public ?int $category_id = null;

    public ?int $manufacturer_id = null;

    public ?int $department_id = null;

    protected function authorizeAccess(): void
    {
        if (! auth()->user()?->can('master_data.manage')) {
            abort(403, 'Bạn không có quyền quản lý danh mục hệ thống.');
        }
    }

    public function mount()
    {
        $this->authorizeAccess();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedActiveTab()
    {
        $this->resetForm();
        $this->resetPage();
    }

    public function resetForm()
    {
        $this->reset([
            'showModal', 'editingId', 'code', 'name', 'short_name',
            'description', 'country', 'website', 'specs', 'phone',
            'email', 'address', 'building', 'floor', 'room',
            'head_name', 'category_id', 'manufacturer_id', 'department_id',
        ]);
        $this->resetValidation();
    }

    public function openCreateModal()
    {
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEditModal(int $id)
    {
        $this->resetForm();
        $this->editingId = $id;

        switch ($this->activeTab) {
            case 'categories':
                $cat = EquipmentCategory::findOrFail($id);
                $this->code = $cat->code;
                $this->name = $cat->name;
                $this->description = $cat->description ?? '';
                break;
            case 'manufacturers':
                $mfg = Manufacturer::findOrFail($id);
                $this->code = $mfg->code;
                $this->name = $mfg->name;
                $this->country = $mfg->country ?? '';
                $this->website = $mfg->website ?? '';
                break;
            case 'models':
                $mod = EquipmentModel::findOrFail($id);
                $this->code = $mod->code;
                $this->name = $mod->name;
                $this->category_id = $mod->category_id;
                $this->manufacturer_id = $mod->manufacturer_id;
                $this->specs = $mod->specs ?? '';
                break;
            case 'suppliers':
                $sup = Supplier::findOrFail($id);
                $this->code = $sup->code;
                $this->name = $sup->name;
                $this->phone = $sup->phone ?? '';
                $this->email = $sup->email ?? '';
                $this->address = $sup->address ?? '';
                break;
            case 'locations':
                $loc = Location::findOrFail($id);
                $this->code = $loc->code;
                $this->name = $loc->name;
                $this->department_id = $loc->department_id;
                $this->building = $loc->building ?? '';
                $this->floor = $loc->floor ?? '';
                $this->room = $loc->room ?? '';
                break;
            case 'departments':
                $dept = Department::findOrFail($id);
                if ($dept->code === Department::UNASSIGNED_CODE) {
                    session()->flash('error', 'Không thể sửa khoa Chưa phân khoa hệ thống.');

                    return;
                }
                $this->code = $dept->code;
                $this->name = $dept->name;
                $this->short_name = $dept->short_name ?? '';
                $this->phone = $dept->phone ?? '';
                $this->head_name = $dept->head_name ?? '';
                break;
        }

        $this->showModal = true;
    }

    public function save()
    {
        $this->authorizeAccess();

        switch ($this->activeTab) {
            case 'categories':
                $req = new CategoryRequest;
                $rules = $this->applyUniqueIgnore($req->rules(), 'equipment_categories');
                $validated = $this->validate($rules, $req->messages());

                EquipmentCategory::updateOrCreate(['id' => $this->editingId], $validated);
                session()->flash('message', $this->editingId ? 'Cập nhật loại thiết bị thành công.' : 'Thêm mới loại thiết bị thành công.');
                break;

            case 'manufacturers':
                $req = new ManufacturerRequest;
                $rules = $this->applyUniqueIgnore($req->rules(), 'manufacturers');
                $validated = $this->validate($rules, $req->messages());

                Manufacturer::updateOrCreate(['id' => $this->editingId], $validated);
                session()->flash('message', $this->editingId ? 'Cập nhật hãng sản xuất thành công.' : 'Thêm mới hãng sản xuất thành công.');
                break;

            case 'models':
                $req = new EquipmentModelRequest;
                $rules = $this->applyUniqueIgnore($req->rules(), 'equipment_models');
                $validated = $this->validate($rules, $req->messages());

                if ($this->editingId) {
                    $existingModel = EquipmentModel::findOrFail($this->editingId);
                    $catChanged = (int) $existingModel->category_id !== (int) $validated['category_id'];
                    $mfgChanged = (int) $existingModel->manufacturer_id !== (int) $validated['manufacturer_id'];

                    if (($catChanged || $mfgChanged) && $existingModel->equipment()->exists()) {
                        if ($catChanged) {
                            $this->addError('category_id', 'Không thể đổi loại thiết bị của Model vì còn thiết bị đang sử dụng Model này.');
                        }
                        if ($mfgChanged) {
                            $this->addError('manufacturer_id', 'Không thể đổi hãng sản xuất của Model vì còn thiết bị đang sử dụng Model này.');
                        }

                        return;
                    }
                }

                EquipmentModel::updateOrCreate(['id' => $this->editingId], $validated);
                session()->flash('message', $this->editingId ? 'Cập nhật Model thành công.' : 'Thêm mới Model thành công.');
                break;

            case 'suppliers':
                $req = new SupplierRequest;
                $rules = $this->applyUniqueIgnore($req->rules(), 'suppliers');
                $validated = $this->validate($rules, $req->messages());

                Supplier::updateOrCreate(['id' => $this->editingId], $validated);
                session()->flash('message', $this->editingId ? 'Cập nhật nhà cung cấp thành công.' : 'Thêm mới nhà cung cấp thành công.');
                break;

            case 'locations':
                $req = new LocationRequest;
                $rules = $this->applyUniqueIgnore($req->rules(), 'locations');
                $validated = $this->validate($rules, $req->messages());

                if ($this->editingId) {
                    $existingLocation = Location::findOrFail($this->editingId);
                    if ((int) $existingLocation->department_id !== (int) $validated['department_id'] && $existingLocation->equipment()->exists()) {
                        $this->addError('department_id', 'Không thể đổi khoa/phòng của vị trí này vì còn thiết bị đang sử dụng.');

                        return;
                    }
                }

                Location::updateOrCreate(['id' => $this->editingId], $validated);
                session()->flash('message', $this->editingId ? 'Cập nhật vị trí thành công.' : 'Thêm mới vị trí thành công.');
                break;

            case 'departments':
                if ($this->editingId) {
                    $existingDept = Department::find($this->editingId);
                    if ($existingDept && $existingDept->code === Department::UNASSIGNED_CODE) {
                        session()->flash('error', 'Không thể chỉnh sửa khoa Chưa phân khoa hệ thống.');
                        $this->resetForm();

                        return;
                    }
                }
                $req = new DepartmentRequest;
                $rules = $this->applyUniqueIgnore($req->rules(), 'departments');
                $validated = $this->validate($rules, $req->messages());

                Department::updateOrCreate(['id' => $this->editingId], $validated);
                session()->flash('message', $this->editingId ? 'Cập nhật khoa/phòng thành công.' : 'Thêm mới khoa/phòng thành công.');
                break;
        }

        $this->resetForm();
    }

    public function delete(int $id)
    {
        $this->authorizeAccess();

        switch ($this->activeTab) {
            case 'categories':
                $cat = EquipmentCategory::findOrFail($id);
                if ($cat->equipment()->exists() || $cat->equipmentModels()->exists()) {
                    session()->flash('error', 'Không thể xóa loại thiết bị này vì còn thiết bị hoặc model tham chiếu!');

                    return;
                }
                $cat->delete();
                session()->flash('message', 'Đã xóa mềm loại thiết bị thành công.');
                break;

            case 'manufacturers':
                $mfg = Manufacturer::findOrFail($id);
                if ($mfg->equipment()->exists() || $mfg->equipmentModels()->exists()) {
                    session()->flash('error', 'Không thể xóa hãng sản xuất này vì còn thiết bị hoặc model tham chiếu!');

                    return;
                }
                $mfg->delete();
                session()->flash('message', 'Đã xóa mềm hãng sản xuất thành công.');
                break;

            case 'models':
                $mod = EquipmentModel::findOrFail($id);
                if ($mod->equipment()->exists()) {
                    session()->flash('error', 'Không thể xóa Model này vì còn thiết bị tham chiếu!');

                    return;
                }
                $mod->delete();
                session()->flash('message', 'Đã xóa mềm Model thành công.');
                break;

            case 'suppliers':
                $sup = Supplier::findOrFail($id);
                if ($sup->equipment()->exists()) {
                    session()->flash('error', 'Không thể xóa nhà cung cấp này vì còn thiết bị tham chiếu!');

                    return;
                }
                $sup->delete();
                session()->flash('message', 'Đã xóa mềm nhà cung cấp thành công.');
                break;

            case 'locations':
                $loc = Location::findOrFail($id);
                if ($loc->equipment()->exists()) {
                    session()->flash('error', 'Không thể xóa vị trí này vì còn thiết bị tham chiếu!');

                    return;
                }
                $loc->delete();
                session()->flash('message', 'Đã xóa mềm vị trí thành công.');
                break;

            case 'departments':
                $dept = Department::findOrFail($id);
                if ($dept->code === Department::UNASSIGNED_CODE) {
                    session()->flash('error', 'Không thể xóa khoa Chưa phân khoa hệ thống!');

                    return;
                }
                if (
                    $dept->equipment()->exists()
                    || $dept->users()->withTrashed()->exists()
                    || $dept->locations()->exists()
                    || $dept->inventorySessions()->exists()
                    || $dept->fromDepartmentHistories()->exists()
                    || $dept->toDepartmentHistories()->exists()
                ) {
                    session()->flash('error', 'Không thể xóa khoa/phòng này vì còn thiết bị, vị trí, người dùng, kỳ kiểm kê hoặc lịch sử điều chuyển tham chiếu!');

                    return;
                }
                $dept->delete();
                session()->flash('message', 'Đã xóa mềm khoa/phòng thành công.');
                break;
        }
    }

    /**
     * Thay thế rule unique cho cột chỉ định khi đang chỉnh sửa bản ghi (không phụ thuộc chỉ số mảng).
     */
    private function applyUniqueIgnore(array $rules, string $table, string $column = 'code'): array
    {
        if (! $this->editingId || ! isset($rules[$column])) {
            return $rules;
        }

        $rules[$column] = array_map(function ($rule) use ($table, $column) {
            if ($rule instanceof Unique || (is_string($rule) && str_starts_with($rule, 'unique:'))) {
                return Rule::unique($table, $column)->ignore($this->editingId);
            }

            return $rule;
        }, (array) $rules[$column]);

        return $rules;
    }

    private function buildActiveTabQuery()
    {
        $search = trim($this->search);

        $query = match ($this->activeTab) {
            'categories' => EquipmentCategory::withCount(['equipment', 'equipmentModels']),
            'manufacturers' => Manufacturer::withCount(['equipment', 'equipmentModels']),
            'models' => EquipmentModel::with(['category', 'manufacturer'])->withCount('equipment'),
            'suppliers' => Supplier::withCount('equipment'),
            'locations' => Location::with('department')->withCount('equipment'),
            'departments' => Department::withCount(['equipment', 'users', 'locations']),
            default => EquipmentCategory::withCount(['equipment', 'equipmentModels']),
        };

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        return $query->orderByDesc('id');
    }

    public function render()
    {
        $tabCounts = [
            'categories' => EquipmentCategory::count(),
            'manufacturers' => Manufacturer::count(),
            'models' => EquipmentModel::count(),
            'suppliers' => Supplier::count(),
            'locations' => Location::count(),
            'departments' => Department::count(),
        ];

        $items = $this->buildActiveTabQuery()->paginate(15);

        // Nếu xóa hết mục ở trang cuối, tự động lùi về trang trước
        if ($items->isEmpty() && $items->currentPage() > 1) {
            $this->setPage(max(1, $items->lastPage()));
            $items = $this->buildActiveTabQuery()->paginate(15);
        }

        $modalCategories = $this->showModal && $this->activeTab === 'models'
            ? EquipmentCategory::orderBy('name')->get()
            : collect();
        $modalManufacturers = $this->showModal && $this->activeTab === 'models'
            ? Manufacturer::orderBy('name')->get()
            : collect();
        $modalDepartments = $this->showModal && $this->activeTab === 'locations'
            ? Department::orderBy('name')->get()
            : collect();

        return view('livewire.master-data-index', [
            'items' => $items,
            'tabCounts' => $tabCounts,
            'categories' => $modalCategories,
            'manufacturers' => $modalManufacturers,
            'departments' => $modalDepartments,
        ])->layout('components.layouts.app', ['title' => 'Quản lý Danh mục Hệ thống - MEMS']);
    }
}
