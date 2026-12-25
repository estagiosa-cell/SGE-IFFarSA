<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Course;
use App\Models\Internship;
use App\Models\InternshipType;
use App\Models\SupervisorEvaluation;
use App\Models\User;
use App\Services\GoogleApiService;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

function bindFakeGoogleApiService(array $responses, array &$history = []): void
{
    $mockHandler = new MockHandler($responses);
    $handlerStack = HandlerStack::create($mockHandler);
    $handlerStack->push(Middleware::history($history));

    $client = new Google_Client;
    $client->setHttpClient(new GuzzleClient(['handler' => $handlerStack]));
    $client->setAccessToken([
        'access_token' => 'fake-access-token',
        'created' => time(),
        'expires_in' => 3600,
    ]);

    $googleService = Mockery::mock(GoogleApiService::class);
    $googleService->shouldReceive('getClient')->andReturn($client);

    app()->instance(GoogleApiService::class, $googleService);
}

function makeInternshipSheetRow(Course $course, InternshipType $type, User $advisor, Company $company, array $overrides = []): array
{
    $row = array_fill(0, 61, '');

    $row[0] = 'aluno.sync@teste.com';
    $row[2] = 'Sim';
    $row[7] = $course->name;
    $row[8] = $type->name;
    $row[9] = 'Aluno Sincronizado';
    $row[10] = '2026001001';
    $row[11] = '2026/2';
    $row[12] = '10/01/2004';
    $row[13] = '1234567890';
    $row[14] = 'SSP/RS';
    $row[15] = '10/01/2020';
    $row[16] = '123.456.789-01';
    $row[17] = '(55) 99999-8888';
    $row[18] = 'Rua das Flores';
    $row[19] = '123';
    $row[20] = 'Centro';
    $row[21] = 'Santo Augusto';
    $row[22] = 'RS';
    $row[23] = '98590-000';
    $row[24] = $advisor->name;
    $row[25] = 'CNPJ';
    $row[27] = $company->legal_identifier;
    $row[28] = $company->name;
    $row[39] = 'Tecnologia';
    $row[40] = 'Supervisor Sync';
    $row[41] = '(55) 3333-4444';
    $row[42] = 'supervisor.sync@teste.com';
    $row[43] = 'Coordenador Técnico';
    $row[44] = 'Ensino Superior';
    $row[45] = 'Sistemas de Informação';
    $row[46] = '5 anos';
    $row[47] = 'Desenvolvimento e suporte';
    $row[48] = '0';
    $row[49] = '4';
    $row[50] = '4';
    $row[51] = '4';
    $row[52] = '4';
    $row[53] = '4';
    $row[54] = '0';
    $row[55] = '01/09/2026';
    $row[56] = 'Não';
    $row[57] = '';
    $row[58] = '';
    $row[59] = 'Observação inicial';
    $row[60] = '';

    foreach ($overrides as $index => $value) {
        $row[$index] = $value;
    }

    return $row;
}

function makeSyncFixtures(): array
{
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $advisor = User::factory()->create([
        'role' => UserRole::ORIENTADOR,
        'name' => 'Maria Orientadora Silva',
    ]);
    $course = Course::create(['name' => 'Tecnologia em Sistemas para Internet']);
    $type = InternshipType::create([
        'name' => 'Estágio Obrigatório',
        'required_hours' => 160,
        'safety_margin_days' => 7,
        'weight' => 6,
        'report_weight' => 4,
        'presentation_weight' => 0,
        'course_id' => $course->id,
        'great_value' => 6.0,
        'very_good_value' => 4.5,
        'good_value' => 3.0,
        'satisfactory_value' => 1.5,
        'unsatisfactory_value' => 0.0,
    ]);
    $company = Company::create([
        'legal_identifier' => '12345678000190',
        'name' => 'Empresa Concedente Sync Ltda',
        'address_street' => 'Av. Central',
        'address_number' => '500',
        'address_neighborhood' => 'Centro',
        'address_city' => 'Santo Augusto',
        'address_state' => 'RS',
        'address_zip' => '98590000',
        'representative_name' => 'João Representante',
        'representative_role' => 'Diretor',
        'phone' => '5533332222',
        'email' => 'contato@concedente.com',
        'field_of_activity' => 'Tecnologia da Informação',
    ]);

    return [$admin, $advisor, $course, $type, $company];
}

