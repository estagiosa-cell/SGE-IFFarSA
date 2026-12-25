<?php

use App\Enums\InternshipStatus;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Internship;
use App\Models\InternshipAmendment;
use App\Models\User;
use App\Services\GoogleApiService;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeDocumentInternship(Course $course, User $advisor, array $overrides = []): Internship
{
    return Internship::create(array_merge([
        'advisor_id' => $advisor->id,
        'course_id' => $course->id,
        'student_name' => 'Estudante Documento',
        'student_email' => 'estudante.doc@teste.com',
        'student_registration_number' => '2026DOC001',
        'student_year_semester' => '2026/2',
        'student_birth_date' => '2004-05-10',
        'student_is_adult' => true,
        'student_rg' => '1122334455',
        'student_rg_issuer' => 'SSP/RS',
        'student_rg_issue_date' => '2020-05-10',
        'student_cpf' => '12345678901',
        'student_phone' => '(55) 99999-1111',
        'student_address_street' => 'Rua A',
        'student_address_number' => '10',
        'student_address_neighborhood' => 'Centro',
        'student_address_city' => 'Santo Augusto',
        'student_address_state' => 'RS',
        'student_address_zip' => '98590-000',
        'company_legal_identifier' => '12345678000190',
        'company_name' => 'Empresa Documento Ltda',
        'company_phone' => '(55) 3333-1111',
        'company_email' => 'empresa@doc.com',
        'company_address_street' => 'Av. Principal',
        'company_address_number' => '200',
        'company_address_neighborhood' => 'Centro',
        'company_address_city' => 'Santo Augusto',
        'company_address_state' => 'RS',
        'company_address_zip' => '98590-000',
        'company_representative_name' => 'Carlos Diretor',
        'company_representative_role' => 'Diretor',
        'field_of_activity' => 'Tecnologia',
        'supervisor_name' => 'Supervisor Doc',
        'supervisor_phone' => '(55) 3333-2222',
        'supervisor_email' => 'supervisor@doc.com',
        'supervisor_role' => 'Gerente',
        'supervisor_qualification' => 'Ensino Superior',
        'activities' => 'Atividades de desenvolvimento',
        'start_date' => '2026-09-01',
        'end_date' => '2026-12-01',
        'status' => InternshipStatus::PENDING,
        'required_hours' => 160,
        'hours_monday' => 4,
        'hours_tuesday' => 4,
        'hours_wednesday' => 4,
        'hours_thursday' => 4,
        'hours_friday' => 4,
        'is_remunerated' => false,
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

function bindDocumentGoogleApiService(array $responses, array &$history = []): void
{
    $mockHandler = new MockHandler($responses);
    $handlerStack = HandlerStack::create($mockHandler);
    $handlerStack->push(Middleware::history($history));

    $client = new Google_Client;
    $client->setHttpClient(new GuzzleClient(['handler' => $handlerStack]));
    $client->setAccessToken([
        'access_token' => 'fake-doc-token',
        'created' => time(),
        'expires_in' => 3600,
    ]);

    $googleService = Mockery::mock(GoogleApiService::class);
    $googleService->shouldReceive('getClient')->once()->andReturn($client);

    app()->instance(GoogleApiService::class, $googleService);
}

test('generates internship document using dependency-injected GoogleApiService and updates internship status', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Técnico em Informática']);
    $internship = makeDocumentInternship($course, $advisor);

    config()->set('services.google.docs.templates.termo_compromisso_padrao', 'template-tce-123');
    config()->set('services.google.drive_folder_id', 'folder-dest-456');

    $history = [];
    bindDocumentGoogleApiService([
        // Drive files->get (template exists)
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'template-tce-123'])),
        // Drive files->copy
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'generated-doc-789'])),
        // Docs documents->batchUpdate
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['documentId' => 'generated-doc-789'])),
    ], $history);

    $response = $this->actingAs($admin)->post(
        route('admin.internships.documents.generate', $internship->id),
        ['document_type' => 'termo-compromisso']
    );

    $response->assertRedirect();
    $response->assertSessionHas('messageType', 'success');

    $internship->refresh();
    expect($internship->google_docs_id)->toBe('generated-doc-789');
    expect($internship->status)->toBe(InternshipStatus::AWAITING_SIGNATURE);
    expect(InternshipAmendment::count())->toBe(0);
    expect($history)->toHaveCount(3);
});

test('creates an amendment record when generating an additive document', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Técnico em Administração']);
    $internship = makeDocumentInternship($course, $advisor);

    config()->set('services.google.docs.templates.termo_aditivo_terceira_clausula', 'template-aditivo-123');
    config()->set('services.google.drive_folder_id', null);

    bindDocumentGoogleApiService([
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'template-aditivo-123'])),
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'generated-aditivo-999'])),
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['documentId' => 'generated-aditivo-999'])),
    ]);

    $response = $this->actingAs($admin)->post(
        route('admin.internships.documents.generate', $internship->id),
        ['document_type' => 'termo-aditivo-terceira-clausula']
    );

    $response->assertRedirect();
    $response->assertSessionHas('messageType', 'success');

    expect($internship->fresh()->google_docs_id)->toBe('generated-aditivo-999');
    expect($internship->amendments()->count())->toBe(1);
});

test('forbids non-admin users from generating internship documents', function () {
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Curso Restrito']);
    $internship = makeDocumentInternship($course, $advisor);

    $this->actingAs($advisor)
        ->post(route('admin.internships.documents.generate', $internship->id), [
            'document_type' => 'termo-compromisso',
        ])
        ->assertForbidden();
});

test('validates document type before calling GoogleApiService', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);
    $course = Course::create(['name' => 'Curso Validação']);
    $internship = makeDocumentInternship($course, $advisor);

    $googleService = Mockery::mock(GoogleApiService::class);
    $googleService->shouldNotReceive('getClient');
    app()->instance(GoogleApiService::class, $googleService);

    $this->actingAs($admin)
        ->post(route('admin.internships.documents.generate', $internship->id), [
            'document_type' => 'tipo-invalido',
        ])
        ->assertSessionHasErrors('document_type');
});
