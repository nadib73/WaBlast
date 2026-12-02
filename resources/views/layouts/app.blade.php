<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'WA Blast') · {{ config('app.name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
<script>
    try {
        if (localStorage.getItem('wb_rail_collapsed') === '1') {
            document.body.classList.add('wb-rail-collapsed');
        }
    } catch (e) {}
</script>

<div class="wb-backdrop" id="sidebarBackdrop"></div>

<div class="wb-shell">
    <aside class="wb-sidebar">
        <div class="wb-sidebar-head">
            <a class="wb-logo" href="{{ route('dashboard') }}">
                <span class="wb-logo-mark">WB</span>
                <span class="wb-hide-collapsed">WA Blast</span>
            </a>
            <button type="button" class="wb-rail-btn d-none d-lg-inline-flex" id="railCollapseBtn" title="Ciutkan / lebarkan panel">
                <i class="bi bi-layout-sidebar-inset"></i>
            </button>
        </div>

        <div class="wb-sidebar-cta">
            <a href="{{ route('campaigns.create') }}" class="wb-new-blast-btn" title="Buat Pesan Baru">
                <i class="bi bi-plus-lg"></i>
                <span class="wb-hide-collapsed">Pesan Baru</span>
            </a>
        </div>

        <nav class="wb-nav-section" aria-label="Menu utama">
            <div class="wb-nav-label wb-hide-collapsed">Menu</div>
            <ul class="wb-nav-list">
                <li>
                    <a class="wb-nav-item {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}" title="Ringkasan">
                        <i class="bi bi-columns-gap"></i>
                        <span class="wb-hide-collapsed">Ringkasan</span>
                    </a>
                </li>
                <li>
                    <a class="wb-nav-item {{ request()->routeIs('campaigns.*') ? 'is-active' : '' }}" href="{{ route('campaigns.index') }}" title="Pesan">
                        <i class="bi bi-send"></i>
                        <span class="wb-hide-collapsed">Pesan</span>
                    </a>
                </li>
                <li>
                    <a class="wb-nav-item {{ request()->routeIs('contacts.*') ? 'is-active' : '' }}" href="{{ route('contacts.index') }}" title="Kontak">
                        <i class="bi bi-person-lines-fill"></i>
                        <span class="wb-hide-collapsed">Buku Kontak</span>
                    </a>
                </li>
                <li>
                    <a class="wb-nav-item {{ request()->routeIs('groups.*') ? 'is-active' : '' }}" href="{{ route('groups.index') }}" title="Grup WhatsApp">
                        <i class="bi bi-people-fill"></i>
                        <span class="wb-hide-collapsed">Grup WA</span>
                    </a>
                </li>
                <li>
                    <a class="wb-nav-item {{ request()->routeIs('templates.*') ? 'is-active' : '' }}" href="{{ route('templates.index') }}" title="Template Pesan">
                        <i class="bi bi-card-text"></i>
                        <span class="wb-hide-collapsed">Template Pesan</span>
                    </a>
                </li>
            </ul>

            <div class="wb-nav-label wb-hide-collapsed mt-3">Sistem</div>
            <ul class="wb-nav-list">
                <li>
                    <a class="wb-nav-item {{ request()->routeIs('whatsapp.*') ? 'is-active' : '' }}" href="{{ route('whatsapp.index') }}" title="Perangkat WhatsApp">
                        <i class="bi bi-phone-flip"></i>
                        <span class="wb-hide-collapsed">Perangkat WA</span>
                    </a>
                </li>
            </ul>
        </nav>

        <div class="wb-sidebar-foot">
            @php($userEmail = auth()->user()?->email ?? 'user')
            <div class="wb-account-row">
                <div class="d-flex align-items-center gap-2 overflow-hidden">
                    <span class="wb-avatar">{{ substr($userEmail, 0, 2) }}</span>
                    <div class="wb-account-meta wb-hide-collapsed">
                        <div class="wb-account-email" title="{{ $userEmail }}">{{ $userEmail }}</div>
                        <div class="wb-account-role">Operator</div>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="wb-rail-btn" type="submit" title="Keluar">
                        <i class="bi bi-box-arrow-right"></i>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div class="wb-workspace">
        <header class="wb-topbar">
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none" id="mobileMenuBtn" aria-label="Buka menu">
                    <i class="bi bi-list"></i>
                </button>
                <div class="wb-crumb">
                    <span class="d-none d-sm-inline">WA Blast</span>
                    <span class="d-none d-sm-inline text-muted">/</span>
                    <span class="wb-crumb-current">@yield('title', 'Ringkasan')</span>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('whatsapp.index') }}" class="wb-driver-chip" title="Kelola Perangkat WhatsApp">
                    <i class="bi bi-whatsapp text-success"></i>
                    <span>Perangkat WA</span>
                </a>
            </div>
        </header>

        <main class="wb-content">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
                    <i class="bi bi-check-circle-fill"></i>
                    <div class="grow">{{ session('success') }}</div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            @endif

            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <div class="grow">{{ session('error') }}</div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <div class="fw-semibold mb-1">Periksa kembali input Anda:</div>
                    <ul class="mb-0 ps-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>
