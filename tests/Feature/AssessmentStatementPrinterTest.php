<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AssessmentController;
use App\Models\AcademicTerm;
use App\Models\AssessmentForm;
use App\Models\Course;
use App\Models\Courses;
use App\Models\GraduateLedger;
use App\Models\LawSchoolLedger;
use App\Models\Student;
use App\Models\User;
use App\Services\LedgerMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Tests\TestCase;

class AssessmentStatementPrinterTest extends TestCase
{
    use RefreshDatabase;

    public function test_graduate_student_id_match_is_term_specific_and_calculates_the_summary(): void
    {
        $assessment = $this->assessment([
            'enrolled_under' => 'Graduate',
            'student_id' => '2026-00123',
        ]);
        $student = Student::create([
            'student_number' => '2026-00123',
            'last_name' => 'Reyes',
            'first_name' => 'Maria',
        ]);
        $course = $this->course('MBA', 'Graduate School', 'Master of Business Administration');
        $requestedTerm = $this->academicTerm('2025-2026', 'First Semester', 1);
        $otherTerm = $this->academicTerm('2025-2026', 'Second Semester', 2);

        $this->graduateRecord($student, $course, $requestedTerm, 'ar', 1500, 'AR-001');
        $this->graduateRecord($student, $course, $requestedTerm, 'payment', 500, 'OR-001');
        $this->graduateRecord($student, $course, $requestedTerm, 'adjustment', 100, 'ADJ-001');
        $this->graduateRecord($student, $course, $otherTerm, 'ar', 9000, 'AR-OTHER');

        $statement = app(LedgerMatchingService::class)->forAssessment($assessment);

        $this->assertSame('matched', $statement['matchStatus']);
        $this->assertSame('2026-00123', $statement['selectedStudent']['studentId']);
        $this->assertCount(3, $statement['records']);
        $this->assertSame(1500.0, $statement['summary']['totalCharges']);
        $this->assertSame(600.0, $statement['summary']['totalPayments']);
        $this->assertSame(900.0, $statement['summary']['outstandingBalance']);
        $this->assertNotContains('AR-OTHER', collect($statement['records'])->pluck('referenceNo')->all());
    }

    public function test_graduate_student_can_be_matched_by_a_normalized_name_when_ids_are_blank(): void
    {
        $assessment = $this->assessment([
            'enrolled_under' => 'Graduate',
            'student_id' => null,
            'first_name' => '  Ana  Marie ',
            'middle_name' => 'Q.',
            'last_name' => 'Santos',
        ]);
        $student = Student::create([
            'student_number' => null,
            'first_name' => 'Ana Marie',
            'middle_name' => 'Q',
            'last_name' => 'Santos',
        ]);
        $course = $this->course('MAED');
        $term = $this->academicTerm('2025-2026', 'First Semester', 1);
        $this->graduateRecord($student, $course, $term, 'ar', 800, 'AR-NAME');

        $statement = app(LedgerMatchingService::class)->forAssessment($assessment);

        $this->assertSame('matched', $statement['matchStatus']);
        $this->assertSame('graduate:'.$student->id, $statement['selectedStudent']['key']);
    }

    public function test_ambiguous_names_require_a_manual_term_candidate_selection(): void
    {
        $assessment = $this->assessment([
            'enrolled_under' => 'Graduate',
            'student_id' => null,
            'first_name' => 'Juan',
            'middle_name' => null,
            'last_name' => 'Cruz',
        ]);
        $course = $this->course('MSIT');
        $term = $this->academicTerm('2025-2026', 'First Semester', 1);
        $first = Student::create(['first_name' => 'Juan', 'middle_name' => 'A', 'last_name' => 'Cruz']);
        $second = Student::create(['first_name' => 'Juan', 'middle_name' => 'B', 'last_name' => 'Cruz']);
        $this->graduateRecord($first, $course, $term, 'ar', 500, 'AR-A');
        $this->graduateRecord($second, $course, $term, 'ar', 700, 'AR-B');

        $service = app(LedgerMatchingService::class);
        $ambiguous = $service->forAssessment($assessment);
        $selected = $service->forAssessment($assessment, 'graduate:'.$second->id);

        $this->assertSame('ambiguous', $ambiguous['matchStatus']);
        $this->assertNull($ambiguous['selectedStudent']);
        $this->assertCount(2, $ambiguous['candidates']);
        $this->assertSame('manual', $selected['matchStatus']);
        $this->assertSame('graduate:'.$second->id, $selected['selectedStudent']['key']);
        $this->assertSame(700.0, $selected['summary']['totalCharges']);
    }

