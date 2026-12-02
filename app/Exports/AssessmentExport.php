<?php

namespace App\Exports;

use App\Models\AssessmentForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class AssessmentExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    /** @var array<string, mixed> */
    private array $filters;

    /** @param array<string, mixed> $filters */
    public function __construct(array $filters = [])
    {
        $this->filters = $filters;
    }

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    /** @return Builder<AssessmentForm> */
    private function query(): Builder
    {
        $request = new \Illuminate\Http\Request($this->filters);
        return AssessmentForm::query()->with('course')->filtered($request)->orderBy(
            in_array($this->filters['sort'] ?? '', ['reference_number', 'last_name', 'created_at'], true) ? $this->filters['sort'] : 'created_at',
            ($this->filters['direction'] ?? '') === 'asc' ? 'asc' : 'desc'
        );
    }

    public function headings(): array
    {
        return [
            'reference_number', 'email', 'contact_num', 'first_name', 'middle_name',
            'last_name', 'student_id', 'course_code', 'course_desc', 'address',
            'enrolled_under', 'sy_last_attended', 'semester', 'status', 'accounting_in_charge', 'created_at',
        ];
    }

    /** @param AssessmentForm $row */
    public function map($row): array
    {
        return [
            $row->reference_number, $row->email, $row->contact_num, $row->first_name,
            $row->middle_name, $row->last_name, $row->student_id, $row->course?->course_code,
            $row->course?->course_desc, $row->address, $row->enrolled_under, $row->sy_last_attended,
            $row->semester, $row->status, $row->accounting_in_charge, $row->created_at?->toDateTimeString(),
        ];
    }
}
