<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\User;
use App\Models\WhatsAppDevice;
use App\Models\WhatsAppGroup;
use App\Services\WhatsApp\WahaGateway;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeviceSyncAndGroupCampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_connected_device_automatically_syncs_contacts_and_groups_on_first_link(): void
    {
        $user = User::factory()->create();

        Contact::create([
            'name' => 'Nama Kustom Lama',
            'phone' => '6281111111111',
            'is_active' => true,
        ]);

        $device = WhatsAppDevice::create([
            'name' => 'HP Kantor',
            'session_name' => 'default',
            'is_active' => true,
        ]);

        config(['wa.driver' => 'waha', 'wa.waha.base_url' => 'http://127.0.0.1:3000', 'wa.waha.api_key' => 'secret', 'wa.waha.session' => 'default']);

        Http::fake([
            '127.0.0.1:3000/api/sessions/default' => Http::response([
                'name' => 'default',
                'status' => 'WORKING',
                'me' => ['id' => '6281234567890:1@s.whatsapp.net'],
            ], 200),
            '127.0.0.1:3000/api/default/contacts' => Http::response([
                ['id' => '6281111111111@s.whatsapp.net', 'phone' => '6281111111111', 'name' => 'Nama dari WA'],
                ['id' => '6282222222222@s.whatsapp.net', 'phone' => '6282222222222', 'name' => 'Budi WA'],
            ], 200),
            '127.0.0.1:3000/api/default/groups' => Http::response([
                ['id' => '120363012345678901@g.us', 'subject' => 'Grup Tim Sales', 'size' => 15],
                ['id' => '120363098765432109@g.us', 'subject' => 'Grup Pelanggan VIP', 'size' => 42],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('whatsapp.index'))
            ->assertOk()
            ->assertSee('2 grup');

        $this->assertDatabaseHas('contacts', [
            'phone' => '6281111111111',
            'name' => 'Nama Kustom Lama',
        ]);

        $this->assertDatabaseHas('contacts', [
            'phone' => '6282222222222',
            'name' => 'Budi WA',
        ]);

        $this->assertDatabaseHas('whatsapp_groups', [
            'whatsapp_device_id' => $device->id,
            'jid' => '120363012345678901@g.us',
            'name' => 'Grup Tim Sales',
            'participants_count' => 15,
        ]);

        $this->assertDatabaseHas('whatsapp_groups', [
            'whatsapp_device_id' => $device->id,
            'jid' => '120363098765432109@g.us',
            'name' => 'Grup Pelanggan VIP',
            'participants_count' => 42,
        ]);

        $device->refresh();
        $this->assertNotNull($device->last_synced_at);
    }

    public function test_manual_sync_endpoint_updates_groups_and_merges_contacts(): void
    {
        $user = User::factory()->create();
        $device = WhatsAppDevice::create([
            'name' => 'CS 1',
            'session_name' => 'cs-1',
            'is_active' => true,
            'last_synced_at' => now()->subDay(),
        ]);

        config(['wa.driver' => 'waha', 'wa.waha.base_url' => 'http://127.0.0.1:3000', 'wa.waha.api_key' => 'secret']);

        Http::fake([
            '127.0.0.1:3000/api/sessions/cs-1' => Http::response(['name' => 'cs-1', 'status' => 'WORKING'], 200),
            '127.0.0.1:3000/api/cs-1/contacts' => Http::response([
                ['id' => '6283333333333@s.whatsapp.net', 'phone' => '6283333333333', 'name' => 'Siti Baru'],
            ], 200),
            '127.0.0.1:3000/api/cs-1/groups' => Http::response([
                ['id' => '120363000000000001@g.us', 'subject' => 'Info Promo', 'size' => 25],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('whatsapp.devices.sync', $device))
            ->assertRedirect(route('whatsapp.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('contacts', [
            'phone' => '6283333333333',
            'name' => 'Siti Baru',
        ]);

        $this->assertDatabaseHas('whatsapp_groups', [
            'whatsapp_device_id' => $device->id,
            'jid' => '120363000000000001@g.us',
            'name' => 'Info Promo',
        ]);
    }

    public function test_campaign_can_target_synced_whatsapp_groups_and_keeps_group_jid_intact(): void
    {
        $user = User::factory()->create();
        $device = WhatsAppDevice::create([
            'name' => 'Utama',
            'session_name' => 'default',
            'is_active' => true,
        ]);

        $groupA = WhatsAppGroup::create([
            'whatsapp_device_id' => $device->id,
            'jid' => '120363011111111111@g.us',
            'name' => 'Grup Reseller',
            'participants_count' => 30,
            'is_active' => true,
        ]);

        $groupB = WhatsAppGroup::create([
            'whatsapp_device_id' => $device->id,
            'jid' => '120363022222222222@g.us',
            'name' => 'Grup Internal',
            'participants_count' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('campaigns.store'), [
                'name' => 'Pengumuman Grup',
                'message_body' => 'Halo {{ nama }}, ada update baru!',
                'source' => 'groups',
                'group_ids' => [$groupA->id],
                'delay_min' => 5,
                'delay_max' => 10,
            ])
            ->assertRedirect();

        $campaign = Campaign::where('name', 'Pengumuman Grup')->firstOrFail();

        $this->assertSame(1, $campaign->total_recipients);
        $this->assertDatabaseHas('campaign_recipients', [
            'campaign_id' => $campaign->id,
            'phone' => $groupA->jid,
            'name' => 'Grup Reseller',
            'message' => 'Halo Grup Reseller, ada update baru!',
        ]);
        $this->assertDatabaseMissing('campaign_recipients', [
            'campaign_id' => $campaign->id,
            'phone' => $groupB->jid,
        ]);

        $this->assertSame('120363011111111111@g.us', PhoneNumber::toChatId('120363011111111111@g.us'));

        config(['wa.waha.base_url' => 'http://127.0.0.1:3000', 'wa.waha.api_key' => 'secret', 'wa.waha.session' => 'default']);

        Http::fake([
            '127.0.0.1:3000/api/sendText' => Http::response(['id' => 'msg-1'], 201),
        ]);

        $gateway = new WahaGateway;
        $result = $gateway->send($groupA->jid, 'Tes kirim ke grup');

        $this->assertTrue($result->ok);
        Http::assertSent(fn ($request) => $request['chatId'] === '120363011111111111@g.us');
    }

    public function test_groups_index_and_toggle_work(): void
    {
        $user = User::factory()->create();
        $device = WhatsAppDevice::create([
            'name' => 'Utama',
            'session_name' => 'default',
            'is_active' => true,
        ]);

        $group = WhatsAppGroup::create([
            'whatsapp_device_id' => $device->id,
            'jid' => '120363033333333333@g.us',
            'name' => 'Grup Test',
            'participants_count' => 8,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('groups.index'))
            ->assertOk()
            ->assertSee('Grup Test');

        $this->actingAs($user)
            ->patch(route('groups.toggle', $group))
            ->assertRedirect();

        $this->assertFalse($group->fresh()->is_active);
    }
}
