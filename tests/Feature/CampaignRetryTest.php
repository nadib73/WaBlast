<?php

namespace Tests\Feature;

use App\Contracts\WhatsAppGateway;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class CampaignRetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_retry_failed_requeues_failed_recipients_and_sets_paused_status(): void
    {
        $user = User::factory()->create();

        $campaign = Campaign::create([
            'name' => 'Promo Uji',
            'message_body' => 'Halo',
            'status' => CampaignStatus::Completed,
            'delay_min' => 5,
            'delay_max' => 10,
            'total_recipients' => 3,
            'sent_count' => 1,
            'failed_count' => 2,
            'finished_at' => now(),
        ]);

        CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'phone' => '6281111111111',
            'message' => 'Halo',
            'status' => RecipientStatus::Sent,
            'sent_at' => now(),
        ]);

        $failed = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'phone' => '6282222222222',
            'message' => 'Halo',
            'status' => RecipientStatus::Failed,
            'error' => 'Gagal jaringan',
        ]);

        $skipped = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'phone' => '6283333333333',
            'message' => 'Halo',
            'status' => RecipientStatus::Skipped,
            'error' => 'Dihentikan',
        ]);

        $response = $this->actingAs($user)->post(route('campaigns.retry-failed', $campaign));

        $response->assertRedirect(route('campaigns.show', $campaign));

        $campaign->refresh();
        $this->assertSame(CampaignStatus::Paused, $campaign->status);
        $this->assertNull($campaign->finished_at);
        $this->assertSame(RecipientStatus::Pending, $failed->fresh()->status);
        $this->assertNull($failed->fresh()->error);
        $this->assertSame(RecipientStatus::Skipped, $skipped->fresh()->status);
    }

    public function test_retry_failed_is_rejected_while_campaign_is_running(): void
    {
        $user = User::factory()->create();

        $campaign = Campaign::create([
            'name' => 'Promo Jalan',
            'message_body' => 'Halo',
            'status' => CampaignStatus::Running,
            'delay_min' => 5,
            'delay_max' => 10,
            'total_recipients' => 1,
            'failed_count' => 1,
        ]);

        $failed = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'phone' => '6282222222222',
            'message' => 'Halo',
            'status' => RecipientStatus::Failed,
            'error' => 'Timeout',
        ]);

        $response = $this->actingAs($user)
            ->from(route('campaigns.show', $campaign))
            ->post(route('campaigns.retry-failed', $campaign));

        $response->assertRedirect(route('campaigns.show', $campaign));
        $response->assertSessionHas('error');
        $this->assertSame(RecipientStatus::Failed, $failed->fresh()->status);
    }

    public function test_start_blocks_when_whatsapp_is_disconnected_or_campaign_finished(): void
    {
        $user = User::factory()->create();

        $draft = Campaign::create([
            'name' => 'Promo Draft',
            'message_body' => 'Halo',
            'status' => CampaignStatus::Draft,
            'delay_min' => 5,
            'delay_max' => 10,
            'total_recipients' => 1,
        ]);

        $failedCampaign = Campaign::create([
            'name' => 'Promo Failed',
            'message_body' => 'Halo',
            'status' => CampaignStatus::Failed,
            'delay_min' => 5,
            'delay_max' => 10,
            'total_recipients' => 1,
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
            ->from(route('campaigns.show', $draft))
            ->post(route('campaigns.start', $draft))
            ->assertRedirect(route('campaigns.show', $draft))
            ->assertSessionHas('error');

        $this->assertSame(CampaignStatus::Draft, $draft->fresh()->status);

        $this->actingAs($user)
            ->from(route('campaigns.show', $failedCampaign))
            ->post(route('campaigns.start', $failedCampaign))
            ->assertRedirect(route('campaigns.show', $failedCampaign))
            ->assertSessionHas('error');

        $this->assertSame(CampaignStatus::Failed, $failedCampaign->fresh()->status);
    }
}
