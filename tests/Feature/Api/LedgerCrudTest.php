<?php

namespace Tests\Feature\Api;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\GraduateLedger;
use App\Models\LawSchoolLedger;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression test for PUT /api/v1/{graduate|law}-ledger/{id} returning 404.
 *
 * Root cause: update() declared three parameters (Request, string $ledger, int $id).
 * Laravel's dependency injector bound the single URL segment {id} to $ledger and
 * resolved $id from the route defaults bag, yielding (int)"graduate" = 0 → findOrFail(0) → 404.
 * Fix: drop $ledger from the signature and read it via $request->route('ledger').
 */
class LedgerCrudTest extends TestCase
{
    use RefreshDatabase;

    // ── helpers ───────────────────────────────────────────────────────────────

    private function staff(): User
    {
        return User::factory()->create(['role' => 'staff']);
    }

    private function term(): AcademicTerm
    {
        return AcademicTerm::create([
            'school_year' => '2026-2027',
            'semester'    => 'First Semester',
        ]);
    }

    private function graduateCourse(): Course
    {
        return Course::create([
            'course_code'    => 'MBA',
            'course_desc'    => 'Master of Business Administration',
            'course_college' => 'Graduate School',
        ]);
    }

    private function lawCourse(): Course
    {
        return Course::create([
            'course_code'    => 'JD',
            'course_desc'    => 'Juris Doctor',
            'course_college' => 'School of Law',
        ]);
    }

    private function minPayload(int $courseId, int $termId, int $studentId): array
    {
        return [
            'student_id'       => $studentId,
            'course_id'        => $courseId,
            'academic_term_id' => $termId,
            'entry_type'       => 'payment',
            'transaction_date' => '2026-11-01',
            'particulars'      => 'Test payment',
            'rate'             => 0,
            'amount'           => 500,
        ];
    }

    // ── graduate ledger ───────────────────────────────────────────────────────

    public function test_put_graduate_ledger_returns_200_not_404(): void
    {
        $staff   = $this->staff();
        $term    = $this->term();
        $course  = $this->graduateCourse();
        $student = Student::factory()->create();

        $record = GraduateLedger::create([
            'student_id'       => $student->id,
            'course_id'        => $course->id,
            'academic_term_id' => $term->id,
            'entry_type'       => 'payment',
            'transaction_date' => '2026-11-01',
            'particulars'      => 'Original',
            'rate'             => 0,
            'amount'           => 100,
            'status'           => 'posted',
        ]);

        $this->actingAs($staff)
            ->putJson("/api/v1/graduate-ledger/{$record->id}", array_merge(
                $this->minPayload($course->id, $term->id, $student->id),
                ['particulars' => 'Updated particulars', 'amount' => 750],
            ))
            ->assertOk()
            ->assertJsonPath('message', 'Ledger transaction updated successfully.')
            ->assertJsonPath('data.id', $record->id)
            ->assertJsonPath('data.particulars', 'Updated particulars');
    }

    public function test_put_graduate_ledger_404_for_missing_record(): void
    {
        $staff  = $this->staff();
        $term   = $this->term();
        $course = $this->graduateCourse();
        $student = Student::factory()->create();

        $this->actingAs($staff)
            ->putJson('/api/v1/graduate-ledger/99999', $this->minPayload($course->id, $term->id, $student->id))
            ->assertNotFound();
    }

    // ── law ledger ────────────────────────────────────────────────────────────

    public function test_put_law_ledger_returns_200_not_404(): void
    {
        $staff   = $this->staff();
        $term    = $this->term();
        $course  = $this->lawCourse();
        $student = Student::factory()->create();

        $record = LawSchoolLedger::create([
            'student_id'       => $student->id,
            'course_id'        => $course->id,
            'academic_term_id' => $term->id,
            'entry_type'       => 'payment',
            'transaction_date' => '2026-11-01',
            'particulars'      => 'Original',
            'rate'             => 0,
            'amount'           => 200,
            'status'           => 'Paid',
        ]);

        $this->actingAs($staff)
            ->putJson("/api/v1/law-ledger/{$record->id}", array_merge(
                $this->minPayload($course->id, $term->id, $student->id),
                ['particulars' => 'Updated law particulars', 'amount' => 900],
            ))
            ->assertOk()
            ->assertJsonPath('message', 'Ledger transaction updated successfully.')
            ->assertJsonPath('data.id', $record->id)
            ->assertJsonPath('data.particulars', 'Updated law particulars');
    }

    public function test_put_law_ledger_404_for_missing_record(): void
    {
        $staff   = $this->staff();
        $term    = $this->term();
        $course  = $this->lawCourse();
        $student = Student::factory()->create();

        $this->actingAs($staff)
            ->putJson('/api/v1/law-ledger/99999', $this->minPayload($course->id, $term->id, $student->id))
            ->assertNotFound();
    }

