<?php

namespace App\Http\Controllers;

use App\Contracts\WhatsAppGateway;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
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
        $wa = $gateway->status();

        return view('dashboard', compact('stats', 'campaigns', 'wa'));
    }
}
