<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class GraduateLedger extends Model
{
    /** @use HasFactory<Factory<GraduateLedger>> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'student_id',
        'course_id',
        'academic_term_id',
        'entry_type',

        'units',
        'transaction_date',
        'reference_number',
        'particulars',
        'rate',
        'amount',
        'remarks',
        'input_by',
        'imported_input_by',
        'status',
        'membership',
        'discount_amount',
    ];

    protected $casts = [
        'units' => 'integer',
        'rate' => 'decimal:2',
        'amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'transaction_date' => 'date:Y-m-d',
    ];

    /**
     * Keep ledger output readable when an imported or manually entered row has
     * no particulars value.
     */
    public function setParticularsAttribute(mixed $value): void
    {
        $particulars = is_string($value) ? trim($value) : '';

        $this->attributes['particulars'] = $particulars !== '' ? $particulars : '—';
    }

    public function getReferenceOrJevNumberAttribute(): ?string
    {
        return $this->reference_number;
    }

    public function getTuitionPerUnitOrMiscAttribute(): mixed
    {
        return $this->rate;
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<AcademicTerm, $this> */
    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inputByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by')->without('profile');
    }

    public function inputByDisplay(): string
    {
        if ($this->imported_input_by !== null) {
            return $this->imported_input_by;
        }

        return $this->inputByUser?->code_name ?? '';
    }
}
