@extends('layouts.app')

@section('title', 'Edit Kontak')

@section('content')
    <div class="wb-page-header" data-gsap="header">
        <div>
            <h1 class="wb-page-title">Edit Kontak</h1>
            <p class="wb-page-subtitle">Perbarui informasi nomor atau status aktif kontak.</p>
        </div>
        <a href="{{ route('contacts.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card" data-gsap="card">
                <div class="card-body p-4">
                    <form method="POST" action="{{ route('contacts.update', $contact) }}" class="row g-3">
                        @csrf
                        @method('PUT')
                        <div class="col-md-6">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="name" class="form-control"
                                   value="{{ old('name', $contact->name) }}" placeholder="Opsional">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nomor WhatsApp <span class="text-danger">*</span></label>
                            <input type="text" name="phone" class="form-control"
                                   value="{{ old('phone', $contact->phone) }}" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Catatan</label>
                            <input type="text" name="notes" class="form-control"
                                   value="{{ old('notes', $contact->notes) }}" placeholder="Opsional">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1"
                                       @checked(old('is_active', $contact->is_active))>
                                <label class="form-check-label fw-medium" for="is_active">Kontak Aktif</label>
                            </div>
                        </div>
                        <div class="col-12 pt-2">
                            <button class="btn btn-primary" type="submit">
                                <i class="bi bi-check2-circle"></i> Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
