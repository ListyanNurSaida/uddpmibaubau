<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;

test('audit logger masks sensitive values', function () {
    $log = app(AuditLogger::class)->log(
        'user.updated',
        newValues: ['name' => 'Petugas', 'password' => 'rahasia', 'profile' => ['phone_number' => '0812']],
    );

    expect($log->fresh()->new_values)->toBe([
        'name' => 'Petugas',
        'password' => AuditLogger::MASK,
        'profile' => ['phone_number' => AuditLogger::MASK],
    ]);
});

test('audit logger records model changes with before and after values', function () {
    $user = User::factory()->create(['name' => 'Nama Lama']);
    $this->actingAs($user);

    $user->update(['name' => 'Nama Baru']);
    $log = app(AuditLogger::class)->logModelChange('user.updated', $user, reason: 'Koreksi data');

    expect($log->user_id)->toBe($user->id)
        ->and($log->auditable_id)->toBe($user->id)
        ->and($log->old_values)->toBe(['name' => 'Nama Lama'])
        ->and($log->new_values)->toBe(['name' => 'Nama Baru'])
        ->and($log->reason)->toBe('Koreksi data');
});

test('audit logs cannot be updated or deleted', function () {
    $log = AuditLog::factory()->create();

    expect(fn () => $log->update(['event' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

test('successful and failed logins are audited without the password', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'salah-sandi']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $failed = AuditLog::query()->where('event', 'auth.login_failed')->sole();

    expect($failed->metadata)->toBe(['email' => $user->email])
        ->and(json_encode($failed->toArray()))->not->toContain('salah-sandi')
        ->and(AuditLog::query()->where('event', 'auth.login')->where('user_id', $user->id)->exists())->toBeTrue();
});
