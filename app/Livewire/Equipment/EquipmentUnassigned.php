<?php

namespace App\Livewire\Equipment;

use App\Livewire\Concerns\AuthorizesLivewireAccess;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\EquipmentDepartmentHistory;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class EquipmentUnassigned extends Component
{
    use AuthorizesLivewireAccess, AuthorizesRequests, WithPagination;

    private const ALLOWED_PER_PAGES = [15, 30, 50];

    public string $search = '';

    public array $selectedEquipment = [];

    public bool $selectAll = false;

    public string $target_department_id = '';

    public int $perPage = 15;

    protected $queryString = [
        'search' => ['except' => ''],
    ];

    protected function authorizeAccess(): void
    {
        $user = auth()->user();
        if (! $user || ! ($user->hasRole('admin') || $user->hasRole('equipment_dept') || $user->can('equipment.edit'))) {
            abort(403, 'Bạn không có quyền truy cập trang gán khoa thiết bị chưa phân khoa.');
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
        $this->selectedEquipment = [];
        $this->selectAll = false;
    }

    public function updatingPerPage(): void
    {
        $this->resetPage();
        $this->selectedEquipment = [];
        $this->selectAll = false;
    }

    public function updatingPage(): void
    {
        $this->selectedEquipment = [];
        $this->selectAll = false;
    }

    private function normalizedPerPage(): int
    {
        return in_array((int) $this->perPage, self::ALLOWED_PER_PAGES, true)
            ? (int) $this->perPage
            : 15;
    }

    private function buildUnassignedQuery()
    {
        $unassignedDept = Department::unassigned();
        $query = Equipment::with(['category', 'manufacturer', 'equipmentModel']);

        if ($unassignedDept) {
            $query->where('department_id', $unassignedDept->id);
        } else {
            $query->whereRaw('1 = 0');
        }

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('code', 'like', '%'.$this->search.'%')
                    ->orWhere('name', 'like', '%'.$this->search.'%')
                    ->orWhere('serial_number', 'like', '%'.$this->search.'%')
                    ->orWhereHas('equipmentModel', function ($mq) {
                        $mq->where('name', 'like', '%'.$this->search.'%');
                    });
            });
        }

        return $query;
    }

    public function updatedSelectAll($value)
    {
        if ($value) {
            $currentPageItems = $this->buildUnassignedQuery()
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->paginate($this->normalizedPerPage());

            $this->selectedEquipment = $currentPageItems->getCollection()
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->toArray();
        } else {
            $this->selectedEquipment = [];
        }
    }

    public function assignDepartment()
    {
        $this->authorizeAccess();
        $user = auth()->user();

        $this->validate([
            'target_department_id' => 'required|exists:departments,id',
            'selectedEquipment' => 'required|array|min:1',
        ], [
            'target_department_id.required' => 'Vui lòng chọn Khoa / Phòng cần gán.',
            'target_department_id.exists' => 'Khoa / Phòng được chọn không hợp lệ.',
            'selectedEquipment.required' => 'Vui lòng chọn ít nhất 1 thiết bị.',
            'selectedEquipment.min' => 'Vui lòng chọn ít nhất 1 thiết bị.',
        ]);

        $unassignedDept = Department::unassigned();
        if (! $unassignedDept) {
            session()->flash('error', 'Không tìm thấy khoa Chưa phân khoa trong hệ thống.');

            return;
        }

        if ((int) $this->target_department_id === (int) $unassignedDept->id) {
            $this->addError('target_department_id', 'Vui lòng chọn một khoa phòng làm việc thực tế (khác Chưa phân khoa).');

            return;
        }

        $targetDept = Department::findOrFail($this->target_department_id);
        $selectedIds = array_values(array_unique(array_map('intval', $this->selectedEquipment)));

        // Chỉ nhận thiết bị đang thuộc khoa CHUA-PHAN-KHOA
        $items = Equipment::whereIn('id', $selectedIds)
            ->where('department_id', $unassignedDept->id)
            ->get();

        $count = 0;
        DB::transaction(function () use ($items, $user, $targetDept, &$count) {
            foreach ($items as $equipment) {
                if (! $user->can('update', $equipment)) {
                    continue;
                }

                $fromDeptId = $equipment->department_id;
                $equipment->update([
                    'department_id' => $targetDept->id,
                    'location_id' => null,
                ]);

                EquipmentDepartmentHistory::create([
                    'equipment_id' => $equipment->id,
                    'from_department_id' => $fromDeptId,
                    'to_department_id' => $targetDept->id,
                    'assigned_by' => $user->id,
                    'note' => 'Gán khoa hàng loạt từ danh sách Chưa phân khoa',
                ]);

                $count++;
            }
        });

        $skippedCount = count($selectedIds) - $count;

        $this->selectedEquipment = [];
        $this->selectAll = false;
        $this->resetPage();

        if ($skippedCount > 0) {
            session()->flash('message', "Đã gán thành công khoa \"{$targetDept->name}\" cho {$count} thiết bị (bỏ qua {$skippedCount} thiết bị không hợp lệ hoặc không thuộc Chưa phân khoa).");
        } else {
            session()->flash('message', "Đã gán thành công khoa \"{$targetDept->name}\" cho {$count} thiết bị!");
        }
    }

    public function render()
    {
        $equipmentList = $this->buildUnassignedQuery()
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($this->normalizedPerPage());

        $departments = Department::where('code', '!=', Department::UNASSIGNED_CODE)
            ->orderBy('name')
            ->get();

        return view('livewire.equipment.unassigned', [
            'equipmentList' => $equipmentList,
            'departments' => $departments,
        ])->layout('components.layouts.app', ['title' => 'Thiết bị Chưa phân khoa - MEMS']);
    }
}
