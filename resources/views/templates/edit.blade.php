@extends('layouts.app')

@section('title', 'Edit Template')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Edit Template</h1>
            <p class="wb-page-subtitle">Perbarui isi template untuk pengiriman pesan berikutnya.</p>
        </div>
        <a href="{{ route('templates.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card" data-gsap="card">
                <div class="card-body">
                    <form method="POST" action="{{ route('templates.update', $template) }}">
                        @csrf
                        @method('PUT')
                        <div class="mb-3">
                            <label class="form-label">Nama Template <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   value="{{ old('name', $template->name) }}" required>
                        </div>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label mb-0">Isi Pesan <span class="text-danger">*</span></label>
                                <div class="d-flex gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-insert-var="@{{ nama }}">
                                        + @{{ nama }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-insert-var="@{{ nomor }}">
                                        + @{{ nomor }}
                                    </button>
                                </div>
                            </div>
                            <textarea name="body" id="templateBody" rows="8" class="form-control" required>{{ old('body', $template->body) }}</textarea>
                        </div>
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-check2-circle"></i> Simpan Perubahan
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card" data-gsap="card">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="bi bi-braces text-primary"></i>
                    <span>Variabel Dinamis</span>
                </div>
                <div class="card-body">
                    <ul class="small mb-3 ps-3">
                        <li class="mb-1"><code>@{{ nama }}</code> — nama kontak</li>
                        <li><code>@{{ nomor }}</code> — nomor WhatsApp terformat</li>
                    </ul>
                    <p class="small text-muted mb-0">
                        Perubahan pada template ini tidak mengubah isi pesan yang sudah dibuat sebelumnya.
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-insert-var]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const textarea = document.getElementById('templateBody');
                const token = btn.getAttribute('data-insert-var');
                const start = textarea.selectionStart ?? textarea.value.length;
                const end = textarea.selectionEnd ?? textarea.value.length;
                textarea.value = textarea.value.slice(0, start) + token + textarea.value.slice(end);
                textarea.focus();
            });
        });
    </script>
@endpush
