<?php

use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\Hospital;
use App\Models\LabParameter;
use App\Models\ReferenceItem;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
    LabParameter::factory()->create();
    $this->prc = ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells']);
    $this->hospital = Hospital::factory()->create();
    $this->admin = User::factory()->superAdmin()->create();
});

test('internal distribution pages render', function () {
    $request = BloodRequest::factory()->status('approved')->withItem()->create(['hospital_id' => $this->hospital->id]);
    BloodComponent::factory()->released()->create(['component_type_id' => $this->prc->id]);

    $this->actingAs($this->admin)->get(route('requests.index'))->assertInertia(fn (Assert $page) => $page->component('requests/index')->has('records.data', 0)->where('counts.process', 1));
    $this->actingAs($this->admin)->get(route('requests.index', ['tab' => 'process']))->assertInertia(fn (Assert $page) => $page->has('records.data', 1));
    $this->actingAs($this->admin)->get(route('requests.create'))->assertInertia(fn (Assert $page) => $page->component('requests/form')->where('mode', 'internal'));
    $this->actingAs($this->admin)->get(route('requests.show', $request))->assertInertia(fn (Assert $page) => $page
        ->component('requests/show')
        ->where('can.allocate', true)
        ->has('items.0.candidates', 1));
    $this->actingAs($this->admin)->get(route('requests.report'))->assertInertia(fn (Assert $page) => $page->component('requests/report')->where('report.total', 0));
    $this->actingAs($this->admin)->get(route('settings.hospitals.accounts.index', $this->hospital))->assertInertia(fn (Assert $page) => $page->component('settings-admin/hospital-accounts'));
});

test('hospital users receive only portal permissions in shared props', function () {
    $user = User::factory()->create();
    $user->forceFill(['hospital_id' => $this->hospital->id])->save();
    $user->roles()->sync(Role::query()->where('slug', 'portal-rumah-sakit')->pluck('id'));
    grantPermissions($user, 'blood-stock.view');

    $this->actingAs($user->fresh())->get(route('portal.index'))->assertInertia(fn (Assert $page) => $page
        ->component('portal/index')
        ->where('auth.is_hospital_user', true)
        ->where('auth.permissions', fn ($permissions) => collect($permissions)->every(fn ($name) => str_starts_with($name, 'hospital-portal.'))));
});

test('the public request form renders with the landing link', function () {
    $this->get(route('home'))->assertOk()->assertSee(route('public.blood-request.create'));
    $this->get(route('public.blood-request.create'))->assertOk()->assertSee('Formulir Permintaan Darah')->assertSee('bukan jaminan ketersediaan', false)->assertSee('content="index, follow"', false);
    $this->get(route('public.blood-request.sent'))->assertRedirect(route('public.blood-request.create'));
});

test('empty rows in the public form are ignored', function () {
    $this->post(route('public.blood-request.store'), [
        'hospital_id' => $this->hospital->id, 'requester_name' => 'Ibu Pasien', 'requester_relation' => 'Ibu', 'requester_phone' => '081234567890', 'urgency' => 'urgent', 'consent' => '1',
        'items' => [
            ['component_type_id' => $this->prc->id, 'abo' => 'B', 'rh' => 'POS', 'quantity' => 1],
            ['component_type_id' => '', 'abo' => '', 'rh' => '', 'quantity' => ''],
        ],
    ])->assertRedirect(route('public.blood-request.sent'));

    expect(BloodRequest::query()->firstOrFail()->items()->count())->toBe(1);
    $this->get(route('public.blood-request.sent'))->assertOk()->assertSee(BloodRequest::query()->first()->request_number);
});
