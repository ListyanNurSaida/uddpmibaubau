<?php

namespace App\Contracts\Messaging;

use App\Data\Messaging\OutgoingMessage;
use App\Data\Messaging\SendResult;

/**
 * Kontrak gateway WhatsApp/SMS. Implementasi produksi wajib memakai API resmi
 * provider yang disetujui; tidak boleh ada integrasi tiruan di production.
 */
interface MessagingProvider
{
    /**
     * Nama yang tampil di UI (mis. "Uji (mock)").
     */
    public static function label(): string;

    /**
     * Kanal yang didukung driver.
     *
     * @return list<string>
     */
    public static function channels(): array;

    /**
     * Definisi field kredensial: key => [label, type (text|secret|select), options?, required?].
     *
     * @return array<string, array{label: string, type: string, options?: array<string, string>, required?: bool}>
     */
    public static function credentialFields(): array;

    /**
     * Apakah driver hanya untuk uji (pesan tidak benar-benar terkirim).
     */
    public static function isSimulation(): bool;

    /**
     * Kirim satu pesan. Tidak boleh melempar exception untuk kegagalan provider;
     * kembalikan SendResult::failed() dengan penanda dapat dicoba ulang.
     */
    public function send(OutgoingMessage $message): SendResult;
}
