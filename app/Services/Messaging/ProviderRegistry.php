<?php

namespace App\Services\Messaging;

use App\Contracts\Messaging\MessagingProvider;
use App\Models\MessagingChannel;
use Illuminate\Support\Collection;

class ProviderRegistry
{
    /**
     * Kanal yang benar-benar dapat dipakai (provider aktif dan terdaftar).
     *
     * @return Collection<string, MessagingChannel>
     */
    public function usableChannels(): Collection
    {
        return MessagingChannel::query()->active()->get()->filter(fn (MessagingChannel $channel) => $channel->isUsable())->keyBy('channel');
    }

    public function channel(string $channel): ?MessagingChannel
    {
        return $this->usableChannels()->get($channel);
    }

    public function make(MessagingChannel $channel): MessagingProvider
    {
        $class = $channel->driverClass();
        abort_if($class === null, 500, "Driver {$channel->driver} tidak terdaftar.");

        return app()->makeWith($class, ['credentials' => $channel->credentials ?? []]);
    }

    /**
     * @return array<string, array{label: string, channels: list<string>, simulation: bool, fields: array<string, mixed>}>
     */
    public function drivers(): array
    {
        return collect(config('messaging.drivers'))
            ->filter(fn ($class) => is_string($class) && is_subclass_of($class, MessagingProvider::class))
            ->map(fn (string $class) => [
                'label' => $class::label(),
                'channels' => $class::channels(),
                'simulation' => $class::isSimulation(),
                'fields' => $class::credentialFields(),
            ])->all();
    }
}
