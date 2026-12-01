@extends('layouts.app')

@section('title', 'Detail Pesan')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h1 class="wb-page-title mb-0">{{ $campaign->name }}</h1>
                <span id="statusBadge" class="badge text-bg-{{ $campaign->status->badge() }}">
                    {{ $campaign->status->label() }}
                </span>
            </div>
            <div class="wb-page-subtitle">
                Dibuat {{ $campaign->created_at->format('d M Y H:i') }}
                @if ($campaign->scheduled_at && $campaign->status->value === 'draft')
                    · Dijadwalkan {{ $campaign->scheduled_at->format('d M Y H:i') }}
                @endif
                @if ($campaign->started_at) · Mulai {{ $campaign->started_at->format('d M Y H:i') }} @endif
                @if ($campaign->finished_at) · Selesai {{ $campaign->finished_at->format('d M Y H:i') }} @endif
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 align-items-center">
            @if (in_array($campaign->status->value, ['draft', 'paused'], true))
                <form method="POST" action="{{ route('campaigns.start', $campaign) }}">
                    @csrf
                    <button class="btn btn-primary" type="submit">
                        <i class="bi bi-play-fill"></i>
                        {{ $campaign->status->value === 'paused' ? 'Lanjutkan' : 'Mulai Kirim' }}
                    </button>
                </form>
            @endif

            @if ($campaign->status->value === 'draft' && $campaign->scheduled_at)
                <form method="POST" action="{{ route('campaigns.unschedule', $campaign) }}">
                    @csrf
                    <button class="btn btn-outline-secondary" type="submit">
                        <i class="bi bi-calendar-x"></i> Batalkan Jadwal
                    </button>
                </form>
            @endif

            @if ($campaign->status->value === 'running')
                <form method="POST" action="{{ route('campaigns.pause', $campaign) }}">
                    @csrf
                    <button class="btn btn-warning text-dark" type="submit">
                        <i class="bi bi-pause-fill"></i> Jeda
                    </button>
                </form>
            @endif

            @if (in_array($campaign->status->value, ['running', 'paused'], true))
                <form method="POST" action="{{ route('campaigns.stop', $campaign) }}"
                      onsubmit="return confirm('Hentikan pengiriman? Sisa penerima akan dilewati.')">
                    @csrf
                    <button class="btn btn-soft-danger" type="submit">
                        <i class="bi bi-stop-fill"></i> Hentikan
                    </button>
                </form>
            @endif

            @if (in_array($campaign->status->value, ['paused', 'completed', 'failed'], true) && $campaign->failed_count > 0)
                <form method="POST" action="{{ route('campaigns.retry-failed', $campaign) }}"
                      onsubmit="return confirm('Kirim ulang semua penerima yang gagal?')">
                    @csrf
                    <button class="btn btn-outline-primary" type="submit">
                        <i class="bi bi-arrow-repeat"></i> Kirim Ulang yang Gagal
                    </button>
                </form>
            @endif

            <a href="{{ route('campaigns.export', $campaign) }}" class="btn btn-outline-secondary">
                <i class="bi bi-download"></i> Export CSV
            </a>

            <a href="{{ route('campaigns.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    @if ($campaign->status->value === 'paused' && $campaign->paused_reason)
        <div class="alert alert-warning d-flex align-items-center gap-2">
            <i class="bi bi-pause-circle-fill"></i>
            <div>{{ $campaign->paused_reason }}</div>
        </div>
    @endif

    @if ($campaign->status->value === 'running')
        <div class="alert alert-info d-flex align-items-center gap-2">
            <span class="wb-dot running"></span>
            <div>Pengiriman sedang berjalan. <strong>Biarkan tab browser ini tetap terbuka</strong> hingga seluruh antrean selesai.</div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="card h-100" data-gsap="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-semibold d-flex align-items-center gap-2">
                            <i class="bi bi-bar-chart-steps text-primary"></i>
                            <span>Progress Pengiriman</span>
                        </span>
                        <span id="progressText" class="badge text-bg-primary">
                            {{ $campaign->processedCount() }}/{{ $campaign->total_recipients }} ({{ $campaign->progressPercent() }}%)
                        </span>
                    </div>
                    <div class="progress mb-3" style="height: 8px;">
                        <div id="progressBar" class="progress-bar"
                             style="width: {{ $campaign->progressPercent() }}%"></div>
                    </div>
                    <div class="wb-kpi-strip" style="grid-template-columns: repeat(3, minmax(0, 1fr)); box-shadow: none;">
                        <div class="wb-kpi-cell py-2 px-3">
                            <div class="text-muted small">Total Penerima</div>
                            <div class="fs-4 fw-bold text-dark tabular">{{ number_format($campaign->total_recipients) }}</div>
                        </div>
                        <div class="wb-kpi-cell py-2 px-3">
                            <div class="text-muted small">Terkirim</div>
                            <div class="fs-4 fw-bold text-success tabular" id="sentCount">{{ $campaign->sent_count }}</div>
                        </div>
                        <div class="wb-kpi-cell py-2 px-3">
                            <div class="text-muted small">Gagal / Dilewati</div>
                            <div class="fs-4 fw-bold {{ $campaign->failed_count > 0 ? 'text-danger' : 'text-dark' }} tabular" id="failedCount">{{ $campaign->failed_count }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card h-100" data-gsap="card">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="bi bi-sliders text-primary"></i>
                    <span>Konfigurasi Pesan</span>
                </div>
                <div class="card-body">
                    <dl class="row small mb-0 gy-2">
                        <dt class="col-6 text-muted fw-normal">Jeda Pengiriman</dt>
                        <dd class="col-6 text-end fw-semibold mb-0">{{ $campaign->delay_min }}–{{ $campaign->delay_max }} detik</dd>
                        <dt class="col-6 text-muted fw-normal">Kuota Harian</dt>
                        <dd class="col-6 text-end fw-semibold mb-0">{{ config('wa.daily_limit') }} pesan</dd>
                        <dt class="col-6 text-muted fw-normal">Perangkat Pengirim</dt>
                        <dd class="col-6 text-end fw-medium mb-0">
                            {{ $campaign->device?->name ?? 'Semua Perangkat Aktif' }}
                        </dd>
                        @if ($campaign->template)
                            <dt class="col-6 text-muted fw-normal">Template</dt>
                            <dd class="col-6 text-end fw-medium mb-0">{{ $campaign->template->name }}</dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3" data-gsap="card">
        <div class="card-header d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#messagePreview" role="button">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-chat-left-quote text-primary"></i>
                <span>Isi Pesan Broadcast</span>
            </span>
            <span class="small text-primary">Tampilkan / Sembunyikan <i class="bi bi-chevron-down"></i></span>
        </div>
        <div class="collapse" id="messagePreview">
            <div class="card-body">
                <div class="wb-preview-stage">
                    <div class="wb-bubble">{{ $campaign->message_body }}</div>
                </div>
            </div>
        </div>
    </div>

    @if ($campaign->status->value === 'running')
        <div class="card mb-3" data-gsap="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="d-flex align-items-center gap-2">
                    <span class="wb-dot running"></span>
                    <span>Log Pengiriman Langsung</span>
                </span>
                <span id="countdownHint" class="small text-muted">Menyiapkan antrean...</span>
            </div>
            <div class="card-body">
                <div id="liveLog" class="wb-terminal font-monospace" data-lenis-prevent style="max-height: 200px; overflow-y: auto;">
                    <div class="small text-muted">Menunggu aktivitas pengiriman...</div>
                </div>
            </div>
        </div>
    @endif

    <div class="card" data-gsap="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="d-flex align-items-center gap-2">
                <i class="bi bi-list-check text-primary"></i>
                <span>Daftar Penerima</span>
            </span>
            <span class="small text-muted tabular">{{ number_format($recipients->total()) }} nomor</span>
        </div>
        <div class="table-responsive" data-gsap="rows">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th style="width: 64px;">No</th>
                        <th>Nama</th>
                        <th>Nomor WhatsApp</th>
                        <th>Perangkat</th>
                        <th>Status</th>
                        <th>Keterangan</th>
                        <th>Waktu</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recipients as $recipient)
                        <tr>
                            <td class="text-muted small tabular">{{ ($recipients->firstItem() ?? 1) + $loop->index }}</td>
                            <td class="fw-medium">{{ $recipient->name ?: '—' }}</td>
                            <td><code>{{ $recipient->formatted_phone }}</code></td>
                            <td class="small text-muted">{{ $recipient->device?->name ?: '—' }}</td>
                            <td>
                                <span class="badge text-bg-{{ $recipient->status->badge() }}">
                                    {{ $recipient->status->label() }}
                                </span>
                            </td>
                            <td class="small text-muted">{{ $recipient->error ?: '—' }}</td>
                            <td class="small text-muted">
                                {{ $recipient->sent_at?->format('d M H:i') ?? ($recipient->updated_at?->format('d M H:i')) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Tidak ada penerima.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($recipients->hasPages())
            <div class="card-body border-top">
                {{ $recipients->links() }}
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    @if ($campaign->status->value === 'running')
        <script>
            (function () {
                const tickUrl = @json(route('campaigns.tick', $campaign));
                const csrf = document.querySelector('meta[name="csrf-token"]').content;
                const progressBar = document.getElementById('progressBar');
                const progressText = document.getElementById('progressText');
                const sentCount = document.getElementById('sentCount');
                const failedCount = document.getElementById('failedCount');
                const statusBadge = document.getElementById('statusBadge');
                const liveLog = document.getElementById('liveLog');
                const countdownHint = document.getElementById('countdownHint');
                let stopped = false;

                function setStatus(label, badge) {
                    if (!statusBadge) return;
                    statusBadge.textContent = label;
                    statusBadge.className = 'badge text-bg-' + badge;
                }

                function update(data) {
                    const pct = data.progress || 0;
                    if (progressBar) progressBar.style.width = pct + '%';
                    if (progressText) progressText.textContent = (data.processed || 0) + '/' + (data.total || 0) + ' (' + pct + '%)';
                    if (sentCount) {
                        sentCount.textContent = data.sent || 0;
                        window.waBlastUI?.pulseElement(sentCount);
                    }
                    if (failedCount) failedCount.textContent = data.failed || 0;
                }

                function log(message, cls) {
                    if (!liveLog) return;
                    const line = document.createElement('div');
                    line.className = 'small py-1 ' + (cls || 'text-muted');
                    line.textContent = '[' + new Date().toLocaleTimeString() + '] ' + message;
                    liveLog.prepend(line);
                    window.waBlastUI?.animateLogLine(line);
                    while (liveLog.children.length > 40) {
                        liveLog.removeChild(liveLog.lastChild);
                    }
                }

                async function run() {
                    if (stopped) return;
                    if (countdownHint) countdownHint.textContent = 'Mengirim...';

                    let data;
                    try {
                        const response = await fetch(tickUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrf,
                                'Accept': 'application/json',
                            },
                        });

                        if (response.status === 429) {
                            setTimeout(run, 3000);
                            return;
                        }

                        if (!response.ok) {
                            throw new Error('HTTP ' + response.status);
                        }

                        data = await response.json();
                    } catch (error) {
                        log('Koneksi bermasalah, mencoba lagi dalam 5 detik...', 'text-warning');
                        setTimeout(run, 5000);
                        return;
                    }

                    update(data);

                    const viaLabel = data.device_name ? ' via ' + data.device_name : '';

                    if (data.state === 'sent') {
                        log('Pesan ke-' + (data.processed || 1) + ' berhasil terkirim' + viaLabel + '.', 'text-success');
                    } else if (data.state === 'failed') {
                        log('Pesan ke-' + (data.processed || 1) + ' gagal dikirim' + viaLabel + '.', 'text-danger');
                    } else if (data.state === 'done') {
                        log('Seluruh antrean pesan selesai diproses.', 'text-success');
                        setStatus(data.status_label || 'Selesai', 'success');
                        if (countdownHint) countdownHint.textContent = 'Selesai';
                        stopped = true;
                        setTimeout(() => window.location.reload(), 1500);
                        return;
                    } else if (data.state === 'limit_reached') {
                        log('Batas harian tercapai (' + data.sent_today + '/' + data.daily_limit + '). Pengiriman dijeda.', 'text-warning');
                        setStatus('Dijeda (batas harian)', 'warning');
                        stopped = true;
                        return;
                    } else if (data.state === 'disconnected') {
                        log('WhatsApp terputus. Pengiriman dijeda otomatis.', 'text-danger');
                        setStatus('Dijeda (WA terputus)', 'warning');
                        stopped = true;
                        setTimeout(() => window.location.reload(), 2000);
                        return;
                    } else if (data.state === 'cooldown') {
                        const waitSec = Math.ceil((data.next_delay_ms || 5000) / 1000);
                        if (countdownHint) countdownHint.textContent = 'Jeda server ' + waitSec + ' detik...';
                        setTimeout(run, Math.max(1000, data.next_delay_ms || 5000));
                        return;
                    } else if (data.state === 'waiting') {
                        log('Menunggu proses sebelumnya selesai...', 'text-muted');
                        setTimeout(run, 4000);
                        return;
                    } else if (data.state === 'not_running') {
                        setStatus(data.status_label || 'Berhenti', 'secondary');
                        stopped = true;
                        return;
                    }

                    if (data.finished) {
                        stopped = true;
                        setTimeout(() => window.location.reload(), 1500);
                        return;
                    }

                    const delay = Math.max(1000, data.next_delay_ms || 10000);
                    if (countdownHint) countdownHint.textContent = 'Pesan berikutnya dalam ' + Math.round(delay / 1000) + ' detik';
                    setTimeout(run, delay);
                }

                run();
            })();
        </script>
    @endif
@endpush
