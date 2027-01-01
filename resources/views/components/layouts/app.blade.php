<!DOCTYPE html>
<html lang="en" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $fullTitle ?? (($title ?? null) ? $title.' · SlipNote' : 'SlipNote') }}</title>
    <link rel="manifest" href="{{ route('manifest') }}">
    <meta name="theme-color" content="#f3f5fa" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1a1c20" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="{{ \App\Support\PublicAsset::url('/favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ \App\Support\PublicAsset::url('/favicon-32.png') }}" sizes="32x32">
    <link rel="icon" type="image/png" href="{{ \App\Support\PublicAsset::url('/favicon-192.png') }}" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ \App\Support\PublicAsset::url('/apple-touch-icon.png') }}">
    @if ($description ?? null)
        <meta name="description" content="{{ $description }}">
    @endif
    @if ($indexable ?? false)
        <meta name="robots" content="index,follow">
        <link rel="canonical" href="{{ url('/'.ltrim(request()->path(), '/')) }}">
    @else
        <meta name="robots" content="noindex,nofollow">
    @endif
    <script nonce="{{ Vite::cspNonce() }}">
        (() => {
            const key = 'slipnote-theme'
            const options = new Set(['system', 'light', 'dark'])
            let saved = null
            try { saved = localStorage.getItem(key) } catch {}
            const theme = options.has(saved) ? saved : 'system'
            const system = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
            const resolved = theme === 'system' ? system : theme
            document.documentElement.dataset.theme = theme
            document.documentElement.dataset.systemTheme = system
            document.documentElement.style.colorScheme = resolved
        })()
    </script>
    {{ $head ?? '' }}
    <link rel="preload" href="{{ Vite::asset('resources/fonts/Inter-Latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/blade.js'])
</head>
<body class="m-0 bg-base font-sans text-ink">
    <a href="#main-content"
       class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-full focus:bg-neon focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white">
        Skip to main content
    </a>
    <div class="flex min-h-screen flex-col">
        <div id="main-content" class="contents">
            {{ $slot }}
        </div>

        {{-- One line on wide screens, same width as the page header: credit on the left, links in
             the middle, theme switch on the right. Narrower, the three stack, centred, links first. --}}
        <footer class="mt-auto border-t border-sky/60 py-6">
            @php
                $footLink = 'inline-flex min-h-11 items-center gap-1 text-[13px] text-muted hover:text-ink sm:min-h-0 sm:py-1';
                // 24px to look at, but the invisible ::before stretches each tap target to 44px tall on phones.
                $themeBtn = 'relative inline-flex size-6 cursor-pointer items-center justify-center rounded-full text-muted transition before:absolute before:inset-x-0 before:-inset-y-2.5 hover:text-ink aria-pressed:bg-sky aria-pressed:text-ink sm:before:hidden';
                $newTab = \App\Support\Icon::svg('arrow-up-right', 'size-3').'<span class="sr-only">(opens in a new tab)</span>';
            @endphp
            <div class="mx-auto flex max-w-5xl flex-col items-center gap-3 px-5 sm:px-6 lg:flex-row lg:justify-between lg:gap-8">
                <p class="order-2 text-[13px] text-muted lg:order-1">&copy; {{ date('Y') }} SlipNote</p>

                {{-- Links break in groups, never one at a time, so a narrow phone gets two even rows. --}}
                <nav aria-label="Footer" class="order-1 flex flex-wrap items-center justify-center gap-x-4 sm:gap-x-5 lg:order-2">
                    <span class="flex items-center gap-x-4 sm:gap-x-5">
                        <a href="{{ route('lecturers') }}" class="{{ $footLink }}">For lecturers</a>
                        <a href="{{ route('schools') }}" class="{{ $footLink }}">For schools</a>
                    </span>
                    <span class="flex items-center gap-x-4 sm:gap-x-5">
                        <a href="{{ route('about') }}" class="{{ $footLink }}">About</a>
                        <a href="{{ route('privacy') }}" class="{{ $footLink }}">Privacy</a>
                        <a href="{{ route('terms') }}" class="{{ $footLink }}">Terms</a>
                        <a href="https://github.com/otatechie/slipnote" class="{{ $footLink }}" target="_blank" rel="noopener noreferrer">GitHub {!! $newTab !!}</a>
                    </span>
                    @if ($ambassadorForm = config('noteshare.ambassador_form_url'))
                        <a href="{{ $ambassadorForm }}" class="{{ $footLink }}" target="_blank" rel="noopener noreferrer">Become a campus ambassador {!! $newTab !!}</a>
                    @endif
                </nav>

                <div data-theme-switch role="group" aria-label="Theme" class="order-3 inline-flex w-fit items-center rounded-full border border-sky bg-surface p-0.5">
                    <button type="button" data-theme-set="system" aria-pressed="false" title="System theme" class="{{ $themeBtn }}">
                        <x-icon name="monitor" class="size-3" />
                        <span class="sr-only">System</span>
                    </button>
                    <button type="button" data-theme-set="light" aria-pressed="false" title="Light theme" class="{{ $themeBtn }}">
                        <x-icon name="sun" class="size-3" />
                        <span class="sr-only">Light</span>
                    </button>
                    <button type="button" data-theme-set="dark" aria-pressed="false" title="Dark theme" class="{{ $themeBtn }}">
                        <x-icon name="moon" class="size-3" />
                        <span class="sr-only">Dark</span>
                    </button>
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
