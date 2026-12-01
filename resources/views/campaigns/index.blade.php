@extends('layouts.app')

@section('title', 'Pesan')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Daftar Pesan</h1>
            <p class="wb-page-subtitle">Kelola seluruh pengiriman pesan terjadwal maupun yang sedang berjalan.</p>
        </div>
        <a href="{{ route('campaigns.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg"></i> Pesan Baru
        </a>
    </div>

    <div class="card" data-gsap="card">
        <div class="table-responsive" data-gsap="rows">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Judul Pesan</th>
                        <th>Status</th>
                        <th>Progress</th>
                        <th>Terkirim</th>
                        <th>Gagal</th>
                        <th>Waktu Dibuat</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($campaigns as $campaign)
                        <tr>
                            <td>
                                <a href="{{ route('campaigns.show', $campaign) }}" class="fw-semibold text-decoration-none text-dark">
                                    {{ $campaign->name }}
                                </a>
                                @if ($campaign->scheduled_at && $campaign->status->value === 'draft')
                                    <div class="small text-primary">
                                        <i class="bi bi-calendar-event"></i> Jadwal: {{ $campaign->scheduled_at->format('d M Y H:i') }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="badge text-bg-{{ $campaign->status->badge() }}">
                                    {{ $campaign->status->label() }}
                                </span>
                            </td>
                            <td style="min-width: 175px;">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="text-muted">{{ $campaign->processedCount() }}/{{ $campaign->total_recipients }}</span>
                                    <span class="fw-semibold text-primary">{{ $campaign->progressPercent() }}%</span>
                                </div>
                                <div class="progress" style="height: 7px;">
                                    <div class="progress-bar" style="width: {{ $campaign->progressPercent() }}%"></div>
                                </div>
                            </td>
                            <td class="fw-semibold text-success">{{ number_format($campaign->sent_count) }}</td>
                            <td class="fw-semibold {{ $campaign->failed_count > 0 ? 'text-danger' : 'text-muted' }}">
                                {{ number_format($campaign->failed_count) }}
                            </td>
                            <td class="small text-muted">{{ $campaign->created_at->format('d M Y, H:i') }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('campaigns.show', $campaign) }}" class="btn btn-sm btn-outline-primary" title="Detail">
                                    <i class="bi bi-eye"></i> Detail
                                </a>
                                <a href="{{ route('campaigns.export', $campaign) }}" class="btn btn-sm btn-outline-secondary" title="Export CSV">
                                    <i class="bi bi-download"></i>
                                </a>
                                <form method="POST" action="{{ route('campaigns.destroy', $campaign) }}" class="d-inline"
                                      onsubmit="return confirm('Hapus pesan ini beserta riwayatnya?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-soft-danger" type="submit" title="Hapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="wb-empty">
                                    <div class="wb-empty-icon"><i class="bi bi-megaphone"></i></div>
                                    <div class="fw-semibold text-dark mb-1">Belum ada pesan</div>
                                    <div class="small mb-3">Buat pesan pertama untuk mulai mengirim broadcast.</div>
                                    <a href="{{ route('campaigns.create') }}" class="btn btn-sm btn-primary">
                                        <i class="bi bi-plus-lg"></i> Pesan Baru
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($campaigns->hasPages())
            <div class="card-body border-top">
                {{ $campaigns->links() }}
            </div>
        @endif
    </div>
@endsection
