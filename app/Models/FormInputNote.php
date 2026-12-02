<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormInputNote extends \Illuminate\Database\Eloquent\Model
{
    protected $fillable = ['form_input_id', 'note', 'source_text'];

    /** @return BelongsTo<FormInput, $this> */
    public function formInput(): BelongsTo
    {
        return $this->belongsTo(FormInput::class);
    }
}
