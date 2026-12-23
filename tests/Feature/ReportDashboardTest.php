<?php

use App\Enums\InternshipStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Internship;
use App\Models\User;
use App\Services\InternshipReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function makeTestInternship(Course $course, User $advisor, array $overrides = []): Internship
{
    static $seq = 1;
    $num = str_pad((string) $seq++, 3, '0', STR_PAD_LEFT);
    $createdAt = $overrides['created_at'] ?? Carbon::parse('2026-08-01 10:00:00');
    unset($overrides['created_at']);

    $attributes = array_merge([
        'advisor_id' => $advisor->id,
        'course_id' => $course->id,
        'student_name' => "Aluno Teste {$num}",
        'student_email' => "aluno.{$num}@teste.com",
        'student_registration_number' => "REG-{$num}",
        'student_year_semester' => '2026/2',
        'student_birth_date' => '2004-01-01',
        'student_is_adult' => true,
        'student_rg' => "12345{$num}",
        'student_rg_issuer' => 'SSP/RS',
        'student_rg_issue_date' => '2020-01-01',
        'student_cpf' => "111.222.333-{$num[1]}{$num[2]}",
        'student_phone' => '(55) 99999-9999',
        'student_address_street' => 'Rua A',
        'student_address_number' => '10',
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
        'start_date' => '2026-08-15',
        'end_date' => '2026-12-15',
        'status' => InternshipStatus::IN_PROGRESS,
        'internship_type_weight' => 10,
        'great_value' => 10.0,
        'very_good_value' => 8.0,
        'good_value' => 6.0,
        'satisfactory_value' => 4.0,
        'unsatisfactory_value' => 2.0,
    ], $overrides);

    return activity()->withoutLogging(function () use ($attributes, $createdAt) {
        $internship = Internship::create($attributes);
        DB::table('internships')
            ->where('id', $internship->id)
            ->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);

        return $internship->fresh();
    });
}

function logInternshipStatusChange(Internship $internship, User $causer, string $status, string $at): void
{
    $activity = activity('internships')
        ->performedOn($internship)
        ->causedBy($causer)
        ->event('updated')
        ->log('updated');

    DB::table('activity_log')
        ->where('id', $activity->id)
        ->update([
            'attribute_changes' => json_encode(['attributes' => ['status' => $status]]),
            'created_at' => Carbon::parse($at),
            'updated_at' => Carbon::parse($at),
        ]);
}

function logInternshipCancelReason(Internship $internship, User $causer, string $reason, string $at): void
{
    $activity = activity('internships')
        ->performedOn($internship)
        ->causedBy($causer)
        ->withProperties(['motivo' => $reason])
        ->log('Estágio cancelado com motivo');

    DB::table('activity_log')
        ->where('id', $activity->id)
        ->update([
            'created_at' => Carbon::parse($at),
            'updated_at' => Carbon::parse($at),
        ]);
}

test('forbids non-admin users from accessing admin reports dashboard', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)
        ->get(route('admin.reports.index'))
        ->assertForbidden();
})->with([
    'coordenador' => UserRole::COORDENADOR,
    'orientador' => UserRole::ORIENTADOR,
]);

