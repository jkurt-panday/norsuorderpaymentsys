<?php

namespace App\Services;

final readonly class OrderOfPaymentImportResult
{
    public function __construct(
        public int $imported = 0,
        public int $updated = 0,
        public int $skipped = 0,
        public int $duplicates = 0,
        public int $unmatched = 0,
        public array $warnings = [],
        public array $details = [],
    ) {}

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'imported' => $this->imported,
            'updated' => $this->updated,
            'skipped' => $this->skipped,
            'duplicates' => $this->duplicates,
            'unmatched' => $this->unmatched,
            'warnings' => $this->warnings,
            'details' => $this->details,
        ];
    }
}
