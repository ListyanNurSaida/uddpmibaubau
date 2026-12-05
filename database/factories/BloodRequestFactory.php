<?php

namespace Database\Factories;

use App\Models\BloodRequest;
use App\Models\Hospital;
use App\Models\ReferenceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BloodRequest>
 */
class BloodRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_number' => 'PMT'.fake()->unique()->numerify('########'),
            'source' => 'internal',
            'status' => 'submitted',
            'hospital_id' => Hospital::factory(),
            'patient_reference' => 'RM-'.fake()->numerify('######'),
            'patient_initials' => 'AB',
            'urgency' => 'urgent',
            'needed_at' => now()->addHours(6),
            'requester_name' => 'dr. Peminta',
        ];
    }

    public function status(string $status): static
    {
        return $this->state(['status' => $status]);
    }

    /**
     * Tambah satu item kebutuhan (default PRC O+ × 2).
     */
    public function withItem(int $quantity = 2, ?string $abo = 'O', ?string $rh = 'POS', ?int $componentTypeId = null): static
    {
        return $this->afterCreating(function (BloodRequest $request) use ($quantity, $abo, $rh, $componentTypeId): void {
            $request->items()->create([
                'component_type_id' => $componentTypeId ?? ReferenceItem::query()->firstOrCreate(['type' => 'blood-components', 'code' => 'PRC'], ['name' => 'Packed Red Cells', 'attributes' => ['show_public' => 'yes']])->id,
                'abo' => $abo,
                'rh' => $rh,
                'quantity' => $quantity,
            ]);
        });
    }
}
