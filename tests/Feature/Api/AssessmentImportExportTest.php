<?php

namespace Tests\Feature\Api;

use App\Jobs\ProcessAssessmentImport;
use App\Models\ActivityLog;
use App\Models\AssessmentForm;
use App\Models\Courses;
use App\Models\ExportBatch;
use App\Models\ImportBatch;
use App\Models\User;
use App\Models\YearSequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssessmentImportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_export_assessments_synchronously(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        $course = Courses::factory()->create(['course_code' => 'BSIT']);
        AssessmentForm::factory()->create(['course_id' => $course->id, 'reference_number' => 'AS-2026-0001']);

        $response = $this->actingAs($staff)->postJson('/api/v1/assessments/export', [
            'search' => 'AS-2026',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonStructure(['message', 'data' => ['id', 'status', 'type', 'file_name']]);
    }

    public function test_staff_can_export_all_assessments_synchronously(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        $course = Courses::factory()->create(['course_code' => 'BSIT']);
        AssessmentForm::factory()->create(['course_id' => $course->id, 'reference_number' => 'AS-2026-0001']);

        $response = $this->actingAs($staff)->postJson('/api/v1/assessments/export', []);

        $response->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonStructure(['message', 'data' => ['id', 'status', 'type', 'file_name']]);
    }

    public function test_staff_can_import_assessments_queued(): void
    {
        Queue::fake();
        $staff = User::factory()->create(['role' => 'staff']);
        $course = Courses::factory()->create(['course_code' => 'BSIT']);

        $csvContent = "reference_number,email,contact_num,first_name,last_name,course_code,address,enrolled_under,sy_last_attended,semester,status,accounting_in_charge\n" .
            "2026-05-AF-001,test@example.com,09123456789,John,Doe,BSIT,Dumaguete,2025-2026,2024-2025,First,pending,Alice\n";

        $file = UploadedFile::fake()->createWithContent('assessments.csv', $csvContent);

        $response = $this->actingAs($staff)->postJson('/api/v1/assessments/import', [
            'clean_data_file' => $file,
            'dry_run' => false,
        ]);

        $response->assertStatus(202)
            ->assertJsonStructure(['message', 'data' => ['id', 'status', 'type']]);
    }

    public function test_process_assessment_import_job_processes_csv_correctly(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        $course = Courses::factory()->create(['course_code' => 'BSIT', 'course_desc' => 'BS IT']);

        $csvContent = "Serial No.,Timestamp,Email Address,Contact No.,First Name,Family Name,Course,Address,Enrolled under:,School year last attended,Semester,SOA Status/Comments (Accounting In Charge),Accounting in Charge (Name Initial)\n" .
            "2026-05-AF-010,5/11/2026 14:27:08,john@example.com,09123456789,John,Doe,BSIT,Dumaguete City,2025-2026,2024-2025,First,Approved and Mailed,Alice\n" .
            ",5/11/2026 14:28:00,skipped@example.com,09123456789,Jane,Doe,BSIT,Dumaguete City,2025-2026,2024-2025,First,Pending,Bob\n" .
            "2026-05-AF-011,5/11/2026 14:29:00,reject@example.com,09123456789,Jack,Smith,UNKNOWN_COURSE,Dumaguete City,2025-2026,2024-2025,First,Cancelled by student,Charlie\n";

        $path = 'imports/assessments/test.csv';
        Storage::disk('local')->put($path, $csvContent);

        $batch = ImportBatch::create([
            'public_id' => (string) Str::uuid(),
            'actor_id' => $staff->id,
            'type' => 'assessments',
            'operation' => 'commit',
            'status' => 'queued',
            'clean_data_path' => $path,
        ]);

        (new ProcessAssessmentImport($batch->id))->handle();

        $batch->refresh();
        $this->assertSame('completed', $batch->status);
        $this->assertDatabaseHas('assessment_forms', [
            'reference_number' => '2026-05-AF-010',
            'email' => 'john@example.com',
            'status' => 'mailed',
            'accounting_in_charge' => 'Alice',
        ]);
        $this->assertDatabaseHas('assessment_forms', [
            'reference_number' => '2026-05-AF-011',
            'status' => 'rejected',
            'accounting_in_charge' => 'Charlie',
        ]);
        // Check year sequence assessment_number updated
        $seq = YearSequence::where('year', 2026)->first();
        $this->assertNotNull($seq);
        $this->assertGreaterThanOrEqual(11, $seq->assessment_number);

        // Check activity log recorded
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => AssessmentForm::class,
        ]);

        // Check file deleted from local storage
        Storage::disk('local')->assertMissing($path);
    }

    public function test_export_status_and_download_endpoints(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        $filePath = 'exports/assessments/test.xlsx';
        Storage::disk('local')->put($filePath, 'dummy excel content');

        $export = ExportBatch::create([
            'public_id' => (string) Str::uuid(),
            'actor_id' => $staff->id,
            'type' => 'assessments',
            'status' => 'completed',
            'file_path' => $filePath,
            'file_name' => 'assessments.xlsx',
            'completed_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);

        $response = $this->actingAs($staff)->getJson("/api/v1/assessments/exports/{$export->public_id}");
        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'completed');

        $downloadResponse = $this->actingAs($staff)->get("/api/v1/assessments/exports/{$export->public_id}/download");
        $downloadResponse->assertStatus(200);
    }

    public function test_status_change_to_mailed_updates_status(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'name' => 'Staff Accountant']);
        $course = Courses::factory()->create();
        $assessment = AssessmentForm::factory()->create([
            'course_id' => $course->id,
            'status' => 'pending',
            'email' => 'student@example.com',
        ]);

        $response = $this->actingAs($staff)->patchJson("/api/v1/assessments/{$assessment->id}", [
            'status' => 'mailed',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', 'mailed');

        $this->assertDatabaseHas('assessment_forms', [
            'id' => $assessment->id,
            'status' => 'mailed',
            'accounting_in_charge' => 'Staff Accountant',
        ]);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => AssessmentForm::class,
            'subject_id' => $assessment->id,
        ]);
    }

    public function test_import_handles_serial_numbers_up_to_104_correctly(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        Courses::factory()->create(['course_code' => 'School of Law', 'course_desc' => 'School of Law']);

        $csvContent = "Serial No.,Timestamp,Email Address,Contact No.,First Name,Middle Name,Family Name,Enrolled under:,Address,School year last attended,Semester,Course,Full Name,Units\n" .
            "2026-11-AF-081,10/29/2026 3:40:40,lao@example.com,09621265836,NYL IAN,B,Lao,School of Law,Dumaguete,SY 2025-2026,First Semester,School of Law,NYL IAN B Lao,18\n" .
            "2026-11-AF-104,11/18/2026,trisha@example.com,09123456789,TRISHA MAE,A,ARTIAGA,School of Law,San Jose,SY 2026-2027,First Semester,School of Law,TRISHA MAE A ARTIAGA,9\n";

        $file = UploadedFile::fake()->createWithContent('assessments_104.csv', $csvContent);

        $service = app(\App\Services\AssessmentImportService::class);
        $result = $service->import($file);

        $this->assertSame(2, $result->imported);
        $seq = YearSequence::where('year', 2026)->first();
        $this->assertNotNull($seq);
        $this->assertSame(104, (int) $seq->assessment_number);
    }

    public function test_import_empty_columns_fallback_to_emdash(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        Courses::factory()->create(['course_code' => 'UNASSIGNED']);

        $csvContent = "Serial No.,Email Address,First Name,Last Name\n" .
            "2026-11-AF-200,,,\n";

        $file = UploadedFile::fake()->createWithContent('empty_cols.csv', $csvContent);

        $service = app(\App\Services\AssessmentImportService::class);
        $result = $service->import($file);

        $this->assertSame(1, $result->imported);
        $this->assertDatabaseHas('assessment_forms', [
            'reference_number' => '2026-11-AF-200',
            'email' => '—',
            'first_name' => '—',
            'last_name' => '—',
            'contact_num' => '—',
            'address' => '—',
            'enrolled_under' => '—',
            'sy_last_attended' => '—',
            'semester' => '—',
        ]);
    }

    public function test_import_empty_or_placeholder_contact_number_falls_back_to_emdash(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        Courses::factory()->create(['course_code' => 'UNASSIGNED']);

        $csvContent = "Serial No.,Contact No.\n" .
            "2026-11-AF-500,09000000000\n" .
            "2026-11-AF-501,\n";

        $file = UploadedFile::fake()->createWithContent('contact_fallback.csv', $csvContent);

        $service = app(\App\Services\AssessmentImportService::class);
        $result = $service->import($file);

        $this->assertSame(2, $result->imported);
        $this->assertDatabaseHas('assessment_forms', [
            'reference_number' => '2026-11-AF-500',
            'contact_num' => '—',
        ]);
        $this->assertDatabaseHas('assessment_forms', [
            'reference_number' => '2026-11-AF-501',
            'contact_num' => '—',
        ]);
    }

    public function test_assessment_index_sorts_reference_numbers_numerically(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $course = Courses::factory()->create();
        AssessmentForm::factory()->create(['reference_number' => '2026-11-AF-103', 'course_id' => $course->id]);
        AssessmentForm::factory()->create(['reference_number' => '2026-11-AF-104', 'course_id' => $course->id]);

        $response = $this->actingAs($staff)->getJson('/api/v1/assessments?sort=reference_number&direction=asc');
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertSame('2026-11-AF-103', $data[0]['reference_number']);
        $this->assertSame('2026-11-AF-104', $data[1]['reference_number']);
    }

    public function test_assessment_index_filters_undergraduate_flexibly(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $course = Courses::factory()->create();
        AssessmentForm::factory()->create([
            'reference_number' => '2026-11-AF-300',
            'enrolled_under' => 'Undergraduate (not covered under RA 10931 - Free Higher Education)',
            'course_id' => $course->id,
        ]);

        $response = $this->actingAs($staff)->getJson('/api/v1/assessments?enrolled_under=Undergraduate');
        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertSame('2026-11-AF-300', $data[0]['reference_number']);
    }

    public function test_import_trims_sy_prefix_from_school_year(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff']);
        Courses::factory()->create(['course_code' => 'UNASSIGNED']);

        $csvContent = "Serial No.,School year last attended\n" .
            "2026-11-AF-400,SY 2013-2014\n";

        $file = UploadedFile::fake()->createWithContent('sy_trim.csv', $csvContent);

        $service = app(\App\Services\AssessmentImportService::class);
        $result = $service->import($file);

        $this->assertSame(1, $result->imported);
        $this->assertDatabaseHas('assessment_forms', [
            'reference_number' => '2026-11-AF-400',
            'sy_last_attended' => '2013-2014',
        ]);
    }

    public function test_staff_can_fully_update_assessment_record(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $course1 = Courses::factory()->create(['course_code' => 'BSIT']);
        $course2 = Courses::factory()->create(['course_code' => 'BSBA']);
        $assessment = AssessmentForm::factory()->create([
            'course_id' => $course1->id,
            'first_name' => 'John',
            'last_name' => 'Doe',
            'student_id' => '20261111',
            'email' => 'john@example.com',
            'contact_num' => '09123456789',
            'address' => 'Dumaguete',
            'enrolled_under' => 'Undergraduate',
            'semester' => 'First Semester',
            'sy_last_attended' => '2025-2026',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->patchJson("/api/v1/assessments/{$assessment->id}", [
            'first_name' => 'Jonathan',
            'last_name' => 'Doe-Smith',
            'student_id' => '20262222',
            'email' => 'jonathan@example.com',
            'contact_num' => '09987654321',
            'address' => 'Valencia',
            'course_id' => $course2->id,
            'enrolled_under' => 'Graduate',
            'semester' => 'Second Semester',
            'sy_last_attended' => '2024-2025',
            'status' => 'completed',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.first_name', 'Jonathan')
            ->assertJsonPath('data.last_name', 'Doe-Smith')
            ->assertJsonPath('data.student_id', '20262222')
            ->assertJsonPath('data.email', 'jonathan@example.com')
            ->assertJsonPath('data.contact_num', '09987654321')
            ->assertJsonPath('data.address', 'Valencia')
            ->assertJsonPath('data.course_id', $course2->id)
            ->assertJsonPath('data.enrolled_under', 'Graduate')
            ->assertJsonPath('data.semester', 'Second Semester')
            ->assertJsonPath('data.sy_last_attended', '2024-2025')
            ->assertJsonPath('data.status', 'completed');
    }
}
