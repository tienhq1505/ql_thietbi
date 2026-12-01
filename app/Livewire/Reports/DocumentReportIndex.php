<?php

namespace App\Livewire\Reports;

use App\Enums\DocumentStatusEnum;
use App\Enums\DocumentTypeEnum;
use App\Exports\DocumentReportExport;
use App\Livewire\Concerns\AuthorizesLivewireAccess;
use App\Models\Department;
use App\Models\EquipmentDocument;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

class DocumentReportIndex extends Component
{
    use AuthorizesLivewireAccess, AuthorizesRequests;

    public ?int $department_id = null;

    protected function authorizeAccess(): void
    {
        $user = auth()->user();
        if (! $user || ! ($user->hasAnyRole(['admin', 'equipment_dept', 'directorate', 'using_dept']) || $user->can('equipment.view'))) {
            abort(403, 'Bạn không có quyền xem báo cáo tổng hợp hồ sơ thiết bị.');
        }
    }

    public function mount()
    {
        $user = auth()->user();

        // Scope to user's department if using_dept
        if ($user->hasRole('using_dept') && $user->department_id) {
            $this->department_id = $user->department_id;
        }
    }

    public function exportExcel()
    {
        $this->authorizeAccess();

        $user = auth()->user();
        if ($user->hasRole('using_dept')) {
            $scopedDeptId = $user->department_id ?: 0;
        } else {
            $scopedDeptId = $this->department_id;
        }

        return Excel::download(
            new DocumentReportExport($scopedDeptId),
            'bao-cao-tong-hop-ho-so-'.date('Y-m-d').'.xlsx'
        );
    }

    public function render()
    {
        $user = auth()->user();
        $isUsingDept = $user->hasRole('using_dept');
        $isKhoaScope = $isUsingDept && $user->department_id;

        $query = Department::where('code', '!=', Department::UNASSIGNED_CODE)->orderBy('name');

        if ($isUsingDept) {
            if ($user->department_id) {
                $query->where('id', $user->department_id);
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($this->department_id) {
            $query->where('id', $this->department_id);
        }

        $departments = $query->get();

        $docTypes = DocumentTypeEnum::reportable();

        $reportData = [];
        $totalEqCount = 0;
        $totalDocCounts = [];
        foreach ($docTypes as $dt) {
            $totalDocCounts[$dt->value] = 0;
        }

        foreach ($departments as $dept) {
            $eqCount = $dept->equipment()->count();
            $totalEqCount += $eqCount;
            $eqIds = $dept->equipment()->pluck('id')->toArray();

            $rowDocs = [];
            foreach ($docTypes as $dt) {
                $hasCount = 0;
                if (! empty($eqIds)) {
                    $hasCount = EquipmentDocument::whereIn('equipment_id', $eqIds)
                        ->where('document_type', $dt->value)
                        ->where('status', DocumentStatusEnum::CO->value)
                        ->count();
                }
                $totalDocCounts[$dt->value] += $hasCount;
                $pct = $eqCount > 0 ? round(($hasCount / $eqCount) * 100, 1) : 0;
                $rowDocs[$dt->value] = [
                    'has' => $hasCount,
                    'total' => $eqCount,
                    'pct' => $pct,
                ];
            }

            $reportData[] = [
                'department' => $dept,
                'eq_count' => $eqCount,
                'docs' => $rowDocs,
            ];
        }

        $allDepartmentsList = Department::where('code', '!=', Department::UNASSIGNED_CODE)->orderBy('name')->get();

        return view('livewire.reports.document-report-index', [
            'reportData' => $reportData,
            'docTypes' => $docTypes,
            'totalEqCount' => $totalEqCount,
            'totalDocCounts' => $totalDocCounts,
            'allDepartmentsList' => $allDepartmentsList,
            'isKhoaScope' => $isKhoaScope,
        ])->layout('components.layouts.app', ['title' => 'Báo cáo Tổng hợp Hồ sơ Thiết bị - MEMS']);
    }
}
