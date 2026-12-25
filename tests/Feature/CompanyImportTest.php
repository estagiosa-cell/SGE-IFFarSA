<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

function makeCompanyCsvRow(string $legalIdentifier, string $name, string $state = 'RS'): string
{
    return implode(',', [
        $legalIdentifier,
        $name,
        'Rua Exemplo',
        '100',
        'Centro',
        'Santo Augusto',
        $state,
        '98590-000',
        'Maria Representante',
        'Diretora',
        '(55) 3333-4444',
        'contato@empresa.com',
        'Tecnologia',
        '',
        '',
        '',
    ]);
}

function makeCsvUpload(array $rows, string $filename = 'companies.csv'): UploadedFile
{
    $header = 'legal_identifier,name,address_street,address_number,address_neighborhood,address_city,address_state,address_zip,representative_name,representative_role,phone,email,field_of_activity,professional_council,council_registration_number,process_number';
    $content = implode("\n", array_merge([$header], $rows))."\n";

    return UploadedFile::fake()->createWithContent($filename, $content);
}

test('imports companies from csv including duplicate legal identifiers', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    Company::create([
        'legal_identifier' => '11222333000181',
        'name' => 'Empresa Já Existente',
        'address_street' => 'Rua Antiga',
        'address_number' => '1',
        'address_neighborhood' => 'Centro',
        'address_city' => 'Santo Augusto',
        'address_state' => 'RS',
        'address_zip' => '98590000',
        'representative_name' => 'José',
        'representative_role' => 'Sócio',
        'field_of_activity' => 'Comércio',
    ]);

    $csv = makeCsvUpload([
        makeCompanyCsvRow('11.222.333/0001-81', 'Empresa Existente Duplicada'),
        makeCompanyCsvRow('22.333.444/0001-92', 'Empresa Nova Um'),
        makeCompanyCsvRow('22333444000192', 'Empresa Nova Um Repetida'),
        makeCompanyCsvRow('123.456.789-01', 'Pessoa Física Nova'),
    ]);

    $response = $this->actingAs($admin)->post(route('admin.companies.import'), [
        'csv_file' => $csv,
    ]);

    $response->assertRedirect(route('admin.companies.index'));
    $response->assertSessionHas('messageType', 'success');
    expect(session('message'))->toContain('4 empresas importadas');

    expect(Company::count())->toBe(5);
    expect(Company::where('legal_identifier', '11222333000181')->count())->toBe(2);
    expect(Company::where('legal_identifier', '22333444000192')->count())->toBe(2);
    expect(Company::where('legal_identifier', '12345678901')->value('name'))->toBe('Pessoa Física Nova');
});

test('rolls back entire multi-batch csv import inside transaction when a later batch fails', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    $rows = [];
    // Primeiro batch completo (100 empresas válidas).
    for ($i = 1; $i <= 100; $i++) {
        $cnpj = str_pad((string) $i, 14, '0', STR_PAD_LEFT);
        $rows[] = makeCompanyCsvRow($cnpj, "Empresa Lote 1 #{$i}", 'RS');
    }
    // Segundo batch com UF inválida para o enum do PostgreSQL, forçando falha após o primeiro insert.
    $rows[] = makeCompanyCsvRow('99999999000199', 'Empresa Com UF Inválida', 'XX');

    $csv = makeCsvUpload($rows);

    $response = $this->actingAs($admin)->post(route('admin.companies.import'), [
        'csv_file' => $csv,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('messageType', 'danger');
    expect(Company::count())->toBe(0);
});

test('forbids non-admin users from importing companies', function () {
    $advisor = User::factory()->create(['role' => UserRole::ORIENTADOR]);

    $csv = makeCsvUpload([
        makeCompanyCsvRow('33.444.555/0001-03', 'Empresa Não Autorizada'),
    ]);

    $this->actingAs($advisor)
        ->post(route('admin.companies.import'), ['csv_file' => $csv])
        ->assertForbidden();

    expect(Company::count())->toBe(0);
});
