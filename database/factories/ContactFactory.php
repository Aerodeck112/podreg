<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Contact> — fictional data only (example.test). Use ContactFactory::new(). */
class ContactFactory extends Factory
{
    protected $model = Contact::class;

    public function definition(): array
    {
        $email = fake()->unique()->userName().'@example.test';

        return [
            'type' => 'person', 'name' => fake()->name(), 'email' => $email, 'email_normalized' => Contact::normalizeEmail($email),
            'phone' => '0752 000 '.fake()->numerify('###'), 'locality' => fake()->city(), 'country' => 'RO', 'locale' => 'ro',
        ];
    }
}
