<?php

namespace Database\Factories;

use App\Enums\FileType;
use App\Models\File;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<File>
 */
class FileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $isImage = $this->faker->boolean(70);
        $extension = $isImage ? $this->faker->randomElement(['jpg', 'png', 'gif']) : 'pdf';
        $fileName = $this->faker->word().'.'.$extension;

        return [
            'name' => $fileName,
            'path' => 'files/'.$fileName,
            'mime_type' => $isImage ? 'image/'.$extension : 'application/pdf',
            'size' => $this->faker->numberBetween(10000, 5000000),
            'type' => $isImage ? FileType::Image->value : FileType::Pdf->value,
            'disk' => 'public_s3',
        ];
    }

    public function image(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => $this->faker->word().'.jpg',
            'path' => 'files/'.$this->faker->word().'.jpg',
            'mime_type' => 'image/jpeg',
            'type' => FileType::Image->value,
        ]);
    }

    public function pdf(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => $this->faker->word().'.pdf',
            'path' => 'files/'.$this->faker->word().'.pdf',
            'mime_type' => 'application/pdf',
            'type' => FileType::Pdf->value,
        ]);
    }
}
