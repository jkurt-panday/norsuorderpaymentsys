<!DOCTYPE html>
<html>
    <head>
        @php
            $selectedStudent = $ledgerStatement['selectedStudent'] ?? null;
            $studentName = $selectedStudent['name'] ?? 'Unknown Student';

            // Inline the compiled Tailwind entry so Browsershot does not need to
            // fetch CSS through the tunnel while generating the PDF.
            $viteManifestPath = public_path('build/manifest.json');
            $viteManifest = is_file($viteManifestPath)
                ? json_decode(file_get_contents($viteManifestPath), true)
                : [];
            $tailwindCssFile = $viteManifest['resources/css/app.css']['file'] ?? null;
            $tailwindCssPath = $tailwindCssFile
                ? public_path('build/'.$tailwindCssFile)
                : null;
            $tailwindCss = $tailwindCssPath && is_file($tailwindCssPath)
                ? file_get_contents($tailwindCssPath)
                : '';
        @endphp

        <meta charset="utf-8">
        <title>Statement of Account - {{ $studentName }}</title>
        <style>
            @page { size: A4; margin: 12mm; }
            {!! $tailwindCss !!}
        </style>
    </head>
<body class="text-[11px] w-full min-w-200 text-gray-900 font-sans">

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
            // ?? trim(($assessment->first_name ?? '') . ' ' . ($assessment->last_name ?? '')) ?: '—';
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
        <div class="flex justify-center mb-2">
            <img
                class="w-full max-w-151.25"
                src="data:image/png;base64,{{ $headerImageBase64 }}"
                alt="NORSU Header"
            >
        </div>
    @endif

    <h1 class="text-center font-bold text-2xl my-4">Statement of Account</h1>

    
    <table class="w-full mb-3 text-[16px]">
        <tr>
            <!-- LEFT BLOCK -->
            <td class="w-1/2 align-top">
                <table class="w-full">
                    <tr>
                        <td class="font-bold w-28 py-0.5">Name:</td>
                        <td class="italic py-0.5">{{ $studentName }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold py-0.5">Student ID:</td>
                        <td class="italic py-0.5">{{ $studentId }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold py-0.5">Course:</td>
                        <td class="italic py-0.5">{{ $courseTitle }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold py-0.5">Units:</td>
                        <td class="italic py-0.5">{{ $units }}</td>
                    </tr>
                </table>
            </td>
    
            <!-- RIGHT BLOCK -->
            <td class="w-1/2 align-top">
                <table class="w-full">
                    <tr>
                        <td class="font-bold w-45 py-0.5">Assessment Form No:</td>
                        <td class="italic py-0.5">{{ $formNumber }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold py-0.5">Semester:</td>
                        <td class="italic py-0.5">{{ $semester }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold py-0.5">School Year:</td>
                        <td class="italic py-0.5">{{ $schoolYear }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>


    <table class="w-full border-b border-t border-black border-collapse mt-1.5 text-[1rem]">
        <thead>
            <tr class="border-b-2 border-black">
                <th class="text-left px-1.5 py-1 w-[10%]">Date</th>
                <th class="text-left px-1.5 py-1 w-[10%]">Ref #</th>
                <th class="text-left px-1.5 py-1 w-[10%]">Particulars</th>
                <th class="text-right px-1.5 py-1 w-[10%]">Type</th>
                <th class="text-right px-1.5 py-1 w-[10%]">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $record)
                @php
                    // amount is always positive/abs in the payload — 'type' carries the sign meaning.
                    $isPayment = ($record['type'] ?? '') === 'Payment';
                    $amountValue = (float) ($record['amount'] ?? 0);
                    $amountDisplay = $isPayment
                        ? '- ' . number_format($amountValue, 2)
                        : number_format($amountValue, 2);
                @endphp
                <tr class="border-b">
                    <td class="px-1.5 py-1">{{ $record['transactionDate'] ? \Carbon\Carbon::parse($record['transactionDate'])->format('m/d/Y') : '—' }}</td>
                    <td class="px-1.5 py-1">{{ $record['referenceNo'] ?? '' }}</td>
                    <td class="px-1.5 py-1">{{ $record['particulars'] ?? '—' }}</td>
                    <td class="text-right px-1.5 py-1">{{ $record['type'] ?? '—' }}</td>
                    <td class="text-right px-1.5 py-1">{{ $amountDisplay }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="italic text-gray-500 px-1.5 py-3">No matching ledger records found.</td>
                </tr>
            @endforelse

            <tr class="border-t-2 border-black font-bold">
                <td colspan="2"></td>
                <!-- <td class="text-right px-1.5 py-1.5">Total Payments</td> -->
                <!-- <td class="text-right px-1.5 py-1.5">{{ number_format($summary['totalPayments'] ?? 0, 2) }}</td> -->
                <td colspan="2" class="text-right px-1.5 py-1.5">Outstanding Balance</td>
                <td class="text-right px-1.5 py-1.5">{{ number_format($summary['outstandingBalance'] ?? 0, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="w-full mt-20 text-[16px]">
        <tr>
            <td class="w-1/2 align-top px-2.5">
                Prepared By
    
                <div class="text-left mt-10">
                    (SGD)
                </div>
    
                <div class="font-bold mt-6">
                    {{ $user }}
                </div>
    
                <div class="mt-1">
                    Accounting Staff
                </div>

                <div class="">
                    &nbsp;
                </div>
    
                <div class="mt-3.5">
                    Date: {{ date('n/j/Y') }}
                </div>
            </td>
    
            <td class="w-1/2 align-top px-2.5">
                Certified Correct
    
                <div class="text-left mt-10">
                    (SGD)
                </div>
    
                <div class="font-bold mt-6">
                    {{ $authorizedOfficial }}, {{ $authorizedOfficialCourse }}
                </div>

                <div class="mt-1">
                    {{ $signatoryPosition }}
                </div>
    
                <div class="">
                    Authorized Official
                </div>
    
                <div class="mt-3.5">
                    Date: {{ date('n/j/Y') }}
                </div>
            </td>
        </tr>
    </table>

    <div class="mt-8 text-center italic text-xs text-gray-500">
        Generated: {{ now('Asia/Manila')->format('Y-m-d h:i A') }} &bull; This is a computer-generated statement.
    </div>

    <!-- <pre>{{ json_encode(get_defined_vars(), JSON_PRETTY_PRINT) }}</pre> -->
</body>
</html>
