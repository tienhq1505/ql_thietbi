<?php

namespace App\Support;

final class EquipmentInputNormalizer
{
    /**
     * Chuẩn hóa dữ liệu đầu vào thiết bị từ form Livewire (chuyển '' thành null, giá rỗng thành 0).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $nullableKeys = [
            'supplier_id',
            'location_id',
            'manager_id',
            'manager_name',
            'import_date',
            'usage_start_date',
            'warranty_expiration_date',
            'manufacture_year',
            'origin_country',
            'funding_source',
            'origin_model_text',
            'source_ref',
            'note',
            'serial_number',
        ];

        foreach ($nullableKeys as $key) {
            if (! array_key_exists($key, $data) || $data[$key] === null) {
                continue;
            }

            $trimmed = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
            $data[$key] = $trimmed === '' ? null : $trimmed;
        }

        foreach (['supplier_id', 'location_id', 'manager_id', 'manufacture_year'] as $intKey) {
            if (isset($data[$intKey])) {
                $data[$intKey] = (int) $data[$intKey];
            }
        }

        $data['serial_pending'] = ($data['serial_number'] ?? null) === null;

        $price = $data['purchase_price'] ?? null;
        if ($price === null || (is_string($price) && trim($price) === '')) {
            $data['purchase_price'] = 0;
        }

        $ownership = $data['ownership_type'] ?? null;
        $data['ownership_type'] = (is_string($ownership) && trim($ownership) === '') || $ownership === null
            ? 'mua_sam'
            : $ownership;

        return $data;
    }
}
