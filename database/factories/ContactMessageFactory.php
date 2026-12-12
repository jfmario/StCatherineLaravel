<?php

namespace Database\Factories;

use App\Enums\PhoneContactPreference;
use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    protected $model = ContactMessage::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->name(),
            'email' => $this->faker->safeEmail(),
            'phone' => null,
            'phone_contact_preference' => null,
            'message' => $this->faker->paragraph(),
        ];
    }

    public function withPhone(PhoneContactPreference $preference = PhoneContactPreference::Call): static
    {
        return $this->state(fn () => [
            'phone' => $this->faker->numerify('(803) 555-####'),
            'phone_contact_preference' => $preference,
        ]);
    }

    public function phoneOnly(PhoneContactPreference $preference = PhoneContactPreference::Call): static
    {
        return $this->withPhone($preference)->state(fn () => ['email' => null]);
    }
}
