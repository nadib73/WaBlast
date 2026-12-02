@extends('layouts.app')

@section('title', 'Perangkat WhatsApp')

@section('content')
    @php
        $totalDevices = count($deviceCards);
        $humanStatus = static fn (string $raw, bool $connected): string => match (true) {
            $connected || $raw === 'WORKING' => 'Aktif & Siap Mengirim',
            $raw === 'SCAN_QR_CODE' => 'Menunggu Scan QR',
            $raw === 'STARTING' => 'Menyiapkan Sesi...',
            $raw === 'STOPPED', $raw === 'Belum ada sesi' => 'Belum Ditautkan',
            default => $raw,
        };
    @endphp

    <div class="wb-page-header" data-gsap="header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h1 class="wb-page-title mb-0">Perangkat WhatsApp</h1>
                <span id="summaryConnectedBadge" class="badge text-bg-{{ $connectedCount > 0 ? 'success' : 'secondary' }}">
                    {{ $connectedCount }}/{{ $totalDevices }} Terhubung
                </span>
            </div>
            <p class="wb-page-subtitle">Kelola nomor WhatsApp yang digunakan untuk mengirim pesan.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('whatsapp.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-clockwise"></i> Muat Ulang
            </a>
            <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#addDeviceCollapse"
                    aria-expanded="{{ $errors->has('name') ? 'true' : 'false' }}">
                <i class="bi bi-plus-lg"></i> Tambah Perangkat
            </button>
        </div>
    </div>

    <div class="collapse mb-3 {{ $errors->has('name') ? 'show' : '' }}" id="addDeviceCollapse">
        <div class="card border-primary border-opacity-25">
            <div class="card-header d-flex align-items-center gap-2">
                <i class="bi bi-phone-flip text-primary"></i>
                <span>Tambah Perangkat Baru</span>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('whatsapp.devices.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-8 col-lg-9">
                        <label class="form-label">Nama Perangkat <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" value="{{ old('name') }}"
                               placeholder="Contoh: Admin CS 2, Marketing, Cabang Utama" required maxlength="80">
                    </div>
                    <div class="col-md-4 col-lg-3">
                        <button class="btn btn-primary w-100" type="submit">
                            <i class="bi bi-plus-circle"></i> Simpan Perangkat
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="row g-3">
        @foreach ($deviceCards as $item)
            @php($device = $item['device'])
            @php($status = $item['status'])
            @php($qr = $item['qr'])
            <div class="col-xl-6" data-device-card="{{ $device->id }}">
                <div class="card h-100" data-gsap="card">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <span class="wb-dot {{ $status['connected'] ? 'online' : 'offline' }}" data-role="dot"></span>
                            <span class="fw-bold">{{ $device->name }}</span>
                            @if (! $device->is_active)
                                <span class="badge text-bg-secondary">Dijeda</span>
                            @endif
                        </div>
                        <span class="badge text-bg-{{ $status['connected'] ? 'success' : ($status['status'] === 'SCAN_QR_CODE' ? 'warning' : 'secondary') }}"
                              data-role="badge">
                            {{ $status['connected'] ? 'Terhubung' : ($status['status'] === 'SCAN_QR_CODE' ? 'Siap Scan QR' : 'Terputus') }}
                        </span>
                    </div>

                    <div class="card-body d-flex flex-column justify-content-between gap-3">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-6">
                                <dl class="row small mb-0 gy-2">
                                    <dt class="col-5 text-muted fw-normal">Nomor WA</dt>
                                    <dd class="col-7 mb-0 fw-semibold" data-role="phone">
                                        @if ($device->formatted_phone)
                                            <code>{{ $device->formatted_phone }}</code>
                                        @else
                                            <span class="text-muted fw-normal">Belum tertaut</span>
                                        @endif
                                    </dd>

                                    <dt class="col-5 text-muted fw-normal">Status</dt>
                                    <dd class="col-7 fw-medium mb-0" data-role="status-text">
                                        {{ $humanStatus($status['status'], $status['connected']) }}
                                    </dd>

                                    <dt class="col-5 text-muted fw-normal">Pengiriman</dt>
                                    <dd class="col-7 mb-0">
                                        @if ($device->is_active)
                                            <span class="text-success fw-semibold">Aktif</span>
                                        @else
                                            <span class="text-muted">Dinonaktifkan</span>
                                        @endif
                                    </dd>

                                    <dt class="col-5 text-muted fw-normal">Grup WA</dt>
                                    <dd class="col-7 mb-0">
                                        <a href="{{ route('groups.index', ['device_id' => $device->id]) }}" class="text-decoration-none fw-semibold">
                                            {{ number_format($device->groups_count ?? 0) }} grup
                                        </a>
                                    </dd>
                                </dl>
                            </div>

                            <div class="col-md-6 text-center">
                                @if ($status['connected'])
                                    <div class="p-3 rounded-3 border" style="background: #ecfdf3; border-color: #abefc6 !important;">
                                        <div class="wb-empty-icon mx-auto mb-2" style="background: #ffffff; border-color: #abefc6; color: #067647;">
                                            <i class="bi bi-check2-all"></i>
                                        </div>
                                        <div class="fw-bold small text-success">Perangkat Aktif</div>
                                        <div class="text-muted" style="font-size: 0.76rem;">
                                            {{ $device->formatted_phone ?: 'Siap mengirim pesan' }}
                                        </div>
                                    </div>
                                @else
                                    <div class="p-2 rounded-3 border bg-white shadow-sm d-inline-block {{ $qr ? '' : 'd-none' }}" data-role="qr-frame">
                                        <img src="{{ $qr }}" alt="QR {{ $device->name }}" data-role="qr-img"
                                             class="img-fluid rounded-2 {{ $qr ? '' : 'd-none' }}" style="max-width: 175px;">
                                    </div>
                                    <div class="text-muted mt-2 {{ $qr ? '' : 'd-none' }}" style="font-size: 0.74rem;" data-role="qr-help">
                                        Scan melalui menu <strong>Perangkat Tertaut</strong> di WhatsApp
                                    </div>
                                    <div class="p-3 rounded-3 border bg-light text-muted {{ $qr ? 'd-none' : '' }}" data-role="qr-empty">
                                        <div class="wb-empty-icon mx-auto mb-1"><i class="bi bi-qr-code"></i></div>
                                        <div class="fw-semibold text-dark small">Menyiapkan Kode QR</div>
                                        <div style="font-size: 0.75rem;">Klik <strong>Hubungkan</strong> bila kode belum tampil.</div>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                            <div class="d-flex flex-wrap gap-2">
                                @if ($driver === 'waha')
                                    @if (! $status['connected'])
                                        <form method="POST" action="{{ route('whatsapp.devices.start', $device) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-primary" type="submit">
                                                <i class="bi bi-qr-code-scan"></i> Hubungkan
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('whatsapp.devices.sync', $device) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-primary" type="submit">
                                                <i class="bi bi-arrow-repeat"></i> Sync Kontak &amp; Grup
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('whatsapp.devices.logout', $device) }}"
                                              onsubmit="return confirm('Putuskan tautan WhatsApp untuk {{ $device->name }}?')">
                                            @csrf
                                            <button class="btn btn-sm btn-soft-danger" type="submit">
                                                <i class="bi bi-box-arrow-right"></i> Putuskan
                                            </button>
                                        </form>
                                    @endif
                                @endif

                                <form method="POST" action="{{ route('whatsapp.devices.toggle', $device) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-sm btn-outline-secondary" type="submit">
                                        <i class="bi {{ $device->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                        {{ $device->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </div>

                            @if ($totalDevices > 1)
                                <form method="POST" action="{{ route('whatsapp.devices.destroy', $device) }}"
                                      onsubmit="return confirm('Hapus perangkat {{ $device->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-soft-danger" type="submit" title="Hapus Perangkat">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection

