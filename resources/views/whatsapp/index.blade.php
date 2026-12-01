@extends('layouts.app')

@section('title', 'Koneksi WhatsApp')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Koneksi WhatsApp</h1>
            <p class="wb-page-subtitle">Hubungkan sesi perangkat WhatsApp melalui gateway WAHA.</p>
        </div>
        <a href="{{ route('whatsapp.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-clockwise"></i> Muat Ulang
        </a>
    </div>

    @if ($driver === 'log')
        <div class="alert alert-warning d-flex align-items-start gap-2">
            <i class="bi bi-exclamation-triangle-fill mt-1"></i>
            <div>
                <strong>Mode simulasi aktif (driver: <code>log</code>).</strong>
                Pesan <strong>tidak dikirim ke WhatsApp nyata</strong>, melainkan dicatat ke log aplikasi.
                Ubah <code>WA_DRIVER=waha</code> di berkas <code>.env</code> untuk mulai mengirim lewat WAHA.
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100" data-gsap="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="d-flex align-items-center gap-2">
                        <i class="bi bi-hdd-network text-primary"></i>
                        <span>Status Sesi Gateway</span>
                    </span>
                    <span class="badge text-bg-{{ $status['connected'] ? 'success' : 'danger' }}">
                        {{ $status['connected'] ? 'Terhubung' : 'Terputus' }}
                    </span>
                </div>
                <div class="card-body d-flex flex-column justify-content-between">
                    <dl class="row small mb-4 gy-2">
                        <dt class="col-4 text-muted fw-normal">Driver</dt>
                        <dd class="col-8 mb-0"><code>{{ $driver }}</code></dd>
                        <dt class="col-4 text-muted fw-normal">Status Sesi</dt>
                        <dd class="col-8 fw-semibold mb-0" id="waStatusText">{{ $status['status'] }}</dd>
                        @if ($driver === 'waha')
                            <dt class="col-4 text-muted fw-normal">Endpoint Server</dt>
                            <dd class="col-8 mb-0">{{ config('wa.waha.base_url') }}</dd>
                            <dt class="col-4 text-muted fw-normal">Nama Sesi</dt>
                            <dd class="col-8 mb-0"><code>{{ config('wa.waha.session') }}</code></dd>
                        @endif
                    </dl>

                    @if ($driver === 'waha')
                        <div class="d-flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('whatsapp.start') }}">
                                @csrf
                                <button class="btn btn-primary" type="submit">
                                    <i class="bi bi-power"></i> Mulai Sesi
                                </button>
                            </form>
                            <form method="POST" action="{{ route('whatsapp.logout') }}"
                                  onsubmit="return confirm('Logout dari WhatsApp? Sesi tertaut akan dihapus.')">
                                @csrf
                                <button class="btn btn-soft-danger" type="submit">
                                    <i class="bi bi-box-arrow-right"></i> Putuskan / Logout
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100" data-gsap="card">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="bi bi-qr-code-scan text-primary"></i>
                    <span>Tautkan Perangkat (QR Code)</span>
                </div>
                <div class="card-body text-center d-flex flex-column justify-content-center align-items-center py-4">
                    @if ($driver === 'log')
                        <div class="wb-empty-icon"><i class="bi bi-journal-code"></i></div>
                        <div class="fw-semibold mb-1">Mode Simulasi Log</div>
                        <p class="text-muted small mb-0">
                            Tidak memerlukan pemindaian QR. Semua pengiriman dianggap berhasil untuk pengujian.
                        </p>
                    @elseif ($status['connected'])
                        <div class="wb-empty-icon mb-2" style="background: #ecfdf3; border-color: #abefc6; color: #067647;">
                            <i class="bi bi-check2"></i>
                        </div>
                        <div class="fw-bold mb-1">Perangkat Tertaut Aktif</div>
                        <p class="text-muted small mb-0">Sesi WhatsApp siap dipakai untuk mengirim pesan.</p>
                    @else
                        <div class="p-3 rounded-4 border bg-white shadow-sm {{ $qr ? '' : 'd-none' }}" id="qrFrame">
                            <img id="qrImage" src="{{ $qr }}" alt="QR WhatsApp"
                                 class="img-fluid rounded-2 {{ $qr ? '' : 'd-none' }}" style="max-width: 240px;">
                        </div>
                        <p id="qrHelp" class="text-muted small mt-3 mb-0 {{ $qr ? '' : 'd-none' }}" style="max-width: 360px;">
                            Buka WhatsApp di HP → <strong>Perangkat Tertaut</strong> → <strong>Tautkan Perangkat</strong>, lalu arahkan kamera ke kode QR di atas. Kode diperbarui otomatis.
                        </p>
                        <div id="qrEmpty" class="text-muted {{ $qr ? 'd-none' : '' }}">
                            <div class="wb-empty-icon mx-auto"><i class="bi bi-qr-code"></i></div>
                            <div class="fw-semibold text-dark mb-1">Menunggu Kode QR</div>
                            <p class="small mb-0" style="max-width: 340px;">
                                Pastikan container WAHA berjalan, lalu klik <strong>Mulai Sesi</strong>. Halaman ini memeriksa status otomatis setiap 5 detik.
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3" data-gsap="card">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-terminal text-primary"></i>
            <span>Langkah Menjalankan Gateway WhatsApp</span>
        </div>
        <div class="card-body">
            <ol class="small text-muted mb-0 ps-3">
                <li class="mb-1"><strong>Tanpa Docker (Node.js ringan):</strong> jalankan <code>npm run gateway</code> di terminal folder proyek (tetap biarkan menyala), atau pakai Docker: <code>docker compose up -d</code>.</li>
                <li class="mb-1">Pastikan pengaturan di <code>.env</code> sesuai: <code>WA_DRIVER=waha</code>, <code>WAHA_BASE_URL=http://localhost:3000</code>, <code>WAHA_API_KEY</code>, dan <code>WAHA_SESSION=default</code>.</li>
                <li>Klik tombol <strong>Mulai Sesi</strong> di atas, lalu scan QR yang muncul menggunakan aplikasi WhatsApp di ponsel Anda.</li>
            </ol>
        </div>
    </div>
@endsection

@push('scripts')
    @if ($driver === 'waha' && ! $status['connected'])
        <script>
            (function () {
                const statusUrl = @json(route('whatsapp.status'));
                const statusText = document.getElementById('waStatusText');
                const qrFrame = document.getElementById('qrFrame');
                const qrImage = document.getElementById('qrImage');
                const qrHelp = document.getElementById('qrHelp');
                const qrEmpty = document.getElementById('qrEmpty');

                async function poll() {
                    try {
                        const response = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });

                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }

                        const data = await response.json();

                        if (data.connected) {
                            window.location.reload();
                            return;
                        }

                        if (statusText) statusText.textContent = data.status;

                        const hasQr = Boolean(data.qr);
                        if (hasQr && qrImage) qrImage.src = data.qr;
                        qrFrame?.classList.toggle('d-none', !hasQr);
                        qrImage?.classList.toggle('d-none', !hasQr);
                        qrHelp?.classList.toggle('d-none', !hasQr);
                        qrEmpty?.classList.toggle('d-none', hasQr);
                    } catch (error) {
                        // Abaikan; coba lagi pada putaran berikutnya.
                    }

                    setTimeout(poll, 5000);
                }

                setTimeout(poll, 5000);
            })();
        </script>
    @endif
@endpush
