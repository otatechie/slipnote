<!DOCTYPE html>
<html lang="en" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ ($title ?? 'Operator') }} · SlipNote</title>
    <link rel="icon" href="{{ \App\Support\PublicAsset::url('/favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ \App\Support\PublicAsset::url('/favicon-32.png') }}" sizes="32x32">
    <meta name="robots" content="noindex,nofollow">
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
    <link rel="preload" href="{{ Vite::asset('resources/fonts/Inter-Latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/blade.js'])
</head>
<body class="m-0 bg-base font-sans text-ink">
    <div class="flex min-h-screen flex-col">
        {{ $slot }}

        <div class="mt-auto px-5 py-6">
            <div class="mx-auto flex max-w-5xl justify-end">
                <div data-theme-switch role="group" aria-label="Theme" class="inline-flex items-center rounded-full border border-sky/50 bg-surface/80 backdrop-blur-md p-px">
                    <button type="button" data-theme-set="system" aria-pressed="false" title="System theme"
                            class="inline-flex size-11 cursor-pointer items-center justify-center rounded-full sm:size-5 text-muted transition hover:text-ink aria-pressed:bg-sky aria-pressed:text-ink">
                        <x-icon name="monitor" class="size-3.5 sm:size-2.5" />
                        <span class="sr-only">System</span>
                    </button>
                    <button type="button" data-theme-set="light" aria-pressed="false" title="Light theme"
                            class="inline-flex size-11 cursor-pointer items-center justify-center rounded-full sm:size-5 text-muted transition hover:text-ink aria-pressed:bg-sky aria-pressed:text-ink">
                        <x-icon name="sun" class="size-3.5 sm:size-2.5" />
                        <span class="sr-only">Light</span>
                    </button>
                    <button type="button" data-theme-set="dark" aria-pressed="false" title="Dark theme"
                            class="inline-flex size-11 cursor-pointer items-center justify-center rounded-full sm:size-5 text-muted transition hover:text-ink aria-pressed:bg-sky aria-pressed:text-ink">
                        <x-icon name="moon" class="size-3.5 sm:size-2.5" />
                        <span class="sr-only">Dark</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
