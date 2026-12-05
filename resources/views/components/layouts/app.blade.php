<!DOCTYPE html>
<html lang="en" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ ($title ?? null) ? $title.' · SlipNote' : 'SlipNote' }}</title>
    <link rel="manifest" href="{{ route('manifest') }}">
    <meta name="theme-color" content="#f3f5fa" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1a1c20" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" href="/favicon-32.png" sizes="32x32">
    <link rel="icon" type="image/png" href="/favicon-192.png" sizes="192x192">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    @if ($description ?? null)
        <meta name="description" content="{{ $description }}">
    @endif
    @if ($indexable ?? false)
        <meta name="robots" content="index,follow">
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
    <link rel="preload" href="{{ Vite::asset('resources/fonts/OpenRunde-Regular.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ Vite::asset('resources/fonts/OpenRunde-Semibold.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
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
                $newTab = '<svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M8 7h9v9"/></svg><span class="sr-only">(opens in a new tab)</span>';
            @endphp
            <div class="mx-auto flex max-w-5xl flex-col items-center gap-3 px-5 sm:px-6 lg:flex-row lg:justify-between lg:gap-8">
                <p class="order-2 flex flex-wrap items-center justify-center gap-x-1.5 text-[13px] text-muted lg:order-1">
                    <span>&copy; {{ date('Y') }} SlipNote</span>
                    <span aria-hidden="true" class="text-muted/60">·</span>
                    <span class="inline-flex items-center gap-1.5">
                        Made with <svg aria-hidden="true" class="size-3.5 fill-none stroke-current text-teal" viewBox="0 0 20 20" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17.25C10 17.25 2 12 2 6.5A4.5 4.5 0 0 1 10 3.914 4.5 4.5 0 0 1 18 6.5C18 12 10 17.25 10 17.25Z"/></svg> for classes
                    </span>
                </p>

                {{-- Links break in groups, never one at a time, so a narrow phone gets two even rows. --}}
                <nav aria-label="Footer" class="order-1 flex flex-wrap items-center justify-center gap-x-4 sm:gap-x-5 lg:order-2">
                    <span class="flex items-center gap-x-4 sm:gap-x-5">
                        <a href="{{ route('lecturers') }}" class="{{ $footLink }}">For lecturers</a>
                        <a href="{{ route('schools') }}" class="{{ $footLink }}">For schools</a>
                    </span>
                    <span class="flex items-center gap-x-4 sm:gap-x-5">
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
                        <svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 21h8M12 18v3"/></svg>
                        <span class="sr-only">System</span>
                    </button>
                    <button type="button" data-theme-set="light" aria-pressed="false" title="Light theme" class="{{ $themeBtn }}">
                        <svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M19 5l-1.5 1.5M6.5 17.5 5 19"/></svg>
                        <span class="sr-only">Light</span>
                    </button>
                    <button type="button" data-theme-set="dark" aria-pressed="false" title="Dark theme" class="{{ $themeBtn }}">
                        <svg aria-hidden="true" class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A8 8 0 1 1 11.2 3 6 6 0 0 0 21 12.8z"/></svg>
                        <span class="sr-only">Dark</span>
                    </button>
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
