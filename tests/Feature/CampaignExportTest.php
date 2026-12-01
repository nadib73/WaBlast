<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_downloads_csv_with_recipient_results(): void
    {
        $user = User::factory()->create();

        $campaign = Campaign::create([
            'name' => 'Promo Uji',
            'message_body' => 'Halo {{nama}}',
            'status' => CampaignStatus::Completed,
            'delay_min' => 1,
            'delay_max' => 2,
            'total_recipients' => 1,
            'sent_count' => 1,
        ]);

        CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'name' => 'Budi',
            'phone' => '6281234567890',
            'message' => 'Halo Budi',
            'status' => RecipientStatus::Sent,
            'sent_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('campaigns.export', $campaign));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        $this->assertStringContainsString('Budi', $content);
        $this->assertStringContainsString('Terkirim', $content);
        $this->assertStringContainsString('+62', $content);
    }

    public function test_export_requires_authentication(): void
    {
        $campaign = Campaign::create([
            'name' => 'Promo Uji',
            'message_body' => 'Halo',
            'status' => CampaignStatus::Draft,
            'delay_min' => 1,
            'delay_max' => 2,
            'total_recipients' => 0,
        ]);

        $this->get(route('campaigns.export', $campaign))->assertRedirect(route('login'));
    }
}