    public function test_law_student_id_match_normalizes_the_semester_and_excludes_other_terms(): void
    {
        $assessment = $this->assessment([
            'enrolled_under' => 'School of Law',
            'student_id' => 'LAW-100',
            'semester' => 'Second Semester',
        ]);
        $student = Student::create([
            'student_number' => 'LAW-100',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Juan',
            'middle_name' => 'Q',
        ]);
        $course = $this->course('JD', 'School of Law');
        $secondTerm = $this->academicTerm('2025-2026', 'Second Semester');
        $firstTerm = $this->academicTerm('2025-2026', 'First Semester');
        $this->lawRecord($student, $course, $secondTerm, 'ar', 2000, 'LAW-AR');
        $this->lawRecord($student, $course, $secondTerm, 'payment', 750, 'LAW-OR');
        $this->lawRecord($student, $course, $firstTerm, 'ar', 9000, 'LAW-OTHER');

        $statement = app(LedgerMatchingService::class)->forAssessment($assessment);

        $this->assertSame('matched', $statement['matchStatus']);
        $this->assertCount(2, $statement['records']);
        $this->assertSame('student_id', $statement['selectedStudent']['pdfQueryKey']);
        $this->assertSame(2000.0, $statement['summary']['totalCharges']);
        $this->assertSame(750.0, $statement['summary']['totalPayments']);
        $this->assertSame(1250.0, $statement['summary']['outstandingBalance']);
    }

    public function test_law_assessment_soa_prints_matched_ledger_student_number(): void
    {
        $assessment = $this->assessment([
            'enrolled_under' => 'School of Law',
            'student_id' => null,
            'first_name' => 'Juan',
            'middle_name' => 'Q',
            'last_name' => 'Dela Cruz',
            'semester' => 'Second Semester',
        ]);
        $student = Student::create([
            'student_number' => 'LAW-100',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Juan',
            'middle_name' => 'Q',
        ]);
        $course = $this->course('JD', 'School of Law');
        $term = $this->academicTerm('2025-2026', 'Second Semester');
        $this->lawRecord($student, $course, $term, 'ar', 2000, 'LAW-AR');

        $statement = app(LedgerMatchingService::class)->forAssessment($assessment);
        $html = view('pdf.assessment-soa', [
            'assessment' => $assessment->load('course'),
            'ledgerStatement' => $statement,
            'preparedBy' => 'Test User',
            'authOfficial' => null,
        ])->render();

        $this->assertSame('LAW-100', $statement['selectedStudent']['studentId']);
        $this->assertStringContainsString('Student ID:', $html);
        $this->assertStringContainsString('LAW-100', $html);
    }

    public function test_law_ledger_statement_prints_student_number_instead_of_internal_id(): void
    {
        $student = Student::create([
            'student_number' => 'LAW-999',
            'last_name' => 'Santos',
            'first_name' => 'Ana',
            'middle_name' => 'M',
        ]);
        $course = $this->course('JD', 'School of Law');
        $term = $this->academicTerm('2025-2026', 'First Semester');
        $this->lawRecord($student, $course, $term, 'ar', 1500, 'LAW-AR');

        $records = LawSchoolLedger::query()
            ->with(['lawStudent', 'lawCourse', 'lawAcademicTerm'])
            ->where('student_id', $student->id)
            ->get();

        $html = view('pdf.law-student-ledger-statement', [
            'student' => null,
            'studentName' => $student->full_name,
            'records' => $records,
            'summary' => ['outstandingBalance' => 1500],
            'semesterLabel' => 'First Semester',
            'preparedBy' => 'Test User',
        ])->render();

        $this->assertStringContainsString('Student ID:', $html);
        $this->assertStringContainsString('LAW-999', $html);
    }

