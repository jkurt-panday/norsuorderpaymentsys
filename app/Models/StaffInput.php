<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StaffInput extends Model
{
    /** @use HasFactory<Factory<StaffInput>> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'form_input_id',
        'fundcluster_id',
        'ref_document_id',
        'purpose',
        'ref_date',
        'uacs_id',
        'status',
        'or_no',
        'or_date',
        'processed_at',
        'emailed_at',
        'email_status',
        'email_error',
        'email_queued_at',
    ];

    protected $casts = [
        'ref_date' => 'date',
        'or_date' => 'date',
        'processed_at' => 'date',
        'status' => 'string',
        'emailed_at' => 'datetime',
        'email_queued_at' => 'datetime',
    ];

    public const STATUSES = ['pending', 'processed', 'paid', 'cancelled'];

    /**
     * Delivery states for a queued Order of Payment email.
     */
    public const EMAIL_STATUSES = ['pending', 'sent', 'failed'];

    /** @return BelongsTo<FormInput, $this> */
    public function formInput(): BelongsTo
    {
        return $this->belongsTo(FormInput::class);
    }

    /** @return BelongsTo<BankAccountInfo, $this> */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccountInfo::class, 'fundcluster_id');
    }

    /** @return BelongsTo<SupportingDocument, $this> */
    public function referenceDocument(): BelongsTo
    {
        return $this->belongsTo(SupportingDocument::class, 'ref_document_id');
    }

    /** @return BelongsTo<UACS, $this> */
    public function uacs(): BelongsTo
    {
        return $this->belongsTo(UACS::class, 'uacs_id');
    }

    // Accessor for status badge
    public function getStatusBadgeAttribute(): string
    {
        $badges = [
            'pending' => 'badge-warning',
            'processed' => 'badge-success',
            'cancelled' => 'badge-danger',
        ];

        return $badges[$this->status] ?? 'badge-secondary';
    }

    // Accessor for status label
    public function getStatusLabelAttribute(): string
    {
        return ucfirst($this->status);
    }
}
