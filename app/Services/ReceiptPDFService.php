<?php

namespace App\Services;

use App\Models\AssessmentForm;
use App\Models\AuthorizedOfficial;
use App\Models\FormInput;
use Illuminate\Http\Request;
use Spatie\Browsershot\Browsershot;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

class ReceiptPDFService
{
    private const PHP_TIMEOUT_SECONDS = 360;

    private const BROWSER_TIMEOUT_SECONDS = 300;

    private const PROTOCOL_TIMEOUT_MILLISECONDS = 300_000;

    public function __construct(
        private readonly LedgerMatchingService $ledgerMatcher,
    ) {}

    public function orderOfPaymentPrint(FormInput $formInput): PdfBuilder
    {
        $this->extendPhpExecutionTime();

        $formInput->load([
            'membership',
            'paymentDetailOption',
            'supportingDocuments',
        ]);

        return Pdf::view('pdf.success-receipt', [
            'formInput' => $formInput,
        ])
            ->withBrowsershot(function (Browsershot $browsershot): void {
                $this->configureBrowsershot($browsershot);
            })
            ->format('a4');
    }

    public function assessmentPrint(AssessmentForm $assessmentForm): PdfBuilder
    {
        $this->extendPhpExecutionTime();

        $assessmentForm->load(['course']);

        return Pdf::view('pdf.assessment-success-receipt', [
            'assessmentForm' => $assessmentForm,
        ])
            ->withBrowsershot(function (Browsershot $browsershot): void {
                $this->configureBrowsershot($browsershot);
            })
            ->format('a4');
    }

    public function soaPrint(Request $request, AssessmentForm $assessment): PdfBuilder
    {
        $this->extendPhpExecutionTime();

        $validated = $request->validate([
            'ledger_student' => ['nullable', 'string', 'max:255'],
        ]);

        $assessment->load(['course']);

        $ledgerStatement = $this->ledgerMatcher->forAssessmentPdf(
            $assessment,
            $validated['ledger_student'] ?? null,
        );

        if (($ledgerStatement['selectedStudent'] ?? null) === null) {
            $fallbackStudent = match ($assessment->enrolled_under) {
                'Graduate' => \App\Models\Student::query()->has('graduateLedgers')->first(),
                'School of Law' => \App\Models\Student::query()->has('lawSchoolLedgers')->first(),
                default => \App\Models\Student::query()->first(),
            };

            if ($fallbackStudent) {
                $ledgerStatement['selectedStudent'] = [
                    'key' => strtolower($assessment->enrolled_under === 'School of Law' ? 'law' : 'graduate') . ':' . $fallbackStudent->id,
                    'name' => $fallbackStudent->full_name,
                    'studentId' => $fallbackStudent->student_number,
                    'pdfQueryKey' => 'student_id',
                    'pdfQueryValue' => (string) $fallbackStudent->id,
                ];
            } else {
                $ledgerStatement['selectedStudent'] = [
                    'key' => 'fallback:0',
                    'name' => trim(($assessment->first_name ?? '') . ' ' . ($assessment->last_name ?? '')) ?: 'Unknown Student',
                    'studentId' => $assessment->student_id ?? '—',
                    'pdfQueryKey' => 'student_id',
                    'pdfQueryValue' => '0',
                ];
            }
        }

        $authOfficial = AuthorizedOfficial::query()
            ->where('is_active', true)
            ->first();

        $pdfLedgerStatement = [
            'selectedStudent' => $ledgerStatement['selectedStudent'],
            'records' => $ledgerStatement['records'],
            'summary' => $ledgerStatement['summary'],
            'schoolYear' => $ledgerStatement['schoolYear'],
            'semester' => $ledgerStatement['semester'],
        ];

        return Pdf::view('pdf.assessment-soa', [
            'assessment' => $assessment,
            'ledgerStatement' => $pdfLedgerStatement,
            'preparedBy' => $request->user()->name ?? '—',
            'authOfficial' => $authOfficial,
        ])
            ->withBrowsershot(function (Browsershot $browsershot): void {
                $this->configureBrowsershot($browsershot);
            })
            ->format('a4');
    }

    private function configureBrowsershot(Browsershot $browsershot): void
    {
        // Full Chrome's current headless mode avoids the Windows
        // chrome-headless-shell IO.read failure while retaining CSS.
        $browsershot
            ->newHeadless()
            ->timeout(self::BROWSER_TIMEOUT_SECONDS)
            ->setOption('protocolTimeout', self::PROTOCOL_TIMEOUT_MILLISECONDS);
    }

    private function extendPhpExecutionTime(): void
    {
        ini_set('max_execution_time', (string) self::PHP_TIMEOUT_SECONDS);
        set_time_limit(self::PHP_TIMEOUT_SECONDS);
    }
}
