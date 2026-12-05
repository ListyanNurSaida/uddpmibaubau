<?php

namespace Database\Factories;

use App\Models\BloodComponent;
use App\Models\BloodUnit;
use App\Models\ReferenceItem;
use App\Services\Stock\StockLedger;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Produk dibuat lewat ledger (movement "receive") agar kartu stok konsisten.
 *
 * @extends Factory<BloodComponent>
 */
class BloodComponentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'component_number' => 'KB'.fake()->unique()->numerify('#########').'-PRC',
            'blood_unit_id' => BloodUnit::factory()->passed(),
            'component_type_id' => fn () => ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells', 'attributes' => ['show_public' => 'yes']])->id,
            'abo' => 'O',
            'rh' => 'POS',
            'volume_ml' => 250,
            'produced_at' => now()->subHour(),
            'expires_at' => now()->addDays(30),
            'status' => 'quarantine',
            'storage_location_id' => fn () => ReferenceItem::query()->firstOrCreate(['type' => 'storage-locations', 'code' => 'BBR-1'], ['name' => 'Blood bank refrigerator 1', 'attributes' => ['temp_min' => 2, 'temp_max' => 6]])->id,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (BloodComponent $component) => app(StockLedger::class)->receive($component, $component->status, null));
    }

    public function status(string $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function released(): static
    {
        return $this->status('released');
    }
}
