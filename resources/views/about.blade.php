<x-layouts.app title="About" :indexable="true" description="Who runs SlipNote, why it was made, what it will never do, and who pays for it.">
{{-- Written by the person who runs slipnote.co. Running your own copy? Put your own words here. --}}
<div class="op mx-auto w-full max-w-2xl flex-1 px-4 pb-10 pt-8 sm:px-5 sm:pt-10">
    <header>
        <a href="{{ route('welcome') }}"
           class="-my-2.5 inline-flex min-h-11 items-center gap-2 text-[15px] font-bold text-ink transition hover:opacity-80">
            <img src="{{ \App\Support\PublicAsset::url('/logo-mark.png') }}" alt="" class="size-6 shrink-0">
            SlipNote
        </a>
        <h1 class="op-title mt-3 text-[2.15rem] font-bold text-ink">About</h1>
        <p class="mt-2 text-[16px] leading-relaxed text-muted">
            I’m <a href="https://github.com/otatechie" target="_blank" rel="noopener noreferrer" class="font-semibold text-ink underline decoration-muted/40 underline-offset-4 transition hover:text-neon hover:decoration-neon">Ato Augustine<span class="sr-only"> (opens GitHub profile in a new tab)</span></a>. I build and run SlipNote on my own.
        </p>
    </header>

    <section class="mt-8 space-y-3 text-[16px] leading-relaxed text-ink">
        <h2 class="text-[17px] font-semibold">Why I made it</h2>
        <p>During my master’s I was busy, and I’d muted our noisy WhatsApp group. When a deadline came, I struggled to find the notes.</p>
        <p>SlipNote gives a class one link, with its files sorted by course. You can mute the group and still find the notes.</p>
    </section>

    <section class="op-card mt-8 px-5 py-5 sm:px-6">
        <h2 class="text-[17px] font-semibold text-ink">What I won’t do</h2>
        <ul class="mt-3 space-y-2 text-[15px] text-ink">
            @foreach (['Make you sign up', 'Show ads or sell your data', 'Charge anyone to open a board or its files'] as $promise)
                <li class="flex gap-2.5">
                    <x-icon name="circle-x" stroke="1.75" class="mt-0.5 size-[18px] shrink-0 text-muted" />
                    <span>{{ $promise }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="mt-8 space-y-3 text-[16px] leading-relaxed text-ink">
        <h2 class="text-[17px] font-semibold">Who pays for it</h2>
        <p>I pay for the server myself. It’s intentionally small and cheap to run, and paid <a href="{{ route('schools') }}" class="font-semibold text-neon hover:underline">school spaces</a> are planned for schools that want all their classes in one place — even then, class boards will still be free.</p>
    </section>

    <section class="mt-8 space-y-3 text-[16px] leading-relaxed text-ink">
        <h2 class="text-[17px] font-semibold">Check it yourself</h2>
        <p>
            <a href="https://github.com/otatechie/slipnote" target="_blank" rel="noopener noreferrer" class="font-semibold text-neon hover:underline">The code is public<span class="sr-only"> (opens in a new tab)</span></a>,
            and the <a href="{{ route('privacy') }}" class="font-semibold text-neon hover:underline">privacy page</a> lists what’s kept and for how long.
            @if (filled(config('noteshare.contact_email')))
                Anything else, write to me:
                <a href="mailto:{{ config('noteshare.contact_email') }}" class="font-semibold text-neon hover:underline">{{ config('noteshare.contact_email') }}</a>.
            @endif
        </p>
    </section>

    <div class="mt-8 flex flex-wrap items-center gap-x-5 gap-y-2">
        <a href="{{ route('start') }}"
           class="op-press inline-flex min-h-11 items-center rounded-full bg-neon px-5 text-[15px] font-semibold text-white">
            Create a board
        </a>
        @if (filled(config('noteshare.demo_board')))
            <a href="{{ route('demo') }}" class="inline-flex min-h-11 items-center text-[15px] font-semibold text-teal underline-offset-4 hover:underline">
                See an example class
            </a>
        @endif
    </div>
</div>
</x-layouts.app>
