<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - KasKita</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-white font-sans text-slate-900 antialiased">
    @php
        $firstError = $errors->any() ? $errors->first() : null;
        $hasEmailError = $errors->has('email');
        $hasPasswordError = $errors->has('password');
        $showInlineEmailError = $hasEmailError && $errors->first('email') !== $firstError;
        $showInlinePasswordError = $hasPasswordError && $errors->first('password') !== $firstError;
    @endphp

    <div class="min-h-dvh lg:grid lg:grid-cols-[minmax(380px,44%)_1fr]">
        <aside
            aria-label="Tentang KasKita"
            class="hidden lg:flex lg:flex-col lg:justify-between lg:border-r lg:border-slate-200 lg:bg-slate-50 lg:px-12 lg:py-10 xl:px-16 xl:py-12"
        >
            <div>
                <x-brand-logo size="md" />
            </div>

            <div class="my-auto max-w-md py-12">
                <p class="text-3xl font-semibold leading-[1.2] tracking-tight text-slate-900">
                    Kas organisasi, jelas dari iuran sampai verifikasi.
                </p>
                <p class="mt-4 text-sm leading-relaxed text-slate-600">
                    Satu tempat bagi pengurus dan anggota untuk memantau tagihan iuran, mengirim bukti pembayaran, dan memeriksa kas yang telah terverifikasi.
                </p>

                <ol class="mt-10 divide-y divide-slate-200 border-y border-slate-200">
                    <li class="flex items-baseline gap-4 py-4">
                        <span class="text-xs font-semibold tabular-nums text-emerald-700">01</span>
                        <p class="text-sm leading-relaxed text-slate-700">
                            Tagihan iuran tercatat terpisah untuk setiap anggota.
                        </p>
                    </li>
                    <li class="flex items-baseline gap-4 py-4">
                        <span class="text-xs font-semibold tabular-nums text-emerald-700">02</span>
                        <p class="text-sm leading-relaxed text-slate-700">
                            Bukti pembayaran diverifikasi manual oleh pengurus.
                        </p>
                    </li>
                    <li class="flex items-baseline gap-4 py-4">
                        <span class="text-xs font-semibold tabular-nums text-emerald-700">03</span>
                        <p class="text-sm leading-relaxed text-slate-700">
                            Riwayat pembayaran dan kas terverifikasi dapat dipantau dengan rapi.
                        </p>
                    </li>
                </ol>
            </div>

            <p class="text-xs text-slate-500">
                &copy; {{ date('Y') }} KasKita &middot; Pengelolaan Iuran Organisasi
            </p>
        </aside>

        <div class="flex min-h-dvh flex-col bg-white lg:min-h-0">
            <header class="border-b border-slate-200 bg-slate-50 px-5 py-4 sm:px-8 lg:hidden">
                <x-brand-logo size="sm" />
            </header>

            <main class="flex flex-1 flex-col justify-center px-5 py-8 sm:px-8 sm:py-12 lg:px-12 xl:px-16">
                <div class="mx-auto w-full max-w-[380px]">
                    <div>
                        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
                            Masuk
                        </h1>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">
                            Masuk dengan akun pengurus atau anggota organisasi Anda.
                        </p>
                    </div>

                    @if (session('status'))
                        <div
                            role="status"
                            class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm text-emerald-800"
                        >
                            {{ session('status') }}
                        </div>
                    @endif

                    @if ($errors->any())
                        <div
                            id="login-error-alert"
                            role="alert"
                            class="mt-6 flex items-start gap-2.5 rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm text-rose-800"
                        >
                            <svg
                                aria-hidden="true"
                                class="mt-0.5 h-4 w-4 shrink-0 text-rose-700"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.75"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            >
                                <circle cx="12" cy="12" r="9" />
                                <path d="M12 8v4" />
                                <path d="M12 16h.01" />
                            </svg>
                            <p class="leading-snug">{{ $firstError }}</p>
                        </div>
                    @endif

                    <form id="login-form" method="POST" action="{{ route('login') }}" class="mt-7 space-y-5">
                        @csrf

                        <div>
                            <label for="email" class="block text-sm font-medium text-slate-700">
                                Email
                            </label>
                            <input
                                id="email"
                                type="email"
                                name="email"
                                value="{{ old('email') }}"
                                required
                                autofocus
                                autocomplete="username"
                                placeholder="nama@organisasi.or.id"
                                @if ($hasEmailError)
                                    aria-invalid="true"
                                    aria-describedby="{{ $showInlineEmailError ? 'email-error' : 'login-error-alert' }}"
                                @endif
                                class="mt-1.5 block min-h-[44px] w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-500 transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 {{ $hasEmailError ? 'border-rose-600 focus-visible:border-rose-700 focus-visible:ring-rose-700/25' : 'border-slate-500 focus-visible:border-slate-900 focus-visible:ring-slate-900/25' }}"
                            >
                            @error('email')
                                @if ($showInlineEmailError)
                                    <p id="email-error" class="mt-1.5 text-xs text-rose-700">{{ $message }}</p>
                                @endif
                            @enderror
                        </div>

                        <div>
                            <label for="password" class="block text-sm font-medium text-slate-700">
                                Password
                            </label>
                            <div class="relative mt-1.5">
                                <input
                                    id="password"
                                    type="password"
                                    name="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Masukkan password"
                                    @if ($hasPasswordError)
                                        aria-invalid="true"
                                        aria-describedby="{{ $showInlinePasswordError ? 'password-error' : 'login-error-alert' }}"
                                    @endif
                                    class="block min-h-[44px] w-full rounded-lg border bg-white py-2.5 pl-3.5 pr-12 text-sm text-slate-900 placeholder:text-slate-500 transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 {{ $hasPasswordError ? 'border-rose-600 focus-visible:border-rose-700 focus-visible:ring-rose-700/25' : 'border-slate-500 focus-visible:border-slate-900 focus-visible:ring-slate-900/25' }}"
                                >
                                <button
                                    id="toggle-password"
                                    type="button"
                                    aria-label="Tampilkan password"
                                    aria-pressed="false"
                                    aria-controls="password"
                                    class="absolute inset-y-0 right-0 flex min-h-[44px] w-11 items-center justify-center rounded-r-lg text-slate-600 transition-colors duration-150 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-slate-900"
                                >
                                    <svg
                                        id="icon-eye-open"
                                        aria-hidden="true"
                                        class="h-4 w-4"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.75"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                    <svg
                                        id="icon-eye-off"
                                        aria-hidden="true"
                                        class="hidden h-4 w-4"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.75"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" />
                                        <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" />
                                        <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" />
                                        <path d="m2 2 20 20" />
                                    </svg>
                                </button>
                            </div>
                            @error('password')
                                @if ($showInlinePasswordError)
                                    <p id="password-error" class="mt-1.5 text-xs text-rose-700">{{ $message }}</p>
                                @endif
                            @enderror
                        </div>

                        <div>
                            <label for="remember" class="inline-flex min-h-[44px] select-none items-center gap-2.5 py-2 text-sm text-slate-700">
                                <input
                                    id="remember"
                                    type="checkbox"
                                    name="remember"
                                    @checked(old('remember'))
                                    class="h-4 w-4 rounded border-slate-500 text-slate-900 accent-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-900 focus-visible:ring-offset-2"
                                >
                                <span>Ingat saya</span>
                            </label>
                        </div>

                        <button
                            id="login-submit"
                            type="submit"
                            class="inline-flex min-h-[44px] w-full items-center justify-center rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-medium text-white transition-colors duration-150 hover:bg-slate-800 active:bg-slate-950 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-900 focus-visible:ring-offset-2 disabled:opacity-60"
                        >
                            Masuk
                        </button>
                    </form>

                    <div class="mt-8 border-t border-slate-200 pt-5">
                        <p class="text-xs leading-relaxed text-slate-600">
                            Akses akun dikelola oleh administrator organisasi. Hubungi pengurus jika Anda belum memiliki akun atau lupa password.
                        </p>
                    </div>
                </div>
            </main>

            <footer class="border-t border-slate-200 px-5 py-4 text-center text-xs text-slate-500 sm:px-8 lg:hidden">
                &copy; {{ date('Y') }} KasKita &middot; Pengelolaan Iuran Organisasi
            </footer>
        </div>
    </div>

    <script>
        (() => {
            const form = document.getElementById('login-form');
            const submitButton = document.getElementById('login-submit');
            const passwordInput = document.getElementById('password');
            const toggleButton = document.getElementById('toggle-password');
            const eyeOpenIcon = document.getElementById('icon-eye-open');
            const eyeOffIcon = document.getElementById('icon-eye-off');
            const defaultSubmitLabel = submitButton ? submitButton.textContent.trim() : 'Masuk';

            if (passwordInput && toggleButton && eyeOpenIcon && eyeOffIcon) {
                toggleButton.addEventListener('click', () => {
                    const isHidden = passwordInput.type === 'password';
                    passwordInput.type = isHidden ? 'text' : 'password';
                    toggleButton.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                    toggleButton.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
                    eyeOpenIcon.classList.toggle('hidden', isHidden);
                    eyeOffIcon.classList.toggle('hidden', !isHidden);
                });
            }

            const resetSubmitState = () => {
                if (!submitButton) {
                    return;
                }

                submitButton.disabled = false;
                submitButton.textContent = defaultSubmitLabel;
            };

            if (form && submitButton) {
                form.addEventListener('submit', () => {
                    submitButton.disabled = true;
                    submitButton.textContent = 'Memproses...';
                });
            }

            window.addEventListener('pageshow', resetSubmitState);
        })();
    </script>
</body>
</html>
