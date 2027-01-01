<?php

use App\Models\Admin;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeader;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('rejects unauthenticated requests to user and admin routes with 401', function () {
    getJson('/api/registrations')->assertUnauthorized();
    getJson('/api/admin/users')->assertUnauthorized();
    postJson('/api/admin/impersonate', [])->assertUnauthorized();
});

it('allows authenticated user to access user-only routes', function () {
    $user = User::factory()->internal()->create();

    actingAs($user, 'user')
        ->getJson('/api/registrations')
        ->assertOk();
});

it('blocks authenticated user from accessing admin routes', function () {
    $user = User::factory()->internal()->create();

    actingAs($user, 'user')
        ->getJson('/api/admin/dashboard/stats')
        ->assertUnauthorized();
});

it('blocks authenticated admin from accessing user-only routes', function () {
    $admin = Admin::factory()->create();

    actingAs($admin, 'admin')
        ->getJson('/api/registrations')
        ->assertUnauthorized();
});

it('allows admin without additional permissions to access dashboard stats', function () {
    $admin = Admin::factory()->create();

    actingAs($admin, 'admin')
        ->getJson('/api/admin/dashboard/stats')
        ->assertOk();
});

it('rejects admin without manage_users permission from accessing user management routes', function () {
    $admin = Admin::factory()->create();

    actingAs($admin, 'admin')
        ->getJson('/api/admin/users')
        ->assertForbidden();

    actingAs($admin, 'admin')
        ->postJson('/api/admin/impersonate', ['user_id' => 1])
        ->assertForbidden();
});

it('allows admin with manage_users permission to access user management routes', function () {
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_users', 'guard_name' => 'admin']));

    $targetUser = User::factory()->internal()->create();

    actingAs($admin, 'admin')
        ->getJson('/api/admin/users')
        ->assertOk();

    actingAs($admin, 'admin')
        ->postJson('/api/admin/impersonate', ['user_id' => $targetUser->id])
        ->assertOk();
});

it('blocks admin with manage_users permission from accessing other permission groups', function () {
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(Permission::firstOrCreate([
        'name' => 'manage_users',
        'guard_name' => 'admin',
    ]));

    actingAs($admin, 'admin')->getJson('/api/admin/divisions')->assertForbidden();
    actingAs($admin, 'admin')->getJson('/api/admin/admins')->assertForbidden();
    actingAs($admin, 'admin')->getJson('/api/admin/registrations/events')->assertForbidden();
});

it('rejects n8n endpoint when secret key header is missing', function () {
    config(['services.n8n.secret_key' => 'test-n8n-secret']);

    getJson('/api/admin/tickets')
        ->assertUnauthorized()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Unauthorized: Invalid N8N Secret Key.');
});

it('rejects n8n endpoint when secret key header is invalid', function () {
    config(['services.n8n.secret_key' => 'test-n8n-secret']);

    withHeader('X-Secret-Key', 'wrong-secret')
        ->getJson('/api/admin/tickets')
        ->assertUnauthorized();
});

it('rejects n8n endpoint when server secret key config is empty', function () {
    config(['services.n8n.secret_key' => null]);

    withHeader('X-Secret-Key', '')
        ->getJson('/api/admin/tickets')
        ->assertUnauthorized();
});

it('allows n8n endpoint when secret key header matches config', function () {
    config(['services.n8n.secret_key' => 'test-n8n-secret']);

    withHeader('X-Secret-Key', 'test-n8n-secret')
        ->getJson('/api/admin/tickets')
        ->assertOk();
});