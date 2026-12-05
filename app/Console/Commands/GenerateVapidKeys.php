<?php

namespace App\Console\Commands;

use App\Services\Push\Base64Url;
use App\Services\Push\EcKeys;
use Illuminate\Console\Command;

class GenerateVapidKeys extends Command
{
    protected $signature = 'push:vapid-keys';

    protected $description = 'Buat pasangan kunci VAPID untuk Web Push (salin ke .env)';

    public function handle(): int
    {
        $keys = EcKeys::generate();

        $this->components->info('Salin baris berikut ke .env. Jangan mengganti kunci setelah dipakai: semua langganan perangkat harus didaftarkan ulang.');
        $this->line('VAPID_PUBLIC_KEY='.Base64Url::encode($keys['public']));
        $this->line('VAPID_PRIVATE_KEY='.Base64Url::encode($keys['private']));
        $this->line('VAPID_SUBJECT=mailto:email-pengelola@domain');

        return self::SUCCESS;
    }
}
