<?php

namespace App\Exports;

use App\Models\Memorizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class UnpaidMemorizersExport implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithTitle
{
    protected int $rowsCount = 0;

    public function __construct(
        protected Builder $query,
        protected string $heading,
    ) {}

    public function collection(): Collection
    {
        $rows = $this->query
            ->with(['group:id,name', 'guardian:id,name,phone'])
            ->get()
            ->map(fn (Memorizer $memorizer, int $index): array => [
                'order' => $index + 1,
                'name' => $memorizer->name,
                'group' => $memorizer->group?->name ?? '',
                'phone' => $memorizer->phone ?: '',
                'guardian_name' => $memorizer->guardian?->name ?? '',
                'guardian_phone' => $memorizer->guardian?->phone ?? '',
                'notes' => '',
            ]);

        $this->rowsCount = $rows->count();

        return $rows;
    }

    public function headings(): array
    {
        return ['#', 'الإسم', 'المجموعة', 'الهاتف', 'ولي الأمر', 'هاتف ولي الأمر', 'ملاحظات'];
    }

    public function title(): string
    {
        return 'غير المؤدين';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);

                $lastCol = 'G';
                $sheet->insertNewRowBefore(1, 2);

                $sheet->mergeCells("A1:{$lastCol}1");
                $sheet->setCellValue('A1', $this->heading);
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setARGB('FFFFFF');
                $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('C0392B');
                $sheet->getRowDimension(1)->setRowHeight(35);

                $sheet->mergeCells("A2:{$lastCol}2");
                $sheet->setCellValue('A2', 'عدد الطلاب: '.$this->rowsCount.'  |  تاريخ التصدير: '.now()->format('Y-m-d H:i'));
                $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $headerRow = 3;
                $lastRow = $headerRow + $this->rowsCount;

                $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->getFont()->setBold(true)->getColor()->setARGB('FFFFFF');
                $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('4472C4');
                $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getRowDimension($headerRow)->setRowHeight(24);
                $sheet->getColumnDimension('G')->setAutoSize(false)->setWidth(30);

                if ($this->rowsCount > 0) {
                    $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastRow}")
                        ->getBorders()
                        ->getAllBorders()
                        ->setBorderStyle(Border::BORDER_THIN);

                    $sheet->getStyle('A'.($headerRow + 1).":{$lastCol}{$lastRow}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                        ->setVertical(Alignment::VERTICAL_CENTER);
                }

                $sheet->freezePane('A'.($headerRow + 1));
            },
        ];
    }
}
