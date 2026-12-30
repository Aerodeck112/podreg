<?php

namespace Database\Factories;

use App\Models\Lead;
use App\Support\Reference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead> — for tests and local fixtures only. Production requests are created
 * exclusively through App\Domain\Crm\LeadIntake. Use LeadFactory::new().
 */
class LeadFactory extends Factory
{
    protected $model = Lead::class;

    public function definition(): array
    {
        return [
            'reference' => fn () => Reference::next('lead'),
            'contact_id' => fn () => ContactFactory::new()->create()->id,
            'source' => 'manual', 'status' => 'new', 'name' => fake()->name(), 'email' => fake()->unique()->userName().'@example.test',
            'phone' => '0752 000 '.fake()->numerify('###'), 'location' => fake()->city(), 'country' => 'RO', 'locale' => 'ro', 'priority' => 'normal', 'score' => 3,
        ];
    }
}
