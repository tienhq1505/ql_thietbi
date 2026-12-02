<?php

namespace App\Livewire\Reports;

use App\Exports\DocumentReportExport;
use App\Livewire\Concerns\AuthorizesLivewireAccess;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\User;
use App\Services\DocumentReportService;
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

    protected function canExportExcel(User $user): bool
    {
        return $user->can('export', Equipment::class)
            || ($user->hasRole('using_dept') && (bool) $user->department_id);
    }

    public function mount(): void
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
        if (! $this->canExportExcel($user)) {
            abort(403, 'Bạn không có quyền xuất báo cáo Excel.');
        }

        $isUsingDept = $user->hasRole('using_dept');
        $scopedDeptId = $isUsingDept ? ($user->department_id ?: 0) : $this->department_id;

        return Excel::download(
            new DocumentReportExport($scopedDeptId, includeUnassigned: ! $isUsingDept),
            'bao-cao-tong-hop-ho-so-'.date('Y-m-d').'.xlsx'
        );
    }

    public function render()
    {
        $user = auth()->user();
        $isUsingDept = $user->hasRole('using_dept');
        $isKhoaScope = $isUsingDept && $user->department_id;
        $scopedDeptId = $isUsingDept ? ($user->department_id ?: 0) : $this->department_id;

        $report = app(DocumentReportService::class)
            ->buildReport($scopedDeptId, includeUnassigned: ! $isUsingDept);

        $allDepartmentsList = $isUsingDept
            ? collect()
            : Department::orderBy('name')->get();

        return view('livewire.reports.document-report-index', [
            'reportData' => $report['reportData'],
            'docTypes' => $report['docTypes'],
            'totalEqCount' => $report['totalEqCount'],
            'totalDocStats' => $report['totalDocStats'],
            'allDepartmentsList' => $allDepartmentsList,
            'isKhoaScope' => $isKhoaScope,
            'canExport' => $this->canExportExcel($user),
        ])->layout('components.layouts.app', ['title' => 'Báo cáo Tổng hợp Hồ sơ Thiết bị - MEMS']);
    }
}
