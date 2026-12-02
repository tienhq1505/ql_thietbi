<?php

namespace App\Services;

use App\Enums\InventoryItemResultEnum;
use App\Models\InventoryItem;
use App\Models\InventorySession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

class InventoryReportService
{
    /**
     * Check whether the given user has permission to access inventory session reports.
     * Aborts with 403 if not authorized.
     */
    public function authorizeAccess(User $user, InventorySession $session): void
    {
        if ($user->hasRole('directorate') || ! $user->can('inventory.manage')) {
            abort(403, 'Bạn không có quyền truy cập báo cáo kiểm kê.');
        }

        if ($user->hasRole('using_dept')) {
            if (! $user->department_id || ! $session->department_id || (int) $session->department_id !== (int) $user->department_id) {
                abort(403, 'Bạn không có quyền truy cập kỳ kiểm kê của khoa khác.');
            }
        }
    }

    /**
     * Apply department scope filter for using_dept users.
     *
     * Sử dụng COALESCE(system_department_id, equipment.department_id) để giữ nguyên thiết bị
     * thuộc khoa lúc chụp snapshot kể cả khi bị điều chuyển giữa kỳ, đồng thời ẩn mục THỪA của khoa khác
     * và giữ các mục không có equipment_id (equipment_id IS NULL).
     */
    public function applyDepartmentScope(Builder|Relation $query, User $user): Builder|Relation
    {
        if ($user->hasRole('using_dept')) {
            if (! $user->department_id) {
                return $query->whereRaw('1 = 0');
            }

            $deptId = (int) $user->department_id;
            $query->where(function ($q) use ($deptId) {
                $q->whereNull('inventory_items.equipment_id')
                    ->orWhereRaw(
                        'COALESCE(inventory_items.system_department_id, (SELECT department_id FROM equipment WHERE equipment.id = inventory_items.equipment_id)) = ?',
                        [$deptId]
                    );
            });
        }

        return $query;
    }

    /**
     * Calculate reconciliation statistics for a session in a single grouped query, scoped by user permissions.
     *
     * @return array{total: int, matched: int, wrong_location: int, missing: int, excess: int, broken: int, untested: int, checked_total: int, progress_pct: float}
     */
    public function calculateStats(InventorySession $session, User $user): array
    {
        $baseQuery = $this->applyDepartmentScope(
            InventoryItem::query()->where('inventory_session_id', $session->id),
            $user
        );

        $khop = InventoryItemResultEnum::KHOP->value;
        $saiViTri = InventoryItemResultEnum::SAI_VI_TRI->value;
        $thieu = InventoryItemResultEnum::THIEU->value;
        $thua = InventoryItemResultEnum::THUA->value;
        $hong = InventoryItemResultEnum::HONG->value;

        $row = $baseQuery->selectRaw(
            'COALESCE(SUM(CASE WHEN result IS NULL OR result != ? THEN 1 ELSE 0 END), 0) as planned_total,
             COALESCE(SUM(CASE WHEN result = ? THEN 1 ELSE 0 END), 0) as matched_count,
             COALESCE(SUM(CASE WHEN result = ? THEN 1 ELSE 0 END), 0) as wrong_location_count,
             COALESCE(SUM(CASE WHEN result = ? THEN 1 ELSE 0 END), 0) as missing_count,
             COALESCE(SUM(CASE WHEN result = ? THEN 1 ELSE 0 END), 0) as excess_count,
             COALESCE(SUM(CASE WHEN is_broken = 1 OR result = ? THEN 1 ELSE 0 END), 0) as broken_count,
             COALESCE(SUM(CASE WHEN result IS NULL THEN 1 ELSE 0 END), 0) as untested_count,
             COALESCE(SUM(CASE WHEN result IN (?, ?, ?) THEN 1 ELSE 0 END), 0) as checked_count',
            [$thua, $khop, $saiViTri, $thieu, $thua, $hong, $khop, $saiViTri, $hong]
        )->first();

        $total = (int) ($row->planned_total ?? 0);
        $matched = (int) ($row->matched_count ?? 0);
        $wrongLocation = (int) ($row->wrong_location_count ?? 0);
        $missing = (int) ($row->missing_count ?? 0);
        $excess = (int) ($row->excess_count ?? 0);
        $broken = (int) ($row->broken_count ?? 0);
        $untested = (int) ($row->untested_count ?? 0);
        $checkedTotal = (int) ($row->checked_count ?? 0);
        $progressPct = $total > 0 ? round(($checkedTotal / $total) * 100, 1) : 0;

        return [
            'total' => $total,
            'matched' => $matched,
            'wrong_location' => $wrongLocation,
            'missing' => $missing,
            'excess' => $excess,
            'broken' => $broken,
            'untested' => $untested,
            'checked_total' => $checkedTotal,
            'progress_pct' => $progressPct,
        ];
    }

    /**
     * Get discrepancy items (thiếu, thừa, sai vị trí, hỏng) filtered by department scope.
     */
    public function getDiscrepancyItems(InventorySession $session, User $user): Collection
    {
        $query = InventoryItem::with([
            'equipment.equipmentModel',
            'equipment.category',
            'systemDepartment',
            'systemLocation',
            'checker',
        ])
            ->where('inventory_session_id', $session->id)
            ->where(function ($q) {
                $q->whereIn('result', [
                    InventoryItemResultEnum::THIEU->value,
                    InventoryItemResultEnum::THUA->value,
                    InventoryItemResultEnum::HONG->value,
                    InventoryItemResultEnum::SAI_VI_TRI->value,
                ])->orWhere('is_broken', true);
            });

        $this->applyDepartmentScope($query, $user);

        return $query->orderBy('result')->orderBy('id')->get();
    }
}
