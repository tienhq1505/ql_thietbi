<?php

namespace App\Exports;

use App\Exports\Concerns\EscapesFormulas;
use App\Services\DocumentReportService;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DocumentReportExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    use EscapesFormulas;

    public function __construct(
        protected ?int $departmentId = null,
        protected bool $includeUnassigned = true
    ) {}

    public function headings(): array
    {
        return [
            'STT',
            'Tên khoa / phòng',
            'Lý lịch thiết bị',
            'Quyết định / Biên bản bàn giao',
            'Hồ sơ lưu hành',
            'CO (Xuất xứ)',
            'CQ (Chất lượng)',
            'Tờ khai hải quan',
            'Tài liệu KT / HDSD',
            'Công bố đủ ĐK mua bán',
            'Nhật ký sử dụng máy',
            'Nội quy / Quy trình vận hành',
            'Hồ sơ bảo dưỡng',
        ];
    }

    public function collection(): Enumerable
    {
        $report = app(DocumentReportService::class)
            ->buildReport($this->departmentId, $this->includeUnassigned);

        $docTypes = $report['docTypes'];
        $rows = collect();
        $stt = 1;

        foreach ($report['reportData'] as $entry) {
            $row = [
                'stt' => $stt++,
                'name' => $entry['department']->name,
            ];

            foreach ($docTypes as $dt) {
                $stat = $entry['docs'][$dt->value];
                $row[$dt->value] = $stat['total'] > 0
                    ? sprintf('%d/%d', $stat['has'], $stat['total'])
                    : '—';
            }

            $rows->push(array_map([self::class, 'escapeFormula'], $row));
        }

        // Summary Row TỔNG
        $totalRow = [
            'stt' => '',
            'name' => 'TỔNG',
        ];
        foreach ($docTypes as $dt) {
            $stat = $report['totalDocStats'][$dt->value];
            $totalRow[$dt->value] = $stat['total'] > 0
                ? sprintf('%d/%d', $stat['has'], $stat['total'])
                : '—';
        }
        $rows->push(array_map([self::class, 'escapeFormula'], $totalRow));

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
            $sheet->getHighestRow() => ['font' => ['bold' => true]],
        ];
    }
}
