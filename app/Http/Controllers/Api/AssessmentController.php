<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\AssessmentSoaMail;
use App\Models\AssessmentForm;
use App\Services\AssessmentStatsService;
use App\Services\LedgerMatchingService;
use App\Services\ReceiptPDFService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Spatie\LaravelPdf\PdfBuilder;

class AssessmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $sort = $request->query('sort');
        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        $query = AssessmentForm::query()->with('course')->filtered($request);

        if ($sort === 'reference_number') {
            $query->orderByRaw('CAST(SUBSTR(reference_number, 12) AS INTEGER) ' . ($direction === 'asc' ? 'asc' : 'desc'))
                  ->orderBy('id', $direction);
        } elseif (in_array($sort, ['last_name', 'created_at'], true)) {
            $query->orderBy($sort, $direction)
                  ->orderBy('id', $direction);
        } else {
            $query->orderBy('created_at', 'desc')
                  ->orderBy('id', 'desc');
        }

        $p = $query->paginate(min(max($request->integer('per_page', 10), 1), 100))->withQueryString();

        return response()->json(['data' => $p->items(), 'meta' => ['current_page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()], 'links' => ['next' => $p->nextPageUrl(), 'prev' => $p->previousPageUrl()]]);
    }

    public function dashboard(AssessmentStatsService $stats): JsonResponse
    {
        $daily = $stats->dailyRequestsLast30Days();

        return response()->json(['data' => ['by_course' => $stats->countsByCourse(), 'by_semester' => $stats->countsBySemester(), 'by_enrolled_under' => $stats->countsByEnrolledUnder(), 'monthly_trend' => $stats->monthlyTrend(), 'daily_requests' => $daily, 'requests_trend' => $stats->requestsTrend($daily)]]);
    }

    public function show(AssessmentForm $assessment, LedgerMatchingService $ledgerMatcher): JsonResponse
    {
        $assessment->load('course');

        $data = $assessment->toArray();
        $data['ledgerStatement'] = $ledgerMatcher->forAssessment($assessment);

        return response()->json(['data' => $data]);
    }

    public function update(Request $request, AssessmentForm $assessment): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'student_id' => ['sometimes', 'nullable', 'string', 'max:50'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contact_num' => ['sometimes', 'nullable', 'string', 'max:50'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'course_id' => ['sometimes', 'nullable', 'exists:courses,id'],
            'enrolled_under' => ['sometimes', 'nullable', 'string', 'max:255'],
            'semester' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sy_last_attended' => ['sometimes', 'nullable', 'string', 'max:255'],
            'created_at' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'string', Rule::in(['pending', 'mailed', 'rejected', 'completed'])],
            'accounting_in_charge' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $oldStatus = $assessment->status;
        $assessment->update($data);
        $newStatus = $assessment->status;

        if ($oldStatus !== $newStatus) {
            $user = $request->user();
            if ($user) {
                $assessment->update([
                    'accounting_in_charge' => $user->name ?? $user->id,
                ]);
            }
        }

        if ($oldStatus !== $newStatus && $newStatus === 'mailed' && ! empty($assessment->email)) {
            try {
                $service = app(ReceiptPDFService::class);
                $pdf = $service->soaPrint($request, $assessment)->generatePdfContent();
                Mail::to($assessment->email)->send(new AssessmentSoaMail($assessment, $pdf));
            } catch (\Throwable $e) {
                \Log::warning('Failed sending automatic email on status transition to mailed', ['error' => $e->getMessage()]);
            }
        }

        return response()->json(['message' => 'Assessment updated successfully.', 'data' => $assessment->refresh()]);
    }

    public function destroy(AssessmentForm $assessment): Response
    {
        $assessment->delete();

        return response()->noContent();
    }

    public function print(Request $request, AssessmentForm $assessment, ReceiptPDFService $service): PdfBuilder
    {
        return $service->soaPrint($request, $assessment)->inline();
    }

    public function emailSoa(Request $request, AssessmentForm $assessment, ReceiptPDFService $service): JsonResponse
    {
        $data = $request->validate(['subject' => 'nullable|string|max:255', 'recipient_name' => 'nullable|string|max:255', 'note' => 'nullable|string|max:2000', 'ledger_student' => 'nullable|string|max:255']);
        $pdf = $service->soaPrint($request, $assessment)->generatePdfContent();
        Mail::to($assessment->email)->send(new AssessmentSoaMail($assessment, $pdf, $data['subject'] ?? null, $data['recipient_name'] ?? null, $data['note'] ?? null));
        $user = $request->user();
        $assessment->update([
            'status' => 'mailed',
            'accounting_in_charge' => $user ? ($user->name ?? $user->id) : $assessment->accounting_in_charge,
        ]);

        return response()->json(['message' => 'Assessment Statement of Account emailed successfully.']);
    }
}
