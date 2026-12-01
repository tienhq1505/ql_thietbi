<?php

namespace App\Support;

use App\Enums\EquipmentConditionEnum;
use App\Enums\EquipmentStatusEnum;
use App\Enums\OwnershipTypeEnum;
use App\Models\Location;
use Illuminate\Validation\Rule;

class EquipmentRules
{
    public const MIN_MANUFACTURE_YEAR = 1900;

    public static function maxManufactureYear(): int
    {
        return (int) date('Y') + 1;
    }

    /**
     * Trả về bộ quy tắc validate dùng chung cho tạo mới và chỉnh sửa thiết bị.
     *
     * @return array<string, mixed>
     */
    public static function rules(?int $ignoreId = null, bool $includeCondition = true): array
    {
        $codeUnique = Rule::unique('equipment', 'code');
        $serialUnique = Rule::unique('equipment', 'serial_number');

        if ($ignoreId !== null) {
            $codeUnique->ignore($ignoreId);
            $serialUnique->ignore($ignoreId);
        }

        $rules = [
            'code' => ['required', 'string', 'max:50', $codeUnique],
            'name' => ['required', 'string', 'max:255'],
            'equipment_model_id' => ['required', 'exists:equipment_models,id'],
            'category_id' => ['required', 'exists:equipment_categories,id'],
            'manufacturer_id' => ['required', 'exists:manufacturers,id'],
            'serial_number' => ['nullable', 'string', 'max:100', $serialUnique],
            'manufacture_year' => ['nullable', 'integer', 'min:'.self::MIN_MANUFACTURE_YEAR, 'max:'.self::maxManufactureYear()],
            'origin_country' => ['nullable', 'string', 'max:100'],
            'import_date' => ['nullable', 'date'],
            'usage_start_date' => ['nullable', 'date'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'funding_source' => ['nullable', 'string', 'max:255'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'warranty_expiration_date' => ['nullable', 'date'],
            'department_id' => ['required', 'exists:departments,id'],
            'location_id' => [
                'nullable',
                'exists:locations,id',
                function ($attribute, $value, $fail, $validator) {
                    $data = $validator->getData();
                    $deptId = $data['department_id'] ?? null;
                    if ($value && $deptId) {
                        $location = Location::find($value);
                        if ($location && (int) $location->department_id !== (int) $deptId) {
                            $fail('Vị trí được chọn không thuộc Khoa / Phòng đã chọn.');
                        }
                    }
                },
            ],
            'manager_id' => ['nullable', 'exists:users,id'],
            'manager_name' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::enum(EquipmentStatusEnum::class)],
            'ownership_type' => ['nullable', Rule::enum(OwnershipTypeEnum::class)],
            'origin_model_text' => ['nullable', 'string'],
            'source_ref' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string'],
        ];

        if ($includeCondition) {
            $rules['condition'] = ['required', Rule::enum(EquipmentConditionEnum::class)];
        }

        return $rules;
    }
}
