<?php

use App\Livewire\Dashboard\Users\Index;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin');
    Role::findOrCreate('lector');
});

it('forbids a non-admin (lector) user from mounting the component', function () {
    $lector = User::factory()->create();
    $lector->assignRole('lector');
    $this->actingAs($lector);

    Livewire::test(Index::class)->assertStatus(403);
});

it('lets an admin create a new user with a role', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    Livewire::test(Index::class)
        ->set('name', 'Nueva Persona')
        ->set('email', 'nueva@example.com')
        ->set('password', 'password123')
        ->set('role', 'lector')
        ->call('crear')
        ->assertHasNoErrors();

    $created = User::where('email', 'nueva@example.com')->first();

    expect($created)->not->toBeNull();
    expect($created->hasRole('lector'))->toBeTrue();
});

it('rejects a duplicate email', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    Livewire::test(Index::class)
        ->set('name', 'Otra Persona')
        ->set('email', $admin->email)
        ->set('password', 'password123')
        ->set('role', 'lector')
        ->call('crear')
        ->assertHasErrors(['email']);
});

it('blocks the route for a non-admin user at the HTTP layer', function () {
    $lector = User::factory()->create();
    $lector->assignRole('lector');
    $this->actingAs($lector);

    $this->get(route('users.index'))->assertForbidden();
});

it('allows the route for an admin user', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $this->get(route('users.index'))->assertOk();
});
