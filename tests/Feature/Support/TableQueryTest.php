<?php

use App\Models\User;
use App\Support\TableQuery;
use Illuminate\Http\Request;

test('per page only accepts configured options and caps "all"', function (mixed $input, int $expected) {
    expect(TableQuery::resolvePerPage($input))->toBe($expected);
})->with([
    'allowed option' => [25, 25],
    'not allowed option' => [7, 10],
    'missing' => [null, 10],
    'all is capped' => ['all', 500],
]);

test('sorting and searching only use whitelisted columns', function () {
    User::factory()->create(['name' => 'Andi', 'email' => 'andi@example.test']);
    User::factory()->create(['name' => 'Budi', 'email' => 'budi@example.test']);
    User::factory()->create(['name' => 'Cici', 'email' => 'cici@example.test']);

    $request = Request::create('/', 'GET', ['sort' => 'password', 'direction' => 'asc', 'search' => 'di@']);
    $tableQuery = TableQuery::fromRequest($request, sortable: ['name'], searchable: ['email'], defaultSort: 'name');

    expect($tableQuery->sort)->toBe('name')
        ->and($tableQuery->apply(User::query())->pluck('name')->all())->toBe(['Andi', 'Budi']);
});
