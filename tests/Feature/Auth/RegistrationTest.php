<?php

/*
 * Registrasi publik ditutup (Task 2.1): akun pegawai hanya dibuat oleh
 * administrator melalui menu Data Pegawai.
 */
test('registration screen is not available', function () {
    $this->get('/register')->assertNotFound();
});

test('new users cannot self register', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
});