test('filters all report tabs by course_id', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisorA = User::factory()->create(['role' => UserRole::ORIENTADOR, 'name' => 'Orientador A']);
    $advisorB = User::factory()->create(['role' => UserRole::ORIENTADOR, 'name' => 'Orientador B']);
    $courseA = Course::create(['name' => 'Curso A']);
    $courseB = Course::create(['name' => 'Curso B']);

    $aCompleted = makeTestInternship($courseA, $advisorA, [
        'status' => InternshipStatus::COMPLETED,
        'evaluation_grade' => 9.0,
        'company_legal_identifier' => '11.111.111/0001-11',
        'company_name' => 'Empresa A',
        'supervisor_name' => 'Sup A',
        'created_at' => Carbon::parse('2026-08-01 09:00:00'),
        'start_date' => '2026-08-10',
    ]);
    logInternshipStatusChange($aCompleted, $admin, InternshipStatus::RELEASED->value, '2026-08-05 09:00:00');
    $aCompleted->amendments()->create();

    $aCancelled = makeTestInternship($courseA, $advisorA, [
        'status' => InternshipStatus::CANCELLED,
        'company_legal_identifier' => '11.111.111/0001-11',
        'company_name' => 'Empresa A',
        'created_at' => Carbon::parse('2026-08-02 09:00:00'),
        'start_date' => '2026-08-12',
    ]);
    logInternshipCancelReason($aCancelled, $admin, 'Desistência A', '2026-08-06 09:00:00');

    $bCompleted = makeTestInternship($courseB, $advisorB, [
        'status' => InternshipStatus::COMPLETED,
        'evaluation_grade' => 5.0,
        'company_legal_identifier' => '22.222.222/0001-22',
        'company_name' => 'Empresa B',
        'supervisor_name' => 'Sup B',
        'created_at' => Carbon::parse('2026-08-01 09:00:00'),
        'start_date' => '2026-08-10',
    ]);
    logInternshipStatusChange($bCompleted, $admin, InternshipStatus::RELEASED->value, '2026-08-20 09:00:00');
    $bCompleted->amendments()->create();

    $response = $this->actingAs($admin)->get(route('admin.reports.index', [
        'course_id' => $courseA->id,
    ]));

    $response->assertOk();
    $response->assertViewHas('onTimeByCourse', fn ($items) => $items->pluck('course_name')->all() === ['Curso A']);
    $response->assertViewHas('processingTimes', fn ($items) => $items->pluck('id')->all() === [$aCompleted->id]);
    $response->assertViewHas('internshipStatuses', fn ($items) => (int) $items->sum('total') === 2);
    $response->assertViewHas('cancellations', fn ($items) => $items->pluck('motivo')->all() === ['Desistência A']);
    $response->assertViewHas('completionOnTime', fn ($data) => $data['total'] === 1 && $data['late'] === 1);
    $response->assertViewHas('amendmentsCount', 1);
    $response->assertViewHas('globalGradeMetrics', fn ($data) => $data['total'] === 1 && $data['avg'] === 90.0);
    $response->assertViewHas('internshipsByCourse', fn ($items) => $items->pluck('course_name')->all() === ['Curso A']);
    $response->assertViewHas('averageGrades', fn ($items) => $items->pluck('course_name')->all() === ['Curso A']);
    $response->assertViewHas('topCompanies', fn ($items) => $items->pluck('company_name')->all() === ['Empresa A']);
    $response->assertViewHas('companiesByCourse', fn ($items) => $items->pluck('course_name')->all() === ['Curso A']);
    $response->assertViewHas('supervisorsMetrics', fn ($items) => $items->pluck('course_name')->all() === ['Curso A']);
    $response->assertViewHas('advisorsMetrics', fn ($items) => $items->pluck('advisor_name')->all() === ['Orientador A']);
    $response->assertViewHas('globalActivities', fn ($paginator) => $paginator->total() === 2
        && collect($paginator->items())->every(fn ($act) => in_array($act->subject_id, [$aCompleted->id, $aCancelled->id], true)));
});

test('filters all report tabs by status and empties metrics exclusive to other statuses', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Licenciatura em Computação']);

    makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::PENDING,
        'start_date' => '2026-08-10',
    ]);

    $completed = makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::COMPLETED,
        'evaluation_grade' => 8.0,
        'start_date' => '2026-08-10',
    ]);
    $completed->amendments()->create();

    $cancelled = makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::CANCELLED,
        'start_date' => '2026-08-10',
    ]);
    logInternshipCancelReason($cancelled, $admin, 'Motivo X', '2026-08-11 09:00:00');

    $response = $this->actingAs($admin)->get(route('admin.reports.index', [
        'status' => InternshipStatus::PENDING->value,
    ]));

    $response->assertOk();
    $response->assertViewHas('internshipStatuses', fn ($items) => $items->count() === 1
        && $items->first()->status === InternshipStatus::PENDING
        && (int) $items->first()->total === 1);
    $response->assertViewHas('cancellations', fn ($items) => $items->isEmpty());
    $response->assertViewHas('completionOnTime', fn ($data) => $data['total'] === 0 && $data['percent'] === 0);
    $response->assertViewHas('globalGradeMetrics', fn ($data) => $data['total'] === 0 && $data['avg'] === null);
    $response->assertViewHas('gradeDistribution', fn ($items) => $items->isEmpty());
    $response->assertViewHas('averageGrades', fn ($items) => $items->isEmpty());
    $response->assertViewHas('amendmentsCount', 0);
    $response->assertViewHas('internshipsByCourse', fn ($items) => (int) $items->first()->total_pendente === 1
        && (int) $items->first()->total_geral === 1);
});

