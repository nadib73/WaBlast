<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · {{ config('app.name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="wb-login-page">
    <div class="wb-login-box" data-gsap="card">
        <div class="d-flex align-items-center gap-2 mb-4">
            <span class="wb-logo-mark">WB</span>
            <span class="fw-bold" style="font-size: 0.98rem; letter-spacing: -0.02em;">WA Blast</span>
        </div>

        <h1 class="h5 fw-bold mb-1" style="letter-spacing: -0.02em;">Masuk ke panel pengiriman</h1>
        <p class="text-muted small mb-4">Gunakan akun operator terdaftar untuk melanjutkan.</p>

        @if ($errors->any())
            <div class="alert alert-danger py-2 px-3 small mb-3">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input type="email" name="email" id="email" class="form-control"
                       placeholder="nama@domain.com" value="{{ old('email') }}" required autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input type="password" name="password" id="password" class="form-control" required>
            </div>
            <div class="form-check mb-4">
                <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                <label class="form-check-label small text-muted" for="remember">Tetap masuk di perangkat ini</label>
            </div>
            <button class="btn btn-primary w-100 py-2" type="submit">
                Masuk
            </button>
        </form>
    </div>

    <div class="text-muted small mt-3" style="font-size: 0.76rem;">
        {{ config('app.name') }} · Pengelola Broadcast WhatsApp Internal
    </div>
</div>
</body>
</html>
