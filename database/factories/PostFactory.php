<?php

namespace Database\Factories;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'platform' => fake()->randomElement(array_keys(config('jember.platforms'))),
            'author_hash' => fake()->sha256(),
            'title' => fake()->sentence(),
            'text_masked' => fake()->paragraph(),
            'category' => fake()->randomElement(Category::cases()),
            'urgency' => fake()->randomElement(Urgency::cases()),
            'status' => PostStatus::Baru,
            // Dashboard fixtures represent reports that staff already reviewed.
            'review_status' => ReviewStatus::Approved,
            'kecamatan' => fake()->randomElement(array_keys(config('jember.kecamatan'))),
            'desa' => null,
            'location_precision' => 'kecamatan',
            'opd' => null,
            'likes' => fake()->numberBetween(0, 5000),
            'comments' => fake()->numberBetween(0, 300),
            'confidence' => fake()->randomFloat(2, 0.5, 0.99),
            'authenticity' => fake()->randomFloat(2, 0.3, 0.99),
            'posted_at' => fake()->dateTimeBetween('-6 days'),
        ];
    }

    public function withoutLocation(): static
    {
        return $this->state(['kecamatan' => null, 'desa' => null, 'location_precision' => null]);
    }
}