@push('scripts')
    @if ($driver === 'waha')
        <script>
            (function () {
                const statusUrl = @json(route('whatsapp.status', ['all' => 1]));
                const initialMap = new Map(
                    @json(collect($deviceCards)->map(fn ($c) => [$c['device']->id, (bool) $c['status']['connected']])->values())
                );
                const summaryBadge = document.getElementById('summaryConnectedBadge');

                function formatStatus(raw, connected) {
                    if (connected || raw === 'WORKING') return 'Aktif & Siap Mengirim';
                    if (raw === 'SCAN_QR_CODE') return 'Menunggu Scan QR';
                    if (raw === 'STARTING') return 'Menyiapkan Sesi...';
                    if (raw === 'STOPPED' || raw === 'Belum ada sesi') return 'Belum Ditautkan';
                    return raw;
                }

                async function poll() {
                    let hasStarting = false;

                    try {
                        const response = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });

                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }

                        const payload = await response.json();
                        const devices = Array.isArray(payload.devices) ? payload.devices : [];

                        for (const item of devices) {
                            if (initialMap.has(item.id) && Boolean(item.connected) !== initialMap.get(item.id)) {
                                window.location.reload();
                                return;
                            }
                        }

                        if (summaryBadge && typeof payload.connected_count === 'number') {
                            summaryBadge.textContent = payload.connected_count + '/' + payload.total_count + ' Terhubung';
                            summaryBadge.className = 'badge text-bg-' + (payload.connected_count > 0 ? 'success' : 'secondary');
                        }

                        for (const item of devices) {
                            const card = document.querySelector('[data-device-card="' + item.id + '"]');
                            if (!card || item.connected) {
                                continue;
                            }

                            const statusText = card.querySelector('[data-role="status-text"]');
                            const badge = card.querySelector('[data-role="badge"]');
                            const qrFrame = card.querySelector('[data-role="qr-frame"]');
                            const qrImg = card.querySelector('[data-role="qr-img"]');
                            const qrHelp = card.querySelector('[data-role="qr-help"]');
                            const qrEmpty = card.querySelector('[data-role="qr-empty"]');

                            if (statusText) {
                                statusText.textContent = formatStatus(item.status, item.connected);
                            }

                            if (badge) {
                                const isScan = item.status === 'SCAN_QR_CODE';
                                badge.textContent = isScan ? 'Siap Scan QR' : 'Terputus';
                                badge.className = 'badge text-bg-' + (isScan ? 'warning' : 'secondary');
                            }

                            const hasQr = Boolean(item.qr);
                            if (hasQr && qrImg) {
                                qrImg.src = item.qr;
                            }
                            qrFrame?.classList.toggle('d-none', !hasQr);
                            qrImg?.classList.toggle('d-none', !hasQr);
                            qrHelp?.classList.toggle('d-none', !hasQr);
                            qrEmpty?.classList.toggle('d-none', hasQr);

                            if (item.status === 'STARTING' && !hasQr) {
                                hasStarting = true;
                            }
                        }
                    } catch (error) {
                        // Abaikan gangguan sementara; coba kembali pada putaran berikutnya.
                    }

                    const allConnected = Array.from(initialMap.values()).every(Boolean);
                    const delay = hasStarting ? 1500 : (allConnected ? 8000 : 3500);
                    setTimeout(poll, delay);
                }

                const allInitiallyConnected = Array.from(initialMap.values()).every(Boolean);
                setTimeout(poll, allInitiallyConnected ? 8000 : 1500);
            })();
        </script>
    @endif
@endpush
