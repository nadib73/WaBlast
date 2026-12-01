<?php

namespace Database\Factories;

use App\Models\WhatsAppDevice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WhatsAppDevice>
 */
class WhatsAppDeviceFactory extends Factory
{
    protected $model = WhatsAppDevice::class;

    public function definition(): array
    {
        $name = 'Perangkat '.$this->faker->unique()->numerify('##');

        return [
            'name' => $name,
            'session_name' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'phone' => '62812'.$this->faker->numerify('########'),
            'is_active' => true,
            'last_used_at' => null,
        ];
    }
}
