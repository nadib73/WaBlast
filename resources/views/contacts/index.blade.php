@extends('layouts.app')

@section('title', 'Kontak')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Daftar Kontak</h1>
            <p class="wb-page-subtitle">Kelola nomor WhatsApp pelanggan beserta status keaktifannya.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('contacts.import') }}" class="btn btn-outline-primary">
                <i class="bi bi-upload"></i> Import CSV
            </a>
            <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#addContact">
                <i class="bi bi-plus-lg"></i> Tambah Kontak
            </button>
        </div>
    </div>

    <div class="collapse mb-3 {{ $errors->has('phone') ? 'show' : '' }}" id="addContact">
        <div class="card border-primary border-opacity-25">
            <div class="card-header d-flex align-items-center gap-2">
                <i class="bi bi-person-plus text-primary"></i>
                <span>Tambah Kontak Baru</span>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('contacts.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">Nama Lengkap</label>
                        <input type="text" name="name" class="form-control" value="{{ old('name') }}" placeholder="Contoh: Budi Santoso">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Nomor WhatsApp <span class="text-danger">*</span></label>
                        <input type="text" name="phone" class="form-control" value="{{ old('phone') }}" placeholder="08123456789" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Catatan</label>
                        <input type="text" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="Opsional">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100" type="submit">
                            <i class="bi bi-check-lg"></i> Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card" data-gsap="card">
        <div class="card-header">
            <form method="GET" action="{{ route('contacts.index') }}" class="row g-2 align-items-center">
                <div class="col-md-6 col-lg-5">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" name="q" class="form-control" value="{{ $search }}" placeholder="Cari nama atau nomor (08xx / 628xx)...">
                        <button class="btn btn-primary" type="submit">Cari</button>
                        @if ($search !== '')
                            <a href="{{ route('contacts.index') }}" class="btn btn-outline-secondary">Reset</a>
                        @endif
                    </div>
                </div>
            </form>
        </div>

        <div class="table-responsive" data-gsap="rows">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Nomor WhatsApp</th>
                        <th>Catatan</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($contacts as $contact)
                        <tr>
                            <td class="fw-semibold">{{ $contact->name ?: '—' }}</td>
                            <td><code>{{ $contact->formatted_phone }}</code></td>
                            <td class="small text-muted">{{ $contact->notes ?: '—' }}</td>
                            <td>
                                @if ($contact->is_active)
                                    <span class="badge text-bg-success">Aktif</span>
                                @else
                                    <span class="badge text-bg-secondary">Nonaktif</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('contacts.edit', $contact) }}" class="btn btn-sm btn-outline-secondary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="POST" action="{{ route('contacts.destroy', $contact) }}" class="d-inline"
                                      onsubmit="return confirm('Hapus kontak ini?')">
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
                            <td colspan="5">
                                <div class="wb-empty">
                                    <div class="wb-empty-icon"><i class="bi bi-people"></i></div>
                                    <div class="fw-semibold text-dark mb-1">Belum ada kontak ditemukan</div>
                                    <div class="small">Tambahkan kontak baru atau import massal dari file CSV.</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($contacts->hasPages())
            <div class="card-body border-top">
                {{ $contacts->links() }}
            </div>
        @endif
    </div>
@endsection
