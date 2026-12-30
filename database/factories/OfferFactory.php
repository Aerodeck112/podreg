<?php

namespace Database\Factories;

use App\Models\Offer;
use App\Support\Reference;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Offer> — draft offer without lines. Use OfferFactory::new(). */
class OfferFactory extends Factory
{
    protected $model = Offer::class;

    public function definition(): array
    {
        return [
            'lead_id' => fn () => LeadFactory::new()->create()->id,
            'number' => fn () => Reference::next('offer', 'OF'),
            'version_no' => 1, 'type' => 'offer', 'status' => 'draft', 'title' => 'Ofertă de test', 'currency' => 'EUR',
            'vat_mode' => 'excluded', 'vat_rate_bp' => null, 'locale' => 'ro', 'valid_until' => now()->addDays(30)->toDateString(), 'meta' => ['financial_after' => 3],
        ];
    }
}