test('keeps cancellations count identical between status chart and reasons chart', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Agropecuária']);

    // Cancelado com 2 motivos (deve contar 1 com o último motivo)
    $withTwoReasons = makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::CANCELLED,
    ]);
    logInternshipCancelReason($withTwoReasons, $admin, 'Motivo Antigo', '2026-08-05 10:00:00');
    logInternshipCancelReason($withTwoReasons, $admin, 'Motivo Final', '2026-08-06 10:00:00');

    // Cancelado sem motivo (deve entrar como "Sem motivo informado")
    makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::CANCELLED,
    ]);

    // Cancelado e depois reaberto (não pode contar como cancelado)
    $reopened = makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::IN_PROGRESS,
    ]);
    logInternshipCancelReason($reopened, $admin, 'Cancelamento Revertido', '2026-08-07 10:00:00');

    // Cancelado e soft-deleted (não pode contar)
    $deleted = makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::CANCELLED,
    ]);
    logInternshipCancelReason($deleted, $admin, 'Motivo Excluído', '2026-08-08 10:00:00');
    $deleted->delete();

    $service = app(InternshipReportService::class);
    $statuses = $service->getInternshipStatuses();
    $cancellations = $service->getCancellationsByReason();

    $cancelledInStatusChart = (int) $statuses
        ->first(fn ($row) => $row->status === InternshipStatus::CANCELLED)
        ?->total;

    expect($cancelledInStatusChart)->toBe(2);
    expect((int) $cancellations->sum('total'))->toBe($cancelledInStatusChart);
    expect($cancellations->pluck('total', 'motivo')->map(fn ($v) => (int) $v)->all())->toEqual([
        'Motivo Final' => 1,
        'Sem motivo informado' => 1,
    ]);
});

test('keeps completed count identical across status and completion reports when filtered by date', function () {
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Administração']);

    // Criado em julho, mas iniciado em agosto (deve entrar no filtro de agosto)
    makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::COMPLETED,
        'created_at' => Carbon::parse('2026-07-20 10:00:00'),
        'start_date' => '2026-08-10',
    ]);

    // Criado em agosto, mas iniciado em setembro (não deve entrar no filtro de agosto)
    makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::COMPLETED,
        'created_at' => Carbon::parse('2026-08-05 10:00:00'),
        'start_date' => '2026-09-05',
    ]);

    $service = app(InternshipReportService::class);
    $statuses = $service->getInternshipStatuses('2026-08-01', '2026-08-31');
    $completion = $service->getCompletionOnTime('2026-08-01', '2026-08-31');

    $completedInStatuses = (int) $statuses
        ->first(fn ($row) => $row->status === InternshipStatus::COMPLETED)
        ?->total;

    expect($completedInStatuses)->toBe(1);
    expect($completion['total'])->toBe($completedInStatuses);
});

test('treats release on start_date afternoon as on time and includes full end_date in processing times', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Alimentos']);

    $internship = makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::RELEASED,
        'created_at' => Carbon::parse('2026-08-31 18:30:00'),
        'start_date' => '2026-09-10',
    ]);
    logInternshipStatusChange($internship, $admin, InternshipStatus::RELEASED->value, '2026-09-10 15:00:00');

    $service = app(InternshipReportService::class);
    $times = $service->getProcessingTimes('2026-08-01', '2026-08-31');
    $onTime = $service->getOnTimeForwarding('2026-08-01', '2026-08-31', null, null, $times);
    $onTimeByCourse = $service->getOnTimeForwardingByCourse('2026-08-01', '2026-08-31', null, null, $times);
    $monthly = $service->getMonthlyProcessingTimes('2026-08-01', '2026-08-31');

    expect($times)->toHaveCount(1);
    expect($onTime['on_time'])->toBe(1);
    expect($onTime['late'])->toBe(0);
    expect($onTime['percent'])->toBe(100.0);
    expect($onTimeByCourse->first()['on_time'])->toBe(1);
    expect((float) $monthly->first()->avg_days)->toBe(round((float) $times->first()->days_to_release, 1));
});

