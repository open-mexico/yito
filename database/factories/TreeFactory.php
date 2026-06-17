<?php

namespace Database\Factories;

use App\Models\Tree;
use App\Models\User;
use Clickbar\Magellan\Data\Geometries\Point;
use Foysal50x\H3\H3;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tree>
 */
class TreeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $centerLat = 19.432608;
        $centerLng = -99.133209;

        $lat = $centerLat + fake()->randomFloat(6, -0.09, 0.09);
        $lng = $centerLng + fake()->randomFloat(6, -0.09, 0.09);

        $h3 = H3::getInstance();
        $h3Cell = $h3->latLngToCell($lat, $lng, 8);

        return [
            'user_id' => User::factory(),
            'specie' => fake()->randomElement(['Fresno CDMX', 'Jacaranda', 'Pino Real', 'Palmera Urbana', 'Ahuehuete']),
            'trunk_width' => fake()->numberBetween(5, 120),
            'height' => fake()->optional(0.7)->randomFloat(2, 1, 40),
            'status' => fake()->randomElement(['healthy', 'healthy', 'healthy', 'pruned', 'cut_down']),
            'location' => Point::makeGeodetic($lat, $lng),
            'h3_index_8' => $h3->h3ToString($h3Cell),
        ];
    }
}
