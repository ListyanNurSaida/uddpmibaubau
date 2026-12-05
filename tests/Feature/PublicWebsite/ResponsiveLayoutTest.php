<?php

test('public and internal templates configure mobile viewport and responsive containers', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('name="viewport" content="width=device-width, initial-scale=1"', false)
        ->assertSee('md:', false);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('name="viewport" content="width=device-width, initial-scale=1"', false);

    $appLayout = file_get_contents(resource_path('js/layouts/app-layout.tsx'));
    $dataTable = file_get_contents(resource_path('js/components/shared/data-table.tsx'));

    expect($appLayout)->not->toBeFalse()
        ->and($dataTable)->toContain('overflow-x-auto');
});
