<?php

namespace Database\Factories;

use App\Models\ScreeningItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScreeningItem>
 */
class ScreeningItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('Q-###??')),
            'section' => 'anamnesis',
            'label' => fake()->sentence(6),
            'answer_type' => 'yes_no',
            'attention_answer' => 'yes',
            'is_required' => true,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    /**
     * Item angka dengan ambang perhatian (nilai contoh untuk pengujian, bukan SOP).
     */
    public function number(?float $below = null, ?float $above = null, string $unit = 'unit'): static
    {
        return $this->state([
            'section' => 'physical',
            'answer_type' => 'number',
            'attention_answer' => null,
            'attention_below' => $below,
            'attention_above' => $above,
            'unit' => $unit,
        ]);
    }
}
