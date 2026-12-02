<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

final class OrderOfPaymentImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['staff', 'admin'], true);
    }

    public function rules(): array
    {
        return [
            'file' => ['nullable', File::types(['csv'])->max(50 * 1024)],
            'clean_data_file' => ['required', File::types(['csv'])->max(50 * 1024)],
            'responses_file' => ['nullable', File::types(['csv'])->max(50 * 1024)],
            'dry_run' => ['sometimes', 'boolean'],
            'selected_references' => ['sometimes', 'array'],
            'selected_references.*' => ['string', 'regex:/^\d{4}-\d{2}-\d{5}$/'],
            'selected_references_json' => ['sometimes', 'json'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->hasFile('file') && ! $this->hasFile('clean_data_file')) {
            $this->files->set('clean_data_file', $this->file('file'));
        }

        if ($this->filled('selected_references_json') && ! $this->has('selected_references')) {
            $decoded = json_decode((string) $this->input('selected_references_json'), true);
            if (is_array($decoded)) {
                $this->merge(['selected_references' => $decoded]);
            }
        }
    }
}
