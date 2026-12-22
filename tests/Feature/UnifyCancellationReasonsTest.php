<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

test('admin can unify multiple cancellation reasons into a new target reason', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    activity('internships')
        ->causedBy($admin)
        ->withProperties(['motivo' => 'Desistência'])
        ->log('Estágio cancelado com motivo');

    activity('internships')
        ->causedBy($admin)
        ->withProperties(['motivo' => 'Desistencia do aluno'])
        ->log('Estágio cancelado com motivo');

    activity('internships')
        ->causedBy($admin)
        ->withProperties(['motivo' => 'Rescisão'])
        ->log('Estágio cancelado com motivo');

    $response = $this->actingAs($admin)->post(route('admin.reports.cancellations.unify'), [
        'source_reasons' => ['Desistência', 'Desistencia do aluno'],
        'target_reason' => 'Desistência do Estagiário',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('messageType', 'success');

    $reasons = Activity::query()
        ->where('log_name', 'internships')
        ->where('description', 'Estágio cancelado com motivo')
        ->get()
        ->map(fn (Activity $a) => $a->properties['motivo'])
        ->all();

    expect($reasons)->toHaveCount(3);
    expect(array_count_values($reasons))->toEqual([
        'Desistência do Estagiário' => 2,
        'Rescisão' => 1,
    ]);
});

test('admin can include target reason in source_reasons without failing', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    activity('internships')
        ->causedBy($admin)
        ->withProperties(['motivo' => 'Desistência'])
        ->log('Estágio cancelado com motivo');

    activity('internships')
        ->causedBy($admin)
        ->withProperties(['motivo' => 'Desistencia do aluno'])
        ->log('Estágio cancelado com motivo');

    $response = $this->actingAs($admin)->post(route('admin.reports.cancellations.unify'), [
        'source_reasons' => ['Desistência', 'Desistencia do aluno'],
        'target_reason' => 'Desistência',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('messageType', 'success');

    $reasons = Activity::query()
        ->where('log_name', 'internships')
        ->where('description', 'Estágio cancelado com motivo')
        ->get()
        ->map(fn (Activity $a) => $a->properties['motivo'])
        ->unique()
        ->values()
        ->all();

    expect($reasons)->toBe(['Desistência']);
});

test('unifying cancellation reasons requires at least one source reason', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    $response = $this->actingAs($admin)->post(route('admin.reports.cancellations.unify'), [
        'source_reasons' => [],
        'target_reason' => 'Outro',
    ]);

    $response->assertSessionHasErrors(['source_reasons']);
});
