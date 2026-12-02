<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;

class AssessmentForm extends Model
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<AssessmentForm>> */
    use HasFactory, SoftDeletes;

    protected $table = 'assessment_forms';

    protected $fillable = [
        'reference_number',
        'email',
        'contact_num',
        'first_name',
        'middle_name',
        'last_name',
        'student_id',
        'course_id',
        'address',
        'enrolled_under',
        'sy_last_attended',
        'semester',
        'status',
        'accounting_in_charge',
    ];

    protected $hidden = [
        'accounting_in_charge',
    ];

    protected static function booted(): void
    {
        static::saving(function (AssessmentForm $assessment) {
            if ($assessment->sy_last_attended) {
                $cleaned = trim(preg_replace('/^(sy|school\s+year)\s*/i', '', $assessment->sy_last_attended));
                $assessment->sy_last_attended = $cleaned !== '' ? $cleaned : '—';
            }
        });
    }

    /**
     * Get the course associated with the assessment form.
     *
     * @return BelongsTo<Courses, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Courses::class);
    }

    public function setSyLastAttendedAttribute(?string $value): void
    {
        $cleaned = $value ? trim(preg_replace('/^(sy|school\s+year)\s*/i', '', $value)) : '—';
        $this->attributes['sy_last_attended'] = $cleaned !== '' ? $cleaned : '—';
    }

    /**
     * Scope a query to filter assessment forms.
     *
     * @param  Builder<AssessmentForm>  $query
     * @return Builder<AssessmentForm>
     */
    public function scopeFiltered(Builder $query, Request $request): Builder
    {
        return $query->when($request->search, fn ($q, $search) => $q->where(fn ($q) => $q->where('reference_number', 'like', "%{$search}%")
            ->orWhere('first_name', 'like', "%{$search}%")
            ->orWhere('last_name', 'like', "%{$search}%")
            ->orWhere('email', 'like', "%{$search}%")
        ))
            ->when($request->date_from, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->date_to, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($request->course_id, fn ($q, $v) => $q->where('course_id', $v))
            ->when($request->enrolled_under, function ($q, $v) {
                if (strtolower($v) === 'undergraduate') {
                    $q->where('enrolled_under', 'like', '%undergraduate%');
                } else {
                    $q->where('enrolled_under', $v);
                }
            })
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status')))
            ->when($request->sy_last_attended, function ($q, $v) {
                $cleaned = trim(preg_replace('/^(sy|school\s+year)\s*/i', '', $v));
                $q->where(function ($query) use ($v, $cleaned) {
                    $query->where('sy_last_attended', $v)
                          ->orWhere('sy_last_attended', $cleaned)
                          ->orWhere('sy_last_attended', 'LIKE', '%'.$cleaned.'%')
                          ->orWhere('sy_last_attended', 'LIKE', 'SY '.$cleaned);
                });
            })
            ->when($request->semester, fn ($q, $v) => $q->where('semester', $v));
    }
}
