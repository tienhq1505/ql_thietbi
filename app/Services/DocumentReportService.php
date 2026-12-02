<?php

namespace App\Services;

use App\Enums\DocumentStatusEnum;
use App\Enums\DocumentTypeEnum;
use App\Models\Department;
use App\Models\Equipment;
use Illuminate\Support\Facades\DB;

class DocumentReportService
{
    /**
     * Tính toán báo cáo tổng hợp hồ sơ bằng truy vấn nhóm (GROUP BY), loại trừ thiết bị đã xóa mềm.
     * Mẫu số từng loại hồ sơ = Tổng thiết bị khoa - Số thiết bị có trạng thái "Không áp dụng".
     *
     * @return array{
     *     docTypes: list<DocumentTypeEnum>,
     *     reportData: list<array{department: Department, eq_count: int, docs: array<string, array{has: int, missing: int, unreviewed: int, na: int, total: int, pct: ?float}>}>,
     *     totalEqCount: int,
     *     totalDocStats: array<string, array{has: int, missing: int, unreviewed: int, na: int, total: int, pct: ?float}>
     * }
     */
    public function buildReport(?int $departmentId = null, bool $includeUnassigned = true): array
    {
        $docTypes = DocumentTypeEnum::reportable();
        $docTypeValues = array_map(fn (DocumentTypeEnum $dt) => $dt->value, $docTypes);

        $totalDocStats = [];
        foreach ($docTypes as $dt) {
            $totalDocStats[$dt->value] = [
                'has' => 0,
                'missing' => 0,
                'unreviewed' => 0,
                'na' => 0,
                'total' => 0,
                'pct' => null,
            ];
        }

        if ($departmentId === 0) {
            return [
                'docTypes' => $docTypes,
                'reportData' => [],
                'totalEqCount' => 0,
                'totalDocStats' => $totalDocStats,
            ];
        }

        $deptQuery = Department::query()->orderBy('name');
        if (! $includeUnassigned) {
            $deptQuery->where('code', '!=', Department::UNASSIGNED_CODE);
        }
        if ($departmentId !== null) {
            $deptQuery->where('id', $departmentId);
        }

        $departments = $deptQuery->get();
        if ($departments->isEmpty()) {
            return [
                'docTypes' => $docTypes,
                'reportData' => [],
                'totalEqCount' => 0,
                'totalDocStats' => $totalDocStats,
            ];
        }

        $deptIds = $departments->pluck('id')->all();

        // 1. Tổng số thiết bị theo khoa (Equipment::query() tự động áp dụng SoftDeletes whereNull deleted_at)
        $eqCountsByDept = Equipment::query()
            ->whereIn('department_id', $deptIds)
            ->selectRaw('department_id, COUNT(*) as eq_count')
            ->groupBy('department_id')
            ->pluck('eq_count', 'department_id');

        // 2. Nhóm trạng thái hồ sơ theo (department_id, document_type, status), loại trừ thiết bị đã xóa mềm
        $docGroupedRows = DB::table('equipment_documents')
            ->join('equipment', 'equipment.id', '=', 'equipment_documents.equipment_id')
            ->whereNull('equipment.deleted_at')
            ->whereIn('equipment.department_id', $deptIds)
            ->whereIn('equipment_documents.document_type', $docTypeValues)
            ->selectRaw('equipment.department_id, equipment_documents.document_type, equipment_documents.status, COUNT(*) as cnt')
            ->groupBy('equipment.department_id', 'equipment_documents.document_type', 'equipment_documents.status')
            ->get();

        $matrix = [];
        foreach ($docGroupedRows as $row) {
            $matrix[(int) $row->department_id][$row->document_type][$row->status] = (int) $row->cnt;
        }

        $reportData = [];
        $totalEqCount = 0;

        foreach ($departments as $dept) {
            $eqCount = (int) ($eqCountsByDept[$dept->id] ?? 0);
            $totalEqCount += $eqCount;

            $rowDocs = [];
            foreach ($docTypes as $dt) {
                $dtVal = $dt->value;
                $has = (int) ($matrix[$dept->id][$dtVal][DocumentStatusEnum::CO->value] ?? 0);
                $missing = (int) ($matrix[$dept->id][$dtVal][DocumentStatusEnum::KHONG->value] ?? 0);
                $na = (int) ($matrix[$dept->id][$dtVal][DocumentStatusEnum::KHONG_AP_DUNG->value] ?? 0);
                $unreviewed = max(0, $eqCount - $has - $missing - $na);
                $denominator = max(0, $eqCount - $na);
                $pct = $denominator > 0 ? round(($has / $denominator) * 100, 1) : null;

                $rowDocs[$dtVal] = [
                    'has' => $has,
                    'missing' => $missing,
                    'unreviewed' => $unreviewed,
                    'na' => $na,
                    'total' => $denominator,
                    'pct' => $pct,
                ];

                $totalDocStats[$dtVal]['has'] += $has;
                $totalDocStats[$dtVal]['missing'] += $missing;
                $totalDocStats[$dtVal]['unreviewed'] += $unreviewed;
                $totalDocStats[$dtVal]['na'] += $na;
                $totalDocStats[$dtVal]['total'] += $denominator;
            }

            $reportData[] = [
                'department' => $dept,
                'eq_count' => $eqCount,
                'docs' => $rowDocs,
            ];
        }

        // Dòng tổng: cộng tử và mẫu từng khoa rồi mới chia tỷ lệ
        foreach ($docTypes as $dt) {
            $dtVal = $dt->value;
            $den = $totalDocStats[$dtVal]['total'];
            $totalDocStats[$dtVal]['pct'] = $den > 0
                ? round(($totalDocStats[$dtVal]['has'] / $den) * 100, 1)
                : null;
        }

        return [
            'docTypes' => $docTypes,
            'reportData' => $reportData,
            'totalEqCount' => $totalEqCount,
            'totalDocStats' => $totalDocStats,
        ];
    }
}
