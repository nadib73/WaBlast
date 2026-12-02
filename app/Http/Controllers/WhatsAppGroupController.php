<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppDevice;
use App\Models\WhatsAppGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WhatsAppGroupController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $deviceId = $request->query('device_id');

        $groups = WhatsAppGroup::query()
            ->with('device')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('jid', 'like', "%{$search}%");
                });
            })
            ->when(is_numeric($deviceId), fn ($query) => $query->where('whatsapp_device_id', (int) $deviceId))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $devices = WhatsAppDevice::orderBy('id')->get();

        return view('groups.index', compact('groups', 'devices', 'search', 'deviceId'));
    }

    public function toggle(WhatsAppGroup $group): RedirectResponse
    {
        $group->is_active = ! $group->is_active;
        $group->save();

        $label = $group->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Grup \"{$group->name}\" {$label}.");
    }

    public function destroy(WhatsAppGroup $group): RedirectResponse
    {
        $group->delete();

        return back()->with('success', 'Grup berhasil dihapus dari daftar.');
    }
}
