<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('creates an admin user interactively', function () {
    $this->artisan('admin:create')
        ->expectsQuestion('Nome completo', '  Maria Administradora  ')
        ->expectsQuestion('E-mail do administrador', '  Maria.Admin@IFFar.edu.br  ')
        ->expectsQuestion('Senha (8–64 caracteres, maiúscula, minúscula, número e símbolo)', 'Sge@IFFar#2026!xK9')
        ->expectsQuestion('Confirme a senha', 'Sge@IFFar#2026!xK9')
        ->expectsConfirmation('Criar esta conta de Administrador?', 'yes')
        ->expectsOutputToContain('Conta de Administrador criada com sucesso')
        ->assertSuccessful();

    $admin = User::where('email', 'maria.admin@iffar.edu.br')->first();

    expect($admin)->not->toBeNull();
    expect($admin->name)->toBe('Maria Administradora');
    expect($admin->role)->toBe(UserRole::ADMIN);
    expect(Hash::check('Sge@IFFar#2026!xK9', $admin->password))->toBeTrue();
});

test('cancels admin creation when confirmation is declined', function () {
    $this->artisan('admin:create')
        ->expectsQuestion('Nome completo', 'João Admin')
        ->expectsQuestion('E-mail do administrador', 'joao.admin@iffar.edu.br')
        ->expectsQuestion('Senha (8–64 caracteres, maiúscula, minúscula, número e símbolo)', 'Sge@IFFar#2026!xK9')
        ->expectsQuestion('Confirme a senha', 'Sge@IFFar#2026!xK9')
        ->expectsConfirmation('Criar esta conta de Administrador?', 'no')
        ->expectsOutputToContain('Criação cancelada')
        ->assertFailed();

    expect(User::where('email', 'joao.admin@iffar.edu.br')->exists())->toBeFalse();
});

test('rejects weak password that does not meet gui rules', function () {
    $this->artisan('admin:create')
        ->expectsQuestion('Nome completo', 'Admin Fraco')
        ->expectsQuestion('E-mail do administrador', 'fraco@iffar.edu.br')
        ->expectsQuestion('Senha (8–64 caracteres, maiúscula, minúscula, número e símbolo)', 'simples123')
        ->assertFailed();

    expect(User::where('email', 'fraco@iffar.edu.br')->exists())->toBeFalse();
});

test('rejects duplicate email including soft-deleted users', function () {
    $existing = User::factory()->create(['email' => 'existente@iffar.edu.br']);
    $existing->delete();

    $this->artisan('admin:create')
        ->expectsQuestion('Nome completo', 'Outro Admin')
        ->expectsQuestion('E-mail do administrador', 'EXISTENTE@iffar.edu.br')
        ->expectsOutputToContain('Este e-mail já está cadastrado.')
        ->assertFailed();

    expect(User::where('email', 'existente@iffar.edu.br')->withTrashed()->count())->toBe(1);
    expect(User::where('email', 'existente@iffar.edu.br')->exists())->toBeFalse();
});
