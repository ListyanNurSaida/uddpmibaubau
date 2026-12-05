<?php

use App\Models\User;
use App\Support\TableQuery;

test('per page follows global options and the "all" switch', function () {
    config(['udd.table.per_page_options' => [10, 50], 'udd.table.default_per_page' => 50, 'udd.table.allow_all' => false, 'udd.table.max_rows' => 300]);

    expect(TableQuery::resolvePerPage(25))->toBe(50)
        ->and(TableQuery::resolvePerPage(10))->toBe(10)
        ->and(TableQuery::resolvePerPage('all'))->toBe(50);

    config(['udd.table.allow_all' => true]);

    expect(TableQuery::resolvePerPage('all'))->toBe(300);
});

test('user preference sets the default rows per page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('preferences.table'), ['table_per_page' => 25])->assertSessionHasNoErrors();
    $user->refresh();

    expect($user->preferences['table_per_page'])->toBe(25)
        ->and(TableQuery::resolvePerPage(null, $user))->toBe(25)
        ->and(TableQuery::resolvePerPage(50, $user))->toBe(50);
});

test('user preference must be one of the global options', function () {
    $this->actingAs(User::factory()->create())->put(route('preferences.table'), ['table_per_page' => 7])->assertSessionHasErrors('table_per_page');
});

test('table settings are shared with every inertia page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->has('table.options')->has('app.timezone')->has('app.date_format'));
});

test('existing tables automatically follow global and user table settings', function () {
    config(['udd.table.per_page_options' => [25, 50], 'udd.table.default_per_page' => 50]);
    $user = User::factory()->withPermissions('roles.view', 'hospitals.view')->create();

    $this->actingAs($user)->get(route('access.roles.index', ['per_page' => 10]))
        ->assertInertia(fn ($page) => $page->where('roles.per_page', 50));

    $user->forceFill(['preferences' => ['table_per_page' => 25]])->save();

    $this->actingAs($user)->get(route('settings.hospitals.index'))
        ->assertInertia(fn ($page) => $page->where('records.per_page', 25));
});
