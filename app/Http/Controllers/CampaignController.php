<?php

namespace App\Http\Controllers;

use App\Contracts\WhatsAppGateway;
use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\WhatsAppDevice;
use App\Models\WhatsAppGroup;
use App\Support\MessageRenderer;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignController extends Controller
{
    public function index(): View
    {
        $campaigns = Campaign::with('device')->latest()->paginate(15);

        return view('campaigns.index', compact('campaigns'));
    }

    public function create(): View
    {
        $templates = MessageTemplate::orderBy('name')->get();
        $activeContacts = Contact::active()->count();
        $groups = WhatsAppGroup::with('device')->active()->orderBy('name')->get();
        $devices = WhatsAppDevice::allEnsuringDefault();

        return view('campaigns.create', compact('templates', 'activeContacts', 'groups', 'devices'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'message_template_id' => ['nullable', 'exists:message_templates,id'],
            'whatsapp_device_id' => ['nullable', 'exists:whatsapp_devices,id'],
            'message_body' => ['nullable', 'string', 'max:5000'],
            'source' => ['required', 'in:contacts,groups,manual'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => ['integer', 'exists:whatsapp_groups,id'],
            'manual_numbers' => ['nullable', 'string', 'max:20000'],
            'delay_min' => ['required', 'integer', 'min:1', 'max:600'],
            'delay_max' => ['required', 'integer', 'min:1', 'max:600', 'gte:delay_min'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $template = ! empty($data['message_template_id'])
            ? MessageTemplate::find($data['message_template_id'])
            : null;

        $body = trim((string) ($data['message_body'] ?? ''));

        if ($body === '' && $template !== null) {
            $body = $template->body;
        }

        if ($body === '') {
            return back()
                ->withErrors(['message_body' => 'Pesan tidak boleh kosong.'])
                ->withInput();
        }

        $recipients = $this->buildRecipients(
            $data['source'],
            $data['manual_numbers'] ?? '',
            $body,
            $data['group_ids'] ?? [],
        );

        if ($recipients === []) {
            return back()
                ->withErrors(['source' => 'Tidak ada nomor valid untuk dikirimi.'])
                ->withInput();
        }

        $campaign = DB::transaction(function () use ($data, $template, $body, $recipients) {
            $campaign = Campaign::create([
                'name' => $data['name'],
                'message_template_id' => $template?->id,
                'whatsapp_device_id' => ! empty($data['whatsapp_device_id']) ? (int) $data['whatsapp_device_id'] : null,
                'message_body' => $body,
                'status' => CampaignStatus::Draft,
                'delay_min' => $data['delay_min'],
                'delay_max' => $data['delay_max'],
                'total_recipients' => count($recipients),
                'scheduled_at' => ! empty($data['scheduled_at'])
                    ? Carbon::parse($data['scheduled_at'])
                    : null,
            ]);

            foreach (array_chunk($recipients, 200) as $chunk) {
                $campaign->recipients()->createMany($chunk);
            }

            return $campaign;
        });

        return redirect()->route('campaigns.show', $campaign)
            ->with('success', 'Pesan dibuat. Klik "Mulai Kirim" untuk memulai.');
    }

    public function show(Campaign $campaign, WhatsAppGateway $gateway): View
    {
        if ($campaign->status === CampaignStatus::Draft
            && $campaign->scheduled_at !== null
            && $campaign->scheduled_at->isPast()) {
            $connection = $this->connectionForCampaign($campaign, $gateway);

            if ($connection['connected']) {
                $campaign->status = CampaignStatus::Running;
                $campaign->started_at = now();
                $campaign->save();
            } else {
                $campaign->pauseBecause(
                    'Jadwal pengiriman tiba namun WhatsApp belum terhubung ('.$connection['status'].'). Hubungkan lalu klik Lanjutkan.',
                );
            }
        }

        $campaign->load(['template', 'device']);

        $recipients = $campaign->recipients()->with('device')->orderBy('id')->paginate(25);

        return view('campaigns.show', compact('campaign', 'recipients'));
    }

    public function unschedule(Campaign $campaign): RedirectResponse
    {
        if ($campaign->status !== CampaignStatus::Draft) {
            return back()->with('error', 'Pesan sudah berjalan; jadwal tidak bisa dibatalkan.');
        }

        $campaign->scheduled_at = null;
        $campaign->save();

        return redirect()->route('campaigns.show', $campaign)->with('success', 'Jadwal dibatalkan.');
    }

    public function start(Campaign $campaign, WhatsAppGateway $gateway): RedirectResponse
    {
        if ($campaign->status->isFinished()) {
            return back()->with('error', 'Pesan ini sudah selesai. Gunakan "Kirim Ulang yang Gagal" bila perlu.');
        }

        $connection = $this->connectionForCampaign($campaign, $gateway);

        if (! $connection['connected']) {
            return back()->with('error', 'WhatsApp belum terhubung ('.$connection['status'].'). Hubungkan dulu di menu Perangkat WA.');
        }

        $campaign->recipients()
            ->where('status', RecipientStatus::Sending->value)
            ->update(['status' => RecipientStatus::Pending->value]);

        $campaign->status = CampaignStatus::Running;
        $campaign->paused_reason = null;
        $campaign->started_at ??= now();
        $campaign->finished_at = null;
        $campaign->save();

        return redirect()->route('campaigns.show', $campaign)
            ->with('success', 'Pengiriman dimulai. Biarkan halaman ini tetap terbuka sampai selesai.');
    }

    public function pause(Campaign $campaign): RedirectResponse
    {
        if ($campaign->status === CampaignStatus::Running) {
            $campaign->pauseBecause('Dijeda oleh pengguna.');
        }

        return redirect()->route('campaigns.show', $campaign)->with('success', 'Pengiriman dijeda.');
    }

    public function retryFailed(Campaign $campaign): RedirectResponse
    {
        if ($campaign->status === CampaignStatus::Running) {
            return back()->with('error', 'Jeda pengiriman pesan terlebih dahulu sebelum mengirim ulang.');
        }

        $count = $campaign->recipients()
            ->where('status', RecipientStatus::Failed->value)
            ->update([
                'status' => RecipientStatus::Pending->value,
                'error' => null,
            ]);

        if ($count === 0) {
            return back()->with('error', 'Tidak ada penerima gagal untuk dikirim ulang.');
        }

        $campaign->refreshCounters();
        $campaign->status = CampaignStatus::Paused;
        $campaign->paused_reason = "{$count} penerima gagal disiapkan untuk dikirim ulang. Klik Lanjutkan untuk mulai.";
        $campaign->finished_at = null;
        $campaign->save();

        return redirect()->route('campaigns.show', $campaign)
            ->with('success', "{$count} penerima gagal akan dikirim ulang.");
    }

    public function stop(Campaign $campaign): RedirectResponse
    {
        $campaign->recipients()
            ->whereIn('status', [RecipientStatus::Pending->value, RecipientStatus::Sending->value])
            ->update([
                'status' => RecipientStatus::Skipped->value,
                'error' => 'Dihentikan oleh pengguna.',
            ]);

        $campaign->refreshCounters();

        if (! $campaign->status->isFinished()) {
            $campaign->status = CampaignStatus::Completed;
            $campaign->finished_at = now();
            $campaign->save();
        }

        return redirect()->route('campaigns.show', $campaign)->with('success', 'Pengiriman dihentikan.');
    }

    public function destroy(Campaign $campaign): RedirectResponse
    {
        $campaign->delete();

        return redirect()->route('campaigns.index')->with('success', 'Pesan dihapus.');
    }

    public function export(Campaign $campaign): StreamedResponse
    {
        $filename = 'laporan-'.Str::slug($campaign->name).'-'.$campaign->id.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($campaign) {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['No', 'Nama', 'Nomor', 'Perangkat', 'Status', 'Keterangan', 'Waktu']);

            $number = 0;

            $campaign->recipients()->with('device')->orderBy('id')->chunk(500, function ($rows) use ($out, &$number) {
                foreach ($rows as $recipient) {
                    $number++;

                    fputcsv($out, [
                        $number,
                        $recipient->name ?? '',
                        $recipient->formatted_phone,
                        $recipient->device?->name ?? '-',
                        $recipient->status->label(),
                        $recipient->error ?? '',
                        $recipient->sent_at?->format('Y-m-d H:i:s')
                            ?? $recipient->updated_at?->format('Y-m-d H:i:s'),
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Cek apakah perangkat target kampanye (spesifik atau minimal 1 perangkat aktif) sedang terhubung.
     *
     * @return array{connected: bool, status: string}
     */
    private function connectionForCampaign(Campaign $campaign, WhatsAppGateway $gateway): array
    {
        $defaultSession = (string) config('wa.waha.session', 'default');

        if ($campaign->whatsapp_device_id !== null) {
            $device = WhatsAppDevice::find($campaign->whatsapp_device_id);

            if ($device === null) {
                return ['connected' => false, 'status' => 'Perangkat tidak ditemukan'];
            }

            $status = $device->session_name === $defaultSession
                ? $gateway->status()
                : $gateway->status($device->session_name);

            return [
                'connected' => $status['connected'],
                'status' => $device->name.': '.$status['status'],
            ];
        }

        $devices = WhatsAppDevice::allEnsuringDefault()->where('is_active', true)->values();

        if ($devices->isEmpty()) {
            return ['connected' => false, 'status' => 'Tidak ada perangkat aktif'];
        }

        $lastStatus = 'Terputus';

        foreach ($devices as $device) {
            $status = $device->session_name === $defaultSession
                ? $gateway->status()
                : $gateway->status($device->session_name);

            if ($status['connected']) {
                return ['connected' => true, 'status' => $status['status']];
            }

            $lastStatus = $status['status'];
        }

        return ['connected' => false, 'status' => $lastStatus];
    }

    /**
     * @param  array<int, int|string>  $groupIds
     * @return array<int, array<string, mixed>>
     */
    private function buildRecipients(string $source, string $manual, string $body, array $groupIds = []): array
    {
        $rows = [];
        $seen = [];

        if ($source === 'contacts') {
            foreach (Contact::active()->orderBy('name')->cursor() as $contact) {
                $phone = PhoneNumber::normalize($contact->phone);

                if ($phone === null || isset($seen[$phone])) {
                    continue;
                }

                $seen[$phone] = true;
                $rows[] = $this->recipientRow($contact->id, $contact->name, $phone, $body);
            }

            return $rows;
        }

        if ($source === 'groups') {
            $ids = array_values(array_unique(array_map('intval', $groupIds)));

            if ($ids === []) {
                return [];
            }

            foreach (WhatsAppGroup::active()->whereIn('id', $ids)->orderBy('name')->cursor() as $group) {
                if (isset($seen[$group->jid])) {
                    continue;
                }

                $seen[$group->jid] = true;
                $rows[] = $this->recipientRow(null, $group->name, $group->jid, $body);
            }

            return $rows;
        }

        foreach (preg_split('/\r\n|\r|\n/', $manual) as $line) {
            $line = trim((string) $line);

            if ($line === '') {
                continue;
            }

            $parts = preg_split('/[,;\t]/', $line);
            $name = null;
            $phoneRaw = $line;

            if ($parts !== false && count($parts) >= 2) {
                $name = trim((string) $parts[0]);
                $phoneRaw = trim((string) $parts[1]);
            }

            $phone = PhoneNumber::normalize($phoneRaw);

            if ($phone === null || isset($seen[$phone])) {
                continue;
            }

            $seen[$phone] = true;
            $rows[] = $this->recipientRow(null, $name !== '' ? $name : null, $phone, $body);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function recipientRow(?int $contactId, ?string $name, string $phone, string $body): array
    {
        $message = MessageRenderer::render($body, [
            'nama' => $name ?: 'Kak',
            'name' => $name ?: 'Kak',
            'nomor' => PhoneNumber::format($phone),
            'phone' => PhoneNumber::format($phone),
        ]);

        return [
            'contact_id' => $contactId,
            'name' => $name,
            'phone' => $phone,
            'message' => $message,
            'status' => RecipientStatus::Pending->value,
            'attempts' => 0,
        ];
    }
}
