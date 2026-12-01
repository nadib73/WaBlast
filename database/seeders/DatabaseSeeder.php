<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@wablast.test'],
            [
                'name' => 'Administrator',
                'password' => 'password',
            ],
        );

        MessageTemplate::updateOrCreate(
            ['name' => 'Sapaan Umum'],
            [
                'body' => 'Halo {{nama}}! Ini pesan contoh dari WA Blast. '
                    .'Balas pesan ini jika ada pertanyaan. Terima kasih.',
            ],
        );

        $contacts = [
            ['name' => 'Budi Santoso', 'phone' => '6281234567890'],
            ['name' => 'Siti Aminah', 'phone' => '6289876543210'],
            ['name' => 'Andi Wijaya', 'phone' => '6281234500001'],
        ];

        foreach ($contacts as $contact) {
            Contact::updateOrCreate(
                ['phone' => $contact['phone']],
                ['name' => $contact['name'], 'is_active' => true],
            );
        }

        $this->call(WhatsAppDeviceSeeder::class);
    }
}
