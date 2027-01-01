<x-layouts.operator title="Operator">
<div class="op mx-auto flex w-full max-w-md flex-1 flex-col justify-center px-4 py-12 sm:px-5">
    <header class="mb-7 text-center">
        <a href="/"
           class="mb-3 inline-flex items-center gap-2 py-1 text-[16px] font-bold tracking-[-0.01em] text-teal transition hover:opacity-80">
            <img src="{{ \App\Support\PublicAsset::url('/logo-mark.png') }}" alt="" class="size-7 shrink-0">
            SlipNote
        </a>
        <h1 class="op-title text-[2.15rem] font-bold text-ink">Operator</h1>
    </header>

    <form method="POST" action="{{ route('operator.login', request()->only('tab')) }}" class="op-card flex flex-col gap-4 p-5 sm:p-6">
        @csrf
        <div>
            <label for="secret" class="mb-1.5 block text-[13px] font-semibold text-ink">Operator secret</label>
            <div class="relative">
                <input id="secret" type="password" name="secret" autocomplete="off" autocapitalize="off" spellcheck="false" autofocus
                       @error('secret') aria-invalid="true" aria-describedby="secret-error" @enderror
                       class="min-h-11 w-full rounded-xl border border-sky bg-base py-2.5 pl-3.5 pr-18 text-[15px] text-ink shadow-inner">
                {{-- Needs the script, so the script is what brings it out. --}}
                <button type="button" hidden data-reveal="secret" aria-label="Show the secret"
                        class="absolute inset-y-0 right-0 min-w-16 cursor-pointer rounded-xl px-3.5 text-[13px] font-semibold text-neon hover:underline">Show</button>
            </div>
            @error('secret')
                <span id="secret-error" role="alert" class="mt-1.5 block text-[13px] text-danger">{{ $message }}</span>
            @enderror
        </div>
        <button type="submit"
                class="op-press inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full bg-neon px-5 text-[15px] font-semibold text-white">
            Unlock
        </button>
    </form>
</div>
</x-layouts.operator>
