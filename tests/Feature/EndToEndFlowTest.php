<?php

namespace Tests\Feature;

use App\Contracts\WhatsAppGateway;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\WhatsApp\SendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class EndToEndFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_broadcast_workflow_from_login_to_completion_and_export(): void
    {
        $this->freezeSecond();

        $user = User::factory()->create([
            'email' => 'operator@wablast.test',
            'password' => 'secret123',
        ]);

        // 1. Login
        $this->post(route('login'), [
            'email' => 'operator@wablast.test',
            'password' => 'secret123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('status')->andReturn([
                'connected' => true,
                'status' => 'WORKING',
                'needs_start' => false,
                'raw' => [],
            ]);
            $mock->shouldReceive('send')
                ->twice()
                ->andReturn(SendResult::ok(['id' => 'msg-1']), SendResult::ok(['id' => 'msg-2']));
        });

        // 2. Dashboard loads
        $this->get(route('dashboard'))->assertOk()->assertSee('Ringkasan Operasional');

        // 3. Contacts CRUD
        $this->post(route('contacts.store'), [
            'name' => 'Rina Permata',
            'phone' => '0812-9999-1111',
            'notes' => 'Pelanggan VIP',
        ])->assertRedirect();

        $this->post(route('contacts.store'), [
            'name' => 'Doni Pratama',
            'phone' => '+62 813 8888 2222',
        ])->assertRedirect();

        $contact = Contact::where('phone', '6281299991111')->firstOrFail();

        $this->put(route('contacts.update', $contact), [
            'name' => 'Rina Permata Sari',
            'phone' => '081299991111',
            'notes' => 'VIP Utama',
            'is_active' => '1',
        ])->assertRedirect(route('contacts.index'));

        // 4. Templates CRUD + flexible variable casing/whitespace
        $this->post(route('templates.store'), [
            'name' => 'Promo Akhir Tahun',
            'body' => 'Halo {{  Nama  }}, nomor terdaftar Anda {{ NOMOR }}.',
        ])->assertRedirect(route('templates.index'));

        $template = MessageTemplate::firstOrFail();

        // 5. Create campaign using template + contacts
        $createResponse = $this->post(route('campaigns.store'), [
            'name' => 'Blast Desember',
            'message_template_id' => $template->id,
            'message_body' => '',
            'source' => 'contacts',
            'delay_min' => 1,
            'delay_max' => 1,
        ]);

        $campaign = Campaign::firstOrFail();
        $createResponse->assertRedirect(route('campaigns.show', $campaign));
        $this->assertSame(2, $campaign->total_recipients);

        $rinaRecipient = $campaign->recipients()->where('phone', '6281299991111')->firstOrFail();
        $this->assertSame(
            'Halo Rina Permata Sari, nomor terdaftar Anda +62 8129 9991 111.',
            $rinaRecipient->message,
        );

        // 6. Start campaign
        $this->post(route('campaigns.start', $campaign))
            ->assertRedirect(route('campaigns.show', $campaign));

        $this->assertSame(CampaignStatus::Running, $campaign->fresh()->status);

        // 7. Tick 1st recipient -> sent
        $this->postJson(route('campaigns.tick', $campaign))
            ->assertOk()
            ->assertJson(['state' => 'sent', 'sent' => 1, 'finished' => false]);

        // Advance past server-side cooldown
        $this->travel(2)->seconds();

        // 8. Tick 2nd recipient -> sent & completed
        $this->postJson(route('campaigns.tick', $campaign))
            ->assertOk()
            ->assertJson(['state' => 'sent', 'sent' => 2, 'finished' => true, 'status' => 'completed']);

        $campaign->refresh();
        $this->assertSame(CampaignStatus::Completed, $campaign->status);
        $this->assertSame(2, $campaign->sent_count);
        $this->assertSame(0, $campaign->failed_count);

        // 9. Export CSV report
        $export = $this->get(route('campaigns.export', $campaign));
        $export->assertOk();
        $this->assertStringContainsString('Rina Permata Sari', $export->streamedContent());
        $this->assertStringContainsString('Doni Pratama', $export->streamedContent());
    }

    public function test_scheduled_campaign_pauses_instead_of_running_when_whatsapp_is_disconnected(): void
    {
        $user = User::factory()->create();

        $campaign = Campaign::create([
            'name' => 'Blast Terjadwal',
            'message_body' => 'Halo',
            'status' => CampaignStatus::Draft,
            'delay_min' => 5,
            'delay_max' => 10,
            'total_recipients' => 1,
            'scheduled_at' => now()->subMinute(),
        ]);

        $campaign->recipients()->create([
            'phone' => '6281234567890',
            'message' => 'Halo',
            'status' => RecipientStatus::Pending,
        ]);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('status')->once()->andReturn([
                'connected' => false,
                'status' => 'SCAN_QR_CODE',
                'needs_start' => false,
                'raw' => [],
            ]);
        });

        $this->actingAs($user)
            ->get(route('campaigns.show', $campaign))
            ->assertOk()
            ->assertSee('Jadwal pengiriman tiba namun WhatsApp belum terhubung');

        $this->assertSame(CampaignStatus::Paused, $campaign->fresh()->status);
    }
}
