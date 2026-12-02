<?php

namespace Database\Factories;

use App\Models\Courses;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Courses> */
class CoursesFactory extends Factory
{
    protected $model = Courses::class;

    public function definition(): array
    {
        return [
            'course_code' => $this->faker->unique()->lexify('BS???'),
            'course_desc' => $this->faker->sentence(3),
            'course_college' => 'Graduate School',
        ];
    }
}
