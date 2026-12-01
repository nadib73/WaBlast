<?php

namespace Database\Seeders;

use App\Models\WhatsAppDevice;
use Illuminate\Database\Seeder;

class WhatsAppDeviceSeeder extends Seeder
{
    public function run(): void
    {
        WhatsAppDevice::updateOrCreate(
            ['session_name' => (string) config('wa.waha.session', 'default')],
            [
                'name' => 'Perangkat Utama',
                'is_active' => true,
            ],
        );
    }
}
