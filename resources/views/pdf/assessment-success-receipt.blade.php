<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        Assessment Receipt #{{ $assessmentForm->reference_number }}
    </title>
    {{--
        Legacy Tailwind manifest/CSS injection (kept for reference; Dompdf does
        not reliably support the generated utility CSS or modern declarations).

        @php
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
        {!! $tailwindCss !!}
    --}}
    <style>
        @page {
            size: A4;
            margin: 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #fff;
            color: #1f2937;
        }

        .page-container {
            width: 100%;
            max-width: 896px;
            margin: 0 auto;
            overflow: hidden;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            background: #ffffff;
        }

        .receipt-header {
            padding: 32px 24px;
            background: #2563eb;
            color: #ffffff;
            text-align: center;
        }

        .logo-container {
            text-align: center;
        }

        .logo-container img {
            width: 300px;
            height: auto;
        }

        .success-icon {
            position: relative;
            width: 80px;
            height: 80px;
            margin: 12px auto 0;
            border: 1px solid #dbeafe;
            border-radius: 50%;
            background: #5b8df0;
            text-align: center;
        }

        .check-mark {
            position: absolute;
            display: inline-block;
            color: #ffffff;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 52px;
            line-height: 1;
            font-weight: 700;
            top: 5px;
            left: 20px
        }

        .success-title {
            margin: 12px 0 0;
            color: #86efac;
            font-size: 24px;
            line-height: 32px;
            font-weight: 700;
        }

        .success-message {
            margin: 4px 0 0;
            color: #dbeafe;
            font-size: 14px;
            line-height: 20px;
        }

        .receipt-body {
            padding: 24px;
        }

        .reference-box {
            margin-bottom: 24px;
            padding: 20px;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            border-radius: 12px;
            text-align: center;
        }

        .label {
            display: block;
            color: #9ca3af;
            font-size: 10px;
            line-height: 14px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .reference-number {
            margin: 4px 0;
            color: #1d4ed8;
            font-family: 'Geist Mono', 'DejaVu Sans Mono', monospace !important;
            font-size: 24px;
            line-height: 32px;
            font-weight: bold;
            letter-spacing: 0.05em;
            word-wrap: break-word;
        }

        .hint {
            margin: 0;
            color: #9ca3af;
            font-size: 11px;
            line-height: 16px;
        }

        .detail-section {
            margin-bottom: 24px;
        }

        .section-heading {
            margin: 0 0 12px;
            padding-bottom: 8px;
            border-bottom: 1px solid #f3f4f6;
            color: #1e3a8a;
            font-size: 12px;
            line-height: 16px;
            font-weight: 700;
        }

        .contact-grid {
            margin: 0 -8px;
        }

        .identity-grid {
            margin: 0 -8px;
        }

        .assessment-grid {
            margin: 0 -8px;
        }

        .field-grid > div {
            padding-right: 8px;
            padding-left: 8px;
        }

        .field-grid .full-width {
            padding-left: 8px;
        }

        .field-grid .field-label {
            margin-top: 0;
        }

        .field-grid .field-value {
            display: inline;
        }

        .badge-field .field-label {
            margin-bottom: 4px;
        }

        .footer-note {
            margin: 0;
        }

        .section-heading svg {
            width: 16px;
            height: 16px;
            color: #2563eb;
            vertical-align: middle;
        }

        .field-grid {
            display: table;
            width: 100%;
            table-layout: fixed;
            font-size: 12px;
            line-height: 16px;
        }

        .field-grid > div {
            display: table-cell;
            padding-right: 16px;
            vertical-align: top;
        }

        .field-grid.two-columns > div {
            width: 50%;
        }

        .field-grid.three-columns > div {
            width: 33.333%;
        }

        .field-grid .full-width {
            display: block;
            width: 100%;
            margin-bottom: 12px;
            padding-right: 0;
        }

        .contact-grid {
            margin-bottom: 0;
        }

        .identity-grid {
            display: block;
        }

        .identity-grid > div {
            display: block;
            width: 100%;
            margin-bottom: 12px;
            padding-right: 0;
        }

        .assessment-grid {
            display: table;
        }

        .assessment-grid > div {
            display: table-cell;
            width: 33.333%;
            padding-right: 16px;
            vertical-align: top;
        }

        .field-label {
            display: block;
            margin-bottom: 4px;
            color: #9ca3af;
            font-size: 10px;
            line-height: 14px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .field-label svg {
            width: 12px;
            height: 12px;
            color: #9ca3af;
            vertical-align: middle;
        }

        .field-value {
            color: #1f2937;
            font-weight: 700;
            word-wrap: break-word;
        }

        .status-pill {
            display: inline-block;
            padding: 4px 12px;
            border: 1px solid;
            border-radius: 999px;
            font-weight: 700;
        }

        .status-green {
            border-color: #a7f3d0;
            background: #d1fae5;
            color: #047857;
        }

        .status-blue {
            border-color: #bfdbfe;
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-amber {
            border-color: #fde68a;
            background: #fef3c7;
            color: #b45309;
        }

        .status-neutral {
            border-color: #e2e8f0;
            background: #f1f5f9;
            color: #334155;
        }

        .receipt-footer {
            padding-top: 8px;
            border-top: 1px solid #f3f4f6;
            text-align: center;
        }

        @media print {
            body {
                background: #ffffff;
            }

            .page-container {
                box-shadow: none;
            }
        }
    </style>
</head>

<body>
    {{-- Legacy utility classes: body bg-gray-100; page-container mx-auto max-w-4xl overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-lg; header relative rounded-b-2xl rounded-t-2xl bg-linear-to-b from-blue-600 to-blue-400 px-6 py-8 text-center text-white --}}
    <div class="page-container">
        <!-- Header -->
        <div class="receipt-header">

            <!-- NORSU Logo -->
            <div class="logo-container">
                <img
                    src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('finance_logo1.png'))) }}"
                    alt="NORSU Logo"
                    style="width: 300px; height: auto;"
                >
            </div>

            <!-- Success Icon -->
            <div class="success-icon">
                <span class="check-mark" aria-label="Success">✓</span>
            </div>

            <h2 class="success-title">
                Submission Successful!
            </h2>

            <p class="success-message">
                Your assessment request has been submitted successfully.
            </p>

        </div>


        <!-- Receipt Body -->
        {{-- Legacy utility classes: space-y-6 p-6 --}}
        <div class="receipt-body">


            <!-- Reference Number -->
            <div class="reference-box">

                <p class="label">
                    Reference Number
                </p>

                <p class="reference-number">
                    {{ $assessmentForm->reference_number }}
                </p>

                <p class="hint">
                    Please keep this reference number for tracking your request.
                </p>

            </div>


            <!-- Contact Information -->
            <div class="detail-section">

                {{-- Legacy classes: mb-3 flex items-center gap-1.5 border-b border-gray-100 pb-2 text-xs font-bold text-blue-900 --}}
                <h3 class="section-heading">

                    <x-lucide-user />

                    Contact Information

                </h3>

                {{-- Legacy classes: grid grid-cols-2 gap-4 text-xs --}}
                <div class="field-grid two-columns contact-grid">

                    <!-- Email -->
                    <div>

                        {{-- Legacy classes: flex items-center gap-1 text-[10px] font-bold uppercase text-gray-400 --}}
                        <span class="field-label">

                            <x-lucide-mail />

                            Email

                        </span>

                        {{-- Legacy classes: break-all font-bold text-gray-800 --}}
                        <span class="field-value">
                            {{ $assessmentForm->email }}
                        </span>

                    </div>


                    <!-- Contact Number -->
                    <div>

                        {{-- Legacy classes: flex items-center gap-1 text-[10px] font-bold uppercase text-gray-400 --}}
                        <span class="field-label">

                            <x-lucide-phone />

                            Contact Number

                        </span>

                        <span class="field-value">

                            @if ($assessmentForm->contact_num)
                                {{ substr($assessmentForm->contact_num, 0, 4) }}
                                {{ substr($assessmentForm->contact_num, 4, 3) }}
                                {{ substr($assessmentForm->contact_num, 7, 4) }}
                            @else
                                N/A
                            @endif

                        </span>

                    </div>

                </div>

            </div>


            <!-- Identity Details -->
            <div class="detail-section">

                <h3 class="section-heading">

                    <x-lucide-id-card />

                    Identity Details

                </h3>


                {{-- Legacy classes: grid grid-cols-2 gap-x-4 gap-y-3 text-xs --}}
                <div class="field-grid two-columns identity-grid">

                    <!-- Full Name -->
                    <div class="full-width">

                        <span class="field-label">
                            Full Name
                        </span>

                        <span class="field-value">

                            {{ $assessmentForm->last_name
                                ? $assessmentForm->last_name . ','
                                : ''
                            }}

                            {{ $assessmentForm->first_name }}

                            {{ $assessmentForm->middle_name }}

                        </span>

                    </div>

                    <!-- student id -->
                    <div class="full-width">

                        <span class="field-label">

                            <x-lucide-hash class="small-icon" />

                            Student ID

                        </span>

                        <span class="field-value">
                            {{ $assessmentForm->student_id }}
                        </span>

                    </div>

                    <!-- Address -->
                    <div class="full-width">

                        <span class="field-label">

                            <x-lucide-map-pin class="small-icon" />

                            Address

                        </span>

                        <span class="field-value">
                            {{ $assessmentForm->address }}
                        </span>

                    </div>


                    <!-- Course -->
                    <div class="full-width">

                        <span class="field-label">
                            Course
                        </span>

                        <span class="field-value">
                            {{ $assessmentForm->course->course_desc ?? 'N/A' }}
                        </span>

                    </div>

                </div>

            </div>


            <!-- Assessment Details -->
            <div class="detail-section">

                <h3 class="section-heading">

                    <x-lucide-receipt />

                    Assessment Details

                </h3>


                <div class="field-grid assessment-grid">


                    <!-- Enrolled Under -->
                    <div>

                        {{-- Legacy classes: mb-1 block text-[10px] font-bold uppercase text-gray-400 --}}
                        <span class="field-label">
                            Enrolled Under
                        </span>

                        @php
                            $enrolledUnderClass = match ($assessmentForm->enrolled_under) {
                                'Undergraduate' => 'status-green',
                                'Graduate' => 'status-blue',
                                'School of Law' => 'status-amber',
                                default => 'status-neutral',
                            };
                        @endphp

                        <span class="status-pill {{ $enrolledUnderClass }}">
                            {{ $assessmentForm->enrolled_under ?? 'N/A' }}
                        </span>

                    </div>


                    <!-- Semester -->
                    <div>

                        {{-- Legacy classes: mb-1 block text-[10px] font-bold uppercase text-gray-400 --}}
                        <span class="field-label">
                            Semester
                        </span>

                        @php
                            $semesterClass = match ($assessmentForm->semester) {
                                'First Semester' => 'status-green',
                                'Second Semester' => 'status-blue',
                                'Summer' => 'status-amber',
                                default => 'status-neutral',
                            };
                        @endphp

                        {{-- Legacy classes: inline-block rounded-full px-3 py-1 font-bold --}}
                        <span class="status-pill {{ $semesterClass }}">
                            {{ $assessmentForm->semester ?? 'N/A' }}
                        </span>

                    </div>


                    <!-- School Year -->
                    <div>

                        {{-- Legacy classes: mb-1 block text-[10px] font-bold uppercase text-gray-400 --}}
                        <span class="field-label">
                            School Year Last Attended
                        </span>

                        <span class="status-pill status-neutral">
                            {{ $assessmentForm->sy_last_attended ?? 'N/A' }}
                        </span>

                    </div>

                </div>

            </div>


            <!-- Timestamp Footer -->
            <div class="receipt-footer">

                <p class="hint">

                    Submitted on:

                    {{ $assessmentForm->created_at?->setTimezone('Asia/Manila')->format('F d, Y \a\t h:i A') }}

                </p>

            </div>

        </div>

    </div>

</body>
</html>