test('does not divide by zero when processing times contain only amendments', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Computação']);

    // Estágio criado antes de 2026-07-14 (não entra como TCE), mas com aditivo emitido depois
    $internship = makeTestInternship($course, $advisor, [
        'created_at' => Carbon::parse('2026-06-01 10:00:00'),
        'start_date' => '2026-06-10',
    ]);

    $docActivity = activity('internships')
        ->performedOn($internship)
        ->causedBy($admin)
        ->withProperties(['document_type' => 'aditivo_prorrogacao'])
        ->log('Documento gerado');

    DB::table('activity_log')
        ->where('id', $docActivity->id)
        ->update(['created_at' => Carbon::parse('2026-08-10 10:00:00'), 'updated_at' => Carbon::parse('2026-08-10 10:00:00')]);

    logInternshipStatusChange($internship, $admin, InternshipStatus::RELEASED->value, '2026-08-12 10:00:00');

    $service = app(InternshipReportService::class);
    $onTime = $service->getOnTimeForwarding('2026-08-01', '2026-08-31');

    expect($onTime)->toEqual(['on_time' => 0, 'late' => 0, 'total' => 0, 'percent' => 0]);
});

test('distinguishes distinct amended internships from total amendments and excludes soft-deleted internships', function () {
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Informática']);

    $active = makeTestInternship($course, $advisor, ['status' => InternshipStatus::COMPLETED]);
    $active->amendments()->create();
    $active->amendments()->create();

    $deleted = makeTestInternship($course, $advisor, ['status' => InternshipStatus::COMPLETED]);
    $deleted->amendments()->create();
    $deleted->delete();

    $service = app(InternshipReportService::class);

    expect($service->getAmendmentsCount())->toBe(1);
    expect($service->getAmendmentsByReason()->first()['total'])->toBe(2);
});

test('ignores zero great_value and non-completed internships in grade metrics and ignores blank supervisors', function () {
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Ciências Biológicas']);

    makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::COMPLETED,
        'evaluation_grade' => 8.0,
        'great_value' => 10.0,
        'supervisor_name' => 'Ana Supervisor',
    ]);

    makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::COMPLETED,
        'evaluation_grade' => 5.0,
        'great_value' => 0.0,
        'supervisor_name' => '   ',
    ]);

    makeTestInternship($course, $advisor, [
        'status' => InternshipStatus::IN_PROGRESS,
        'evaluation_grade' => 10.0,
        'great_value' => 10.0,
        'supervisor_name' => 'Ana Supervisor',
    ]);

    $service = app(InternshipReportService::class);

    expect($service->getGlobalGradeMetrics())->toEqual([
        'avg' => 80.0,
        'min' => 80.0,
        'max' => 80.0,
        'total' => 1,
    ]);
    expect((int) $service->getGradeDistribution()->sum('total'))->toBe(1);
    expect((int) $service->getAverageGradesByCourse()->first()->total_avaliados)->toBe(1);
    expect((int) $service->getSupervisorsMetrics()->first()->total_supervisores)->toBe(1);
    expect((int) $service->getSupervisorsMetrics()->first()->total_estagiarios)->toBe(2);
});

test('returns zero granting companies for courses without matching internships', function () {
    Course::create(['name' => 'Agronomia Sem Estágios']);

    $service = app(InternshipReportService::class);
    $row = $service->getGrantingCompaniesByCourse()->first();

    expect((int) $row->total_concedentes)->toBe(0);
    expect((int) $row->total_estagiarios)->toBe(0);
});
