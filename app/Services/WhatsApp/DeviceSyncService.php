<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppGateway;
use App\Models\Contact;
use App\Models\WhatsAppDevice;
use App\Models\WhatsAppGroup;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;

class DeviceSyncService
{
    public function __construct(private readonly WhatsAppGateway $gateway) {}

    /**
     * Tarik kontak dan grup dari perangkat yang terhubung lalu simpan ke database.
     *
     * @return array{contacts_added: int, contacts_updated: int, groups_synced: int}
     */
    public function sync(WhatsAppDevice $device): array
    {
        $defaultSession = (string) config('wa.waha.session', 'default');
        $session = $device->session_name === $defaultSession ? null : $device->session_name;

        $remoteContacts = $this->gateway->contacts($session);
        $remoteGroups = $this->gateway->groups($session);

        $contactsAdded = 0;
        $contactsUpdated = 0;
        $groupsSynced = 0;

        DB::transaction(function () use (
            $device,
            $remoteContacts,
            $remoteGroups,
            &$contactsAdded,
            &$contactsUpdated,
            &$groupsSynced,
        ): void {
            foreach ($remoteContacts as $item) {
                $phone = PhoneNumber::normalize($item['phone']);

                if ($phone === null) {
                    continue;
                }

                $name = isset($item['name']) && trim((string) $item['name']) !== ''
                    ? trim((string) $item['name'])
                    : null;

                $existing = Contact::where('phone', $phone)->first();

                if ($existing === null) {
                    Contact::create([
                        'name' => $name,
                        'phone' => $phone,
                        'notes' => 'Disinkronkan dari '.$device->name,
                        'is_active' => true,
                    ]);
                    $contactsAdded++;
                } elseif (($existing->name === null || $existing->name === '') && $name !== null) {
                    $existing->name = $name;
                    $existing->save();
                    $contactsUpdated++;
                }
            }

            $activeJids = [];

            foreach ($remoteGroups as $group) {
                $jid = trim((string) ($group['id'] ?? ''));

                if ($jid === '' || ! PhoneNumber::isGroupJid($jid)) {
                    continue;
                }

                $activeJids[] = $jid;

                WhatsAppGroup::updateOrCreate(
                    [
                        'whatsapp_device_id' => $device->id,
                        'jid' => $jid,
                    ],
                    [
                        'name' => mb_substr(trim((string) ($group['subject'] ?? 'Grup Tanpa Nama')), 0, 255),
                        'participants_count' => max(0, (int) ($group['size'] ?? 0)),
                    ],
                );
                $groupsSynced++;
            }

            if ($activeJids !== []) {
                WhatsAppGroup::where('whatsapp_device_id', $device->id)
                    ->whereNotIn('jid', $activeJids)
                    ->delete();
            }

            $device->last_synced_at = now();
            $device->save();
        });

        return [
            'contacts_added' => $contactsAdded,
            'contacts_updated' => $contactsUpdated,
            'groups_synced' => $groupsSynced,
        ];
    }
}
