@extends('layouts.app')

@section('title', 'Import Kontak')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Import Kontak dari CSV</h1>
            <p class="wb-page-subtitle">Unggah ribuan kontak sekaligus dengan deteksi pemisah kolom otomatis.</p>
        </div>
        <a href="{{ route('contacts.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100" data-gsap="card">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-arrow-up text-primary"></i>
                    <span>Pilih Berkas CSV</span>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('contacts.import.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Berkas CSV / TXT <span class="text-danger">*</span></label>
                            <input type="file" name="file" class="form-control" accept=".csv,.txt" required>
                            <div class="form-text">
                                Maksimal 5 MB (hingga 5.000 kontak baru per proses). Mendukung pemisah koma (<code>,</code>), titik koma Excel Indonesia (<code>;</code>), maupun tab.
                            </div>
                        </div>
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-upload"></i> Mulai Import Kontak
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100" data-gsap="card">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="bi bi-info-circle text-primary"></i>
                    <span>Panduan Format</span>
                </div>
                <div class="card-body">
                    <p class="small fw-semibold mb-2">Dengan baris judul (disarankan):</p>
                    <pre class="p-3 rounded-3 small mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0;">nama,nomor
Budi Santoso,08123456789
Siti Aminah,628987654321</pre>
                    <p class="small fw-semibold mb-2">Tanpa baris judul (kolom 1 = nama, kolom 2 = nomor):</p>
                    <pre class="p-3 rounded-3 small mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0;">Budi Santoso;08123456789
Siti Aminah;628987654321</pre>
                    <ul class="small text-muted mb-0 ps-3">
                        <li>Nomor dinormalisasi otomatis ke format internasional <code>62...</code>.</li>
                        <li>Nomor ganda dan nomor tidak valid dilewati dengan aman.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
