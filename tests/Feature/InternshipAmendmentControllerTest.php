<?php

use App\Enums\InternshipStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Admin\InternshipAmendmentController;
use App\Models\Course;
use App\Models\Internship;
use App\Models\InternshipAmendment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeAmendmentWithInternship(): array
{
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Bacharelado em Agronomia']);

    $internship = Internship::create([
        'advisor_id' => $advisor->id,
        'course_id' => $course->id,
        'student_name' => 'Aluno Aditivo',
        'student_email' => 'aluno.aditivo@teste.com',
        'student_registration_number' => '2026AD001',
        'student_year_semester' => '2026/2',
        'student_birth_date' => '2004-01-01',
        'student_is_adult' => true,
        'student_rg' => '123456789',
        'student_rg_issuer' => 'SSP/RS',
        'student_rg_issue_date' => '2020-01-01',
        'student_cpf' => '11122233344',
        'student_phone' => '(55) 99999-0000',
        'student_address_street' => 'Rua B',
        'student_address_number' => '42',
        'student_address_neighborhood' => 'Centro',
        'student_address_city' => 'Santo Augusto',
        'student_address_state' => 'RS',
        'student_address_zip' => '98590-000',
        'company_legal_identifier' => '12345678000190',
        'company_name' => 'Empresa Aditivo',
        'supervisor_name' => 'Supervisor Aditivo',
        'supervisor_phone' => '(55) 3333-0000',
        'supervisor_email' => 'sup@aditivo.com',
        'supervisor_role' => 'Gestor',
        'supervisor_qualification' => 'Ensino Superior',
        'activities' => 'Atividades rurais',
        'start_date' => '2026-08-01',
        'end_date' => '2026-12-01',
        'status' => InternshipStatus::IN_PROGRESS,
        'internship_type_weight' => 6,
        'report_weight' => 4,
        'presentation_weight' => 0,
        'great_value' => 6.0,
        'very_good_value' => 4.5,
        'good_value' => 3.0,
        'satisfactory_value' => 1.5,
        'unsatisfactory_value' => 0.0,
    ]);

    $amendment = $internship->amendments()->create();

    return [$internship, $amendment, $advisor];
}

test('allows admin to soft delete and restore an internship amendment', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    [, $amendment] = makeAmendmentWithInternship();

    $this->actingAs($admin)
        ->delete(route('admin.internship-amendments.destroy', $amendment->id))
        ->assertRedirect()
        ->assertSessionHas('messageType', 'success');

    expect(InternshipAmendment::withTrashed()->find($amendment->id)->trashed())->toBeTrue();

    $this->actingAs($admin)
        ->patch(route('admin.internship-amendments.restore', $amendment->id))
        ->assertRedirect()
        ->assertSessionHas('messageType', 'success');

    expect(InternshipAmendment::find($amendment->id))->not->toBeNull();
});

test('allows admin to delete and restore an amendment even when parent internship is soft deleted', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    [$internship, $amendment] = makeAmendmentWithInternship();

    $internship->delete();

    $this->actingAs($admin)
        ->delete(route('admin.internship-amendments.destroy', $amendment->id))
        ->assertRedirect()
        ->assertSessionHas('messageType', 'success');

    expect($amendment->fresh()->trashed())->toBeTrue();

    $this->actingAs($admin)
        ->patch(route('admin.internship-amendments.restore', $amendment->id))
        ->assertRedirect()
        ->assertSessionHas('messageType', 'success');

    expect($amendment->fresh()->trashed())->toBeFalse();
});

test('forbids non-admin users from deleting or restoring amendments via route', function () {
    $coordinator = User::factory()->create(['role' => UserRole::COORDENADOR]);
    [, $amendment, $advisor] = makeAmendmentWithInternship();

    foreach ([$advisor, $coordinator] as $user) {
        $this->actingAs($user)
            ->delete(route('admin.internship-amendments.destroy', $amendment->id))
            ->assertForbidden();

        $this->actingAs($user)
            ->patch(route('admin.internship-amendments.restore', $amendment->id))
            ->assertForbidden();
    }

    expect($amendment->fresh()->trashed())->toBeFalse();
});

test('enforces policy authorization directly inside InternshipAmendmentController actions', function () {
    [, $amendment, $advisor] = makeAmendmentWithInternship();
    $controller = app(InternshipAmendmentController::class);

    $this->actingAs($advisor);

    expect(fn () => $controller->destroy($amendment->id))
        ->toThrow(AuthorizationException::class);

    $amendment->delete();

    expect(fn () => $controller->restore($amendment->id))
        ->toThrow(AuthorizationException::class);

    expect($amendment->fresh()->trashed())->toBeTrue();
});
