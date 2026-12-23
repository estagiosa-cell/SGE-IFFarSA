<?php

use App\Enums\InternshipStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Internship;
use App\Models\SupervisorEvaluation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function makeGradeExportInternship(Course $course, User $advisor, array $overrides = []): Internship
{
    static $seq = 1;
    $num = str_pad((string) $seq++, 3, '0', STR_PAD_LEFT);

    return Internship::create(array_merge([
        'advisor_id' => $advisor->id,
        'course_id' => $course->id,
        'student_name' => "Aluno Nota {$num}",
        'student_email' => "aluno.nota.{$num}@teste.com",
        'student_registration_number' => "REG-CSV-{$num}",
        'student_year_semester' => '2026/2',
        'student_birth_date' => '2004-01-01',
        'student_is_adult' => true,
        'student_rg' => "99887{$num}",
        'student_rg_issuer' => 'SSP/RS',
        'student_rg_issue_date' => '2020-01-01',
        'student_cpf' => "222.333.444-{$num[1]}{$num[2]}",
        'student_phone' => '(55) 99999-9999',
        'student_address_street' => 'Rua Teste',
        'student_address_number' => '100',
        'student_address_neighborhood' => 'Centro',
        'student_address_city' => 'Santo Augusto',
        'student_address_state' => 'RS',
        'student_address_zip' => '98590-000',
        'company_legal_identifier' => '12.345.678/0001-90',
        'company_name' => 'Empresa Teste',
        'supervisor_name' => 'Supervisor Teste',
        'supervisor_phone' => '(55) 3333-3333',
        'supervisor_email' => 'supervisor@teste.com',
        'supervisor_role' => 'Gerente',
        'supervisor_qualification' => 'Ensino Superior',
        'activities' => 'Atividades de teste',
        'start_date' => '2026-08-01',
        'end_date' => '2026-12-01',
        'status' => InternshipStatus::COMPLETED,
        'internship_type_weight' => 6,
        'report_weight' => 4,
        'presentation_weight' => 0,
        'great_value' => 6.0,
        'very_good_value' => 4.5,
        'good_value' => 3.0,
        'satisfactory_value' => 1.5,
        'unsatisfactory_value' => 0.0,
    ], $overrides));
}

function parseCsvRows(string $csv): array
{
    $csv = ltrim($csv, "\xEF\xBB\xBF");
    $lines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];

    return array_map(static fn (string $line): array => str_getcsv($line), $lines);
}

test('exports calculated final grade in csv when a component weight is zero and its grade is null', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Licenciatura em Computação']);

    makeGradeExportInternship($course, $advisor, [
        'internship_type_weight' => 6,
        'report_weight' => 4,
        'presentation_weight' => 0,
        'evaluation_grade' => 5.0,
        'report_grade' => 3.5,
        'presentation_grade' => null,
        'consolidated_grade' => null,
    ]);

    $response = $this->actingAs($admin)->post(route('reports.internships.export'), [
        'course_id' => 'all_courses',
        'start_date' => '2026-08-01',
        'end_date' => '2026-12-31',
    ]);

    $response->assertOk();

    $rows = parseCsvRows($response->streamedContent());
    expect($rows)->toHaveCount(2);
    expect($rows[1][13])->toBe('8.5');
});

test('preserves consolidated grade of zero in csv export', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Técnico em Administração']);

    makeGradeExportInternship($course, $advisor, [
        'internship_type_weight' => 6,
        'report_weight' => 4,
        'presentation_weight' => 0,
        'evaluation_grade' => 0.0,
        'report_grade' => 0.0,
        'presentation_grade' => null,
        'consolidated_grade' => 0.0,
    ]);

    $response = $this->actingAs($admin)->post(route('reports.internships.export'), [
        'course_id' => 'all_courses',
        'start_date' => '2026-08-01',
        'end_date' => '2026-12-31',
    ]);

    $response->assertOk();

    $rows = parseCsvRows($response->streamedContent());
    expect($rows)->toHaveCount(2);
    expect((float) $rows[1][13])->toBe(0.0);
});

test('restricts coordinator csv export to courses they coordinate', function () {
    $coordinator = User::factory()->create(['role' => UserRole::COORDENADOR]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);

    $courseA = Course::create(['name' => 'Curso Coordenado', 'coordinator_id' => $coordinator->id]);
    $courseB = Course::create(['name' => 'Outro Curso']);

    $internshipA = makeGradeExportInternship($courseA, $advisor, ['student_name' => 'Aluno Do Curso A']);
    makeGradeExportInternship($courseB, $advisor, ['student_name' => 'Aluno Do Curso B']);

    $this->actingAs($coordinator)
        ->post(route('reports.internships.export'), [
            'course_id' => (string) $courseB->id,
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-31',
        ])
        ->assertForbidden();

    $allowedResponse = $this->actingAs($coordinator)
        ->post(route('reports.internships.export'), [
            'course_id' => (string) $courseA->id,
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-31',
        ]);

    $allowedResponse->assertOk();

    $rows = parseCsvRows($allowedResponse->streamedContent());
    expect($rows)->toHaveCount(2);
    expect($rows[1][2])->toBe($internshipA->student_name);
});

test('recalculates consolidated grade when associating a supervisor evaluation', function () {
    Mail::fake();

    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Técnico em Agropecuária']);

    $internship = makeGradeExportInternship($course, $advisor, [
        'status' => InternshipStatus::IN_PROGRESS,
        'internship_type_weight' => 5,
        'report_weight' => 5,
        'presentation_weight' => 0,
        'great_value' => 5.0,
        'evaluation_grade' => null,
        'report_grade' => 4.0,
        'presentation_grade' => null,
        'consolidated_grade' => null,
    ]);

    $evaluation = SupervisorEvaluation::create([
        'supervisor_email' => 'supervisor@teste.com',
        'student_name' => $internship->student_name,
        'supervisor_name' => $internship->supervisor_name,
        'completed_workload' => 'Não',
        'performance' => 'Ótimo',
        'comprehension' => 'Ótimo',
        'technical_knowledge' => 'Ótimo',
        'organization' => 'Ótimo',
        'initiative' => 'Ótimo',
        'attendance' => 'Ótimo',
        'discipline' => 'Ótimo',
        'sociability' => 'Ótimo',
        'cooperation' => 'Ótimo',
        'responsibility' => 'Ótimo',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.supervisor-evaluations.associate', $evaluation), [
            'internship_id' => $internship->id,
        ])
        ->assertRedirect(route('admin.supervisor-evaluations.index'));

    $internship->refresh();
    expect((float) $internship->evaluation_grade)->toBe(5.0);
    expect((float) $internship->consolidated_grade)->toBe(9.0);
});
