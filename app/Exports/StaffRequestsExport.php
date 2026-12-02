<?php

namespace App\Exports;

use App\Models\FormInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class StaffRequestsExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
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
        return $this->query()->get()->flatMap(function (FormInput $row): Collection {
            if ($row->supportingDocuments->isEmpty()) {
                return collect([$row]);
            }

            return $row->supportingDocuments->map(function ($document) use ($row): FormInput {
                $clone = clone $row;
                $clone->setRelation('supportingDocuments', collect([$document]));

                return $clone;
            });
        });
    }

    /** @return Builder<FormInput> */
    private function query(): Builder
    {
        $query = FormInput::query()->with([
            'membership',
            'paymentDetailOption',
            'course',
            'supportingDocuments',
            'note',
            'staffInput.bankAccount',
            'staffInput.uacs',
            'staffInput.referenceDocument',
        ]);

        $status = (string) ($this->filters['status'] ?? '');
        if ($status !== '') {
            if ($status === 'unprocessed') {
                $query->whereDoesntHave('staffInput');
            } else {
                $query->whereHas('staffInput', fn (Builder $staff) => $staff->where('status', $status));
            }
        }

        if (! empty($this->filters['date_from'])) {
            $query->where('created_at', '>=', $this->filters['date_from'].' 00:00:00');
        }
        if (! empty($this->filters['date_to'])) {
            $query->where('created_at', '<=', $this->filters['date_to'].' 23:59:59');
        }

        $search = trim((string) ($this->filters['search'] ?? ''));
        if ($search !== '') {
            $search = strtolower($search);
            $query->where(function (Builder $form) use ($search): void {
                $form->whereRaw('LOWER(reference_number) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(firstname_or_office) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(middlename_or_project) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(lastname_or_agency) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(email) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw("LOWER(CONCAT_WS(' ', firstname_or_office, middlename_or_project, lastname_or_agency)) LIKE ?", ["%{$search}%"]);
            });
        }

        $sortable = ['reference_number', 'firstname_or_office', 'email', 'amount', 'membership_id', 'created_at'];
        $sort = (string) ($this->filters['sort'] ?? 'created_at');
        $sort = in_array($sort, $sortable, true) ? $sort : 'created_at';
        $direction = ($this->filters['direction'] ?? '') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $direction);
    }

    public function headings(): array
    {
        return [
            'reference_number', 'email', 'contact_num', 'firstname_or_office', 'middlename_or_project',
            'lastname_or_agency', 'office_or_college', 'position_or_designation', 'address', 'amount',
            'request_type', 'membership_desc', 'payment_desc', 'student_num', 'submitted_student_number',
            'course_desc', 'academic_term', 'created_at', 'supporting_document_form_input_reference',
            'original_filename', 'stored_filename', 'uploaded_at', 'note_form_input_reference', 'note',
            'staff_form_input_reference', 'account_name', 'bank_name', 'account_num', 'fund_cluster',
            'ref_document_filename', 'purpose', 'ref_date', 'uacs_object_code', 'account_title', 'status',
            'or_no', 'or_date', 'processed_at', 'emailed_at',
        ];
    }

    /** @param FormInput $row */
    public function map($row): array
    {
        $document = $row->supportingDocuments->first();
        $staff = $row->staffInput;
        $bank = $staff?->bankAccount;
        $uacs = $staff?->uacs;
        $base = [
            $row->reference_number, $row->email, $row->contact_num, $row->firstname_or_office,
            $row->middlename_or_project, $row->lastname_or_agency, $row->office_or_college,
            $row->position_or_designation, $row->address, $row->amount, $row->request_type,
            $row->membership?->member_desc, $row->paymentDetailOption?->payment_desc, $row->student_num,
            $row->submitted_student_number, $row->course?->course_desc, $row->academic_term,
            $row->created_at?->toDateTimeString(), $row->reference_number, $document?->original_filename,
            $document?->stored_filename, $document?->uploaded_at?->toDateTimeString(), $row->reference_number,
            $row->note?->note, $row->reference_number, $bank?->account_name, $bank?->bank_name,
            $bank?->account_num, $bank?->fund_cluster, $staff?->referenceDocument?->original_filename,
            $staff?->purpose, $staff?->ref_date?->toDateString(), $uacs?->uacs_object_code,
            $uacs?->account_title, $staff?->status, $staff?->or_no, $staff?->or_date?->toDateString(),
            $staff?->processed_at?->toDateString(), $staff?->emailed_at?->toDateTimeString(),
        ];

        return $base;
    }
}
