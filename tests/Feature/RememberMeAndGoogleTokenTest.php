<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\GoogleApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;

uses(RefreshDatabase::class);

test('sets remember token and cookie when remember me is checked on login', function () {
    $user = User::factory()->create([
        'role' => UserRole::ORIENTADOR,
        'password' => Hash::make('Sge@IFFar#2026!xK9'),
    ]);

    $response = $this->post(route('store.login'), [
        'email' => $user->email,
        'password' => 'Sge@IFFar#2026!xK9',
        'remember' => '1',
    ]);

    $response->assertRedirect(route('internship-view.index'));
    $this->assertAuthenticatedAs($user);

    $user->refresh();
    expect($user->remember_token)->not->toBeNull();
    expect($response->headers->getCookies())->not->toBeEmpty();
});

test('does not set remember token when remember me is omitted', function () {
    $user = User::factory()->create([
        'role' => UserRole::ORIENTADOR,
        'password' => Hash::make('Sge@IFFar#2026!xK9'),
    ]);

    $response = $this->post(route('store.login'), [
        'email' => $user->email,
        'password' => 'Sge@IFFar#2026!xK9',
    ]);

    $response->assertRedirect(route('internship-view.index'));
    expect($user->fresh()->remember_token)->toBeNull();
});

test('encrypts google refresh token at rest and keeps it hidden and guarded from mass assignment', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    // Ignora tentativa de mass assignment
    $admin->fill(['google_refresh_token' => 'injetado']);
    $admin->save();
    expect($admin->fresh()->google_refresh_token)->toBeNull();

    // Armazena via método dedicado
    $admin->storeGoogleRefreshToken('refresh-token-secreto-123');

    $rawValue = DB::table('users')->where('id', $admin->id)->value('google_refresh_token');
    expect($rawValue)->not->toBe('refresh-token-secreto-123');
    expect($admin->fresh()->google_refresh_token)->toBe('refresh-token-secreto-123');
    expect($admin->fresh()->toArray())->not->toHaveKeys(['google_refresh_token', 'remember_token', 'password']);
});

test('clears stored google refresh token on explicit logout', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $admin->storeGoogleRefreshToken('refresh-token-logout');

    $this->actingAs($admin)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
    expect($admin->fresh()->google_refresh_token)->toBeNull();
});

test('logs out deactivated user immediately on next request and clears google token', function () {
    $admin = User::factory()->create([
        'role' => UserRole::ADMIN,
        'deactivated_at' => now(),
    ]);
    $admin->storeGoogleRefreshToken('refresh-token-deactivated');

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
    expect($admin->fresh()->google_refresh_token)->toBeNull();
});

test('revokes remember token and google refresh token when deactivating a user', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $target = User::factory()->create(['role' => UserRole::ADMIN]);
    $target->forceFill(['remember_token' => 'remember-abc'])->save();
    $target->storeGoogleRefreshToken('refresh-token-target');

    $this->actingAs($admin)
        ->patch(route('admin.users.deactivate', $target))
        ->assertRedirect();

    $target->refresh();
    expect($target->deactivated_at)->not->toBeNull();
    expect($target->remember_token)->toBeNull();
    expect($target->google_refresh_token)->toBeNull();
});

test('restores expired google session silently using encrypted admin refresh token', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $admin->storeGoogleRefreshToken('stored-refresh-token');
    Auth::login($admin);
    Session::forget('google_oauth_token');

    $mockClient = Mockery::mock(Google_Client::class);
    $mockClient->shouldReceive('setClientId')->once();
    $mockClient->shouldReceive('setClientSecret')->once();
    $mockClient->shouldReceive('setRedirectUri')->once();
    $mockClient->shouldReceive('fetchAccessTokenWithRefreshToken')
        ->once()
        ->with('stored-refresh-token')
        ->andReturn([
            'access_token' => 'new-access-token',
            'expires_in' => 3600,
            'refresh_token' => 'rotated-refresh-token',
        ]);
    $mockClient->shouldReceive('setAccessToken')
        ->once()
        ->with(Mockery::on(fn ($token) => ($token['access_token'] ?? null) === 'new-access-token'
            && ($token['refresh_token'] ?? null) === 'rotated-refresh-token'));

    new GoogleApiService($mockClient);

    expect(Session::get('google_oauth_token')['access_token'])->toBe('new-access-token');
    expect($admin->fresh()->google_refresh_token)->toBe('rotated-refresh-token');
});

test('clears stored google token and logs out admin when refresh token is rejected by google', function () {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $admin->storeGoogleRefreshToken('revoked-refresh-token');
    Auth::login($admin);
    Session::forget('google_oauth_token');

    $mockClient = Mockery::mock(Google_Client::class);
    $mockClient->shouldReceive('setClientId')->once();
    $mockClient->shouldReceive('setClientSecret')->once();
    $mockClient->shouldReceive('setRedirectUri')->once();
    $mockClient->shouldReceive('fetchAccessTokenWithRefreshToken')
        ->once()
        ->with('revoked-refresh-token')
        ->andReturn(['error' => 'invalid_grant']);

    expect(fn () => new GoogleApiService($mockClient))
        ->toThrow(HttpResponseException::class);

    $this->assertGuest();
    expect($admin->fresh()->google_refresh_token)->toBeNull();
});
