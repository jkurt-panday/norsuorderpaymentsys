<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt #{{ $formInput->reference_number }}</title>
    {{-- Legacy Tailwind manifest/CSS injection (disabled for Dompdf). --}}
    {{--
    @php
        $viteManifestPath = public_path('build/manifest.json');
        $viteManifest = is_file($viteManifestPath) ? json_decode(file_get_contents($viteManifestPath), true) : [];
        $tailwindCssFile = $viteManifest['resources/css/app.css']['file'] ?? null;
        $tailwindCssPath = $tailwindCssFile ? public_path('build/'.$tailwindCssFile) : null;
        $tailwindCss = $tailwindCssPath && is_file($tailwindCssPath) ? file_get_contents($tailwindCssPath) : '';
    @endphp
    --}}
    <style>
        @page {
            size: A4;
            margin: 12mm;
        }

        html,
        body {
            margin: 0;
            padding: 0;
        }

        body {
            background: #f3f4f6;
            color: #1f2937;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
        }

        .page-container {
            overflow: hidden;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
        }

        .receipt-header {
            padding: 24px;
            background: #2563eb;
            color: #fff;
            text-align: center;
        }

        .success-icon {
            position: relative;
            width: 80px;
            height: 80px;
            margin: 0 auto 12px;
            border: 1px solid #dbeafe;
            border-radius: 50%;
            background: #5b8df0;
            text-align: center;
        }

        .logo-wrap {
            margin-bottom: 16px;
        }

        .receipt-logo {
            width: 300px;
            height: 60px;
        }

        .receipt-title {
            margin: 0 0 4px;
            color: #86efac;
            font-size: 20px;
            font-weight: bold;
        }

        .check-mark {
            position: absolute;
            display: inline-block;
            color: #ffffff;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 52px;
            line-height: 58px;
            font-weight: 700;
            left: 21px;
        }

        .receipt-subtitle {
            margin: 0;
            color: #dbeafe;
            font-size: 12px;
        }

        .receipt-body {
            padding: 24px;
        }

        .reference-box {
            margin-bottom: 24px;
            padding: 16px;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            border-radius: 10px;
            text-align: center;
        }

        .reference-label,
        .field-label {
            display: block;
            margin-bottom: 4px;
            color: #9ca3af;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .reference-number {
            margin: 4px 0;
            color: #2563eb;
            font-family: 'Geist Mono', 'DejaVu Sans Mono', monospace;
            font-size: 24px;
            font-weight: bold;
        }

        .reference-help,
        .muted-text {
            color: #9ca3af;
            font-size: 11px;
        }

        .details-section {
            margin-bottom: 24px;
        }

        .section-heading {
            margin: 0 0 12px;
            padding-bottom: 8px;
            border-bottom: 1px solid #f3f4f6;
            color: #1e3a8a;
            font-size: 12px;
            font-weight: bold;
        }

        .receipt-icon {
            width: 16px;
            height: 16px;
            color: #2563eb;
            vertical-align: middle;
        }

        .small-icon {
            width: 12px;
            height: 12px;
            color: #9ca3af;
            vertical-align: middle;
        }

        .field-grid {
            display: table;
            width: 100%;
            margin: -12px -16px;
            border-spacing: 16px 12px;
        }

        .field-row {
            display: table-row;
        }

        .field-cell {
            display: table-cell;
            width: 50%;
            vertical-align: top;
        }

        .field-cell-wide {
            display: block;
            width: 100%;
        }

        .field-value {
            display: block;
            color: #1f2937;
            font-size: 12px;
            font-weight: bold;
            word-wrap: break-word;
        }

        .request-badge {
            display: inline-block;
            margin-top: 2px;
            padding: 4px 12px;
            border: 1px solid;
            border-radius: 999px;
            font-size: 10px;
            line-height: 12px;
            font-weight: 700;
        }

        .request-badge-new {
            background: #d1fae5;
            border: 1px solid #a7f3d0;
            color: #047857;
        }

        .request-badge-reissue {
            background: #dbeafe;
            border: 1px solid #bfdbfe;
            color: #1d4ed8;
        }

        .amount {
            display: block;
            color: #2563eb;
            font-size: 16px;
            font-weight: bold;
        }

        .peso-sign {
            font-family: 'DejaVu Sans', sans-serif;
        }

        .document-row {
            margin-bottom: 8px;
            padding: 8px;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            border-radius: 7px;
        }

        .document-icon {
            width: 20px;
            height: 20px;
            color: #6b7280;
            vertical-align: middle;
        }

        .document-name {
            color: #1f2937;
            font-size: 12px;
            font-weight: bold;
        }

        .receipt-footer {
            padding-top: 8px;
            border-top: 1px solid #f3f4f6;
            text-align: center;
        }
    </style>
