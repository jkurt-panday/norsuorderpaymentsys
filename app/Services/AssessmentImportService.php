<?php

namespace App\Services;

use App\Models\AssessmentForm;
use App\Models\Courses;
use App\Models\YearSequence;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class AssessmentImportService
{
    private const CHUNK_SIZE = 500;

    public function import(UploadedFile $cleanFile, bool $dryRun = false, ?array $selectedReferences = null, ?callable $progress = null): AssessmentImportResult
    {
        $selected = $selectedReferences === null ? null : array_fill_keys(
            array_map(fn ($reference) => $this->normalizeSerial($reference), $selectedReferences),
            true
        );
        $references = [];
        $total = 0;
        foreach ($this->readCsv($cleanFile) as $row) {
            $total++;
            $serial = $this->normalizeSerial($this->value($row['data'], ['serialno', 'serial', 'referencenumber', 'reference', 'refno', 'assessmentnumber']));
            if ($serial !== '') {
                $references[$serial] = true;
            }
        }

        $existing = [];
        if ($references) {
            AssessmentForm::query()->whereIn('reference_number', array_keys($references))
                ->pluck('reference_number')->each(fn ($reference) => $existing[(string) $reference] = true);
        }
        $courses = $this->courseLookup();
        $fallbackCourseId = null;

        $imported = $updated = $skipped = $duplicates = $unmatched = 0;
        $warnings = $details = [];
        $seen = [];
        $maxSequences = [];
        $pending = [];
        $processed = 0;
        if ($progress) {
            $progress(['total' => $total, 'processed' => 0]);
        }

        foreach ($this->readCsv($cleanFile) as $rowInfo) {
            $rowNumber = $rowInfo['line'];
            $row = $rowInfo['data'];
            $processed++;
            $serial = $this->normalizeSerial($this->value($row, ['serialno', 'serial', 'referencenumber', 'reference', 'refno', 'assessmentnumber']));
            if ($serial === '') {
                $skipped++;
                $details[] = ['row' => $rowNumber, 'reference_number' => '', 'status' => 'skipped', 'message' => 'Missing or empty serial number.'];
                continue;
            }
            if (isset($seen[$serial])) {
                $duplicates++;
                $details[] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'duplicate', 'message' => 'Reference number is repeated in the clean-data file.'];
                continue;
            }
            $seen[$serial] = true;
            $isExisting = isset($existing[$serial]);
            if (! $dryRun && $selected !== null && ! isset($selected[$serial])) {
                $details[] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'not_selected', 'message' => 'Row was not selected for confirmation.', 'existing' => $isExisting];
                continue;
            }

            $data = $this->mapData($row, $serial, $courses, $fallbackCourseId);
            if (empty($data)) {
                $skipped++;
                $details[] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'skipped', 'message' => 'Failed to map row data.'];
                continue;
            }
            $details[] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => $isExisting ? 'update' : 'importable', 'message' => $isExisting ? 'Existing assessment will be updated.' : 'Ready to import.', 'existing' => $isExisting];
            if ($dryRun) {
                $isExisting ? $updated++ : $imported++;
                if ($progress && ! $progress(['total' => $total, 'processed' => $processed, 'row' => $rowNumber, 'reference_number' => $serial, 'imported' => $imported, 'updated' => $updated, 'skipped' => $skipped])) {
                    break;
                }
                continue;
            }
            $pending[] = ['row' => $rowNumber, 'serial' => $serial, 'data' => $data, 'existing' => $isExisting];
            if (count($pending) >= self::CHUNK_SIZE) {
                $this->saveChunk($pending, $imported, $updated, $skipped, $warnings, $maxSequences);
                $shouldContinue = $progress === null || $progress(['total' => $total, 'processed' => $processed, 'imported' => $imported, 'updated' => $updated, 'skipped' => $skipped, 'duplicates' => $duplicates, 'unmatched' => $unmatched]);
                $pending = [];
                if (! $shouldContinue) {
                    break;
                }
            }
        }
        if (! $dryRun && $pending) {
            $this->saveChunk($pending, $imported, $updated, $skipped, $warnings, $maxSequences);
            if ($progress) {
                $progress(['total' => $total, 'processed' => $processed, 'imported' => $imported, 'updated' => $updated, 'skipped' => $skipped, 'duplicates' => $duplicates, 'unmatched' => $unmatched]);
            }
        }

        if (! $dryRun && $maxSequences) {
            DB::transaction(function () use ($maxSequences): void {
                foreach ($maxSequences as $year => $number) {
                    $sequence = YearSequence::withTrashed()->where('year', $year)->lockForUpdate()->first();
                    if ($sequence) {
                        if ($sequence->trashed()) {
                            $sequence->restore();
                        }
                    } else {
                        $sequence = YearSequence::create(['year' => $year, 'month' => 1, 'op_number' => 0, 'assessment_number' => 0]);
                    }
                    if ((int) $sequence->assessment_number < $number) {
                        $sequence->update(['assessment_number' => $number]);
                    }
                }
            });
        }

        return new AssessmentImportResult($imported, $updated, $skipped, $duplicates, $unmatched, $warnings, $details);
    }

    /** @return iterable<int,array{line:int,data:array<string,string>}> */
    private function readCsv(UploadedFile $file): iterable
    {
        if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
            throw new RuntimeException('Only CSV files are supported.');
        }
        $handle = fopen($file->getRealPath(), 'rb');
        if (! $handle) {
            throw new RuntimeException('Unable to read CSV file.');
        }
        try {
            $headers = fgetcsv($handle);
            if (! $headers) {
                throw new RuntimeException('CSV is empty.');
            }
            $headers = array_map(fn ($header) => $this->header((string) $header), $headers);
            $line = 1;
            while (($values = fgetcsv($handle)) !== false) {
                $line++;
                if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                    continue;
                }
                $row = [];
                foreach ($headers as $i => $header) {
                    if ($header === '') {
                        continue;
                    }
                    $value = trim((string) ($values[$i] ?? ''));
                    if (! array_key_exists($header, $row) || $row[$header] === '') {
                        $row[$header] = $value;
                    }
                }
                yield ['line' => $line, 'data' => $row];
            }
        } finally {
            fclose($handle);
        }
    }

    private function saveChunk(array $items, int &$imported, int &$updated, int &$skipped, array &$warnings, array &$maxSequences): void
    {
        try {
            DB::transaction(function () use ($items): void {
                $rows = array_map(fn ($item) => $item['data'], $items);
                $updates = array_values(array_diff(array_keys($rows[0]), ['reference_number', 'created_at']));
                AssessmentForm::query()->upsert($rows, ['reference_number'], $updates);
            });
            foreach ($items as $item) {
                $item['existing'] ? $updated++ : $imported++;
                $this->recordSequence($item['serial'], $maxSequences);
            }
        } catch (Throwable $chunkError) {
            // Retain per-row failure semantics if a database driver rejects a bulk write.
            foreach ($items as $item) {
                try {
                    DB::transaction(fn () => AssessmentForm::updateOrCreate(['reference_number' => $item['serial']], $item['data']));
                    $item['existing'] ? $updated++ : $imported++;
                    $this->recordSequence($item['serial'], $maxSequences);
                } catch (Throwable $error) {
                    $skipped++;
                    $warnings[] = ['row' => $item['row'], 'reference_number' => $item['serial'], 'message' => 'Failed to save record: '.$error->getMessage()];
                }
            }
        }
    }

    private function recordSequence(string $serial, array &$maxSequences): void
    {
        $year = (int) substr($serial, 0, 4);
        if ($year < 2000 || $year > 2100) {
            $year = now()->year;
        }
        preg_match('/(\d+)$/', $serial, $match);
        $maxSequences[$year] = max($maxSequences[$year] ?? 0, isset($match[1]) ? (int) $match[1] : 0);
    }

    /** @return array<string,int> */
    private function courseLookup(): array
    {
        $lookup = [];
        foreach (Courses::query()->get(['id', 'course_code', 'course_desc']) as $course) {
            foreach ([$course->course_code, $course->course_desc] as $value) {
                if ($value !== null && trim((string) $value) !== '') {
                    $lookup[Str::lower(trim((string) $value))] = (int) $course->id;
                }
            }
        }
        return $lookup;
    }

    /** @param array<string,int> $courses */
    private function mapData(array $row, string $serial, array $courses, ?int &$fallbackCourseId): array
    {
        $courseValue = $this->value($row, ['coursecode', 'course', 'coursedesc', 'coursename']);
        $courseId = $courseValue ? ($courses[Str::lower(trim($courseValue))] ?? null) : null;
        if (! $courseId && $courseValue) {
            $canonical = \App\Models\Course::resolveCanonicalCode($courseValue);
            $courseId = $canonical ? ($courses[Str::lower(trim($canonical))] ?? null) : null;
        }
        if (! $courseId) {
            $fallbackCourseId ??= (int) Courses::firstOrCreate(['course_code' => 'UNASSIGNED'], ['course_desc' => 'Unassigned / Pending Course Assignment', 'course_college' => 'Graduate School'])->id;
            $courseId = $fallbackCourseId;
        }
        $createdAt = null;
        if ($timestamp = $this->value($row, ['timestamp', 'createdat', 'submittedat', 'date'])) {
            try { $createdAt = Carbon::parse($timestamp); } catch (Throwable) {}
        }
        $rawContact = $this->value($row, ['contactno', 'contactnum', 'contactnumber', 'phone', 'contact']) ?? '';
        $contact = preg_replace('/[^0-9+]/', '', $rawContact);
        if (strlen($contact) > 11) { $contact = substr($contact, -11); }
        if ($contact === '' || in_array($contact, ['09000000000', '000000000', '0000000000'], true)) { $contact = '—'; }
        $sy = $this->value($row, ['sylastattended', 'schoolyearlastattended', 'sy_last_attended', 'sy', 'school_year']);
        $sy = $sy ? trim(preg_replace('/^(sy|school\s+year)\s*/i', '', $sy)) : '—';
        $data = [
            'reference_number' => $serial, 'email' => $this->value($row, ['emailaddress', 'email']) ?: '—', 'contact_num' => $contact,
            'first_name' => $this->value($row, ['firstname', 'first']) ?: '—', 'middle_name' => $this->value($row, ['middlename', 'middle']) ?: '—',
            'last_name' => $this->value($row, ['familyname', 'lastname', 'last']) ?: '—', 'student_id' => $this->value($row, ['studentid', 'studentnumber', 'studentnum']) ?: '—',
            'course_id' => $courseId, 'address' => $this->value($row, ['address']) ?: '—', 'enrolled_under' => $this->value($row, ['enrolledunder', 'schoolyear']) ?: '—',
            'sy_last_attended' => $sy ?: '—', 'semester' => $this->value($row, ['semester', 'term']) ?: '—',
            'status' => $this->parseStatus($this->value($row, ['soastatuscommentsaccountingincharge', 'soastatuscomments', 'status', 'assessmentstatus', 'comments']) ?? 'pending'),
            'accounting_in_charge' => $this->value($row, ['accountinginchargenameinitial', 'accountingincharge', 'accountingincharged', 'accountant', 'nameinitial']) ?: '—',
        ];
        if ($createdAt) { $data['created_at'] = $createdAt; }
        return array_filter($data, fn ($value) => $value !== null);
    }

    private function header(string $value): string { return preg_replace('/[^a-z0-9]/', '', Str::lower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $value)))) ?? ''; }
    private function value(array $row, array $keys): ?string { foreach ($keys as $key) { $key = $this->header($key); if (isset($row[$key]) && trim((string) $row[$key]) !== '') return trim((string) $row[$key]); } return null; }
    private function normalizeSerial(mixed $value): string { return trim((string) $value); }
    private function parseStatus(string $value): string { $value = Str::lower(trim($value)); if ($value === '') return 'pending'; if (Str::contains($value, ['reject', 'cancel', 'decline', 'deny'])) return 'rejected'; if (Str::contains($value, ['mail', 'sent', 'email', 'mailed'])) return 'mailed'; if (Str::contains($value, ['complete', 'done', 'finish'])) return 'completed'; return 'pending'; }
}
