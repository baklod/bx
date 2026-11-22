<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lets an administrator assign a role from settings', function () {
    $this->withoutVite();

    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'active',
        'name' => 'Office Administrator',
    ]);
    $staff = User::factory()->create([
        'role' => 'employee',
        'status' => 'active',
        'name' => 'Head Staff',
    ]);

    $this->actingAs($admin)
        ->put(route('settings.users.role', $staff), ['role' => 'admin'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($staff->fresh()->role)->toBe('admin');

    $this->actingAs($admin)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Index')
            ->where('staff', fn ($rows) => collect($rows)->contains(
                fn ($row) => $row['id'] === $staff->id && $row['role'] === 'admin'
            ))
        );
});

it('stops an administrator from removing their own role', function () {
    $this->withoutVite();

    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'active',
    ]);

    $this->actingAs($admin)
        ->from(route('settings.index'))
        ->put(route('settings.users.role', $admin), ['role' => 'employee'])
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasErrors('role');

    expect($admin->fresh()->role)->toBe('admin');
});

it('does not let an employee assign roles', function () {
    $this->withoutVite();

    $employee = User::factory()->create([
        'role' => 'employee',
        'status' => 'active',
    ]);
    $other = User::factory()->create([
        'role' => 'employee',
        'status' => 'active',
    ]);

    $this->actingAs($employee)
        ->put(route('settings.users.role', $other), ['role' => 'admin'])
        ->assertForbidden();

    expect($other->fresh()->role)->toBe('employee');
});