test('rolls back newly created internships when spreadsheet batchUpdate fails and imports cleanly without duplication on retry', function () {
    [$admin, $advisor, $course, $type, $company] = makeSyncFixtures();

    config()->set('services.google.sheets.data_collection_id', 'sheet-internships');
    config()->set('services.google.sheets.supervisor_evaluation_id', 'sheet-evaluations');
    config()->set('services.google.forms.data_collection_id', null);
    config()->set('services.google.forms.advisors_question_id', null);

    $row = makeInternshipSheetRow($course, $type, $advisor, $company);

    // Primeira execução: leitura ok, batchUpdate falha (503), leitura de avaliações vazia.
    bindFakeGoogleApiService([
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['values' => [$row]])),
        new GuzzleResponse(503, ['Content-Type' => 'application/json'], json_encode(['error' => ['code' => 503, 'message' => 'Sheets unavailable']])),
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['values' => []])),
    ]);

    $firstResponse = $this->actingAs($admin)->post(route('admin.sync.data'));

    $firstResponse->assertRedirect(route('admin.dashboard'));
    $firstSyncResult = session('sync_result');
    expect($firstSyncResult['internships']['processed'])->toBe(0);
    expect($firstSyncResult['internships']['errors'])->not->toBeEmpty();
    expect(Internship::count())->toBe(0);

    // Segunda execução (retry): leitura da mesma linha ainda não marcada e batchUpdate bem-sucedido.
    $history = [];
    bindFakeGoogleApiService([
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['values' => [$row]])),
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['totalUpdatedCells' => 1])),
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['values' => []])),
    ], $history);

    $secondResponse = $this->actingAs($admin)->post(route('admin.sync.data'));

    $secondResponse->assertRedirect(route('admin.dashboard'));
    $secondSyncResult = session('sync_result');
    expect($secondSyncResult['internships']['processed'])->toBe(1);
    expect($secondSyncResult['internships']['errors'])->toBeEmpty();
    expect(Internship::count())->toBe(1);

    // Garante que o batchUpdate marcou a linha BJ2 como processada.
    $batchBody = json_decode((string) $history[1]['request']->getBody(), true);
    expect($batchBody['data'][0]['range'])->toBe("'Respostas ao formulário 1'!BJ2");
    expect($batchBody['data'][0]['values'])->toBe([[1]]);
});

test('rolls back newly created supervisor evaluations when spreadsheet batchUpdate fails', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    config()->set('services.google.sheets.data_collection_id', 'sheet-internships');
    config()->set('services.google.sheets.supervisor_evaluation_id', 'sheet-evaluations');
    config()->set('services.google.forms.data_collection_id', null);
    config()->set('services.google.forms.advisors_question_id', null);

    $evaluationRow = [
        '01/09/2026 10:00:00',
        'supervisor@empresa.com',
        'Estudante Avaliado',
        'Supervisor Nome',
        'Sim, na área',
        'Sim',
        'Engenharia',
        'Superior',
        'Analista',
        '',
        '3 anos',
        'Ótimo',
        'Ótimo',
        'Ótimo',
        'Ótimo',
        'Ótimo',
        'Ótimo',
        'Ótimo',
        'Ótimo',
        'Ótimo',
        'Ótimo',
        'Bom desempenho',
        '',
        '',
        '',
        '',
    ];

    bindFakeGoogleApiService([
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['values' => []])),
        new GuzzleResponse(200, ['Content-Type' => 'application/json'], json_encode(['values' => [$evaluationRow]])),
        new GuzzleResponse(500, ['Content-Type' => 'application/json'], json_encode(['error' => ['code' => 500, 'message' => 'Batch failed']])),
    ]);

    $response = $this->actingAs($admin)->post(route('admin.sync.data'));

    $response->assertRedirect(route('admin.dashboard'));
    $syncResult = session('sync_result');
    expect($syncResult['evaluations']['processed'])->toBe(0);
    expect($syncResult['evaluations']['errors'])->not->toBeEmpty();
    expect(SupervisorEvaluation::count())->toBe(0);
});

test('blocks concurrent sync executions while cache lock is held', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    $googleService = Mockery::mock(GoogleApiService::class);
    $googleService->shouldNotReceive('getClient');
    app()->instance(GoogleApiService::class, $googleService);

    $lock = Cache::lock('admin.sync.data', 120);
    expect($lock->get())->toBeTrue();

    try {
        $response = $this->actingAs($admin)->post(route('admin.sync.data'));

        $response->assertRedirect(route('admin.dashboard'));
        $response->assertSessionHas('messageType', 'warning');
        $response->assertSessionMissing('sync_result');
    } finally {
        $lock->release();
    }
});

test('forbids non-admin users from running data sync', function () {
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);

    $this->actingAs($advisor)
        ->post(route('admin.sync.data'))
        ->assertForbidden();
});
