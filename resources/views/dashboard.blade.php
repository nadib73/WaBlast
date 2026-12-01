@extends('layouts.app')

@section('title', 'Ringkasan')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Ringkasan Operasional</h1>
            <p class="wb-page-subtitle">Ikhtisar kuota pengiriman hari ini, daftar kontak aktif, dan aktivitas pesan terakhir.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('contacts.import') }}" class="btn btn-outline-secondary">
                <i class="bi bi-upload"></i> Import CSV
            </a>
            <a href="{{ route('campaigns.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg"></i> Buat Pesan
            </a>
        </div>
    </div>

    <div class="wb-kpi-strip mb-4" data-gsap="card">
        <div class="wb-kpi-cell">
            <div class="wb-kpi-label">
                <span>Kontak Aktif</span>
                <i class="bi bi-people text-muted"></i>
            </div>
            <div class="wb-kpi-num" data-count="{{ $stats['active_contacts'] }}">{{ number_format($stats['active_contacts']) }}</div>
            <div class="wb-kpi-sub">dari {{ number_format($stats['contacts']) }} kontak tersimpan</div>
        </div>
        <div class="wb-kpi-cell">
            <div class="wb-kpi-label">
                <span>Terkirim Hari Ini</span>
                <span class="text-primary fw-semibold tabular">
                    {{ config('wa.daily_limit') > 0 ? min(100, (int) round($stats['sent_today'] / config('wa.daily_limit') * 100)) : 0 }}%
                </span>
            </div>
            <div class="wb-kpi-num" data-count="{{ $stats['sent_today'] }}">{{ number_format($stats['sent_today']) }}</div>
            <div class="wb-kpi-sub">batas aman {{ number_format((int) config('wa.daily_limit')) }} pesan / hari</div>
        </div>
        <div class="wb-kpi-cell">
            <div class="wb-kpi-label">
                <span>Gagal Hari Ini</span>
                <i class="bi bi-exclamation-circle {{ $stats['failed_today'] > 0 ? 'text-danger' : 'text-muted' }}"></i>
            </div>
            <div class="wb-kpi-num {{ $stats['failed_today'] > 0 ? 'text-danger' : '' }}" data-count="{{ $stats['failed_today'] }}">
                {{ number_format($stats['failed_today']) }}
            </div>
            <div class="wb-kpi-sub">{{ $stats['failed_today'] > 0 ? 'cek log pesan terkait' : 'tidak ada kegagalan hari ini' }}</div>
        </div>
        <div class="wb-kpi-cell">
            <div class="wb-kpi-label">
                <span>Total Pesan</span>
                <i class="bi bi-archive text-muted"></i>
            </div>
            <div class="wb-kpi-num" data-count="{{ $stats['campaigns'] }}">{{ number_format($stats['campaigns']) }}</div>
            <div class="wb-kpi-sub">seluruh riwayat pengiriman</div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card h-100" data-gsap="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Pesan Terakhir</span>
                    <a href="{{ route('campaigns.index') }}" class="small text-decoration-none fw-semibold">
                        Semua pesan <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Pesan</th>
                                <th>Status</th>
                                <th>Progres</th>
                                <th class="text-end"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($campaigns as $campaign)
                                <tr>
                                    <td>
                                        <a href="{{ route('campaigns.show', $campaign) }}" class="fw-semibold text-dark text-decoration-none">
                                            {{ $campaign->name }}
                                        </a>
                                        <div class="text-muted small">{{ $campaign->created_at->format('d M Y · H:i') }}</div>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-{{ $campaign->status->badge() }}">
                                            {{ $campaign->status->label() }}
                                        </span>
                                    </td>
                                    <td style="min-width: 155px;">
                                        <div class="d-flex justify-content-between small mb-1 tabular">
                                            <span class="text-muted">{{ $campaign->processedCount() }}/{{ $campaign->total_recipients }}</span>
                                            <span class="fw-semibold">{{ $campaign->progressPercent() }}%</span>
                                        </div>
                                        <div class="progress" style="height: 5px;">
                                            <div class="progress-bar" style="width: {{ $campaign->progressPercent() }}%"></div>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('campaigns.show', $campaign) }}" class="btn btn-sm btn-outline-secondary">
                                            Buka
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4">
                                        <div class="wb-empty">
                                            <div class="wb-empty-icon"><i class="bi bi-send"></i></div>
                                            <div class="fw-semibold text-dark mb-1">Belum ada riwayat pesan</div>
                                            <div class="small mb-3">Siapkan pesan pertama Anda dari template atau tulis langsung.</div>
                                            <a href="{{ route('campaigns.create') }}" class="btn btn-sm btn-primary">
                                                Buat Pesan
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4 d-flex flex-column gap-3">
            <div class="card" data-gsap="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Perangkat WhatsApp</span>
                    <span class="d-inline-flex align-items-center gap-1 small fw-semibold {{ $wa['connected'] ? 'text-success' : 'text-danger' }}">
                        <span class="wb-dot {{ $wa['connected'] ? 'online' : 'offline' }}"></span>
                        {{ $wa['connected_count'] ?? ($wa['connected'] ? 1 : 0) }}/{{ $wa['total_count'] ?? 1 }} Aktif
                    </span>
                </div>
                <div class="card-body">
                    @if (! empty($deviceSummaries))
                        <div class="border rounded-3 px-2 py-1 mb-3 bg-light">
                            @foreach ($deviceSummaries as $summary)
                                <div class="d-flex justify-content-between align-items-center py-1 small {{ ! $loop->last ? 'border-bottom' : '' }}">
                                    <span class="d-flex align-items-center gap-2 text-truncate pe-2">
                                        <span class="wb-dot {{ $summary['connected'] ? 'online' : 'offline' }}"></span>
                                        <span class="fw-medium text-truncate">{{ $summary['device']->name }}</span>
                                    </span>
                                    <span class="text-muted" style="font-size: 0.75rem;">
                                        {{ $summary['device']->formatted_phone ?: ($summary['connected'] ? 'Terhubung' : 'Terputus') }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <a href="{{ route('whatsapp.index') }}" class="btn btn-outline-primary w-100">
                        Kelola Perangkat
                    </a>
                </div>
            </div>

            <div class="card" data-gsap="card">
                <div class="card-header">Pintasan Kerja</div>
                <div class="list-group list-group-flush">
                    <a href="{{ route('templates.create') }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-3 small">
                        <span><i class="bi bi-card-text text-primary me-2"></i>Tambah template pesan</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="{{ route('contacts.index') }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-3 small">
                        <span><i class="bi bi-person-plus text-primary me-2"></i>Kelola buku kontak</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="{{ route('contacts.import') }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-3 small">
                        <span><i class="bi bi-file-earmark-spreadsheet text-primary me-2"></i>Import kontak via CSV</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection
