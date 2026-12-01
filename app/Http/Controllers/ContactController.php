<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $phoneSearch = $this->phoneSearchTerm($search);

        $contacts = Contact::query()
            ->when($search !== '', function ($query) use ($search, $phoneSearch) {
                $query->where(function ($q) use ($search, $phoneSearch) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->when($phoneSearch !== null, fn ($q) => $q->orWhere('phone', 'like', "%{$phoneSearch}%"));
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('contacts.index', compact('contacts', 'search'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $phone = PhoneNumber::normalize($data['phone']);

        if ($phone === null) {
            return back()->withErrors(['phone' => 'Nomor tidak valid. Contoh: 08123456789.'])->withInput();
        }

        if (Contact::where('phone', $phone)->exists()) {
            return back()->withErrors(['phone' => 'Nomor sudah terdaftar.'])->withInput();
        }

        Contact::create([
            'name' => $data['name'] ?? null,
            'phone' => $phone,
            'notes' => $data['notes'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', 'Kontak berhasil ditambahkan.');
    }

    public function edit(Contact $contact): View
    {
        return view('contacts.edit', compact('contact'));
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $phone = PhoneNumber::normalize($data['phone']);

        if ($phone === null) {
            return back()->withErrors(['phone' => 'Nomor tidak valid.'])->withInput();
        }

        if (Contact::where('phone', $phone)->whereKeyNot($contact->id)->exists()) {
            return back()->withErrors(['phone' => 'Nomor sudah dipakai kontak lain.'])->withInput();
        }

        $contact->update([
            'name' => $data['name'] ?? null,
            'phone' => $phone,
            'notes' => $data['notes'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('contacts.index')->with('success', 'Kontak berhasil diperbarui.');
    }

    public function destroy(Contact $contact): RedirectResponse
    {
        $contact->delete();

        return back()->with('success', 'Kontak berhasil dihapus.');
    }

    public function importForm(): View
    {
        return view('contacts.import');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');

        if ($handle === false) {
            return back()->with('error', 'Gagal membaca file CSV.');
        }

        $delimiter = $this->detectDelimiter($handle);

        $imported = 0;
        $skipped = 0;
        $invalid = 0;
        $rowNumber = 0;
        $headerMap = null;

        while (($row = fgetcsv($handle, null, $delimiter)) !== false) {
            $rowNumber++;

            if ($rowNumber === 1 && isset($row[0])) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
            }

            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }

            if ($rowNumber === 1) {
                $headerMap = $this->mapHeader($row);

                if ($headerMap !== null) {
                    continue;
                }
            }

            if ($headerMap !== null) {
                $name = $headerMap['name'] !== null ? trim((string) ($row[$headerMap['name']] ?? '')) : '';
                $phoneRaw = trim((string) ($row[$headerMap['phone']] ?? ''));
            } else {
                $name = trim((string) ($row[0] ?? ''));
                $phoneRaw = trim((string) ($row[1] ?? ($row[0] ?? '')));

                if (count($row) === 1) {
                    $name = '';
                }
            }

            $phone = PhoneNumber::normalize($phoneRaw);

            if ($phone === null) {
                $invalid++;

                continue;
            }

            if (Contact::where('phone', $phone)->exists()) {
                $skipped++;

                continue;
            }

            Contact::create([
                'name' => $name !== '' ? $name : null,
                'phone' => $phone,
                'is_active' => true,
            ]);

            $imported++;

            if ($imported >= 5000) {
                break;
            }
        }

        fclose($handle);

        $message = "Import selesai: {$imported} ditambahkan, {$skipped} duplikat dilewati, {$invalid} nomor tidak valid.";

        return redirect()->route('contacts.index')->with('success', $message);
    }

    /**
     * Ubah kata kunci nomor ke format tersimpan, mis. "0812-34" menjadi "6281234".
     */
    private function phoneSearchTerm(string $search): ?string
    {
        if (! preg_match('/^[\d\s+\-().]+$/', $search)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $search) ?? '';

        if ($digits === '') {
            return null;
        }

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }

    /**
     * Tebak pemisah kolom dari baris pertama. Excel berbahasa Indonesia
     * umumnya menyimpan CSV dengan titik koma, bukan koma.
     *
     * @param  resource  $handle
     */
    private function detectDelimiter($handle): string
    {
        $firstLine = (string) fgets($handle);
        rewind($handle);

        $counts = [
            ',' => substr_count($firstLine, ','),
            ';' => substr_count($firstLine, ';'),
            "\t" => substr_count($firstLine, "\t"),
        ];

        arsort($counts);
        $delimiter = (string) array_key_first($counts);

        return $counts[$delimiter] > 0 ? $delimiter : ',';
    }

    /**
     * @return array{name: int|null, phone: int}|null
     */
    private function mapHeader(array $row): ?array
    {
        $nameIndex = null;
        $phoneIndex = null;

        foreach ($row as $index => $value) {
            $cell = strtolower(trim((string) $value));

            if ($nameIndex === null && in_array($cell, ['nama', 'name'], true)) {
                $nameIndex = $index;
            }

            if ($phoneIndex === null && in_array($cell, ['nomor', 'phone', 'telepon', 'no_hp', 'no hp', 'wa', 'whatsapp'], true)) {
                $phoneIndex = $index;
            }
        }

        if ($phoneIndex === null) {
            return null;
        }

        return ['name' => $nameIndex, 'phone' => $phoneIndex];
    }
}
