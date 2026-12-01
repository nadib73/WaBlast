<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ContactImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_supports_semicolon_delimiter_and_utf8_bom(): void
    {
        $user = User::factory()->create();

        $csv = "\xEF\xBB\xBFnama;nomor\nBudi Santoso;081234567890\nSiti Aminah;+62 898-7654-3210\nTidak Valid;abc\n";
        $file = UploadedFile::fake()->createWithContent('kontak.csv', $csv);

        $response = $this->actingAs($user)->post(route('contacts.import.store'), [
            'file' => $file,
        ]);

        $response->assertRedirect(route('contacts.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('contacts', ['name' => 'Budi Santoso', 'phone' => '6281234567890']);
        $this->assertDatabaseHas('contacts', ['name' => 'Siti Aminah', 'phone' => '6289876543210']);
        $this->assertSame(2, Contact::count());
    }

    public function test_import_handles_phone_only_header_without_using_phone_as_name(): void
    {
        $user = User::factory()->create();

        $csv = "whatsapp\n081234567890\n";
        $file = UploadedFile::fake()->createWithContent('nomor.csv', $csv);

        $this->actingAs($user)->post(route('contacts.import.store'), [
            'file' => $file,
        ])->assertRedirect(route('contacts.index'));

        $contact = Contact::firstOrFail();
        $this->assertSame('6281234567890', $contact->phone);
        $this->assertNull($contact->name);
    }

    public function test_contact_search_finds_indonesian_local_prefix_and_separators(): void
    {
        $user = User::factory()->create();

        Contact::create(['name' => 'Budi Santoso', 'phone' => '6281234567890', 'is_active' => true]);
        Contact::create(['name' => 'Andi Wijaya', 'phone' => '6289999999999', 'is_active' => true]);

        $response = $this->actingAs($user)->get(route('contacts.index', ['q' => '0812-3456']));

        $response->assertOk();
        $response->assertSee('Budi Santoso');
        $response->assertDontSee('Andi Wijaya');
    }
}
