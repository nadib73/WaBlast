<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Services\CampaignSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class CampaignTickController extends Controller
{
    public function __invoke(Campaign $campaign, CampaignSender $sender): JsonResponse
    {
        $lock = Cache::lock('campaign-tick:'.$campaign->id, 60);

        if (! $lock->get()) {
            return response()->json([
                'state' => 'busy',
                'message' => 'Menunggu proses pengiriman sebelumnya...',
            ], 429);
        }

        try {
            $result = $sender->sendNext($campaign);
        } finally {
            $lock->release();
        }

        return response()->json($result);
    }
}