    public function test_update_preserves_input_by_and_status_when_omitted(): void
    {
        $editor = $this->staff();
        $originalInputBy = User::factory()->create(['role' => 'staff'])->id;
        $term = $this->term();
        $course = $this->graduateCourse();
        $student = Student::factory()->create();

        $record = GraduateLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'entry_type' => 'payment',
            'transaction_date' => '2026-11-01',
            'particulars' => 'Original',
            'rate' => 0,
            'amount' => 100,
            'status' => 'posted',
            'input_by' => $originalInputBy,
        ]);

        $payload = $this->minPayload($course->id, $term->id, $student->id);
        unset($payload['status']);

        $this->actingAs($editor)
            ->putJson("/api/v1/graduate-ledger/{$record->id}", array_merge($payload, [
                'particulars' => 'Edited by another user',
                'amount' => 200,
            ]))
            ->assertOk();

        $record->refresh();
        $this->assertSame($originalInputBy, $record->input_by);
        $this->assertSame('posted', $record->status);
        $this->assertSame('Edited by another user', $record->particulars);
    }

    public function test_update_graduate_ar_with_membership_recalculates_twin(): void
    {
        $staff = $this->staff();
        $term = $this->term();
        $course = $this->graduateCourse();
        $student = Student::factory()->create();

        $ar = GraduateLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'entry_type' => 'ar',
            'transaction_date' => '2026-11-01',
            'reference_number' => 'REF-1',
            'particulars' => 'Tuition',
            'rate' => 0,
            'amount' => 1000,
            'status' => 'posted',
            'membership' => 'NAPU',
            'discount_amount' => 1000,
        ]);

        $twin = GraduateLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'entry_type' => 'adjustment',
            'transaction_date' => '2026-11-01',
            'reference_number' => 'REF-1',
            'particulars' => 'Tuition',
            'rate' => 0,
            'amount' => 1000,
            'status' => 'ADJUSTMENT',
            'membership' => 'NAPU',
            'input_by' => $staff->id,
        ]);

        $this->actingAs($staff)
            ->putJson("/api/v1/graduate-ledger/{$ar->id}", [
                'student_id' => $student->id,
                'course_id' => $course->id,
                'academic_term_id' => $term->id,
                'entry_type' => 'ar',
                'transaction_date' => '2026-11-01',
                'reference_number' => 'REF-1',
                'particulars' => 'Tuition Updated',
                'rate' => 0,
                'amount' => 500,
                'status' => 'posted',
                'membership' => 'NAPU',
                'discount_amount' => 1000,
            ])
            ->assertOk();

        $ar->refresh();
        $twin->refresh();
        $this->assertSame('500.00', (string) $ar->amount);
        $this->assertSame('500.00', (string) $ar->discount_amount);
        $this->assertSame('500.00', (string) $twin->amount);
        $this->assertSame('Tuition Updated', $twin->particulars);
    }

    public function test_update_law_ar_with_latin_honor_recalculates_twin(): void
    {
        $staff = $this->staff();
        $term = $this->term();
        $course = $this->lawCourse();
        $student = Student::factory()->create();

        $ar = LawSchoolLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'entry_type' => 'ar',
            'transaction_date' => '2026-11-01',
            'particulars' => 'Tuition',
            'rate' => 0,
            'amount' => 1000,
            'status' => 'Paid',
            'latin_honor' => 'MAGNA',
            'discount_amount' => 750,
        ]);

        $twin = LawSchoolLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'entry_type' => 'adjustment',
            'transaction_date' => '2026-11-01',
            'reference_number' => 'HONOR-MAG-'.$ar->id,
            'particulars' => 'Magna Cum Laude Scholarship (75%)',
            'rate' => 0,
            'amount' => 750,
            'remarks' => 'Latin honor discount applied to AR #'.$ar->id,
            'status' => 'Applied',
            'latin_honor' => 'MAGNA',
            'discount_amount' => 0,
            'input_by' => $staff->id,
        ]);

        $this->actingAs($staff)
            ->putJson("/api/v1/law-ledger/{$ar->id}", [
                'student_id' => $student->id,
                'course_id' => $course->id,
                'academic_term_id' => $term->id,
                'entry_type' => 'ar',
                'transaction_date' => '2026-11-01',
                'particulars' => 'Tuition',
                'rate' => 0,
                'amount' => 800,
                'status' => 'Paid',
                'latin_honor' => 'MAGNA',
                'discount_amount' => 750,
            ])
            ->assertOk();

        $ar->refresh();
        $twin->refresh();
        $this->assertSame('800.00', (string) $ar->amount);
        $this->assertSame('600.00', (string) $ar->discount_amount);
        $this->assertSame('600.00', (string) $twin->amount);
    }

    public function test_update_rejects_entry_type_change_when_discount_twin_exists(): void
    {
        $staff = $this->staff();
        $term = $this->term();
        $course = $this->graduateCourse();
        $student = Student::factory()->create();

        $ar = GraduateLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'entry_type' => 'ar',
            'transaction_date' => '2026-11-01',
            'reference_number' => 'REF-2',
            'particulars' => 'Tuition',
            'rate' => 0,
            'amount' => 1000,
            'status' => 'posted',
            'membership' => 'NAPU',
            'discount_amount' => 1000,
        ]);

        GraduateLedger::create([
            'student_id' => $student->id,
            'course_id' => $course->id,
            'academic_term_id' => $term->id,
            'entry_type' => 'adjustment',
            'transaction_date' => '2026-11-01',
            'reference_number' => 'REF-2',
            'particulars' => 'Tuition',
            'rate' => 0,
            'amount' => 1000,
            'status' => 'ADJUSTMENT',
            'membership' => 'NAPU',
        ]);

        $this->actingAs($staff)
            ->putJson("/api/v1/graduate-ledger/{$ar->id}", [
                'student_id' => $student->id,
                'course_id' => $course->id,
                'academic_term_id' => $term->id,
                'entry_type' => 'payment',
                'transaction_date' => '2026-11-01',
                'reference_number' => 'REF-2',
                'particulars' => 'Tuition',
                'rate' => 0,
                'amount' => 1000,
                'status' => 'posted',
            ])
            ->assertStatus(422);

        $ar->refresh();
        $this->assertSame('ar', $ar->entry_type);
    }
}
