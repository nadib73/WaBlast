@extends('layouts.app')

@section('title', 'Pesan Baru')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Buat Pesan Baru</h1>
            <p class="wb-page-subtitle">Susun pesan, pilih target penerima, dan atur jeda aman antar pengiriman.</p>
        </div>
        <a href="{{ route('campaigns.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>

    <form method="POST" action="{{ route('campaigns.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-lg-8 d-flex flex-column gap-3">
                <div class="card" data-gsap="card">
                    <div class="card-header d-flex align-items-center gap-2">
                        <i class="bi bi-pencil-square text-primary"></i>
                        <span>Konten Pesan</span>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Judul Pesan <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   value="{{ old('name') }}" placeholder="Contoh: Promo Spesial Akhir Bulan" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Pilih dari Template</label>
                            <select name="message_template_id" id="templateSelect" class="form-select">
                                <option value="">— Tulis pesan sendiri —</option>
                                @foreach ($templates as $template)
                                    <option value="{{ $template->id }}"
                                            data-body="{{ $template->body }}"
                                            @selected(old('message_template_id') == $template->id)>
                                        {{ $template->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                <label class="form-label mb-0">Isi Pesan</label>
                                <div class="d-flex gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-insert-var="@{{ nama }}">
                                        + @{{ nama }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-insert-var="@{{ nomor }}">
                                        + @{{ nomor }}
                                    </button>
                                </div>
                            </div>
                            <textarea name="message_body" id="messageBody" rows="6" class="form-control"
                                      placeholder="Halo @{{ nama }}, kami punya penawaran menarik khusus hari ini...">{{ old('message_body') }}</textarea>
                        </div>

                        <div class="wb-preview-stage">
                            <div class="small fw-semibold text-primary mb-2 d-flex align-items-center gap-1">
                                <i class="bi bi-eye"></i> Pratinjau Tampilan Penerima (Contoh: Budi Santoso)
                            </div>
                            <div class="wb-bubble" id="liveBubblePreview">Ketik pesan untuk melihat pratinjau...</div>
                        </div>
                    </div>
                </div>

                <div class="card" data-gsap="card">
                    <div class="card-header d-flex align-items-center gap-2">
                        <i class="bi bi-people text-primary"></i>
                        <span>Target Penerima</span>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-3">
                            <div class="col-sm-4">
                                <label class="p-3 rounded-3 border w-100 d-flex align-items-start gap-2 h-100" style="cursor: pointer;" for="sourceContacts">
                                    <input class="form-check-input mt-1" type="radio" name="source" id="sourceContacts" value="contacts"
                                           @checked(old('source', 'contacts') === 'contacts')>
                                    <span>
                                        <span class="d-block fw-semibold">Semua Kontak Aktif</span>
                                        <span class="small text-muted">{{ number_format($activeContacts) }} nomor siap dikirimi</span>
                                    </span>
                                </label>
                            </div>
                            <div class="col-sm-4">
                                <label class="p-3 rounded-3 border w-100 d-flex align-items-start gap-2 h-100" style="cursor: pointer;" for="sourceGroups">
                                    <input class="form-check-input mt-1" type="radio" name="source" id="sourceGroups" value="groups"
                                           @checked(old('source') === 'groups')>
                                    <span>
                                        <span class="d-block fw-semibold">Grup WhatsApp</span>
                                        <span class="small text-muted">{{ number_format($groups->count()) }} grup tersedia</span>
                                    </span>
                                </label>
                            </div>
                            <div class="col-sm-4">
                                <label class="p-3 rounded-3 border w-100 d-flex align-items-start gap-2 h-100" style="cursor: pointer;" for="sourceManual">
                                    <input class="form-check-input mt-1" type="radio" name="source" id="sourceManual" value="manual"
                                           @checked(old('source') === 'manual')>
                                    <span>
                                        <span class="d-block fw-semibold">Daftar Nomor Manual</span>
                                        <span class="small text-muted">Tempel daftar nomor langsung</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div id="groupsWrapper" class="mb-3 {{ old('source') === 'groups' ? '' : 'd-none' }}">
                            @if ($groups->isEmpty())
                                <div class="alert alert-light border mb-0 small">
                                    Belum ada grup WhatsApp yang tersinkronisasi. Tautkan perangkat di menu
                                    <a href="{{ route('whatsapp.index') }}">Perangkat WA</a> lalu klik <strong>Sync Kontak &amp; Grup</strong>.
                                </div>
                            @else
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="small fw-semibold">Pilih Grup Penerima</span>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" id="selectAllGroups">Pilih Semua</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="clearAllGroups">Kosongkan</button>
                                    </div>
                                </div>
                                <div class="border rounded-3 p-2" style="max-height: 240px; overflow-y: auto;">
                                    @php($oldGroupIds = array_map('intval', (array) old('group_ids', [])))
                                    @foreach ($groups as $group)
                                        <label class="d-flex align-items-center justify-content-between gap-2 p-2 rounded-2 hover-bg-light mb-1" style="cursor: pointer;">
                                            <span class="d-flex align-items-center gap-2">
                                                <input class="form-check-input group-checkbox m-0" type="checkbox" name="group_ids[]"
                                                       value="{{ $group->id }}" @checked(in_array($group->id, $oldGroupIds, true))>
                                                <span class="fw-medium">{{ $group->name }}</span>
                                            </span>
                                            <span class="small text-muted">
                                                {{ $group->device?->name ?? 'Perangkat' }} · {{ number_format($group->participants_count) }} anggota
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div id="manualWrapper" class="{{ old('source') === 'manual' ? '' : 'd-none' }}">
                            <textarea name="manual_numbers" rows="5" class="form-control"
                                      placeholder="Satu penerima per baris: nama,nomor atau nomor saja">{{ old('manual_numbers') }}</textarea>
                            <div class="form-text">Contoh: <code>Budi,08123456789</code> atau <code>08123456789</code></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4 d-flex flex-column gap-3">
                <div class="card" data-gsap="card">
                    <div class="card-header d-flex align-items-center gap-2">
                        <i class="bi bi-phone-flip text-primary"></i>
                        <span>Perangkat Pengirim</span>
                    </div>
                    <div class="card-body">
                        <select name="whatsapp_device_id" class="form-select">
                            <option value="" @selected(old('whatsapp_device_id') === null || old('whatsapp_device_id') === '')>
                                Otomatis — Semua Perangkat Aktif ({{ $devices->where('is_active', true)->count() }})
                            </option>
                            @foreach ($devices as $device)
                                <option value="{{ $device->id }}" @selected((string) old('whatsapp_device_id') === (string) $device->id)>
                                    {{ $device->name }}{{ $device->formatted_phone ? ' ('.$device->formatted_phone.')' : '' }}{{ ! $device->is_active ? ' — nonaktif' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="card" data-gsap="card">
                    <div class="card-header d-flex align-items-center gap-2">
                        <i class="bi bi-calendar-check text-primary"></i>
                        <span>Penjadwalan (Opsional)</span>
                    </div>
                    <div class="card-body">
                        <input type="datetime-local" name="scheduled_at" class="form-control"
                               value="{{ old('scheduled_at') }}">
                        <div class="form-text mt-2">Kosongkan bila pesan ingin dimulai secara manual.</div>
                    </div>
                </div>

                <div class="card" data-gsap="card">
                    <div class="card-header d-flex align-items-center gap-2">
                        <i class="bi bi-hourglass-split text-primary"></i>
                        <span>Jeda Antar Pesan (Detik)</span>
                    </div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small">Minimal</label>
                                <input type="number" name="delay_min" class="form-control"
                                       value="{{ old('delay_min', config('wa.delay_min')) }}" min="1" max="600" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Maksimal</label>
                                <input type="number" name="delay_max" class="form-control"
                                       value="{{ old('delay_max', config('wa.delay_max')) }}" min="1" max="600" required>
                            </div>
                        </div>
                    </div>
                </div>

                <button class="btn btn-primary w-100 py-2" type="submit">
                    <i class="bi bi-check2-circle"></i> Simpan &amp; Buat Pesan
                </button>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        (function () {
            const radios = document.querySelectorAll('input[name="source"]');
            const wrapper = document.getElementById('manualWrapper');
            const groupsWrapper = document.getElementById('groupsWrapper');
            const select = document.getElementById('templateSelect');
            const textarea = document.getElementById('messageBody');
            const preview = document.getElementById('liveBubblePreview');

            function toggleSource() {
                const checked = document.querySelector('input[name="source"]:checked');
                const val = checked ? checked.value : '';
                wrapper?.classList.toggle('d-none', val !== 'manual');
                groupsWrapper?.classList.toggle('d-none', val !== 'groups');
            }

            document.getElementById('selectAllGroups')?.addEventListener('click', () => {
                document.querySelectorAll('.group-checkbox').forEach((cb) => {
                    cb.checked = true;
                });
            });

            document.getElementById('clearAllGroups')?.addEventListener('click', () => {
                document.querySelectorAll('.group-checkbox').forEach((cb) => {
                    cb.checked = false;
                });
            });

            function renderPreview() {
                let raw = textarea.value.trim();
                if (!raw && select && select.selectedOptions[0]) {
                    raw = select.selectedOptions[0].getAttribute('data-body') || '';
                }
                if (!raw) {
                    preview.textContent = 'Ketik pesan untuk melihat pratinjau...';
                    preview.classList.add('text-muted');
                    return;
                }
                preview.classList.remove('text-muted');
                preview.textContent = raw
                    .replace(/\{\{\s*(nama|name)\s*\}\}/gi, 'Budi Santoso')
                    .replace(/\{\{\s*(nomor|phone)\s*\}\}/gi, '+62 812 3456 7890');
            }

            select?.addEventListener('change', function () {
                const opt = select.selectedOptions[0];
                const body = opt ? opt.getAttribute('data-body') : '';
                if (body) {
                    textarea.value = body;
                }
                renderPreview();
            });

            document.querySelectorAll('[data-insert-var]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const token = btn.getAttribute('data-insert-var');
                    const start = textarea.selectionStart ?? textarea.value.length;
                    const end = textarea.selectionEnd ?? textarea.value.length;
                    textarea.value = textarea.value.slice(0, start) + token + textarea.value.slice(end);
                    textarea.focus();
                    renderPreview();
                });
            });

            textarea?.addEventListener('input', renderPreview);
            radios.forEach((radio) => radio.addEventListener('change', toggleSource));
            renderPreview();
        })();
    </script>
@endpush
