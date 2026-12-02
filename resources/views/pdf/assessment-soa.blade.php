<!DOCTYPE html>
<html>
    <head>
        @php
            $selectedStudent = $ledgerStatement['selectedStudent'] ?? null;
            $studentName = $selectedStudent['name'] ?? 'Unknown Student';

        // Inline the compiled Tailwind entry so Browsershot does not need to
        // fetch CSS through the tunnel while generating the PDF.
        /*  <!-- $viteManifestPath = public_path('build/manifest.json');
        $viteManifest = is_file($viteManifestPath)
            ? json_decode(file_get_contents($viteManifestPath), true)
            : [];
        $tailwindCssFile = $viteManifest['resources/css/app.css']['file'] ?? null;
        $tailwindCssPath = $tailwindCssFile
            ? public_path('build/'.$tailwindCssFile)
            : null;
        $tailwindCss = $tailwindCssPath && is_file($tailwindCssPath)
            ? file_get_contents($tailwindCssPath)
            : ''; -->
            <!-- to use the code above, this is compiling the tailwindcss and then storing it in a variable to makeit work -->
            <!-- {!! $tailwindCss !!} --> */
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
            .signature-space {
                height: 40px;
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

    @php
        // Base64-embed the header image so it renders regardless of PDF engine.
        $headerImagePath = resource_path('views/pdf/norsu header.png');
        $headerImageBase64 = file_exists($headerImagePath)
            ? base64_encode(file_get_contents($headerImagePath))
            : null;

        // ── Real shape, from LedgerMatchingService::statementPayload() ──
        $selectedStudent = $ledgerStatement['selectedStudent'] ?? null;
        $records         = $ledgerStatement['records'] ?? collect();
        $summary         = $ledgerStatement['summary'] ?? [
            'totalCharges' => 0,
            'totalPayments' => 0,
            'outstandingBalance' => 0,
        ];
        $schoolYear = $ledgerStatement['schoolYear'] ?? '—';
        $semester   = $ledgerStatement['semester'] ?? '—';

        // authorized official
        $authorizedOfficial = $authOfficial['name'] ?? '—';
        $authorizedOfficialCourse = $authOfficial['course'] ?? '—';

        // user fetch
        $user = $preparedBy ?? '—';

        // Authorized Official for the signature block (fallback to defaults).
        $official = activeAuthorizedOfficial();
        $signatoryName = $official?->name ?? 'Maurice Anaver B. Dordado, CPA';
        $signatoryPosition = $official?->position ?? 'Head of Accounting/Division/Unit';

        // No "address" field exists anywhere in this payload or on AssessmentForm as loaded —
        // left out of the layout below. Add it back in if you have a real source for it.
        // $studentName = $selectedStudent['name']
        $studentId   = $selectedStudent['studentId'] ?? ($assessment['student_id'] ?? '—');
        $courseTitle = $assessment->course->course_desc ?? $assessment->course->code ?? '—';

        // "Units" isn't present in Assessment as loaded (only ->load(['course'])) or in the
        // ledger payload — guessing $assessment->units exists; confirm and adjust if not.
        $unitsRaw = $records->first()['units'] ?? '—';
        $units = is_numeric($unitsRaw)
            ? (string) (int) round((float) $unitsRaw)   // "10.00" -> "10"
            : ($unitsRaw ?: '—');

        $formNumber = $assessment->reference_number ?? $assessment->id;
    @endphp

    @if($headerImageBase64)
        <div class="header-container">
            <img
                class="header-logo"
                src="data:image/png;base64,{{ $headerImageBase64 }}"
                alt="NORSU Header"
            >
        </div>
    @endif

    <div class="title">Statement of Account</div>

    <table class="info-table">
        <tr>
            <!-- LEFT BLOCK -->
            <td style="width: 50%;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td class="info-label">Name:</td>
                        <td class="info-value">{{ $studentName }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Student ID:</td>
                        <td class="info-value">{{ $studentId }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Course:</td>
                        <td class="info-value">{{ $courseTitle }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Units:</td>
                        <td class="info-value">{{ $units }}</td>
                    </tr>
                </table>
            </td>
    
            <!-- RIGHT BLOCK -->
            <td style="width: 50%;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td class="info-label" style="width: 150px;">Assessment Form No:</td>
                        <td class="info-value" style="padding-left: 20px;">{{ $formNumber }}</td>
                    </tr>
                    <tr>
                        <td class="info-label" style="width: 150px;">Semester:</td>
                        <td class="info-value" style="padding-left: 20px;">{{ $semester }}</td>
                    </tr>
                    <tr>
                        <td class="info-label" style="width: 150px;">School Year:</td>
                        <td class="info-value" style="padding-left: 20px;">{{ $schoolYear }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="ledger-table">
        <thead>
            <tr>
                <th style="width: 10%;">Date</th>
                <th style="width: 10%;">Ref #</th>
                <th style="width: 15%;">Particulars</th>
                <th class="right" style="width: 10%;">Type</th>
                <th class="right" style="width: 10%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $record)
                @php
                    $isPayment = ($record['type'] ?? '') === 'Payment';
                    $amountValue = (float) ($record['amount'] ?? 0);
                    $amountDisplay = $isPayment
                        ? '- ' . number_format($amountValue, 2)
                        : number_format($amountValue, 2);
                @endphp
                <tr>
                    <td>{{ $record['transactionDate'] ? \Carbon\Carbon::parse($record['transactionDate'])->format('m/d/Y') : '—' }}</td>
                    <td>{{ $record['referenceNo'] ?? '' }}</td>
                    <td>{{ $record['particulars'] ?? '—' }}</td>
                    <td class="right">{{ $record['type'] ?? '—' }}</td>
                    <td class="right">{{ $amountDisplay }}</td>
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
                        <td style="padding-top: 15px;">Date: {{ date('n/j/Y') }}</td>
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
                        <td class="font-bold" style="padding-top: 20px;">{{ $authorizedOfficial }}, {{ $authorizedOfficialCourse }}</td>
                    </tr>
                    <tr>
                        <td>{{ $signatoryPosition }}</td>
                    </tr>
                    <tr>
                        <td style="padding-top: 15px;">Date: {{ date('n/j/Y') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Generated: {{ now('Asia/Manila')->format('Y-m-d h:i A') }} &bull; This is a computer-generated statement.
    </div>

</body>
</html>
