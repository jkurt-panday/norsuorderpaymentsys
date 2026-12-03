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
    public function import(UploadedFile $cleanFile, bool $dryRun = false, ?array $selectedReferences = null): AssessmentImportResult
    {
        $clean = $this->readCsv($cleanFile);
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $duplicates = 0;
        $unmatched = 0;
        $warnings = [];
        $details = [];
        $seen = [];
        $maxSequences = [];

        foreach ($clean as $rowNumber => $row) {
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

            $existing = AssessmentForm::where('reference_number', $serial)->exists();
            if (! $dryRun && $selectedReferences !== null && ! in_array($serial, $selectedReferences, true)) {
                $details[] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'not_selected', 'message' => 'Row was not selected for confirmation.', 'existing' => $existing];
                continue;
            }

            $data = $this->mapData($row, $serial);
            if (empty($data)) {
                $skipped++;
                $details[] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'skipped', 'message' => 'Failed to map row data.'];
                continue;
            }

            $details[] = [
                'row' => $rowNumber,
                'reference_number' => $serial,
                'status' => $existing ? 'update' : 'importable',
                'message' => $existing ? 'Existing assessment will be updated.' : 'Ready to import.',
                'existing' => $existing,
            ];

            if (! $dryRun) {
                try {
                    DB::transaction(function () use ($data, $serial, $existing, &$imported, &$updated, &$maxSequences) {
                        AssessmentForm::updateOrCreate(['reference_number' => $serial], $data);
                        if ($existing) {
                            $updated++;
                        } else {
                            $imported++;
                        }

                        $year = (int) substr($serial, 0, 4);
                        if ($year < 2000 || $year > 2100) {
                            $year = now()->year;
                        }
                        preg_match('/(\d+)$/', $serial, $m);
                        $suffix = isset($m[1]) ? (int) $m[1] : 0;
                        $maxSequences[$year] = max($maxSequences[$year] ?? 0, $suffix);
                    });
                } catch (Throwable $e) {
                    $skipped++;
                    $warnings[] = ['row' => $rowNumber, 'reference_number' => $serial, 'message' => 'Failed to save record: '.$e->getMessage()];
                }
            } else {
                if ($existing) {
                    $updated++;
                } else {
                    $imported++;
                }
            }
        }

        if (! $dryRun && ! empty($maxSequences)) {
            DB::transaction(function () use ($maxSequences) {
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

        return new AssessmentImportResult(
            imported: $imported,
            updated: $updated,
            skipped: $skipped,
            duplicates: $duplicates,
            unmatched: $unmatched,
            warnings: $warnings,
            details: $details,
        );
    }

    /** @return array<int,array<string,string>> */
    private function readCsv(UploadedFile $file): array
    {
        if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
            throw new RuntimeException('Only CSV files are supported.');
        }
        $handle = fopen($file->getRealPath(), 'rb');
        if (! $handle) {
            throw new RuntimeException('Unable to read CSV file.');
        }
        $headers = fgetcsv($handle);
        if (! $headers) {
            throw new RuntimeException('CSV is empty.');
        }
        $headers = array_map(fn ($h) => $this->header((string) $h), $headers);
        $rows = [];
        $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            if (count(array_filter($values, fn ($v) => trim((string) $v) !== '')) === 0) {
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
            $rows[$line] = $row;
        }
        fclose($handle);

        return $rows;
    }

    private function header(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $value)))) ?? '';
    }

    private function value(array $row, array $keys): ?string
    {
        foreach ($keys as $key) {
            $norm = $this->header($key);
            if (array_key_exists($norm, $row) && $row[$norm] !== null && trim((string) $row[$norm]) !== '') {
                return trim((string) $row[$norm]);
            }
        }
        return null;
    }

    private function normalizeSerial(mixed $value): string
    {
        return trim((string) $value);
    }

    /** @param array<string,string> $row @return array<string,mixed> */
    private function mapData(array $row, string $serial): array
    {
        $courseValue = $this->value($row, ['coursecode', 'course', 'coursedesc', 'coursename']);
        $courseId = null;
        if ($courseValue) {
            $course = Courses::query()
                ->where('course_code', $courseValue)
                ->orWhere('course_desc', $courseValue)
                ->first();
            if (! $course) {
                $canonical = \App\Models\Course::resolveCanonicalCode($courseValue);
                if ($canonical) {
                    $course = Courses::where('course_code', $canonical)->orWhere('course_desc', $canonical)->first();
                }
            }
            if ($course) {
                $courseId = $course->id;
            }
        }
        if (! $courseId) {
            $fallback = Courses::firstOrCreate(
                ['course_code' => 'UNASSIGNED'],
                ['course_desc' => 'Unassigned / Pending Course Assignment', 'course_college' => 'Graduate School']
            );
            $courseId = $fallback->id;
        }

        $timestamp = $this->value($row, ['timestamp', 'createdat', 'submittedat', 'date']);
        $createdAt = null;
        if ($timestamp) {
            try {
                $createdAt = Carbon::parse($timestamp);
            } catch (Throwable) {}
        }

        $statusText = $this->value($row, ['soastatuscommentsaccountingincharge', 'soastatuscomments', 'status', 'assessmentstatus', 'comments']) ?? 'pending';
        $status = $this->parseStatus($statusText);

        $accountingInCharge = $this->value($row, ['accountinginchargenameinitial', 'accountingincharge', 'accountingincharged', 'accountant', 'nameinitial']);

        $rawContact = $this->value($row, ['contactno', 'contactnum', 'contactnumber', 'phone', 'contact']) ?? '';
        $cleanContact = preg_replace('/[^0-9+]/', '', $rawContact);
        if (strlen($cleanContact) > 11) {
            $cleanContact = substr($cleanContact, -11);
        }
        if ($cleanContact === '' || $cleanContact === '09000000000' || $cleanContact === '000000000' || $cleanContact === '0000000000') {
            $cleanContact = '—';
        }

        $syRaw = $this->value($row, ['sylastattended', 'schoolyearlastattended', 'sy_last_attended', 'sy', 'school_year']);
        $syClean = $syRaw ? trim(preg_replace('/^(sy|school\s+year)\s*/i', '', $syRaw)) : '—';
        if ($syClean === '') {
            $syClean = '—';
        }

        $data = [
            'reference_number' => $serial,
            'email' => $this->value($row, ['emailaddress', 'email']) ?: '—',
            'contact_num' => $cleanContact,
            'first_name' => $this->value($row, ['firstname', 'first']) ?: '—',
            'middle_name' => $this->value($row, ['middlename', 'middle']) ?: '—',
            'last_name' => $this->value($row, ['familyname', 'lastname', 'last']) ?: '—',
            'student_id' => $this->value($row, ['studentid', 'studentnumber', 'studentnum']) ?: '—',
            'course_id' => $courseId,
            'address' => $this->value($row, ['address']) ?: '—',
            'enrolled_under' => $this->value($row, ['enrolledunder', 'schoolyear']) ?: '—',
            'sy_last_attended' => $syClean,
            'semester' => $this->value($row, ['semester', 'term']) ?: '—',
            'status' => $status,
            'accounting_in_charge' => $accountingInCharge ?: '—',
        ];

        if ($createdAt) {
            $data['created_at'] = $createdAt;
        }

        return array_filter($data, fn ($v) => $v !== null);
    }

    private function parseStatus(string $value): string
    {
        $value = Str::lower(trim($value));
        if ($value === '') {
            return 'pending';
        }
        if (Str::contains($value, ['reject', 'cancel', 'decline', 'deny'])) {
            return 'rejected';
        }
        if (Str::contains($value, ['mail', 'sent', 'email', 'mailed'])) {
            return 'mailed';
        }
        if (Str::contains($value, ['complete', 'done', 'finish'])) {
            return 'completed';
        }
        return 'pending';
    }
}
