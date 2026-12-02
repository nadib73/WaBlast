<?php

namespace Tests\Feature;

use App\Contracts\WhatsAppGateway;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\User;
use App\Models\WhatsAppDevice;
use App\Services\WhatsApp\SendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class MultiDeviceWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'wa.driver' => 'waha',
            'wa.waha.session' => 'default',
            'wa.daily_limit' => 100,
        ]);
    }

    public function test_can_add_toggle_poll_and_delete_additional_whatsapp_devices(): void
    {
        $user = User::factory()->create();
        $primary = WhatsAppDevice::ensureDefault();

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('start')
                ->once()
                ->with('admin-cs-2')
                ->andReturn(['ok' => true, 'message' => 'Started', 'raw' => []]);

            $mock->shouldReceive('status')
                ->once()
                ->withNoArgs()
                ->andReturn([
                    'connected' => true,
                    'status' => 'WORKING',
                    'needs_start' => false,
                    'raw' => ['me' => ['id' => '6281122334455:14@s.whatsapp.net']],
                ]);

            $mock->shouldReceive('status')
                ->once()
                ->with('admin-cs-2')
                ->andReturn([
                    'connected' => false,
                    'status' => 'SCAN_QR_CODE',
                    'needs_start' => false,
                    'raw' => [],
                ]);

            $mock->shouldReceive('qr')
                ->once()
                ->with('admin-cs-2')
                ->andReturn('data:image/png;base64,QR_CS2');

            $mock->shouldReceive('logout')
                ->once()
                ->with('admin-cs-2')
                ->andReturn(['ok' => true, 'message' => 'Logged out']);

            $mock->shouldReceive('contacts')->zeroOrMoreTimes()->andReturn([]);
            $mock->shouldReceive('groups')->zeroOrMoreTimes()->andReturn([]);
        });

        // 1. Add 2nd device
        $this->actingAs($user)
            ->post(route('whatsapp.devices.store'), ['name' => 'Admin CS 2'])
            ->assertRedirect(route('whatsapp.index'));

        $second = WhatsAppDevice::where('session_name', 'admin-cs-2')->firstOrFail();
        $this->assertTrue($second->is_active);

        // 2. Poll all devices (?all=1)
        $poll = $this->actingAs($user)
            ->getJson(route('whatsapp.status', ['all' => 1]))
            ->assertOk()
            ->assertJson([
                'connected_count' => 1,
                'total_count' => 2,
            ]);

        $this->assertSame('6281122334455', $primary->fresh()->phone);
        $this->assertSame('data:image/png;base64,QR_CS2', $poll->json('devices.1.qr'));

        // 3. Toggle rotation state
        $this->actingAs($user)
            ->patch(route('whatsapp.devices.toggle', $second))
            ->assertRedirect(route('whatsapp.index'));

        $this->assertFalse($second->fresh()->is_active);

        // 4. Delete 2nd device succeeds, then deleting last remaining device is blocked
        $this->actingAs($user)
            ->delete(route('whatsapp.devices.destroy', $second))
            ->assertRedirect(route('whatsapp.index'));

        $this->assertDatabaseMissing('whatsapp_devices', ['id' => $second->id]);

        $this->actingAs($user)
            ->delete(route('whatsapp.devices.destroy', $primary))
            ->assertRedirect(route('whatsapp.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('whatsapp_devices', ['id' => $primary->id]);
    }

    public function test_campaign_rotates_messages_across_multiple_devices_and_fails_over_when_one_disconnects(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        $device1 = WhatsAppDevice::create([
            'name' => 'Perangkat 1',
            'session_name' => 'default',
            'is_active' => true,
        ]);

        $device2 = WhatsAppDevice::create([
            'name' => 'Perangkat 2',
            'session_name' => 'cs-2',
            'is_active' => true,
        ]);

        $campaign = Campaign::create([
            'name' => 'Blast Rotasi',
            'whatsapp_device_id' => null,
            'message_body' => 'Halo',
            'status' => CampaignStatus::Running,
            'delay_min' => 1,
            'delay_max' => 1,
            'total_recipients' => 3,
        ]);

        $r1 = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'phone' => '6281111111111',
            'message' => 'Halo 1',
            'status' => RecipientStatus::Pending,
        ]);
        $r2 = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'phone' => '6282222222222',
            'message' => 'Halo 2',
            'status' => RecipientStatus::Pending,
        ]);
        $r3 = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'phone' => '6283333333333',
            'message' => 'Halo 3',
            'status' => RecipientStatus::Pending,
        ]);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            // Tick 1 -> Perangkat 1 (default)
            $mock->shouldReceive('send')
                ->once()
                ->with('6281111111111', 'Halo 1')
                ->andReturn(SendResult::ok());

            // Tick 2 -> Perangkat 2 (cs-2)
            $mock->shouldReceive('send')
                ->once()
                ->with('6282222222222', 'Halo 2', 'cs-2')
                ->andReturn(SendResult::ok());

            // Tick 3 -> Perangkat 1 tries first, fails because disconnected -> automatically fails over to Perangkat 2!
            $mock->shouldReceive('send')
                ->once()
                ->with('6283333333333', 'Halo 3')
                ->andReturn(SendResult::fail('Sesi belum terhubung'));
            $mock->shouldReceive('status')
                ->once()
                ->withNoArgs()
                ->andReturn(['connected' => false, 'status' => 'STOPPED', 'needs_start' => true, 'raw' => []]);
            $mock->shouldReceive('send')
                ->once()
                ->with('6283333333333', 'Halo 3', 'cs-2')
                ->andReturn(SendResult::ok());
        });

        $this->actingAs($user)
            ->postJson(route('campaigns.tick', $campaign))
            ->assertOk()
            ->assertJson(['state' => 'sent', 'device_name' => 'Perangkat 1']);

        $this->travel(2)->seconds();

        $this->actingAs($user)
            ->postJson(route('campaigns.tick', $campaign))
            ->assertOk()
            ->assertJson(['state' => 'sent', 'device_name' => 'Perangkat 2']);

        $this->travel(2)->seconds();

        $this->actingAs($user)
            ->postJson(route('campaigns.tick', $campaign))
            ->assertOk()
            ->assertJson(['state' => 'sent', 'device_name' => 'Perangkat 2', 'finished' => true]);

        $this->assertSame($device1->id, $r1->fresh()->whatsapp_device_id);
        $this->assertSame($device2->id, $r2->fresh()->whatsapp_device_id);
        $this->assertSame($device2->id, $r3->fresh()->whatsapp_device_id);
        $this->assertSame(CampaignStatus::Completed, $campaign->fresh()->status);
    }

    public function test_campaign_pinned_to_specific_device_uses_only_that_device(): void
    {
        $user = User::factory()->create();

        WhatsAppDevice::create([
            'name' => 'Perangkat Utama',
            'session_name' => 'default',
            'is_active' => true,
        ]);

        $dedicated = WhatsAppDevice::create([
            'name' => 'Nomor Khusus VIP',
            'session_name' => 'vip-wa',
            'is_active' => false, // tetap dipakai bila dipilih secara spesifik
        ]);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('status')
                ->once()
                ->with('vip-wa')
                ->andReturn(['connected' => true, 'status' => 'WORKING', 'needs_start' => false, 'raw' => []]);

            $mock->shouldReceive('send')
                ->once()
                ->with('6289999999999', 'Halo VIP', 'vip-wa')
                ->andReturn(SendResult::ok());
        });

        $create = $this->actingAs($user)->post(route('campaigns.store'), [
            'name' => 'Pesan Khusus VIP',
            'whatsapp_device_id' => $dedicated->id,
            'message_body' => 'Halo VIP',
            'source' => 'manual',
            'manual_numbers' => '089999999999',
            'delay_min' => 1,
            'delay_max' => 1,
        ]);

        $campaign = Campaign::firstOrFail();
        $create->assertRedirect(route('campaigns.show', $campaign));
        $this->assertSame($dedicated->id, $campaign->whatsapp_device_id);

        $this->actingAs($user)
            ->post(route('campaigns.start', $campaign))
            ->assertRedirect(route('campaigns.show', $campaign));

        $this->actingAs($user)
            ->postJson(route('campaigns.tick', $campaign))
            ->assertOk()
            ->assertJson(['state' => 'sent', 'device_name' => 'Nomor Khusus VIP']);

        $this->assertSame($dedicated->id, $campaign->recipients()->firstOrFail()->whatsapp_device_id);
    }
}
