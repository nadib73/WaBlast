@extends('layouts.app')

@section('title', 'Template')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Template Pesan</h1>
            <p class="wb-page-subtitle">Simpan format pesan berulang lengkap dengan variabel nama dan nomor.</p>
        </div>
        <a href="{{ route('templates.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg"></i> Buat Template
        </a>
    </div>

    <div class="card" data-gsap="card">
        <div class="table-responsive" data-gsap="rows">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Nama Template</th>
                        <th>Cuplikan Isi Pesan</th>
                        <th>Terakhir Diubah</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($templates as $template)
                        <tr>
                            <td class="fw-semibold">{{ $template->name }}</td>
                            <td class="text-muted small">{{ \Illuminate\Support\Str::limit($template->body, 110) }}</td>
                            <td class="small text-muted">{{ $template->updated_at->diffForHumans() }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('templates.edit', $template) }}" class="btn btn-sm btn-outline-secondary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="POST" action="{{ route('templates.destroy', $template) }}" class="d-inline"
                                      onsubmit="return confirm('Hapus template ini?')">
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
                            <td colspan="4">
                                <div class="wb-empty">
                                    <div class="wb-empty-icon"><i class="bi bi-chat-square-text"></i></div>
                                    <div class="fw-semibold text-dark mb-1">Belum ada template pesan</div>
                                    <div class="small mb-3">Buat template agar penulisan pesan lebih cepat dan konsisten.</div>
                                    <a href="{{ route('templates.create') }}" class="btn btn-sm btn-primary">
                                        <i class="bi bi-plus-lg"></i> Buat Template
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($templates->hasPages())
            <div class="card-body border-top">
                {{ $templates->links() }}
            </div>
        @endif
    </div>
@endsection
