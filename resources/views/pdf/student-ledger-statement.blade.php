<!DOCTYPE html>
<html>
    <head>
        @php
            // ── Variable & Logic Extraction ──
            $normalizeText = static fn ($value) => str_replace(['−', '–', '—'], '-', (string) ($value ?? ''));
            $firstRecord   = $records->first();
            $cleanAmount   = static fn ($val) => abs((float) preg_replace('/[^\d.]/', '', (string) ($val ?? 0)));
            $studentName   = $studentName ?? '—';
            $generatedAt   = $generatedAt ?? now()->format('n/j/Y');

            // ── Universal property extractor (objects AND arrays) ──
            $getProp = static function ($obj, array $keys) {
                if (!$obj) return null;
                foreach ($keys as $key) {
                    if (is_object($obj) && isset($obj->{$key}) && $obj->{$key} !== '') {
                        return $obj->{$key};
                    }
                    if (is_array($obj) && isset($obj[$key]) && $obj[$key] !== '') {
                        return $obj[$key];
                    }
                }
                return null;
            };

            $studentNumber = $firstRecord ? $getProp($firstRecord, ['studentNumber', 'student_number']) : null;
            $studentId     = $studentNumber ?? '—';

            $courseCode = $firstRecord ? $getProp($firstRecord, ['course', 'courseCode', 'course_code']) : null;
            $courseDesc = $firstRecord ? ($getProp($firstRecord, ['courseDesc', 'course_desc']) ?? $courseCode) : null;
            $courseDesc = $courseDesc ?? '—';

            $semesterOrder = [
                'First Semester'  => 1,
                'Second Semester' => 2,
                'Summer'          => 3,
                'Midyear'         => 3,
            ];

            $schoolYears = [];
            $semesters   = [];
            $courses     = [];

            foreach ($records as $r) {
                $sy   = $getProp($r, ['schoolYear', 'school_year']);
                $sem  = $getProp($r, ['semester', 'semester_short']);
                $crs  = $getProp($r, ['course', 'courseCode', 'course_code']);

                if ($sy  && !in_array($sy,  $schoolYears, true)) $schoolYears[] = $sy;
                if ($sem && !in_array($sem, $semesters,   true)) $semesters[]   = $sem;
                if ($crs && !in_array($crs, $courses,     true)) $courses[]     = $crs;
            }

            usort($semesters, fn ($a, $b) => ($semesterOrder[$a] ?? 99) <=> ($semesterOrder[$b] ?? 99));
            sort($schoolYears);
            sort($courses);

            $schoolYear    = $schoolYears ? implode(', ', $schoolYears) : '—';
            $semesterLabel = $semesters   ? implode(', ', $semesters)   : '—';
            $courseDisplay = count($courses) > 1 ? implode(', ', $courses) : $courseDesc;

            $units = $firstRecord ? ($getProp($firstRecord, ['units']) ?? '—') : '—';
            $studentObj = $student ?? null;
            $studentId = $getProp($studentObj, ['student_number'])
                ?? ($studentObj->id ?? null)
                ?? ($assessment['student_id'] ?? null)
                ?? ($getProp($firstRecord, ['studentNumber', 'student_number', 'studentId', 'student_id', 'studentNo']) ?? '—');
            
            $formNumber = $getProp($firstRecord, ['referenceNo', 'reference_no']) ?? '—';

            $isPayment = static function ($record) use ($getProp) {
                $rawType = strtoupper(trim((string) ($getProp($record, ['arPayment', 'entry_type', 'ar_payment', 'type']) ?? '')));
                return in_array($rawType, ['PAYMENT', 'P', 'PAYMENR', 'SETTLED', 'ADJUSTMENT', 'ADJ'])
                    || str_contains($rawType, 'ADJUST')
                    || str_contains($rawType, 'PAY');
            };

            $formatAmount = static function ($record) use ($cleanAmount, $isPayment, $getProp) {
                $amountVal = $getProp($record, ['amount']) ?? 0;
                $amount = $cleanAmount($amountVal);

                if ($isPayment($record)) {
                    return '- ' . number_format($amount, 2);
                }
                return number_format($amount, 2);
            };

            $headerImagePath = resource_path('views/pdf/norsu header.png');
            $headerImageBase64 = file_exists($headerImagePath)
                ? base64_encode(file_get_contents($headerImagePath))
                : null;

            $user               = $preparedBy ?? '—';
            $official           = activeAuthorizedOfficial();
            $signatoryName      = $official?->name ?? 'Maurice Anaver B. Dordado, CPA';
            $authofficialcourse = $official?->course ?? 'CPA';
            $signatoryPosition  = $official?->position ?? 'Head of Accounting/Division/Unit';
        @endphp

        <meta charset="utf-8">
        <title>Statement of Account - {{ $studentName }}</title>
        <style>
            @page { size: A4; margin: 12mm; }
            body {
                font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
                font-size: 11pt;
                color: #111827;
                line-height: 1.4;
                margin: 0;
                padding: 0;
            }
            .text-center { text-align: center; }
            .text-right { text-align: right; }
            .text-left { text-align: left; }
            .left { text-align: left; }
            .right { text-align: right; }
            .font-bold { font-weight: bold; }
            .italic { font-style: italic; }
            .text-xs { font-size: 9pt; }
            .text-gray { color: #6b7280; }
            
            /* Header logo container */
            .header-container {
                text-align: center;
                margin-bottom: 10px;
            }
            .header-logo {
                max-width: 550px;
                width: 100%;
                height: auto;
            }

            /* Title */
            .title {
                text-align: center;
                font-weight: bold;
                font-size: 16pt;
                margin: 15px 0 20px 0;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }

            /* Info Tables */
            .info-table {
                width: 100%;
                margin-bottom: 15px;
                font-size: 10.5pt;
                border-collapse: collapse;
            }
            .info-table td {
                vertical-align: top;
                padding: 2px 0;
            }
            .info-label {
                font-weight: bold;
                width: 130px;
                padding-right: 10px;
            }
            .info-value {
                font-style: italic;
            }

            /* Ledger Table */
            .ledger-table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 10px;
                font-size: 10.5pt;
            }
            .ledger-table th {
                border-top: 1px solid #000;
                border-bottom: 2px solid #000;
                text-align: left;
                padding: 6px 8px;
                font-weight: bold;
            }
            .ledger-table th.right, .ledger-table td.right {
                text-align: right;
            }
            .ledger-table td {
                padding: 6px 8px;
                border-bottom: 1px solid #e5e7eb;
                vertical-align: middle;
            }
            .ledger-total-row td {
                border-top: 2px solid #000;
                border-bottom: 2px solid #000;
                font-weight: bold;
                padding: 8px;
            }

            /* Signatures Section */
            .signature-table {
                width: 100%;
                margin-top: 40px;
                font-size: 10.5pt;
                border-collapse: collapse;
            }
            .signature-cell {
                width: 50%;
                vertical-align: top;
                padding: 0 15px;
            }
            .signatory-name {
                font-weight: bold;
                margin-top: 20px;
            }

            /* Footer note */
            .footer-note {
                margin-top: 30px;
                text-align: center;
                font-style: italic;
                font-size: 9pt;
                color: #6b7280;
            }
        </style>
    </head>
