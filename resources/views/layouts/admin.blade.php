<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin') - KasKita</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6">
            <div class="flex items-center gap-6">
                <a href="{{ route('admin.dashboard') }}" class="text-lg font-semibold text-slate-900">
                    KasKita
                </a>

                <nav aria-label="Navigasi Admin" class="flex items-center gap-4 text-sm font-medium">
                    <a
                        href="{{ route('admin.dashboard') }}"
                        class="{{ request()->routeIs('admin.dashboard') ? 'text-slate-900 underline underline-offset-4' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Dashboard
                    </a>
                    <a
                        href="{{ route('admin.members.index') }}"
                        class="{{ request()->routeIs('admin.members.*') ? 'text-slate-900 underline underline-offset-4' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Anggota
                    </a>
                    <a
                        href="{{ route('admin.bills.index') }}"
                        class="{{ request()->routeIs('admin.bills.*') ? 'text-slate-900 underline underline-offset-4' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Tagihan
                    </a>
                    <a
                        href="{{ route('admin.payments.index') }}"
                        class="{{ request()->routeIs('admin.payments.*') ? 'text-slate-900 underline underline-offset-4' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Pembayaran
                    </a>
                    <a
                        href="{{ route('admin.financial-summary.index') }}"
                        class="{{ request()->routeIs('admin.financial-summary.*') ? 'text-slate-900 underline underline-offset-4' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        Keuangan
                    </a>
                </nav>
            </div>

            <div class="flex items-center gap-4 text-sm">
                <span class="text-slate-600">{{ auth()->user()?->name }}</span>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-100"
                    >
                        Keluar
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
        @if (session('status'))
            <div class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-4 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {{ session('error') }}
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
