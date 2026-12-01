<?php

namespace Tests\Feature;

use App\Contracts\WhatsAppGateway;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\User;
use App\Services\WhatsApp\SendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class CampaignSendingTest extends TestCase
{
    use RefreshDatabase;

    private const CONNECTED = ['connected' => true, 'status' => 'WORKING', 'needs_start' => false, 'raw' => []];

    private const DISCONNECTED = ['connected' => false, 'status' => 'SCAN_QR_CODE', 'needs_start' => false, 'raw' => []];

    protected function setUp(): void
    {
        parent::setUp();

        config(['wa.daily_limit' => 100]);
        $this->freezeSecond();
    }

    public function test_tick_sends_next_recipient_and_sets_server_side_cooldown(): void
    {
        $campaign = $this->runningCampaign(['6281111111111', '6282222222222']);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('send')->once()->with('6281111111111', 'Halo')->andReturn(SendResult::ok());
        });

        $response = $this->actingAs(User::factory()->create())->postJson(route('campaigns.tick', $campaign));

        $response->assertOk()->assertJson(['state' => 'sent', 'sent' => 1, 'next_delay_ms' => 5000]);
        $this->assertSame(RecipientStatus::Sent, $campaign->recipients()->orderBy('id')->first()->status);
        $this->assertTrue($campaign->fresh()->next_send_at->equalTo(now()->addSeconds(5)));
    }

    public function test_tick_during_cooldown_does_not_send(): void
    {
        $campaign = $this->runningCampaign(['6281111111111'], ['next_send_at' => now()->addSeconds(4)]);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('send');
        });

        $response = $this->actingAs(User::factory()->create())->postJson(route('campaigns.tick', $campaign));

        $response->assertOk()->assertJson(['state' => 'cooldown', 'next_delay_ms' => 4000]);
        $this->assertSame(RecipientStatus::Pending, $campaign->recipients()->first()->status);
    }

    public function test_failed_send_while_disconnected_pauses_campaign_and_requeues_recipient(): void
    {
        $campaign = $this->runningCampaign(['6281111111111', '6282222222222']);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('send')->once()->andReturn(SendResult::fail('Session not working'));
            $mock->shouldReceive('status')->once()->andReturn(self::DISCONNECTED);
        });

        $response = $this->actingAs(User::factory()->create())->postJson(route('campaigns.tick', $campaign));

        $response->assertOk()->assertJson(['state' => 'disconnected', 'status' => 'paused', 'failed' => 0]);

        $campaign->refresh();
        $this->assertSame(CampaignStatus::Paused, $campaign->status);
        $this->assertStringContainsString('WhatsApp terputus', $campaign->paused_reason);
        $this->assertSame(0, $campaign->recipients()->where('status', RecipientStatus::Pending->value)->count() - 2);
    }

    public function test_failed_send_while_connected_marks_only_that_recipient_failed(): void
    {
        $campaign = $this->runningCampaign(['6281111111111', '6282222222222']);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('send')->once()->andReturn(SendResult::fail('Number not on WhatsApp'));
            $mock->shouldReceive('status')->once()->andReturn(self::CONNECTED);
        });

        $response = $this->actingAs(User::factory()->create())->postJson(route('campaigns.tick', $campaign));

        $response->assertOk()->assertJson(['state' => 'failed', 'status' => 'running', 'failed' => 1]);

        $failed = $campaign->recipients()->orderBy('id')->first();
        $this->assertSame(RecipientStatus::Failed, $failed->status);
        $this->assertSame('Number not on WhatsApp', $failed->error);
    }

    public function test_tick_pauses_campaign_when_daily_limit_is_reached(): void
    {
        config(['wa.daily_limit' => 1]);

        $finished = $this->runningCampaign(['6283333333333']);
        $finished->recipients()->update(['status' => RecipientStatus::Sent->value, 'sent_at' => now()]);

        $campaign = $this->runningCampaign(['6281111111111']);

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('send');
        });

        $response = $this->actingAs(User::factory()->create())->postJson(route('campaigns.tick', $campaign));

        $response->assertOk()->assertJson(['state' => 'limit_reached', 'status' => 'paused']);
        $this->assertStringContainsString('Batas harian', $campaign->fresh()->paused_reason);
    }

    /**
     * @param  array<int, string>  $phones
     * @param  array<string, mixed>  $attributes
     */
    private function runningCampaign(array $phones, array $attributes = []): Campaign
    {
        $campaign = Campaign::create(array_merge([
            'name' => 'Promo Uji',
            'message_body' => 'Halo',
            'status' => CampaignStatus::Running,
            'delay_min' => 5,
            'delay_max' => 5,
            'total_recipients' => count($phones),
        ], $attributes));

        foreach ($phones as $phone) {
            CampaignRecipient::create([
                'campaign_id' => $campaign->id,
                'phone' => $phone,
                'message' => 'Halo',
                'status' => RecipientStatus::Pending,
            ]);
        }

        return $campaign;
    }
}