<body>

    @if($headerImageBase64)
        <div class="header-container">
            <img
                class="header-logo"
                src="{{ str_starts_with($headerImageBase64, 'data:') ? $headerImageBase64 : 'data:image/png;base64,' . $headerImageBase64 }}"
                alt="NORSU Header"
            >
        </div>
    @endif

    <div class="title">Statement of Account</div>

    <!-- Info Block -->
    <table class="info-table">
        <tr>
            <!-- Left Block -->
            <td style="width: 50%;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td class="info-label">Name:</td>
                        <td class="info-value">{{ $normalizeText($studentName) }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Student ID:</td>
                        <td class="info-value">{{ $studentId }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Course:</td>
                        <td class="info-value">{{ $normalizeText($courseCode) }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Units:</td>
                        <td class="info-value">{{ $normalizeText($units) }}</td>
                    </tr>
                </table>
            </td>

            <!-- Right Block -->
            <td style="width: 50%;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td class="info-label" style="width: 150px;">Assessment Form No:</td>
                        <td class="info-value" style="padding-left: 20px;">{{ $formNumber }}</td>
                    </tr>
                    <tr>
                        <td class="info-label" style="width: 150px;">Semester:</td>
                        <td class="info-value" style="padding-left: 20px;">{{ $normalizeText($semesterLabel) }}</td>
                    </tr>
                    <tr>
                        <td class="info-label" style="width: 150px;">School Year:</td>
                        <td class="info-value" style="padding-left: 20px;">{{ $normalizeText($schoolYear) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Ledger Table Layout -->
    <table class="ledger-table">
        <thead>
            <tr>
                <th style="width: 15%;">Date</th>
                <th style="width: 20%;">Ref #</th>
                <th style="width: 25%;">Particulars</th>
                <th class="right" style="width: 20%;">Type</th>
                <th class="right" style="width: 20%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $r)
                @php
                    $txDate  = $getProp($r, ['transactionDate', 'transaction_date']);
                    $txDateDisplay = $txDate instanceof \DateTimeInterface
                        ? $txDate->format('m/d/Y')
                        : ($txDate ? \Carbon\Carbon::parse($txDate)->format('m/d/Y') : '—');
                    $refNo   = $getProp($r, ['referenceNo', 'reference_or_jev_number']) ?? '';
                    $part    = $getProp($r, ['particulars']) ?? '—';
                    $rawType = strtoupper(trim((string) ($getProp($r, ['arPayment', 'entry_type', 'type']) ?? '')));
                    $isAdj   = str_contains($rawType, 'ADJUST');
                    $isPay   = $isPayment($r);

                    $type = match (true) {
                        $isAdj            => 'ADJUSTMENT',
                        $isPay            => 'PAYMENT',
                        $rawType === 'AR' => 'CHARGE',
                        $rawType === ''   => 'CHARGE',
                        default           => $rawType,
                    };
                @endphp
                <tr>
                    <td>{{ $normalizeText($txDateDisplay) }}</td>
                    <td>{{ $normalizeText($refNo) }}</td>
                    <td>{{ $normalizeText($part) }}</td>
                    <td class="right">{{ $type }}</td>
                    <td class="right">{{ $formatAmount($r) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="italic text-gray" style="padding: 15px 8px;">No matching ledger records found.</td>
                </tr>
            @endforelse

            <tr class="ledger-total-row">
                <td colspan="2"></td>
                <td colspan="2" class="right">Outstanding Balance</td>
                <td class="right">{{ number_format($summary['outstandingBalance'] ?? 0, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <!-- Dual Signatory Section -->
    <table class="info-table" style="margin-top: 40px;">
        <tr>
            <!-- LEFT BLOCK -->
            <td style="width: 50%;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td>Prepared By</td>
                    </tr>
                    <tr>
                        <td style="padding-top: 15px; font-style: italic; color: #4b5563;">(SGD)</td>
                    </tr>
                    <tr>
                        <td class="font-bold" style="padding-top: 20px;">{{ $user }}</td>
                    </tr>
                    <tr>
                        <td>Accounting Staff</td>
                    </tr>
                    <tr>
                        <td style="padding-top: 15px;">Date: {{ now('Asia/Manila')->format('n/j/Y') }}</td>
                    </tr>
                </table>
            </td>

            <!-- RIGHT BLOCK -->
            <td style="width: 50%;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td>Certified Correct</td>
                    </tr>
                    <tr>
                        <td style="padding-top: 15px; font-style: italic; color: #4b5563;">(SGD)</td>
                    </tr>
                    <tr>
                        <td class="font-bold" style="padding-top: 20px;">{{ $signatoryName }}, {{ $authofficialcourse }}</td>
                    </tr>
                    <tr>
                        <td>{{ $signatoryPosition }}</td>
                    </tr>
                    <tr>
                        <td style="padding-top: 15px;">Date: {{ now('Asia/Manila')->format('n/j/Y') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Generated By Footer Tag -->
    <div class="footer-note">
        Generated: {{ now('Asia/Manila')->format('Y-m-d h:i A') }} &bull; This is a computer-generated statement. No signature required.
    </div>
</body>
</html>
