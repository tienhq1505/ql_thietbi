<?php

namespace App\Livewire\Inventory;

use App\Enums\EquipmentConditionEnum;
use App\Enums\InventoryItemResultEnum;
use App\Enums\InventorySessionStatusEnum;
use App\Livewire\Concerns\AuthorizesLivewireAccess;
use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\InventoryItem;
use App\Models\InventorySession;
use App\Services\EquipmentConditionService;
use App\Services\InventoryReportService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class InventoryShow extends Component
{
    use AuthorizesLivewireAccess, AuthorizesRequests, WithPagination;

    public InventorySession $session;

    // Scan & Manual input state
    public string $manualCode = '';

    public string $actualLocation = '';

    public string $scanNote = '';

    public ?string $scanSuccessMessage = null;

    public ?string $scanWarningMessage = null;

    public ?string $scanErrorMessage = null;

    // Mark broken modal
    public bool $showBrokenModal = false;

    public ?int $selectedItemIdForBroken = null;

    public string $brokenReason = '';

    public string $brokenNote = '';

    // Filters for items table
    public string $searchItem = '';

    public string $resultFilter = '';

    protected function authorizeAccess(): void
    {
        $user = auth()->user();

        if (! $user || $user->hasRole('directorate') || ! $user->can('inventory.manage')) {
            abort(403, 'Bạn không có quyền truy cập tính năng Kiểm kê.');
        }

        if ($user->hasRole('using_dept') && ! $user->department_id) {
            abort(403, 'Tài khoản khoa sử dụng chưa được gán khoa.');
        }

        // Check department scope for using_dept when session is initialized
        if (isset($this->session) && $user->hasRole('using_dept')) {
            if (! $this->session->department_id || (int) $this->session->department_id !== (int) $user->department_id) {
                abort(403, 'Bạn không có quyền truy cập kỳ kiểm kê của khoa khác.');
            }
        }
    }

    public function mount(InventorySession|int $session): void
    {
        if (is_int($session)) {
            $this->session = InventorySession::with(['department', 'creator'])->findOrFail($session);
        } else {
            $this->session = $session->loadMissing(['department', 'creator']);
        }

        $this->authorizeAccess();
    }

    public function updatedSearchItem(): void
    {
        $this->resetPage();
    }

    public function updatedResultFilter(): void
    {
        $this->resetPage();
    }

    /**
     * Entry point for camera scanner
     */
    public function handleScannedCode(string $code): void
    {
        $this->processCode($code);
    }

    /**
     * Entry point for manual text input
     */
    public function submitManualCode(): void
    {
        $this->processCode($this->manualCode);
    }

    /**
     * Clear all scan status messages
     */
    protected function clearScanMessages(): void
    {
        $this->scanSuccessMessage = null;
        $this->scanWarningMessage = null;
        $this->scanErrorMessage = null;
    }

    /**
     * Tách mã thiết bị từ chuỗi quét được (hỗ trợ cả đường dẫn .../q/{code} lẫn mã thô)
     */
    protected function extractEquipmentCode(string $input): string
    {
        $input = trim($input);

        // Kiểm tra nếu là URL dạng .../q/{code}
        if (preg_match('~/q/([^/?#]+)~i', $input, $matches)) {
            return rawurldecode($matches[1]);
        }

        return $input;
    }

    /**
     * Process scanned/entered equipment code
     */
    protected function processCode(string $code): void
    {
        $this->clearScanMessages();
        $code = $this->extractEquipmentCode($code);

        if (empty($code)) {
            return;
        }

        // Server-side check: completed session cannot be edited
        if ($this->session->isCompleted()) {
            abort(403, 'Kỳ kiểm kê đã được chốt hoàn tất, không thể quét hoặc sửa đổi dữ liệu.');
        }

        $equipment = Equipment::where('code', $code)->first();

        // 1. Code does not exist in system
        if (! $equipment) {
            $this->scanErrorMessage = "Mã thiết bị '{$code}' không tồn tại trong hệ thống!";
            session()->flash('scan_error', $this->scanErrorMessage);

            return;
        }

        // 2. EquipmentPolicy view check
        if (! auth()->user()->can('view', $equipment)) {
            $this->scanErrorMessage = 'Mã không thuộc phạm vi kiểm kê của bạn.';
            session()->flash('scan_error', $this->scanErrorMessage);

            return;
        }

        // 3. Check if equipment is already in the inventory session
        $existingItem = InventoryItem::with('systemLocation')
            ->where('inventory_session_id', $this->session->id)
            ->where('equipment_id', $equipment->id)
            ->first();

        if ($existingItem) {
            // Check duplicate scan
            if ($existingItem->result !== null) {
                $this->scanWarningMessage = "Thiết bị '{$equipment->name}' ({$equipment->code}) đã được kiểm trước đó với kết quả: {$existingItem->result->label()}.";
                session()->flash('scan_warning', $this->scanWarningMessage);

                return;
            }

            $actualLoc = trim($this->actualLocation);
            $sysLoc = trim((string) ($existingItem->systemLocation?->name ?? ''));
            $isWrongLocation = $actualLoc !== ''
                && $sysLoc !== ''
                && $this->normalizeLocationText($actualLoc) !== $this->normalizeLocationText($sysLoc);

            $result = $isWrongLocation
                ? InventoryItemResultEnum::SAI_VI_TRI
                : InventoryItemResultEnum::KHOP;

            $existingItem->update([
                'result' => $result,
                'actual_location' => $actualLoc !== '' ? $actualLoc : null,
                'note' => $this->scanNote ?: null,
                'checked_by' => auth()->id(),
                'checked_at' => now(),
            ]);

            if ($isWrongLocation) {
                $this->scanWarningMessage = "⚠ Đã ghi nhận SAI VỊ TRÍ thiết bị: {$equipment->name} ({$equipment->code}) — Sổ sách: {$sysLoc}, Thực tế: {$actualLoc}";
                session()->flash('scan_warning', $this->scanWarningMessage);
            } else {
                $this->scanSuccessMessage = "✓ Đã xác nhận KHỚP thiết bị: {$equipment->name} ({$equipment->code})";
                session()->flash('scan_success', $this->scanSuccessMessage);
            }
            $this->reset(['manualCode', 'actualLocation', 'scanNote']);

            return;
        }

        // 4. Equipment not in this session list -> Excess item (THỪA)
        try {
            InventoryItem::create([
                'inventory_session_id' => $this->session->id,
                'equipment_id' => $equipment->id,
                'scanned_code' => $equipment->code,
                'system_department_id' => $equipment->department_id,
                'system_location_id' => $equipment->location_id,
                'actual_location' => trim($this->actualLocation) ?: null,
                'result' => InventoryItemResultEnum::THUA,
                'note' => $this->scanNote ?: 'Thiết bị thừa / ngoài danh mục kế hoạch kiểm kê',
                'checked_by' => auth()->id(),
                'checked_at' => now(),
            ]);

            $this->scanWarningMessage = "Đã ghi nhận thiết bị THỪA: {$equipment->name} ({$equipment->code})";
            session()->flash('scan_warning', $this->scanWarningMessage);
            $this->reset(['manualCode', 'actualLocation', 'scanNote']);
        } catch (QueryException $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'UNIQUE constraint failed') || str_contains($msg, 'Duplicate entry')) {
                $this->scanWarningMessage = "Thiết bị '{$equipment->name}' ({$equipment->code}) đã tồn tại trong đợt kiểm kê này.";
                session()->flash('scan_warning', $this->scanWarningMessage);

                return;
            }

            throw $e;
        }
    }

    /**
     * Chuẩn hóa tên vị trí để so sánh: gom khoảng trắng thừa, bỏ dấu và đưa về chữ thường.
     */
    protected function normalizeLocationText(string $value): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($value)) ?? trim($value);
        $replaced = str_replace(['đ', 'Đ'], ['d', 'd'], $collapsed);

        return mb_strtolower(Str::ascii($replaced));
    }

    /**
     * Open modal to mark item as broken
     */
    public function openBrokenModal(int $itemId): void
    {
        if ($this->session->isCompleted()) {
            abort(403, 'Kỳ kiểm kê đã được chốt hoàn tất, không thể sửa đổi.');
        }

        $item = $this->session->items()->with('equipment')->findOrFail($itemId);
        if ($item->equipment && ! auth()->user()->can('view', $item->equipment)) {
            abort(403, 'Bạn không có quyền thao tác trên thiết bị này.');
        }

        $this->selectedItemIdForBroken = $item->id;
        $this->brokenReason = 'Hỏng hóc phát hiện qua kiểm kê ngày '.now()->format('d/m/Y');
        $this->brokenNote = '';
        $this->showBrokenModal = true;
    }

    public function closeBrokenModal(): void
    {
        $this->showBrokenModal = false;
        $this->selectedItemIdForBroken = null;
        $this->brokenReason = '';
        $this->brokenNote = '';
    }

    /**
     * Confirm marking equipment as broken
     */
    public function confirmMarkBroken(EquipmentConditionService $conditionService): void
    {
        if ($this->session->isCompleted()) {
            abort(403, 'Kỳ kiểm kê đã được chốt hoàn tất, không thể sửa đổi.');
        }

        $this->validate([
            'brokenReason' => 'required|string|max:255',
            'brokenNote' => 'nullable|string|max:1000',
        ], [
            'brokenReason.required' => 'Vui lòng nhập mô tả tình trạng hỏng.',
        ]);

        $item = $this->session->items()->with('equipment')->findOrFail($this->selectedItemIdForBroken);
        $equipment = $item->equipment;

        if ($equipment && ! auth()->user()->can('view', $equipment)) {
            abort(403, 'Bạn không có quyền thao tác trên thiết bị này.');
        }

        $user = auth()->user();
        $canUpdateCondition = $equipment && $user->can('updateCondition', $equipment);
        $noteText = $this->brokenReason.($this->brokenNote ? ' (Ghi chú: '.$this->brokenNote.')' : '');

        DB::transaction(function () use ($item, $equipment, $canUpdateCondition, $conditionService, $user, $noteText) {
            // Giữ nguyên result nếu đã có (VD: thua, khop, sai_vi_tri); chỉ gán HONG nếu chưa kiểm (null)
            $item->update([
                'result' => $item->result ?? InventoryItemResultEnum::HONG,
                'is_broken' => true,
                'note' => $noteText,
                'checked_by' => $user->id,
                'checked_at' => now(),
            ]);

            if ($canUpdateCondition) {
                $conditionService->updateCondition(
                    $equipment,
                    EquipmentConditionEnum::HONG,
                    $this->brokenReason,
                    $this->brokenNote,
                    $user
                );
            }
        });

        $this->clearScanMessages();
        if ($canUpdateCondition) {
            $this->scanSuccessMessage = "Đã đánh dấu HỎNG thiết bị: {$item->equipment?->name} ({$item->scanned_code})";
            session()->flash('scan_success', $this->scanSuccessMessage);
        } else {
            $this->scanWarningMessage = "Đã ghi nhận trên biên bản; tình trạng máy chưa đổi, cần kỹ thuật viên xác nhận ({$item->scanned_code}).";
            session()->flash('scan_warning', $this->scanWarningMessage);
        }
        $this->closeBrokenModal();
    }

    /**
     * Hoàn tác kết quả kiểm kê của một mục khi kỳ còn đang mở.
     */
    public function revertItem(int $itemId): void
    {
        if ($this->session->isCompleted()) {
            abort(403, 'Kỳ kiểm kê đã được chốt hoàn tất, không thể hoàn tác.');
        }

        $user = auth()->user();
        if (! $user || ! $user->can('inventory.manage')) {
            abort(403, 'Bạn không có quyền hoàn tác kết quả kiểm kê.');
        }

        $item = $this->session->items()->with('equipment')->findOrFail($itemId);

        if ($item->equipment && ! $user->can('view', $item->equipment)) {
            abort(403, 'Bạn không có quyền thao tác trên thiết bị này.');
        }

        $wasBroken = $item->isBroken();
        $code = $item->scanned_code ?: ($item->equipment?->code ?? '');

        if ($item->result === InventoryItemResultEnum::THUA) {
            $item->delete();
        } else {
            $item->update([
                'result' => null,
                'is_broken' => false,
                'actual_location' => null,
                'note' => null,
                'checked_by' => null,
                'checked_at' => null,
            ]);
        }

        $this->clearScanMessages();
        if ($wasBroken) {
            $this->scanWarningMessage = "Đã hoàn tác mục kiểm kê ({$code}). Lưu ý: tình trạng thiết bị không bị thay đổi.";
            session()->flash('scan_warning', $this->scanWarningMessage);
        } else {
            $this->scanSuccessMessage = "Đã hoàn tác kết quả kiểm kê cho thiết bị ({$code}).";
            session()->flash('scan_success', $this->scanSuccessMessage);
        }
    }

    /**
     * Complete and close the inventory session
     */
    public function completeSession(): void
    {
        $user = auth()->user();

        // 1. Technician cannot complete session
        if ($user->hasRole('technician')) {
            abort(403, 'Kỹ thuật viên không có quyền chốt kỳ kiểm kê.');
        }

        // 2. Using dept can only complete their own department session
        if ($user->hasRole('using_dept')) {
            if (! $user->department_id || ! $this->session->department_id || (int) $this->session->department_id !== (int) $user->department_id) {
                abort(403, 'Khoa sử dụng không có quyền chốt kỳ kiểm kê của khoa khác.');
            }
        }

        // 3. Directorate has no permission
        if ($user->hasRole('directorate')) {
            abort(403, 'Ban Giám đốc không có quyền chốt kỳ kiểm kê.');
        }

        if ($this->session->isCompleted()) {
            return;
        }

        DB::transaction(function () use ($user) {
            // Chuyển toàn bộ các mục chưa kiểm (result IS NULL) thành THIẾU
            $missingCount = InventoryItem::where('inventory_session_id', $this->session->id)
                ->whereNull('result')
                ->update([
                    'result' => InventoryItemResultEnum::THIEU->value,
                ]);

            $this->session->update([
                'status' => InventorySessionStatusEnum::COMPLETED,
                'completed_at' => now(),
            ]);

            if ($missingCount > 0) {
                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'updated',
                    'auditable_type' => InventorySession::class,
                    'auditable_id' => $this->session->id,
                    'old_values' => ['untested_items' => $missingCount],
                    'new_values' => ['marked_missing_on_complete' => $missingCount],
                    'ip_address' => request()?->ip(),
                    'created_at' => now(),
                ]);
            }
        });

        $this->session->refresh();
        session()->flash('message', 'Đã chốt kỳ kiểm kê thành công. Mọi thiết bị chưa kiểm đếm đã được tự động chuyển thành THIẾU.');
    }

    public function render()
    {
        $user = auth()->user();
        $query = InventoryItem::with(['equipment.category', 'systemDepartment', 'systemLocation', 'checker'])
            ->where('inventory_session_id', $this->session->id);

        if ($this->searchItem) {
            $query->where(function ($q) {
                $q->where('scanned_code', 'like', '%'.$this->searchItem.'%')
                    ->orWhereHas('equipment', function ($eqQ) {
                        $eqQ->where('name', 'like', '%'.$this->searchItem.'%')
                            ->orWhere('serial_number', 'like', '%'.$this->searchItem.'%');
                    });
            });
        }

        if ($this->resultFilter) {
            if ($this->resultFilter === 'untested') {
                $query->whereNull('result');
            } elseif ($this->resultFilter === 'hong') {
                $query->where(function ($q) {
                    $q->where('result', InventoryItemResultEnum::HONG->value)
                        ->orWhere('is_broken', true);
                });
            } else {
                $query->where('result', $this->resultFilter);
            }
        }

        $items = $query->orderByRaw('CASE WHEN result IS NULL THEN 0 ELSE 1 END')
            ->orderBy('id')
            ->paginate(25);

        $stats = app(InventoryReportService::class)->calculateStats($this->session, $user);

        $canComplete = ! $user->hasRole('technician') && ! $user->hasRole('directorate')
            && (! $user->hasRole('using_dept') || ($user->department_id && (int) $this->session->department_id === (int) $user->department_id));

        return view('livewire.inventory.inventory-show', [
            'items' => $items,
            'totalCount' => $stats['total'],
            'matchedCount' => $stats['matched'],
            'wrongLocationCount' => $stats['wrong_location'],
            'missingCount' => $stats['missing'],
            'excessCount' => $stats['excess'],
            'brokenCount' => $stats['broken'],
            'untestedCount' => $stats['untested'],
            'checkedTotal' => $stats['checked_total'],
            'progressPct' => $stats['progress_pct'],
            'canComplete' => $canComplete,
        ])->layout('components.layouts.app', ['title' => 'Kiểm kê: '.$this->session->name.' - MEMS']);
    }
}
