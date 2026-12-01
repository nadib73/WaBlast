<?php

namespace App\Http\Controllers;

use App\Contracts\WhatsAppGateway;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\WhatsAppDevice;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(WhatsAppGateway $gateway): View
    {
        $stats = [
            'contacts' => Contact::count(),
            'active_contacts' => Contact::active()->count(),
            'campaigns' => Campaign::count(),
            'sent_today' => CampaignRecipient::where('status', RecipientStatus::Sent->value)
                ->where('sent_at', '>=', now()->startOfDay())
                ->count(),
            'failed_today' => CampaignRecipient::where('status', RecipientStatus::Failed->value)
                ->where('updated_at', '>=', now()->startOfDay())
                ->count(),
        ];

        $campaigns = Campaign::latest()->take(5)->get();
        $devices = WhatsAppDevice::allEnsuringDefault();
        $defaultSession = (string) config('wa.waha.session', 'default');

        $deviceSummaries = [];
        $connectedCount = 0;

        foreach ($devices as $device) {
            $status = $device->session_name === $defaultSession
                ? $gateway->status()
                : $gateway->status($device->session_name);

            if ($status['connected']) {
                $connectedCount++;
                $device->syncPhoneFromGateway($status['raw']);
            }

            $deviceSummaries[] = [
                'device' => $device,
                'connected' => $status['connected'],
                'status' => $status['status'],
            ];
        }

        $wa = [
            'connected' => $connectedCount > 0,
            'connected_count' => $connectedCount,
            'total_count' => count($deviceSummaries),
            'status' => $connectedCount > 0
                ? "{$connectedCount} dari ".count($deviceSummaries).' perangkat aktif'
                : 'Belum ada perangkat terhubung',
        ];

        return view('dashboard', compact('stats', 'campaigns', 'wa', 'deviceSummaries'));
    }
}