    public function test_law_ledger_pdf_applies_requested_transaction_order(): void
    {
        Pdf::fake();

        $staff = User::factory()->staff()->create();
        $student = Student::create([
            'student_number' => 'LAW-ORDER',
            'last_name' => 'Order',
            'first_name' => 'Tester',
        ]);
        $course = $this->course('JD', 'School of Law');
        $term = $this->academicTerm('2025-2026', 'First Semester');

        $oldest = $this->lawRecord($student, $course, $term, 'ar', 100, 'LAW-OLD');
        $oldest->update(['transaction_date' => '2026-01-01']);
        $latest = $this->lawRecord($student, $course, $term, 'payment', 50, 'LAW-LATEST');
        $latest->update(['transaction_date' => '2026-02-01']);

        $this->actingAs($staff)
            ->get(route('law-ledger.pdf', [
                'student_id' => $student->id,
                'order' => 'oldest',
            ]))
            ->assertOk();

        Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf): bool {
            $references = $pdf->viewData['records']->pluck('reference_jev_or_number')->all();

            return $references === ['LAW-OLD', 'LAW-LATEST'];
        });
    }

    public function test_law_ledger_pdf_defaults_to_latest_transaction_order(): void
    {
        Pdf::fake();

        $staff = User::factory()->staff()->create();
        $student = Student::create([
            'student_number' => 'LAW-ORDER-DEFAULT',
            'last_name' => 'Order',
            'first_name' => 'Default',
        ]);
        $course = $this->course('JD', 'School of Law');
        $term = $this->academicTerm('2025-2026', 'First Semester');

        $oldest = $this->lawRecord($student, $course, $term, 'ar', 100, 'LAW-OLD');
        $oldest->update(['transaction_date' => '2026-01-01']);
        $latest = $this->lawRecord($student, $course, $term, 'payment', 50, 'LAW-LATEST');
        $latest->update(['transaction_date' => '2026-02-01']);

        $this->actingAs($staff)
            ->get(route('law-ledger.pdf', [
                'student_id' => $student->id,
            ]))
            ->assertOk();

        Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf): bool {
            $references = $pdf->viewData['records']->pluck('reference_jev_or_number')->all();

            return $references === ['LAW-LATEST', 'LAW-OLD'];
        });
    }

    public function test_undergraduate_assessments_return_an_unsupported_statement(): void
    {
        $statement = app(LedgerMatchingService::class)->forAssessment($this->assessment([
            'enrolled_under' => 'Undergraduate',
        ]));

        $this->assertSame('unsupported', $statement['source']);
        $this->assertSame('unsupported', $statement['matchStatus']);
        $this->assertNull($statement['selectedStudent']);
        $this->assertSame([], $statement['records']);
    }

    public function test_soa_print_succeeds_without_ledger_student_selection_when_candidates_exist(): void
    {
        Pdf::fake();

        $staff = User::factory()->staff()->create();
        $assessment = $this->assessment([
            'enrolled_under' => 'Graduate',
            'student_id' => 'NON-MATCHED',
        ]);
        $student = Student::create([
            'student_number' => '2026-CANDIDATE',
            'last_name' => 'Candidate',
            'first_name' => 'First',
        ]);
        $course = $this->course('MBA', 'Graduate School', 'Master of Business Administration');
        $term = $this->academicTerm('2025-2026', 'First Semester', 1);

        $this->graduateRecord($student, $course, $term, 'ar', 1000, 'AR-CANDIDATE');

        $this->actingAs($staff)
            ->get(route('staff.assessments.print_soa', ['assessment' => $assessment->id]))
            ->assertOk();

        Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf): bool {
            return $pdf->viewData['ledgerStatement']['selectedStudent']['studentId'] === '2026-CANDIDATE';
        });
    }

    public function test_soa_print_succeeds_with_fallback_when_no_ledger_student_exists(): void
    {
        Pdf::fake();

        $staff = User::factory()->staff()->create();
        $assessment = $this->assessment([
            'enrolled_under' => 'Graduate',
            'student_id' => 'NON-EXISTENT',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.assessments.print_soa', ['assessment' => $assessment->id]))
            ->assertOk();

        Pdf::assertRespondedWithPdf(function (PdfBuilder $pdf): bool {
            return $pdf->viewData['ledgerStatement']['selectedStudent'] !== null;
        });
    }

    public function test_updating_assessment_student_id_syncs_student_and_ledgers(): void
    {
        $assessment = $this->assessment([
            'enrolled_under' => 'Graduate',
            'student_id' => 'OLD-ID',
            'first_name' => 'John',
            'last_name' => 'Doe',
        ]);
        $student = Student::create([
            'student_number' => 'NEW-ID',
            'first_name' => 'John',
            'last_name' => 'Doe',
        ]);
        $course = $this->course('MBA');
        $term = $this->academicTerm('2025-2026', 'First Semester');
        $record = $this->graduateRecord($student, $course, $term, 'ar', 1000, 'AR-100');

        $controller = app(AssessmentController::class);
        $request = Request::create('/api/v1/assessments/'.$assessment->id, 'PUT', [
            'student_id' => 'NEW-ID',
        ]);

        $response = $controller->update($request, $assessment);
        $this->assertEquals(200, $response->getStatusCode());

        $this->assertDatabaseHas('students', [
            'student_number' => 'NEW-ID',
            'first_name' => 'JOHN',
            'last_name' => 'DOE',
        ]);

        $this->assertDatabaseHas('graduate_ledgers', [
            'id' => $record->id,
            'student_id' => $student->id,
        ]);
    }

    public function test_erasing_assessment_student_id_unlinks_ledgers(): void
    {
        $assessment = $this->assessment([
            'enrolled_under' => 'Graduate',
            'student_id' => '2026-00123',
            'first_name' => 'Maria',
            'last_name' => 'Reyes',
        ]);
        $student = Student::create([
            'student_number' => '2026-00123',
            'first_name' => 'Maria',
            'last_name' => 'Reyes',
        ]);
        $course = $this->course('MBA');
        $term = $this->academicTerm('2025-2026', 'First Semester');
        $record = $this->graduateRecord($student, $course, $term, 'ar', 1000, 'AR-100');

        $this->assertNotNull($record->student_id);

        $controller = app(AssessmentController::class);
        $request = Request::create('/api/v1/assessments/'.$assessment->id, 'PUT', [
            'student_id' => null,
        ]);

        $response = $controller->update($request, $assessment);
        $this->assertEquals(200, $response->getStatusCode());

        $this->assertNull($assessment->fresh()->student_id);
        $this->assertNull($record->fresh()->student_id);
    }

    public function test_updating_assessment_student_id_migrates_ledgers_to_new_student(): void
    {
        $oldStudent = Student::create([
            'student_number' => '209999999',
            'first_name' => 'John',
            'last_name' => 'Doe',
        ]);
        $newStudent = Student::create([
            'student_number' => '209999888',
            'first_name' => 'John',
            'last_name' => 'Doe',
        ]);
        $assessment = $this->assessment([
            'enrolled_under' => 'Graduate',
            'student_id' => '209999999',
            'first_name' => 'John',
            'last_name' => 'Doe',
        ]);
        $course = $this->course('MBA');
        $term = $this->academicTerm('2025-2026', 'First Semester');
        $record = $this->graduateRecord($oldStudent, $course, $term, 'ar', 1000, 'AR-MIGRATE');

        $this->assertEquals($oldStudent->id, $record->fresh()->student_id);

        $controller = app(AssessmentController::class);
        $request = Request::create('/api/v1/assessments/'.$assessment->id, 'PUT', [
            'student_id' => '209999888',
        ]);

        $response = $controller->update($request, $assessment);
        $this->assertEquals(200, $response->getStatusCode());

        $this->assertEquals('209999888', $assessment->fresh()->student_id);
        $this->assertEquals($newStudent->id, $record->fresh()->student_id);
    }

    private function assessment(array $attributes): AssessmentForm
    {
        $course = Courses::create([
            'course_code' => 'BS-TEST',
            'course_desc' => 'Test Course',
            'course_college' => 'Graduate School',
        ]);

        return AssessmentForm::create(array_merge([
            'reference_number' => 'ASSESS-001',
            'email' => 'student@example.test',
            'contact_num' => '09123456789',
            'first_name' => 'Maria',
            'middle_name' => null,
            'last_name' => 'Reyes',
            'student_id' => '2026-00123',
            'course_id' => $course->id,
            'address' => 'Dumaguete City',
            'enrolled_under' => 'Graduate',
            'sy_last_attended' => '2025-2026',
            'semester' => 'First Semester',
        ], $attributes));
    }

    private function academicTerm(string $schoolYear, string $semester, ?int $sortOrder = null): AcademicTerm
    {
        return AcademicTerm::create([
            'school_year' => $schoolYear,
            'semester' => $semester,
        ]);
    }

    private function graduateRecord(
        Student $student,
        Course $course,
        AcademicTerm $term,
        string $entryType,
        float $amount,
        string $reference,
    ): GraduateLedger {
        return GraduateLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'entry_type' => $entryType,
            'transaction_date' => '2026-01-15',
            'reference_number' => $reference,
            'particulars' => 'Tuition',
            'amount' => $amount,
            'status' => 'posted',
        ]);
    }

    private function lawRecord(
        Student $student,
        Course $course,
        AcademicTerm $term,
        string $entryType,
        float $amount,
        string $reference,
    ): LawSchoolLedger {
        return LawSchoolLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'transaction_date' => '2026-01-15',
            'reference_number' => $reference,
            'particulars' => 'Tuition',
            'entry_type' => $entryType,
            'amount' => $amount,
            'status' => 'posted',
        ]);
    }

    private function course(string $code, string $college = 'Graduate School', ?string $description = null): Course
    {
        return Course::create([
            'course_code' => $code,
            'course_desc' => $description ?? $code,
            'course_college' => $college,
        ]);
    }
}
