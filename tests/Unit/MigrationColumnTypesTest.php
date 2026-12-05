<?php

/*
 * Kolom TIMESTAMP NOT NULL tanpa default berbahaya di MySQL/MariaDB dengan
 * explicit_defaults_for_timestamp = OFF: kolom pertama otomatis diberi
 * ON UPDATE CURRENT_TIMESTAMP dan kolom berikutnya gagal dibuat.
 * Waktu bisnis wajib memakai dateTime() atau timestamp()->nullable()/useCurrent().
 */
test('migrations do not declare non-nullable timestamp columns without a default', function () {
    $offenders = [];

    foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') as $file) {
        foreach (file($file) as $number => $line) {
            if (preg_match("/->timestamp\\('[a-z_]+'\\)/", $line) && ! preg_match('/->(nullable|useCurrent)\\(/', $line)) {
                $offenders[] = basename($file).':'.($number + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});