</head>
<body>
    {{-- Legacy class: bg-gray-100 --}}
    <div class="page-container">
        <!-- Header Banner -->
        {{-- Legacy class: bg-linear-to-b from-blue-500 to-blue-600 text-white text-center p-6 relative --}}
        <div class="receipt-header">
            {{-- Legacy class: flex items-center justify-center gap-2 mb-4 --}}
            <div class="logo-wrap">
                <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('finance_logo1.png'))) }}" alt="NORSU Logo" class="receipt-logo" style="width: 300px; height: 60px;" />
            </div>
            {{-- Legacy commented check icon: w-12 h-12 bg-white/20 rounded-full flex items-center justify-center mx-auto mb-2 backdrop-blur-sm border border-white/30 --}}
            {{-- Legacy Lucide icon kept for reference: <div><x-lucide-check class="w-7 h-7 text-white" /></div> --}}
            <div class="success-icon"><span class="check-mark" aria-label="Success">✓</span></div>
            {{-- Legacy class: text-xl font-bold text-green-300 --}}
            <h2 class="receipt-title">Submission Successful!</h2>
            {{-- Legacy class: text-xs text-blue-100 mt-1 --}}
            <p class="receipt-subtitle">Your order of payment request has been submitted successfully.</p>
        </div>

        <!-- Receipt Body Content -->
        {{-- Legacy class: p-6 space-y-6 --}}
        <div class="receipt-body">
            <!-- Reference Number -->
            {{-- Legacy class: bg-blue-50/60 border border-blue-100 rounded-xl p-4 text-center --}}
            <div class="reference-box">
                {{-- Legacy class: text-[10px] font-semibold text-gray-400 uppercase tracking-wider --}}
                <p class="reference-label">Reference Number</p>
                {{-- Legacy class: text-2xl font-black text-blue-600 my-1 --}}
                <p class="reference-number">{{ $formInput->reference_number }}</p>
                {{-- Legacy class: text-[11px] text-gray-400 --}}
                <p class="reference-help">Please keep this reference number for tracking your request.</p>
            </div>

            <!-- Contact Information -->
            <div class="details-section">
                {{-- Legacy class: text-xs font-bold text-blue-900 flex items-center gap-1.5 border-b border-gray-100 pb-2 mb-3 --}}
                <h3 class="section-heading"><x-lucide-user class="receipt-icon" /> Contact Information</h3>
                {{-- Legacy class: grid grid-cols-2 gap-4 text-xs --}}
                <div class="field-grid">
                    <div class="field-row">
                        <div class="field-cell">
                            {{-- Legacy class: flex items-center gap-1 text-[10px] font-bold text-gray-400 uppercase --}}
                            <span class="field-label"><x-lucide-mail class="small-icon" /> Email</span>
                            {{-- Legacy class: font-bold text-gray-800 break-all --}}
                            <span class="field-value">{{ $formInput->email }}</span>
                        </div>
                        <div class="field-cell">
                            {{-- Legacy class: flex items-center gap-1 text-[10px] font-bold text-gray-400 uppercase --}}
                            <span class="field-label"><x-lucide-phone class="small-icon" /> Contact Number</span>
                            {{-- Legacy class: font-bold text-gray-800 --}}
                            <span class="field-value">{{ substr($formInput->contact_num, 0, 4) }} {{ substr($formInput->contact_num, 4, 3) }} {{ substr($formInput->contact_num, 7, 4) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Identity Details -->
            <div class="details-section">
                {{-- Legacy class: text-xs font-bold text-blue-900 flex items-center gap-1.5 border-b border-gray-100 pb-2 mb-3 --}}
                <h3 class="section-heading"><x-lucide-id-card class="receipt-icon" /> Identity Details</h3>
                {{-- Legacy class: grid grid-cols-2 gap-y-3 gap-x-4 text-xs --}}
                <div class="field-grid">
                    <div class="field-row"><div class="field-cell field-cell-wide">
                        {{-- Legacy class: block text-[10px] font-bold text-gray-400 uppercase --}}
                        <span class="field-label">Full Name / Agency / Office / Project</span>
                        {{-- Legacy class: font-bold text-gray-800 --}}
                        <span class="field-value">{{ $formInput->lastname_or_agency }}, {{ $formInput->firstname_or_office }} {{ $formInput->middlename_or_project }}</span>
                    </div></div>
                    <div class="field-row">
                        <div class="field-cell"><span class="field-label">Office / College</span><span class="field-value">{{ $formInput->office_or_college }}</span></div>
                        <div class="field-cell"><span class="field-label">Position / Designation</span><span class="field-value">{{ $formInput->position_or_designation }}</span></div>
                    </div>
                    <div class="field-row"><div class="field-cell field-cell-wide">
                        {{-- Legacy class: flex items-center gap-1 text-[10px] font-bold text-gray-400 uppercase --}}
                        <span class="field-label"><x-lucide-map-pin class="small-icon" /> Address</span>
                        <span class="field-value">{{ $formInput->address }}</span>
                    </div></div>
                </div>
            </div>

            <!-- Request Details -->
            <div class="details-section">
                {{-- Legacy class: text-xs font-bold text-blue-900 flex items-center gap-1.5 border-b border-gray-100 pb-2 mb-3 --}}
                <h3 class="section-heading"><x-lucide-receipt class="receipt-icon" /> Request Details</h3>
                {{-- Legacy class: grid grid-cols-2 gap-y-3 gap-x-4 text-xs --}}
                <div class="field-grid">
                    <div class="field-row">
                        <div class="field-cell">
                            <span class="field-label">Request Type</span>
                            @php
                                $requestBadgeClass = match ($formInput->request_type) {
                                    'New Request' => 'request-badge request-badge-new',
                                    'Re-issue Request' => 'request-badge request-badge-reissue',
                                };
                            @endphp
                            {{-- Legacy classes: bg-emerald-100 text-emerald-700 border border-emerald-200 px-4 rounded-full font-bold p-1 / bg-blue-100 text-blue-700 border border-blue-200 px-4 rounded-full font-bold p-1 --}}
                            <span class="{{ $requestBadgeClass }}">{{ $formInput->request_type }}</span>
                        </div>
                        <div class="field-cell"><span class="field-label">Amount</span><span class="amount"><span class="peso-sign">P</span> {{ number_format($formInput->amount, 2) }}</span></div>
                    </div>
                    <div class="field-row">
                        <div class="field-cell"><span class="field-label">Membership Type</span><span class="field-value">{{ $formInput->membership->member_code ?? 'N/A' }}</span></div>
                        <div class="field-cell"><span class="field-label">Payment Details</span><span class="field-value">{{ $formInput->paymentDetailOption->payment_desc ?? 'N/A' }}</span></div>
                    </div>
                </div>
            </div>

            <!-- Supporting Documents -->
            <div class="details-section">
                {{-- Legacy class: text-xs font-bold text-blue-900 flex items-center gap-1.5 border-b border-gray-100 pb-2 mb-3 --}}
                <h3 class="section-heading"><x-lucide-file-text class="receipt-icon" /> Supporting Documents</h3>
                @forelse($formInput->supportingDocuments as $document)
                    {{-- Legacy class: bg-blue-50/70 border border-blue-100 rounded-lg p-2 flex items-center gap-3 mb-2 --}}
                    <div class="document-row"><x-lucide-file class="document-icon" /> <span class="document-name">{{ $document->original_filename ?? $document->file_path }}</span></div>
                @empty
                    {{-- Legacy class: text-xs text-gray-400 italic --}}
                    <p class="muted-text"><em>No supporting documents uploaded.</em></p>
                @endforelse
            </div>

            <!-- Timestamp Footer -->
            {{-- Legacy class: text-center border-t border-gray-100 pt-2 --}}
            <div class="receipt-footer"><p class="muted-text">Submitted on:
                {{ $formInput->created_at?->setTimezone('Asia/Manila')->format('F d, Y \a\t h:i A') }}
            </p></div>
        </div>
    </div>
</body>
</html>
