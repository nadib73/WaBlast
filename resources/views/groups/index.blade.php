@extends('layouts.app')

@section('title', 'Grup WhatsApp')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Grup WhatsApp</h1>
            <p class="wb-page-subtitle">Daftar grup yang disinkronkan dari perangkat WhatsApp yang tertaut. Grup aktif dapat dipilih sebagai penerima pesan.</p>
        </div>
        <a href="{{ route('whatsapp.index') }}" class="btn btn-outline-primary">
            <i class="bi bi-arrow-repeat"></i> Kelola &amp; Sync Perangkat
        </a>
    </div>

    <div class="card mb-3" data-gsap="card">
        <div class="card-body">
            <form method="GET" action="{{ route('groups.index') }}" class="row g-2 align-items-center">
                <div class="col-md-5">
                    <input type="text" name="q" class="form-control" value="{{ $search }}"
                           placeholder="Cari nama grup atau JID...">
                </div>
                <div class="col-md-4">
                    <select name="device_id" class="form-select">
                        <option value="">Semua Perangkat</option>
                        @foreach ($devices as $device)
                            <option value="{{ $device->id }}" @selected((string) $deviceId === (string) $device->id)>
                                {{ $device->name }}{{ $device->formatted_phone ? ' ('.$device->formatted_phone.')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">
                        <i class="bi bi-search"></i> Filter
                    </button>
                    @if ($search !== '' || is_numeric($deviceId))
                        <a href="{{ route('groups.index') }}" class="btn btn-outline-secondary">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="card" data-gsap="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Nama Grup</th>
                        <th>Perangkat</th>
                        <th>Anggota</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($groups as $group)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $group->name }}</div>
                                <div class="small text-muted"><code>{{ $group->jid }}</code></div>
                            </td>
                            <td>
                                {{ $group->device?->name ?? '-' }}
                            </td>
                            <td>
                                <span class="badge text-bg-light border text-dark">
                                    {{ number_format($group->participants_count) }} anggota
                                </span>
                            </td>
                            <td>
                                @if ($group->is_active)
                                    <span class="badge text-bg-success">Aktif</span>
                                @else
                                    <span class="badge text-bg-secondary">Nonaktif</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <form method="POST" action="{{ route('groups.toggle', $group) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">
                                            {{ $group->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('groups.destroy', $group) }}"
                                          onsubmit="return confirm('Hapus grup {{ $group->name }} dari daftar?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-soft-danger" title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <div class="wb-empty-icon mx-auto mb-2"><i class="bi bi-people"></i></div>
                                <div class="fw-semibold text-dark">Belum ada grup tersinkronisasi</div>
                                <div class="small">Tautkan perangkat di menu <strong>Perangkat WA</strong> atau klik tombol <strong>Sync Kontak &amp; Grup</strong>.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($groups->hasPages())
            <div class="card-footer">
                {{ $groups->links() }}
            </div>
        @endif
    </div>
@endsection
