<?php

namespace App\Services;

use App\Models\BankAccountInfo;
use App\Models\FormInput;
use App\Models\PaymentDetailOption;
use App\Models\StaffInput;
use App\Models\SupportingDocument;
use App\Models\UACS;
use App\Models\YearSequence;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class OrderOfPaymentImportService
{
    public function import(UploadedFile $cleanFile, ?UploadedFile $responsesFile = null, bool $dryRun = false, ?array $selectedReferences = null): OrderOfPaymentImportResult
    {
        $clean = $this->readCsv($cleanFile);
        $responses = $responsesFile ? $this->readCsv($responsesFile) : [];
        $responseByTimestamp = [];
        foreach ($responses as $row) {
            $key = $this->timestampKey($this->value($row, ['timestamp']));
            if ($key !== '') {
                $responseByTimestamp[$key][] = $row;
            }
        }

        $result = ['imported' => 0, 'updated' => 0, 'skipped' => 0, 'duplicates' => 0, 'unmatched' => 0, 'warnings' => [], 'details' => []];
        $seen = [];
        $maxSequences = [];

        foreach ($clean as $rowNumber => $row) {
            $serial = $this->normalizeSerial($this->value($row, ['serialno', 'referencenumber', 'reference']));
            $timestamp = $this->value($row, ['timestamp']);
            $response = null;
            $matches = $responseByTimestamp[$this->timestampKey($timestamp)] ?? [];
            if ($responsesFile) {
                if (count($matches) === 1) {
                    $response = $matches[0];
                } elseif (count($matches) > 1) {
                    $result['warnings'][] = ['row' => $rowNumber, 'message' => 'Ambiguous timestamp match; clean row was not imported.'];
                    $result['unmatched']++;
                    $result['details'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'unmatched', 'message' => 'Ambiguous timestamp match.', 'selectable' => false];

                    continue;
                } else {
                    $result['unmatched']++;
                    $result['details'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'unmatched', 'message' => 'No response row matched Timestamp.', 'selectable' => false];

                    continue;
                }
            }

            if ($serial === '' || ! preg_match('/^\d{4}-\d{2}-\d{5}$/', $serial)) {
                $result['skipped']++;
                $result['details'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'skipped', 'message' => 'Missing or malformed serial number.', 'selectable' => false];

                continue;
            }
            if ($this->isDuplicateMarker($row, $serial)) {
                $result['duplicates']++;
                $result['details'][] = ['row' => $rowNumber, 'status' => 'duplicate', 'reference_number' => $serial, 'message' => 'Row is marked as a duplicate in the source data.', 'selectable' => false];

                continue;
            }
            if (isset($seen[$serial])) {
                $result['duplicates']++;
                $result['details'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'duplicate', 'message' => 'Reference number is repeated in the clean-data file.', 'selectable' => false];

                continue;
            }
            $seen[$serial] = true;

            $timestampDate = $this->parseDateTime($timestamp);
            $transactionDate = $this->parseDate($this->value($row, ['dateoftransaction', 'transactiondate']));
            if ($timestampDate && $transactionDate && $timestampDate->toDateString() !== $transactionDate) {
                $result['warnings'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'message' => 'Timestamp and transaction date differ.', 'timestamp_date' => $timestampDate->toDateString(), 'transaction_date' => $transactionDate];
            }
            $createdAt = $timestampDate?->toDateTimeString() ?? now()->toDateTimeString();
            $processedAt = $transactionDate ?? $timestampDate?->toDateString();
            $refDate = $this->parseDate($this->value($row, ['refdate1', 'refdate', 'dateoftransaction'])) ?? $processedAt;
            if (! $refDate) {
                $result['skipped']++;
                $result['details'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'skipped', 'message' => 'No valid processing date.', 'selectable' => false];

                continue;
            }

            $paymentDetails = $this->paymentDetails($row, $response);
            if ($paymentDetails['unresolved']) {
                $result['warnings'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'message' => 'Payment detail category was not found in master data.'];
            }
            $existing = FormInput::where('reference_number', $serial)->exists();
            if (! $dryRun && $selectedReferences !== null && ! in_array($serial, $selectedReferences, true)) {
                $result['details'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'not_selected', 'message' => 'Row was not selected for confirmation.', 'selectable' => true, 'existing' => $existing];

                continue;
            }
            $formData = $this->formData($row, $response, $serial, $createdAt, $paymentDetails['option_id']);
            $staffData = $this->staffData($row, $refDate, $processedAt);
            $links = $this->externalLinks($row, $response);
            $result['details'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => $existing ? 'update' : 'importable', 'message' => $existing ? 'Existing request will be updated.' : 'Ready to import.', 'selectable' => true, 'existing' => $existing];
            try {
                if (! $dryRun) {
                    DB::transaction(function () use ($formData, $staffData, $links, &$result, $serial, &$maxSequences, $paymentDetails): void {
                        $existing = FormInput::where('reference_number', $serial)->lockForUpdate()->first();
                        if ($existing) {
                            $updates = array_filter($formData, static fn ($v) => $v !== null && $v !== '');
                            // Null is meaningful for payment_detail_option_id: an unknown
                            // imported value must clear a stale option on re-import.
                            if (array_key_exists('payment_detail_option_id', $formData)) {
                                $updates['payment_detail_option_id'] = $formData['payment_detail_option_id'];
                            }
                            $existing->update($updates);
                            $form = $existing;
                            $result['updated']++;
                        } else {
                            $form = FormInput::create($formData);
                            $result['imported']++;
                        }
                        $staff = StaffInput::updateOrCreate(['form_input_id' => $form->id], $staffData);
                        if ($paymentDetails['source_text'] !== '') {
                            $form->note()->updateOrCreate([], [
                                'note' => $paymentDetails['note'] !== '' ? $paymentDetails['note'] : null,
                                'source_text' => $paymentDetails['source_text'],
                            ]);
                        }
                        foreach ($links as $link) {
                            SupportingDocument::firstOrCreate(['form_input_id' => $form->id, 'external_url' => $link], [
                                'original_filename' => 'Reference document', 'external_url' => $link, 'storage_provider' => 'external', 'uploaded_at' => now(),
                            ]);
                        }
                        $parts = explode('-', $serial);
                        $year = (int) $parts[0];
                        $number = (int) $parts[2];
                        $maxSequences[$year] = max($maxSequences[$year] ?? 0, $number);
                        if (! $staff->ref_document_id && $links !== []) {
                            $doc = SupportingDocument::where('form_input_id', $form->id)->where('external_url', $links[0])->first();
                            $staff->update(['ref_document_id' => $doc?->id]);
                        }
                    });
                } else {
                    if ($existing) {
                        $result['updated']++;
                    } else {
                        $result['imported']++;
                    }
                }
            } catch (\Throwable $e) {
                $result['skipped']++;
                $result['details'][] = ['row' => $rowNumber, 'reference_number' => $serial, 'status' => 'skipped', 'message' => 'Import failed: '.$e->getMessage(), 'selectable' => true, 'existing' => $existing];
            }
        }

        if (! $dryRun) {
            DB::transaction(function () use ($maxSequences): void {
                foreach ($maxSequences as $year => $number) {
                    $sequence = YearSequence::lockForUpdate()->firstOrCreate(['year' => $year], ['month' => 1, 'op_number' => 0]);
                    if ((int) $sequence->op_number < $number) {
                        $sequence->update(['op_number' => $number]);
                    }
                }
            });
        }

        return new OrderOfPaymentImportResult(
            imported: $result['imported'],
            updated: $result['updated'],
            skipped: $result['skipped'],
            duplicates: $result['duplicates'],
            unmatched: $result['unmatched'],
            warnings: $result['warnings'],
            details: $result['details'],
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
                // Google Sheets exports can contain duplicate labels (notably Amount).
                // Preserve the first populated value instead of allowing a later blank
                // derived column to overwrite the source value.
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
        return preg_replace('/[^a-z0-9]/', '', Str::lower(trim($value))) ?? '';
    }

    private function value(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim($row[$key]) !== '') {
                return trim($row[$key]);
            }
        }

return '';
    }

    private function normalizeSerial(string $value): string
    {
        return trim((string) preg_replace('/\s*\(.*$/', '', $value));
    }

    private function timestampKey(string $value): string
    {
        $date = $this->parseDateTime($value);

        return $date?->format('Y-m-d H:i:s') ?? '';
    }

    private function parseDateTime(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        } try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseDate(string $value): ?string
    {
        $date = $this->parseDateTime($value);

        return $date?->toDateString();
    }

    private function isDuplicateMarker(array $row, string $serial): bool
    {
        $text = Str::lower($serial.' '.$this->value($row, ['remarks', 'statuscommentsaccountingincharge', 'status']));

        return str_contains($text, 'duplicate') || str_contains($text, 'already recycled');
    }

    /** @return array<string,mixed> */
    private function formData(array $row, ?array $response, string $serial, string $createdAt, ?int $paymentOptionId = null): array
    {
        $get = fn (array $keys): string => $this->value($row, $keys) ?: ($response ? $this->value($response, $keys) : '');
        $amount = preg_replace('/[^0-9.\-]/', '', $get(['amount']));
        $requestType = $get(['requesttype', 'requesttype:']) ?: 'New Request';

        return ['reference_number' => $serial, 'email' => $get(['emailaddress', 'email']) ?: 'unknown@import.invalid', 'contact_num' => $get(['contactnumber', 'contact', 'phone']) ?: '', 'firstname_or_office' => $get(['firstname', 'firstnameoffice']) ?: 'Imported', 'middlename_or_project' => $get(['middleinitial', 'middleinitialprojecttitle']), 'lastname_or_agency' => $get(['lastname', 'lastnameagency']) ?: 'Record', 'office_or_college' => $get(['officecollege', 'officeorcollege']), 'position_or_designation' => $get(['positiondesignation']), 'address' => $get(['address']), 'amount' => (float) ($amount ?: 0), 'request_type' => in_array($requestType, ['New Request', 'Re-issue Request'], true) ? $requestType : 'New Request', 'payment_detail_option_id' => $paymentOptionId, 'created_at' => $createdAt];
    }

    /** @return array<string,mixed> */
    private function staffData(array $row, string $refDate, ?string $processedAt): array
    {
        $orNumber = $this->value($row, ['ornumber', 'orno']);
        $statusText = Str::lower($this->value($row, ['remarks', 'statuscommentsaccountingincharge', 'status']));
        $status = $orNumber !== ''
            ? 'paid'
            : (str_contains($statusText, 'paid')
                ? 'paid'
                : (str_contains($statusText, 'cancel')
                    ? 'cancelled'
                    : (str_contains($statusText, 'review') ? 'pending' : 'processed')));
        $bank = $this->value($row, ['fundcluster']);
        $uacs = $this->value($row, ['uacs']);

        return [
            'fundcluster_id' => $this->bankId($bank),
            'uacs_id' => $this->uacsId($uacs),
            'ref_date' => $refDate,
            'or_no' => $orNumber ?: null,
            'or_date' => $this->parseDate($this->value($row, ['date', 'ordate'])),
            'processed_at' => $processedAt,
            'status' => $status,
            'purpose' => $this->value($row, ['remarks']) ?: null,
        ];
    }

    /** @return array{option_id:?int,note:string,source_text:string,unresolved:bool} */
    private function paymentDetails(array $row, ?array $response): array
    {
        $value = $this->value($row, ['paymentdetails', 'paymentdetail']);
        if ($value === '' && $response) {
            $value = $this->value($response, ['paymentdetails', 'paymentdetail']);
        }
        if ($value === '') {
            return ['option_id' => null, 'note' => '', 'source_text' => '', 'unresolved' => false];
        }

        $source = $value;
        $category = trim($value);
        $note = '';

        // Imported payment details may append term/semester information after
        // the canonical category. Match the canonical prefix and preserve the
        // remainder as the editable request note.
        $canonicalDescriptions = collect(PaymentDetailOption::CANONICAL_DESCRIPTIONS)
            ->sortByDesc(fn (string $description): int => strlen($description));
        foreach ($canonicalDescriptions as $description) {
            $pattern = '/^'.preg_quote($description, '/').'(?=$|\\s)/i';
            if (preg_match($pattern, $category, $matches)) {
                $category = $description;
                $note = trim(substr($value, strlen($matches[0])));
                break;
            }
        }

        if ($note === '' && preg_match('/^Refund\\s+of\\s+Cash\\s+Advance\\s*(?:-\\s*)?(.*)$/is', $category, $matches)) {
            $category = 'Refund of Cash Advance';
            $note = trim($matches[1]);
        }

        $aliases = [
            'payment for graduate school - balance' => 'Payment for Graduate School - Balance in full',
            'payment for school of law - balance' => 'Payment for School of Law - Balance in full',
        ];
        $normalized = Str::lower(trim($category));
        $category = $aliases[$normalized] ?? $category;

        $optionId = PaymentDetailOption::query()
            ->whereIn('payment_desc', PaymentDetailOption::CANONICAL_DESCRIPTIONS)
            ->whereRaw('LOWER(TRIM(payment_desc)) = ?', [Str::lower(trim($category))])
            ->value('id');

        if ($optionId === null && $note === '') {
            $note = 'Unmapped payment detail from import.';
        }

        return ['option_id' => $optionId, 'note' => $note, 'source_text' => $source, 'unresolved' => $optionId === null];
    }

    private function bankId(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        return BankAccountInfo::query()
            ->whereRaw('LOWER(TRIM(fund_cluster)) = ?', [Str::lower($value)])
            ->value('id');
    }

    private function uacsId(string $value): ?int
    {
        if ($value === '') {
            return null;
        } $code = trim(explode('-', $value, 2)[0]);

        return UACS::query()->where('uacs_object_code', $code)->orWhere('rca_code', $code)->value('id');
    }

    /** @return list<string> */
    private function externalLinks(array $row, ?array $response): array
    {
        $values = array_merge(array_values(array_filter($row, fn ($v, $k) => str_contains($k, 'refdoc') || str_contains($k, 'supportingdocument'), ARRAY_FILTER_USE_BOTH)), $response ? array_values(array_filter($response, fn ($v, $k) => str_contains($k, 'supportingdocument'), ARRAY_FILTER_USE_BOTH)) : []);

        return array_values(array_unique(array_filter($values, fn ($url) => filter_var($url, FILTER_VALIDATE_URL) && in_array(Str::lower(parse_url($url, PHP_URL_SCHEME) ?: ''), ['https'], true) && preg_match('/(drive\.google\.com|docs\.google\.com)/i',$url))));
    }
}
