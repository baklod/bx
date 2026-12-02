<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticated;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('keeps the authenticated session when another tab opens the login page', function () {
    $user = User::factory()->create([
        'role' => 'admin',
        'status' => 'active',
        'password' => bcrypt('secret-password'),
    ]);

    config(['services.turnstile.secret_key' => null]);

    post('/login', [
        'email' => $user->email,
        'password' => 'secret-password',
    ])->assertRedirect(route('dashboard'));

    assertAuthenticated();

    // A newly opened tab that opens the system should reuse the shared session
    // cookie and continue into the office portal.
    get('/')->assertRedirect(route('dashboard'));
    get('/login')->assertRedirect(route('dashboard'));
    get('/dashboard')->assertOk();
});

it('reports the shared session status for cross-tab synchronization', function () {
    getJson(route('session.check'))
        ->assertOk()
        ->assertJson([
            'authenticated' => false,
            'user_id' => null,
        ]);

    $user = User::factory()->create([
        'role' => 'admin',
        'status' => 'active',
    ]);

    actingAs($user)
        ->getJson(route('session.check'))
        ->assertOk()
        ->assertJson([
            'authenticated' => true,
            'user_id' => $user->id,
        ]);
});

it('invalidates every database session for the user on logout', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create([
        'role' => 'admin',
        'status' => 'active',
        'remember_token' => 'remember-me-token',
    ]);

    DB::table('sessions')->insert([
        [
            'id' => 'session-tab-a',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'tab-a',
            'payload' => base64_encode('payload-a'),
            'last_activity' => now()->timestamp,
        ],
        [
            'id' => 'session-tab-b',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'tab-b',
            'payload' => base64_encode('payload-b'),
            'last_activity' => now()->timestamp,
        ],
    ]);

    actingAs($user)
        ->post('/logout')
        ->assertRedirect(route('login'));

    assertGuest();
    expect($user->fresh()->remember_token)->toBeNull();
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    get('/dashboard')->assertRedirect(route('login'));
});
